<?php
/**
 * Author protection: shared helpers
 *
 * Helpers the three author-protection parts (archive visibility, slug
 * protection, byline placeholders) share: the ActivityPub pause, the
 * blog-prefixed per-user flags and the placeholder marker. Loaded on every
 * request, right after features.php.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_activitypub_found' ) ) {

	/**
	 * Whether the ActivityPub plugin is present on this site or, on multisite,
	 * on any site of the network.
	 *
	 * Users and slugs are network-wide, so a slug change on one site renames
	 * actors on another. The network scan reads the network's
	 * `active_sitewide_plugins` and every site's `active_plugins` for a file
	 * ending in `/activitypub.php`; its answer is cached in the site transient
	 * `jpkcom_harden_trim_activitypub` for one hour.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_activitypub_found(): bool {
		if ( class_exists( '\Activitypub\Activitypub' ) || defined( constant_name: 'ACTIVITYPUB_PLUGIN_VERSION' ) ) {
			return true;
		}

		if ( ! is_multisite() || ! function_exists( function: 'get_site_transient' ) ) {
			return false;
		}

		$cached = get_site_transient( 'jpkcom_harden_trim_activitypub' );

		if ( 'yes' === $cached || 'no' === $cached ) {
			return 'yes' === $cached;
		}

		$is_ap = static fn( mixed $file ): bool => is_string( $file ) && str_ends_with( haystack: $file, needle: '/activitypub.php' );
		$found = false;

		$network = get_site_option( 'active_sitewide_plugins', array() );

		foreach ( array_keys( array: is_array( $network ) ? $network : array() ) as $file ) {
			if ( $is_ap( $file ) ) {
				$found = true;
				break;
			}
		}

		if ( ! $found && function_exists( function: 'get_sites' ) ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				$active = get_blog_option( (int) $site_id, 'active_plugins', array() );

				foreach ( is_array( $active ) ? $active : array() as $file ) {
					if ( $is_ap( $file ) ) {
						$found = true;
						break 2;
					}
				}
			}
		}

		set_site_transient( 'jpkcom_harden_trim_activitypub', $found ? 'yes' : 'no', HOUR_IN_SECONDS );

		return $found;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_authors_paused' ) ) {

	/**
	 * Whether the authors feature is paused because ActivityPub is found.
	 *
	 * While paused, the five authors keys register no hook at all (only the
	 * placeholder login guards stay) and the status reports `activitypub`.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_authors_paused(): bool {
		/**
		 * Filters whether the authors feature is paused.
		 *
		 * @since 1.3.0
		 *
		 * @param bool $paused True when ActivityPub was found.
		 */
		return (bool) apply_filters( 'jpkcom_harden_trim_authors_paused', jpkcom_harden_trim_activitypub_found() );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_get_user_flag' ) ) {

	/**
	 * Read a per-site user option of this plugin.
	 *
	 * @since 1.3.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $name    Option name (blog-prefixed by WordPress).
	 * @return string The value, or '' when absent.
	 */
	function jpkcom_harden_trim_get_user_flag( int $user_id, string $name ): string {
		// get_user_option() maps an empty user to the CURRENT user; never read the viewer's flag.
		if ( $user_id <= 0 ) {
			return '';
		}

		$value = get_user_option( $name, $user_id );

		return is_scalar( $value ) && false !== $value ? (string) $value : '';
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_set_user_flag' ) ) {

	/**
	 * Write a per-site user option of this plugin; an empty value deletes it.
	 *
	 * @since 1.3.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $name    Option name (blog-prefixed by WordPress).
	 * @param string $value   Value; '' deletes the option.
	 * @return void
	 */
	function jpkcom_harden_trim_set_user_flag( int $user_id, string $name, string $value ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		if ( '' === $value ) {
			delete_user_option( $user_id, $name );
			return;
		}

		update_user_option( $user_id, $name, $value );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_is_placeholder' ) ) {

	/**
	 * Whether a user is a byline placeholder, by the global marker meta.
	 *
	 * @since 1.3.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	function jpkcom_harden_trim_is_placeholder( int $user_id ): bool {
		return $user_id > 0 && '1' === get_user_meta( $user_id, 'jpkcom_harden_trim_placeholder', true );
	}

}
