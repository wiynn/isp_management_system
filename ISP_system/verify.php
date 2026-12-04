<?php
require_once 'db.php';

$message = '';$error = '';

if (isset($_GET['token'])) {
    $token =$_GET['token'];

    try {
        $stmt =$pdo->prepare("SELECT user_id FROM users WHERE verification_token = :token");
        $stmt->execute([':token' =>$token]);
        $user =$stmt->fetch();

        if ($user) {
            $update =$pdo->prepare("UPDATE users SET is_verified = true, verification_token = NULL WHERE user_id = :id");
            $update->execute([':id' => $user['user_id']]);$message = "Your email has been verified successfully! You can now log in.";
        } else {
            $error = "Invalid or expired verification token.";
        }
    } catch (\PDOException $e) {$error = "Database error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification - XREADYSAGE Mini ISP</title>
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
    <div class="gl fm text-center">
        <div class="row start mb-15"><a href="index.php" class="brand">
<svg class="lgo"><use href="#lg-m"/></svg>
<div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
</a></div>
        <?php if ($message): ?>
            <svg class="tick" viewBox="0 0 52 52"><circle cx="26" cy="26" r="24"/><path d="M15 27l8 8 14-16"/></svg>
            <h2 class="text-success">Verification Complete</h2>
            <p class="mut mb-15"><?= htmlspecialchars($message) ?></p>
            <a href="login.php" class="btn">Go to Login</a>
        <?php else: ?>
            <h2 class="text-danger">Verification Failed</h2>
            <p class="mut mb-15"><?= htmlspecialchars($error) ?></p>
            <a href="register.php" class="btn ghost">Back to Registration</a>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
