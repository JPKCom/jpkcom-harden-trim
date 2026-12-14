<?php
/**
 * Author protection: archive visibility gate (part 1)
 *
 * Registered through jpkcom_harden_trim_register_features() by the group name
 * `authors`. Nothing is hooked with the default settings, nor while the
 * feature is paused because ActivityPub is found.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_register_authors_features' ) ) {

	/**
	 * Register the hooks of the authors group.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $settings Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_register_authors_features( array $settings ): void {
		if ( jpkcom_harden_trim_authors_paused() ) {
			return;
		}

		if ( 'restricted' === ( $settings['author_archives'] ?? 'core' ) || true === ( $settings['byline_placeholders'] ?? false ) ) {
			// Priority 0: before redirect_canonical() (10) would 301 ?author=N to the slug, and before the random redirect (100).
			add_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate', 0 );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_ids' ) ) {

	/**
	 * The signed author IDs a query-var value names.
	 *
	 * Core strips the value to `[0-9,-]` first (so `5 6` reads as `56`),
	 * URL-decodes at class-wp-query.php:2412 and splits on commas and
	 * whitespace. This function returns the IDs of both the stripped reading
	 * and a URL-decoded, whitespace-split reading. The second one is a
	 * deliberate superset, not core behaviour: it can only name more users,
	 * so the gate over-blocks rather than under-blocks. A negative ID
	 * excludes that author in core.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value The `author` query var.
	 * @return int[] Unique, non-zero IDs; negatives keep their sign.
	 */
	function jpkcom_harden_trim_author_ids( mixed $value ): array {
		if ( ! is_scalar( $value ) ) {
			return array();
		}

		$raw = (string) $value;
		$ids = array();

		foreach ( array( (string) preg_replace( '|[^0-9,-]|', '', $raw ), urldecode( $raw ) ) as $reading ) {
			foreach ( (array) preg_split( '/[,\s]+/', $reading ) as $part ) {
				$id = (int) $part;

				if ( 0 !== $id ) {
					$ids[ $id ] = $id;
				}
			}
		}

		return array_values( $ids );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_archive_gate' ) ) {

	/**
	 * `template_redirect` callback: 404 a request that touches a hidden author.
	 *
	 * Core applies the author constraint to singular queries too
	 * (class-wp-query.php:2260, :2293, :2411-2461), so archives and posts are
	 * handled alike. The constraint is read from the queried object, every ID
	 * of `author` and `author_name`, never from the URL. It covers
	 * `/author/<slug>/` (paging, feed, embed), `?author_name=`, `?author=N`
	 * and `/random/author/<slug>/`.
	 *
	 * Single constraint (one user): 404 when that user's archive is hidden and
	 * the visitor may not preview it; a nonexistent user is left to core.
	 * Compound constraint (more than one ID, any negative ID, or `author`
	 * together with `author_name`): 404 unless every referenced user (absolute
	 * value of a negative ID) exists, is a member of this site and is public
	 * or previewable. A hidden and a nonexistent user then answer alike and
	 * no negative ID can reveal which posts a hidden author wrote.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_author_archive_gate(): void {
		global $wp, $wp_query;

		if ( ! $wp_query instanceof WP_Query ) {
			return;
		}

		$vars     = is_object( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars ) ? $wp->query_vars : array();
		$settings = jpkcom_harden_trim_settings();
		$ids      = jpkcom_harden_trim_author_ids( $vars['author'] ?? '' );
		$name     = isset( $vars['author_name'] ) && is_string( $vars['author_name'] ) ? $vars['author_name'] : '';
		$object   = null;

		if ( $wp_query->is_author ) {
			$queried = method_exists( $wp_query, 'get_queried_object' ) ? $wp_query->get_queried_object() : $wp_query->queried_object;
			$object  = $queried instanceof WP_User ? $queried : null;
		}

		if ( array() === $ids && '' === $name && null === $object ) {
			return;
		}

		$compound = count( $ids ) > 1 || array() !== array_filter( $ids, static fn( int $id ): bool => $id < 0 ) || ( array() !== $ids && '' !== $name );
		$abs      = array_values( array_unique( array_map( 'abs', $ids ) ) );

		if ( array() !== $abs && function_exists( function: 'cache_users' ) ) {
			cache_users( $abs );
		}

		$refs = array();

		foreach ( $abs as $id ) {
			$found      = get_userdata( $id );
			$refs[ $id ] = $found instanceof WP_User ? $found : false;
		}

		$name_ref = null;

		if ( '' !== $name ) {
			// As WP_Query (:2456): a hierarchical value counts by its last segment.
			$slug     = sanitize_title_for_query( basename( $name ) );
			$found    = '' !== $slug ? get_user_by( 'slug', $slug ) : false;
			$name_ref = $found instanceof WP_User ? $found : false;
		}

		$allowed = static function ( WP_User $user ) use ( $settings ): bool {
			return jpkcom_harden_trim_author_archive_public( $user, $settings ) || jpkcom_harden_trim_can_preview_author( (int) $user->ID );
		};

		$block = false;

		if ( $compound ) {
			$all = $refs;

			if ( null !== $name_ref ) {
				$all[] = $name_ref;
			}

			foreach ( $all as $user ) {
				if ( false === $user || ! is_user_member_of_blog( (int) $user->ID ) || ! $allowed( $user ) ) {
					$block = true;
					break;
				}
			}
		} else {
			$single = array_filter( array_merge( array_values( $refs ), array( $name_ref, $object ) ), static fn( mixed $user ): bool => $user instanceof WP_User );

			foreach ( $single as $user ) {
				if ( ! $allowed( $user ) ) {
					$block = true;
					break;
				}
			}
		}

		if ( ! $block ) {
			return;
		}

		jpkcom_harden_trim_force_404( $wp_query );
		status_header( 404 );
		nocache_headers();
	}

}
