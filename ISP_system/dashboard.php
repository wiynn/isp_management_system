<?php
session_start();
require_once 'db.php';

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

// 5. Display-only helpers for the new UI (no database changes)
$hasPlan = !empty($client['promo_name']);

// Days until due (negative = past due)
$daysLeft = null;
if ($hasPlan && !empty($client['due_date'])) {
    $daysLeft = (int)(new DateTime('today'))->diff(new DateTime($client['due_date']))->format('%r%a');
}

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
            <a href="dashboard.php" class="nv on">
                <svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Overview
            </a>
            <a href="pay_bill.php" class="nv">
                <svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Pay Bill
            </a>
            <a href="#history" class="nv">
                <svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg>Receipts
            </a>
            <a href="select_plan.php" class="nv">
                <svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>Plans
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
                <h1>Overview</h1>
                <p><?= date('M d, Y') ?></p>
            </div>
            <div class="row gap-8">
                <div class="usr">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($client['fullname']) ?></b>
                        <small>Subscriber</small>
                    </div>
                </div>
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
            <?php elseif (!empty($client['disconnection_notice_sent'])): ?>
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

            <div class="grid2">

                <!-- Current Plan & Billing -->
                <div class="gl card hero2">
                    <?php if ($hasPlan): ?>
                        <div class="row start">
                            <span class="orb <?= htmlspecialchars($serviceState) ?>"></span>
                            <b><?= htmlspecialchars($serviceState) ?></b>
                            <span class="mut push-right">
                                <?= htmlspecialchars($client['promo_name']) ?> · <?= htmlspecialchars($client['speed_mbps']) ?> Mbps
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
                                <span class="lbl">Monthly bill</span>
                                <div class="big">₱<?= number_format($client['monthly_bill'], 2) ?></div>
                            </div>
                            <div class="text-right">
                                <b>
                                    <?php if ($daysLeft === null): ?>
                                        &mdash;
                                    <?php elseif ($daysLeft < 0): ?>
                                        <?= abs($daysLeft) ?> day(s) overdue
                                    <?php elseif ($daysLeft === 0): ?>
                                        Due today
                                    <?php else: ?>
                                        Due in <?= $daysLeft ?> day(s)
                                    <?php endif; ?>
                                </b>
                                <small><?= date('M d, Y', strtotime($client['due_date'])) ?></small>
                            </div>
                        </div>

                        <div class="tiles">
                            <a href="pay_bill.php" class="btn">Pay Bill</a>
                            <a href="select_plan.php" class="btn ghost">Change Plan</a>
                            <a href="#history" class="btn ghost">Receipts</a>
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
                    <h3>Account Overview</h3>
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
                            <li><span>Due Date</span><b><?= date('M d, Y', strtotime($client['due_date'])) ?></b></li>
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

            <!-- Transaction & Receipt History -->
            <section id="history" class="gl card section-card">
                <h3>Transaction &amp; Receipt History</h3>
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
        <a href="dashboard.php" class="bn on">
            <svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span>
        </a>
        <a href="pay_bill.php" class="bn">
            <svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Pay</span>
        </a>
        <a href="#history" class="bn">
            <svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><span>Receipts</span>
        </a>
        <a href="select_plan.php" class="bn">
            <svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg><span>Plans</span>
        </a>
    </nav>

</div>

<script src="script.js?v=1.0"></script>
</body>
</html>
