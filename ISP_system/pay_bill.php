<?php
session_start();
require_once 'db.php';

// Security Check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';

// 1. Fetch Client Subscription Details
try {
    $sql = "SELECT s.monthly_bill, p.name AS promo_name 
            FROM subscriptions s 
            JOIN promos p ON s.promo_id = p.promos_id 
            WHERE s.user_id = :user_id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    $subscription = $stmt->fetch();

    if (!$subscription) {
        header("Location: select_plan.php");
        exit;
    }
} catch (\PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// 2. Handle Payment Processing & Proof File Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_method = $_POST['payment_method'] ?? '';
    $amount = $subscription['monthly_bill'];
    $ref_number = 'TXN-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
    $status = 'Pending';
    $proof_data = null;

    // Handle File Upload for GCash / Maya (stored permanently as Data URI in PostgreSQL)
    if (in_array($payment_method, ['GCash', 'Maya'])) {
        if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['payment_proof']['tmp_name'];
            $fileName = $_FILES['payment_proof']['name'];
            $fileSize = (int)$_FILES['payment_proof']['size'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf'];
            $mimeMap = [
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png'  => 'image/png',
                'pdf'  => 'application/pdf'
            ];

            if (!in_array($fileExtension, $allowedExtensions)) {
                $error = "Invalid file type. Only JPG, PNG, and PDF files are allowed.";
            } elseif ($fileSize > 5 * 1024 * 1024) {
                $error = "File is too large. Maximum size is 5MB.";
            } else {
                $binaryContent = file_get_contents($fileTmpPath);
                if ($binaryContent !== false) {
                    $mimeType = $mimeMap[$fileExtension];
                    $proof_data = 'data:' . $mimeType . ';base64,' . base64_encode($binaryContent);
                } else {
                    $error = "Failed to read the uploaded payment proof.";
                }
            }
        } else {
            $error = "Please upload payment proof for " . htmlspecialchars($payment_method) . ".";
        }
    }

    if (empty($error) && !empty($payment_method) && in_array($payment_method, ['GCash', 'Maya', 'Over-The-Counter'])) {
        try {
            $insertSql = "INSERT INTO transactions (user_id, amount, payment_method, reference_number, status, payment_proof, created_at) 
                          VALUES (:user_id, :amount, :payment_method, :ref_number, :status, :proof, NOW())";
            $insertStmt = $pdo->prepare($insertSql);
            $insertStmt->execute([
                ':user_id'        => $user_id,
                ':amount'         => $amount,
                ':payment_method' => $payment_method,
                ':ref_number'     => $ref_number,
                ':status'         => $status,
                ':proof'          => $proof_data
            ]);

            header("Location: dashboard.php?payment=success");
            exit;
        } catch (\PDOException $e) {
            $error = "Payment failed: " . $e->getMessage();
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
    <title>Process Payment - XREADYSAGE Mini ISP</title>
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
<a href="pay_bill.php" class="nv on"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Pay Bill</a>
<a href="dashboard.php#history" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg>Receipts</a>
<a href="select_plan.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>Plans</a>
        </nav>
        <div class="sp"></div>
        <a href="logout.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out</a>
    </aside>

    <main>
        <header class="top">
            <div>
                <h1>Pay Bill</h1>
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

            <div class="gl card payment-card">
                <h3>Payment Summary</h3>
                <ul class="kv">
                    <li><span>Subscribed Plan</span><b><?= htmlspecialchars($subscription['promo_name']) ?></b></li>
                </ul>
                <span class="lbl">Amount due</span>
                <div class="big">₱<?= number_format($subscription['monthly_bill'], 2) ?></div>

                <form action="pay_bill.php" method="POST" enctype="multipart/form-data" class="mt-20">
                    <span class="lbl">Select payment method</span>
                    <div class="opts mb-20">
                        <label class="opt">
                            <input type="radio" name="payment_method" value="GCash" required>
                            <span><b>E-Wallet: GCash</b><small>Upload your payment screenshot</small></span>
                        </label>
                        <label class="opt">
                            <input type="radio" name="payment_method" value="Maya">
                            <span><b>E-Wallet: Maya</b><small>Upload your payment screenshot</small></span>
                        </label>
                        <label class="opt">
                            <input type="radio" name="payment_method" value="Over-The-Counter">
                            <span><b>Over-The-Counter (OTC)</b><small>Pay at our office</small></span>
                        </label>
                    </div>

                    <!-- Proof upload: shown for GCash / Maya by script.js -->
                    <div id="proof_section" class="proof-upload-box">
                        <label>Upload Receipt/Proof (JPG, PNG, PDF)
                            <input type="file" name="payment_proof" id="payment_proof" accept="image/*,.pdf" class="file-input">
                        </label>
                    </div>

                    <button type="submit" class="btn block">Confirm Payment</button>
                </form>
            </div>
        </section>
    </main>

    <!-- Bottom navigation (mobile) -->
    <nav class="bnav gl">
<a href="dashboard.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Home</span></a>
<a href="pay_bill.php" class="bn on"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Pay</span></a>
<a href="dashboard.php#history" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><span>Receipts</span></a>
<a href="select_plan.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg><span>Plans</span></a>
    </nav>
</div>

<script src="script.js?v=1.0"></script>
</body>
</html>