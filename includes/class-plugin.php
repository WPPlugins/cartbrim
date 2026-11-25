<?php
/**
 * Boots the plugin.
 *
 * @package CartBrim
 */

namespace CartBrim;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class. Loads every part once WooCommerce is ready.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance, creating it on first call.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Sets up hooks.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		foreach ( array( 'class-settings.php', 'class-cart.php', 'class-frontend.php', 'class-admin.php', 'class-more-plugins.php' ) as $file ) {
			require_once CARTBRIM_DIR . 'includes/' . $file;
		}

		Cart::init();
		Frontend::init();

		if ( is_admin() ) {
			Admin::init();
		}

		/**
		 * Fires after CartBrim has loaded. Add-ons hook in here.
		 */
		do_action( 'cartbrim_loaded' );
	}

	/**
	 * Shown when WooCommerce is missing.
	 */
	public function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'CartBrim needs WooCommerce. Please install and activate WooCommerce.', 'cartbrim' );
		echo '</p></div>';
	}

	/**
	 * Whether the Pro add-on is active and licensed.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		/**
		 * Filters whether Pro features are available.
		 *
		 * @param bool $is_pro Default false.
		 */
		return (bool) apply_filters( 'cartbrim_is_pro', false );
	}

	/**
	 * Whether the Pro add-on is installed and active (licensed or not).
	 *
	 * @return bool
	 */
	public static function pro_installed() {
		return defined( 'CARTBRIM_PRO_VERSION' );
	}

	/**
	 * Link to the Pro page.
	 *
	 * @param string $source Where the link is shown, for stats.
	 * @return string
	 */
	public static function pro_url( $source = 'plugin' ) {
		/**
		 * Filters the address of the Pro page.
		 *
		 * @param string $url Address.
		 */
		$url = (string) apply_filters( 'cartbrim_pro_page_url', 'https://oneclickorderpro.com/cartbrim/' );
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => sanitize_key( $source ),
				'utm_campaign' => 'cartbrim-free',
			),
			$url
		);
	}
}
