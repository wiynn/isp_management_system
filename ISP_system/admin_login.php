<?php
session_start();
require_once 'db.php';

// 1. Auto-Redirect if Admin is already logged in
if (isset($_SESSION['user_id']) && isset($_SESSION['user_role']) &&$_SESSION['user_role'] === 'admin') {
    header("Location: admin_dashboard.php");
    exit;
}

// 2. Clear Session if non-admin role tries to load admin login page
if (isset($_SESSION['user_role']) &&$_SESSION['user_role'] !== 'admin') {
    session_unset();
    session_destroy();
    session_start();
}

$error = '';

// 3. Handle Admin Authentication
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password =$_POST['password'];

    if (!empty($email) && !empty($password)) {
        try {
            // Restrict query explicitly to admin role
            $stmt =$pdo->prepare("SELECT user_id, fullname, email, password, role FROM users WHERE email = :email AND role = 'admin'");
            $stmt->execute([':email' =>$email]);
            $admin =$stmt->fetch();

            // Verify password using password_verify
            if ($admin && password_verify($password,$admin['password'])) {
                // Regenerate session ID to prevent session fixation attacks
                session_regenerate_id(true);

                $_SESSION['user_id'] =$admin['user_id'];
                $_SESSION['user_role'] =$admin['role'];
                $_SESSION['fullname'] =$admin['fullname'];

                header("Location: admin_dashboard.php");
                exit;
            } else {
                $error = "Access denied. Invalid administrator credentials.";
            }
        } catch (\PDOException $e) {$error = "Database error: " . $e->getMessage();
        }
    } else {
        $error = "Please fill in all fields.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal Login - XREADYSAGE Mini ISP</title>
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

    <div class="gl fm">
        <div class="seg"><a href="login.php">Client</a><a href="register.php">Sign up</a><a href="admin_login.php" class="on">Admin</a></div>
        <h2>Administrator Access</h2>
        <p class="mut mb-15">ISP Management Control Panel</p>

        <?php if ($error): ?>
            <div class="alert bad"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form action="admin_login.php" method="POST">
            <label>Admin Email
                <input type="email" name="email" placeholder="admin@isp.com" required>
            </label>
            <label>Password
                <input type="password" name="password" placeholder="Enter admin password" required>
            </label>
            <button type="submit" class="btn">Login to Admin Panel</button>
        </form>

        <p class="hint"><a href="login.php">&larr; Back to Client Login</a></p>
    </div>
</div>

</body>
</html>
