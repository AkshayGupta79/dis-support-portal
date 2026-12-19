<?php
/**
 * WhatsApp Notification Hook Helper (Pure PHP + cURL, Hostinger-compatible).
 * Reads endpoint & token from `gateway_settings` table.
 */

declare(strict_types=1);

require_once __DIR__ . '/core_schema_helper.php';

if (!function_exists('send_whatsapp_notification')) {
    function send_whatsapp_notification(mysqli $con, string $mobile, string $message, string $event_type = 'general'): array
    {
        core_ensure_schema($con);
        $settings = [];
        $res = @mysqli_query($con, "SELECT setting_key, setting_value FROM `gateway_settings` WHERE setting_key IN ('whatsapp_enabled','whatsapp_api_url','whatsapp_api_token')");
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $settings[$r['setting_key']] = (string)$r['setting_value'];
            }
        }

        if (($settings['whatsapp_enabled'] ?? '0') !== '1' || empty($settings['whatsapp_api_url'])) {
            return ['success' => false, 'message' => 'WhatsApp hook is disabled or URL not configured.'];
        }

        $clean_mobile = preg_replace('/[^0-9+]/', '', $mobile);
        if ($clean_mobile === '') {
            return ['success' => false, 'message' => 'Invalid mobile number.'];
        }

        $payload = json_encode([
            'to'         => $clean_mobile,
            'message'    => $message,
            'event_type' => $event_type,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($settings['whatsapp_api_url']);
        $headers = ['Content-Type: application/json'];
        if (!empty($settings['whatsapp_api_token'])) {
            $headers[] = 'Authorization: Bearer ' . $settings['whatsapp_api_token'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            return ['success' => false, 'message' => 'WhatsApp cURL error: ' . $err];
        }
        return ['success' => ($code >= 200 && $code < 300), 'http_code' => $code, 'response' => $resp];
    }
}
