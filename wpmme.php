<?php
/**
 * Plugin Name: MMe Core
 * Plugin URI: https://mme.vn
 * Description: All-in-One Optimization & Security plugin by MMe.
 * Version: 1.2.0 (Build 20261212.1000)
 * Author: Hoji
 * Author URI: https://mme.vn
 * Text Domain: wpmme
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WPMME_VERSION', '1.2.0');
define('WPMME_BUILD', '20261212.1000');
define('WPMME_DIR', plugin_dir_path(__FILE__));
define('WPMME_URL', plugin_dir_url(__FILE__));
define('WPMME_BASENAME', plugin_basename(__FILE__));

/**
 * Asset version = plugin version + file modification time, so a changed file always
 * gets a new URL (browsers and Cloudflare never keep serving an old or half-written copy).
 */
function wpmme_asset_ver($relative_path) {
    $file = WPMME_DIR . ltrim($relative_path, '/');
    return file_exists($file) ? WPMME_VERSION . '.' . filemtime($file) : WPMME_VERSION;
}

// Load Feature Classes
require_once WPMME_DIR . 'inc/class-log.php';
require_once WPMME_DIR . 'inc/class-settings.php';
require_once WPMME_DIR . 'inc/class-editor.php';
require_once WPMME_DIR . 'inc/class-tinymce.php';
require_once WPMME_DIR . 'inc/class-key-info.php';
require_once WPMME_DIR . 'inc/class-image-seo.php';
require_once WPMME_DIR . 'inc/class-security.php';
require_once WPMME_DIR . 'inc/class-auto-upload.php';
require_once WPMME_DIR . 'inc/class-imgattr.php';
require_once WPMME_DIR . 'inc/class-rename.php';
require_once WPMME_DIR . 'inc/class-webp.php';
require_once WPMME_DIR . 'inc/class-watermark.php';
require_once WPMME_DIR . 'inc/class-comments.php';
require_once WPMME_DIR . 'inc/class-login.php';
require_once WPMME_DIR . 'inc/class-admin-bar.php';
require_once WPMME_DIR . 'inc/class-admin-notices.php';
require_once WPMME_DIR . 'inc/class-limit-login.php';
require_once WPMME_DIR . 'inc/class-media-replace.php';
require_once WPMME_DIR . 'inc/class-media-tabs.php';
require_once WPMME_DIR . 'inc/class-updater.php';
require_once WPMME_DIR . 'inc/class-backup.php';
require_once WPMME_DIR . 'inc/class-cache-warmer.php';
require_once WPMME_DIR . 'inc/class-cli.php';

// Initialize Plugin
function wpmme_init() {
    $options = wpmme_get_options();

    if (!empty($options['classic_editor'])) {
        new WPMME_Editor();
    }
    if (!empty($options['tinymce_plugins'])) {
        new WPMME_TinyMCE();
    }
    if (!empty($options['key_info'])) {
        new WPMME_Key_Info();
    }
    if (!empty($options['image_seo'])) {
        new WPMME_Image_SEO();
    }

    // Security & Logic Features
    new WPMME_Security($options);

    if (!empty($options['auto_upload'])) {
        new WPMME_Auto_Upload();
    }
    if (!empty($options['imgattr'])) {
        new WPMME_ImgAttr();
    }
    if (!empty($options['rename'])) {
        new WPMME_Rename($options);
    }
    if (!empty($options['webp'])) {
        new WPMME_WebP($options);
    }
    if (!empty($options['watermark'])) {
        new WPMME_Watermark($options);
    }
    if (!empty($options['disable_comments'])) {
        new WPMME_Comments();
    }

    // Login customization
    new WPMME_Login($options);

    // ASE Enhancements
    if (!empty($options['admin_bar_clean'])) {
        new WPMME_Admin_Bar();
    }
    
    if (!empty($options['hide_notices'])) {
        new WPMME_Admin_Notices();
    }
    if (!empty($options['limit_login'])) {
        new WPMME_Limit_Login();
    }
    if (!empty($options['media_replace'])) {
        new WPMME_Media_Replace();
    }
    
    if (!empty($options['media_tabs'])) {
        new WPMME_Media_Tabs();
    }
    
    WPMME_Updater::instance();
    WPMME_Cache_Warmer::instance();
    new WPMME_Backup($options);
}
add_action('plugins_loaded', 'wpmme_init');

