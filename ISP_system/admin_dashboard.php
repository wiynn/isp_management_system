<?php
session_start();
require_once 'db.php';
require_once 'mailer.php';

// Security Check: Restrict strictly to Admin role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

// Handle CSV Report Export before any HTML output
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    try {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="xreadysage_isp_report_' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Client Name', 'Email', 'Plan', 'Speed (Mbps)', 'Monthly Bill (PHP)', 'Due Date', 'Grace Days', 'Status']);

        $csvSql = "SELECT u.fullname, u.email, p.name AS promo_name, p.speed_mbps, s.monthly_bill, s.due_date, s.grace_days, COALESCE(s.status, 'Active') AS sub_status
                   FROM subscriptions s
                   JOIN users u ON s.user_id = u.user_id
                   JOIN promos p ON s.promo_id = p.promos_id
                   WHERE u.role != 'admin'
                   ORDER BY s.due_date ASC";
        foreach ($pdo->query($csvSql) as $row) {
            fputcsv($out, [
                $row['fullname'],
                $row['email'],
                $row['promo_name'],
                $row['speed_mbps'],
                number_format((float)$row['monthly_bill'], 2, '.', ''),
                $row['due_date'],
                $row['grace_days'],
                $row['sub_status']
            ]);
        }

        fputcsv($out, []);
        fputcsv($out, ['Reference #', 'Client Name', 'Method', 'Amount (PHP)', 'Status', 'Date']);
        $txnCsvSql = "SELECT t.reference_number, u.fullname, t.payment_method, t.amount, t.status, t.created_at
                      FROM transactions t
                      JOIN users u ON t.user_id = u.user_id
                      ORDER BY t.created_at DESC";
        foreach ($pdo->query($txnCsvSql) as $tRow) {
            fputcsv($out, [
                $tRow['reference_number'],
                $tRow['fullname'],
                $tRow['payment_method'],
                number_format((float)$tRow['amount'], 2, '.', ''),
                $tRow['status'],
                $tRow['created_at']
            ]);
        }

        fclose($out);
        exit;
    } catch (\PDOException $e) {
        die("CSV Export Failed: " . $e->getMessage());
    }
}

$message = '';
$error = '';
$baseUrl = getIspBaseUrl();

