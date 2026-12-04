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
?>