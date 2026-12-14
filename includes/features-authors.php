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

		$user = null;

		if ( $wp_query->is_author ) {
			$object = method_exists( $wp_query, 'get_queried_object' ) ? $wp_query->get_queried_object() : $wp_query->queried_object;
			$user   = $object instanceof WP_User ? $object : null;
		}

		if ( null === $user ) {
			$vars = is_object( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars ) ? $wp->query_vars : array();

			if ( isset( $vars['author'] ) && is_scalar( $vars['author'] ) && 1 === preg_match( '/^\d+$/', (string) $vars['author'] ) ) {
				$found = get_userdata( (int) $vars['author'] );
				$user  = $found instanceof WP_User ? $found : null;
			} elseif ( isset( $vars['author_name'] ) && is_string( $vars['author_name'] ) && '' !== $vars['author_name'] ) {
				// As WP_Query: a hierarchical value counts by its last segment.
				$slug  = sanitize_title( basename( $vars['author_name'] ) );
				$found = '' !== $slug ? get_user_by( 'slug', $slug ) : false;
				$user  = $found instanceof WP_User ? $found : null;
			}
		}

		if ( null === $user || jpkcom_harden_trim_author_archive_public( $user, jpkcom_harden_trim_settings() ) || jpkcom_harden_trim_can_preview_author( (int) $user->ID ) ) {
			return;
		}

		jpkcom_harden_trim_force_404( $wp_query );
		status_header( 404 );
		nocache_headers();
	}

}