// Automatically dispatch any unsent due-date reminders (once per cycle)
$autoSentCount = runAutoDueNotices($pdo);
if ($autoSentCount > 0) {
    $message = "Auto-due check: {$autoSentCount} due date reminder email(s) sent automatically via Brevo.";
}

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 0. Save E-Wallet QR Codes & Account Info (stored in PostgreSQL payment_settings table)
    if (isset($_POST['save_ewallet_settings'])) {
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS payment_settings (
                    id INT PRIMARY KEY DEFAULT 1,
                    gcash_name VARCHAR(120),
                    gcash_number VARCHAR(50),
                    gcash_qr TEXT,
                    maya_name VARCHAR(120),
                    maya_number VARCHAR(50),
                    maya_qr TEXT
                )
            ");
            $pdo->exec("INSERT INTO payment_settings (id) VALUES (1) ON CONFLICT (id) DO NOTHING");

            $gName = trim($_POST['gcash_name'] ?? 'XREADYSAGE Mini ISP');
            $gNum  = trim($_POST['gcash_number'] ?? '0917-000-0000');
            $mName = trim($_POST['maya_name'] ?? 'XREADYSAGE Mini ISP');
            $mNum  = trim($_POST['maya_number'] ?? '0918-000-0000');

            $curStmt = $pdo->query("SELECT gcash_qr, maya_qr FROM payment_settings WHERE id = 1");
            $curRow = $curStmt->fetch() ?: ['gcash_qr' => null, 'maya_qr' => null];
            $gQr = $curRow['gcash_qr'];
            $mQr = $curRow['maya_qr'];

            if (isset($_FILES['gcash_qr_file']) && $_FILES['gcash_qr_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['gcash_qr_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $mime = ($ext === 'jpg') ? 'image/jpeg' : 'image/' . $ext;
                    $gQr = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($_FILES['gcash_qr_file']['tmp_name']));
                }
            }
            if (isset($_FILES['maya_qr_file']) && $_FILES['maya_qr_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['maya_qr_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $mime = ($ext === 'jpg') ? 'image/jpeg' : 'image/' . $ext;
                    $mQr = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($_FILES['maya_qr_file']['tmp_name']));
                }
            }

            $upWallet = $pdo->prepare("
                UPDATE payment_settings
                SET gcash_name = :gn, gcash_number = :gnum, gcash_qr = :gqr,
                    maya_name = :mn, maya_number = :mnum, maya_qr = :mqr
                WHERE id = 1
            ");
            $upWallet->execute([
                ':gn' => $gName, ':gnum' => $gNum, ':gqr' => $gQr,
                ':mn' => $mName, ':mnum' => $mNum, ':mqr' => $mQr
            ]);
            $message = "GCash and Maya QR payment settings saved successfully!";
        } catch (\PDOException $e) {
            $error = "Failed to save e-wallet settings: " . $e->getMessage();
        }
    }

    // 1. Approve / Reject Payments
    if (isset($_POST['action'], $_POST['transaction_id']) && in_array($_POST['action'], ['Completed', 'Failed'])) {
        try {
            $txn_id = (int)$_POST['transaction_id'];
            $status = $_POST['action'];
            
            // Update Transaction Status
            $stmt = $pdo->prepare("UPDATE transactions SET status = :status WHERE transaction_id = :id");
            $stmt->execute([':status' => $status, ':id' => $txn_id]);

            // Fetch Transaction & Client details for email notification
            $infoStmt = $pdo->prepare("
                SELECT t.user_id, t.amount, t.reference_number, t.payment_method, u.fullname, u.email
                FROM transactions t
                JOIN users u ON t.user_id = u.user_id
                WHERE t.transaction_id = :id
            ");
            $infoStmt->execute([':id' => $txn_id]);
            $txnInfo = $infoStmt->fetch();
            
            // If completed, reactivate account, clear notices, and push due_date forward by 1 month
            if ($status === 'Completed' && $txnInfo) {
                $target_user_id = (int)$txnInfo['user_id'];

                $subStmt = $pdo->prepare("
                    UPDATE subscriptions 
                    SET status = 'Active', 
                        grace_notice_sent = false, 
                        disconnection_notice_sent = false,
                        due_date = due_date + INTERVAL '1 month'
                    WHERE user_id = :uid
                ");
                $subStmt->execute([':uid' => $target_user_id]);

                $userStmt = $pdo->prepare("UPDATE users SET status = 'Active' WHERE user_id = :uid");
                $userStmt->execute([':uid' => $target_user_id]);

                sendIspEmail(
                    $txnInfo['email'],
                    $txnInfo['fullname'],
                    "Payment Approved - Receipt #{$txnInfo['reference_number']}",
                    "Payment Confirmed!",
                    "Hi <strong>" . htmlspecialchars($txnInfo['fullname']) . "</strong>,<br><br>Your payment of <strong>₱" . number_format((float)$txnInfo['amount'], 2) . "</strong> via <strong>" . htmlspecialchars($txnInfo['payment_method']) . "</strong> (Ref: <strong>" . htmlspecialchars($txnInfo['reference_number']) . "</strong>) has been verified and approved. Your internet service is active.",
                    "View Dashboard & Receipt",
                    $baseUrl . "/dashboard.php#history"
                );
            } elseif ($status === 'Failed' && $txnInfo) {
                sendIspEmail(
                    $txnInfo['email'],
                    $txnInfo['fullname'],
                    "Payment Verification Issue - Ref #{$txnInfo['reference_number']}",
                    "Payment Proof Rejected",
                    "Hi <strong>" . htmlspecialchars($txnInfo['fullname']) . "</strong>,<br><br>We could not verify your recent payment submission (Ref: <strong>" . htmlspecialchars($txnInfo['reference_number']) . "</strong>). Please double-check your transaction reference and upload a clear payment screenshot.",
                    "Resubmit Payment",
                    $baseUrl . "/pay_bill.php"
                );
            }
            
            $message = "Transaction #{$txn_id} updated to '{$status}' and email notification sent.";
        } catch (\PDOException $e) {
            $error = "Failed to update transaction: " . $e->getMessage();
        }
    }

    // 2. Set Custom Grace Period Days
    if (isset($_POST['update_grace'])) {
        try {
            $sub_id = (int)$_POST['subscriptions_id'];
            $grace_days = (int)$_POST['grace_days'];

            $stmt = $pdo->prepare("UPDATE subscriptions SET grace_days = :grace WHERE subscriptions_id = :id");
            $stmt->execute([':grace' => $grace_days, ':id' => $sub_id]);
            $message = "Grace period updated to {$grace_days} days.";
        } catch (\PDOException $e) {
            $error = "Failed to update grace period: " . $e->getMessage();
        }
    }

    // 3. Send Bulk Payment Due Notices (Database flag + Brevo Email)
    if (isset($_POST['send_bulk_due_notices'])) {
        try {
            $dueQuery = $pdo->query("
                SELECT s.subscriptions_id, s.monthly_bill, s.due_date, u.fullname, u.email, p.name AS promo_name
                FROM subscriptions s
                JOIN users u ON s.user_id = u.user_id
                JOIN promos p ON s.promo_id = p.promos_id
                WHERE s.due_date <= CURRENT_DATE + INTERVAL '3 days'
                  AND COALESCE(s.status, 'Active') != 'Disconnected'
                  AND u.role != 'admin'
            ");
            $dueClients = $dueQuery->fetchAll();

            $sql = "UPDATE subscriptions 
                    SET grace_notice_sent = true 
                    WHERE due_date <= CURRENT_DATE + INTERVAL '3 days' AND status != 'Disconnected'";
            $pdo->exec($sql);

            $sentCount = 0;
            foreach ($dueClients as $dc) {
                $ok = sendIspEmail(
                    $dc['email'],
                    $dc['fullname'],
                    "Payment Due Reminder - XREADYSAGE Mini ISP",
                    "Upcoming / Due Internet Bill",
                    "Hi <strong>" . htmlspecialchars($dc['fullname']) . "</strong>,<br><br>This is a friendly reminder for your <strong>" . htmlspecialchars($dc['promo_name']) . "</strong> subscription.<br>Amount Due: <strong>₱" . number_format((float)$dc['monthly_bill'], 2) . "</strong><br>Due Date: <strong>" . date('M d, Y', strtotime($dc['due_date'])) . "</strong><br><br>Please settle your balance on or before the due date to avoid service interruption.",
                    "Pay Bill Now",
                    $baseUrl . "/pay_bill.php"
                );
                if ($ok) $sentCount++;
            }

            $message = "Due notices flagged for " . count($dueClients) . " account(s) (" . $sentCount . " email(s) delivered via Brevo).";
        } catch (\PDOException $e) {
            $error = "Failed to send bulk notices: " . $e->getMessage();
        }
    }

    // 4. Send Notice of Disconnection (Database flag + Brevo Email)
    if (isset($_POST['send_disconnection_notice'])) {
        try {
            $sub_id = (int)$_POST['subscriptions_id'];

            $cStmt = $pdo->prepare("
                SELECT s.monthly_bill, s.due_date, s.grace_days, s.status, u.fullname, u.email, p.name AS promo_name
                FROM subscriptions s
                JOIN users u ON s.user_id = u.user_id
                JOIN promos p ON s.promo_id = p.promos_id
                WHERE s.subscriptions_id = :id
            ");
            $cStmt->execute([':id' => $sub_id]);
            $cInfo = $cStmt->fetch();

            if (!$cInfo || $cInfo['status'] === 'Disconnected' || strtotime($cInfo['due_date']) >= strtotime('today')) {
                $error = "Cannot send a Notice of Disconnection to an account that is Active / Paid.";
            } else {
                $stmt = $pdo->prepare("UPDATE subscriptions SET disconnection_notice_sent = true WHERE subscriptions_id = :id");
                $stmt->execute([':id' => $sub_id]);

                $sent = sendIspEmail(
                    $cInfo['email'],
                    $cInfo['fullname'],
                    "URGENT: Notice of Disconnection - XREADYSAGE Mini ISP",
                    "Notice of Disconnection",
                    "Hi <strong>" . htmlspecialchars($cInfo['fullname']) . "</strong>,<br><br>Your <strong>" . htmlspecialchars($cInfo['promo_name']) . "</strong> account has an overdue balance of <strong>₱" . number_format((float)$cInfo['monthly_bill'], 2) . "</strong> (Due Date: " . date('M d, Y', strtotime($cInfo['due_date'])) . ").<br><br>Please settle your balance immediately to prevent temporary disconnection of your broadband service.",
                    "Settle Balance Immediately",
                    $baseUrl . "/pay_bill.php"
                );
                $emailNote = $sent ? " Email sent to {$cInfo['email']}." : "";
                $message = "Notice of Disconnection issued to client." . $emailNote;
            }
        } catch (\PDOException $e) {
            $error = "Failed to send disconnection notice: " . $e->getMessage();
        }
    }

    // 5. Update Account Status to Disconnected
    if (isset($_POST['disconnect_client'])) {
        try {
            $sub_id = (int)$_POST['subscriptions_id'];
            
            $stmt = $pdo->prepare("SELECT user_id, due_date, status FROM subscriptions WHERE subscriptions_id = :id");
            $stmt->execute([':id' => $sub_id]);
            $subCheck = $stmt->fetch();

            if (!$subCheck || $subCheck['status'] === 'Disconnected' || strtotime($subCheck['due_date']) >= strtotime('today')) {
                $error = "Cannot disconnect an account that is Active / Paid.";
            } else {
                $uid = (int)$subCheck['user_id'];
                $stmt1 = $pdo->prepare("UPDATE subscriptions SET status = 'Disconnected' WHERE subscriptions_id = :id");
                $stmt1->execute([':id' => $sub_id]);

                $stmt2 = $pdo->prepare("UPDATE users SET status = 'Disconnected' WHERE user_id = :uid");
                $stmt2->execute([':uid' => $uid]);

                $message = "Client account #{$uid} set to Disconnected.";
            }
        } catch (\PDOException $e) {
            $error = "Failed to disconnect account: " . $e->getMessage();
        }
    }

    // 6. Manual Reconnect Client
    if (isset($_POST['reconnect_client'])) {
        try {
            $sub_id = (int)$_POST['subscriptions_id'];
            
            $stmt = $pdo->prepare("SELECT user_id FROM subscriptions WHERE subscriptions_id = :id");
            $stmt->execute([':id' => $sub_id]);
            $uid = $stmt->fetchColumn();

            if ($uid) {
                $stmt1 = $pdo->prepare("UPDATE subscriptions SET status = 'Active', disconnection_notice_sent = false WHERE subscriptions_id = :id");
                $stmt1->execute([':id' => $sub_id]);

                $stmt2 = $pdo->prepare("UPDATE users SET status = 'Active' WHERE user_id = :uid");
                $stmt2->execute([':uid' => $uid]);

                $message = "Client account #{$uid} reconnected and set to Active.";
            }
        } catch (\PDOException $e) {
            $error = "Failed to reconnect account: " . $e->getMessage();
        }
    }

    // 7. Update Admin Recovery Email
    if (isset($_POST['rewind_day_all'])) {
        $shiftDays = max(1, min(365, (int)($_POST['shift_days'] ?? 1)));
        try {
            $pdo->exec("
                UPDATE subscriptions 
                SET due_date = (due_date + INTERVAL '{$shiftDays} days')::DATE,
                    grace_notice_sent = CASE 
                        WHEN (due_date + INTERVAL '{$shiftDays} days')::DATE > CURRENT_DATE + INTERVAL '3 days' THEN false 
                        ELSE grace_notice_sent 
                    END,
                    disconnection_notice_sent = CASE 
                        WHEN (due_date + INTERVAL '{$shiftDays} days')::DATE >= CURRENT_DATE THEN false 
                        ELSE disconnection_notice_sent 
                    END
                WHERE COALESCE(status, 'Active') != 'Disconnected'
            ");
            $message = "Rewound billing cycles back by {$shiftDays} day(s).";
        } catch (\PDOException $e) {
            $error = "Failed to rewind billing cycles: " . $e->getMessage();
        }
    }

    // 8. Fast-Forward All Active Cycles by Custom Days
    if (isset($_POST['fast_forward_day_all'])) {
        $shiftDays = max(1, min(365, (int)($_POST['shift_days'] ?? 1)));
        try {
            $pdo->exec("UPDATE subscriptions SET due_date = (due_date - INTERVAL '{$shiftDays} days')::DATE WHERE COALESCE(status, 'Active') != 'Disconnected'");
            $message = "Fast-forwarded billing cycles by {$shiftDays} day(s).";
        } catch (\PDOException $e) {
            $error = "Failed to fast-forward billing cycles: " . $e->getMessage();
        }
    }

    // 9. Update Admin Recovery Email
    if (isset($_POST['update_admin_email'])) {
        $new_email = trim($_POST['admin_email'] ?? '');
        if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            try {
                $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :id");
                $chk->execute([':email' => $new_email, ':id' => (int)$_SESSION['user_id']]);
                if ($chk->fetch()) {
                    $error = "That email address is already used by another account.";
                } else {
                    $updEmail = $pdo->prepare("UPDATE users SET email = :email WHERE user_id = :id AND role = 'admin'");
                    $updEmail->execute([':email' => $new_email, ':id' => (int)$_SESSION['user_id']]);
                    $message = "Admin recovery email updated to {$new_email}. You can now use 'Forgot Admin Password?' anytime.";
                }
            } catch (\PDOException $e) {
                $error = "Failed to update admin email: " . $e->getMessage();
            }
        }
    }

    // 10. Change Admin Password
    if (isset($_POST['change_admin_password'])) {
        $current_password = $_POST['current_password'] ?? '';
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (strlen($new_password) < 6) {
            $error = "New password must be at least 6 characters long.";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match.";
        } else {
            try {
                $pwdStmt = $pdo->prepare("SELECT password FROM users WHERE user_id = :id AND role = 'admin'");
                $pwdStmt->execute([':id' => (int)$_SESSION['user_id']]);
                $hash = $pwdStmt->fetchColumn();

                if (!$hash || !password_verify($current_password, $hash)) {
                    $error = "Current admin password is incorrect.";
                } else {
                    $newHash = password_hash($new_password, PASSWORD_DEFAULT);
                    $updPwd = $pdo->prepare("UPDATE users SET password = :pwd WHERE user_id = :id");
                    $updPwd->execute([':pwd' => $newHash, ':id' => (int)$_SESSION['user_id']]);
                    $message = "Admin password updated successfully.";
                }
            } catch (\PDOException $e) {
                $error = "Failed to update admin password: " . $e->getMessage();
            }
        }
    }
}

try {
    // Fetch current admin email for Security settings
    $admEmailStmt = $pdo->prepare("SELECT email FROM users WHERE user_id = :id");
    $admEmailStmt->execute([':id' => (int)$_SESSION['user_id']]);
    $currentAdminEmail = $admEmailStmt->fetchColumn() ?: '';

    // Fetch saved E-Wallet QR settings if table exists
    $walletSettings = [
        'gcash_name' => getenv('GCASH_ACCOUNT_NAME') ?: 'XREADYSAGE Mini ISP',
        'gcash_number' => getenv('GCASH_ACCOUNT_NUMBER') ?: '0917-000-0000',
        'gcash_qr' => '',
        'maya_name' => getenv('MAYA_ACCOUNT_NAME') ?: 'XREADYSAGE Mini ISP',
        'maya_number' => getenv('MAYA_ACCOUNT_NUMBER') ?: '0918-000-0000',
        'maya_qr' => ''
    ];
    try {
        $wsStmt = $pdo->query("SELECT * FROM payment_settings WHERE id = 1");
        $wsRow = $wsStmt->fetch();
        if ($wsRow) {
            if (!empty($wsRow['gcash_name'])) $walletSettings['gcash_name'] = $wsRow['gcash_name'];
            if (!empty($wsRow['gcash_number'])) $walletSettings['gcash_number'] = $wsRow['gcash_number'];
            if (!empty($wsRow['gcash_qr'])) $walletSettings['gcash_qr'] = $wsRow['gcash_qr'];
            if (!empty($wsRow['maya_name'])) $walletSettings['maya_name'] = $wsRow['maya_name'];
            if (!empty($wsRow['maya_number'])) $walletSettings['maya_number'] = $wsRow['maya_number'];
            if (!empty($wsRow['maya_qr'])) $walletSettings['maya_qr'] = $wsRow['maya_qr'];
        }
    } catch (\Throwable $ignored) {}

    // Detect optional columns (created date + location) so the dashboard works with any schema
    $dbCols = [];
    try {
        $colStmt = $pdo->query("SELECT table_name, column_name FROM information_schema.columns
                                WHERE table_schema = current_schema() AND table_name IN ('users', 'subscriptions')");
        foreach ($colStmt->fetchAll() as $colRow) {
            $dbCols[$colRow['table_name']][] = $colRow['column_name'];
        }
    } catch (\Throwable $ignored) {}

    $pickCol = function (array $candidates) use ($dbCols) {
        foreach (['u' => 'users', 's' => 'subscriptions'] as $alias => $table) {
            foreach ($candidates as $c) {
                if (in_array($c, $dbCols[$table] ?? [], true)) {
                    return $alias . '.' . $c;
                }
            }
        }
        return null;
    };
    $joinedCol = $pickCol(['created_at', 'registered_at', 'date_registered', 'date_created']);
    $latCol    = $pickCol(['latitude', 'lat']);
    $lngCol    = $pickCol(['longitude', 'lng', 'lon', 'long']);
    $addrCol   = $pickCol(['address', 'home_address', 'installation_address', 'full_address', 'location']);

    $joinedSel = $joinedCol ? "CAST($joinedCol AS TEXT) AS joined_at" : "NULL AS joined_at";
    $latSel    = $latCol    ? "CAST($latCol AS TEXT) AS loc_lat"     : "NULL AS loc_lat";
    $lngSel    = $lngCol    ? "CAST($lngCol AS TEXT) AS loc_lng"     : "NULL AS loc_lng";
    $addrSel   = $addrCol   ? "CAST($addrCol AS TEXT) AS loc_address" : "NULL AS loc_address";

    // Fetch Subscribed Clients & Calculate Grace Period Dates
    $clientsSql = "SELECT 
                    s.subscriptions_id,
                    s.monthly_bill,
                    s.due_date,
                    s.grace_days,
                    s.grace_notice_sent,
                    s.disconnection_notice_sent,
                    CASE 
                        WHEN s.status = 'Disconnected' OR u.status = 'Disconnected' THEN 'Disconnected'
                        ELSE COALESCE(s.status, u.status, 'Active')
                    END AS sub_status,
                    (s.due_date + (s.grace_days || ' days')::INTERVAL)::DATE AS grace_until_date,
                    u.user_id,
                    u.fullname,
                    u.email,
                    p.name AS promo_name,
                    p.speed_mbps,
                    $joinedSel,
                    $latSel,
                    $lngSel,
                    $addrSel
                   FROM subscriptions s
                   JOIN users u ON s.user_id = u.user_id
                   JOIN promos p ON s.promo_id = p.promos_id
                   WHERE u.role != 'admin'
                   ORDER BY 
                     CASE WHEN s.status = 'Disconnected' OR u.status = 'Disconnected' THEN 0 ELSE 1 END,
                     s.due_date ASC";
    $subscriberRecords = $pdo->query($clientsSql)->fetchAll();

    // New subscriber = joined within the last 7 days.
    // If the database has no created-date column, fall back to the 3 most recently added subscriptions.
    $newWindowDays = 7;
    $newCutoffTs = strtotime("-{$newWindowDays} days");
    $latestSubIds = array_map('intval', array_column($subscriberRecords, 'subscriptions_id'));
    rsort($latestSubIds);
    $latestSubIds = array_slice($latestSubIds, 0, 3);
    $newSubscribersCount = 0;
    foreach ($subscriberRecords as $i => $rec) {
        if (!empty($rec['joined_at'])) {
            $isNewSub = (strtotime($rec['joined_at']) >= $newCutoffTs);
        } else {
            $isNewSub = in_array((int)$rec['subscriptions_id'], $latestSubIds, true);
        }
        $subscriberRecords[$i]['is_new'] = $isNewSub;
        if ($isNewSub) $newSubscribersCount++;
    }

    // Fetch All Transactions
    $txnSql = "SELECT t.*, u.fullname 
               FROM transactions t 
               JOIN users u ON t.user_id = u.user_id 
               ORDER BY t.created_at DESC";
    $transactions = $pdo->query($txnSql)->fetchAll();

    // Overview KPI metrics
    $totalSubscribersCount = count($subscriberRecords);
    $activeCount = 0;
    $overdueCount = 0;
    $disconnectedCount = 0;
    $outstandingTotal = 0.0;

    foreach ($subscriberRecords as $subRow) {
        $st = $subRow['sub_status'];
        if ($st === 'Disconnected') {
            $disconnectedCount++;
        } elseif (strtotime($subRow['due_date']) < strtotime('today')) {
            $overdueCount++;
            $activeCount++;
        } else {
            $activeCount++;
        }
        if ($st !== 'Disconnected') {
            $outstandingTotal += (float)$subRow['monthly_bill'];
        }
    }

    // Collection buckets (Last 30, 31-60, 61-90 days)
    $colLast30 = 0.0;
    $col31to60 = 0.0;
    $col61to90 = 0.0;
    $pendingTxns = 0;
    $nowTs = time();

    foreach ($transactions as $tRow) {
        if ($tRow['status'] === 'Pending') {
            $pendingTxns++;
        } elseif ($tRow['status'] === 'Completed') {
            $ageDays = ($nowTs - strtotime($tRow['created_at'])) / 86400;
            $amt = (float)$tRow['amount'];
            if ($ageDays <= 30) {
                $colLast30 += $amt;
            } elseif ($ageDays <= 60) {
                $col31to60 += $amt;
            } elseif ($ageDays <= 90) {
                $col61to90 += $amt;
            }
        }
    }
} catch (\PDOException $e) {
    die("Admin Dashboard Query Error: " . $e->getMessage());
}

$displayName = $_SESSION['fullname'] ?? 'Admin';
$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($displayName, 0, 1))
    : strtoupper(substr($displayName, 0, 1));

$maxCol = max($colLast30, $col31to60, $col61to90, 1);
$h61to90 = max(18, (int)round(($col61to90 / $maxCol) * 115));
$h31to60 = max(18, (int)round(($col31to60 / $maxCol) * 115));
$hLast30 = max(18, (int)round(($colLast30 / $maxCol) * 115));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal - XREADYSAGE Mini ISP</title>
    <link rel="stylesheet" href="style.css?v=3.1">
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
        <a href="admin_dashboard.php" class="brand">
            <svg class="lgo"><use href="#lg-m"/></svg>
            <div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
        </a>
        <nav>
            <button type="button" class="nv on" data-nav-view="dashboard"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Dashboard</button>
            <button type="button" class="nv" data-nav-view="subscribers"><svg class="ic" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg>Subscribers</button>
            <button type="button" class="nv" data-nav-view="billing"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Billing</button>
            <button type="button" class="nv" data-nav-view="overdue"><svg class="ic" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>Overdue</button>
            <button type="button" class="nv" data-nav-view="reports"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>Reports</button>
            <button type="button" class="nv" data-nav-view="settings"><svg class="ic" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>Security</button>
        </nav>
        <div class="sp"></div>
        <a href="logout.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out</a>
    </aside>

    <main id="dashboard-top">
        <header class="top">
            <div>
                <h1 id="pageTitle">Dashboard</h1>
                <p><?= date('M j, Y') ?></p>
            </div>
            <div class="row gap-8">
                <a href="admin_dashboard.php" class="btn sm ghost">Refresh</a>
                <div class="usr" style="cursor:pointer;" data-nav-view="settings" title="Change Admin Email or Password">
                    <i><?= htmlspecialchars($initial) ?></i>
                    <div>
                        <b><?= htmlspecialchars($displayName) ?></b>
                        <small>Administrator</small>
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

            <!-- VIEW 1: DASHBOARD OVERVIEW -->
            <div data-pane="dashboard">
                <!-- 6-Card KPI Strip -->
                <div class="stats">
                    <div class="gl card stat" style="cursor:pointer;" data-nav-view="subscribers">
                        <span class="lbl">Subscribers</span>
                        <b><?= (int)$totalSubscribersCount ?></b>
                    </div>
                    <div class="gl card stat g" style="cursor:pointer;" data-nav-view="subscribers">
                        <span class="lbl">Active</span>
                        <b><?= (int)$activeCount ?></b>
                    </div>
                    <div class="gl card stat o" style="cursor:pointer;" data-nav-view="overdue">
                        <span class="lbl">Overdue</span>
                        <b><?= (int)$overdueCount ?></b>
                    </div>
                    <div class="gl card stat r" style="cursor:pointer; text-align:left;" data-nav-view="disconnected">
                        <span class="lbl">Disconnected</span>
                        <b><?= (int)$disconnectedCount ?></b>
                    </div>
                    <div class="gl card stat">
                        <span class="lbl">Collected, last 30 days</span>
                        <b>₱<?= number_format($colLast30, 0) ?></b>
                    </div>
                    <div class="gl card stat">
                        <span class="lbl">Outstanding</span>
                        <b>₱<?= number_format($outstandingTotal, 0) ?></b>
                    </div>
                </div>

                <!-- 5-Step Collection Workflow Card -->
                <div class="gl card">
                    <h3>Collection workflow</h3>
                    <small>The monthly routine, from records to disconnection.</small>
                    <div class="flow">
                        <button type="button" data-nav-view="subscribers">
                            <em>1</em>
                            <span><b>Subscriber records</b><small><?= (int)$totalSubscribersCount ?> accounts</small></span>
                        </button>
                        <form action="admin_dashboard.php" method="POST">
                            <button type="submit" name="send_bulk_due_notices">
                                <em>2</em>
                                <span><b>Send bulk due notice</b><small>Email reminders via Brevo</small></span>
                            </button>
                        </form>
                        <button type="button" data-nav-view="billing">
                            <em>3</em>
                            <span><b>Payment received?</b><small><?= (int)$pendingTxns ?> pending verification</small></span>
                        </button>
                        <button type="button" data-nav-view="overdue">
                            <em>4</em>
                            <span><b>Overdue accounts and days</b><small><?= (int)$overdueCount ?> overdue</small></span>
                        </button>
                        <button type="button" data-nav-view="overdue">
                            <em>5</em>
                            <span><b>Grace, notice, disconnect</b><small><?= (int)$disconnectedCount ?> disconnected</small></span>
                        </button>
                    </div>
                </div>

                <!-- Two-Column Overview: Collections Chart + Quick Actions & Recent Payments -->
                <div class="grid2">
                    <!-- Left Card: Collections Bar Chart -->
                    <div class="gl card">
                        <h3>Collections</h3>
                        <div class="bars">
                            <div>
                                <i style="height: <?= $h61to90 ?>px"></i>
                                <b>₱<?= number_format($col61to90, 0) ?></b>
                                <small>61–90 days ago</small>
                            </div>
                            <div>
                                <i style="height: <?= $h31to60 ?>px"></i>
                                <b>₱<?= number_format($col31to60, 0) ?></b>
                                <small>31–60 days ago</small>
                            </div>
                            <div>
                                <i style="height: <?= $hLast30 ?>px"></i>
                                <b>₱<?= number_format($colLast30, 0) ?></b>
                                <small>Last 30 days</small>
                            </div>
                        </div>
                    </div>

                    <!-- Right Card: Quick Actions & Recent Payments -->
                    <div class="gl card">
                        <h3>Quick actions</h3>
                        <div class="qa">
                            <button type="button" data-nav-view="billing" class="btn block">Verify pending payments (<?= (int)$pendingTxns ?>)</button>
                            <button type="button" data-nav-view="subscribers" class="btn block ghost">Manage subscriber records</button>
                            <form action="admin_dashboard.php" method="POST">
                                <button type="submit" name="send_bulk_due_notices" class="btn block ghost">Send bulk due notice</button>
                            </form>
                        </div>

                        <h3>Recent payments</h3>
                        <ul class="kv">
                            <?php $recentTxns = array_slice($transactions, 0, 4); ?>
                            <?php if (!empty($recentTxns)): ?>
                                <?php foreach ($recentTxns as $rTxn): ?>
                                    <li>
                                        <span>
                                            <strong><?= htmlspecialchars($rTxn['fullname']) ?></strong>
                                            <small><?= date('F Y', strtotime($rTxn['created_at'])) ?> &middot; <?= htmlspecialchars($rTxn['payment_method']) ?></small>
                                        </span>
                                        <b>₱<?= number_format($rTxn['amount'], 0) ?></b>
                                    </li>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <li><span class="mut">No recent transactions yet.</span></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- VIEW 2 & 4: SUBSCRIBERS / OVERDUE TRACKING -->
            <section id="clients" class="gl card section-card" data-pane="subscribers" hidden>
                <div class="row wrap">
                    <div>
                        <h3 id="clientsHeading">Subscribed Clients Tracking</h3>
                        <small id="clientsSubheading">Manage subscriber plans, grace periods, and account status.</small>
                    </div>
                    <div class="row gap-8 bulk-tools">
                        <input type="text" class="inp" placeholder="Search clients" data-table-search="#clientsTable">
                        <form action="admin_dashboard.php" method="POST" class="bulk-form">
                            <button type="submit" name="send_bulk_due_notices" class="btn bulk-btn">Send Bulk Due Notices</button>
                        </form>
                    </div>
                </div>

                <div class="table-wrapper">
                    <table class="data-table stack" id="clientsTable">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Plan Details</th>
                                <th>Monthly Bill</th>
                                <th>Due Date</th>
                                <th>Grace Until Date</th>
                                <th>Status</th>
                                <th>Set Grace Days</th>
                                <th>Disconnection Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subscriberRecords as $client): ?>
                                <?php
                                    $isDisconnectedRow = ($client['sub_status'] === 'Disconnected');
                                    $isPastDueRow = (!$isDisconnectedRow && strtotime($client['due_date']) < strtotime('today'));
                                    $isOverdueRow = ($isDisconnectedRow || $isPastDueRow);
                                    $displayStatus = $isDisconnectedRow ? 'Disconnected' : ($isPastDueRow ? 'Overdue' : $client['sub_status']);

                                    $isNewClient = !empty($client['is_new']);
                                    $locLat = trim((string)($client['loc_lat'] ?? ''));
                                    $locLng = trim((string)($client['loc_lng'] ?? ''));
                                    $locAddr = trim((string)($client['loc_address'] ?? ''));
                                    $hasCoords = (is_numeric($locLat) && is_numeric($locLng)
                                                  && abs((float)$locLat) <= 90 && abs((float)$locLng) <= 180);
                                    if (!$hasCoords) { $locLat = ''; $locLng = ''; }
                                    $hasLocation = ($hasCoords || $locAddr !== '');
                                ?>
                                <tr class="<?= $isNewClient ? 'new-sub' : '' ?>" data-new="<?= $isNewClient ? '1' : '0' ?>" data-overdue="<?= $isOverdueRow ? '1' : '0' ?>" data-disconnected="<?= $isDisconnectedRow ? '1' : '0' ?>">
                                    <td data-l="Client">
                                        <div class="client-name">
                                            <strong><?= htmlspecialchars($client['fullname']) ?></strong>
                                            <?php if ($isNewClient): ?>
                                                <span class="chip New">New</span>
                                            <?php endif; ?>
                                        </div>
                                        <small><?= htmlspecialchars($client['email']) ?></small>
                                        <button type="button"
                                                class="btn sm ghost loc-btn<?= $hasLocation ? '' : ' is-empty' ?>"
                                                data-see-location
                                                data-client-name="<?= htmlspecialchars($client['fullname']) ?>"
                                                data-lat="<?= htmlspecialchars($locLat) ?>"
                                                data-lng="<?= htmlspecialchars($locLng) ?>"
                                                data-address="<?= htmlspecialchars($locAddr) ?>">
                                            <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                            See location
                                        </button>
                                    </td>
                                    <td data-l="Plan"><?= htmlspecialchars($client['promo_name']) ?> (<?= htmlspecialchars($client['speed_mbps']) ?> Mbps)</td>
                                    <td data-l="Monthly Bill">₱<?= number_format($client['monthly_bill'], 2) ?></td>
                                    <td data-l="Due Date">
                                        <strong><?= htmlspecialchars($client['due_date']) ?></strong>
                                        <?php $isWithinDueWindow = (!$isDisconnectedRow && strtotime($client['due_date']) <= strtotime('+3 days')); ?>
                                        <?php if (!empty($client['grace_notice_sent']) && $isWithinDueWindow): ?>
                                            <span class="chip Pending">Due notice sent</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-l="Grace Until">
                                        <strong class="text-danger"><?= date('M d, Y', strtotime($client['grace_until_date'])) ?></strong>
                                        <small>(+<?= htmlspecialchars($client['grace_days']) ?> Days)</small>
                                    </td>
                                    <td data-l="Status">
                                        <span class="chip <?= htmlspecialchars($displayStatus) ?>"><?= htmlspecialchars($displayStatus) ?></span>
                                        <?php if (!empty($client['disconnection_notice_sent']) && !$isDisconnectedRow): ?>
                                            <small class="text-danger bold">Disc. notice sent</small>
                                        <?php endif; ?>
                                    </td>
                                    <td data-l="Grace Days">
                                        <form action="admin_dashboard.php" method="POST" class="action-row">
                                            <input type="hidden" name="subscriptions_id" value="<?= (int)$client['subscriptions_id'] ?>">
                                            <input type="number" name="grace_days" value="<?= (int)$client['grace_days'] ?>" class="grace-input" min="0" max="30" required>
                                            <button type="submit" name="update_grace" class="btn sm ghost">Set</button>
                                        </form>
                                    </td>
                                    <td class="r">
                                        <div class="action-row">
                                            <?php if ($isPastDueRow): ?>
                                                <form action="admin_dashboard.php" method="POST">
                                                    <input type="hidden" name="subscriptions_id" value="<?= (int)$client['subscriptions_id'] ?>">
                                                    <button type="submit" name="send_disconnection_notice" class="btn sm ghost">Notice Disc.</button>
                                                </form>
                                                <button type="button" class="btn sm danger" data-confirm-disconnect="<?= (int)$client['subscriptions_id'] ?>" data-client-name="<?= htmlspecialchars($client['fullname']) ?>">Disconnect</button>
                                            <?php elseif ($isDisconnectedRow): ?>
                                                <form action="admin_dashboard.php" method="POST">
                                                    <input type="hidden" name="subscriptions_id" value="<?= (int)$client['subscriptions_id'] ?>">
                                                    <button type="submit" name="reconnect_client" class="btn sm btn-success">Reconnect</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="mut">Up to date</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- VIEW 3: BILLING & PAYMENT VERIFICATION -->
            <section id="payments" class="gl card section-card" data-pane="billing" hidden>
                <div class="row wrap">
                    <div>
                        <h3>Payments &amp; Receipt Issuance</h3>
                        <small>Verify uploaded payment proofs and issue official receipts.</small>
                    </div>
                    <input type="text" class="inp" placeholder="Search payments" data-table-search="#paymentsTable">
                </div>

                <div class="table-wrapper">
                    <table class="data-table stack" id="paymentsTable">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Client</th>
                                <th>Method</th>
                                <th>Amount</th>
                                <th>Proof of Payment</th>
                                <th>Status</th>
                                <th>Action / Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $txn): ?>
                                <tr>
                                    <td data-l="Ref #"><strong><?= htmlspecialchars($txn['reference_number']) ?></strong></td>
                                    <td data-l="Client"><?= htmlspecialchars($txn['fullname']) ?></td>
                                    <td data-l="Method"><?= htmlspecialchars($txn['payment_method']) ?></td>
                                    <td data-l="Amount">₱<?= number_format($txn['amount'], 2) ?></td>

                                    <td data-l="Proof">
                                        <?php if (!empty($txn['payment_proof'])): ?>
                                            <?php
                                                $rawProof = $txn['payment_proof'];
                                                $isDataUri = (strpos($rawProof, 'data:') === 0);
                                            ?>
                                            <?php if ($isDataUri): ?>
                                                <?php if (strpos($rawProof, 'data:image/') === 0): ?>
                                                    <img src="<?= htmlspecialchars($rawProof) ?>" alt="Proof" class="proof-thumbnail">
                                                <?php else: ?>
                                                    <a href="<?= htmlspecialchars($rawProof) ?>" download="<?= htmlspecialchars($txn['reference_number']) ?>.pdf" class="btn sm ghost">Download PDF</a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php
                                                    $ext = strtolower(pathinfo($rawProof, PATHINFO_EXTENSION));
                                                    $filePath = 'uploads/' . htmlspecialchars($rawProof);
                                                ?>
                                                <?php if (in_array($ext, ['jpg', 'jpeg', 'png'])): ?>
                                                    <a href="<?= $filePath ?>" target="_blank" rel="noopener">
                                                        <img src="<?= $filePath ?>" alt="Proof" class="proof-thumbnail">
                                                    </a>
                                                <?php else: ?>
                                                    <a href="<?= $filePath ?>" target="_blank" rel="noopener" class="btn sm ghost">View Document</a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="mut">No File</span>
                                        <?php endif; ?>
                                    </td>

                                    <td data-l="Status">
                                        <span class="chip <?= htmlspecialchars($txn['status']) ?>"><?= htmlspecialchars($txn['status']) ?></span>
                                    </td>
                                    <td class="r">
                                        <?php if ($txn['status'] === 'Pending'): ?>
                                            <form action="admin_dashboard.php" method="POST" class="action-row">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$txn['transaction_id'] ?>">
                                                <button type="submit" name="action" value="Completed" class="btn sm btn-success">Approve</button>
                                                <button type="submit" name="action" value="Failed" class="btn sm danger">Reject</button>
                                            </form>
                                        <?php elseif ($txn['status'] === 'Completed'): ?>
                                            <a href="generate_receipt.php?id=<?= (int)$txn['transaction_id'] ?>" target="_blank" rel="noopener" class="btn sm ghost">Issue Receipt</a>
                                        <?php else: ?>
                                            <span class="mut">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- VIEW 5: REPORTS -->
            <div data-pane="reports" hidden>
                <div class="grid2">
                    <div class="gl card">
                        <h3>Collections Breakdown</h3>
                        <div class="bars">
                            <div>
                                <i style="height: <?= $h61to90 ?>px"></i>
                                <b>₱<?= number_format($col61to90, 0) ?></b>
                                <small>61–90 days ago</small>
                            </div>
                            <div>
                                <i style="height: <?= $h31to60 ?>px"></i>
                                <b>₱<?= number_format($col31to60, 0) ?></b>
                                <small>31–60 days ago</small>
                            </div>
                            <div>
                                <i style="height: <?= $hLast30 ?>px"></i>
                                <b>₱<?= number_format($colLast30, 0) ?></b>
                                <small>Last 30 days</small>
                            </div>
                        </div>
                    </div>
                    <div class="gl card">
                        <div class="row wrap">
                            <h3>Account &amp; Billing Summary</h3>
                            <a href="admin_dashboard.php?export=csv" class="btn sm">Export CSV</a>
                        </div>
                        <ul class="kv">
                            <li><span>Total Active Subscribers</span><b><?= (int)$activeCount ?></b></li>
                            <li><span>Overdue Accounts</span><b><?= (int)$overdueCount ?></b></li>
                            <li><span>Disconnected Accounts</span><b><?= (int)$disconnectedCount ?></b></li>
                            <li><span>Pending Payment Verifications</span><b><?= (int)$pendingTxns ?></b></li>
                            <li><span>Collected (Last 30 Days)</span><b>₱<?= number_format($colLast30, 2) ?></b></li>
                            <li><span>Total Monthly Recurring Billing</span><b>₱<?= number_format($outstandingTotal, 2) ?></b></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- VIEW 6: ADMIN SECURITY / EMAIL & PASSWORD -->
            <div data-pane="settings" hidden>
                <div class="gl card" style="margin-bottom:18px;">
                    <h3>GCash &amp; Maya QR Payment Settings</h3>
                    <small>Upload your GCash and Maya QR codes so subscribers can scan and pay directly on the Pay Bill page.</small>
                    <form action="admin_dashboard.php" method="POST" enctype="multipart/form-data" class="mt-20">
                        <div class="grid2">
                            <div>
                                <label>GCash Account Name
                                    <input type="text" name="gcash_name" value="<?= htmlspecialchars($walletSettings['gcash_name']) ?>" required>
                                </label>
                                <label>GCash Mobile Number
                                    <input type="text" name="gcash_number" value="<?= htmlspecialchars($walletSettings['gcash_number']) ?>" required>
                                </label>
                                <label>Upload GCash QR Image (PNG/JPG)
                                    <input type="file" name="gcash_qr_file" accept="image/*" class="file-input">
                                </label>
                                <?php if (!empty($walletSettings['gcash_qr'])): ?>
                                    <img src="<?= htmlspecialchars($walletSettings['gcash_qr']) ?>" alt="Current GCash QR" style="width:110px; height:110px; object-fit:contain; border-radius:10px; border:1px solid rgba(148,163,184,.35); margin-top:8px; background:#fff; padding:4px;">
                                <?php endif; ?>
                            </div>
                            <div>
                                <label>Maya Account Name
                                    <input type="text" name="maya_name" value="<?= htmlspecialchars($walletSettings['maya_name']) ?>" required>
                                </label>
                                <label>Maya Mobile Number
                                    <input type="text" name="maya_number" value="<?= htmlspecialchars($walletSettings['maya_number']) ?>" required>
                                </label>
                                <label>Upload Maya QR Image (PNG/JPG)
                                    <input type="file" name="maya_qr_file" accept="image/*" class="file-input">
                                </label>
                                <?php if (!empty($walletSettings['maya_qr'])): ?>
                                    <img src="<?= htmlspecialchars($walletSettings['maya_qr']) ?>" alt="Current Maya QR" style="width:110px; height:110px; object-fit:contain; border-radius:10px; border:1px solid rgba(148,163,184,.35); margin-top:8px; background:#fff; padding:4px;">
                                <?php endif; ?>
                            </div>
                        </div>
                        <button type="submit" name="save_ewallet_settings" class="btn block mt-14">Save QR Codes &amp; Wallet Info</button>
                    </form>
                </div>

                <div class="grid2">
                    <div class="gl card">
                        <h3>Admin Recovery Email</h3>
                        <small>Set your real Gmail address so you can reset your password anytime using "Forgot Admin Password?".</small>
                        <form action="admin_dashboard.php" method="POST" class="mt-20">
                            <label>Admin Email Address
                                <input type="email" name="admin_email" value="<?= htmlspecialchars($currentAdminEmail) ?>" required>
                            </label>
                            <button type="submit" name="update_admin_email" class="btn block ghost mt-14">Save Admin Email</button>
                        </form>
                    </div>

                    <div class="gl card">
                        <h3>Change Admin Password</h3>
                        <small>Update the password used to sign in to the Administrator Portal.</small>
                        <form action="admin_dashboard.php" method="POST" class="mt-20">
                            <label>Current Password
                                <input type="password" name="current_password" required>
                            </label>
                            <label>New Password (min. 6 characters)
                                <input type="password" name="new_password" required>
                            </label>
                            <label>Confirm New Password
                                <input type="password" name="confirm_password" required>
                            </label>
                            <button type="submit" name="change_admin_password" class="btn block mt-14">Update Admin Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- Bottom navigation (mobile) -->
    <nav class="bnav gl">
        <button type="button" class="bn on" data-nav-view="dashboard"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Dashboard</span></button>
        <button type="button" class="bn" data-nav-view="subscribers"><svg class="ic" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg><span>Subscribers</span></button>
        <button type="button" class="bn" data-nav-view="billing"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Billing</span></button>
        <button type="button" class="bn" data-nav-view="overdue"><svg class="ic" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg><span>Overdue</span></button>
        <button type="button" class="bn" data-nav-view="reports"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg><span>Reports</span></button>
        <button type="button" class="bn" data-nav-view="settings"><svg class="ic" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg><span>Security</span></button>
    </nav>
</div>

<!-- Glassmorphic Disconnect Confirmation Modal -->
<div class="ov" id="disconnectModal" style="display: none;" hidden>
    <div class="gl md">
        <h3>Confirm Disconnection</h3>
        <p class="mut mt-14">Are you sure you want to disconnect <strong id="disconnectClientLabel">this account</strong>? Their internet access status will be set to Disconnected.</p>
        <form action="admin_dashboard.php" method="POST" class="row end gap-8">
            <input type="hidden" name="subscriptions_id" id="disconnectSubId" value="">
            <button type="button" class="btn ghost" id="cancelDisconnectBtn">Cancel</button>
            <button type="submit" name="disconnect_client" class="btn danger">Disconnect Account</button>
        </form>
    </div>
</div>

<!-- Subscriber Location Modal -->
<div class="ov" id="locationModal" style="display: none;" hidden>
    <div class="gl md loc-md">
        <h3>Subscriber Location</h3>
        <p class="mut mt-14"><strong id="locClientLabel">Subscriber</strong><br><span id="locAddressLabel"></span></p>
        <div class="loc-map" id="locMapWrap">
            <iframe id="locMapFrame" title="Subscriber location map" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
        </div>
        <p class="mut loc-empty" id="locEmpty" hidden>No location is saved for this subscriber yet.</p>
        <div class="row end gap-8 loc-actions">
            <a id="locOpenLink" class="btn ghost" href="#" target="_blank" rel="noopener">Open in Google Maps</a>
            <button type="button" class="btn" id="closeLocationBtn">Close</button>
        </div>
    </div>
</div>

<script src="script.js?v=1.0"></script>
<script>
(function () {
    const titles = {
        dashboard: 'Dashboard',
        subscribers: 'Subscribers',
        billing: 'Billing',
        overdue: 'Overdue & Disconnections',
        disconnected: 'Disconnected Accounts',
        reports: 'Reports',
        settings: 'Security & Password'
    };

    const panes = document.querySelectorAll('[data-pane]');
    const navTriggers = document.querySelectorAll('[data-nav-view]');
    const pageTitle = document.getElementById('pageTitle');
    const clientsHeading = document.getElementById('clientsHeading');
    const clientsSubheading = document.getElementById('clientsSubheading');
    const clientRows = document.querySelectorAll('#clientsTable tbody tr');

    function setView(view) {
        if (!titles[view]) view = 'dashboard';
        pageTitle.textContent = titles[view];

        panes.forEach(function (pane) {
            const p = pane.getAttribute('data-pane');
            const showSubscribersPane = (view === 'subscribers' || view === 'overdue' || view === 'disconnected') && p === 'subscribers';
            pane.hidden = !(p === view || showSubscribersPane);
        });

        if (view === 'disconnected') {
            clientsHeading.textContent = 'Disconnected Accounts';
            clientsSubheading.textContent = 'Showing suspended/disconnected accounts ready for reconnection.';
            clientRows.forEach(function (row) {
                row.style.display = row.getAttribute('data-disconnected') === '1' ? '' : 'none';
            });
        } else if (view === 'overdue') {
            clientsHeading.textContent = 'Overdue & Disconnected Accounts';
            clientsSubheading.textContent = 'Showing accounts past due date or currently disconnected.';
            clientRows.forEach(function (row) {
                row.style.display = row.getAttribute('data-overdue') === '1' ? '' : 'none';
            });
        } else if (view === 'subscribers') {
            clientsHeading.textContent = 'Subscribed Clients Tracking';
            clientsSubheading.textContent = 'Manage subscriber plans, grace periods, and account status.';
            clientRows.forEach(function (row) {
                row.style.display = '';
            });
        }

        const activeNav = (view === 'disconnected') ? 'overdue' : view;
        navTriggers.forEach(function (btn) {
            if (btn.classList.contains('nv') || btn.classList.contains('bn')) {
                btn.classList.toggle('on', btn.getAttribute('data-nav-view') === activeNav);
            }
        });

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    navTriggers.forEach(function (btn) {
        btn.addEventListener('click', function () {
            setView(btn.getAttribute('data-nav-view'));
        });
    });

    // Disconnect modal handlers
    const modal = document.getElementById('disconnectModal');
    const subInput = document.getElementById('disconnectSubId');
    const nameLabel = document.getElementById('disconnectClientLabel');
    const cancelBtn = document.getElementById('cancelDisconnectBtn');

    document.querySelectorAll('[data-confirm-disconnect]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            subInput.value = btn.getAttribute('data-confirm-disconnect');
            nameLabel.textContent = btn.getAttribute('data-client-name') || 'this account';
            modal.hidden = false;
            modal.style.display = 'grid';
        });
    });

    if (cancelBtn) {
        cancelBtn.addEventListener('click', function () {
            modal.hidden = true;
            modal.style.display = 'none';
        });
    }
    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                modal.hidden = true;
                modal.style.display = 'none';
            }
        });
    }

    // See-location modal handlers
    const locModal = document.getElementById('locationModal');
    const locFrame = document.getElementById('locMapFrame');
    const locWrap = document.getElementById('locMapWrap');
    const locEmpty = document.getElementById('locEmpty');
    const locName = document.getElementById('locClientLabel');
    const locAddress = document.getElementById('locAddressLabel');
    const locLink = document.getElementById('locOpenLink');
    const locClose = document.getElementById('closeLocationBtn');

    function closeLocation() {
        locModal.hidden = true;
        locModal.style.display = 'none';
        locFrame.removeAttribute('src');
    }

    document.querySelectorAll('[data-see-location]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const lat = (btn.getAttribute('data-lat') || '').trim();
            const lng = (btn.getAttribute('data-lng') || '').trim();
            const addr = (btn.getAttribute('data-address') || '').trim();
            const query = (lat && lng) ? (lat + ',' + lng) : addr;

            locName.textContent = btn.getAttribute('data-client-name') || 'Subscriber';
            locAddress.textContent = addr;

            if (query) {
                locFrame.src = 'https://maps.google.com/maps?q=' + encodeURIComponent(query) + '&z=17&output=embed';
                locLink.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(query);
                locLink.hidden = false;
                locWrap.hidden = false;
                locEmpty.hidden = true;
            } else {
                locFrame.removeAttribute('src');
                locLink.hidden = true;
                locWrap.hidden = true;
                locEmpty.hidden = false;
            }

            locModal.hidden = false;
            locModal.style.display = 'grid';
        });
    });

    if (locClose) locClose.addEventListener('click', closeLocation);
    if (locModal) {
        locModal.addEventListener('click', function (e) {
            if (e.target === locModal) closeLocation();
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && locModal && !locModal.hidden) closeLocation();
    });

    setView('dashboard');
})();
</script>
</body>
</html>