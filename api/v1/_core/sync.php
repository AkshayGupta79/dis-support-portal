<?php
/**
 * DIS-Ticket REST API v1 — Idempotency / Offline Sync Helper (api_sync_log)
 */
declare(strict_types=1);

function api_sync_get_client_uuid(): string {
    $hdr = trim((string)($_SERVER['HTTP_X_CLIENT_UUID'] ?? ''));
    if ($hdr !== '') {
        return substr($hdr, 0, 64);
    }
    $param = api_str('client_uuid');
    return $param !== '' ? substr($param, 0, 64) : '';
}

function api_sync_check_replay(mysqli $con, string $user_type, int $user_id): ?array {
    $uuid = api_sync_get_client_uuid();
    if ($uuid === '') {
        return null;
    }
    $stmt = $con->prepare("SELECT payload FROM api_sync_log WHERE client_uuid = ? AND user_type = ? AND user_id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ssi', $uuid, $user_type, $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row && !empty($row['payload'])) {
        $decoded = json_decode($row['payload'], true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return null;
}

function api_sync_record(mysqli $con, string $user_type, int $user_id, string $action, array $response_data): void {
    $uuid = api_sync_get_client_uuid();
    if ($uuid === '') {
        return;
    }
    $json = json_encode($response_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $con->prepare("INSERT IGNORE INTO api_sync_log (user_type, user_id, client_uuid, action, payload, synced_at) VALUES (?, ?, ?, ?, ?, NOW())");
    if ($stmt) {
        $stmt->bind_param('sisss', $user_type, $user_id, $uuid, $action, $json);
        $stmt->execute();
        $stmt->close();
    }
}
