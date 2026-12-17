<?php
/**
 * DIS-Ticket REST API v1 — Rate Limiter (api_rate_limits)
 */
declare(strict_types=1);

function api_rate_limit_check(mysqli $con, string $endpoint, int $max_attempts = 15, int $window_seconds = 300): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $con->prepare("SELECT attempts, UNIX_TIMESTAMP(last_attempt) AS last_ts FROM api_rate_limits WHERE ip_address = ? AND endpoint = ? LIMIT 1");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ss', $ip, $endpoint);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $now = time();
    if ($row) {
        $elapsed = $now - (int)$row['last_ts'];
        if ($elapsed <= $window_seconds && (int)$row['attempts'] >= $max_attempts) {
            api_error('Too many requests. Please try again later.', 429);
        }
        if ($elapsed > $window_seconds) {
            $u = $con->prepare("UPDATE api_rate_limits SET attempts = 1, last_attempt = NOW() WHERE ip_address = ? AND endpoint = ?");
            $u->bind_param('ss', $ip, $endpoint);
            $u->execute();
            $u->close();
        } else {
            $u = $con->prepare("UPDATE api_rate_limits SET attempts = attempts + 1, last_attempt = NOW() WHERE ip_address = ? AND endpoint = ?");
            $u->bind_param('ss', $ip, $endpoint);
            $u->execute();
            $u->close();
        }
    } else {
        $ins = $con->prepare("INSERT INTO api_rate_limits (ip_address, endpoint, attempts, last_attempt) VALUES (?, ?, 1, NOW())");
        $ins->bind_param('ss', $ip, $endpoint);
        $ins->execute();
        $ins->close();
    }
}

function api_rate_limit_reset(mysqli $con, string $endpoint): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $con->prepare("DELETE FROM api_rate_limits WHERE ip_address = ? AND endpoint = ?");
    if ($stmt) {
        $stmt->bind_param('ss', $ip, $endpoint);
        $stmt->execute();
        $stmt->close();
    }
}
