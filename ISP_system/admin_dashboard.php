<?php
session_start();
require_once 'db.php';

// Security Check: Restrict strictly to Admin role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$message = '';
$error = '';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. Approve / Reject Payments
    if (isset($_POST['action'], $_POST['transaction_id']) && in_array($_POST['action'], ['Completed', 'Failed'])) {
        try {
            $txn_id = (int)$_POST['transaction_id'];
            $status = $_POST['action'];
            
            // Update Transaction Status
            $stmt = $pdo->prepare("UPDATE transactions SET status = :status WHERE transaction_id = :id");
            $stmt->execute([':status' => $status, ':id' => $txn_id]);
            
            // If completed, reactivate account, clear notices, and push due_date forward by 1 month
            if ($status === 'Completed') {
                $getUserIdStmt = $pdo->prepare("SELECT user_id FROM transactions WHERE transaction_id = :id");
                $getUserIdStmt->execute([':id' => $txn_id]);
                $target_user_id = $getUserIdStmt->fetchColumn();

                if ($target_user_id) {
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
                }
            }
            
            $message = "Transaction #{$txn_id} updated to '{$status}'.";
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

    // 3. Send Bulk Payment Due Notices
    if (isset($_POST['send_bulk_due_notices'])) {
        try {
            $sql = "UPDATE subscriptions 
                    SET grace_notice_sent = true 
                    WHERE due_date <= CURRENT_DATE + INTERVAL '3 days' AND status != 'Disconnected'";
            $pdo->exec($sql);
            $message = "Bulk payment due notices flagged for all clients due within 3 days.";
        } catch (\PDOException $e) {
            $error = "Failed to send bulk notices: " . $e->getMessage();
        }
    }

    // 4. Send Notice of Disconnection
    if (isset($_POST['send_disconnection_notice'])) {
        try {
            $sub_id = (int)$_POST['subscriptions_id'];
            $stmt = $pdo->prepare("UPDATE subscriptions SET disconnection_notice_sent = true WHERE subscriptions_id = :id");
            $stmt->execute([':id' => $sub_id]);
            $message = "Notice of Disconnection issued to client.";
        } catch (\PDOException $e) {
            $error = "Failed to send disconnection notice: " . $e->getMessage();
        }
    }

    // 5. Update Account Status to Disconnected
    if (isset($_POST['disconnect_client'])) {
        try {
            $sub_id = (int)$_POST['subscriptions_id'];
            
            $stmt = $pdo->prepare("SELECT user_id FROM subscriptions WHERE subscriptions_id = :id");
            $stmt->execute([':id' => $sub_id]);
            $uid = $stmt->fetchColumn();

            if ($uid) {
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

                $message = "Client account #{$uid} successfully reconnected.";
            }
        } catch (\PDOException $e) {
            $error = "Failed to reconnect account: " . $e->getMessage();
        }
    }
}

try {
    // Analytics Counters
    $activeCount = $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'Active'")->fetchColumn();
    $disconnectedCount = $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'Disconnected'")->fetchColumn();
    $pendingTxns = $pdo->query("SELECT COUNT(*) FROM transactions WHERE status = 'Pending'")->fetchColumn();

    // Fetch Subscribed Clients Tracking
    $clientsSql = "SELECT 
                    s.subscriptions_id, s.user_id, s.monthly_bill, s.due_date, s.grace_days, 
                    (s.due_date + (s.grace_days || ' days')::INTERVAL)::DATE AS grace_until_date,
                    COALESCE(s.status, 'Active') AS sub_status, s.grace_notice_sent, s.disconnection_notice_sent,
                    u.fullname, u.email,
                    p.name AS promo_name, p.speed_mbps
                   FROM subscriptions s
                   JOIN users u ON s.user_id = u.user_id
                   JOIN promos p ON s.promo_id = p.promos_id
                   ORDER BY s.due_date ASC";
    $subscribedClients = $pdo->query($clientsSql)->fetchAll();

    // Fetch Transactions Including Payment Proof Files
    $txnSql = "SELECT t.transaction_id, t.reference_number, t.amount, t.payment_method, t.status, t.payment_proof, t.created_at, u.fullname 
               FROM transactions t
               JOIN users u ON t.user_id = u.user_id
               ORDER BY t.created_at DESC";
    $transactions = $pdo->query($txnSql)->fetchAll();

} catch (\PDOException $e) {
    die("Database Query Failed: " . $e->getMessage());
}

$displayName = $_SESSION['fullname'] ?? 'Administrator';
$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($displayName, 0, 1))
    : strtoupper(substr($displayName, 0, 1));

