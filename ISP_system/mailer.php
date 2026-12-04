<?php
/**
 * Shared transactional email helper using Brevo HTTP API.
 * Reads BREVO_API_KEY and SENDER_EMAIL from Render environment variables.
 */
function sendIspEmail(string $toEmail, string $toName, string $subject, string $title, string $bodyHtml, ?string $ctaText = null, ?string $ctaUrl = null): bool {
    $apiKey = getenv('BREVO_API_KEY');
    $senderEmail = getenv('SENDER_EMAIL');
    if (empty($apiKey) || empty($senderEmail) || empty($toEmail)) {
        return false;
    }

    $ctaBlock = '';
    if (!empty($ctaText) && !empty($ctaUrl)) {
        $safeUrl = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
        $safeText = htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8');
        $ctaBlock = "
            <p style='margin:24px 0;'>
                <a href='{$safeUrl}' style='display:inline-block;padding:12px 24px;background:#3b82f6;color:#ffffff;text-decoration:none;border-radius:12px;font-weight:600;'>{$safeText}</a>
            </p>
        ";
    }

    $htmlContent = "
        <div style='font-family:Inter,Arial,sans-serif;max-width:520px;margin:auto;padding:28px;border:1px solid #e2e8f0;border-radius:16px;background:#ffffff;color:#1e293b;'>
            <div style='margin-bottom:16px;'>
                <strong style='font-size:16px;color:#10203f;letter-spacing:.04em;'>XREADYSAGE MINI ISP</strong>
            </div>
            <h2 style='color:#10203f;margin:0 0 12px;font-size:20px;'>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</h2>
            <div style='color:#475569;font-size:14px;line-height:1.6;'>{$bodyHtml}</div>
            {$ctaBlock}
            <hr style='border:none;border-top:1px solid #e2e8f0;margin:20px 0;'>
            <p style='color:#94a3b8;font-size:12px;margin:0;'>This is an automated billing notification from XREADYSAGE Mini ISP.</p>
        </div>
    ";

    $payload = [
        'sender' => ['name' => 'XREADYSAGE Mini ISP', 'email' => $senderEmail],
        'to' => [['email' => $toEmail, 'name' => $toName]],
        'subject' => $subject,
        'htmlContent' => $htmlContent
    ];

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT => 10,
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

/**
 * Resolve base application URL from APP_URL or current HTTP host.
 */
function getIspBaseUrl(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $defaultBase = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    return rtrim(getenv('APP_URL') ?: $defaultBase, '/');
}

/**
 * Automatically send due-date reminder emails once per billing cycle
 * for any active subscription due within 3 days that hasn't been notified yet.
 * Grace period and disconnection remain strictly manual in Admin Dashboard.
 */
function runAutoDueNotices(PDO $pdo): int {
    try {
        $stmt = $pdo->query("
            SELECT s.subscriptions_id, s.monthly_bill, s.due_date, u.fullname, u.email, p.name AS promo_name
            FROM subscriptions s
            JOIN users u ON s.user_id = u.user_id
            JOIN promos p ON s.promo_id = p.promos_id
            WHERE s.due_date <= CURRENT_DATE + INTERVAL '3 days'
              AND COALESCE(s.grace_notice_sent, false) = false
              AND COALESCE(s.status, 'Active') != 'Disconnected'
              AND u.role != 'admin'
        ");
        $dueClients = $stmt->fetchAll();

        if (empty($dueClients)) {
            return 0;
        }

        $baseUrl = getIspBaseUrl();
        $markStmt = $pdo->prepare("UPDATE subscriptions SET grace_notice_sent = true WHERE subscriptions_id = :id");
        $sentCount = 0;

        foreach ($dueClients as $dc) {
            // Mark notified immediately so it only fires once per billing cycle
            $markStmt->execute([':id' => $dc['subscriptions_id']]);

            $ok = sendIspEmail(
                $dc['email'],
                $dc['fullname'],
                "Payment Due Reminder - XREADYSAGE Mini ISP",
                "Upcoming / Due Internet Bill",
                "Hi <strong>" . htmlspecialchars($dc['fullname']) . "</strong>,<br><br>This is an automated reminder for your <strong>" . htmlspecialchars($dc['promo_name']) . "</strong> subscription.<br>Amount Due: <strong>₱" . number_format((float)$dc['monthly_bill'], 2) . "</strong><br>Due Date: <strong>" . date('M d, Y', strtotime($dc['due_date'])) . "</strong><br><br>Please settle your balance on or before the due date to avoid service interruption.",
                "Pay Bill Now",
                $baseUrl . "/pay_bill.php"
            );
            if ($ok) {
                $sentCount++;
            }
        }

        return $sentCount;
    } catch (\Throwable $e) {
        return 0;
    }
}
?>