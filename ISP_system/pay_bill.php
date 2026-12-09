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

// Load E-Wallet Account Details & QR Codes from database (with env/default fallback)
$gcashName   = getenv('GCASH_ACCOUNT_NAME') ?: 'XREADYSAGE Mini ISP';
$gcashNumber = getenv('GCASH_ACCOUNT_NUMBER') ?: '0917-000-0000';
$gcashQr     = getenv('GCASH_QR_URL') ?: 'gcash_qr.png';
$mayaName    = getenv('MAYA_ACCOUNT_NAME') ?: 'XREADYSAGE Mini ISP';
$mayaNumber  = getenv('MAYA_ACCOUNT_NUMBER') ?: '0918-000-0000';
$mayaQr      = getenv('MAYA_QR_URL') ?: 'maya_qr.png';

try {
    $wsStmt = $pdo->query("SELECT * FROM payment_settings WHERE id = 1");
    $wsRow = $wsStmt->fetch();
    if ($wsRow) {
        if (!empty($wsRow['gcash_name'])) $gcashName = $wsRow['gcash_name'];
        if (!empty($wsRow['gcash_number'])) $gcashNumber = $wsRow['gcash_number'];
        if (!empty($wsRow['gcash_qr'])) $gcashQr = $wsRow['gcash_qr'];
        if (!empty($wsRow['maya_name'])) $mayaName = $wsRow['maya_name'];
        if (!empty($wsRow['maya_number'])) $mayaNumber = $wsRow['maya_number'];
        if (!empty($wsRow['maya_qr'])) $mayaQr = $wsRow['maya_qr'];
    }
} catch (\Throwable $ignored) {}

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
            <a href="profile.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg>Profile</a>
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
                <a href="profile.php" class="usr" style="text-decoration:none; color:inherit;">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($displayName) ?></b>
                        <small>Subscriber</small>
                    </div>
                </a>
                <a href="logout.php" class="so btn sm ghost" aria-label="Sign out"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg></a>
            </div>
        </header>

        <section class="view">
            <?php if (isset($_GET['plan_changed']) && $_GET['plan_changed'] === '1'): ?>
                <div class="alert">Plan updated to <strong><?= htmlspecialchars($subscription['promo_name']) ?></strong>. Please submit your payment below to activate your new billing cycle.</div>
            <?php endif; ?>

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

                <form action="pay_bill.php" method="POST" enctype="multipart/form-data" class="mt-20" id="payBillForm">
                    <span class="lbl">Select payment method</span>
                    <div class="opts mb-20">
                        <label class="opt">
                            <input type="radio" name="payment_method" value="GCash" required>
                            <span><b>E-Wallet: GCash</b><small>Send to our GCash &amp; upload screenshot</small></span>
                        </label>
                        <label class="opt">
                            <input type="radio" name="payment_method" value="Maya">
                            <span><b>E-Wallet: Maya</b><small>Send to our Maya &amp; upload screenshot</small></span>
                        </label>
                        <label class="opt">
                            <input type="radio" name="payment_method" value="Over-The-Counter">
                            <span><b>Over-The-Counter (OTC)</b><small>Pay directly at our office</small></span>
                        </label>
                    </div>

                    <!-- Dynamic E-Wallet Account Instructions -->
                    <div id="ewalletInfoBox" class="alert" style="display:none; margin-bottom:16px;">
                        <strong id="ewalletTitle">GCash Payment Instructions</strong>
                        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:16px; margin-top:10px;">
                            <div id="ewalletQrWrap" style="background:#ffffff; padding:8px; border-radius:12px; border:1px solid rgba(148,163,184,.35); text-align:center;">
                                <img id="ewalletQrImg" src="<?= htmlspecialchars($gcashQr) ?>" alt="E-Wallet QR Code" title="Click to enlarge QR code" style="width:150px; height:150px; object-fit:contain; display:block; border-radius:8px; cursor:zoom-in;">
                                <div style="display:flex; flex-direction:column; gap:4px; margin-top:6px;">
                                    <small style="font-size:11px; color:#475569;">Tap QR to enlarge</small>
                                    <a id="ewalletQrDownload" href="<?= htmlspecialchars($gcashQr) ?>" download="XREADYSAGE_GCash_QR.png" class="btn sm ghost" style="padding:4px 8px; font-size:11px; justify-content:center;">Download QR</a>
                                </div>
                            </div>
                            <p style="margin:0; font-size:13px; line-height:1.6;">
                                Account Name: <strong id="ewalletAccName"><?= htmlspecialchars($gcashName) ?></strong><br>
                                Mobile Number: <strong id="ewalletAccNum"><?= htmlspecialchars($gcashNumber) ?></strong><br>
                                Amount to Send: <strong>₱<?= number_format($subscription['monthly_bill'], 2) ?></strong><br>
                                <span style="font-size:12px; opacity:.85;">Scan or download the QR code, then upload your receipt below.</span>
                            </p>
                        </div>
                    </div>

                    <!-- Proof upload: shown for GCash / Maya -->
                    <div id="proof_section" class="proof-upload-box">
                        <label>Upload Receipt/Proof (JPG, PNG, PDF)
                            <input type="file" name="payment_proof" id="payment_proof" accept="image/*,.pdf" class="file-input">
                        </label>
                        <small id="compressStatus" class="mut" style="display:block; margin-top:6px;"></small>
                        <img id="proofPreviewImg" alt="Receipt Preview" style="display:none; max-width:160px; max-height:160px; border-radius:10px; margin-top:10px; border:1px solid rgba(148,163,184,.35);">
                    </div>

                    <button type="submit" class="btn block" id="submitPayBtn">Confirm Payment</button>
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
        <a href="profile.php" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg><span>Profile</span></a>
    </nav>
