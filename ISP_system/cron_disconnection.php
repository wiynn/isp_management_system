<?php
require_once 'db.php';

try {
    // 1. Identify all active accounts where due_date + grace_days < CURRENT_DATE
    $sql = "SELECT s.subscriptions_id, s.user_id 
            FROM subscriptions s 
            WHERE (s.due_date + (s.grace_days || ' days')::INTERVAL)::DATE < CURRENT_DATE 
              AND s.status != 'Disconnected'";

    $stmt = $pdo->query($sql);
    $overdueAccounts = $stmt->fetchAll();

    $count = 0;
    foreach ($overdueAccounts as $account) {
        $sub_id = $account['subscriptions_id'];
        $user_id = $account['user_id'];

        // Flag notice sent and set status to Disconnected
        $updateSub = $pdo->prepare("UPDATE subscriptions SET status = 'Disconnected', disconnection_notice_sent = true WHERE subscriptions_id = :sid");
        $updateSub->execute([':sid' => $sub_id]);

        $updateUser = $pdo->prepare("UPDATE users SET status = 'Disconnected' WHERE user_id = :uid");
        $updateUser->execute([':uid' => $user_id]);

        $count++;
    }

    echo "Automated Check Completed: {$count} overdue account(s) updated to 'Disconnected'.";

} catch (\PDOException $e) {
    echo "Cron Disconnection Error: " . $e->getMessage();
}
?>