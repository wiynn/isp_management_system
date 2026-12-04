<?php
session_start();
require_once 'db.php';

$inquiry_sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_inquiry'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $message = trim($_POST['message']);

    if (!empty($name) && !empty($email) && !empty($message)) {
        $inquiry_sent = true;
    } else {
        $error = 'Please fill in all inquiry fields.';
    }
}

// Fetch available promos for display
$promos = $pdo->query("SELECT * FROM promos ORDER BY price ASC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XREADYSAGE Mini ISP - Welcome</title>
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

<header class="topnav gl">
    <a href="index.php" class="brand">
        <svg class="lgo"><use href="#lg-m"/></svg>
        <div class="wm">
            <p><b>XREADY</b><span>SAGE</span></p>
            <small>MINI ISP</small>
        </div>
    </a>
    <nav class="nav-links">
        <a href="#about" class="nav-item">About Us</a>
        <a href="#plans" class="nav-item">Plans</a>
        <a href="#inquiry" class="nav-item">Inquire</a>
        <a href="login.php" class="btn sm ghost">Client Login</a>
        <a href="register.php" class="btn sm">Register</a>
    </nav>
</header>

<div class="landing-container">

    <!-- Hero -->
    <section class="auth compact">
        <div class="hero">
            <span class="lbl">HIGH-SPEED FIBER INTERNET</span>
            <h1>Internet billing,<br>made effortless.</h1>
            <p>Track payments, monitor your account and stay connected with real-time billing, flexible payment verification and instant receipts.</p>
            <div class="pills">
                <span>Auto reminders</span>
                <span>Grace-period automation</span>
                <span>Instant receipts</span>
            </div>
            <div class="cta-row">
                <a href="register.php" class="btn">Get connected</a>
                <a href="#plans" class="btn ghost">View plans</a>
            </div>
        </div>

        <div class="gl fm">
            <h2>Manage your connection</h2>
            <p class="mut mb-20">Sign in to pay your bill, change your plan and download official receipts.</p>
            <a href="login.php" class="btn">Client Login</a>
            <a href="register.php" class="btn ghost mt-15">Create an account</a>
        </div>
    </section>

    <!-- About Us Section -->
    <section id="about" class="gl card section-card">
        <h3>About Us</h3>
        <p class="mut">We are a high-speed fiber internet service provider dedicated to bringing stable, unlimited broadband connectivity to homes and businesses. Our automated management portal ensures real-time account tracking, flexible payment verification, and uninterrupted service support.</p>
    </section>

    <!-- Broadband Plans Preview -->
    <section id="plans" class="section-card">
        <div class="sec-head">
            <h3>Our Internet Plans</h3>
            <p class="mut">Pick the speed that fits your household.</p>
        </div>
        <div class="plans">
            <?php foreach ($promos as $promo): ?>
                <div class="gl card plan">
                    <span class="spd"><?= htmlspecialchars($promo['speed_mbps']) ?><small>Mbps</small></span>
                    <h3><?= htmlspecialchars($promo['name']) ?></h3>
                    <p class="mut"><?= htmlspecialchars($promo['description']) ?></p>
                    <div class="big sm">₱<?= number_format($promo['price'], 2) ?><small>/month</small></div>
                    <a href="register.php" class="btn">Choose plan</a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Plan & General Inquiry Form -->
    <section id="inquiry" class="gl card section-card">
        <h3>Submit an Inquiry</h3>
        <p class="mut mb-15">Questions about coverage or plans? Send us a message.</p>

        <?php if ($inquiry_sent): ?>
            <div class="alert ok">Thank you for reaching out! Our support team will respond to your email shortly.</div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert bad"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form action="index.php#inquiry" method="POST" class="mt-15">
            <div class="form-grid">
                <label>Full Name
                    <input type="text" name="name" required>
                </label>
                <label>Email Address
                    <input type="email" name="email" required>
                </label>
                <label class="span2">Inquiry / Message
                    <textarea name="message" required></textarea>
                </label>
            </div>
            <button type="submit" name="send_inquiry" class="btn">Send Inquiry</button>
        </form>
    </section>

    <footer class="foot">&copy; <?= date('Y') ?> XREADYSAGE Mini ISP</footer>
</div>

</body>
</html>
