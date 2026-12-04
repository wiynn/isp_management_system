<?php
session_start();
require_once 'db.php';

$error = '';
$success = '';

/**
 * Send real verification email via Brevo HTTP API (works on Render free tier).
 * Falls back gracefully if BREVO_API_KEY is not configured yet.
 */
function sendRealVerificationEmail(string $toEmail, string $toName, string $verifyLink): bool {
    $apiKey = getenv('BREVO_API_KEY');
    $senderEmail = getenv('SENDER_EMAIL');
    if (empty($apiKey) || empty($senderEmail)) {
        return false;
    }

    $payload = [
        'sender' => ['name' => 'XREADYSAGE Mini ISP', 'email' => $senderEmail],
        'to' => [['email' => $toEmail, 'name' => $toName]],
        'subject' => 'Verify your XREADYSAGE ISP account',
        'htmlContent' => "
            <div style='font-family:Inter,Arial,sans-serif;max-width:480px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:16px;'>
                <h2 style='color:#10203f;margin-bottom:8px;'>Welcome, " . htmlspecialchars($toName) . "!</h2>
                <p style='color:#475569;font-size:14px;'>Please verify your email address to activate your XREADYSAGE Mini ISP account and sign in:</p>
                <p style='margin:24px 0;'>
                    <a href='{$verifyLink}' style='display:inline-block;padding:12px 24px;background:#3b82f6;color:#ffffff;text-decoration:none;border-radius:12px;font-weight:600;'>Verify Email Address</a>
                </p>
                <p style='color:#64748b;font-size:12px;'>Or copy and paste this link into your browser:<br>{$verifyLink}</p>
            </div>
        "
    ];

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'content-type: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode($payload)
    ]);
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $httpCode >= 200 && $httpCode < 300;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstname = trim($_POST['firstname']);
    $lastname = trim($_POST['lastname']);
    $fullname = trim($firstname . ' ' . $lastname);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif ($password !== $confirm_password) {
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

                // Insert User Record with firstname, lastname, fullname & Verification Token
                $stmt = $pdo->prepare("
                    INSERT INTO users (firstname, lastname, fullname, email, phone, address, password, role, status, verification_token, is_verified) 
                    VALUES (:firstname, :lastname, :fullname, :email, :phone, :address, :password, 'client', 'Active', :token, false)
                ");
                $stmt->execute([
                    ':firstname' => $firstname,
                    ':lastname'  => $lastname,
                    ':fullname'  => $fullname,
                    ':email'     => $email,
                    ':phone'     => $phone,
                    ':address'   => $address,
                    ':password'  => $hashed_password,
                    ':token'     => $verification_token
                ]);

                // Build Verification URL automatically from APP_URL or current host
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $defaultBase = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
                $baseUrl = rtrim(getenv('APP_URL') ?: $defaultBase, '/');
                $verify_link = $baseUrl . "/verify.php?token=" . urlencode($verification_token);

                if (sendRealVerificationEmail($email, $fullname, $verify_link)) {
                    $success = "Registration successful! Please check your inbox (and Spam folder) at <strong>" . htmlspecialchars($email) . "</strong> and click the verification link before signing in.";
                } else {
                    $success = "Registration successful! <br>Click to verify your account: <a href='{$verify_link}' target='_blank' class='link-primary'>Verify Email Now</a>";
                }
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
                <label>First Name
                    <input type="text" name="firstname" required>
                </label>
                <label>Last Name
                    <input type="text" name="lastname" required>
                </label>
                <label class="span2">Email Address
                    <input type="email" name="email" required>
                </label>
                <label class="span2">Phone Number
                    <input type="text" name="phone" placeholder="09123456789" required>
                </label>
                <label class="span2">Installation Address
                    <input type="text" name="address" required>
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