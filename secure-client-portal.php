<?php
/**
 * Plugin Name: Secure Client Portal
 * Description: Client-only dashboard + document vault + activity logs + webhook + REST.
 * Version: 0.2.0
 * Author: Your Name
 */

if (!defined('ABSPATH')) exit;

define('SCP_VERSION', '0.2.0');
define('SCP_ROLE', 'client_user');
define('SCP_PLUGIN_FILE', __FILE__);
define('SCP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SCP_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once SCP_PLUGIN_DIR . 'includes/class-scp-logger.php';
require_once SCP_PLUGIN_DIR . 'includes/class-scp-rest.php';
require_once SCP_PLUGIN_DIR . 'public/class-scp-shortcodes.php';
require_once SCP_PLUGIN_DIR . 'public/class-scp-actions.php';
require_once SCP_PLUGIN_DIR . 'includes/class-scp-plugin.php';

register_activation_hook(__FILE__, ['SCP_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['SCP_Plugin', 'deactivate']);

add_action('plugins_loaded', function () {
    SCP_Plugin::instance();
});
