<?php
session_start();
require_once 'db.php';
require_once 'mailer.php';

// 1. Security Check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// 2. Role Check
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    header("Location: admin_dashboard.php");
    exit;
}

// Automatically dispatch any unsent due-date reminders (once per cycle)
runAutoDueNotices($pdo);

try {
    // 3. Fetch Client Info & Subscription Details
    $sql = "SELECT 
                u.user_id, 
                u.fullname, 
                u.email, 
                COALESCE(s.status, u.status) AS account_status,
                p.name AS promo_name, 
                p.speed_mbps, 
                p.description,
                s.subscriptions_id,
                s.monthly_bill, 
                s.due_date, 
                s.grace_days,
                s.disconnection_notice_sent,
                (s.due_date + (s.grace_days || ' days')::INTERVAL)::DATE AS grace_until_date
            FROM users u
            LEFT JOIN subscriptions s ON u.user_id = s.user_id
            LEFT JOIN promos p ON s.promo_id = p.promos_id
            WHERE u.user_id = :user_id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $client = $stmt->fetch();

    if (!$client) {
        session_destroy();
        header("Location: login.php");
        exit;
    }

    // 4. Fetch Transaction/Receipt History
    $txnStmt = $pdo->prepare("SELECT transaction_id, amount, payment_method, reference_number, status, created_at 
                             FROM transactions 
                             WHERE user_id = :user_id 
                             ORDER BY created_at DESC");
    $txnStmt->execute([':user_id' => $_SESSION['user_id']]);
    $transactions = $txnStmt->fetchAll();

} catch (\PDOException $e) {
    die("Database Query Failed: " . $e->getMessage());
}

// 5. Display-only helpers for the UI
$hasPlan = !empty($client['promo_name']);

// Days until due (negative = past due)
$daysLeft = null;
if ($hasPlan && !empty($client['due_date'])) {
    $daysLeft = (int)(new DateTime('today'))->diff(new DateTime($client['due_date']))->format('%r%a');
}

// Check latest payment status to show "Done Paying" when admin accepts payment
$latestTxn = !empty($transactions) ? $transactions[0] : null;
$latestCompletedTxn = null;
foreach ($transactions as $tItem) {
    if ($tItem['status'] === 'Completed') {
        $latestCompletedTxn = $tItem;
        break;
    }
}
$paidRecently = ($latestCompletedTxn !== null && (time() - strtotime($latestCompletedTxn['created_at'])) <= 30 * 86400);
$coversCurrentPlan = ($latestCompletedTxn !== null && (float)$latestCompletedTxn['amount'] >= (float)$client['monthly_bill']);
$isDonePaying = ($hasPlan && $paidRecently && $coversCurrentPlan && ($daysLeft === null || $daysLeft > 0));
$hasPendingPayment = ($latestTxn && $latestTxn['status'] === 'Pending');
$hasRejectedPayment = ($latestTxn && $latestTxn['status'] === 'Failed');

// Service state shown on the status tracker: Active -> Overdue -> Disconnected
$serviceState = $client['account_status'];
if (!in_array($serviceState, ['Active', 'Overdue', 'Disconnected'], true)) {
    $serviceState = 'Active';
}
if ($serviceState === 'Active' && $daysLeft !== null && $daysLeft < 0) {
    $serviceState = 'Overdue';
}
$stateIndex = array_search($serviceState, ['Active', 'Overdue', 'Disconnected'], true);

$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($client['fullname'], 0, 1))
    : strtoupper(substr($client['fullname'], 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Portal - XREADYSAGE Mini ISP</title>
    <link rel="stylesheet" href="style.css?v=3.0">
</head>
<body>

<!-- Animated background orbs -->
<div class="bg"><i></i><i></i><i></i></div>

<!-- SVG brand sprite -->
<svg class="svg-sprite" width="0" height="0" aria-hidden="true">
    <defs>
        <linearGradient id="gg" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#6366f1"/>
            <stop offset=".55" stop-color="#3b82f6"/>
            <stop offset="1" stop-color="#14b8a6"/>
        </linearGradient>
    </defs>
    <symbol id="lg-m" viewBox="0 0 48 48">
        <rect width="48" height="48" rx="15" fill="url(#gg)"/>
        <path d="M11 17l20 20M31 17L11 37" stroke="#fff" stroke-width="5" stroke-linecap="round"/>
        <path d="M31 10a7 7 0 0 1 7 7" stroke="#fff" stroke-width="3.5" stroke-linecap="round" fill="none"/>
        <path d="M31 4.5a12.5 12.5 0 0 1 12.5 12.5" stroke="#fff" stroke-opacity=".55" stroke-width="3.5" stroke-linecap="round" fill="none"/>
    </symbol>
</svg>

<div class="app">

    <!-- Sidebar (desktop) -->
    <aside class="side gl">
        <a href="dashboard.php" class="brand">
            <svg class="lgo"><use href="#lg-m"/></svg>
            <div class="wm">
                <p><b>XREADY</b><span>SAGE</span></p>
                <small>MINI ISP</small>
            </div>
        </a>

        <nav>
            <button type="button" class="nv on" data-client-view="overview">
                <svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Overview
            </button>
            <a href="pay_bill.php" class="nv">
                <svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Pay Bill
            </a>
            <button type="button" class="nv" data-client-view="receipts">
                <svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg>Receipts
            </button>
            <a href="select_plan.php" class="nv">
                <svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>Plans
            </a>
            <a href="profile.php" class="nv">
                <svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg>Profile
            </a>
        </nav>

        <div class="sp"></div>

        <a href="logout.php" class="nv">
            <svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out
        </a>
    </aside>

    <main>
        <header class="top">
            <div>
                <h1 id="clientPageTitle">Overview</h1>
                <p><?= date('M d, Y') ?></p>
            </div>
            <div class="row gap-8">
                <a href="profile.php" class="usr" style="text-decoration:none; color:inherit;">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($client['fullname']) ?></b>
                        <small>Subscriber</small>
                    </div>
                </a>
                <a href="logout.php" class="so btn sm ghost" aria-label="Sign out">
                    <svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                </a>
            </div>
        </header>

        <section class="view">

            <?php if ($client['account_status'] === 'Disconnected'): ?>
                <div class="alert bad">
                    <h3>⚠️ Service Temporarily Disconnected</h3>
                    <p>Your broadband service has been disconnected due to an unpaid balance past the grace period date. Please submit a payment immediately to request reconnection.</p>
                </div>
            <?php elseif (!empty($client['disconnection_notice_sent']) && !$isDonePaying && $daysLeft !== null && $daysLeft < 0): ?>
                <div class="alert">
                    <strong>Notice of Disconnection:</strong> Your grace period has expired. Please settle your bill immediately to avoid account suspension.
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['subscribed']) && $_GET['subscribed'] === 'success'): ?>
                <div class="alert ok">Your subscription plan has been successfully updated!</div>
            <?php endif; ?>

            <?php if (isset($_GET['payment']) && $_GET['payment'] === 'success'): ?>
                <div class="alert ok">Payment recorded successfully! Reference updated in your transaction history.</div>
            <?php endif; ?>

            <!-- OVERVIEW PANE (Default View) -->
            <div data-client-pane="overview">
                <div class="grid2">

                    <!-- Current Plan & Billing -->
                    <div class="gl card hero2">
                        <?php if ($hasPlan): ?>
                            <div class="row start">
                                <span class="orb <?= htmlspecialchars($serviceState) ?>"></span>
                                <b><?= htmlspecialchars($serviceState) ?></b>
                                <?php if ($isDonePaying): ?>
                                    <span class="chip Completed">Paid &middot; Done Paying</span>
                                <?php elseif ($hasPendingPayment): ?>
                                    <span class="chip Pending">Payment Verifying</span>
                                <?php else: ?>
                                    <span class="chip Unpaid">Unpaid</span>
                                <?php endif; ?>
                                <span class="mut push-right">
                                    <?= htmlspecialchars($client['promo_name']) ?> &middot; <?= htmlspecialchars($client['speed_mbps']) ?> Mbps
                                </span>
                            </div>

                            <div class="trk">
                                <?php for ($i = 0; $i < 3; $i++): ?>
                                    <i class="<?= $i <= $stateIndex ? 'on ' . htmlspecialchars($serviceState) : '' ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <div class="row">
                                <small>Active</small>
                                <small>Overdue</small>
                                <small>Disconnected</small>
                            </div>

                            <div class="row bottom mt-18">
                                <div>
                                    <span class="lbl"><?= $isDonePaying ? 'Paid for current cycle' : 'Monthly bill' ?></span>
                                    <div class="big"><?= $isDonePaying ? '₱0.00' : '₱' . number_format($client['monthly_bill'], 2) ?></div>
                                </div>
                                <div class="text-right">
                                    <b>
                                        <?php if ($isDonePaying): ?>
                                            Done Paying
                                        <?php elseif ($daysLeft === null): ?>
                                            &mdash;
                                        <?php elseif ($daysLeft < 0): ?>
                                            <?= abs($daysLeft) ?> day(s) overdue
                                        <?php elseif ($daysLeft === 0): ?>
                                            Due today
                                        <?php else: ?>
                                            Due in <?= $daysLeft ?> day(s)
                                        <?php endif; ?>
                                    </b>
                                    <small><?= $isDonePaying ? 'Next due: ' : '' ?><?= date('M d, Y', strtotime($client['due_date'])) ?></small>
                                </div>
                            </div>

                            <?php if ($isDonePaying): ?>
                                <div class="alert ok">
                                    Payment verified &amp; accepted! You are all settled until <strong><?= date('M d, Y', strtotime($client['due_date'])) ?></strong>.
                                </div>
                            <?php elseif ($hasPendingPayment): ?>
                                <div class="alert">
                                    Your payment (Ref: <strong><?= htmlspecialchars($latestTxn['reference_number']) ?></strong>) is currently under admin review. Please wait for verification before submitting another payment.
                                </div>
                            <?php elseif ($hasRejectedPayment): ?>
                                <div class="alert bad">
                                    Your recent payment (Ref: <strong><?= htmlspecialchars($latestTxn['reference_number']) ?></strong>) was rejected. Please verify your GCash/Maya reference number and upload a clear proof screenshot.
                                </div>
                            <?php endif; ?>

                            <div class="tiles">
                                <?php if ($isDonePaying): ?>
                                    <a href="generate_receipt.php?id=<?= (int)$latestCompletedTxn['transaction_id'] ?>" target="_blank" rel="noopener" class="btn">Latest Receipt</a>
                                <?php elseif ($hasPendingPayment): ?>
                                    <button type="button" class="btn ghost" data-client-view="receipts">Verifying Payment...</button>
                                <?php else: ?>
                                    <a href="pay_bill.php" class="btn"><?= $hasRejectedPayment ? 'Resubmit Payment' : 'Pay Bill' ?></a>
                                <?php endif; ?>
                                <a href="select_plan.php" class="btn ghost">Change Plan</a>
                                <button type="button" class="btn ghost" data-client-view="receipts">Receipts</button>
                            </div>
                        <?php else: ?>
                            <div class="row start">
                                <span class="orb <?= htmlspecialchars($serviceState) ?>"></span>
                                <b><?= htmlspecialchars($serviceState) ?></b>
                            </div>
                            <h3 class="mt-14">No active subscription</h3>
                            <p class="mut">No active subscription found for this account. Choose a plan to get connected.</p>
                            <a href="select_plan.php" class="btn">Choose a Plan</a>
                        <?php endif; ?>
                    </div>

                    <!-- Account Overview -->
                    <div class="gl card">
                        <div class="row wrap">
                            <h3>Account Overview</h3>
                            <a href="profile.php" class="btn sm ghost">Edit Profile</a>
                        </div>
                        <ul class="kv">
                            <li><span>Account ID</span><b>#<?= htmlspecialchars($client['user_id']) ?></b></li>
                            <li><span>Email</span><b><?= htmlspecialchars($client['email']) ?></b></li>
                            <li>
                                <span>Account Status</span>
                                <b><span class="chip <?= htmlspecialchars($serviceState) ?>"><?= htmlspecialchars($serviceState) ?></span></b>
                            </li>
                            <?php if ($hasPlan): ?>
                                <li><span>Plan</span><b><?= htmlspecialchars($client['promo_name']) ?></b></li>
                                <li><span>Speed</span><b><?= htmlspecialchars($client['speed_mbps']) ?> Mbps</b></li>
                                <li><span>Billing Status</span><b><?= $isDonePaying ? '<span class="chip Completed">Done Paying</span>' : '<span class="chip Unpaid">Due ₱' . number_format($client['monthly_bill'], 2) . '</span>' ?></b></li>
                                <li><span><?= $isDonePaying ? 'Next Due Date' : 'Due Date' ?></span><b><?= date('M d, Y', strtotime($client['due_date'])) ?></b></li>
                                <li>
                                    <span>Grace Until Date</span>
                                    <b>
                                        <span class="text-danger"><?= date('M d, Y', strtotime($client['grace_until_date'])) ?></span>
                                        <small>(+<?= htmlspecialchars($client['grace_days']) ?> Days)</small>
                                    </b>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- RECEIPTS PANE (Hidden until Receipts is clicked) -->
            <section id="history" class="gl card section-card" data-client-pane="receipts" hidden>
                <div class="row wrap">
                    <div>
                        <h3>Transaction &amp; Receipt History</h3>
                        <small>View your payment submissions and download official receipts.</small>
                    </div>
                    <button type="button" class="btn sm ghost" data-client-view="overview">&larr; Back to Overview</button>
                </div>

                <?php if (!empty($transactions)): ?>
                    <div class="table-wrapper">
                        <table class="data-table stack">
                            <thead>
                                <tr>
                                    <th>Ref Number</th>
                                    <th>Date &amp; Time</th>
                                    <th>Method</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transactions as $txn): ?>
                                    <tr>
                                        <td data-l="Ref Number"><strong><?= htmlspecialchars($txn['reference_number']) ?></strong></td>
                                        <td data-l="Date &amp; Time"><?= date('M d, Y - h:i A', strtotime($txn['created_at'])) ?></td>
                                        <td data-l="Method"><?= htmlspecialchars($txn['payment_method']) ?></td>
                                        <td data-l="Amount">₱<?= number_format($txn['amount'], 2) ?></td>
                                        <td data-l="Status">
                                            <span class="chip <?= htmlspecialchars($txn['status']) ?>">
                                                <?= htmlspecialchars($txn['status']) ?>
                                            </span>
                                        </td>
                                        <td class="r">
                                            <?php if ($txn['status'] === 'Completed'): ?>
                                                <a href="generate_receipt.php?id=<?= (int)$txn['transaction_id'] ?>" target="_blank" rel="noopener" class="btn sm ghost">View Receipt</a>
                                            <?php elseif ($txn['status'] === 'Failed'): ?>
                                                <span class="mut">Payment rejected</span>
                                            <?php else: ?>
                                                <span class="mut">Pending Approval</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="mut">No payment receipts found.</p>
                <?php endif; ?>
            </section>

        </section>
    </main>

    <!-- Bottom navigation (mobile) -->
    <nav class="bnav gl">
        <button type="button" class="bn on" data-client-view="overview">
            <svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span>
        </button>
        <a href="pay_bill.php" class="bn">
            <svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Pay</span>
        </a>
        <button type="button" class="bn" data-client-view="receipts">
            <svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><span>Receipts</span>
        </button>
        <a href="select_plan.php" class="bn">
            <svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg><span>Plans</span>
        </a>
        <a href="profile.php" class="bn">
            <svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg><span>Profile</span>
        </a>
    </nav>

</div>

<script src="script.js?v=1.0"></script>
<script>
(function () {
    const titles = {
        overview: 'Overview',
        receipts: 'Receipts & History'
    };

    const panes = document.querySelectorAll('[data-client-pane]');
    const triggers = document.querySelectorAll('[data-client-view]');
    const titleEl = document.getElementById('clientPageTitle');

    function setClientView(view) {
        if (!titles[view]) view = 'overview';
        titleEl.textContent = titles[view];

        panes.forEach(function (pane) {
            pane.hidden = pane.getAttribute('data-client-pane') !== view;
        });

        triggers.forEach(function (btn) {
            if (btn.classList.contains('nv') || btn.classList.contains('bn')) {
                btn.classList.toggle('on', btn.getAttribute('data-client-view') === view);
            }
        });

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    triggers.forEach(function (btn) {
        btn.addEventListener('click', function () {
            setClientView(btn.getAttribute('data-client-view'));
        });
    });

    if (window.location.hash === '#history') {
        setClientView('receipts');
    } else {
        setClientView('overview');
    }
})();
</script>
</body>
</html>