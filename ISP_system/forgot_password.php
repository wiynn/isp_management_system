<?php
session_start();
require_once 'db.php';
require_once 'mailer.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!empty($email)) {
        try {
            $stmt = $pdo->prepare("SELECT user_id, fullname, email FROM users WHERE email = :email");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user) {
                $reset_token = bin2hex(random_bytes(16));
                
                $update = $pdo->prepare("
                    UPDATE users 
                    SET reset_token = :token, 
                        reset_token_expires = NOW() + INTERVAL '1 hour' 
                    WHERE user_id = :uid
                ");
                $update->execute([':token' => $reset_token, ':uid' => $user['user_id']]);

                $baseUrl = getIspBaseUrl();
                $reset_link = $baseUrl . "/reset_password.php?token=" . urlencode($reset_token);
                $recipientName = $user['fullname'] ?: 'Subscriber';

                $sent = sendIspEmail(
                    $user['email'],
                    $recipientName,
                    "Reset Your XREADYSAGE Mini ISP Password",
                    "Password Reset Request",
                    "Hi <strong>" . htmlspecialchars($recipientName) . "</strong>,<br><br>We received a request to reset the password for your XREADYSAGE Mini ISP account. Click the button below to set a new password. This link will expire in <strong>1 hour</strong>.<br><br><span style='font-size:12px;color:#64748b;'>Or copy and paste this link into your browser:<br>{$reset_link}</span>",
                    "Reset Password",
                    $reset_link
                );

                if ($sent) {
                    $message = "A password reset link has been sent to <strong>" . htmlspecialchars($user['email']) . "</strong>. Please check your inbox (and Spam folder).";
                } else {
                    $message = "Password reset link generated: <br><a href='{$reset_link}' target='_blank' class='link-primary'>Click here to reset password</a>";
                }
            } else {
                $error = "No account found with that email address.";
            }
        } catch (\PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - XREADYSAGE Mini ISP</title>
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
        <h2 class="mt-20">Reset Password</h2>
        <p class="mut mb-15">Enter your account email to receive a password reset link.</p>

        <?php if ($message): ?>
            <div class="alert ok"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert bad"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form action="forgot_password.php" method="POST">
            <label>Registered Email
                <input type="email" name="email" required>
            </label>
            <button type="submit" class="btn">Send Reset Link</button>
        </form>

        <p class="hint"><a href="login.php">&larr; Back to Login</a></p>
    </div>
</div>

</body>
</html>