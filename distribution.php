<?php
/**
 * Plugin Name: Distribution
 * Plugin URI: https://github.com/nonatech-uk/wp-distribution
 * Description: Modular content distribution system for WordPress posts to multiple destinations
 * Version: 1.1.0
 * Update URI: https://github.com/nonatech-uk/wp-distribution
 * Author: NonaTech Services Ltd
 * License: GPL v2 or later
 * Text Domain: distribution
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PARISH_DIST_VERSION', '1.1.0');
define('PARISH_DIST_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PARISH_DIST_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once PARISH_DIST_PLUGIN_DIR . 'includes/class-parish-distribution.php';
require_once PARISH_DIST_PLUGIN_DIR . 'includes/class-parish-dist-settings.php';
require_once PARISH_DIST_PLUGIN_DIR . 'includes/class-parish-dist-encryption.php';
require_once PARISH_DIST_PLUGIN_DIR . 'includes/class-github-updater.php';

function parish_dist_init() {
    global $parish_dist_plugin, $parish_dist_settings;
    $parish_dist_settings = new Parish_Dist_Settings();
    $parish_dist_plugin = Parish_Distribution::get_instance();
    $parish_dist_plugin->init();

    // Initialize GitHub updater
    if (is_admin()) {
        new Distribution_GitHub_Updater(
            __FILE__,
            'nonatech-uk/wp-distribution',
            PARISH_DIST_VERSION
        );
    }
}
add_action('plugins_loaded', 'parish_dist_init');

function parish_dist_activate() {
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'parish_dist_activate');

function parish_dist_deactivate() {
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'parish_dist_deactivate');
