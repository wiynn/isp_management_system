<?php
session_start();
require_once 'db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        try {
            // Check if email already exists
            $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :email");
            $checkStmt->execute([':email' => $email]);
            
            if ($checkStmt->fetch()) {
                $error = "Email is already registered.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $verification_token = bin2hex(random_bytes(16));

                // Insert User Record with Verification Token
                $stmt = $pdo->prepare("
                    INSERT INTO users (fullname, email, phone, address, password, role, status, verification_token, is_verified) 
                    VALUES (:fullname, :email, :phone, :address, :password, 'client', 'Active', :token, false)
                ");
                $stmt->execute([
                    ':fullname' => $fullname,
                    ':email'    => $email,
                    ':phone'    => $phone,
                    ':address'  => $address,
                    ':password' => $hashed_password,
                    ':token'    => $verification_token
                ]);

                // Verification Link (In local environment, simulating email sent)
                $verify_link = "http://localhost/ISP_system/verify.php?token=" . $verification_token;
                
                $success = "Registration successful! <br>A confirmation link was simulated: <a href='{$verify_link}' target='_blank' class='link-primary'>Click here to verify your account</a>";
            }
        } catch (\PDOException $e) {
            $error = "Registration failed: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Registration - XREADYSAGE Mini ISP</title>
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

<div class="auth">
    <section class="hero">
            <a href="index.php" class="brand">
<svg class="lgo"><use href="#lg-m"/></svg>
<div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
</a>
            <h1>Internet billing,<br>made effortless.</h1>
            <p>Track payments, monitor overdue accounts and keep every subscriber informed from one calm dashboard.</p>
            <div class="pills"><span>Auto reminders</span><span>Grace-period automation</span><span>Instant receipts</span></div>
        </section>

    <div class="gl fm wide">
        <div class="seg"><a href="login.php">Client</a><a href="register.php" class="on">Sign up</a><a href="admin_login.php">Admin</a></div>
        <h2>Create your account</h2>

        <?php if ($error): ?>
            <div class="alert bad"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert ok"><?= $success ?></div>
        <?php endif; ?>

        <form action="register.php" method="POST">
            <div class="form-grid">
                <label>Full Name
                    <input type="text" name="fullname" required>
                </label>
                <label>Email Address
                    <input type="email" name="email" required>
                </label>
                <label>Phone Number
                    <input type="text" name="phone" placeholder="09123456789" required>
                </label>
                <label class="span2">Installation Address
                    <textarea name="address" rows="2" required></textarea>
                </label>
                <label>Password
                    <input type="password" name="password" required>
                </label>
                <label>Confirm Password
                    <input type="password" name="confirm_password" required>
                </label>
            </div>
            <button type="submit" class="btn">Register Account</button>
        </form>

        <p class="hint">Already have an account? <a href="login.php">Login here</a></p>
    </div>
</div>

<script src="script.js?v=1.0"></script>
</body>
</html>
