<?php
session_start();
require_once 'db.php';

// Security Check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle Plan Selection Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['promo_id'])) {
    $promo_id = (int)$_POST['promo_id'];

    try {
        // Get details of the selected promo using promos_id
        $stmt = $pdo->prepare("SELECT price FROM promos WHERE promos_id = :id");
        $stmt->execute([':id' => $promo_id]);
        $promo = $stmt->fetch();

        if ($promo) {
            $monthly_bill = $promo['price'];
            $due_date = date('Y-m-d', strtotime('+30 days')); // Due in 30 days

            // Check if user already has an active subscription
            $checkStmt = $pdo->prepare("SELECT subscriptions_id FROM subscriptions WHERE user_id = :user_id");
            $checkStmt->execute([':user_id' => $user_id]);
            $existingSub = $checkStmt->fetch();

            if ($existingSub) {
                // Update existing subscription
                $updateSql = "UPDATE subscriptions 
                              SET promo_id = :promo_id, monthly_bill = :monthly_bill, due_date = :due_date 
                              WHERE user_id = :user_id";
                $updateStmt = $pdo->prepare($updateSql);
                $updateStmt->execute([
                    ':promo_id'     => $promo_id,
                    ':monthly_bill' => $monthly_bill,
                    ':due_date'     => $due_date,
                    ':user_id'      => $user_id
                ]);
            } else {
                // Insert new subscription record
                $insertSql = "INSERT INTO subscriptions (user_id, promo_id, monthly_bill, due_date, grace_days, grace_notice_sent, disconnection_notice_sent) 
                              VALUES (:user_id, :promo_id, :monthly_bill, :due_date, 3, false, false)";
                $insertStmt = $pdo->prepare($insertSql);
                $insertStmt->execute([
                    ':user_id'      => $user_id,
                    ':promo_id'     => $promo_id,
                    ':monthly_bill' => $monthly_bill,
                    ':due_date'     => $due_date
                ]);
            }

            header("Location: dashboard.php?subscribed=success");
            exit;
        } else {
            $error = "Selected promo does not exist.";
        }
    } catch (\PDOException $e) {
        $error = "Failed to subscribe: " . $e->getMessage();
    }
}

// Fetch all available promos from PostgreSQL using promos_id
$promos = $pdo->query("SELECT * FROM promos ORDER BY price ASC")->fetchAll();

// Current plan (used only to highlight it in the list)
$currentPromoId = 0;
try {
    $curStmt = $pdo->prepare("SELECT promo_id FROM subscriptions WHERE user_id = :user_id");
    $curStmt->execute([':user_id' => $user_id]);
    $currentPromoId = (int)$curStmt->fetchColumn();
} catch (\PDOException $e) {
    $currentPromoId = 0;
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
    <title>Select Subscription Plan - XREADYSAGE Mini ISP</title>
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
<div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
</a>
        <nav>
<a href="dashboard.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Overview</a>
<a href="pay_bill.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Pay Bill</a>
<a href="dashboard.php#history" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg>Receipts</a>
<a href="select_plan.php" class="nv on"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>Plans</a>
        </nav>
        <div class="sp"></div>
        <a href="logout.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out</a>
    </aside>

    <main>
        <header class="top">
            <div>
                <h1>Available Plans</h1>
                <p><?= date('M d, Y') ?></p>
            </div>
            <div class="row gap-8">
                <div class="usr">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($displayName) ?></b>
                        <small>Subscriber</small>
                    </div>
                </div>
                <a href="logout.php" class="so btn sm ghost" aria-label="Sign out"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg></a>
            </div>
        </header>

        <section class="view">
            <?php if ($error): ?>
                <div class="alert bad"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="plans">
                <?php foreach ($promos as $p): ?>
                    <?php $isCurrent = ((int)$p['promos_id'] === $currentPromoId); ?>
                    <div class="gl card plan <?= $isCurrent ? 'cur' : '' ?>">
                        <span class="spd"><?= htmlspecialchars($p['speed_mbps']) ?><small>Mbps</small></span>
                        <h3><?= htmlspecialchars($p['name']) ?></h3>
                        <p class="mut"><?= htmlspecialchars($p['description']) ?></p>
                        <div class="big sm">₱<?= number_format($p['price'], 2) ?><small>/month</small></div>

                        <?php if ($isCurrent): ?>
                            <button type="button" class="btn ghost" disabled>Current plan</button>
                        <?php else: ?>
                            <form action="select_plan.php" method="POST">
                                <input type="hidden" name="promo_id" value="<?= htmlspecialchars($p['promos_id']) ?>">
                                <button type="submit" class="btn block">Subscribe Now</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <!-- Bottom navigation (mobile) -->
    <nav class="bnav gl">
<a href="dashboard.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span></a>
<a href="pay_bill.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Pay</span></a>
<a href="dashboard.php#history" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><span>Receipts</span></a>
<a href="select_plan.php" class="bn on"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg><span>Plans</span></a>
    </nav>
</div>

</body>
</html>
