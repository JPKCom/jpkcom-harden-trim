<?php
/**
 * Author protection: SEO plugin integrations
 *
 * Part 1: hidden authors leave the Rank Math and Yoast author sitemaps.
 * (The core provider is handled in features-authors.php; The SEO Framework
 * has no author sitemap of its own and uses core's.) Yoast's public REST
 * route `yoast/v1/get_head` and Rank Math's headless route
 * `rankmath/v1/getHead` answer a hidden author's archive URL as they answer
 * a nonexistent URL, and Yoast's `yoast_head` / `yoast_head_json` fields of
 * a hidden user in the REST users route are Yoast's null.
 *
 * Part 2: while the byline rewrite is on, Rank Math, Yoast SEO and The SEO
 * Framework show a mapped author's placeholder instead. All three read
 * `$post->post_author` directly and build schema and meta from the real
 * user, so the core author filters do not reach them. Every callback returns
 * its input unchanged unless the byline rewrite applies and the post's stored
 * author is mapped.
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
			add_filter( 'rank_math/sitemap/index/entry', 'jpkcom_harden_trim_filter_rank_math_index_entry', 10, 2 );
			// Rank Math's opt-in headless head route runs wp() for any URL without running template_redirect
			// (block_author_enum adds the same filter, so it is added once).
			if ( false === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_rank_math_head_gate' ) ) {
				add_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_rank_math_head_gate', 10, 4 );
			}
		}

		if ( class_exists( class: '\WPSEO_Options' ) ) {
			add_filter( 'wpseo_sitemap_exclude_author', 'jpkcom_harden_trim_filter_yoast_exclude_author' );
			add_filter( 'wpseo_sitemap_entry', 'jpkcom_harden_trim_filter_sitemap_entry', 10, 3 );
			// Yoast's public head route answers for any URL without running template_redirect.
			add_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_yoast_head_gate', 10, 4 );
			// Its REST fields yoast_head and yoast_head_json on users carry the author archive's head.
			add_filter( 'rest_prepare_user', 'jpkcom_harden_trim_yoast_user_head', 10, 3 );
		}

		if ( true === ( $settings['byline_placeholders'] ?? false ) ) {
			jpkcom_harden_trim_register_authors_seo_byline();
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
		if ( ! is_array( $args ) ) {
			return $args;
		}

		// Rank Math lists authors without posts when it does not ask for published posts (class-author.php:216, :269).
		$hidden = jpkcom_harden_trim_hidden_author_ids( false, ! empty( $args['has_published_posts'] ) );

		if ( array() !== $hidden ) {
			$args['exclude'] = array_values( array_unique( array_merge( jpkcom_harden_trim_id_list( $args['exclude'] ?? array() ), $hidden ) ) );
		}

		return $args;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_rank_math_index_entry' ) ) {

	/**
	 * `rank_math/sitemap/index/entry`: leave author sitemaps without a public author out of the index.
	 *
	 * Rank Math builds the index from its own SQL (class-author.php:
	 * get_index_users()), which `rank_math/sitemap/author/query` does not
	 * reach, so the index listed author sitemaps that are empty. A page is
	 * dropped when all public authors fit on the pages before it; when they
	 * fit on one page, the first one is listed under its unnumbered URL, to
	 * which Rank Math redirects the numbered one. Rank Math caches the index.
	 *
	 * @since 1.4.2
	 *
	 * @param mixed $item Index entry (`loc`, `lastmod`).
	 * @param mixed $type Sitemap type; only `author` is looked at.
	 * @return mixed The entry, or false.
	 */
	function jpkcom_harden_trim_filter_rank_math_index_entry( mixed $item, mixed $type = '' ): mixed {
		if ( 'author' !== $type || ! is_array( $item ) || ! is_string( $item['loc'] ?? null ) ) {
			return $item;
		}

		$listed = jpkcom_harden_trim_rank_math_author_count();

		if ( null === $listed ) {
			return $item;
		}

		if ( 0 === $listed ) {
			return false;
		}

		// No number: the only page, and it has an author.
		if ( 1 !== preg_match( '/-sitemap([1-9][0-9]*)\.xml$/', $item['loc'], $match ) || ! is_callable( array( '\RankMath\Helper', 'get_settings' ) ) ) {
			return $item;
		}

		$per_page = max( 1, absint( \RankMath\Helper::get_settings( 'sitemap.items_per_page', 100 ) ) );

		if ( ( (int) $match[1] - 1 ) * $per_page >= $listed ) {
			return false;
		}

		if ( $listed <= $per_page ) {
			$item['loc'] = (string) preg_replace( '/1\.xml$/', '.xml', $item['loc'] );
		}

		return $item;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_author_count' ) ) {

	/**
	 * How many authors Rank Math's author sitemap lists, once per request and blog.
	 *
	 * Runs the query of the sitemap itself through its own filter
	 * (class-author.php: get_users()), so the exclusions of Rank Math and of
	 * other plugins count too.
	 *
	 * @since 1.4.2
	 *
	 * @param bool $reset Only drop the memo.
	 * @return int|null Null while no author is hidden: Rank Math's own index is right then.
	 */
	function jpkcom_harden_trim_rank_math_author_count( bool $reset = false ): ?int {
		static $memo = array();

		if ( $reset ) {
			$memo = array();

			return null;
		}

		$blog = function_exists( function: 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;

		if ( ! array_key_exists( $blog, $memo ) ) {
			$args = apply_filters(
				'rank_math/sitemap/author/query', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Rank Math's hook, run as its sitemap runs it.
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query' => array(
						'relation' => 'OR',
						array(
							'key'     => 'rank_math_robots',
							'value'   => 'noindex',
							'compare' => 'NOT LIKE',
						),
						array(
							'key'     => 'rank_math_robots',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
			$args = is_array( $args ) ? $args : array();

			$memo[ $blog ] = array() === jpkcom_harden_trim_hidden_author_ids( false, ! empty( $args['has_published_posts'] ) )
				? null
				: count( (array) get_users( array_merge( $args, array( 'fields' => 'ids' ) ) ) );
		}

		return $memo[ $blog ];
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

		return jpkcom_harden_trim_author_public_for( (int) $object->ID ) ? $url : false;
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

		return array_values(
			array_filter(
				$users,
				static fn( $user ): bool => jpkcom_harden_trim_author_public_for( (int) ( is_object( $user ) ? ( $user->ID ?? 0 ) : $user ) )
			)
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_url_author' ) ) {

	/**
	 * The user whose author archive Yoast's head route would answer for a URL, or 0.
	 *
	 * Normalised as Yoast does before its lookup: Indexables_Head_Route::get_head()
	 * runs esc_url_raw( utf8_uri_encode() ) (src/routes/indexables-head-route.php:84),
	 * Meta_Surface::for_url() requires the host of site_url() and looks up
	 * `<site scheme>://<host><path>`, without query and fragment
	 * (src/surfaces/meta-surface.php:310-329), by exact permalink in the
	 * indexable repository (src/repositories/indexable-repository.php:181-188).
	 * The same repository is asked here, so the answer is Yoast's own
	 * resolution; only a `user` indexable counts.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $url The route's `url` parameter.
	 * @return int User ID, or 0 (no author archive, or Yoast's container is unavailable).
	 */
	function jpkcom_harden_trim_yoast_url_author( mixed $url ): int {
		if ( ! is_string( $url ) || '' === $url || ! function_exists( function: 'YoastSEO' ) ) {
			return 0;
		}

		$url   = esc_url_raw( utf8_uri_encode( $url ) );
		$parts = wp_parse_url( $url );
		$site  = wp_parse_url( site_url() );

		if ( ! is_array( $parts ) || ! is_array( $site ) || ! isset( $parts['host'], $parts['path'], $site['host'], $site['scheme'] ) || $parts['host'] !== $site['host'] ) {
			return 0;
		}

		try {
			$yoast     = YoastSEO();
			$indexable = is_object( $yoast ) && isset( $yoast->classes ) ? $yoast->classes->get( 'Yoast\WP\SEO\Repositories\Indexable_Repository' )->find_by_permalink( $site['scheme'] . '://' . $parts['host'] . $parts['path'] ) : null;
		} catch ( Throwable ) {
			return 0;
		}

		if ( ! is_object( $indexable ) || 'user' !== ( $indexable->object_type ?? '' ) ) {
			return 0;
		}

		return max( 0, (int) ( $indexable->object_id ?? 0 ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_head_gate' ) ) {

	/**
	 * `rest_dispatch_request` (4 args): Yoast's head route answers a hidden author like a nonexistent URL.
	 *
	 * `GET /wp-json/yoast/v1/get_head?url=` is public (`permission_callback`
	 * `__return_true`) and builds the head of any URL of the site without
	 * running `template_redirect`, so the archive gate never sees it: for a
	 * hidden author it named the display name, canonical and Person. For an
	 * author archive the archive gate would 404 (the same decision:
	 * jpkcom_harden_trim_author_archive_public(), unless the visitor may
	 * preview it), the result is Yoast's own answer for an unknown URL:
	 * Indexable_Head_Action::for_404() wrapped as the route does,
	 * `new WP_REST_Response( $data, $data->status )`
	 * (src/routes/indexables-head-route.php:87; both services are public in Yoast's
	 * compiled container, src/generated/container.php:84, :487). This filter runs after
	 * routing, validation and the permission check
	 * (class-wp-rest-server.php:1489), so the matched route and with it the
	 * response headers stay those of the route. Anything else, an earlier
	 * result, or a Yoast container that cannot answer, returns `$result`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $result  Null, or an earlier dispatch result.
	 * @param mixed $request The request.
	 * @param mixed $route   The matched route.
	 * @param mixed $handler The route handler (unused).
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_head_gate( mixed $result, mixed $request = null, mixed $route = '', mixed $handler = array() ): mixed {
		if ( null !== $result || ! $request instanceof WP_REST_Request || ! is_string( $route ) || '/yoast/v1/get_head' !== strtolower( $route ) ) {
			return $result;
		}

		$user_id = jpkcom_harden_trim_yoast_url_author( $request->get_param( 'url' ) );
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user instanceof WP_User || jpkcom_harden_trim_author_archive_public( $user, jpkcom_harden_trim_settings() ) || jpkcom_harden_trim_can_preview_author( $user_id ) ) {
			return $result;
		}

		try {
			$data = YoastSEO()->classes->get( 'Yoast\WP\SEO\Actions\Indexables\Indexable_Head_Action' )->for_404();
		} catch ( Throwable ) {
			return $result;
		}

		if ( ! is_object( $data ) || ! isset( $data->status ) ) {
			return $result;
		}

		return new WP_REST_Response( $data, (int) $data->status );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_user_head' ) ) {

	/**
	 * `rest_prepare_user` (3 args): Yoast's head fields of a hidden author are null, as for a user Yoast cannot answer.
	 *
	 * With its headless REST endpoints on (`enable_headless_rest_endpoints`,
	 * src/conditionals/headless-rest-endpoints-enabled-conditional.php:33-34;
	 * read in Yoast 28.8) Yoast registers `yoast_head` and `yoast_head_json`
	 * on `user` (src/routes/yoast-head-rest-field.php:111, :194-199): the head
	 * of the author archive, with "<name>, Author at <site>", the canonical
	 * archive URL and the Person/ProfilePage graph. Yoast offers no filter for
	 * the fields, so they are answered here, after core added them
	 * (class-wp-rest-users-controller.php:1132) and narrowed them to the
	 * context (:1133); this filter is the last step (:1151). For a user whose
	 * archive the archive gate would 404 for this visitor (the same decision:
	 * jpkcom_harden_trim_author_archive_public(), unless the visitor may
	 * preview it) each of the two fields present becomes `null`, except for
	 * a visitor with `edit_posts`: that is the REST audience the byline
	 * rewrite leaves untouched (jpkcom_harden_trim_byline_applies()), and
	 * core's own `name`, `slug` and `link` of the same response
	 * (class-wp-rest-users-controller.php:1066, :1090, :1102) already give
	 * them the archive's author and URL. `null` is what Yoast
	 * itself answers when it has no head for a user (for_author() falls back
	 * to for_404(), and render_object() returns null for status 404:
	 * yoast-head-rest-field.php:158-162, :209-212; indexable-head-action.php:79-81,
	 * :150-153). A field the request did not ask for (`_fields`) is not added.
	 * This covers the item route, the collection and `_embed` of a post's
	 * author, all built by prepare_item_for_response(). Everything else of
	 * the response stays core's.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $response The response.
	 * @param mixed $user     The user it describes.
	 * @param mixed $request  The request (unused).
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_user_head( mixed $response, mixed $user = null, mixed $request = null ): mixed {
		if ( ! $response instanceof WP_REST_Response || ! $user instanceof WP_User ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) || ( ! array_key_exists( key: 'yoast_head', array: $data ) && ! array_key_exists( key: 'yoast_head_json', array: $data ) ) ) {
			return $response;
		}

		// Editors (edit_posts) are the REST audience the byline rewrite leaves untouched; core's own name,
		// slug and link of this response already give them the archive.
		if ( current_user_can( 'edit_posts' ) || jpkcom_harden_trim_author_archive_public( $user, jpkcom_harden_trim_settings() ) || jpkcom_harden_trim_can_preview_author( (int) $user->ID ) ) {
			return $response;
		}

		foreach ( array( 'yoast_head', 'yoast_head_json' ) as $field ) {
			if ( array_key_exists( key: $field, array: $data ) ) {
				$data[ $field ] = null;
			}
		}

		$response->set_data( $data );

		return $response;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_head_gate' ) ) {

	/**
	 * `rest_dispatch_request` (4 args): arm the author guards for Rank Math's headless head route.
	 *
	 * `GET /wp-json/rankmath/v1/getHead?url=` exists while Rank Math's
	 * "Headless CMS Support" is on (`general.headless_support`) and is public
	 * (includes/rest/class-headless.php:47, :57; read in Rank Math 1.0.284).
	 * Its callback sets `$_SERVER['REQUEST_URI']` to the URL's path, removes
	 * every `wp` and `parse_request` action and runs wp(), then fires `wp`
	 * (which builds the Paper) and `rank_math/head` (:101-135), but never
	 * `template_redirect`, so neither the archive gate nor `block_author_enum`
	 * saw it: for a hidden author, or for `author=N` passed to the route, the
	 * head named the display name and canonical. Unlike Yoast's route, it
	 * resolves the URL through core's own request parsing and main query, so
	 * the guards themselves are armed for that run instead of re-deriving the
	 * author: jpkcom_harden_trim_rank_math_head_404() runs them on
	 * `pre_handle_404` inside that wp(). That covers every spelling core
	 * parses, also an `author` or `author_name` argument of the REST request
	 * itself, which parse_request() reads from `$_GET` (class-wp.php:331).
	 * Added by the archive part and by `block_author_enum`, once.
	 * This filter runs after routing, validation and the permission check
	 * (class-wp-rest-server.php:1489); `$route` is the registered pattern,
	 * compared case-insensitively. An earlier result means the callback does
	 * not run, so nothing is armed. Always returns `$result`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $result  Null, or an earlier dispatch result.
	 * @param mixed $request The request (unused).
	 * @param mixed $route   The matched route.
	 * @param mixed $handler The route handler (unused).
	 * @return mixed
	 */
	function jpkcom_harden_trim_rank_math_head_gate( mixed $result, mixed $request = null, mixed $route = '', mixed $handler = array() ): mixed {
		if ( null !== $result || ! is_string( $route ) || '/rankmath/v1/gethead' !== strtolower( $route ) ) {
			return $result;
		}

		add_filter( 'pre_handle_404', 'jpkcom_harden_trim_rank_math_head_404', PHP_INT_MAX, 2 );
		// Disarmed right after the callback (class-wp-rest-server.php:1522), whether or not it ran wp().
		add_filter( 'rest_request_after_callbacks', 'jpkcom_harden_trim_rank_math_head_disarm', PHP_INT_MAX );

		return $result;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_head_404' ) ) {

	/**
	 * `pre_handle_404` (armed for one getHead request): run the author guards on the head's main query.
	 *
	 * Each guard runs only while it is registered on `template_redirect`
	 * for the front end: the archive gate
	 * (jpkcom_harden_trim_author_archive_gate()) and the enumeration guard
	 * (jpkcom_harden_trim_block_author_enum_head(), the route's variant of
	 * `block_author_enum`).
	 *
	 * WP::handle_404() applies the filter after the main query ran
	 * (class-wp.php:995) and bails on an issued 404 (:1000), so the gate's
	 * 404 stands and register_globals() and Rank Math's Paper see it:
	 * jpkcom_harden_trim_force_404() clears posts and queried object and
	 * rebuilds the Paper as Error_404, which is what Rank Math answers for a
	 * nonexistent author URL (a nonexistent `author_name` or `author` is
	 * gated alike, so hidden and nonexistent answer the same). Its status and no-cache
	 * headers are those core's own 404 sends; the REST server sets the
	 * response's 200 afterwards, as for any URL. One-shot: removes itself
	 * first. `$preempt` is returned unchanged.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $preempt  Whether an earlier callback short-circuits core's handling.
	 * @param mixed $wp_query The main query (the gate reads the globals).
	 * @return mixed
	 */
	function jpkcom_harden_trim_rank_math_head_404( mixed $preempt, mixed $wp_query = null ): mixed {
		remove_filter( 'pre_handle_404', 'jpkcom_harden_trim_rank_math_head_404', PHP_INT_MAX );

		// Each guard only while it is registered for the front end (it is what template_redirect would run).
		if ( false !== has_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate' ) ) {
			jpkcom_harden_trim_author_archive_gate();
		}

		if ( false !== has_action( 'template_redirect', 'jpkcom_harden_trim_block_author_enum' ) && function_exists( function: 'jpkcom_harden_trim_block_author_enum_head' ) ) {
			jpkcom_harden_trim_block_author_enum_head();
		}

		return $preempt;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_head_disarm' ) ) {

	/**
	 * `rest_request_after_callbacks` (armed with the gate): drop the one-shot `pre_handle_404` callback.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $response The response, unchanged.
	 * @return mixed
	 */
	function jpkcom_harden_trim_rank_math_head_disarm( mixed $response ): mixed {
		remove_filter( 'pre_handle_404', 'jpkcom_harden_trim_rank_math_head_404', PHP_INT_MAX );
		remove_filter( 'rest_request_after_callbacks', 'jpkcom_harden_trim_rank_math_head_disarm', PHP_INT_MAX );

		return $response;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_register_authors_seo_byline' ) ) {

	/**
	 * Register the byline hooks of the SEO plugins, each only while that plugin is present.
	 *
	 * Rank Math: `rank_math/json_ld` runs at 15, below a theme's own
	 * enrichment at 20 (class-jsonld.php:73, :149 call it as a filter).
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_register_authors_seo_byline(): void {
		if ( class_exists( class: '\RankMath\Helper' ) ) {
			add_filter( 'rank_math/json_ld', 'jpkcom_harden_trim_rank_math_json_ld', 15, 2 );
			add_filter( 'rank_math/opengraph/facebook/article_author', 'jpkcom_harden_trim_seo_blank_author' );
			add_filter( 'rank_math/opengraph/twitter/twitter_creator', 'jpkcom_harden_trim_seo_blank_author' );
			add_filter( 'rank_math/opengraph/slack_enhanced_data', 'jpkcom_harden_trim_rank_math_slack' );
			add_filter( 'rank_math/replacements', 'jpkcom_harden_trim_rank_math_replacements', 10, 2 );
		}

		if ( class_exists( class: '\WPSEO_Options' ) ) {
			add_filter( 'wpseo_schema_person_user_id', 'jpkcom_harden_trim_yoast_person_user_id' );
			add_filter( 'wpseo_schema_article', 'jpkcom_harden_trim_yoast_schema_author', 10, 2 );
			add_filter( 'wpseo_schema_webpage', 'jpkcom_harden_trim_yoast_schema_author', 10, 2 );
			add_filter( 'wpseo_meta_author', 'jpkcom_harden_trim_yoast_meta_author', 10, 2 );
			add_filter( 'wpseo_enhanced_slack_data', 'jpkcom_harden_trim_yoast_slack', 10, 2 );
			add_filter( 'wpseo_opengraph_author_facebook', 'jpkcom_harden_trim_seo_blank_author', 10, 2 );
			add_filter( 'wpseo_twitter_creator_account', 'jpkcom_harden_trim_seo_blank_author' );
			// Yoast reads the handles by user ID (indexable-post-type-presentation.php:237, :385), also in REST get_head where no global post exists.
			add_filter( 'get_the_author_twitter', 'jpkcom_harden_trim_seo_blank_author_meta', 10, 3 );
			add_filter( 'get_the_author_facebook', 'jpkcom_harden_trim_seo_blank_author_meta', 10, 3 );
			add_filter( 'wpseo_replacements', 'jpkcom_harden_trim_yoast_replacements', 10, 2 );
		}

		if ( function_exists( function: 'tsf' ) || class_exists( class: '\The_SEO_Framework\Load' ) ) {
			add_filter( 'the_seo_framework_schema_graph_data', 'jpkcom_harden_trim_tsf_graph', 10, 2 );
			add_filter( 'the_seo_framework_meta_render_data', 'jpkcom_harden_trim_tsf_render_data' );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_seo_mapped' ) ) {

	/**
	 * The mapped author of a post: the real user and the placeholder shown instead.
	 *
	 * Reads the stored `post_author` of the given post object, or of the global
	 * post. Empty unless the byline rewrite applies, the author is mapped and
	 * the placeholder exists.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $post A post (any object with `post_author`), or null for the global post.
	 * @return array{real?:int, placeholder?:int, user?:WP_User} Empty when nothing is to be rewritten.
	 */
	function jpkcom_harden_trim_seo_mapped( mixed $post = null ): array {
		if ( ! is_object( $post ) || ! isset( $post->post_author ) ) {
			$post = $GLOBALS['post'] ?? null;
		}

		if ( ! is_object( $post ) || ! isset( $post->post_author ) ) {
			return array();
		}

		$real        = (int) $post->post_author;
		$placeholder = jpkcom_harden_trim_byline_target( $real );
		$user        = $placeholder > 0 ? get_userdata( $placeholder ) : false;

		if ( ! $user instanceof WP_User ) {
			return array();
		}

		return array(
			'real'        => $real,
			'placeholder' => $placeholder,
			'user'        => $user,
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_seo_presentation_post' ) ) {

	/**
	 * The post of a Yoast presentation (`context->post`, else `source`).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $presentation Yoast indexable presentation, or anything.
	 * @return object|null
	 */
	function jpkcom_harden_trim_seo_presentation_post( mixed $presentation ): ?object {
		if ( ! is_object( $presentation ) ) {
			return null;
		}

		$post = $presentation->context->post ?? null;

		if ( is_object( $post ) && isset( $post->post_author ) ) {
			return $post;
		}

		$post = $presentation->source ?? null;

		return is_object( $post ) && isset( $post->post_author ) ? $post : null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_seo_blank_author' ) ) {

	/**
	 * Empty the author's social profile (`article:author`, `twitter:creator`) of a mapped author.
	 *
	 * Rank Math `rank_math/opengraph/facebook/article_author` and
	 * `…/twitter/twitter_creator` (class-opengraph.php:171-181: an empty value
	 * suppresses the tag), Yoast `wpseo_opengraph_author_facebook`
	 * (article-author-presenter.php:39) and `wpseo_twitter_creator_account`
	 * (indexable-post-type-presentation.php:392).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value        Tag value.
	 * @param mixed $presentation Yoast presentation, when the filter passes one.
	 * @return mixed
	 */
	function jpkcom_harden_trim_seo_blank_author( mixed $value, mixed $presentation = null ): mixed {
		return array() === jpkcom_harden_trim_seo_mapped( jpkcom_harden_trim_seo_presentation_post( $presentation ) ) ? $value : '';
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_seo_replace_written_by' ) ) {

	/**
	 * Replace the "Written by" value of a Slack data array with the placeholder's name.
	 *
	 * The label is translated by the SEO plugin, so the entry is found by its
	 * label in that plugin's text domain, by the English label, or by holding
	 * the real author's display name.
	 *
	 * @since 1.3.0
	 *
	 * @param array<mixed> $data   Label => value.
	 * @param array<mixed> $mapped The mapped author (see jpkcom_harden_trim_seo_mapped()).
	 * @param string       $domain Text domain of the SEO plugin.
	 * @return array<mixed>
	 */
	function jpkcom_harden_trim_seo_replace_written_by( array $data, array $mapped, string $domain ): array {
		$label = function_exists( function: 'translate' ) ? (string) translate( 'Written by', $domain ) : 'Written by';
		$real  = get_userdata( (int) $mapped['real'] );
		$name  = $real instanceof WP_User ? (string) $real->display_name : '';

		foreach ( $data as $key => $value ) {
			if ( is_string( $value ) && ( (string) $key === $label || 'Written by' === (string) $key || ( '' !== $name && $value === $name ) ) ) {
				$data[ $key ] = (string) $mapped['user']->display_name;
			}
		}

		return $data;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_slack' ) ) {

	/**
	 * `rank_math/opengraph/slack_enhanced_data`: the "Written by" value is the placeholder's name.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data Label => value (class-slack.php:98, :266).
	 * @return mixed
	 */
	function jpkcom_harden_trim_rank_math_slack( mixed $data ): mixed {
		$mapped = is_array( $data ) ? jpkcom_harden_trim_seo_mapped() : array();

		return array() === $mapped ? $data : jpkcom_harden_trim_seo_replace_written_by( $data, $mapped, 'seo-by-rank-math' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_replacements' ) ) {

	/**
	 * `rank_math/replacements`: `%name%` and `%post_author%` are the placeholder's name, `%userid%` its ID.
	 *
	 * Rank Math takes the user from `$args->post_author` (class-author-variables.php:93),
	 * so the mapping looks at the same object and falls back to the global post.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $replacements Variable => value (class-replacer.php:113).
	 * @param mixed $args         The post, term or taxonomy the variables come from.
	 * @return mixed
	 */
	function jpkcom_harden_trim_rank_math_replacements( mixed $replacements, mixed $args = null ): mixed {
		if ( ! is_array( $replacements ) || ( ! isset( $replacements['%name%'] ) && ! isset( $replacements['%post_author%'] ) && ! isset( $replacements['%userid%'] ) ) ) {
			return $replacements;
		}

		$mapped = jpkcom_harden_trim_seo_mapped( $args );

		if ( array() === $mapped ) {
			return $replacements;
		}

		foreach ( array( '%name%', '%post_author%' ) as $variable ) {
			if ( isset( $replacements[ $variable ] ) ) {
				$replacements[ $variable ] = (string) $mapped['user']->display_name;
			}
		}

		if ( isset( $replacements['%userid%'] ) ) {
			$replacements['%userid%'] = (string) $mapped['placeholder'];
		}

		return $replacements;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_json_ld' ) ) {

	/**
	 * `rank_math/json_ld` @15: the ProfilePage/Person entity and every author reference show the placeholder.
	 *
	 * The Author snippet (snippets/class-author.php:32-48) builds `ProfilePage`
	 * from `$jsonld->post->post_author`: `@id` and `url` from
	 * `get_author_posts_url()` (or the page URL + `#author` when archives are
	 * off), `name` from `get_the_author()`, `description`, `sameAs` and `image`
	 * from the real user's meta and avatar. The Article puts
	 * `author = { @id, name }` next to it (snippets/class-article.php:46-55) and
	 * stored schemas carry `author` too. Below the theme's enrichment at 20, so
	 * the theme still finds the Person by `get_author_posts_url( post_author )`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data   Entities by key.
	 * @param mixed $jsonld The JsonLD instance (unused: the global post decides).
	 * @return mixed
	 */
	function jpkcom_harden_trim_rank_math_json_ld( mixed $data, mixed $jsonld = null ): mixed {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		// Off singular views the ProfilePage is the queried author's own (a placeholder's archive): nothing of a real user in it (class-author.php:32).
		if ( function_exists( function: 'is_singular' ) && ! is_singular() ) {
			return $data;
		}

		$mapped = jpkcom_harden_trim_seo_mapped();

		if ( array() === $mapped ) {
			return $data;
		}

		$real_user = get_userdata( $mapped['real'] );
		$ph_url    = (string) get_author_posts_url( $mapped['placeholder'] );
		$ids       = array( $ph_url, (string) get_author_posts_url( $mapped['real'] ) );
		$names     = array( (string) $mapped['user']->display_name );

		if ( is_array( $data['ProfilePage'] ?? null ) && is_string( $data['ProfilePage']['@id'] ?? null ) ) {
			$ids[] = $data['ProfilePage']['@id'];
		}

		if ( $real_user instanceof WP_User ) {
			$names[] = (string) $real_user->display_name;
		}

		$avatar = function_exists( function: 'get_avatar_url' ) ? get_avatar_url( $mapped['placeholder'] ) : false;

		return jpkcom_harden_trim_rank_math_walk(
			$data,
			array(
				'ids'    => array_values( array_filter( array_unique( $ids ), static fn( string $id ): bool => '' !== $id ) ),
				'names'  => array_values( array_filter( array_unique( $names ), static fn( string $n ): bool => '' !== $n ) ),
				'url'    => $ph_url,
				'name'   => (string) $mapped['user']->display_name,
				'avatar' => is_string( $avatar ) ? $avatar : '',
			),
			false
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rank_math_walk' ) ) {

	/**
	 * Rewrite the author nodes of a Rank Math JSON-LD tree.
	 *
	 * A node is the author's when its `@id` is one of the author's ids, or when
	 * it sits under `author` / `ProfilePage` and carries the author's name.
	 * Such a node gets the placeholder's name, `@id` and `url`; the real user's
	 * `sameAs` and `description` go, and `image` becomes the placeholder's
	 * avatar (dropped when there is none).
	 *
	 * @since 1.3.0
	 *
	 * @param array<mixed>       $node      A node of the tree.
	 * @param array<string,mixed> $ctx      Author context: ids, names, url, name, avatar.
	 * @param bool               $in_author Whether the node is an author reference by position.
	 * @return array<mixed>
	 */
	function jpkcom_harden_trim_rank_math_walk( array $node, array $ctx, bool $in_author ): array {
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$node[ $key ] = jpkcom_harden_trim_rank_math_walk( $value, $ctx, 'author' === $key || 'ProfilePage' === $key || ( is_int( $key ) && $in_author ) );
			}
		}

		$id         = $node['@id'] ?? null;
		$id_match   = is_string( $id ) && in_array( $id, $ctx['ids'], true );
		$name_match = $in_author && is_string( $node['name'] ?? null ) && in_array( $node['name'], $ctx['names'], true );

		if ( ! $id_match && ! $name_match ) {
			return $node;
		}

		if ( $id_match && ! str_ends_with( haystack: (string) $id, needle: '#author' ) ) {
			$node['@id'] = $ctx['url'];
		}

		if ( isset( $node['name'] ) || $name_match ) {
			$node['name'] = $ctx['name'];
		}

		if ( is_string( $node['url'] ?? null ) && '' !== $node['url'] ) {
			$node['url'] = $ctx['url'];
		}

		unset( $node['sameAs'], $node['description'] );

		if ( array_key_exists( 'image', $node ) ) {
			if ( is_array( $node['image'] ) && '' !== $ctx['avatar'] ) {
				$node['image']['@id'] = $ctx['avatar'];
				$node['image']['url'] = $ctx['avatar'];

				if ( isset( $node['image']['caption'] ) ) {
					$node['image']['caption'] = $ctx['name'];
				}
			} else {
				unset( $node['image'] );
			}
		}

		return $node;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_person_user_id' ) ) {

	/**
	 * `wpseo_schema_person_user_id`: the Author piece of a mapped post shows the placeholder.
	 *
	 * Yoast's Author piece (generators/schema/author.php:50-87) and its site
	 * Person piece (person.php:77, `site_user_id`) share this one filter and
	 * pass no context. The site-representation Person is never rewritten
	 * (WebSite, publisher and `about` reference its real `@id`), so the swap
	 * happens for any mapped real ID except the site user (no global post is
	 * needed: REST `get_head` builds the graph from `context->post`). When the
	 * site Person is that user, Yoast's graph keeps the real user (documented leak).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user_id The user ID determined so far.
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_person_user_id( mixed $user_id ): mixed {
		if ( ! is_int( $user_id ) || $user_id <= 0 ) {
			return $user_id;
		}

		$placeholder = jpkcom_harden_trim_byline_target( $user_id );

		return $placeholder > 0 && jpkcom_harden_trim_yoast_site_user() !== $user_id ? $placeholder : $user_id;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_site_user' ) ) {

	/**
	 * The user the site represents as a Person in Yoast, or 0.
	 *
	 * Yoast keeps `company_or_person_user_id` after switching to Organization,
	 * so it counts only while `company_or_person` is `person`.
	 *
	 * @since 1.3.0
	 *
	 * @return int
	 */
	function jpkcom_harden_trim_yoast_site_user(): int {
		if ( ! method_exists( object_or_class: '\\WPSEO_Options', method: 'get' ) || 'person' !== \WPSEO_Options::get( 'company_or_person', '' ) ) {
			return 0;
		}

		return (int) \WPSEO_Options::get( 'company_or_person_user_id', 0 );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_seo_blank_author_meta' ) ) {

	/**
	 * `get_the_author_twitter` and `get_the_author_facebook`: no handle for a mapped user.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value    The handle.
	 * @param mixed $user_id  The user it belongs to.
	 * @param mixed $original The ID as passed to get_the_author_meta().
	 * @return mixed
	 */
	function jpkcom_harden_trim_seo_blank_author_meta( mixed $value, mixed $user_id = 0, mixed $original = false ): mixed {
		if ( ! is_string( $value ) || '' === $value || ! is_scalar( $user_id ) ) {
			return $value;
		}

		// Site-level handles (twitter:site, article:publisher, the site Person's sameAs) come from the site user: never blanked.
		if ( (int) $user_id === jpkcom_harden_trim_yoast_site_user() ) {
			return $value;
		}

		return jpkcom_harden_trim_byline_target( (int) $user_id ) > 0 ? '' : $value;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_replacements' ) ) {

	/**
	 * `wpseo_replacements`: `%%userid%%` is the placeholder's ID.
	 *
	 * Yoast reads the user from `$args->post_author` (class-wpseo-replace-vars.php:1131).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $replacements Variable => value (class-wpseo-replace-vars.php:176).
	 * @param mixed $args         The object the variables come from.
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_replacements( mixed $replacements, mixed $args = null ): mixed {
		if ( ! is_array( $replacements ) || ! isset( $replacements['%%userid%%'] ) ) {
			return $replacements;
		}

		$mapped = jpkcom_harden_trim_seo_mapped( $args );

		if ( array() !== $mapped ) {
			$replacements['%%userid%%'] = (string) $mapped['placeholder'];
		}

		return $replacements;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_schema_author' ) ) {

	/**
	 * `wpseo_schema_article` and `wpseo_schema_webpage`: the piece's `author` is the placeholder.
	 *
	 * Article puts `get_userdata( post_author )->display_name` into `author.name`
	 * and `get_user_schema_id( post_author )` into `author.@id`
	 * (generators/schema/article.php:42-49); WebPage adds `author.@id`
	 * (webpage.php:93-95). The id comes from
	 * `YoastSEO()->helpers->schema->id->get_user_schema_id()` (id-helper.php:21);
	 * when that is unavailable the `@id` stays and only the name changes.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $piece   The graph piece (array, or false when removed).
	 * @param mixed $context Yoast's Meta_Tags_Context.
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_schema_author( mixed $piece, mixed $context = null ): mixed {
		if ( ! is_array( $piece ) || ! is_array( $piece['author'] ?? null ) ) {
			return $piece;
		}

		$mapped = jpkcom_harden_trim_seo_mapped( is_object( $context ) ? ( $context->post ?? null ) : null );

		if ( array() === $mapped ) {
			return $piece;
		}

		if ( isset( $piece['author']['name'] ) ) {
			$piece['author']['name'] = (string) $mapped['user']->display_name;
		}

		if ( isset( $piece['author']['@id'] ) && function_exists( function: 'YoastSEO' ) ) {
			$helper = YoastSEO()->helpers->schema->id ?? null;

			if ( is_object( $helper ) && method_exists( object_or_class: $helper, method: 'get_user_schema_id' ) ) {
				$id = (string) $helper->get_user_schema_id( $mapped['placeholder'], $context );

				if ( '' !== $id ) {
					$piece['author']['@id'] = $id;
				}
			}
		}

		return $piece;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_meta_author' ) ) {

	/**
	 * `wpseo_meta_author`: the placeholder's name in `<meta name="author">`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $name         The display name (meta-author-presenter.php:57).
	 * @param mixed $presentation The indexable presentation.
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_meta_author( mixed $name, mixed $presentation = null ): mixed {
		if ( ! is_string( $name ) || '' === $name ) {
			return $name;
		}

		$mapped = jpkcom_harden_trim_seo_mapped( jpkcom_harden_trim_seo_presentation_post( $presentation ) );

		return array() === $mapped ? $name : (string) $mapped['user']->display_name;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_yoast_slack' ) ) {

	/**
	 * `wpseo_enhanced_slack_data`: the "Written by" value is the placeholder's name.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data         Label => value (enhanced-data-presenter.php:50, :64).
	 * @param mixed $presentation The indexable presentation.
	 * @return mixed
	 */
	function jpkcom_harden_trim_yoast_slack( mixed $data, mixed $presentation = null ): mixed {
		$mapped = is_array( $data ) ? jpkcom_harden_trim_seo_mapped( jpkcom_harden_trim_seo_presentation_post( $presentation ) ) : array();

		return array() === $mapped ? $data : jpkcom_harden_trim_seo_replace_written_by( $data, $mapped, 'wordpress-seo' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_tsf_graph' ) ) {

	/**
	 * `the_seo_framework_schema_graph_data`: the Author entity and its references are the placeholder's.
	 *
	 * TSF's Author entity has `@id` = front-page URL + `#/schema/Person/` +
	 * `wp_hash( "tsf+$author_id" )`, `name` = the user's display name, `sameAs`
	 * from its profile pages and a `description` (entities/author.class.php:79-122);
	 * `WebPage.author` references the `@id`. Every `@id` ending in the real
	 * author's hash gets the placeholder's hash with the prefix kept as TSF built it.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $graph Sequential list of entities (schema.class.php:143).
	 * @param mixed $args  Query arguments (unused: the global post decides).
	 * @return mixed
	 */
	function jpkcom_harden_trim_tsf_graph( mixed $graph, mixed $args = null ): mixed {
		if ( ! is_array( $graph ) || ! function_exists( function: 'wp_hash' ) ) {
			return $graph;
		}

		$mapped = jpkcom_harden_trim_seo_mapped();

		if ( array() === $mapped ) {
			return $graph;
		}

		return jpkcom_harden_trim_tsf_walk(
			$graph,
			'#/schema/Person/' . wp_hash( 'tsf+' . $mapped['real'] ),
			'#/schema/Person/' . wp_hash( 'tsf+' . $mapped['placeholder'] ),
			(string) $mapped['user']->display_name
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_tsf_walk' ) ) {

	/**
	 * Rewrite the author's `@id` suffix, name and profile data in a TSF graph.
	 *
	 * @since 1.3.0
	 *
	 * @param array<mixed> $node Graph or entity.
	 * @param string       $old  Suffix of the real author's `@id`.
	 * @param string       $new  Suffix of the placeholder's `@id`.
	 * @param string       $name The placeholder's display name.
	 * @return array<mixed>
	 */
	function jpkcom_harden_trim_tsf_walk( array $node, string $old, string $new, string $name ): array {
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$node[ $key ] = jpkcom_harden_trim_tsf_walk( $value, $old, $new, $name );
			}
		}

		if ( is_string( $node['@id'] ?? null ) && str_ends_with( haystack: $node['@id'], needle: $old ) ) {
			$node['@id'] = substr( string: $node['@id'], offset: 0, length: -strlen( string: $old ) ) . $new;

			if ( isset( $node['name'] ) ) {
				$node['name'] = $name;
			}

			unset( $node['sameAs'], $node['description'] );
		}

		return $node;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_tsf_render_data' ) ) {

	/**
	 * `the_seo_framework_meta_render_data`: no `article:author` or `twitter:creator` for a mapped author.
	 *
	 * The ids are the generators' (generator/facebook.class.php:56,
	 * generator/twitter.class.php:94); the filtered array is written back by TSF
	 * (head.class.php:182-188).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $tags_render_data Tag id => render data.
	 * @return mixed
	 */
	function jpkcom_harden_trim_tsf_render_data( mixed $tags_render_data ): mixed {
		if ( ! is_array( $tags_render_data ) || array() === jpkcom_harden_trim_seo_mapped() ) {
			return $tags_render_data;
		}

		unset( $tags_render_data['article:author'], $tags_render_data['twitter:creator'] );

		return $tags_render_data;
	}

}