// Derived visual values from existing fetched arrays (zero extra SQL queries)
$totalSubscribersCount = count($subscribedClients);
$overdueCount = 0;
$outstandingTotal = 0.0;
foreach ($subscribedClients as $sc) {
    if ($sc['sub_status'] !== 'Disconnected' && strtotime($sc['due_date']) < strtotime('today')) {
        $overdueCount++;
    }
    if ($sc['sub_status'] !== 'Disconnected') {
        $outstandingTotal += (float)$sc['monthly_bill'];
    }
}

$colLast30 = 0.0;
$col31to60 = 0.0;
$col61to90 = 0.0;
$nowTs = time();
foreach ($transactions as $tx) {
    if ($tx['status'] === 'Completed') {
        $ageDays = ($nowTs - strtotime($tx['created_at'])) / 86400;
        if ($ageDays <= 30) {
            $colLast30 += (float)$tx['amount'];
        } elseif ($ageDays <= 60) {
            $col31to60 += (float)$tx['amount'];
        } elseif ($ageDays <= 90) {
            $col61to90 += (float)$tx['amount'];
        }
    }
}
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
        <a href="admin_dashboard.php" class="brand">
            <svg class="lgo"><use href="#lg-m"/></svg>
            <div class="wm"><p><b>XREADY</b><span>SAGE</span></p><small>MINI ISP</small></div>
        </a>
        <nav>
            <a href="#dashboard-top" class="nv on"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Dashboard</a>
            <a href="#clients" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg>Subscribers</a>
            <a href="#payments" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg>Billing</a>
            <a href="#clients" class="nv"><svg class="ic" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>Overdue</a>
            <a href="#collections-overview" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg>Reports</a>
        </nav>
        <div class="sp"></div>
        <a href="logout.php" class="nv"><svg class="ic" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Sign out</a>
    </aside>

    <main id="dashboard-top">
        <header class="top">
            <div>
                <h1>Dashboard</h1>
                <p><?= date('M j, Y') ?></p>
            </div>
            <div class="row gap-8">
                <a href="admin_dashboard.php" class="btn sm ghost">Refresh</a>
                <div class="usr">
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

            <!-- 6-Card KPI Strip (matches screenshot layout) -->
            <div class="stats">
                <div class="gl card stat">
                    <span class="lbl">Subscribers</span>
                    <b><?= (int)$totalSubscribersCount ?></b>
                </div>
                <div class="gl card stat g">
                    <span class="lbl">Active</span>
                    <b><?= (int)$activeCount ?></b>
                </div>
                <div class="gl card stat o">
                    <span class="lbl">Overdue</span>
                    <b><?= (int)$overdueCount ?></b>
                </div>
                <div class="gl card stat r">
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
                    <a href="#clients">
                        <em>1</em>
                        <span><b>Subscriber records</b><small><?= (int)$totalSubscribersCount ?> accounts</small></span>
                    </a>
                    <form action="admin_dashboard.php" method="POST">
                        <button type="submit" name="send_bulk_due_notices">
                            <em>2</em>
                            <span><b>Send bulk due notice</b><small><?= (int)$totalSubscribersCount ?> with balances</small></span>
                        </button>
                    </form>
                    <a href="#payments">
                        <em>3</em>
                        <span><b>Payment received?</b><small><?= (int)$pendingTxns ?> pending verification</small></span>
                    </a>
                    <a href="#clients">
                        <em>4</em>
                        <span><b>Overdue accounts and days</b><small><?= (int)$overdueCount ?> overdue</small></span>
                    </a>
                    <a href="#clients">
                        <em>5</em>
                        <span><b>Grace, notice, disconnect</b><small><?= (int)$disconnectedCount ?> disconnected</small></span>
                    </a>
                </div>
            </div>

            <!-- Two-Column Overview: Collections Chart + Quick Actions & Recent Payments -->
            <div id="collections-overview" class="grid2">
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
                        <a href="#payments" class="btn block">Verify pending payments (<?= (int)$pendingTxns ?>)</a>
                        <a href="#clients" class="btn block ghost">Manage subscriber records</a>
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

            <!-- Subscribed Client Tracking -->
            <section id="clients" class="gl card section-card">
                <div class="row wrap">
                    <h3>Subscribed Clients Tracking</h3>
                    <div class="row gap-8">
                        <input type="text" class="inp" placeholder="Search clients" data-table-search="#clientsTable">
                        <form action="admin_dashboard.php" method="POST">
                            <button type="submit" name="send_bulk_due_notices" class="btn">Send Bulk Due Notices</button>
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
                            <?php foreach ($subscribedClients as $client): ?>
                                <tr>
                                    <td data-l="Client">
                                        <strong><?= htmlspecialchars($client['fullname']) ?></strong>
                                        <small><?= htmlspecialchars($client['email']) ?></small>
                                    </td>
                                    <td data-l="Plan"><?= htmlspecialchars($client['promo_name']) ?> (<?= htmlspecialchars($client['speed_mbps']) ?> Mbps)</td>
                                    <td data-l="Monthly Bill">₱<?= number_format($client['monthly_bill'], 2) ?></td>
                                    <td data-l="Due Date">
                                        <strong><?= htmlspecialchars($client['due_date']) ?></strong>
                                        <?php if (!empty($client['grace_notice_sent'])): ?>
                                            <span class="chip Pending">Due notice sent</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-l="Grace Until">
                                        <strong class="text-danger"><?= date('M d, Y', strtotime($client['grace_until_date'])) ?></strong>
                                        <small>(+<?= htmlspecialchars($client['grace_days']) ?> Days)</small>
                                    </td>
                                    <td data-l="Status">
                                        <span class="chip <?= htmlspecialchars($client['sub_status']) ?>"><?= htmlspecialchars($client['sub_status']) ?></span>
                                        <?php if (!empty($client['disconnection_notice_sent'])): ?>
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
                                            <form action="admin_dashboard.php" method="POST">
                                                <input type="hidden" name="subscriptions_id" value="<?= (int)$client['subscriptions_id'] ?>">
                                                <button type="submit" name="send_disconnection_notice" class="btn sm ghost">Notice Disc.</button>
                                            </form>
                                            <?php if ($client['sub_status'] !== 'Disconnected'): ?>
                                                <form action="admin_dashboard.php" method="POST">
                                                    <input type="hidden" name="subscriptions_id" value="<?= (int)$client['subscriptions_id'] ?>">
                                                    <button type="submit" name="disconnect_client" class="btn sm danger" onclick="return confirm('Are you sure you want to disconnect this account?');">Disconnect</button>
                                                </form>
                                            <?php else: ?>
                                                <form action="admin_dashboard.php" method="POST">
                                                    <input type="hidden" name="subscriptions_id" value="<?= (int)$client['subscriptions_id'] ?>">
                                                    <button type="submit" name="reconnect_client" class="btn sm btn-success">Reconnect</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Payment Verification & Receipt Issuance -->
            <section id="payments" class="gl card section-card">
                <div class="row wrap">
                    <h3>Payments &amp; Receipt Issuance</h3>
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
                                                $ext = strtolower(pathinfo($txn['payment_proof'], PATHINFO_EXTENSION));
                                                $filePath = 'uploads/' . htmlspecialchars($txn['payment_proof']);
                                            ?>
                                            <?php if (in_array($ext, ['jpg', 'jpeg', 'png'])): ?>
                                                <a href="<?= $filePath ?>" target="_blank" rel="noopener">
                                                    <img src="<?= $filePath ?>" alt="Proof" class="proof-thumbnail">
                                                </a>
                                            <?php else: ?>
                                                <a href="<?= $filePath ?>" target="_blank" rel="noopener" class="btn sm ghost">View Document</a>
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
        </section>
    </main>

    <!-- Bottom navigation (mobile) -->
    <nav class="bnav gl">
        <a href="#dashboard-top" class="bn on"><svg class="ic" viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>Dashboard</span></a>
        <a href="#clients" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></svg><span>Subscribers</span></a>
        <a href="#payments" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M2 6h20v12H2zM2 10h20"/></svg><span>Billing</span></a>
        <a href="#collections-overview" class="bn"><svg class="ic" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/></svg><span>Reports</span></a>
    </nav>
</div>

<script src="script.js?v=1.0"></script>
</body>
</html>