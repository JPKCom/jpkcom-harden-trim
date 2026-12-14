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

		// Slug protection: the mode comes from the policy resolver (on multisite the main site decides), not from this site's setting.
		if ( function_exists( function: 'jpkcom_harden_trim_author_slug_policy' ) && 'protected' === jpkcom_harden_trim_author_slug_policy()['mode'] ) {
			add_filter( 'wp_pre_insert_user_data', 'jpkcom_harden_trim_enforce_slug_on_save', 10, 4 );
			add_filter( 'rest_request_before_callbacks', 'jpkcom_harden_trim_rest_slug_guard', 10, 3 );
			add_filter( 'user_search_columns', 'jpkcom_harden_trim_filter_user_search_columns', 10, 3 );
		}

		if ( 'restricted' === ( $settings['author_archives'] ?? 'core' ) || true === ( $settings['byline_placeholders'] ?? false ) ) {
			// Priority 0: before redirect_canonical() (10) would 301 ?author=N to the slug, and before the random redirect (100).
			add_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate', 0 );

			// Hidden authors leave links, lists and sitemaps (the archive itself is the gate above).
			add_filter( 'wp_sitemaps_users_query_args', 'jpkcom_harden_trim_filter_sitemap_users_args' );
			add_filter( 'the_author_posts_link', 'jpkcom_harden_trim_filter_author_posts_link', 10, 3 );
			add_filter( 'wp_list_authors_args', 'jpkcom_harden_trim_filter_list_authors_args', 10, 2 );

			foreach ( array( 'core/post-author', 'core/post-author-name', 'core/avatar' ) as $block_name ) {
				add_filter( 'render_block_' . $block_name, 'jpkcom_harden_trim_filter_author_block_link', 10, 3 );
			}

			if ( function_exists( function: 'jpkcom_harden_trim_register_authors_seo' ) ) {
				jpkcom_harden_trim_register_authors_seo( $settings );
			}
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

if ( ! function_exists( function: 'jpkcom_harden_trim_hidden_author_ids' ) ) {

	/**
	 * The users of this site with a hidden archive, for query-argument exclusions.
	 *
	 * Judged by jpkcom_harden_trim_author_archive_public() against the
	 * effective settings, never by preview rights: a sitemap or a list must
	 * not differ by viewer. Memoised per request, blog and scope. With
	 * `$published_only` only users that have published posts are looked at
	 * (the core users sitemap always requires them); otherwise every user of
	 * the site (Rank Math with authors without posts, `wp_list_authors()`
	 * with `hide_empty` false, Yoast without `noindex-author-noposts`).
	 *
	 * @since 1.3.0
	 *
	 * @param bool $reset          Only drop the memos and return an empty list (tests, code that changes users mid-request).
	 * @param bool $published_only Restrict to users with published posts.
	 * @return int[]
	 */
	function jpkcom_harden_trim_hidden_author_ids( bool $reset = false, bool $published_only = true ): array {
		static $memo = array();

		if ( $reset ) {
			$memo = array();
			jpkcom_harden_trim_author_public_for( 0, true );

			return array();
		}

		$blog = ( function_exists( function: 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0 ) . ( $published_only ? 'p' : 'a' );

		if ( isset( $memo[ $blog ] ) ) {
			return $memo[ $blog ];
		}

		$query = array( 'fields' => 'ids' );

		if ( $published_only ) {
			$query['has_published_posts'] = true;
		}

		$hidden = array();
		$ids    = array_map( 'intval', (array) get_users( $query ) );

		if ( array() !== $ids && function_exists( function: 'cache_users' ) ) {
			cache_users( $ids );
		}

		foreach ( $ids as $id ) {
			if ( ! jpkcom_harden_trim_author_public_for( $id ) ) {
				$hidden[] = $id;
			}
		}

		$memo[ $blog ] = $hidden;

		return $hidden;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_public_for' ) ) {

	/**
	 * Whether one user's archive is public, memoised per request and blog.
	 *
	 * For callbacks that see one user at a time: no site-wide query. A user
	 * that does not exist counts as public (nothing to hide).
	 *
	 * @since 1.3.0
	 *
	 * @param int  $user_id User ID.
	 * @param bool $reset   Only drop the memo (returns true).
	 * @return bool
	 */
	function jpkcom_harden_trim_author_public_for( int $user_id, bool $reset = false ): bool {
		static $memo = array();

		if ( $reset ) {
			$memo = array();

			return true;
		}

		$key = ( function_exists( function: 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0 ) . ':' . $user_id;

		if ( ! isset( $memo[ $key ] ) ) {
			$user          = $user_id > 0 ? get_userdata( $user_id ) : false;
			$memo[ $key ] = ! $user instanceof WP_User || jpkcom_harden_trim_author_archive_public( $user, jpkcom_harden_trim_settings() );
		}

		return $memo[ $key ];
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_id_list' ) ) {

	/**
	 * A user ID list given as array or comma/space separated string, as ints without 0.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value Array, string or empty.
	 * @return int[]
	 */
	function jpkcom_harden_trim_id_list( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		}

		$ids = array();

		foreach ( is_array( $value ) ? $value : array() as $part ) {
			if ( is_scalar( $part ) && (int) $part > 0 ) {
				$ids[ (int) $part ] = (int) $part;
			}
		}

		return array_values( $ids );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_sitemap_users_args' ) ) {

	/**
	 * `wp_sitemaps_users_query_args`: exclude hidden authors.
	 *
	 * Only `exclude` is touched. `include` and `exclude` exclude each other in
	 * WP_User_Query, and `include` is ANDed with `has_published_posts`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args Query args of the users sitemap provider.
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_sitemap_users_args( mixed $args ): mixed {
		if ( ! is_array( $args ) ) {
			return $args;
		}

		$hidden = jpkcom_harden_trim_hidden_author_ids();

		if ( array() !== $hidden ) {
			$args['exclude'] = array_values( array_unique( array_merge( jpkcom_harden_trim_id_list( $args['exclude'] ?? array() ), $hidden ) ) );
		}

		return $args;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_author_posts_link' ) ) {

	/**
	 * `the_author_posts_link`: the plain name for a hidden author.
	 *
	 * The link is built for the global `$authordata`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed  $link   HTML link.
	 * @param string $author Display name.
	 * @param string $title  Title text (unused).
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_author_posts_link( mixed $link, mixed $author = '', mixed $title = '' ): mixed {
		global $authordata;

		if ( ! is_object( $authordata ) || ! isset( $authordata->ID ) || jpkcom_harden_trim_author_public_for( (int) $authordata->ID ) ) {
			return $link;
		}

		return esc_html( (string) $author );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_block_author_id' ) ) {

	/**
	 * The user a core author block renders, as the block's own render function decides.
	 *
	 * `core/avatar` (a comment avatar is no author link: 0): `userId` attribute,
	 * else the post's author, else the `author` query var. `core/post-author`
	 * and `core/post-author-name`: the post's author, else the query var.
	 *
	 * @since 1.3.0
	 *
	 * @param string               $name       Block name.
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param object|null          $block      The WP_Block (its `context`).
	 * @return int 0 when there is none.
	 */
	function jpkcom_harden_trim_block_author_id( string $name, array $attributes, ?object $block ): int {
		$context = $block instanceof WP_Block || ( is_object( $block ) && isset( $block->context ) ) ? (array) $block->context : array();

		if ( 'core/avatar' === $name ) {
			if ( isset( $context['commentId'] ) ) {
				return 0;
			}

			if ( isset( $attributes['userId'] ) ) {
				return (int) $attributes['userId'];
			}
		}

		if ( isset( $context['postId'] ) ) {
			return (int) get_post_field( 'post_author', $context['postId'] );
		}

		return (int) get_query_var( 'author' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_author_block_link' ) ) {

	/**
	 * `render_block_core/post-author`, `…/post-author-name`, `…/avatar`: unwrap the author link.
	 *
	 * Core wraps the name or the avatar in an anchor to get_author_posts_url()
	 * (esc_url'd, so no `>` inside an attribute). Only an anchor whose `href`
	 * is that exact URL is removed; its content stays, and so does any other
	 * link (a bio's, say). WP_HTML_Tag_Processor cannot unwrap an element, so
	 * the known block markup is matched literally instead.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed                $content Rendered block.
	 * @param array<string, mixed> $parsed  Parsed block (`blockName`, `attrs`).
	 * @param object|null          $block   The WP_Block instance.
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_author_block_link( mixed $content, mixed $parsed = array(), mixed $block = null ): mixed {
		if ( ! is_string( $content ) || ! is_array( $parsed ) || false === stripos( $content, '<a ' ) ) {
			return $content;
		}

		$id = jpkcom_harden_trim_block_author_id(
			(string) ( $parsed['blockName'] ?? '' ),
			is_array( $parsed['attrs'] ?? null ) ? $parsed['attrs'] : array(),
			is_object( $block ) ? $block : null
		);

		if ( $id <= 0 || jpkcom_harden_trim_author_public_for( $id ) ) {
			return $content;
		}

		$urls = array( html_entity_decode( (string) get_author_posts_url( $id ), ENT_QUOTES ) );

		return (string) preg_replace_callback(
			'#(<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)</a>#is',
			static function ( array $m ) use ( $urls ): string {
				$href = jpkcom_harden_trim_tag_attribute( $m[1], 'href' );

				return null !== $href && in_array( html_entity_decode( $href, ENT_QUOTES ), $urls, true ) ? $m[2] : $m[0];
			},
			$content
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_tag_attribute' ) ) {

	/**
	 * The raw value of one attribute in an opening tag string, or null.
	 *
	 * Handles double, single and unquoted values in any position, and does
	 * not mistake `data-href` for `href`. The value is not entity-decoded.
	 *
	 * @since 1.3.0
	 *
	 * @param string $tag  Opening tag, for example `<a rel="x" href="/a">`.
	 * @param string $name Lower-case attribute name.
	 * @return string|null
	 */
	function jpkcom_harden_trim_tag_attribute( string $tag, string $name ): ?string {
		// Walk the attributes in order so a value that merely contains ` href=` is skipped.
		if ( ! preg_match_all( '#\s([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?#', substr( $tag, 2 ), $all, PREG_SET_ORDER ) ) {
			return null;
		}

		foreach ( $all as $attr ) {
			if ( strtolower( $attr[1] ) === $name ) {
				return (string) ( $attr[2] ?? '' ) . (string) ( $attr[3] ?? '' ) . (string) ( $attr[4] ?? '' );
			}
		}

		return null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_list_authors_args' ) ) {

	/**
	 * `wp_list_authors_args`: leave hidden authors out of the list.
	 *
	 * Adds to `exclude`; where the caller passed `include`, removes the hidden
	 * IDs from it instead (the two exclude each other in WP_User_Query). An
	 * include that ends up empty becomes `array( 0 )`, because an empty one
	 * would list everybody.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args Query args.
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_list_authors_args( mixed $args, mixed $parsed_args = array() ): mixed {
		if ( ! is_array( $args ) ) {
			return $args;
		}

		// hide_empty false lists users without posts too (author-template.php:533).
		$hide_empty = ! is_array( $parsed_args ) || ! array_key_exists( 'hide_empty', $parsed_args ) || (bool) $parsed_args['hide_empty'];
		$hidden     = jpkcom_harden_trim_hidden_author_ids( false, $hide_empty );

		if ( array() === $hidden ) {
			return $args;
		}

		$include = jpkcom_harden_trim_id_list( $args['include'] ?? array() );

		if ( array() !== $include ) {
			$args['include'] = array_values( array_diff( $include, $hidden ) );

			if ( array() === $args['include'] ) {
				$args['include'] = array( 0 );
			}

			return $args;
		}

		$args['exclude'] = array_values( array_unique( array_merge( jpkcom_harden_trim_id_list( $args['exclude'] ?? array() ), $hidden ) ) );

		return $args;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_reveals_login_text' ) ) {

	/**
	 * Whether a slug equals or contains a login (not yet a stored user).
	 *
	 * Same test as jpkcom_harden_trim_slug_reveals_login(), for a login that
	 * does not exist yet (a new user).
	 *
	 * @since 1.3.0
	 *
	 * @param string $slug  Candidate slug.
	 * @param string $login Login as given.
	 * @return bool
	 */
	function jpkcom_harden_trim_slug_reveals_login_text( string $slug, string $login ): bool {
		$own = sanitize_title( $login );

		return '' !== $own && ( $slug === $own || ( strlen( string: $own ) >= 3 && jpkcom_harden_trim_slug_contains_run( $slug, $own ) ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_enforce_slug_on_save' ) ) {

	/**
	 * `wp_pre_insert_user_data` callback: the backstop for every write path.
	 *
	 * Validates the raw `$userdata['user_nicename']` (`$data` already carries
	 * core's `-2` suffix). A save that does not change the slug is never
	 * touched. On an update a rule break (or core deriving the login because
	 * no slug was sent) puts the stored slug back. A new user keeps an
	 * explicit slug that passes the rules and otherwise gets a random one, or
	 * core's value when none could be drawn. Placeholders are skipped (their
	 * own path). Never returns empty data.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data     Row data about to be stored.
	 * @param mixed $update   Whether this is an update.
	 * @param mixed $user_id  The user ID, null for a new user.
	 * @param mixed $userdata The raw array passed to wp_insert_user().
	 * @return mixed `$data`, with `user_nicename` possibly replaced.
	 */
	function jpkcom_harden_trim_enforce_slug_on_save( mixed $data, mixed $update = false, mixed $user_id = null, mixed $userdata = array() ): mixed {
		if ( ! is_array( $data ) || array() === $data || ! function_exists( function: 'jpkcom_harden_trim_author_slug_policy' ) || 'protected' !== jpkcom_harden_trim_author_slug_policy()['mode'] ) {
			return $data;
		}

		$userdata = is_array( $userdata ) ? $userdata : array();
		$raw      = isset( $userdata['user_nicename'] ) && is_scalar( $userdata['user_nicename'] ) ? (string) $userdata['user_nicename'] : '';

		if ( $update ) {
			$id = (int) $user_id;

			if ( $id <= 0 || jpkcom_harden_trim_is_placeholder( $id ) ) {
				return $data;
			}

			$user = get_userdata( $id );

			if ( ! $user || '' === (string) $user->user_nicename ) {
				return $data;
			}

			$stored = (string) $user->user_nicename;

			// No slug sent: core derived one from the login, judged on its result.
			$candidate = '' !== $raw ? $raw : (string) ( $data['user_nicename'] ?? '' );

			if ( $candidate === $stored || null === jpkcom_harden_trim_slug_violation( $candidate, $user ) ) {
				return $data;
			}

			$data['user_nicename'] = $stored;

			return $data;
		}

		$login = (string) ( $data['user_login'] ?? $userdata['user_login'] ?? '' );

		if ( '' !== $raw && null === jpkcom_harden_trim_slug_violation( $raw, null ) && ! jpkcom_harden_trim_slug_reveals_login_text( $raw, $login ) ) {
			return $data;
		}

		$random = jpkcom_harden_trim_random_slug();

		if ( null !== $random ) {
			$data['user_nicename'] = $random;
		}

		return $data;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rest_slug_guard' ) ) {

	/**
	 * `rest_request_before_callbacks` callback: a clean answer for a bad slug.
	 *
	 * Acts on POST, PUT and PATCH of `/wp/v2/users`, `/wp/v2/users/<id>` and
	 * `/wp/v2/users/me` (matched case-insensitively, as core matches routes)
	 * that carry a `slug`. A slug equal to the stored one is no change. The
	 * target is the route ID, or the `id` parameter when one overrides it (the
	 * controller reads `$request['id']`); `me` is the current user. A
	 * placeholder target is left alone (own path). Core runs this filter before
	 * `permission_callback`, so the response is returned UNCHANGED unless the
	 * caller is authorised for the operation (create: `create_users`; update:
	 * logged in, an existing target, `edit_user` on it), which keeps the rule
	 * messages from becoming a login oracle. Then: multisite, super admins
	 * only (self-service is not offered); single site, the own slug needs
	 * self-service or `manage_options`, another user's slug or a new user's
	 * needs `manage_options`: otherwise 403 `rest_cannot_edit_slug`. A rule break is a 400
	 * `rest_invalid_param` naming the rule in `params.slug`. Everything else,
	 * including an earlier WP_Error, is returned unchanged.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $response Response or error so far.
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	function jpkcom_harden_trim_rest_slug_guard( mixed $response, mixed $handler = null, mixed $request = null ): mixed {
		if ( is_wp_error( $response ) || ! $request instanceof WP_REST_Request || ! in_array( needle: $request->get_method(), haystack: array( 'POST', 'PUT', 'PATCH' ), strict: true ) ) {
			return $response;
		}

		if ( 1 !== preg_match( '@^/wp/v2/users(?:/(\d+|me))?$@i', $request->get_route(), $match ) ) {
			return $response;
		}

		$slug = $request->get_param( 'slug' );

		if ( null === $slug || ! function_exists( function: 'jpkcom_harden_trim_author_slug_policy' ) ) {
			return $response;
		}

		$policy  = jpkcom_harden_trim_author_slug_policy();
		$current = (int) get_current_user_id();
		$target  = 0;
		$create  = ! isset( $match[1] );

		// Core applies this filter BEFORE permission_callback and a WP_Error here skips it,
		// so nothing below may answer a caller who is not authorised for the operation.
		if ( $create ) {
			if ( ! current_user_can( 'create_users' ) ) {
				return $response;
			}
		} else {
			if ( 'me' === strtolower( $match[1] ) ) {
				$target = $current;
			} else {
				$target = (int) $match[1];
				$param  = $request->get_param( 'id' );

				// The controller reads $request['id'], which a body or query value overrides.
				if ( null !== $param ) {
					if ( ! is_scalar( $param ) || ! ctype_digit( text: (string) $param ) ) {
						return $response;
					}

					$target = (int) $param;
				}
			}

			if ( $current <= 0 || $target <= 0 || ! get_userdata( $target ) || ! current_user_can( 'edit_user', $target ) ) {
				return $response;
			}

			if ( jpkcom_harden_trim_is_placeholder( $target ) ) {
				return $response;
			}
		}

		$user = $create ? null : get_userdata( $target );

		if ( null !== $user && is_string( $slug ) && $slug === (string) $user->user_nicename ) {
			return $response;
		}

		// Who may change a slug. Multisite: super admins only, self-service is not offered
		// (the slug is network-wide). Single site: the own slug with self-service or
		// manage_options; anyone else's (and a new user's) with manage_options.
		if ( is_multisite() ) {
			$allowed = is_super_admin( $current );
		} elseif ( ! $create && $target === $current ) {
			$allowed = true === $policy['self_service'] || current_user_can( 'manage_options' );
		} else {
			$allowed = current_user_can( 'manage_options' );
		}

		if ( ! $allowed ) {
			return new WP_Error(
				'rest_cannot_edit_slug',
				__( 'You are not allowed to change this author URL.', 'jpkcom-harden-trim' ),
				array( 'status' => 403 )
			);
		}

		$code = null;

		if ( ! is_string( $slug ) ) {
			$code = 'format';
		} else {
			$code = jpkcom_harden_trim_slug_violation( $slug, $user );

			if ( null === $code && null === $user && jpkcom_harden_trim_slug_reveals_login_text( $slug, (string) ( $request->get_param( 'username' ) ?? '' ) ) ) {
				$code = 'own_login';
			}
		}

		if ( null === $code ) {
			return $response;
		}

		$message = jpkcom_harden_trim_slug_rule_message_for( $code, $current );

		return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400, 'params' => array( 'slug' => $message ) ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_user_search_columns' ) ) {

	/**
	 * `user_search_columns` callback: close the login search oracle.
	 *
	 * Without `list_users` the `user_login` column is replaced by `ID`, which
	 * cannot match a non-numeric term; the list never becomes empty (that
	 * would build `AND ()`). WP-CLI is trusted (the operator has shell access
	 * and the database anyway): under `WP_CLI` the columns stay as they are.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $columns Search columns.
	 * @param mixed $search  Search term.
	 * @param mixed $query   The user query.
	 * @return mixed
	 */
	function jpkcom_harden_trim_filter_user_search_columns( mixed $columns, mixed $search = '', mixed $query = null ): mixed {
		if ( ! is_array( $columns ) || ! in_array( needle: 'user_login', haystack: $columns, strict: true ) || ( defined( constant_name: 'WP_CLI' ) && WP_CLI ) || current_user_can( 'list_users' ) ) {
			return $columns;
		}

		$out = array();

		foreach ( $columns as $column ) {
			$column = 'user_login' === $column ? 'ID' : $column;

			if ( ! in_array( needle: $column, haystack: $out, strict: true ) ) {
				$out[] = $column;
			}
		}

		return $out;
	}

}
