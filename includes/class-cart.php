<?php
/**
 * The side cart's inside and its cart actions (?wc-ajax=cartbrim_cart, cartbrim_qty, cartbrim_add).
 *
 * The page itself only holds an empty panel, so it is safe with page caching. The inside is asked for when the shopper
 * has a cart, and is always built from the shopper's own cart.
 *
 * @package CartBrim
 */

namespace CartBrim;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the side cart and changes the cart for it.
 */
class Cart {

	/**
	 * Nonce action for changing the cart.
	 */
	const NONCE = 'cartbrim_cart';

	/**
	 * Session key: products added since the side cart last opened.
	 */
	const ADDED = 'cartbrim_added';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wc_ajax_cartbrim_cart', array( __CLASS__, 'ajax_cart' ) );
		add_action( 'wc_ajax_cartbrim_qty', array( __CLASS__, 'ajax_qty' ) );
		add_action( 'wc_ajax_cartbrim_add', array( __CLASS__, 'ajax_add' ) );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'remember_added' ), 20, 4 );
	}

	/**
	 * Remembers what was added, so the side cart can open with "… was added to your cart".
	 * Works for every way of adding: product page, shop page buttons, blocks and links.
	 *
	 * @param string $key          Cart item key.
	 * @param int    $product_id   Product ID.
	 * @param int    $quantity     Quantity.
	 * @param int    $variation_id Variation ID.
	 */
	public static function remember_added( $key, $product_id, $quantity, $variation_id ) {
		unset( $key, $quantity );
		if ( ! WC()->session ) {
			return;
		}
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product ) {
			return;
		}
		$now   = time();
		$added = WC()->session->get( self::ADDED );
		// Several products added together (a grouped product) are counted together.
		$names   = is_array( $added ) && isset( $added['time'], $added['names'] ) && $now - (int) $added['time'] <= 5 ? (array) $added['names'] : array();
		$names[] = wp_strip_all_tags( $product->get_name() );
		WC()->session->set(
			self::ADDED,
			array(
				'time'  => $now,
				'names' => array_values( array_unique( $names ) ),
			)
		);
	}

	/**
	 * Takes (and forgets) the products added in the last two minutes.
	 *
	 * @return string[] Product names.
	 */
	public static function take_added() {
		if ( ! WC()->session ) {
			return array();
		}
		$added = WC()->session->get( self::ADDED );
		if ( ! $added ) {
			return array();
		}
		WC()->session->set( self::ADDED, null );
		return is_array( $added ) && isset( $added['time'], $added['names'] ) && time() - (int) $added['time'] <= 120 ? array_map( 'strval', (array) $added['names'] ) : array();
	}

	/**
	 * Makes sure the cart is loaded (it always is on shop requests; this is a safety net).
	 */
	private static function ensure_cart() {
		if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Number of items, as text ("3 items").
	 *
	 * @param int $count Items.
	 * @return string
	 */
	public static function count_label( $count ) {
		/* translators: %d: number of items in the cart. */
		return sprintf( _n( '%d item', '%d items', $count, 'cartbrim' ), $count );
	}

	/**
	 * The answer every cart action sends: the new inside, the count and a fresh nonce.
	 *
	 * @param string[] $added   Products just added (shows the "added" line).
	 * @param string   $message A short message (for example a stock limit).
	 * @param string   $tone    'error' (red) or 'ok' (green).
	 * @return array
	 */
	public static function response( array $added = array(), $message = '', $tone = 'error' ) {
		$cart  = WC()->cart;
		$count = $cart ? (int) $cart->get_cart_contents_count() : 0;
		return array(
			'ok'    => true,
			'html'  => self::html( $added, $message, $tone ),
			'count' => $count,
			'label' => $count ? self::count_label( $count ) : '',
			'hash'  => $cart ? $cart->get_cart_hash() : '',
			'nonce' => wp_create_nonce( self::NONCE ),
			'added' => ! empty( $added ),
		);
	}

	/**
	 * GET ?wc-ajax=cartbrim_cart — the shopper's side cart and a fresh nonce. It changes nothing in the cart (it only
	 * forgets the "… was added" line once that line is shown).
	 */
	public static function ajax_cart() {
		self::ensure_cart();
		wp_send_json( self::response( self::take_added() ) );
	}

	/**
	 * POST ?wc-ajax=cartbrim_qty (key, qty, nonce) — changes a quantity; 0 removes the item.
	 */
	public static function ajax_qty() {
		self::ensure_cart();
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			// The page was open a long time or the shopper logged in: the script asks for a new nonce and tries again.
			wp_send_json(
				array(
					'ok'    => false,
					'retry' => true,
				),
				403
			);
		}
		$key  = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$qty  = isset( $_POST['qty'] ) ? absint( $_POST['qty'] ) : 0;
		$cart = WC()->cart;
		$item = $key ? $cart->get_cart_item( $key ) : array();
		if ( ! $item ) {
			wp_send_json( self::response( array(), __( 'This item is no longer in your cart.', 'cartbrim' ) ) );
		}

		$kept    = self::hold_notices();
		$message = '';
		if ( 0 === $qty ) {
			$cart->remove_cart_item( $key );
		} else {
			$product = $item['data'];
			if ( $product->is_sold_individually() ) {
				$qty = 1;
			}
			$max = (int) $product->get_max_purchase_quantity();
			if ( $max > 0 && $qty > $max ) {
				$qty = $max;
				/* translators: %d: largest quantity that can be bought. */
				$message = sprintf( __( 'You can buy up to %d of this item.', 'cartbrim' ), $max );
			}
			// WooCommerce's own check when a quantity changes on the cart page, so other plugins' rules apply too.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
			if ( apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $qty ) ) {
				$cart->set_quantity( $key, $qty, true );
			}
		}
		$errors = self::release_notices( $kept );
		if ( $errors ) {
			$message = $errors[0];
		}
		wp_send_json( self::response( array(), $message ) );
	}

	/**
	 * POST ?wc-ajax=cartbrim_add (cartbrim_product, nonce, the product form's fields) — adds the product form
	 * without a page reload.
	 *
	 * The page's real form is sent. WooCommerce's own add-to-cart handler does the work, so product options, add-on
	 * fields, stock and quantity rules behave exactly as with a normal page load.
	 */
	public static function ajax_add() {
		self::ensure_cart();
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			// No nonce yet or an old one: the script asks for a new nonce and tries again (then sends the form normally).
			wp_send_json(
				array(
					'ok'    => false,
					'retry' => true,
				),
				403
			);
		}
		$product_id = isset( $_POST['cartbrim_product'] ) ? absint( $_POST['cartbrim_product'] ) : 0;
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product || 'publish' !== $product->get_status() || $product->is_type( 'external' ) ) {
			wp_send_json(
				array(
					'ok'      => false,
					'message' => __( 'This product cannot be added.', 'cartbrim' ),
				)
			);
		}

		$kept = self::hold_notices();
		// WooCommerce's own handler reads the product from $_REQUEST['add-to-cart']; it gets the checked, absint() ID
		// (the product form's other fields are read and cleaned by WooCommerce itself, as on a normal page load).
		$_REQUEST['add-to-cart'] = $product_id;
		add_filter( 'woocommerce_add_to_cart_redirect', '__return_false', 100 );
		$before = did_action( 'woocommerce_add_to_cart' );

		\WC_Form_Handler::add_to_cart_action( false );

		$added  = did_action( 'woocommerce_add_to_cart' ) > $before;
		$errors = self::release_notices( $kept );

		if ( ! $added || $errors ) {
			wp_send_json(
				array(
					'ok'      => false,
					'message' => $errors ? $errors[0] : __( 'Could not add it. Please try again.', 'cartbrim' ),
				)
			);
		}

		$answer              = self::response( self::take_added() );
		$answer['fragments'] = self::fragments();
		// The shop asked WooCommerce to go to the cart page after adding: respect it.
		$answer['redirect'] = 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ? wc_get_cart_url() : '';
		wp_send_json( $answer );
	}

	/**
	 * Puts the shopper's waiting messages aside, so only the messages of this action are read.
	 *
	 * @return array Notices by type.
	 */
	public static function hold_notices() {
		$kept = wc_get_notices();
		wc_clear_notices();
		return $kept;
	}

	/**
	 * Reads this action's error messages as plain text, then puts the waiting messages back.
	 *
	 * @param array $kept Notices put aside by hold_notices().
	 * @return string[] Error messages.
	 */
	public static function release_notices( array $kept ) {
		$errors = array();
		foreach ( wc_get_notices( 'error' ) as $notice ) {
			// WooCommerce's message may carry a "View cart" link; the side cart shows plain text.
			$text = trim( wp_strip_all_tags( html_entity_decode( (string) preg_replace( '#<a\b[^>]*>.*?</a>#is', '', (string) $notice['notice'] ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' !== $text ) {
				$errors[] = $text;
			}
		}
		wc_clear_notices();
		foreach ( $kept as $type => $notices ) {
			foreach ( $notices as $notice ) {
				wc_add_notice( $notice['notice'], $type, isset( $notice['data'] ) ? $notice['data'] : array() );
			}
		}
		return $errors;
	}

	/**
	 * The theme's header cart and mini cart, as WooCommerce sends them after an AJAX add.
	 *
	 * @return array
	 */
	public static function fragments() {
		ob_start();
		woocommerce_mini_cart();
		$mini = ob_get_clean();
		return apply_filters(
			'woocommerce_add_to_cart_fragments', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, so themes add their header cart.
			array( 'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini . '</div>' )
		);
	}

	/**
	 * The side cart's inside.
	 *
	 * @param string[] $added   Products just added.
	 * @param string   $message A short message.
	 * @param string   $tone    'error' (red) or 'ok' (green).
	 * @return string HTML.
	 */
	public static function html( array $added = array(), $message = '', $tone = 'error' ) {
		$s    = Settings::get();
		$cart = WC()->cart;
		ob_start();

		if ( '' !== $message ) {
			echo 'ok' === $tone
				? '<p class="cartbrim__added cartbrim__message--ok" role="status"><span class="cartbrim__tick" aria-hidden="true"></span><span>' . esc_html( $message ) . '</span></p>'
				: '<p class="cartbrim__message" role="alert">' . esc_html( $message ) . '</p>';
		}
		if ( $added && $s['show_added'] ) {
			if ( 1 === count( $added ) ) {
				/* translators: %s: product name. */
				$text = sprintf( esc_html__( '%s was added to your cart.', 'cartbrim' ), '<strong>' . esc_html( $added[0] ) . '</strong>' );
			} else {
				/* translators: %d: number of products. */
				$text = esc_html( sprintf( _n( '%d product was added to your cart.', '%d products were added to your cart.', count( $added ), 'cartbrim' ), count( $added ) ) );
			}
			echo '<p class="cartbrim__added" role="status"><span class="cartbrim__tick" aria-hidden="true"></span><span>' . wp_kses( $text, array( 'strong' => array() ) ) . '</span></p>';
		}

		if ( ! $cart || $cart->is_empty() ) {
			$shop = wc_get_page_permalink( 'shop' );
			echo '<div class="cartbrim__empty">';
			echo '<span class="cartbrim__empty-icon" aria-hidden="true">' . wp_kses( self::icon(), self::svg_tags() ) . '</span>';
			echo '<p class="cartbrim__empty-text">' . esc_html__( 'Your cart is empty.', 'cartbrim' ) . '</p>';
			echo '<a class="cartbrim__checkout button alt wp-element-button" href="' . esc_url( $shop ? $shop : home_url( '/' ) ) . '">' . esc_html__( 'Continue shopping', 'cartbrim' ) . '</a>';
			echo '</div>';
			return (string) ob_get_clean();
		}

		// Other plugins' mini-cart extras show here, as in WooCommerce's own mini cart (for example CartMeter's free shipping
		// bar). They print their own, escaped output on WooCommerce's hook; an empty box is hidden by the CSS.
		if ( has_action( 'woocommerce_widget_shopping_cart_before_buttons' ) ) {
			echo '<div class="cartbrim__extras">';
			do_action( 'woocommerce_widget_shopping_cart_before_buttons' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own mini-cart hook.
			echo '</div>';
		}

		echo '<ul class="cartbrim__items">';
		foreach ( $cart->get_cart() as $key => $item ) {
			self::item( $key, $item );
		}
		echo '</ul>';

		/**
		 * Prints after the items (Pro: "You may also like").
		 *
		 * @param \WC_Cart $cart The cart.
		 */
		do_action( 'cartbrim_after_items', $cart );

		self::foot( $s, $cart );
		return (string) ob_get_clean();
	}

	/**
	 * One cart line.
	 *
	 * @param string $key  Cart item key.
	 * @param array  $item Cart item.
	 */
	private static function item( $key, array $item ) {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own cart filters, so the side cart shows what the cart page shows.
		$product = apply_filters( 'woocommerce_cart_item_product', $item['data'], $item, $key );
		if ( ! $product || ! $product->exists() || $item['quantity'] <= 0 || ! apply_filters( 'woocommerce_widget_cart_item_visible', true, $item, $key ) ) {
			return;
		}
		$plain = wp_strip_all_tags( $product->get_name() );
		$name  = apply_filters( 'woocommerce_cart_item_name', $product->get_name(), $item, $key );
		$thumb = apply_filters( 'woocommerce_cart_item_thumbnail', $product->get_image( 'woocommerce_thumbnail' ), $item, $key );
		$link  = apply_filters( 'woocommerce_cart_item_permalink', $product->is_visible() ? $product->get_permalink( $item ) : '', $item, $key );
		$price = apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $product, $item['quantity'] ), $item, $key );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$qty  = (int) $item['quantity'];
		$max  = $product->is_sold_individually() ? 1 : (int) $product->get_max_purchase_quantity();
		$min  = max( 1, (int) $product->get_min_purchase_quantity() );
		$data = wc_get_formatted_cart_item_data( $item );

		echo '<li class="cartbrim__item" data-key="' . esc_attr( $key ) . '" data-qty="' . esc_attr( (string) $qty ) . '">';
		echo $link ? '<a class="cartbrim__thumb" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true">' : '<span class="cartbrim__thumb" aria-hidden="true">';
		echo wp_kses_post( $thumb );
		echo $link ? '</a>' : '</span>';
		echo '<div class="cartbrim__info">';
		echo '<div class="cartbrim__name">' . ( $link ? '<a href="' . esc_url( $link ) . '">' . wp_kses_post( $name ) . '</a>' : wp_kses_post( $name ) ) . '</div>';
		if ( $data ) {
			echo '<div class="cartbrim__meta">' . wp_kses_post( $data ) . '</div>';
		}
		echo '<div class="cartbrim__row">';
		if ( 1 === $max ) {
			/* translators: %d: quantity. */
			echo '<span class="cartbrim__qty-fixed">' . esc_html( sprintf( __( 'Qty %d', 'cartbrim' ), $qty ) ) . '</span>';
		} else {
			/* translators: %s: product name. */
			echo '<div class="cartbrim__qty" role="group" aria-label="' . esc_attr( sprintf( __( 'Quantity of %s', 'cartbrim' ), $plain ) ) . '">';
			echo '<button type="button" class="cartbrim__step" data-cartbrim-step="-1" aria-label="' . esc_attr__( 'One less', 'cartbrim' ) . '"' . disabled( $qty <= $min, true, false ) . '><span aria-hidden="true">&minus;</span></button>';
			echo '<span class="cartbrim__qty-value">' . esc_html( (string) $qty ) . '</span>';
			echo '<button type="button" class="cartbrim__step" data-cartbrim-step="1" aria-label="' . esc_attr__( 'One more', 'cartbrim' ) . '"' . disabled( $max > 0 && $qty >= $max, true, false ) . '><span aria-hidden="true">+</span></button>';
			echo '</div>';
		}
		/* translators: %s: product name. */
		echo '<button type="button" class="cartbrim__remove" data-cartbrim-remove aria-label="' . esc_attr( sprintf( __( 'Remove %s from the cart', 'cartbrim' ), $plain ) ) . '">' . esc_html__( 'Remove', 'cartbrim' ) . '</button>';
		echo '<span class="cartbrim__price">' . wp_kses_post( $price ) . '</span>';
		echo '</div></div></li>';
	}

	/**
	 * Subtotal, note and buttons.
	 *
	 * @param array    $s    Settings.
	 * @param \WC_Cart $cart The cart.
	 */
	private static function foot( array $s, $cart ) {
		echo '<div class="cartbrim__foot">';

		/**
		 * Prints at the top of the footer (Pro: coupon box).
		 *
		 * @param \WC_Cart $cart The cart.
		 */
		do_action( 'cartbrim_foot_start', $cart );

		/**
		 * Filters the total line (Pro: "Subtotal after discount" when a coupon is used).
		 *
		 * @param array    $sum  { label: string, value: string HTML }.
		 * @param \WC_Cart $cart The cart.
		 */
		$sum = (array) apply_filters(
			'cartbrim_sum',
			array(
				'label' => __( 'Subtotal', 'cartbrim' ),
				'value' => $cart->get_cart_subtotal(),
			),
			$cart
		);
		echo '<div class="cartbrim__sum"><span>' . esc_html( (string) $sum['label'] ) . '</span><span class="cartbrim__sum-value">' . wp_kses_post( (string) $sum['value'] ) . '</span></div>';

		$note = $s['show_note'] ? self::note( $cart ) : '';
		if ( '' !== $note ) {
			echo '<p class="cartbrim__note">' . esc_html( $note ) . '</p>';
		}

		$checkout = '' !== $s['checkout_text'] ? $s['checkout_text'] : __( 'Checkout', 'cartbrim' );
		echo '<a class="cartbrim__checkout button alt wp-element-button checkout" href="' . esc_url( wc_get_checkout_url() ) . '">' . esc_html( $checkout ) . '</a>';
		if ( $s['show_view_cart'] ) {
			echo '<a class="cartbrim__view" href="' . esc_url( wc_get_cart_url() ) . '" data-cartbrim-skip>' . esc_html__( 'View cart', 'cartbrim' ) . '</a>';
		}

		/**
		 * Prints at the end of the footer.
		 *
		 * @param \WC_Cart $cart The cart.
		 */
		do_action( 'cartbrim_foot_end', $cart );
		echo '</div>';
	}

	/**
	 * The true note under the subtotal: what checkout still adds.
	 *
	 * @param \WC_Cart $cart The cart.
	 * @return string
	 */
	private static function note( $cart ) {
		$shipping = $cart->needs_shipping();
		$taxes    = wc_tax_enabled() && 'excl' === get_option( 'woocommerce_tax_display_cart' );
		if ( $shipping && $taxes ) {
			return __( 'Shipping and taxes are added at checkout.', 'cartbrim' );
		}
		if ( $shipping ) {
			return __( 'Shipping is added at checkout.', 'cartbrim' );
		}
		if ( $taxes ) {
			return __( 'Taxes are added at checkout.', 'cartbrim' );
		}
		return '';
	}

	/**
	 * Tags and attributes of our icons (they are passed through wp_kses() when printed).
	 *
	 * @return array
	 */
	public static function svg_tags() {
		return array(
			'svg'  => array(
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'focusable'   => true,
				'aria-hidden' => true,
				'class'       => true,
			),
			'path' => array(
				'd'    => true,
				'fill' => true,
			),
		);
	}

	/**
	 * Cart icon (bag).
	 *
	 * @return string SVG.
	 */
	public static function icon() {
		return '<svg viewBox="0 0 24 24" width="24" height="24" focusable="false" aria-hidden="true"><path fill="currentColor" d="M7 7V6a5 5 0 0 1 10 0v1h2.2a1 1 0 0 1 1 .92l1 13A1 1 0 0 1 20.2 22H3.8a1 1 0 0 1-1-1.08l1-13A1 1 0 0 1 4.8 7H7Zm2 0h6V6a3 3 0 0 0-6 0v1Zm-2 2H5.73l-.85 11h14.24l-.85-11H17v2h-2V9H9v2H7V9Z"/></svg>';
	}
}
