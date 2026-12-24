<?php
/**
 * Plugin Name:          UA Product Feeds for Rozetka, Prom and Google
 * Description:          Product feeds of a WooCommerce store for Rozetka, Prom and Google Merchant Center: permanent addresses, prices and stock always up to date, and a list of products that were left out with the reason.
 * Version:              1.0.0
 * Requires at least:    6.8
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.6
 * WC tested up to:      11.4
 * Author:               iWebDealer
 * Author URI:           https://iwebdealer.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ua-product-feeds
 * Domain Path:          /languages
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UAPF_VERSION', '1.0.0' );
define( 'UAPF_FILE', __FILE__ );

// Options: the settings (autoloaded — every feed address needs them) and the state of the last build.
define( 'UAPF_SETTINGS', 'uapf_settings' );
define( 'UAPF_STATUS', 'uapf_status' );
// A build that is not finished (a large catalogue takes several steps) and the mark “something changed meanwhile — build again”.
define( 'UAPF_JOB', 'uapf_job' );
define( 'UAPF_AGAIN', 'uapf_again' );
// Product meta “Do not add to feeds” (yes) and category meta “Google category” (ID or path of the Google taxonomy).
define( 'UAPF_EXCLUDE', '_uapf_exclude' );
define( 'UAPF_GOOGLE_CATEGORY', 'uapf_google_category' );

require_once __DIR__ . '/inc/feeds.php';
require_once __DIR__ . '/inc/products.php';
require_once __DIR__ . '/inc/writers.php';
require_once __DIR__ . '/inc/build.php';
require_once __DIR__ . '/inc/admin.php';

/**
 * Works with the order tables of WooCommerce (HPOS): the plugin does not touch orders.
 */
function uapf_declare_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'uapf_declare_compatibility' );

/**
 * Activation: the rules of the feed addresses are written on the next request, the first build goes in the background.
 */
function uapf_activate() {
	delete_option( 'uapf_rules' );
}
register_activation_hook( __FILE__, 'uapf_activate' );

/**
 * Deactivation: no background jobs and no address rules; the settings and the files stay until the plugin is deleted.
 */
function uapf_deactivate() {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'ua-product-feeds' );
	}
	delete_option( UAPF_JOB );
	delete_option( 'uapf_rules' );
	// The rules of this request already have the feeds, so they are not written again but dropped: the next request
	// collects them without the plugin.
	delete_option( 'rewrite_rules' );
}
register_deactivation_hook( __FILE__, 'uapf_deactivate' );
