<?php
/**
 * Plugin Name:       Kitgenix Order Tracking for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/kitgenix-order-tracking-for-woocommerce/
 * Author Plugin URI: https://kitgenix.com/plugins/kitgenix-order-tracking-for-woocommerce
 * Documentation URI: https://kitgenix.com/plugins/kitgenix-order-tracking-for-woocommerce/documentation
 * Support URI:       https://wordpress.org/support/plugin/kitgenix-order-tracking-for-woocommerce/
 * Author Support URI: https://kitgenix.com/plugins/kitgenix-order-tracking-for-woocommerce/support
 * Feature Request URI: https://kitgenix.com/plugins/kitgenix-order-tracking-for-woocommerce/feature-request
 * Description:       Add WooCommerce order tracking, multi-shipment support, email tracking links, and a public customer tracking page.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Kitgenix
 * Author URI:        https://kitgenix.com/
 * Donate link:       https://www.paypal.com/donate/?hosted_button_id=KALF36K6JJ9B2
 * Requires Plugins:  woocommerce
 * WC requires at least: 10.0
 * WC tested up to:   11.4
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       kitgenix-order-tracking-for-woocommerce
 * Domain Path:       /languages
 */
declare(strict_types=1);

defined('ABSPATH') || exit;

use Kitgenix\OrderTracking\Plugin;

const KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_FILE = __FILE__;
const KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_DIR  = __DIR__;

if ( ! defined( 'KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_VERSION' ) ) {
    define( 'KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_VERSION', '2.3.0' );
}

if (!defined('KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_URL')) {
    define('KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_URL', plugin_dir_url(__FILE__)); // trailing slash
}

// Shared Kitgenix admin: the Kitgenix menu, the hub page and the shared admin UI
// strings. The newest copy among active Kitgenix plugins is the one that loads.
require_once __DIR__ . '/includes/kitgenix-hub.php';

if ( ! function_exists( 'kitgenix_order_tracking_for_woocommerce_register_admin_ui_style' ) ) {
    function kitgenix_order_tracking_for_woocommerce_register_admin_ui_style(): void {
        if ( ! is_admin() ) {
            return;
        }

        if ( function_exists( 'wp_style_is' ) && wp_style_is( 'kitgenix-order-tracking-for-woocommerce-admin-ui', 'registered' ) ) {
            return;
        }

        $ver      = defined( 'KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_VERSION' ) ? (string) KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_VERSION : '2.3.0';
        $css_file = plugin_dir_path( __FILE__ ) . 'assets/css/kitgenix-admin-ui.css';
        $css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : $ver;

        wp_register_style( 'kitgenix-order-tracking-for-woocommerce-admin-ui', plugins_url( 'assets/css/kitgenix-admin-ui.css', __FILE__ ), [], $css_ver );
    }
}
add_action( 'admin_enqueue_scripts', 'kitgenix_order_tracking_for_woocommerce_register_admin_ui_style', 5 );

// Prevent activation if WooCommerce is not active.
register_activation_hook( __FILE__, static function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        if ( ! function_exists( 'deactivate_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die( esc_html__( 'Kitgenix Order Tracking for WooCommerce requires WooCommerce to be installed and active. The plugin has been deactivated.', 'kitgenix-order-tracking-for-woocommerce' ) );
    }

    set_transient( 'kitgenix_order_tracking_for_woocommerce_do_activation_redirect', 1, 30 );
} );

/**
 * Perform the activation redirect once.
 */
add_action( 'admin_init', static function () {
    if ( ! get_transient( 'kitgenix_order_tracking_for_woocommerce_do_activation_redirect' ) ) {
        return;
    }
    delete_transient( 'kitgenix_order_tracking_for_woocommerce_do_activation_redirect' );

    // If bulk-activated, don't redirect.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $_GET['activate-multi'] ) ) {
        return;
    }

    $target = admin_url( 'admin.php?page=kitgenix-order-tracking-for-woocommerce-analytics' );
    wp_safe_redirect( esc_url_raw( $target ) );
    exit;
} );

register_deactivation_hook( __FILE__, static function () {
    delete_transient( 'kitgenix_order_tracking_for_woocommerce_do_activation_redirect' );
    wp_clear_scheduled_hook( 'kitgenix_order_tracking_prune_event_log' );
} );

/**
 * "Settings" link on the Plugins screen.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), static function ( array $links ): array {
    $url = admin_url( 'admin.php?page=kitgenix-order-tracking-for-woocommerce-analytics' );
    $links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'kitgenix-order-tracking-for-woocommerce' ) . '</a>';
    return $links;
} );

/**
 * Autoloader
 */
spl_autoload_register(
    static function (string $class): void {
        if (strpos($class, 'Kitgenix\\OrderTracking\\') !== 0) {
            return;
        }

        $relative = str_replace('Kitgenix\\OrderTracking\\', '', $class);
        $relative = str_replace('\\', DIRECTORY_SEPARATOR, $relative);

        $file = KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_DIR . '/includes/' . $relative . '.php';

        if (is_readable($file)) {
            require_once $file;
        }
    }
);

/**
 * HPOS compatibility declaration
 */
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_FILE,
            true
        );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            KITGENIX_ORDER_TRACKING_FOR_WOOCOMMERCE_PLUGIN_FILE,
            true
        );
    }
});

/**
 * Bootstrap plugin once WooCommerce is available.
 */
add_action('plugins_loaded', static function (): void {
    if (!class_exists('WooCommerce')) {
        return;
    }

    Plugin::init();
});
