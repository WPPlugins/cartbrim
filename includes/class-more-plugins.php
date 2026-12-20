<?php
/**
 * "More plugins" tab: our other free plugins, installed with WordPress's own installer.
 *
 * The list is built in: no requests to outside servers. When another Plugin Nest plugin goes
 * live on WordPress.org, add it here and in the same file of every other live plugin.
 *
 * @package CartBrim
 */

namespace CartBrim;

defined( 'ABSPATH' ) || exit;

/**
 * Lists our other plugins with Install / Activate / Active buttons.
 */
final class More_Plugins {

	/**
	 * This plugin's WordPress.org slug (never listed on its own page).
	 */
	const SELF = 'cartbrim';

	/**
	 * Our "hire us" page. "from" only says which plugin the link is in; nothing else is sent.
	 */
	const HIRE_URL = 'https://www.etechbyabbas.com/hire?from=cartbrim';

	/**
	 * Our free plugins on WordPress.org, newest first.
	 *
	 * @return array<string, array{name: string, what: string, line: string, settings: string}> Slug => details.
	 */
	public static function plugins() {
		return array(
			'cartbond'        => array(
				'name'     => 'CartBond',
				'what'     => __( 'Advance payment for cash on delivery', 'cartbrim' ),
				'line'     => __( 'Cash on delivery buyers pay a small advance online. The rest is paid in cash when the parcel arrives.', 'cartbrim' ),
				'settings' => 'admin.php?page=cartbond',
			),
			'cartfence'       => array(
				'name'     => 'CartFence',
				'what'     => __( 'Fake order blocker for cash on delivery', 'cartbrim' ),
				'line'     => __( 'Stops fake cash on delivery orders at checkout, and shows on every order whether the buyer is good, new or risky.', 'cartbrim' ),
				'settings' => 'admin.php?page=cartfence',
			),
			'cartknock'       => array(
				'name'     => 'CartKnock',
				'what'     => __( 'Back in stock alerts', 'cartbrim' ),
				'line'     => __( 'Shoppers leave their email on a sold-out product. When it is back in stock, they get one email by itself.', 'cartbrim' ),
				'settings' => 'admin.php?page=cartknock',
			),
			'cartmeter'       => array(
				'name'     => 'CartMeter',
				'what'     => __( 'Shipping progress bar', 'cartbrim' ),
				'line'     => __( 'Shows shoppers how much more to spend for free shipping. The bar fills up as they add products.', 'cartbrim' ),
				'settings' => 'admin.php?page=cartmeter',
			),
			'cartpin'         => array(
				'name'     => 'CartPin',
				'what'     => __( 'Sticky add to cart bar', 'cartbrim' ),
				'line'     => __( 'Keeps the Add to cart button on screen while shoppers scroll down a product page.', 'cartbrim' ),
				'settings' => 'admin.php?page=cartpin',
			),
			'one-click-order' => array(
				'name'     => 'One Click Order',
				'what'     => __( 'Buy Now button and quick order form', 'cartbrim' ),
				'line'     => __( 'Shoppers skip the cart and checkout: one short form, and you get a normal WooCommerce order. Made for cash on delivery.', 'cartbrim' ),
				'settings' => 'admin.php?page=one-click-order',
			),
		);
	}