// Register monthly cron interval
add_filter('cron_schedules', array('WPMME_Backup', 'register_cron_interval'));

// Activation Hook
register_activation_hook(__FILE__, 'wpmme_activate');
function wpmme_activate() {
    $options = get_option('wpmme_options');
    if (!$options) {
        $defaults = wpmme_get_default_options();
        update_option('wpmme_options', $defaults);
    }

    // Apply PHP upload blocking on activation if enabled
    $options = wpmme_get_options();
    if (!empty($options['block_php_uploads'])) {
        WPMME_Security::apply_block_php_uploads();
    }

    // Restore the daily cache warmer schedule if it was on
    WPMME_Cache_Warmer::sync_schedule();
}

// Deactivation Hook
register_deactivation_hook(__FILE__, 'wpmme_deactivate');
function wpmme_deactivate() {
    // Unschedule monthly backup cron
    $next = wp_next_scheduled('wpmme_monthly_backup');
    if ($next) {
        wp_unschedule_event($next, 'wpmme_monthly_backup');
    }

    // Unschedule the daily cache warmer (re-scheduled from its settings on reactivation)
    WPMME_Cache_Warmer::unschedule();
}

// Helper function to get options with defaults
function wpmme_get_options() {
    $defaults = wpmme_get_default_options();
    $options = get_option('wpmme_options', array());
    return wp_parse_args($options, $defaults);
}

function wpmme_get_default_options() {
    return array(
        'classic_editor'       => true,
        'tinymce_plugins'      => true,
        'key_info'             => true,
        'image_seo'            => false,
        'auto_upload'          => true,
        'imgattr'              => true,
        'rename'               => false,
        'rename_pattern'       => '{domain}-{date}-{random}',
        'webp'                 => true,
        'webp_quality'         => 82,
        'watermark'            => false,
        'watermark_img'        => '',
        'watermark_position'   => 'bottom-right',
        'watermark_size'       => 30,
        'watermark_margin'     => 10,
        'watermark_opacity'    => 80,
        
        // Media Tabs
        'media_tabs'           => true,

        // Security
        'disable_xmlrpc'       => true,
        'limit_login_retries'  => 4,     
        'remove_version'       => true,
        'disable_rest_users'   => true,
        'disable_author'       => true,
        'disable_password_reset'=> true,
        'block_php_uploads'    => true,
        'disable_comments'     => true,
        'login_logo'           => true,
        'login_logo_url'       => 'https://mme.vn/wp-content/uploads/2026/06/Group-4.webp',
        'login_slug'           => true,
        'login_slug_value'     => 'zogin',
        'media_replace'        => true,
        'admin_bar_clean'      => true,
        'hide_notices'         => true,
        'limit_login'          => true,
        'monthly_backup'       => false,
    );
}

// Admin Menu
add_action('admin_menu', 'wpmme_admin_menu');
function wpmme_admin_menu() {
    $has_update = class_exists('WPMME_Updater') && WPMME_Updater::instance()->has_update(false);
    $badge      = $has_update ? ' <span class="update-plugins count-1"><span class="plugin-count">1</span></span>' : '';

    add_menu_page('MMe Core Settings', 'MMe Core' . $badge, 'manage_options', 'wpmme-settings', 'wpmme_settings_page', 'dashicons-admin-generic', 80);
    add_submenu_page('wpmme-settings', 'MMe Core Settings', 'Settings', 'manage_options', 'wpmme-settings', 'wpmme_settings_page');
    add_submenu_page('wpmme-settings', 'Cache Warmer', 'Cache Warmer', 'manage_options', 'wpmme-cache', 'wpmme_cache_page');
    add_submenu_page('wpmme-settings', 'MMe Core Updates', 'Updates' . $badge, 'update_plugins', 'wpmme-updates', 'wpmme_updates_page');
    add_submenu_page('wpmme-settings', 'MMe Core Logs', 'Logs', 'manage_options', 'wpmme-logs', 'wpmme_logs_page');
}

