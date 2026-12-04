<?php
session_start();
require_once 'db.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$success = '';
$validUser = null;

// Validate token on page load and form submission
if ($token !== '') {
    try {
        $stmt = $pdo->prepare("
            SELECT user_id, email 
            FROM users 
            WHERE reset_token = :token 
              AND reset_token_expires > NOW()
        ");
        $stmt->execute([':token' => $token]);
        $validUser = $stmt->fetch();

        if (!$validUser) {
            $error = "This password reset link is invalid or has expired. Please request a new one.";
        }
    } catch (\PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
} else {
    $error = "Missing password reset token.";
}

// Handle new password submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validUser) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (strlen($new_password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        try {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("
                UPDATE users 
                SET password = :password, 
                    reset_token = NULL, 
                    reset_token_expires = NULL 
                WHERE user_id = :uid
            ");
            $upd->execute([
                ':password' => $hashed,
                ':uid'      => $validUser['user_id']
            ]);

            $success = "Your password has been reset successfully! You can now sign in with your new password.";
            $validUser = null; // Hide form after successful reset
        } catch (\PDOException $e) {
            $error = "Failed to reset password: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set New Password - XREADYSAGE Mini ISP</title>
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

<div class="auth solo">
    <div class="gl fm">
        <a href="index.php" class="brand">
            <svg class="lgo"><use href="#lg-m"/></svg>
            <div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
        </a>
        <h2 class="mt-20">Set New Password</h2>
        <p class="mut mb-15">Create a strong new password for your account.</p>

        <?php if ($success): ?>
            <div class="alert ok"><?= htmlspecialchars($success) ?></div>
            <a href="login.php" class="btn block">Go to Login</a>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert bad"><?= htmlspecialchars($error) ?></div>
            <p class="hint"><a href="forgot_password.php">Request a new reset link</a></p>
        <?php endif; ?>

        <?php if ($validUser && !$success): ?>
            <form action="reset_password.php" method="POST">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <label>New Password (min. 6 characters)
                    <input type="password" name="new_password" required>
                </label>
                <label>Confirm New Password
                    <input type="password" name="confirm_password" required>
                </label>
                <button type="submit" class="btn">Update Password</button>
            </form>
        <?php endif; ?>

        <p class="hint"><a href="login.php">&larr; Back to Login</a></p>
    </div>
</div>

</body>
</html>