</div>

<!-- Full-Size QR Lightbox Modal -->
<div class="ov" id="qrLightboxModal" style="display:none;" hidden>
    <div class="gl md" style="text-align:center; max-width:380px;">
        <h3 id="qrModalTitle" style="margin-bottom:12px;">GCash QR Code</h3>
        <div style="background:#ffffff; padding:12px; border-radius:14px; border:1px solid rgba(148,163,184,.35); display:inline-block;">
            <img id="qrModalImg" src="" alt="Full Size QR Code" style="width:260px; height:260px; object-fit:contain; display:block; border-radius:8px;">
        </div>
        <p class="mut mt-14" id="qrModalDetails" style="font-size:13px;"></p>
        <div class="row gap-8 mt-14" style="justify-content:center;">
            <a id="qrModalDownload" href="" download="QR_Code.png" class="btn">Download QR</a>
            <button type="button" class="btn ghost" id="closeQrModalBtn">Close</button>
        </div>
    </div>
</div>

<script src="script.js?v=1.0"></script>
<script>
(function () {
    const walletData = {
        GCash: {
            title: 'GCash Payment Instructions',
            modalTitle: 'GCash QR Code',
            filename: 'XREADYSAGE_GCash_QR.png',
            name: <?= json_encode($gcashName) ?>,
            number: <?= json_encode($gcashNumber) ?>,
            qr: <?= json_encode($gcashQr) ?>
        },
        Maya: {
            title: 'Maya Payment Instructions',
            modalTitle: 'Maya QR Code',
            filename: 'XREADYSAGE_Maya_QR.png',
            name: <?= json_encode($mayaName) ?>,
            number: <?= json_encode($mayaNumber) ?>,
            qr: <?= json_encode($mayaQr) ?>
        }
    };

    const radios = document.querySelectorAll('input[name="payment_method"]');
    const infoBox = document.getElementById('ewalletInfoBox');
    const titleEl = document.getElementById('ewalletTitle');
    const nameEl = document.getElementById('ewalletAccName');
    const numEl = document.getElementById('ewalletAccNum');
    const qrWrap = document.getElementById('ewalletQrWrap');
    const qrImg = document.getElementById('ewalletQrImg');
    const qrDownload = document.getElementById('ewalletQrDownload');
    const qrModal = document.getElementById('qrLightboxModal');
    const qrModalTitle = document.getElementById('qrModalTitle');
    const qrModalImg = document.getElementById('qrModalImg');
    const qrModalDetails = document.getElementById('qrModalDetails');
    const qrModalDownload = document.getElementById('qrModalDownload');
    const closeQrModalBtn = document.getElementById('closeQrModalBtn');
    const fileInput = document.getElementById('payment_proof');
    const statusEl = document.getElementById('compressStatus');
    const previewImg = document.getElementById('proofPreviewImg');

    let activeWallet = walletData.GCash;

    if (qrImg) {
        qrImg.addEventListener('error', function () {
            qrWrap.style.display = 'none';
        });
        qrImg.addEventListener('click', function () {
            if (!activeWallet || !activeWallet.qr) return;
            qrModalTitle.textContent = activeWallet.modalTitle;
            qrModalImg.src = activeWallet.qr;
            qrModalDetails.textContent = activeWallet.name + ' (' + activeWallet.number + ')';
            qrModalDownload.href = activeWallet.qr;
            qrModalDownload.setAttribute('download', activeWallet.filename);
            qrModal.hidden = false;
            qrModal.style.display = 'grid';
        });
    }

    if (closeQrModalBtn && qrModal) {
        closeQrModalBtn.addEventListener('click', function () {
            qrModal.hidden = true;
            qrModal.style.display = 'none';
        });
        qrModal.addEventListener('click', function (e) {
            if (e.target === qrModal) {
                qrModal.hidden = true;
                qrModal.style.display = 'none';
            }
        });
    }

    radios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (walletData[radio.value]) {
                activeWallet = walletData[radio.value];
                titleEl.textContent = activeWallet.title;
                nameEl.textContent = activeWallet.name;
                numEl.textContent = activeWallet.number;
                if (qrImg && activeWallet.qr) {
                    qrWrap.style.display = 'block';
                    qrImg.src = activeWallet.qr;
                }
                if (qrDownload && activeWallet.qr) {
                    qrDownload.href = activeWallet.qr;
                    qrDownload.setAttribute('download', activeWallet.filename);
                }
                infoBox.style.display = 'block';
            } else {
                infoBox.style.display = 'none';
            }
        });
    });

    // Client-side image compression before upload (resizes large phone screenshots to <=1080px JPEG)
    if (fileInput) {
        fileInput.addEventListener('change', function () {
            const file = fileInput.files && fileInput.files[0];
            if (!file) {
                previewImg.style.display = 'none';
                statusEl.textContent = '';
                return;
            }

            if (!file.type.startsWith('image/')) {
                previewImg.style.display = 'none';
                statusEl.textContent = 'Selected document: ' + file.name;
                return;
            }

            const origKB = Math.round(file.size / 1024);
            statusEl.textContent = 'Optimizing screenshot (' + origKB + ' KB)...';

            const reader = new FileReader();
            reader.onload = function (ev) {
                const img = new Image();
                img.onload = function () {
                    const maxDim = 1080;
                    let w = img.width;
                    let h = img.height;
                    if (w > maxDim || h > maxDim) {
                        if (w > h) {
                            h = Math.round(h * (maxDim / w));
                            w = maxDim;
                        } else {
                            w = Math.round(w * (maxDim / h));
                            h = maxDim;
                        }
                    }

                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, w, h);

                    canvas.toBlob(function (blob) {
                        if (!blob) return;
                        const compressedFile = new File([blob], file.name.replace(/\.[^.]+$/, '.jpg'), {
                            type: 'image/jpeg',
                            lastModified: Date.now()
                        });

                        const dt = new DataTransfer();
                        dt.items.add(compressedFile);
                        fileInput.files = dt.files;

                        const newKB = Math.round(compressedFile.size / 1024);
                        statusEl.textContent = 'Ready to upload (' + newKB + ' KB optimized from ' + origKB + ' KB)';
                        previewImg.src = URL.createObjectURL(compressedFile);
                        previewImg.style.display = 'block';
                    }, 'image/jpeg', 0.78);
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });
    }
})();
</script>
</body>
</html>