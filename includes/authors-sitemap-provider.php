<?php
/**
 * Author protection: sitemap provider of the placeholder archives
 *
 * Loaded on `init` by jpkcom_harden_trim_register_placeholder_sitemap(), and
 * only when core's WP_Sitemaps_Provider exists. Core's users sitemap leaves
 * out every mapped user and cannot list a placeholder (it owns no posts), so
 * the placeholders with an author page get a small provider of their own.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( class: 'WP_Sitemaps_Provider' ) && ! class_exists( class: 'jpkcom_harden_trim_placeholders_sitemap_provider' ) ) {

	/**
	 * Sitemap provider `jhtbylines`: placeholders with an author page and posts.
	 *
	 * A placeholder is listed when its archive is public (page flag on) and at
	 * least one user mapped to it on this site has published posts. `loc` is
	 * the placeholder's author URL. The list is built once per request.
	 *
	 * @since 1.3.0
	 */
	final class jpkcom_harden_trim_placeholders_sitemap_provider extends WP_Sitemaps_Provider { // phpcs:ignore Generic.Classes.OpeningBraceSameLine, PEAR.NamingConventions.ValidClassName -- function-style prefix, like the rest of the plugin.

		/**
		 * Placeholder IDs, sorted; null until built.
		 *
		 * @var list<int>|null
		 */
		private ?array $ids = null;

		/**
		 * Set the provider name and the object type.
		 *
		 * @since 1.3.0
		 */
		public function __construct() {
			$this->name        = 'jhtbylines';
			$this->object_type = 'user';
		}

		/**
		 * The URL list of one sitemap page.
		 *
		 * @since 1.3.0
		 *
		 * @param int    $page_num       Page of results.
		 * @param string $object_subtype Unused.
		 * @return array<int, array{loc: string}>
		 */
		public function get_url_list( $page_num, $object_subtype = '' ) {
			$per_page = max( 1, (int) wp_sitemaps_get_max_urls( $this->object_type ) );
			$page     = max( 1, (int) $page_num );
			$list     = array();

			foreach ( array_slice( $this->placeholder_ids(), ( $page - 1 ) * $per_page, $per_page ) as $id ) {
				$list[] = array( 'loc' => get_author_posts_url( $id ) );
			}

			return $list;
		}

		/**
		 * The number of sitemap pages.
		 *
		 * @since 1.3.0
		 *
		 * @param string $object_subtype Unused.
		 * @return int
		 */
		public function get_max_num_pages( $object_subtype = '' ) {
			return (int) ceil( count( $this->placeholder_ids() ) / max( 1, (int) wp_sitemaps_get_max_urls( $this->object_type ) ) );
		}

		/**
		 * The listed placeholders: one placeholder query, one query for the mapped users with posts.
		 *
		 * @since 1.3.0
		 *
		 * @return list<int>
		 */
		private function placeholder_ids(): array {
			global $wpdb;

			if ( null !== $this->ids ) {
				return $this->ids;
			}

			$this->ids = array();
			$settings  = jpkcom_harden_trim_settings();
			$public    = array();

			foreach ( jpkcom_harden_trim_placeholders() as $placeholder ) {
				if ( jpkcom_harden_trim_author_archive_public( $placeholder, $settings ) ) {
					$public[ (int) $placeholder->ID ] = true;
				}
			}

			if ( array() === $public ) {
				return $this->ids;
			}

			// The post types of core's users sitemap (class-wp-sitemaps-users.php:get_users_query_args()).
			$types = get_post_types( array( 'public' => true ) );

			unset( $types['attachment'], $types['page'] );

			$users = get_users(
				array(
					'fields'              => 'ids',
					'has_published_posts' => array_keys( $types ),
					'meta_key'            => $wpdb->get_blog_prefix() . 'jpkcom_harden_trim_byline', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_compare'        => 'EXISTS',
				)
			);

			$found = array();

			foreach ( (array) $users as $user_id ) {
				$target = jpkcom_harden_trim_byline_for( (int) $user_id );

				if ( $target > 0 && isset( $public[ $target ] ) ) {
					$found[ $target ] = $target;
				}
			}

			$ids = array_values( $found );

			sort( $ids );

			$this->ids = $ids;

			return $this->ids;
		}
	}

}
