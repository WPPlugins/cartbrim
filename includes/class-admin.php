<?php
/**
 * Admin settings screen (WooCommerce → CartBrim).
 *
 * @package CartBrim
 */

namespace CartBrim;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page with tabs and a live preview.
 */
class Admin {

	/**
	 * Page slug.
	 */
	const SLUG = 'cartbrim';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_cartbrim_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CARTBRIM_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability needed to change settings.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters who may change the settings.
		 *
		 * @param string $capability Capability.
		 */
		return apply_filters( 'cartbrim_admin_capability', 'manage_woocommerce' );
	}

	/**
	 * Adds the page under the WooCommerce menu.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'CartBrim', 'cartbrim' ),
			__( 'CartBrim', 'cartbrim' ),
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings and Get Pro links on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$own = array( '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'cartbrim' ) . '</a>' );
		if ( ! Plugin::pro_installed() ) {
			$own[] = '<a href="' . esc_url( Plugin::pro_url( 'plugins-list' ) ) . '" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Get Pro', 'cartbrim' ) . '</a>';
		}
		return array_merge( $own, $links );
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab ID.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return $tab ? $url . '#' . $tab : $url;
	}

	/**
	 * Whether the current screen is ours.
	 *
	 * @return bool
	 */
	public static function is_our_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( false !== strpos( $screen->id, self::SLUG ) );
	}

	/**
	 * Loads admin files on our screen only.
	 */
	public static function assets() {
		if ( ! self::is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		add_thickbox(); // "More details" on the More plugins tab opens WordPress's own plugin window.
		wp_enqueue_style( 'cartbrim-admin', CARTBRIM_URL . 'assets/css/admin.css', array(), CARTBRIM_VERSION );
		wp_enqueue_script( 'cartbrim-admin', CARTBRIM_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), CARTBRIM_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'cartbrim-admin',
			'window.cartbrimAdmin = ' . wp_json_encode(
				array(
					'unsaved'     => __( 'You have unsaved changes.', 'cartbrim' ),
					'preview'     => self::preview_data(),
					/**
					 * Filters the tabs that show the live preview beside them.
					 *
					 * @param string[] $tabs Tab IDs.
					 */
					'previewTabs' => array_values( (array) apply_filters( 'cartbrim_preview_tabs', array( 'cart', 'look' ) ) ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Tabs on the settings page.
	 *
	 * @return array<string, string> ID => label.
	 */
	public static function tabs() {
		$tabs = array(
			'cart' => __( 'Side cart', 'cartbrim' ),
			'look' => __( 'Look', 'cartbrim' ),
			'help' => __( 'Help', 'cartbrim' ),
		);
		if ( ! Plugin::pro_installed() ) {
			$tabs['pro'] = __( 'Pro', 'cartbrim' );
		}

		/**
		 * Filters the settings tabs. Add-ons add their own.
		 *
		 * @param array $tabs ID => label.
		 */
		$tabs = apply_filters( 'cartbrim_admin_tabs', $tabs );

		// Always last: our other free plugins.
		$tabs['more'] = __( 'More plugins', 'cartbrim' );
		return $tabs;
	}

	/**
	 * Saves the settings form.
	 */
	public static function save() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'cartbrim' ), 403 );
		}
		check_admin_referer( 'cartbrim_save' );

		// Cleaned here, then checked field by field in Settings::sanitize().
		$input = isset( $_POST['cartbrim'] ) && is_array( $_POST['cartbrim'] ) ? map_deep( wp_unslash( $_POST['cartbrim'] ), 'sanitize_text_field' ) : array();
		Settings::save( $input );

		/**
		 * Runs after settings are saved. Add-ons save their own fields here.
		 */
		do_action( 'cartbrim_settings_saved' );

		$tab = isset( $_POST['cartbrim_tab'] ) ? sanitize_key( wp_unslash( $_POST['cartbrim_tab'] ) ) : '';
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=' . self::SLUG ) ) . ( $tab ? '#' . $tab : '' ) );
		exit;
	}

	/**
	 * Data for the live preview: two of the shop's own products.
	 *
	 * @return array
	 */
	private static function preview_data() {
		$items = array();
		$ids   = wc_get_products(
			array(
				'status'       => 'publish',
				'limit'        => 12,
				'type'         => array( 'simple' ),
				'stock_status' => 'instock',
				'return'       => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || '' === $product->get_price() ) {
				continue;
			}
			$image = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
			if ( ! $image && count( $ids ) > 2 ) {
				continue; // Products with a picture show the side cart best.
			}
			$items[] = array(
				'name'  => wp_strip_all_tags( $product->get_name() ),
				'price' => (float) wc_get_price_to_display( $product ),
				'image' => $image ? $image : wc_placeholder_img_src( 'woocommerce_thumbnail' ),
			);
			if ( count( $items ) >= 2 ) {
				break;
			}
		}
		if ( ! $items ) {
			$items[] = array(
				'name'  => __( 'Your product', 'cartbrim' ),
				'price' => 25.0,
				'image' => wc_placeholder_img_src( 'woocommerce_thumbnail' ),
			);
		}
		$subtotal = 0;
		foreach ( $items as $n => $item ) {
			$qty                      = 0 === $n ? 1 : 2;
			$items[ $n ]['qty']       = $qty;
			$items[ $n ]['priceHtml'] = self::plain_price( $item['price'] * $qty );
			$subtotal                += $item['price'] * $qty;
		}
		return array(
			'css'      => CARTBRIM_URL . 'assets/css/cart.css?ver=' . CARTBRIM_VERSION,
			'items'    => $items,
			'subtotal' => self::plain_price( $subtotal ),
			'icon'     => Cart::icon(),
			'i18n'     => array(
				'shop'      => get_bloginfo( 'name' ),
				'title'     => __( 'Your cart', 'cartbrim' ),
				'items'     => Cart::count_label( array_sum( wp_list_pluck( $items, 'qty' ) ) ),
				/* translators: %s: product name. */
				'added'     => sprintf( __( '%s was added to your cart.', 'cartbrim' ), '%s' ),
				'subtotal'  => __( 'Subtotal', 'cartbrim' ),
				'note'      => __( 'Shipping is added at checkout.', 'cartbrim' ),
				'checkout'  => __( 'Checkout', 'cartbrim' ),
				'viewCart'  => __( 'View cart', 'cartbrim' ),
				'remove'    => __( 'Remove', 'cartbrim' ),
				'noBubble'  => __( 'The cart button in the corner is switched off.', 'cartbrim' ),
				'off'       => __( 'The side cart is switched off.', 'cartbrim' ),
				'openCart'  => __( 'Open cart', 'cartbrim' ),
				'closeCart' => __( 'Close cart', 'cartbrim' ),
			),
		);
	}

	/**
	 * A price as plain text ("$12.00"), for the preview script.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function plain_price( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$s    = Settings::get();
		$tabs = self::tabs();
		$shop = wc_get_page_permalink( 'shop' );
		?>
		<div class="wrap cartbrim-admin">
			<h1 class="screen-reader-text"><?php esc_html_e( 'CartBrim settings', 'cartbrim' ); ?></h1>

			<header class="cartbrim-admin__header">
				<div class="cartbrim-admin__brand">
					<span class="cartbrim-admin__logo" aria-hidden="true"></span>
					<div>
						<div class="cartbrim-admin__title"><?php esc_html_e( 'CartBrim', 'cartbrim' ); ?></div>
						<div class="cartbrim-admin__version">
							<?php
							/* translators: %s: version number. */
							echo esc_html( sprintf( __( 'Version %s', 'cartbrim' ), CARTBRIM_VERSION ) );
							if ( Plugin::is_pro() ) {
								echo ' · <span class="cartbrim-admin__pro-badge">' . esc_html__( 'Pro', 'cartbrim' ) . '</span>';
							}
							?>
						</div>
					</div>
				</div>
				<div class="cartbrim-admin__actions">
					<?php if ( $shop ) : ?>
						<a class="button" href="<?php echo esc_url( $shop ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See it in your shop', 'cartbrim' ); ?></a>
					<?php endif; ?>
					<?php if ( ! Plugin::pro_installed() ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( Plugin::pro_url( 'settings-header' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'cartbrim' ); ?></a>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			if ( isset( $_GET['updated'] ) ) :
				?>
				<div class="notice notice-success is-dismissible cartbrim-admin__notice"><p><?php esc_html_e( 'Settings saved.', 'cartbrim' ); ?></p></div>
			<?php endif; ?>

			<?php
			/**
			 * Add-ons print notices here (licence reminders…).
			 */
			do_action( 'cartbrim_admin_notices' );
			?>

			<nav class="cartbrim-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'cartbrim' ); ?>">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="#<?php echo esc_attr( $id ); ?>" class="cartbrim-tabs__tab<?php echo 'pro' === $id ? ' cartbrim-tabs__tab--pro' : ''; ?>" role="tab" id="cartbrim-tab-<?php echo esc_attr( $id ); ?>" aria-controls="cartbrim-panel-<?php echo esc_attr( $id ); ?>" data-cartbrim-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="cartbrim-admin__layout">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cartbrim-admin__form" data-cartbrim-settings>
					<?php // Pressing Enter in a field uses the first submit button in the form, so the first one must be Save. ?>
					<button type="submit" name="submit" value="save" class="cartbrim-admin__enter-save" tabindex="-1" aria-hidden="true"></button>
					<input type="hidden" name="action" value="cartbrim_save">
					<input type="hidden" name="cartbrim_tab" value="" data-cartbrim-current-tab>
					<?php wp_nonce_field( 'cartbrim_save' ); ?>

					<?php foreach ( $tabs as $id => $label ) : ?>
						<section class="cartbrim-panel" id="cartbrim-panel-<?php echo esc_attr( $id ); ?>" role="tabpanel" aria-labelledby="cartbrim-tab-<?php echo esc_attr( $id ); ?>" data-cartbrim-panel="<?php echo esc_attr( $id ); ?>">
							<?php
							$method = 'tab_' . $id;
							if ( method_exists( __CLASS__, $method ) ) {
								self::$method( $s );
							}

							/**
							 * Prints the content of a tab (add-on tabs) or extra cards at the end of a tab.
							 *
							 * @param array $s Settings.
							 */
							do_action( 'cartbrim_admin_tab_' . $id, $s );
							?>
						</section>
					<?php endforeach; ?>

					<div class="cartbrim-savebar" data-cartbrim-savebar>
						<?php submit_button( __( 'Save changes', 'cartbrim' ), 'primary large', 'submit', false ); ?>
					</div>
				</form>

				<aside class="cartbrim-preview" data-cartbrim-preview aria-label="<?php esc_attr_e( 'Live preview', 'cartbrim' ); ?>">
					<div class="cartbrim-preview__bar">
						<span class="cartbrim-preview__title"><?php esc_html_e( 'Live preview', 'cartbrim' ); ?></span>
						<div class="cartbrim-preview__switch">
							<button type="button" data-cartbrim-preview-mode="open" aria-pressed="true"><?php esc_html_e( 'Cart open', 'cartbrim' ); ?></button>
							<button type="button" data-cartbrim-preview-mode="closed" aria-pressed="false"><?php esc_html_e( 'Cart closed', 'cartbrim' ); ?></button>
						</div>
					</div>
					<div class="cartbrim-preview__frame" data-cartbrim-preview-frame data-mode="open">
						<iframe title="<?php esc_attr_e( 'Live preview of the side cart', 'cartbrim' ); ?>" tabindex="-1" data-cartbrim-preview-iframe></iframe>
					</div>
					<p class="cartbrim-preview__hint"><?php esc_html_e( 'Changes as you edit. Save to put it live.', 'cartbrim' ); ?></p>
				</aside>
			</div>
		</div>
		<?php
	}

	// Tabs.

	/**
	 * Side cart tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_cart( array $s ) {
		self::card_start( __( 'Side cart', 'cartbrim' ), __( 'A cart that slides in from the side. Shoppers change quantities and go to checkout without leaving the page.', 'cartbrim' ) );
		self::toggle( 'enabled', __( 'Use the side cart', 'cartbrim' ), $s['enabled'], __( 'Never shown on the cart and checkout pages: they already show the cart.', 'cartbrim' ) );
		self::toggle( 'open_on_add', __( 'Open after Add to cart', 'cartbrim' ), $s['open_on_add'], __( 'On product pages, shop pages and blocks.', 'cartbrim' ) );
		self::toggle( 'ajax_add', __( 'Add on product pages without reloading', 'cartbrim' ), $s['ajax_add'], __( 'The page stays where it is and the side cart slides in. Product options and add-on fields keep working.', 'cartbrim' ) );
		self::toggle( 'cart_links', __( 'Open from the cart icon and cart links', 'cartbrim' ), $s['cart_links'], __( 'Your header cart icon and links to the cart page open the side cart. The "View cart" link inside it still opens the cart page.', 'cartbrim' ) );
		self::card_end();

		self::card_start( __( 'Cart button in the corner', 'cartbrim' ), __( 'A round button with the number of items, on every page. One tap opens the cart.', 'cartbrim' ) );
		self::toggle( 'bubble', __( 'Show the cart button', 'cartbrim' ), $s['bubble'] );
		self::choices(
			'bubble_position',
			__( 'Corner', 'cartbrim' ),
			$s['bubble_position'],
			array(
				'right' => array( __( 'Bottom right', 'cartbrim' ) ),
				'left'  => array( __( 'Bottom left', 'cartbrim' ) ),
			),
			array( 'data-cartbrim-show-when' => 'bubble=1' )
		);
		self::toggle( 'bubble_empty', __( 'Also when the cart is empty', 'cartbrim' ), $s['bubble_empty'], '', array( 'data-cartbrim-show-when' => 'bubble=1' ) );
		self::card_end();

		self::card_start( __( 'What the side cart shows', 'cartbrim' ) );
		self::toggle( 'show_added', __( '"Added to your cart" line', 'cartbrim' ), $s['show_added'], __( 'A green line at the top that names the product just added.', 'cartbrim' ) );
		self::toggle( 'show_note', __( 'Note under the subtotal', 'cartbrim' ), $s['show_note'], __( 'For example "Shipping is added at checkout." It matches your shop\'s shipping and tax settings.', 'cartbrim' ) );
		self::toggle( 'show_view_cart', __( '"View cart" link', 'cartbrim' ), $s['show_view_cart'] );
		self::text( 'title', __( 'Title', 'cartbrim' ), $s['title'], __( 'Your cart', 'cartbrim' ), __( 'Leave empty for "Your cart".', 'cartbrim' ) );
		self::text( 'checkout_text', __( 'Checkout button text', 'cartbrim' ), $s['checkout_text'], __( 'Checkout', 'cartbrim' ), __( 'Leave empty for "Checkout".', 'cartbrim' ) );
		self::card_end();
	}

	/**
	 * Look tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_look( array $s ) {
		self::card_start( __( 'Look', 'cartbrim' ) );
		self::choices(
			'side',
			__( 'Slides in from', 'cartbrim' ),
			$s['side'],
			array(
				'right' => array( __( 'The right', 'cartbrim' ), __( 'Recommended. Where shoppers expect the cart.', 'cartbrim' ) ),
				'left'  => array( __( 'The left', 'cartbrim' ) ),
			)
		);
		self::row_start( 'button_color', __( 'Button color', 'cartbrim' ) );
		echo '<input type="text" class="cartbrim-color" id="cartbrim-button_color" name="cartbrim[button_color]" value="' . esc_attr( $s['button_color'] ) . '" data-default-color="" data-cartbrim-color>';
		self::row_end( __( 'For the Checkout button and the cart button in the corner. Leave empty to use your theme\'s button style. The text color is picked for you so it is easy to read.', 'cartbrim' ) );
		self::card_end();
	}

	/**
	 * Help tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_help( array $s ) {
		self::card_start( __( 'How it works', 'cartbrim' ) );
		?>
		<ol class="cartbrim-steps">
			<li><?php esc_html_e( 'A shopper taps Add to cart, on a product page or in your shop.', 'cartbrim' ); ?></li>
			<li><?php esc_html_e( 'The side cart slides in and shows what is in the cart, with the subtotal.', 'cartbrim' ); ?></li>
			<li><?php esc_html_e( 'The shopper changes quantities or removes items right there, then taps Checkout, or closes it and keeps shopping.', 'cartbrim' ); ?></li>
		</ol>
		<?php
		self::card_end();

		self::card_start( __( 'Themes and other plugins', 'cartbrim' ) );
		echo '<p class="cartbrim-card__text">' . esc_html__( 'Works with classic themes and block themes. The cart page and checkout stay as they are.', 'cartbrim' ) . '</p>';
		echo '<p class="cartbrim-card__text">' . esc_html__( 'Free shipping bars and other extras that show in WooCommerce\'s mini cart show in the side cart too, for example our CartMeter.', 'cartbrim' ) . '</p>';
		echo '<p class="cartbrim-card__text">' . esc_html__( 'If WooCommerce is set to go to the cart page after adding (WooCommerce → Settings → Products), shoppers still go there. Turn that off to use the side cart.', 'cartbrim' ) . '</p>';
		self::card_end();

		self::card_start( __( 'Need help?', 'cartbrim' ) );
		echo '<p class="cartbrim-card__text">';
		printf(
			/* translators: %s: support email link. */
			esc_html__( 'Email us at %s and we will reply as soon as we can.', 'cartbrim' ),
			'<a href="mailto:pluginnest1@gmail.com">pluginnest1@gmail.com</a>'
		);
		echo '</p><p class="cartbrim-card__text"><a href="https://wordpress.org/support/plugin/cartbrim/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( 'Like the plugin? Please leave a review.', 'cartbrim' ) . '</a></p>';
		self::card_end();

		More_Plugins::hire_box();

		self::card_start( __( 'When deleting the plugin', 'cartbrim' ) );
		self::toggle( 'delete_data', __( 'Remove settings', 'cartbrim' ), $s['delete_data'], __( 'Delete this plugin\'s settings when the plugin is deleted.', 'cartbrim' ) );
		self::card_end();
	}

	/**
	 * Pro tab (shown while Pro is not installed).
	 *
	 * @param array $s Settings.
	 */
	private static function tab_pro( array $s ) {
		unset( $s );
		$features = array(
			array( __( 'You may also like', 'cartbrim' ), __( 'Product suggestions inside the side cart, added with one tap. Uses your cross-sells, or picks related products.', 'cartbrim' ) ),
			array( __( 'Coupon box', 'cartbrim' ), __( 'Shoppers add or remove a coupon right in the side cart and see the new total.', 'cartbrim' ) ),
			array( __( 'More looks', 'cartbrim' ), __( 'A floating card with rounded corners, every color, the width and the corner style.', 'cartbrim' ) ),
			array( __( 'Report', 'cartbrim' ), __( 'How often the side cart opened, how many shoppers went on to checkout, and the sales from suggestions.', 'cartbrim' ) ),
		);
		?>
		<div class="cartbrim-card cartbrim-pro">
			<div class="cartbrim-pro__intro">
				<h2 class="cartbrim-card__title"><?php esc_html_e( 'CartBrim Pro', 'cartbrim' ); ?></h2>
				<p class="cartbrim-card__text"><?php esc_html_e( 'Everything in the free plugin, plus tools that make each order a little bigger.', 'cartbrim' ); ?></p>
			</div>
			<ul class="cartbrim-pro__list">
				<?php foreach ( $features as $feature ) : ?>
					<li>
						<span class="cartbrim-pro__name"><?php echo esc_html( $feature[0] ); ?></span>
						<span class="cartbrim-pro__desc"><?php echo esc_html( $feature[1] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( Plugin::pro_url( 'settings-pro-tab' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'cartbrim' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * More plugins tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_more( array $s ) {
		unset( $s );
		More_Plugins::render();
	}

	// Building blocks (public so add-ons can use them).

	/**
	 * HTML attributes from an array.
	 *
	 * @param array $attrs Name => value.
	 * @return string
	 */
	public static function attrs( array $attrs ) {
		$html = '';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
		return $html;
	}

	/**
	 * Prints HTML attributes, each one escaped.
	 *
	 * @param array $attrs Name => value.
	 */
	public static function print_attrs( array $attrs ) {
		foreach ( $attrs as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
	}

	/**
	 * Name attribute for a setting.
	 *
	 * @param string $key   Setting key.
	 * @param string $group Form group (add-ons use their own).
	 * @return string
	 */
	public static function name( $key, $group = 'cartbrim' ) {
		return $group . '[' . $key . ']';
	}

	/**
	 * Opens a card.
	 *
	 * @param string $title Title.
	 * @param string $text  Optional intro.
	 * @param array  $attrs Extra attributes.
	 */
	public static function card_start( $title, $text = '', array $attrs = array() ) {
		echo '<div class="cartbrim-card"';
		self::print_attrs( $attrs );
		echo '>';
		echo '<h2 class="cartbrim-card__title">' . esc_html( $title ) . '</h2>';
		if ( $text ) {
			echo '<p class="cartbrim-card__text">' . esc_html( $text ) . '</p>';
		}
	}

	/**
	 * Closes a card.
	 */
	public static function card_end() {
		echo '</div>';
	}

	/**
	 * Row wrapper start.
	 *
	 * @param string $key       Setting key.
	 * @param string $label     Label.
	 * @param array  $attrs     Row attributes.
	 * @param bool   $label_for Whether the label points at an input with the key's ID.
	 */
	public static function row_start( $key, $label, array $attrs = array(), $label_for = true ) {
		echo '<div class="cartbrim-row"';
		self::print_attrs( $attrs );
		echo '>';
		if ( $label_for ) {
			echo '<label class="cartbrim-row__label" for="' . esc_attr( 'cartbrim-' . $key ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo '<div class="cartbrim-row__label" id="' . esc_attr( 'cartbrim-' . $key . '-label' ) . '">' . esc_html( $label ) . '</div>';
		}
		echo '<div class="cartbrim-row__control">';
	}

	/**
	 * Row wrapper end with an optional description.
	 *
	 * @param string $desc Description.
	 */
	public static function row_end( $desc = '' ) {
		if ( $desc ) {
			echo '<p class="cartbrim-row__desc">' . esc_html( $desc ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * On/off switch.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param bool   $value Value.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function toggle( $key, $label, $value, $desc = '', array $attrs = array(), $group = 'cartbrim' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="hidden" name="' . esc_attr( self::name( $key, $group ) ) . '" value="0">';
		echo '<span class="cartbrim-switch"><input type="checkbox" role="switch" id="' . esc_attr( 'cartbrim-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="1" ' . checked( (bool) $value, true, false ) . ' data-cartbrim-watch="' . esc_attr( $key ) . '"><span class="cartbrim-switch__track" aria-hidden="true"></span></span>';
		self::row_end( $desc );
	}

	/**
	 * Text input.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $value       Value.
	 * @param string $placeholder Placeholder (usually the default text).
	 * @param string $desc        Description.
	 * @param array  $attrs       Row attributes.
	 * @param string $group       Form group.
	 */
	public static function text( $key, $label, $value, $placeholder = '', $desc = '', array $attrs = array(), $group = 'cartbrim' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="text" class="regular-text" id="' . esc_attr( 'cartbrim-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" data-cartbrim-watch="' . esc_attr( $key ) . '">';
		self::row_end( $desc );
	}

	/**
	 * Number input.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function number( $key, $label, $value, $min, $max, $desc = '', array $attrs = array(), $group = 'cartbrim' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="number" class="small-text" id="' . esc_attr( 'cartbrim-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( (string) $value ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" data-cartbrim-watch="' . esc_attr( $key ) . '">';
		self::row_end( $desc );
	}

	/**
	 * Dropdown.
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param array  $options Value => label.
	 * @param string $desc    Description.
	 * @param array  $attrs   Row attributes.
	 * @param string $group   Form group.
	 */
	public static function select( $key, $label, $value, array $options, $desc = '', array $attrs = array(), $group = 'cartbrim' ) {
		self::row_start( $key, $label, $attrs );
		echo '<select id="' . esc_attr( 'cartbrim-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" data-cartbrim-watch="' . esc_attr( $key ) . '">';
		foreach ( $options as $option => $text ) {
			echo '<option value="' . esc_attr( $option ) . '" ' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		self::row_end( $desc );
	}

	/**
	 * Choice cards (radio buttons).
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param array  $options Value => array( title, description ).
	 * @param array  $attrs   Row attributes.
	 * @param string $group   Form group.
	 */
	public static function choices( $key, $label, $value, array $options, array $attrs = array(), $group = 'cartbrim' ) {
		self::row_start( $key, $label, $attrs, false );
		echo '<div class="cartbrim-choices" role="radiogroup" aria-labelledby="' . esc_attr( 'cartbrim-' . $key . '-label' ) . '">';
		foreach ( $options as $option => $texts ) {
			$id = 'cartbrim-' . $key . '-' . $option;
			echo '<label class="cartbrim-choices__item" for="' . esc_attr( $id ) . '">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( $option ) . '" ' . checked( (string) $value, (string) $option, false ) . ' data-cartbrim-watch="' . esc_attr( $key ) . '">';
			echo '<span class="cartbrim-choices__title">' . esc_html( $texts[0] ) . '</span>';
			if ( ! empty( $texts[1] ) ) {
				echo '<span class="cartbrim-choices__desc">' . esc_html( $texts[1] ) . '</span>';
			}
			echo '</label>';
		}
		echo '</div>';
		self::row_end();
	}
}
