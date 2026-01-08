<?php
if (!defined('ABSPATH')) exit;

final class SCP_Logger {
    public static function log(int $user_id, string $action, ?int $object_id = null, array $meta = []): void {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'scp_activity_logs',
            [
                'user_id' => (int)$user_id,
                'action' => sanitize_text_field($action),
                'object_id' => $object_id ? (int)$object_id : null,
                'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field($_SERVER['REMOTE_ADDR']) : null,
                'meta' => wp_json_encode($meta),
            ],
            ['%d','%s','%d','%s','%s']
        );
    }
}
