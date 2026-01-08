<?php
if (!defined('ABSPATH')) exit;

final class SCP_Rest {

    public static function init(): void {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    private static function is_client_or_admin(): bool {
        if (!is_user_logged_in()) return false;
        $user = wp_get_current_user();
        return in_array(SCP_ROLE, (array)$user->roles, true) || current_user_can('manage_options');
    }

    public static function routes(): void {
        // GET /wp-json/scp/v1/documents
        register_rest_route('scp/v1', '/documents', [
            'methods' => 'GET',
            'callback' => function () {
                if (!self::is_client_or_admin()) {
                    return new WP_Error('forbidden', 'Access denied', ['status' => 403]);
                }

                $user_id = get_current_user_id();
                $docs = get_posts([
                    'post_type' => 'client_document',
                    'author' => $user_id,
                    'posts_per_page' => 100,
                    'post_status' => 'publish',
                ]);

                $out = [];
                foreach ($docs as $doc) {
                    $att = (int) get_post_meta($doc->ID, '_scp_attachment_id', true);
                    $out[] = [
                        'id' => (int)$doc->ID,
                        'title' => $doc->post_title,
                        'attachment_id' => $att ?: null,
                        'url' => $att ? wp_get_attachment_url($att) : null,
                    ];
                }

                return $out;
            },
            'permission_callback' => '__return_true'
        ]);

        // GET /wp-json/scp/v1/logs?limit=50  (admin)
        register_rest_route('scp/v1', '/logs', [
            'methods' => 'GET',
            'callback' => function ($req) {
                if (!current_user_can('manage_options')) {
                    return new WP_Error('forbidden', 'Admins only', ['status' => 403]);
                }

                global $wpdb;
                $table = $wpdb->prefix . 'scp_activity_logs';

                $limit = (int) $req->get_param('limit');
                if ($limit <= 0 || $limit > 200) $limit = 50;

                $sql = $wpdb->prepare("SELECT * FROM $table ORDER BY id DESC LIMIT %d", $limit);
                return $wpdb->get_results($sql);
            },
            'permission_callback' => '__return_true'
        ]);
    }
}
