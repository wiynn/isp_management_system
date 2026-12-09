<?php
session_start();
require_once 'db.php';

// Security Check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    header("Location: admin_dashboard.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$error = '';

try {
    // Fetch available promos
    $promos = $pdo->query("SELECT promos_id, name, speed_mbps, price, description FROM promos ORDER BY price ASC")->fetchAll();

    // Fetch current subscription (if any)
    $subStmt = $pdo->prepare("SELECT subscriptions_id, promo_id, monthly_bill, due_date, status FROM subscriptions WHERE user_id = :uid");
    $subStmt->execute([':uid' => $user_id]);
    $currentSub = $subStmt->fetch();
} catch (\PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// Handle Plan Selection / Plan Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['promo_id'])) {
    $promo_id = (int)$_POST['promo_id'];

    if ($currentSub && (int)$currentSub['promo_id'] === $promo_id) {
        $error = "You are already subscribed to this plan.";
    } else {
        try {
            $pStmt = $pdo->prepare("SELECT promos_id, name, price FROM promos WHERE promos_id = :pid");
            $pStmt->execute([':pid' => $promo_id]);
            $selectedPromo = $pStmt->fetch();

            if (!$selectedPromo) {
                $error = "Selected plan was not found.";
            } else {
                if ($currentSub) {
                    // Existing subscriber switching plans: apply new rate and set due_date = CURRENT_DATE so payment is required
                    $upd = $pdo->prepare("
                        UPDATE subscriptions
                        SET promo_id = :pid,
                            monthly_bill = :bill,
                            due_date = CURRENT_DATE,
                            grace_notice_sent = false,
                            disconnection_notice_sent = false
                        WHERE user_id = :uid
                    ");
                    $upd->execute([
                        ':pid'  => $selectedPromo['promos_id'],
                        ':bill' => $selectedPromo['price'],
                        ':uid'  => $user_id
                    ]);
                } else {
                    // First-time plan selection: create subscription due today so client pays to activate cycle
                    $ins = $pdo->prepare("
                        INSERT INTO subscriptions (user_id, promo_id, monthly_bill, due_date, grace_days, status)
                        VALUES (:uid, :pid, :bill, CURRENT_DATE, 5, 'Active')
                    ");
                    $ins->execute([
                        ':uid'  => $user_id,
                        ':pid'  => $selectedPromo['promos_id'],
                        ':bill' => $selectedPromo['price']
                    ]);
                }

                // Route directly to Pay Bill so the new plan rate must be paid
                header("Location: pay_bill.php?plan_changed=1");
                exit;
            }
        } catch (\PDOException $e) {
            $error = "Failed to update subscription plan: " . $e->getMessage();
        }
    }
}

$displayName = $_SESSION['fullname'] ?? 'Subscriber';
$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($displayName, 0, 1))
    : strtoupper(substr($displayName, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Internet Plans - XREADYSAGE Mini ISP</title>
    <link rel="stylesheet" href="style.css?v=3.0">
</head>
<body>

<div class="bg"><i></i><i></i><i></i></div>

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

    <aside class="side gl">
        <a href="dashboard.php" class="brand">
            <svg class="lgo"><use href="#lg-m"/></svg>
            <div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
        </a>
        <nav>
            <a href="dashboard.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Overview</a>
            <a href="pay_bill.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Pay Bill</a>
            <a href="dashboard.php#history" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg>Receipts</a>
            <a href="select_plan.php" class="nv on"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>Plans</a>
            <a href="profile.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg>Profile</a>
        </nav>
        <div class="sp"></div>
        <a href="logout.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out</a>
    </aside>

    <main>
        <header class="top">
            <div>
                <h1>Internet Plans</h1>
                <p><?= date('M d, Y') ?></p>
            </div>
            <div class="row gap-8">
                <a href="profile.php" class="usr" style="text-decoration:none; color:inherit;">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($displayName) ?></b>
                        <small>Subscriber</small>
                    </div>
                </a>
                <a href="logout.php" class="so btn sm ghost" aria-label="Sign out"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg></a>
            </div>
        </header>

        <section class="view">
            <?php if ($error): ?>
                <div class="alert bad"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="alert">
                <strong>Note:</strong> Selecting or switching to a new internet plan will update your monthly rate and redirect you to <strong>Pay Bill</strong> to settle the new plan cycle.
            </div>

            <div class="plans">
                <?php foreach ($promos as $promo): ?>
                    <?php $isCurrent = ($currentSub && (int)$currentSub['promo_id'] === (int)$promo['promos_id']); ?>
                    <div class="gl card plan <?= $isCurrent ? 'feat' : '' ?>">
                        <div class="row">
                            <span class="badge"><?= htmlspecialchars($promo['speed_mbps']) ?> Mbps</span>
                            <?php if ($isCurrent): ?>
                                <span class="chip Completed">Current Plan</span>
                            <?php endif; ?>
                        </div>
                        <h3><?= htmlspecialchars($promo['name']) ?></h3>
                        <div class="price">₱<?= number_format($promo['price'], 2) ?> <small>/ month</small></div>
                        <p class="mut"><?= htmlspecialchars($promo['description']) ?></p>

                        <?php if ($isCurrent): ?>
                            <button type="button" class="btn block ghost" disabled>Active Plan</button>
                        <?php else: ?>
                            <form action="select_plan.php" method="POST">
                                <input type="hidden" name="promo_id" value="<?= (int)$promo['promos_id'] ?>">
                                <button type="submit" class="btn block">
                                    <?= $currentSub ? 'Switch & Pay ₱' . number_format($promo['price'], 0) : 'Avail & Pay ₱' . number_format($promo['price'], 0) ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <nav class="bnav gl">
        <a href="dashboard.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span></a>
        <a href="pay_bill.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Pay</span></a>
        <a href="dashboard.php#history" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><span>Receipts</span></a>
        <a href="select_plan.php" class="bn on"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg><span>Plans</span></a>
        <a href="profile.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg><span>Profile</span></a>
    </nav>
</div>

<script src="script.js?v=1.0"></script>
</body>
</html>