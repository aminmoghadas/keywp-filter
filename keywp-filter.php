<?php
/**
 * Plugin Name: KeyWP Filter
 * Description: High-performance WooCommerce product filter for shop archives.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: KeyWP
 * License: GPL-2.0-or-later
 * Text Domain: keywp-filter
 */


declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('KEYWP_FILTER_VERSION', '1.0.0');
define('KEYWP_FILTER_FILE', __FILE__);
define('KEYWP_FILTER_PATH', plugin_dir_path(__FILE__));
define('KEYWP_FILTER_BRAND', 'KeyWP Filter');
define('KEYWP_FILTER_URL', plugin_dir_url(__FILE__));

/**
 * Check whether WooCommerce is active (single site or network active).
 */
function keywp_filter_is_woocommerce_active(): bool
{
    include_once ABSPATH . 'wp-admin/includes/plugin.php';

    if (is_plugin_active('woocommerce/woocommerce.php')) {
        return true;
    }

    if (is_multisite() && is_plugin_active_for_network('woocommerce/woocommerce.php')) {
        return true;
    }

    return class_exists('WooCommerce');
}

/**
 * Prevent activation when WooCommerce is missing.
 */
function keywp_filter_on_activate(): void
{
    if (! keywp_filter_is_woocommerce_active()) {
        deactivate_plugins(plugin_basename(KEYWP_FILTER_FILE));

        wp_die(
            esc_html__('KeyWP Filter requires WooCommerce to be installed and active.', 'keywp-filter'),
            esc_html__('Plugin dependency missing', 'keywp-filter'),
            ['back_link' => true]
        );
    }

    if (class_exists('\KeyWP\Filter\Infrastructure\MigrationManager')) {
        (new \KeyWP\Filter\Infrastructure\MigrationManager())->maybeMigrate();
    }
}

register_activation_hook(KEYWP_FILTER_FILE, 'keywp_filter_on_activate');

spl_autoload_register(static function (string $class): void {
    $prefix = 'KeyWP\\Filter\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    $file = KEYWP_FILTER_PATH . 'src/' . $relativePath;
    if (is_readable($file)) {
        require_once $file;
    }
});

add_action('plugins_loaded', static function (): void {
    load_plugin_textdomain('keywp-filter', false, dirname(plugin_basename(KEYWP_FILTER_FILE)) . '/languages');

    if (! keywp_filter_is_woocommerce_active()) {
        return;
    }

    KeyWP\Filter\Plugin::instance()->boot();
});
