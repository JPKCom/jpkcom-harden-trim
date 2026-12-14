<?php
/**
 * Author protection: shared helpers
 *
 * Helpers the three author-protection parts (archive visibility, slug
 * protection, byline placeholders) share: the ActivityPub pause, the
 * blog-prefixed per-user flags and the placeholder marker. Required at plugin
 * file load (before features.php), on every request: only function definitions,
 * nothing is hooked or run when the file is read.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_activitypub_scan' ) ) {

	/**
	 * Scan the network for an active ActivityPub plugin.
	 *
	 * Reads the network's `active_sitewide_plugins` and, unless that already
	 * holds it, every site's `active_plugins` for a file ending in
	 * `/activitypub.php`. Expensive on a large network (get_blog_option()
	 * switches to each site); jpkcom_harden_trim_activitypub_found() runs it
	 * at most once an hour and never in two requests at once.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_activitypub_scan(): bool {
		$is_ap   = static fn( mixed $file ): bool => is_string( $file ) && str_ends_with( haystack: $file, needle: '/activitypub.php' );
		$network = get_site_option( 'active_sitewide_plugins', array() );

		foreach ( array_keys( array: is_array( $network ) ? $network : array() ) as $file ) {
			if ( $is_ap( $file ) ) {
				return true;
			}
		}

		if ( ! function_exists( function: 'get_sites' ) ) {
			return false;
		}

		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			$active = get_blog_option( (int) $site_id, 'active_plugins', array() );

			foreach ( is_array( $active ) ? $active : array() as $file ) {
				if ( $is_ap( $file ) ) {
					return true;
				}
			}
		}

		return false;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_activitypub_store' ) ) {

	/**
	 * Store the network's ActivityPub answer with the time it was checked.
	 *
	 * The site transient `jpkcom_harden_trim_activitypub` holds
	 * `array( 'found' => bool, 'checked' => timestamp )` without expiry: an
	 * answer older than an hour is refreshed, and until then (or while another
	 * request refreshes it) it is still the answer.
	 *
	 * @since 1.3.0
	 *
	 * @param bool $found   Whether ActivityPub is active somewhere.
	 * @param int  $checked When it was checked (0 marks the answer stale).
	 * @return void
	 */
	function jpkcom_harden_trim_activitypub_store( bool $found, int $checked ): void {
		set_site_transient( 'jpkcom_harden_trim_activitypub', array( 'found' => $found, 'checked' => $checked ), 0 );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_activitypub_found' ) ) {

	/**
	 * Whether the ActivityPub plugin is present on this site or, on multisite,
	 * on any site of the network.
	 *
	 * Users and slugs are network-wide, so a slug change on one site renames
	 * actors on another. On multisite the network scan
	 * (jpkcom_harden_trim_activitypub_scan()) is cached in the site transient
	 * `jpkcom_harden_trim_activitypub` and refreshed once it is an hour old.
	 * The refresh runs under the site transient
	 * `jpkcom_harden_trim_activitypub_lock` (30 seconds, as the family
	 * updater's fetch lock): a request that finds it held serves the last
	 * answer instead of scanning as well. Only with no answer at all does a
	 * request scan regardless, so the pause is never guessed. Activating or
	 * deactivating ActivityPub updates the answer at once
	 * (jpkcom_harden_trim_activitypub_plugin_activated() and _deactivated()).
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
		$known  = is_array( $cached ) && is_bool( $cached['found'] ?? null ) && is_int( $cached['checked'] ?? null );

		if ( $known && time() - $cached['checked'] < HOUR_IN_SECONDS ) {
			return $cached['found'];
		}

		if ( $known && false !== get_site_transient( 'jpkcom_harden_trim_activitypub_lock' ) ) {
			return $cached['found'];
		}

		set_site_transient( 'jpkcom_harden_trim_activitypub_lock', 1, 30 );

		$found = jpkcom_harden_trim_activitypub_scan();

		jpkcom_harden_trim_activitypub_store( $found, time() );
		delete_site_transient( 'jpkcom_harden_trim_activitypub_lock' );

		return $found;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_activitypub_plugin_activated' ) ) {

	/**
	 * `activated_plugin`: ActivityPub activated anywhere pauses the section at once.
	 *
	 * Core fires the hook for a site and for a network activation alike
	 * (wp-admin/includes/plugin.php:736; deactivation :846). Other plugins change nothing. Single
	 * site: nothing to do, the class check sees ActivityPub on the next
	 * request.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $plugin       Plugin file, relative to the plugins directory.
	 * @param mixed $network_wide Whether it was activated for the network (unused).
	 * @return void
	 */
	function jpkcom_harden_trim_activitypub_plugin_activated( mixed $plugin, mixed $network_wide = false ): void {
		if ( is_multisite() && is_string( $plugin ) && str_ends_with( haystack: $plugin, needle: '/activitypub.php' ) ) {
			jpkcom_harden_trim_activitypub_store( true, time() );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_activitypub_plugin_deactivated' ) ) {

	/**
	 * `deactivated_plugin`: ActivityPub deactivated somewhere marks the answer stale.
	 *
	 * Another site may still run it, so the answer is kept but rescanned on
	 * the next request. Other plugins change nothing.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $plugin       Plugin file, relative to the plugins directory.
	 * @param mixed $network_wide Whether it was deactivated for the network (unused).
	 * @return void
	 */
	function jpkcom_harden_trim_activitypub_plugin_deactivated( mixed $plugin, mixed $network_wide = false ): void {
		if ( ! is_multisite() || ! is_string( $plugin ) || ! str_ends_with( haystack: $plugin, needle: '/activitypub.php' ) ) {
			return;
		}

		$cached = get_site_transient( 'jpkcom_harden_trim_activitypub' );

		jpkcom_harden_trim_activitypub_store( ! is_array( $cached ) || true === ( $cached['found'] ?? true ), 0 );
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

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_for' ) ) {

	/**
	 * The placeholder a user's posts appear under, or 0.
	 *
	 * Reads the per-site user option `jpkcom_harden_trim_byline`. The stored
	 * value is a string; it counts only while `byline_placeholders` is on, the
	 * mapped user is a placeholder and the user still exists.
	 *
	 * @since 1.3.0
	 *
	 * @param int $user_id User ID of the real author.
	 * @return int Placeholder user ID, or 0.
	 */
	function jpkcom_harden_trim_byline_for( int $user_id ): int {
		if ( $user_id <= 0 || true !== ( jpkcom_harden_trim_settings()['byline_placeholders'] ?? false ) ) {
			return 0;
		}

		$mapped = (int) jpkcom_harden_trim_get_user_flag( $user_id, 'jpkcom_harden_trim_byline' );

		if ( $mapped <= 0 || ! jpkcom_harden_trim_is_placeholder( $mapped ) || false === get_userdata( $user_id ) ) {
			return 0;
		}

		return $mapped;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_archive_public' ) ) {

	/**
	 * Whether a user's author archive is public on this site.
	 *
	 * Rules in order: (1) a placeholder is public only with its page flag,
	 * (2) a user mapped to a placeholder is hidden, (3) the per-site profile
	 * override `public` / `hidden`, (4) a role listed in `author_archive_roles`.
	 * Rules 1 and 2 apply in `restricted` mode and while `byline_placeholders`
	 * is on; rules 3 and 4 in `restricted` mode only. With neither, every
	 * archive is public. The filter has the final say.
	 *
	 * @since 1.3.0
	 *
	 * @param WP_User              $user     The archive's author.
	 * @param array<string, mixed> $settings Effective settings.
	 * @return bool
	 */
	function jpkcom_harden_trim_author_archive_public( WP_User $user, array $settings ): bool {
		$restricted   = 'restricted' === ( $settings['author_archives'] ?? 'core' );
		$placeholders = true === ( $settings['byline_placeholders'] ?? false );
		$public       = true;

		if ( $restricted || $placeholders ) {
			if ( jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
				$public = '1' === jpkcom_harden_trim_get_user_flag( (int) $user->ID, 'jpkcom_harden_trim_placeholder_page' );
			} elseif ( jpkcom_harden_trim_byline_for( (int) $user->ID ) > 0 ) {
				$public = false;
			} elseif ( $restricted ) {
				$override = jpkcom_harden_trim_get_user_flag( (int) $user->ID, 'jpkcom_harden_trim_author_archive' );

				if ( 'public' === $override || 'hidden' === $override ) {
					$public = 'public' === $override;
				} else {
					$allowed = (array) ( $settings['author_archive_roles'] ?? array() );
					$public  = array() !== array_intersect( jpkcom_harden_trim_user_roles( $user ), $allowed );
				}
			}
		}

		/**
		 * Filters whether a user's author archive is public.
		 *
		 * @since 1.3.0
		 *
		 * @param bool    $public Decision of the plugin's rules.
		 * @param WP_User $user   The archive's author.
		 */
		return (bool) apply_filters( 'jpkcom_harden_trim_author_archive_public', $public, $user );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_can_preview_author' ) ) {

	/**
	 * Whether the current visitor may still see a hidden author archive.
	 *
	 * The author themself and users with `manage_options` on this site.
	 * `edit_user` is not used: on multisite it is super-admin only for others.
	 *
	 * @since 1.3.0
	 *
	 * @param int $author_id The archive's author.
	 * @return bool
	 */
	function jpkcom_harden_trim_can_preview_author( int $author_id ): bool {
		$current = get_current_user_id();

		return ( $current > 0 && $current === $author_id ) || current_user_can( 'manage_options' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_user_table_eligible' ) ) {

	/**
	 * Whether a user may carry a per-site byline mapping or archive override.
	 *
	 * Not a placeholder, and a member of the current site. Shared by the
	 * settings page's user table and WP-CLI.
	 *
	 * @since 1.3.0
	 *
	 * @param int $id User ID.
	 * @return bool
	 */
	function jpkcom_harden_trim_user_table_eligible( int $id ): bool {
		return $id > 0 && ! jpkcom_harden_trim_is_placeholder( $id ) && is_user_member_of_blog( $id, get_current_blog_id() );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_apply_archive_override' ) ) {

	/**
	 * Store the per-site archive override of one user.
	 *
	 * `role` deletes the flag (follow the role list), `public` and `hidden`
	 * store it. The caller checks eligibility first.
	 *
	 * @since 1.3.0
	 *
	 * @param int    $id    User ID.
	 * @param string $value `role`, `public` or `hidden`.
	 * @return bool False (nothing written) for any other value.
	 */
	function jpkcom_harden_trim_apply_archive_override( int $id, string $value ): bool {
		if ( ! in_array( needle: $value, haystack: array( 'role', 'public', 'hidden' ), strict: true ) ) {
			return false;
		}

		jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_author_archive', 'role' === $value ? '' : $value );

		return true;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_apply_byline' ) ) {

	/**
	 * Store the per-site byline mapping of one user.
	 *
	 * `self` deletes the mapping; a placeholder ID maps (on multisite the
	 * placeholder joins this site first: an empty dummy archive needs
	 * membership, class-wp.php:1045). The row's own stale mapping posted back
	 * unchanged is kept. The caller checks eligibility and the governing
	 * switch first.
	 *
	 * @since 1.3.0
	 *
	 * @param int    $id    User ID.
	 * @param string $value `self` or a placeholder ID.
	 * @return string `changed`, `kept` (stale mapping posted back, nothing written) or `rejected`.
	 */
	function jpkcom_harden_trim_apply_byline( int $id, string $value ): string {
		if ( 'self' === $value ) {
			jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_byline', '' );

			return 'changed';
		}

		if ( 1 !== preg_match( '/^[1-9][0-9]{0,9}$/', $value ) ) {
			return 'rejected';
		}

		$placeholder_id = (int) $value;

		if ( jpkcom_harden_trim_is_placeholder( $placeholder_id ) && false !== get_userdata( $placeholder_id ) ) {
			jpkcom_harden_trim_placeholder_join_site( $placeholder_id );
			jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_byline', (string) $placeholder_id );

			return 'changed';
		}

		return jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_byline' ) === $value ? 'kept' : 'rejected';
	}

}
