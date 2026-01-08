<?php
if (!defined('ABSPATH')) exit;

final class SCP_Actions {

    public static function init(): void {
        add_action('admin_post_scp_upload', [__CLASS__, 'handle_upload']);
        add_action('admin_post_nopriv_scp_upload', [__CLASS__, 'handle_upload']);

        add_action('admin_post_scp_delete', [__CLASS__, 'handle_delete']);
        add_action('admin_post_nopriv_scp_delete', [__CLASS__, 'handle_delete']);
    }

    private static function is_client_or_admin(): bool {
        if (!is_user_logged_in()) return false;
        $user = wp_get_current_user();
        return in_array(SCP_ROLE, (array)$user->roles, true) || current_user_can('manage_options');
    }

    private static function redirect_back(string $msg): void {
        $ref = wp_get_referer() ?: home_url('/');
        $url = add_query_arg('scp_msg', $msg, $ref);
        wp_safe_redirect($url);
        exit;
    }

    public static function handle_upload() {
        if (!self::is_client_or_admin()) {
            self::redirect_back('forbidden');
        }

        $user_id = get_current_user_id();
        $nonce = isset($_POST['scp_nonce']) ? sanitize_text_field($_POST['scp_nonce']) : '';
        if (!wp_verify_nonce($nonce, 'scp_upload_' . $user_id)) {
            self::redirect_back('bad_nonce');
        }

        $title = isset($_POST['doc_title']) ? sanitize_text_field($_POST['doc_title']) : '';
        if (!$title || empty($_FILES['doc_file']['name'])) {
            self::redirect_back('upload_failed');
        }

        $allowed_mimes = [
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
        ];

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $file = $_FILES['doc_file'];
        $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], $allowed_mimes);
        if (empty($check['ext']) || empty($check['type'])) {
            self::redirect_back('upload_failed');
        }

        $attachment_id = media_handle_upload('doc_file', 0);
        if (is_wp_error($attachment_id)) {
            self::redirect_back('upload_failed');
        }

        $doc_id = wp_insert_post([
            'post_type' => 'client_document',
            'post_status' => 'publish',
            'post_title' => $title,
            'post_author' => $user_id,
        ], true);

        if (is_wp_error($doc_id)) {
            self::redirect_back('upload_failed');
        }

        update_post_meta($doc_id, '_scp_attachment_id', (int)$attachment_id);

        SCP_Logger::log($user_id, 'document_upload', (int)$doc_id, [
            'attachment_id' => (int)$attachment_id,
            'filename' => sanitize_text_field($file['name']),
        ]);

        // Optional email alert to admin
        $admin_email = get_option('admin_email');
        wp_mail($admin_email, 'Client uploaded a document', "User ID: $user_id\nDoc ID: $doc_id");

        // Optional webhook on upload (set option scp_webhook_url manually for now)
        $webhook = get_option('scp_webhook_url', '');
        if ($webhook) {
            wp_remote_post($webhook, [
                'timeout' => 10,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => wp_json_encode([
                    'event' => 'document_upload',
                    'user_id' => (int)$user_id,
                    'doc_id' => (int)$doc_id,
                    'attachment_id' => (int)$attachment_id,
                    'timestamp' => current_time('mysql'),
                ]),
            ]);
        }

        self::redirect_back('uploaded');
    }

    public static function handle_delete() {
        if (!self::is_client_or_admin()) {
            self::redirect_back('forbidden');
        }

        $user_id = get_current_user_id();
        $doc_id = isset($_POST['doc_id']) ? (int) $_POST['doc_id'] : 0;

        if (!$doc_id) {
            self::redirect_back('delete_failed');
        }

        $nonce = isset($_POST['scp_nonce']) ? sanitize_text_field($_POST['scp_nonce']) : '';
        if (!wp_verify_nonce($nonce, 'scp_delete_' . $doc_id . '_' . $user_id)) {
            self::redirect_back('bad_nonce');
        }

        $doc = get_post($doc_id);
        if (!$doc || $doc->post_type !== 'client_document') {
            self::redirect_back('delete_failed');
        }

        // Ownership enforcement: client can delete only their own
        if (!current_user_can('manage_options') && (int)$doc->post_author !== (int)$user_id) {
            self::redirect_back('forbidden');
        }

        $attachment_id = (int) get_post_meta($doc_id, '_scp_attachment_id', true);

        // Delete document post
        $deleted = wp_delete_post($doc_id, true);
        if (!$deleted) {
            self::redirect_back('delete_failed');
        }

        // Also delete attachment file (enterprise-friendly cleanup)
        if ($attachment_id) {
            wp_delete_attachment($attachment_id, true);
        }

        SCP_Logger::log($user_id, 'document_delete', (int)$doc_id, [
            'attachment_id' => $attachment_id ?: null,
        ]);

        self::redirect_back('deleted');
    }
}
