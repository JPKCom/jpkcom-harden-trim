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
	 * The positive author IDs a query-var value names, the way core reads them.
	 *
	 * Core strips the value to `[0-9,-]`, URL-decodes it, splits on commas and
	 * whitespace and takes intval() of each part; negative IDs exclude.
	 * Both the decoded and the stripped reading are returned, so the gate
	 * never sees fewer IDs than any core step would use.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value The `author` query var.
	 * @return int[] Positive, unique IDs.
	 */
	function jpkcom_harden_trim_author_ids( mixed $value ): array {
		if ( ! is_scalar( $value ) ) {
			return array();
		}

		$raw   = (string) $value;
		$ids   = array();

		foreach ( array( urldecode( $raw ), (string) preg_replace( '|[^0-9,-]|', '', $raw ) ) as $reading ) {
			foreach ( (array) preg_split( '/[,\s]+/', $reading ) as $part ) {
				$id = (int) $part;

				if ( $id > 0 ) {
					$ids[ $id ] = $id;
				}
			}
		}

		return array_values( $ids );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_archive_gate' ) ) {

	/**
	 * `template_redirect` callback: 404 the archive of an author whose archive is hidden.
	 *
	 * The author is resolved, never guessed from the URL: the queried object
	 * of an author archive, otherwise the parsed request's `author` (a plain
	 * ID) or `author_name` (a slug, as core resolves it). That covers
	 * `/author/<slug>/` (paging, feed, embed), `?author_name=`, `?author=N` and
	 * `/random/author/<slug>/`. An unknown author is left to core.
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

		// Core sets is_author only on non-singular requests (class-wp-query.php:1009-1017): a post URL with ?author= is no archive.
		if ( $wp_query->is_singular || $wp_query->is_single || $wp_query->is_page ) {
			return;
		}

		$vars     = is_object( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars ) ? $wp->query_vars : array();
		$settings = jpkcom_harden_trim_settings();
		$users    = array();

		if ( $wp_query->is_author ) {
			$object = method_exists( $wp_query, 'get_queried_object' ) ? $wp_query->get_queried_object() : $wp_query->queried_object;

			if ( $object instanceof WP_User ) {
				$users[ (int) $object->ID ] = $object;
			}
		}

		// Every positive ID of the list, parsed the way core does (class-wp-query.php:863, :2412-2420);
		// the queried object only holds the first one.
		foreach ( jpkcom_harden_trim_author_ids( $vars['author'] ?? '' ) as $id ) {
			$found = get_userdata( $id );

			if ( $found instanceof WP_User ) {
				$users[ $id ] = $found;
			}
		}

		if ( isset( $vars['author_name'] ) && is_string( $vars['author_name'] ) && '' !== $vars['author_name'] ) {
			// As WP_Query (:2456): a hierarchical value counts by its last segment.
			$slug  = sanitize_title_for_query( basename( $vars['author_name'] ) );
			$found = '' !== $slug ? get_user_by( 'slug', $slug ) : false;

			if ( $found instanceof WP_User ) {
				$users[ (int) $found->ID ] = $found;
			}
		}

		$hidden = false;

		foreach ( $users as $id => $user ) {
			if ( ! jpkcom_harden_trim_author_archive_public( $user, $settings ) && ! jpkcom_harden_trim_can_preview_author( $id ) ) {
				$hidden = true;
				break;
			}
		}

		if ( ! $hidden ) {
			return;
		}

		jpkcom_harden_trim_force_404( $wp_query );
		status_header( 404 );
		nocache_headers();
	}

}
