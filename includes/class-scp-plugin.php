<?php
if (!defined('ABSPATH')) exit;

final class SCP_Plugin {
    private static $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', [$this, 'register_cpt']);
        add_action('init', [$this, 'register_role_if_missing']);

        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_assets']);
        add_action('admin_menu', [$this, 'admin_menu']);

        // Wire modules
        SCP_Shortcodes::init();
        SCP_Actions::init();
        SCP_Rest::init();
    }

    public static function activate() {
        self::add_role();
        self::create_tables();
        flush_rewrite_rules();
    }

    public static function deactivate() {
        flush_rewrite_rules();
    }

    public function register_role_if_missing() {
        if (!get_role(SCP_ROLE)) {
            self::add_role();
        }
    }

    private static function add_role() {
        add_role(SCP_ROLE, 'Client User', [
            'read' => true,
        ]);
    }

    private static function create_tables() {
        global $wpdb;
        $table = $wpdb->prefix . 'scp_activity_logs';
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            action VARCHAR(50) NOT NULL,
            object_id BIGINT UNSIGNED NULL,
            ip_address VARCHAR(45) NULL,
            meta LONGTEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY action (action),
            KEY object_id (object_id)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public function register_cpt() {
        register_post_type('client_document', [
            'labels' => [
                'name' => 'Client Documents',
                'singular_name' => 'Client Document',
            ],
            'public' => false,
            'show_ui' => true,
            'menu_icon' => 'dashicons-lock',
            'supports' => ['title', 'author'],
            'capability_type' => 'post',
            'map_meta_cap' => true,
            'show_in_rest' => false,
        ]);
    }

    public function enqueue_public_assets() {
        wp_enqueue_style(
            'scp-css',
            SCP_PLUGIN_URL . 'public/assets/scp.css',
            [],
            SCP_VERSION
        );
    }

    public function admin_menu() {
        add_menu_page(
            'Client Portal',
            'Client Portal',
            'manage_options',
            'scp-client-portal',
            [$this, 'admin_page'],
            'dashicons-shield',
            58
        );
    }

    public function admin_page() {
        if (!current_user_can('manage_options')) return;

        global $wpdb;
        $table = $wpdb->prefix . 'scp_activity_logs';
        $logs = $wpdb->get_results("SELECT * FROM $table ORDER BY id DESC LIMIT 100");

        echo '<div class="wrap"><h1>Client Portal Logs</h1>';
        echo '<p>Latest 100 activities</p>';
        echo '<table class="widefat fixed striped"><thead><tr>';
        echo '<th>ID</th><th>User</th><th>Action</th><th>Object</th><th>IP</th><th>Meta</th><th>Time</th>';
        echo '</tr></thead><tbody>';

        foreach ($logs as $row) {
            echo '<tr>';
            echo '<td>' . esc_html($row->id) . '</td>';
            echo '<td>' . esc_html($row->user_id) . '</td>';
            echo '<td>' . esc_html($row->action) . '</td>';
            echo '<td>' . esc_html($row->object_id) . '</td>';
            echo '<td>' . esc_html($row->ip_address) . '</td>';
            echo '<td><code>' . esc_html($row->meta) . '</code></td>';
            echo '<td>' . esc_html($row->created_at) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table></div>';
    }
}
