<?php
/**
 * Core functions features-crawlers.php calls, on top of bootstrap.php.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.4.0
 */

declare(strict_types=1);

if ( ! function_exists( function: 'rest_get_url_prefix' ) ) {
	// No return type, as in core: the filter may return anything.
	function rest_get_url_prefix() {
		return apply_filters( 'rest_url_prefix', 'wp-json' );
	}
}

if ( ! function_exists( function: 'wp_doing_cron' ) ) {
	function wp_doing_cron(): bool {
		return true === ( $GLOBALS['jht_cron'] ?? false );
	}
}

if ( ! isset( $GLOBALS['wp_rewrite'] ) ) {
	$GLOBALS['wp_rewrite'] = (object) array( 'search_base' => 'search' );
}
