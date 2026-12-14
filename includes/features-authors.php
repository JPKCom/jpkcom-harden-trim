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
	 * Core strips the value to `[0-9,-]` first (so `5 6` reads as `56`),
	 * URL-decodes it (class-wp-query.php:2413) and splits on commas and
	 * whitespace. Both the stripped reading and a URL-decoded,
	 * whitespace-split reading are evaluated here; the second is a
	 * deliberate superset, not core behaviour: it can only name more users,
	 * so the gate over-blocks rather than under-blocks.
	 *
	 * A constraint exists when a reading is non-empty and not `0`. Every
	 * part of a constraint must be a non-zero ID: an empty or zero part
	 * (`N,`, `N,0`, `0,N`, `N,-`, `,`) makes core drop the whole list or
	 * answer with every post, so it is reported as `invalid`. Negative IDs
	 * are reported by absolute value.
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

		$raw = (string) $value;

		foreach ( array( (string) preg_replace( '|[^0-9,-]|', '', $raw ), urldecode( $raw ) ) as $reading ) {
			if ( '' === trim( $reading ) || '0' === trim( $reading ) ) {
				continue;
			}

			$out['constraint'] = true;

			foreach ( (array) preg_split( '/[,\s]+/', $reading ) as $part ) {
				$id = abs( (int) $part );

				if ( 0 === $id ) {
					$out['invalid'] = true;
				} else {
					$out['ids'][ $id ] = $id;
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
	 * referenced user (absolute value of each ID) exists, is a member of this
	 * site and is public or previewable by the visitor. An empty or zero ID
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
			if ( ! $user instanceof WP_User || ! is_user_member_of_blog( (int) $user->ID ) || ! ( jpkcom_harden_trim_author_archive_public( $user, $settings ) || jpkcom_harden_trim_can_preview_author( (int) $user->ID ) ) ) {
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
