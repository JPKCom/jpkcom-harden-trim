<?php
/**
 * Author protection: SEO plugin integrations
 *
 * Part 1 here: hidden authors leave the Rank Math and Yoast author sitemaps.
 * (The core provider is handled in features-authors.php; The SEO Framework
 * has no author sitemap of its own and uses core's.)
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_register_authors_seo' ) ) {

	/**
	 * Register the SEO plugin hooks, each only while that plugin's class exists.
	 *
	 * Called by the authors registrar while the gate is active.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $settings Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_register_authors_seo( array $settings ): void {
		if ( class_exists( class: '\RankMath\Helper' ) ) {
			add_filter( 'rank_math/sitemap/author/query', 'jpkcom_harden_trim_filter_rank_math_author_query' );
			add_filter( 'rank_math/sitemap/entry', 'jpkcom_harden_trim_filter_sitemap_entry', 10, 3 );
		}

		if ( class_exists( class: '\WPSEO_Options' ) ) {
			add_filter( 'wpseo_sitemap_exclude_author', 'jpkcom_harden_trim_filter_yoast_exclude_author' );
			add_filter( 'wpseo_sitemap_entry', 'jpkcom_harden_trim_filter_sitemap_entry', 10, 3 );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_rank_math_author_query' ) ) {

	/**
	 * `rank_math/sitemap/author/query`: exclude hidden authors.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args get_users() arguments of the Rank Math author sitemap.
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_rank_math_author_query( mixed $args ): mixed {
		return jpkcom_harden_trim_filter_sitemap_users_args( $args );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_sitemap_entry' ) ) {

	/**
	 * `rank_math/sitemap/entry` and `wpseo_sitemap_entry`: drop the entry of a hidden user.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $url    Sitemap entry.
	 * @param mixed $type   Entry type; only `user` is looked at.
	 * @param mixed $object The user.
	 * @return mixed The entry, or false.
	 */
	function jpkcom_harden_trim_filter_sitemap_entry( mixed $url, mixed $type = '', mixed $object = null ): mixed {
		if ( 'user' !== $type || ! is_object( $object ) || ! isset( $object->ID ) ) {
			return $url;
		}

		return in_array( (int) $object->ID, jpkcom_harden_trim_hidden_author_ids(), true ) ? false : $url;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_yoast_exclude_author' ) ) {

	/**
	 * `wpseo_sitemap_exclude_author`: remove hidden users from Yoast's author list.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $users WP_User objects (or IDs).
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_yoast_exclude_author( mixed $users ): mixed {
		if ( ! is_array( $users ) ) {
			return $users;
		}

		$hidden = jpkcom_harden_trim_hidden_author_ids();

		return array_values(
			array_filter(
				$users,
				static fn( $user ): bool => ! in_array( (int) ( is_object( $user ) ? ( $user->ID ?? 0 ) : $user ), $hidden, true )
			)
		);
	}

}
