<?php
if (!defined('ABSPATH')) exit;

final class SCP_Shortcodes {

    public static function init(): void {
        add_shortcode('client_dashboard', [__CLASS__, 'dashboard']);
        add_shortcode('client_documents', [__CLASS__, 'documents']);
    }

    private static function gate(): ?string {
        if (!is_user_logged_in()) {
            return self::card('Please login to access this page.', 'You must be logged in to continue.');
        }
        $user = wp_get_current_user();
        if (!in_array(SCP_ROLE, (array)$user->roles, true) && !current_user_can('manage_options')) {
            return self::card('Access denied', 'This area is only for clients.');
        }
        return null;
    }

    private static function msg_banner(): string {
        if (empty($_GET['scp_msg'])) return '';
        $msg = sanitize_text_field($_GET['scp_msg']);

        $map = [
            'uploaded' => ['success', 'Document uploaded successfully.'],
            'deleted' => ['success', 'Document deleted successfully.'],
            'forbidden' => ['error', 'You do not have permission for that action.'],
            'bad_nonce' => ['error', 'Security check failed. Please retry.'],
            'upload_failed' => ['error', 'Upload failed. Please try again.'],
            'delete_failed' => ['error', 'Delete failed. Please try again.'],
        ];

        if (!isset($map[$msg])) return '';
        [$type, $text] = $map[$msg];

        $cls = $type === 'success' ? 'scp-alert scp-alert--success' : 'scp-alert scp-alert--error';
        return '<div class="' . esc_attr($cls) . '">' . esc_html($text) . '</div>';
    }

    private static function card(string $title, string $desc): string {
        return '
        <div class="scp-wrap">
          <div class="scp-card">
            <div class="scp-card__title">'.esc_html($title).'</div>
            <div class="scp-card__desc">'.esc_html($desc).'</div>
          </div>
        </div>';
    }

    public static function dashboard(): string {
        $gate = self::gate();
        if ($gate) return $gate;

        $user = wp_get_current_user();
        $user_id = get_current_user_id();

        $doc_count = (int) count(get_posts([
            'post_type' => 'client_document',
            'author' => $user_id,
            'posts_per_page' => 999,
            'post_status' => 'publish',
            'fields' => 'ids'
        ]));

        $docs_page_url = self::guess_docs_page_url();

        ob_start(); ?>
        <div class="scp-wrap">
            <?php echo self::msg_banner(); ?>

            <div class="scp-hero">
                <div>
                    <div class="scp-eyebrow">Secure Client Portal</div>
                    <h2 class="scp-h2">Welcome, <?php echo esc_html($user->display_name ?: $user->user_login); ?></h2>
                    <p class="scp-sub">Your private dashboard for documents, updates, and secure access.</p>
                </div>
                <div class="scp-hero__actions">
                    <?php if ($docs_page_url): ?>
                        <a class="scp-btn scp-btn--primary" href="<?php echo esc_url($docs_page_url); ?>">Open Document Vault</a>
                    <?php endif; ?>
                    <a class="scp-btn" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Logout</a>
                </div>
            </div>

            <div class="scp-grid">
                <div class="scp-card">
                    <div class="scp-card__kpi"><?php echo esc_html($doc_count); ?></div>
                    <div class="scp-card__title">Documents</div>
                    <div class="scp-card__desc">Files uploaded and visible only to your account.</div>
                </div>

                <div class="scp-card">
                    <div class="scp-card__title">Security</div>
                    <div class="scp-card__desc">Role-based access + ownership checks + nonce-protected actions.</div>
                    <div class="scp-chip-row">
                        <span class="scp-chip">RBAC</span>
                        <span class="scp-chip">Nonce</span>
                        <span class="scp-chip">Audit Logs</span>
                    </div>
                </div>

                <div class="scp-card">
                    <div class="scp-card__title">Integrations</div>
                    <div class="scp-card__desc">REST endpoints + optional webhook on upload (ready for external apps).</div>
                    <div class="scp-chip-row">
                        <span class="scp-chip">REST</span>
                        <span class="scp-chip">Webhook</span>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function documents(): string {
        $gate = self::gate();
        if ($gate) return $gate;

        $user_id = get_current_user_id();
        $nonce_upload = wp_create_nonce('scp_upload_' . $user_id);

        $docs = get_posts([
            'post_type' => 'client_document',
            'author' => $user_id,
            'posts_per_page' => 50,
            'post_status' => 'publish',
        ]);

        ob_start(); ?>
        <div class="scp-wrap">
            <?php echo self::msg_banner(); ?>

            <div class="scp-hero scp-hero--small">
                <div>
                    <div class="scp-eyebrow">Document Vault</div>
                    <h2 class="scp-h2">Your Documents</h2>
                    <p class="scp-sub">Upload, view, and delete your files securely.</p>
                </div>
            </div>

            <div class="scp-grid scp-grid--2">
                <div class="scp-card">
                    <div class="scp-card__title">Upload a document</div>
                    <div class="scp-card__desc">Allowed: PDF, DOC, DOCX, PNG, JPG.</div>

                    <form class="scp-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="scp_upload" />
                        <input type="hidden" name="scp_nonce" value="<?php echo esc_attr($nonce_upload); ?>" />

                        <label class="scp-label">Document title</label>
                        <input class="scp-input" type="text" name="doc_title" required placeholder="Eg. Invoice Jan 2026" />

                        <label class="scp-label">Select file</label>
                        <input class="scp-input" type="file" name="doc_file" required />

                        <button class="scp-btn scp-btn--primary" type="submit">Upload</button>
                    </form>
                </div>

                <div class="scp-card">
                    <div class="scp-card__title">Files</div>
                    <div class="scp-card__desc">Only you can see and manage these documents.</div>

                    <?php if (!$docs): ?>
                        <div class="scp-empty">No documents uploaded yet.</div>
                    <?php else: ?>
                        <div class="scp-list">
                            <?php foreach ($docs as $doc):
                                $attachment_id = (int) get_post_meta($doc->ID, '_scp_attachment_id', true);
                                $url = $attachment_id ? wp_get_attachment_url($attachment_id) : '';
                                $delete_nonce = wp_create_nonce('scp_delete_' . $doc->ID . '_' . $user_id);
                            ?>
                                <div class="scp-list__item">
                                    <div class="scp-list__meta">
                                        <div class="scp-list__title"><?php echo esc_html($doc->post_title); ?></div>
                                        <div class="scp-list__sub">
                                            ID: <?php echo esc_html($doc->ID); ?>
                                            <?php if ($attachment_id): ?>
                                                • File ID: <?php echo esc_html($attachment_id); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="scp-list__actions">
                                        <?php if ($url): ?>
                                            <a class="scp-btn scp-btn--ghost" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">Download</a>
                                        <?php endif; ?>

                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Delete this document?');">
                                            <input type="hidden" name="action" value="scp_delete" />
                                            <input type="hidden" name="doc_id" value="<?php echo esc_attr($doc->ID); ?>" />
                                            <input type="hidden" name="scp_nonce" value="<?php echo esc_attr($delete_nonce); ?>" />
                                            <button class="scp-btn scp-btn--danger" type="submit">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function guess_docs_page_url(): ?string {
        // If user created "Client Documents" page, this helps build a nice CTA link.
        $page = get_page_by_title('Client Documents');
        return $page ? get_permalink($page) : null;
    }
}
