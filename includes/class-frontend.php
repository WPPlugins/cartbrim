<?php
/**
 * Shop pages: the empty side cart panel, the corner cart button and their files.
 *
 * @package CartBrim
 */

namespace CartBrim;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the side cart on shop pages (never on the cart and checkout pages).
 */
class Frontend {

	/**
	 * Whether the side cart is on this page (worked out once per request).
	 *
	 * @var bool|null
	 */
	private static $active = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'shell' ), 5 ); // Before the footer scripts (priority 20), which look for it.
	}

	/**
	 * Whether this page shows the side cart.
	 *
	 * @return bool
	 */
	public static function active() {
		if ( null !== self::$active ) {
			return self::$active;
		}
		$on = Settings::get()['enabled'] && ! is_admin() && ! self::is_cart_or_checkout();

		/**
		 * Filters whether the side cart shows on this page.
		 *
		 * @param bool $on Whether it shows.
		 */
		self::$active = (bool) apply_filters( 'cartbrim_show', $on );
		return self::$active;
	}

	/**
	 * The cart and checkout pages (also pages with the Cart or Checkout block) already show the cart.
	 *
	 * @return bool
	 */
	private static function is_cart_or_checkout() {
		if ( is_cart() || is_checkout() || is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			return true;
		}
		if ( is_singular() ) {
			$post = get_post();
			return $post && ( has_block( 'woocommerce/cart', $post ) || has_block( 'woocommerce/checkout', $post ) );
		}
		return false;
	}

	/**
	 * Loads the files.
	 */
	public static function assets() {
		if ( ! self::active() ) {
			return;
		}
		$s = Settings::get();
		wp_enqueue_style( 'cartbrim', CARTBRIM_URL . 'assets/css/cart.css', array(), CARTBRIM_VERSION );
		if ( $s['button_color'] ) {
			wp_add_inline_style( 'cartbrim', '.cartbrim,.cartbrim-bubble{--cartbrim-btn:' . $s['button_color'] . ';--cartbrim-btn-text:' . Settings::text_color_for( $s['button_color'] ) . '}' );
		}
		wp_enqueue_script( 'cartbrim', CARTBRIM_URL . 'assets/js/cart.js', array(), CARTBRIM_VERSION, array( 'in_footer' => true ) );

		/**
		 * Filters the side cart script's settings. Add-ons add their own.
		 *
		 * @param array $config Settings.
		 */
		$config = apply_filters(
			'cartbrim_config',
			array(
				'ajax'        => array(
					'cart' => \WC_AJAX::get_endpoint( 'cartbrim_cart' ),
					'qty'  => \WC_AJAX::get_endpoint( 'cartbrim_qty' ),
					'add'  => \WC_AJAX::get_endpoint( 'cartbrim_add' ),
				),
				'cartUrl'     => wc_get_cart_url(),
				'openOnAdd'   => (bool) $s['open_on_add'],
				'ajaxAdd'     => (bool) $s['ajax_add'],
				'cartLinks'   => (bool) $s['cart_links'],
				'bubbleEmpty' => (bool) $s['bubble_empty'],
				'i18n'        => array(
					'openCart' => __( 'Open cart', 'cartbrim' ),
					'error'    => __( 'Could not update your cart. Please try again.', 'cartbrim' ),
					'added'    => __( 'Added', 'cartbrim' ),
				),
			)
		);
		wp_add_inline_script( 'cartbrim', 'window.cartbrimConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * The side cart panel (empty until opened) and the corner cart button.
	 */
	public static function shell() {
		if ( ! self::active() ) {
			return;
		}
		$s     = Settings::get();
		$title = '' !== $s['title'] ? $s['title'] : __( 'Your cart', 'cartbrim' );

		/**
		 * Filters the side cart's classes (Pro adds its looks).
		 *
		 * @param string[] $classes Classes.
		 */
		$classes = (array) apply_filters( 'cartbrim_classes', array( 'cartbrim', 'cartbrim--' . $s['side'], $s['button_color'] ? 'cartbrim--own-button' : 'cartbrim--theme-button' ) );
		?>
		<div id="cartbrim" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-cartbrim hidden>
			<div class="cartbrim__overlay" data-cartbrim-close></div>
			<div class="cartbrim__panel" role="dialog" aria-modal="true" aria-labelledby="cartbrim-title" tabindex="-1">
				<div class="cartbrim__head">
					<h2 class="cartbrim__title" id="cartbrim-title"><?php echo esc_html( $title ); ?></h2>
					<span class="cartbrim__count" data-cartbrim-label></span>
					<button type="button" class="cartbrim__close" data-cartbrim-close aria-label="<?php esc_attr_e( 'Close cart', 'cartbrim' ); ?>">
						<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
					</button>
				</div>
				<div class="cartbrim__body" data-cartbrim-body>
					<div class="cartbrim__loading" aria-hidden="true"><span></span><span></span><span></span></div>
				</div>
			</div>
		</div>
		<?php if ( $s['bubble'] ) : ?>
			<button type="button" class="cartbrim-bubble cartbrim-bubble--<?php echo esc_attr( $s['bubble_position'] ); ?>" data-cartbrim-open aria-haspopup="dialog" aria-controls="cartbrim" aria-expanded="false" hidden>
				<?php echo wp_kses( Cart::icon(), Cart::svg_tags() ); ?>
				<span class="cartbrim-bubble__count" data-cartbrim-count aria-hidden="true">0</span>
				<span class="cartbrim-sr" data-cartbrim-bubble-label><?php esc_html_e( 'Open cart', 'cartbrim' ); ?></span>
			</button>
		<?php endif; ?>
		<?php
	}
}