function wpmme_settings_page() {
    require_once WPMME_DIR . 'page/settings.php';
}

function wpmme_cache_page() {
    require_once WPMME_DIR . 'page/cache-warmer.php';
}

function wpmme_updates_page() {
    require_once WPMME_DIR . 'page/updates.php';
}

function wpmme_logs_page() {
    require_once WPMME_DIR . 'page/logs.php';
}

/**
 * Slug of the current MMe Core admin page, '' elsewhere.
 *
 * @return string
 */
function wpmme_current_page() {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    return in_array($page, array('wpmme-settings', 'wpmme-cache', 'wpmme-updates', 'wpmme-logs'), true) ? $page : '';
}

// Admin Enqueue
add_action('admin_enqueue_scripts', 'wpmme_admin_assets');
function wpmme_admin_assets($hook) {
    $page = wpmme_current_page();
    if (!$page) {
        return;
    }

    if ('wpmme-settings' === $page) {
        wp_enqueue_media();
    }
    wp_enqueue_style('wpmme-admin-css', WPMME_URL . 'assets/css/admin.css', array(), wpmme_asset_ver('assets/css/admin.css'));
    wp_enqueue_script('wpmme-admin-js', WPMME_URL . 'assets/js/admin.js', array('jquery'), wpmme_asset_ver('assets/js/admin.js'), true);
    if ('wpmme-cache' === $page) {
        wp_enqueue_script('wpmme-cache-warmer', WPMME_URL . 'assets/js/cache-warmer.js', array('jquery', 'wpmme-admin-js'), wpmme_asset_ver('assets/js/cache-warmer.js'), true);
    }

    wp_localize_script('wpmme-admin-js', 'wpmme_ajax', array(
        'url'   => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('wpmme_nonce'),
        'home'  => home_url('/'),
    ));

    // Dequeue known conflicting plugin scripts on our page
    wp_dequeue_script('acf-input');
    wp_dequeue_script('acf-pro-input');
    wp_dequeue_script('scf-admin');
    wp_dequeue_script('smart-custom-fields');
}

// Early polyfill for ACF / SCF to prevent inline JS errors on our custom page before body scripts run
add_action('admin_head', 'wpmme_admin_early_polyfills', 1);
function wpmme_admin_early_polyfills() {
    if (!wpmme_current_page()) {
        return;
    }
    ?>
    <script type="text/javascript">
        (function() {
            window.acf = window.acf || {};
            var noop = function() { return window.acf; };
            var methods = [
                'add_filter', 'add_action', 'addAction', 'addFilter',
                'do_action', 'doAction', 'remove_filter', 'remove_action',
                'removeFilter', 'removeAction', 'getField', 'getFields',
                'findField', 'findFields', 'prepare', 'validation'
            ];
            for (var i = 0; i < methods.length; i++) {
                if (typeof window.acf[methods[i]] !== 'function') {
                    window.acf[methods[i]] = noop;
                }
            }
            if (typeof window.acf.apply_filters !== 'function') window.acf.apply_filters = function(n, val) { return val; };
            if (typeof window.acf.applyFilters !== 'function') window.acf.applyFilters = function(n, val) { return val; };
            window.acf.models = window.acf.models || {};
            window.acf.data = window.acf.data || {};

            // Fallback proxy to prevent any undefined acf.* method from throwing
            if (typeof Proxy !== 'undefined') {
                try {
                    window.acf = new Proxy(window.acf, {
                        get: function(target, prop) {
                            if (prop in target) {
                                return target[prop];
                            }
                            return noop;
                        }
                    });
                } catch(e) {}
            }
        })();
    </script>
    <?php
}
