<?php
/**
 * Plugin Name:          CartBrim – Side Cart for WooCommerce
 * Plugin URI:           https://oneclickorderpro.com/cartbrim/
 * Description:          A side cart that slides in after Add to cart. Shoppers change quantities and go to checkout without leaving the page.
 * Version:              1.0.3
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Plugin Nest
 * Author URI:           https://profiles.wordpress.org/pluginnest/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          cartbrim
 * Domain Path:          /languages
 * WC requires at least: 8.5
 * WC tested up to:      11.4
 *
 * @package CartBrim
 */

defined( 'ABSPATH' ) || exit;

define( 'CARTBRIM_VERSION', '1.0.3' );
define( 'CARTBRIM_FILE', __FILE__ );
define( 'CARTBRIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTBRIM_URL', plugin_dir_url( __FILE__ ) );

require_once CARTBRIM_DIR . 'includes/class-plugin.php';

// Tell WooCommerce we work with its order tables (HPOS) and with the block cart and checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CARTBRIM_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CARTBRIM_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'CartBrim\Plugin', 'instance' ) );
