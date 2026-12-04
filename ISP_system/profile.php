<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    header("Location: admin_dashboard.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $firstname = trim($_POST['firstname'] ?? '');
        $lastname  = trim($_POST['lastname'] ?? '');
        $fullname  = trim($firstname . ' ' . $lastname);
        $phone     = trim($_POST['phone'] ?? '');
        $address   = trim($_POST['address'] ?? '');

        if ($firstname === '' || $lastname === '') {
            $error = "First name and last name are required.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET firstname = :firstname,
                        lastname = :lastname,
                        fullname = :fullname,
                        phone = :phone,
                        address = :address
                    WHERE user_id = :id
                ");
                $stmt->execute([
                    ':firstname' => $firstname,
                    ':lastname'  => $lastname,
                    ':fullname'  => $fullname,
                    ':phone'     => $phone,
                    ':address'   => $address,
                    ':id'        => $user_id
                ]);
                $_SESSION['fullname'] = $fullname;
                $message = "Profile details updated successfully.";
            } catch (\PDOException $e) {
                $error = "Failed to update profile: " . $e->getMessage();
            }
        }
    }

    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'] ?? '';
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (strlen($new_password) < 6) {
            $error = "New password must be at least 6 characters long.";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match.";
        } else {
            try {
                $pwdStmt = $pdo->prepare("SELECT password FROM users WHERE user_id = :id");
                $pwdStmt->execute([':id' => $user_id]);
                $hash = $pwdStmt->fetchColumn();

                if (!$hash || !password_verify($current_password, $hash)) {
                    $error = "Your current password is incorrect.";
                } else {
                    $newHash = password_hash($new_password, PASSWORD_DEFAULT);
                    $updPwd = $pdo->prepare("UPDATE users SET password = :pwd WHERE user_id = :id");
                    $updPwd->execute([':pwd' => $newHash, ':id' => $user_id]);
                    $message = "Password updated successfully.";
                }
            } catch (\PDOException $e) {
                $error = "Failed to update password: " . $e->getMessage();
            }
        }
    }
}

try {
    $uStmt = $pdo->prepare("SELECT user_id, firstname, lastname, fullname, email, phone, address FROM users WHERE user_id = :id");
    $uStmt->execute([':id' => $user_id]);
    $user = $uStmt->fetch();

    if (!$user) {
        session_destroy();
        header("Location: login.php");
        exit;
    }
} catch (\PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

$firstVal = $user['firstname'] ?? '';
$lastVal  = $user['lastname'] ?? '';
if ($firstVal === '' && !empty($user['fullname'])) {
    $parts = explode(' ', $user['fullname'], 2);
    $firstVal = $parts[0] ?? '';
    $lastVal  = $parts[1] ?? '';
}

$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($user['fullname'], 0, 1))
    : strtoupper(substr($user['fullname'], 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - XREADYSAGE Mini ISP</title>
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
            <a href="select_plan.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>Plans</a>
            <a href="profile.php" class="nv on"><svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg>Profile</a>
        </nav>
        <div class="sp"></div>
        <a href="logout.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out</a>
    </aside>

    <main>
        <header class="top">
            <div>
                <h1>Profile &amp; Security</h1>
                <p><?= date('M d, Y') ?></p>
            </div>
            <div class="row gap-8">
                <div class="usr">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($user['fullname']) ?></b>
                        <small>Subscriber</small>
                    </div>
                </div>
                <a href="logout.php" class="so btn sm ghost" aria-label="Sign out"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg></a>
            </div>
        </header>

        <section class="view">
            <?php if ($message): ?>
                <div class="alert ok"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert bad"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="grid2">
                <!-- Personal Information -->
                <div class="gl card">
                    <h3>Account Information</h3>
                    <form action="profile.php" method="POST" class="mt-14">
                        <div class="form-grid">
                            <label>First Name
                                <input type="text" name="firstname" value="<?= htmlspecialchars($firstVal) ?>" required>
                            </label>
                            <label>Last Name
                                <input type="text" name="lastname" value="<?= htmlspecialchars($lastVal) ?>" required>
                            </label>
                            <label class="span2">Email Address
                                <input type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled>
                            </label>
                            <label class="span2">Phone Number
                                <input type="text" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="09123456789" required>
                            </label>
                            <label class="span2">Installation Address
                                <input type="text" name="address" value="<?= htmlspecialchars($user['address'] ?? '') ?>" required>
                            </label>
                        </div>
                        <button type="submit" name="update_profile" class="btn block mt-14">Save Profile Changes</button>
                    </form>
                </div>

                <!-- Change Password -->
                <div class="gl card">
                    <h3>Change Password</h3>
                    <form action="profile.php" method="POST" class="mt-14">
                        <label>Current Password
                            <input type="password" name="current_password" required>
                        </label>
                        <label>New Password (min. 6 characters)
                            <input type="password" name="new_password" required>
                        </label>
                        <label>Confirm New Password
                            <input type="password" name="confirm_password" required>
                        </label>
                        <button type="submit" name="change_password" class="btn block ghost mt-14">Update Password</button>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <nav class="bnav gl">
        <a href="dashboard.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span></a>
        <a href="pay_bill.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Pay</span></a>
        <a href="dashboard.php#history" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><span>Receipts</span></a>
        <a href="select_plan.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg><span>Plans</span></a>
        <a href="profile.php" class="bn on"><svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg><span>Profile</span></a>
    </nav>
</div>

<script src="script.js?v=1.0"></script>
</body>
</html>