<?php
/**
 * Runs when the plugin is deleted. Removes settings only when the shop asked for it.
 *
 * @package CartBrim
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cartbrim_options = get_option( 'cartbrim_options', array() );

if ( is_array( $cartbrim_options ) && ! empty( $cartbrim_options['delete_data'] ) ) {
	delete_option( 'cartbrim_options' );
}