	/**
	 * Plugin file of an installed plugin ("folder/file.php"), or '' when it is not installed.
	 *
	 * @param string $slug WordPress.org slug.
	 * @return string
	 */
	public static function installed_file( $slug ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			// Folder name first; the text domain also finds a copy installed under another folder name.
			if ( 0 === strpos( $file, $slug . '/' ) || ( isset( $data['TextDomain'] ) && $slug === $data['TextDomain'] ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Prints the tab.
	 */
	public static function render() {
		$plugins = self::plugins();
		unset( $plugins[ self::SELF ] );
		?>
		<div class="cartbrim-card cartbrim-more">
			<h2 class="cartbrim-card__title"><?php esc_html_e( 'More plugins from Plugin Nest', 'cartbrim' ); ?></h2>
			<p class="cartbrim-card__text"><?php esc_html_e( 'From the makers of CartBrim. Free on WordPress.org, and each one adds one useful thing to your shop.', 'cartbrim' ); ?></p>
			<ul class="cartbrim-more__list">
				<?php foreach ( $plugins as $slug => $plugin ) : ?>
					<li class="cartbrim-more__item" data-cartbrim-more="<?php echo esc_attr( $slug ); ?>">
						<img class="cartbrim-more__icon" src="<?php echo esc_url( CARTBRIM_URL . 'assets/img/more/' . $slug . '.png' ); ?>" width="64" height="64" alt="">
						<div class="cartbrim-more__body">
							<h3 class="cartbrim-more__name"><?php echo esc_html( $plugin['name'] ); ?></h3>
							<p class="cartbrim-more__what"><?php echo esc_html( $plugin['what'] ); ?></p>
							<p class="cartbrim-more__line"><?php echo esc_html( $plugin['line'] ); ?></p>
							<div class="cartbrim-more__actions"><?php self::actions( $slug, $plugin ); ?></div>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
		self::hire_box();
	}

	/**
	 * "Need a plugin like this?" box (Help and More plugins tabs only: our own settings page, a plain link).
	 */
	public static function hire_box() {
		?>
		<div class="cartbrim-card cartbrim-hire">
			<div class="cartbrim-hire__body">
				<h2 class="cartbrim-card__title"><?php esc_html_e( 'Need a plugin like this?', 'cartbrim' ); ?></h2>
				<p class="cartbrim-card__text"><?php esc_html_e( 'We build custom WordPress and WooCommerce plugins.', 'cartbrim' ); ?></p>
			</div>
			<a class="button cartbrim-hire__button" href="<?php echo esc_url( self::HIRE_URL ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Get a free quote', 'cartbrim' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'cartbrim' ); ?></span>
				<svg class="cartbrim-hire__icon" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M11.5 3.5h5v5M16.5 3.5 9 11M14.5 11.5v4a1 1 0 0 1-1 1h-9a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
			</a>
		</div>
		<?php
	}

	/**
	 * Buttons for one plugin: Install now / Activate / Active.
	 *
	 * @param string $slug   WordPress.org slug.
	 * @param array  $plugin Details.
	 */
	private static function actions( $slug, array $plugin ) {
		$file = self::installed_file( $slug );

		if ( $file && is_plugin_active( $file ) ) {
			echo '<span class="cartbrim-more__state">' . esc_html__( 'Active', 'cartbrim' ) . '</span>';
			echo '<a class="button" href="' . esc_url( admin_url( $plugin['settings'] ) ) . '">' . esc_html__( 'Open settings', 'cartbrim' ) . '</a>';
			return;
		}

		if ( $file ) {
			if ( current_user_can( 'activate_plugin', $file ) ) {
				$url = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'activate',
							'plugin' => rawurlencode( $file ),
						),
						admin_url( 'plugins.php' )
					),
					'activate-plugin_' . $file
				);
				/* translators: %s: plugin name. */
				echo '<a class="button button-primary" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( sprintf( __( 'Activate %s', 'cartbrim' ), $plugin['name'] ) ) . '">' . esc_html__( 'Activate', 'cartbrim' ) . '</a>';
			} else {
				echo '<span class="cartbrim-more__state cartbrim-more__state--off">' . esc_html__( 'Installed', 'cartbrim' ) . '</span>';
			}
			return;
		}

		if ( current_user_can( 'install_plugins' ) ) {
			$base    = is_multisite() ? 'network_admin_url' : 'admin_url';
			$install = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'install-plugin',
						'plugin' => $slug,
					),
					$base( 'update.php' )
				),
				'install-plugin_' . $slug
			);
			$details = add_query_arg(
				array(
					'tab'       => 'plugin-information',
					'plugin'    => $slug,
					'TB_iframe' => 'true',
					'width'     => 772,
					'height'    => 600,
				),
				$base( 'plugin-install.php' )
			);
			/* translators: %s: plugin name. */
			echo '<a class="button button-primary" href="' . esc_url( $install ) . '" aria-label="' . esc_attr( sprintf( __( 'Install %s now', 'cartbrim' ), $plugin['name'] ) ) . '">' . esc_html__( 'Install now', 'cartbrim' ) . '</a>';
			/* translators: %s: plugin name. */
			echo '<a class="thickbox open-plugin-details-modal cartbrim-more__details" href="' . esc_url( $details ) . '" aria-label="' . esc_attr( sprintf( __( 'More details about %s', 'cartbrim' ), $plugin['name'] ) ) . '">' . esc_html__( 'More details', 'cartbrim' ) . '</a>';
			return;
		}

		echo '<a class="button" href="' . esc_url( 'https://wordpress.org/plugins/' . $slug . '/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'See it on WordPress.org', 'cartbrim' ) . '</a>';
	}
}
