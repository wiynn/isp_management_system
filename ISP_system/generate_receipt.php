<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    die("Unauthorized Access");
}

$txn_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

try {
    $stmt = $pdo->prepare("SELECT t.*, u.fullname, u.email 
                           FROM transactions t 
                           JOIN users u ON t.user_id = u.user_id 
                           WHERE t.transaction_id = :id AND t.status = 'Completed'");
    $stmt->execute([':id' => $txn_id]);
    $receipt = $stmt->fetch();

    if (!$receipt) {
        die("Receipt not found or transaction pending.");
    }
} catch (\PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Receipt - XREADYSAGE Mini ISP</title>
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

<div class="gl receipt-box">
    <div class="receipt-header">
        <div class="row start mb-15"><a href="index.php" class="brand">
<svg class="lgo"><use href="#lg-m"/></svg>
<div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
</a><span class="chip Completed push-right">Paid</span></div>
        <h2>Official Receipt</h2>
        <p>Reference: <strong><?= htmlspecialchars($receipt['reference_number']) ?></strong></p>
        <p><?= date('F d, Y - h:i A', strtotime($receipt['created_at'])) ?></p>
    </div>

    <div class="receipt-row">
        <span>Billed To:</span>
        <span><strong><?= htmlspecialchars($receipt['fullname']) ?></strong></span>
    </div>
    <div class="receipt-row">
        <span>Email:</span>
        <span><?= htmlspecialchars($receipt['email']) ?></span>
    </div>
    <div class="receipt-row">
        <span>Payment Method:</span>
        <span><?= htmlspecialchars($receipt['payment_method']) ?></span>
    </div>
    <div class="receipt-row">
        <span>Payment Status:</span>
        <span class="text-success bold"><?= htmlspecialchars($receipt['status']) ?></span>
    </div>

    <hr class="receipt-divider">

    <div class="receipt-row total-row">
        <span>Amount Paid:</span>
        <span>₱<?= number_format($receipt['amount'], 2) ?></span>
    </div>

    <a href="javascript:window.print()" class="btn btn-print">Print / Download Receipt</a>
</div>

</body>
</html>
