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
	 * The users an `author` query-var value references.
	 *
	 * Core strips the value to `[0-9,-]` (class-wp-query.php:863, so `5 6`
	 * reads as `56` and `abc` as nothing), then URL-decodes it and splits on
	 * commas and whitespace (:2412-2414). Whether there is a constraint and
	 * whether a part is invalid is decided on that stripped reading only,
	 * with core's own test: non-empty and not loosely equal to `'0'` (so
	 * `00` and `-0` are no constraint either).
	 *
	 * Every part of a constraint must be a non-zero ID: an empty or zero part
	 * (`N,`, `N,0`, `0,N`, `N,-`, `,`) makes core drop the whole list or
	 * answer with every post, so it is reported as `invalid`. So is a part
	 * with more than 19 significant digits or one that casts to PHP_INT_MIN,
	 * whose absolute value is no longer an int. Negative IDs are reported by
	 * absolute value.
	 *
	 * A second, URL-decoded and whitespace-split reading of the raw value
	 * may only add IDs to the checked set (a deliberate superset, not core
	 * behaviour); it never creates a constraint or an invalid part.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value The `author` query var.
	 * @return array{constraint: bool, invalid: bool, ids: int[]}
	 */
	function jpkcom_harden_trim_author_ids( mixed $value ): array {
		$out = array( 'constraint' => false, 'invalid' => false, 'ids' => array() );

		if ( ! is_scalar( $value ) ) {
			return $out;
		}

		$raw      = (string) $value;
		$stripped = (string) preg_replace( '|[^0-9,-]|', '', $raw );

		// Core's own loose test (class-wp-query.php:2412): '00' and '-0' equal '0'.
		if ( '' === $stripped || '0' == $stripped ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			return $out;
		}

		$out['constraint'] = true;

		foreach ( array( $stripped, urldecode( $raw ) ) as $index => $reading ) {
			foreach ( (array) preg_split( '/[,\s]+/', $reading ) as $part ) {
				$part   = (string) $part;
				$digits = preg_match( '/^[+-]?0*(\d*)/', $part, $match ) ? strlen( $match[1] ) : 0;
				$int    = $digits > 19 ? 0 : (int) $part;
				$id     = PHP_INT_MIN === $int ? 0 : abs( $int );

				if ( 0 !== $id ) {
					$out['ids'][ $id ] = $id;
				} elseif ( 0 === $index ) {
					$out['invalid'] = true;
				}
			}
		}

		$out['ids'] = array_values( $out['ids'] );

		return $out;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_archive_gate' ) ) {

	/**
	 * `template_redirect` callback: 404 a request whose author constraint is not fully public.
	 *
	 * Core applies the author constraint to singular queries too
	 * (class-wp-query.php:2260, :2293, :2411-2461), and WP::handle_404() keeps
	 * a 200 for an empty result (class-wp.php:1041-1052), so archives, posts,
	 * feeds, searches and term archives are handled alike. A constraint is the
	 * `author` query var (see jpkcom_harden_trim_author_ids()), a non-empty
	 * `author_name`, or an author as queried object; it covers `/author/<slug>/`
	 * (paging, feed, embed), `?author_name=`, `?author=N` and
	 * `/random/author/<slug>/`.
	 *
	 * With a constraint the request is answered with a 404 unless every
	 * referenced user (absolute value of each ID) exists and is public or
	 * previewable by the visitor. Site membership is not required: a super
	 * admin without a role on the site counts as administrator
	 * (jpkcom_harden_trim_user_roles()), which core's
	 * is_user_member_of_blog() does not know, and a user removed from the site
	 * holds no role there, so the decision rules already hide them in
	 * `restricted` mode and leave them to core otherwise. An empty or zero ID
	 * part and a nonexistent `author_name` also 404, so a hidden and a
	 * nonexistent author answer alike. Without a constraint nothing happens.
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
		$author   = jpkcom_harden_trim_author_ids( $vars['author'] ?? '' );
		$name     = isset( $vars['author_name'] ) && is_string( $vars['author_name'] ) ? $vars['author_name'] : '';
		$object   = null;

		if ( $wp_query->is_author ) {
			$queried = method_exists( $wp_query, 'get_queried_object' ) ? $wp_query->get_queried_object() : $wp_query->queried_object;
			$object  = $queried instanceof WP_User ? $queried : null;
		}

		if ( ! $author['constraint'] && '' === $name && null === $object ) {
			return;
		}

		$block = $author['invalid'];

		if ( array() !== $author['ids'] && function_exists( function: 'cache_users' ) ) {
			cache_users( $author['ids'] );
		}

		$users = array();

		foreach ( $author['ids'] as $id ) {
			$users[] = get_userdata( $id );
		}

		if ( '' !== $name ) {
			// As WP_Query (:2456): a hierarchical value counts by its last segment.
			$slug    = sanitize_title_for_query( basename( $name ) );
			$users[] = '' !== $slug ? get_user_by( 'slug', $slug ) : false;
		}

		if ( null !== $object ) {
			$users[] = $object;
		}

		foreach ( $users as $user ) {
			if ( ! $user instanceof WP_User || ! ( jpkcom_harden_trim_author_archive_public( $user, $settings ) || jpkcom_harden_trim_can_preview_author( (int) $user->ID ) ) ) {
				$block = true;
				break;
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
