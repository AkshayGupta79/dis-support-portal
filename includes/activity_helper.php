<?php
/**
 * Global Immutable Activity Log Helper (Append-Only).
 */

declare(strict_types=1);

require_once __DIR__ . '/core_schema_helper.php';

if (!function_exists('log_activity')) {
    function log_activity(
        mysqli $con,
        string $actor_role,
        int $actor_id,
        string $action,
        string $entity_type = '',
        string|int $entity_id = '',
        mixed $old_data = null,
        mixed $new_data = null
    ): void {
        core_ensure_schema($con);
        try {
            $old_json = $old_data !== null ? json_encode($old_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            $new_json = $new_data !== null ? json_encode($new_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $eid = (string)$entity_id;

            $stmt = $con->prepare("INSERT INTO `activity_logs` (actor_role, actor_id, action, entity_type, entity_id, old_data_json, new_data_json, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            if ($stmt) {
                $stmt->bind_param("sisssssss", $actor_role, $actor_id, $action, $entity_type, $eid, $old_json, $new_json, $ip, $ua);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
            // Logging failure must never break primary transaction
        }
    }
}
