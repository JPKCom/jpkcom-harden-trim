<?php
/**
 * Author protection: archive visibility gate (part 1)
 *
 * Registered through jpkcom_harden_trim_register_features() by the group name
 * `authors`. Nothing is hooked with the default settings, nor while the
 * feature is paused because ActivityPub is found; on multisite only the three
 * slug callbacks, which decide lazily (the main site's policy), so a request
 * with every switch off reads neither the main site nor the ActivityPub cache.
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
	 * With every Authors key of this site off it returns before the
	 * ActivityPub pause is read (harmless defaults: no per-request cost). On
	 * multisite this site's own `author_slugs` does not count for that (the
	 * main site's policy decides), and the slug callbacks are added whatever
	 * this site's keys say,
	 * because the main site's policy governs them; they check the policy and
	 * the pause themselves (jpkcom_harden_trim_slug_protection_active()).
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $settings Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_register_authors_features( array $settings ): void {
		$gate  = 'restricted' === ( $settings['author_archives'] ?? 'core' ) || true === ( $settings['byline_placeholders'] ?? false );
		// On multisite this site's own author_slugs is not the policy (the main site decides, lazily
		// below), so it must not skip the early return and cost a pause read per request.
		$slugs = ! is_multisite() && 'protected' === ( $settings['author_slugs'] ?? 'core' );

		// Slug protection: on multisite the main site decides (the policy resolver). Resolving it here
		// would switch to the main site and read the ActivityPub cache on every request of every site,
		// also with every switch off, so the three callbacks are added and decide lazily
		// (jpkcom_harden_trim_slug_protection_active()): they fire only on user writes and user searches.
		if ( is_multisite() ) {
			jpkcom_harden_trim_add_slug_hooks();
		}

		// Every Authors key of this site is off: nothing else to register, and nothing is read.
		if ( ! $gate && ! $slugs ) {
			return;
		}

		if ( jpkcom_harden_trim_authors_paused() ) {
			return;
		}

		if ( $slugs ) {
			jpkcom_harden_trim_add_slug_hooks();
		}

		if ( $gate ) {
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

		if ( true === ( $settings['byline_placeholders'] ?? false ) ) {
			jpkcom_harden_trim_register_byline_hooks();
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_add_slug_hooks' ) ) {

	/**
	 * Add the three slug-protection callbacks (write backstop, REST guard, search columns).
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_add_slug_hooks(): void {
		add_filter( 'wp_pre_insert_user_data', 'jpkcom_harden_trim_enforce_slug_on_save', 10, 4 );
		add_filter( 'rest_request_before_callbacks', 'jpkcom_harden_trim_rest_slug_guard', 10, 3 );
		add_filter( 'user_search_columns', 'jpkcom_harden_trim_filter_user_search_columns', 10, 3 );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_protection_active' ) ) {

	/**
	 * Whether slug protection acts in this request: the policy's mode is `protected` and the section is not paused.
	 *
	 * The gate of the three slug callbacks, evaluated lazily inside them (the
	 * status reasons `main_site`, `network` and `activitypub` mirror it). The
	 * policy is memoised per request and site; the pause is read only when
	 * the mode is `protected`.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_slug_protection_active(): bool {
		return function_exists( function: 'jpkcom_harden_trim_author_slug_policy' ) && 'protected' === jpkcom_harden_trim_author_slug_policy()['mode'] && ! jpkcom_harden_trim_authors_paused();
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

		// A mapped author is shown as the placeholder (display-only rewrite), so the placeholder's archive decides.
		if ( ! is_object( $authordata ) || ! isset( $authordata->ID ) || jpkcom_harden_trim_author_public_for( jpkcom_harden_trim_byline_visible_id( (int) $authordata->ID ) ) ) {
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
	 * the known block markup is matched literally instead. A comment's avatar
	 * links the commenter's website instead, see
	 * jpkcom_harden_trim_byline_comment_avatar_link().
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

		if ( 'core/avatar' === ( $parsed['blockName'] ?? '' ) && is_object( $block ) && isset( $block->context['commentId'] ) ) {
			return jpkcom_harden_trim_byline_comment_avatar_link( $content, (int) $block->context['commentId'] );
		}

		$id = jpkcom_harden_trim_block_author_id(
			(string) ( $parsed['blockName'] ?? '' ),
			is_array( $parsed['attrs'] ?? null ) ? $parsed['attrs'] : array(),
			is_object( $block ) ? $block : null
		);

		if ( $id <= 0 ) {
			return $content;
		}

		// The block may carry the real ID (an avatar's userId); a mapped author is shown as the placeholder.
		$visible = jpkcom_harden_trim_byline_visible_id( $id );

		if ( jpkcom_harden_trim_author_public_for( $visible ) ) {
			return $content;
		}

		$urls = array(
			html_entity_decode( (string) get_author_posts_url( $id ), ENT_QUOTES ),
			html_entity_decode( (string) get_author_posts_url( $visible ), ENT_QUOTES ),
		);

		// A PCRE failure returns null: keep the block as rendered instead of blanking it.
		return preg_replace_callback(
			'#(<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)</a>#is',
			static function ( array $m ) use ( $urls ): string {
				$href = jpkcom_harden_trim_tag_attribute( $m[1], 'href' );

				return null !== $href && in_array( html_entity_decode( $href, ENT_QUOTES ), $urls, true ) ? $m[2] : $m[0];
			},
			$content
		) ?? $content;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_comment_avatar_link' ) ) {

	/**
	 * The avatar block of a comment: a mapped commenter links the placeholder's website.
	 *
	 * Core reads the stored `comment_author_url` property here
	 * (wp-includes/blocks/avatar.php), so `get_comment_author_url` and its
	 * rewrite (jpkcom_harden_trim_byline_comment_author_url()) do not run. The
	 * link gets the same URL as the commenter's name, or goes when the
	 * placeholder has none.
	 *
	 * @since 1.4.2
	 *
	 * @param string $content    Rendered block.
	 * @param int    $comment_id Comment ID.
	 * @return string
	 */
	function jpkcom_harden_trim_byline_comment_avatar_link( string $content, int $comment_id ): string {
		$comment = $comment_id > 0 ? get_comment( $comment_id ) : null;

		if ( ! is_object( $comment ) || jpkcom_harden_trim_byline_target( (int) ( $comment->user_id ?? 0 ) ) <= 0 ) {
			return $content;
		}

		$url = (string) jpkcom_harden_trim_byline_comment_author_url( '', $comment_id, $comment );

		// A PCRE failure returns null: rather no avatar than the real website.
		return preg_replace_callback(
			'#(<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)</a>#is',
			static function ( array $m ) use ( $url ): string {
				if ( ! in_array( 'wp-block-avatar__link', explode( ' ', (string) jpkcom_harden_trim_tag_attribute( $m[1], 'class' ) ), true ) ) {
					return $m[0];
				}

				if ( '' === $url ) {
					return $m[2];
				}

				$tag = preg_replace_callback( '#(\shref=)(?:"[^"]*"|\'[^\']*\')#i', static fn( array $h ): string => $h[1] . '"' . $url . '"', $m[1], 1, $done );

				return 1 === $done ? $tag . $m[2] . '</a>' : $m[2];
			},
			$content
		) ?? '';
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

		return jpkcom_harden_trim_list_args_without( $args, $hidden );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_list_args_without' ) ) {

	/**
	 * Take user IDs out of `wp_list_authors()` query args.
	 *
	 * Adds to `exclude`; where the caller passed `include`, removes the IDs
	 * from it instead (the two exclude each other in WP_User_Query). An
	 * include that ends up empty becomes `array( 0 )`, because an empty one
	 * would list everybody. Idempotent, so two callbacks may apply the same IDs.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $args Query args.
	 * @param int[]                $ids  IDs to leave out.
	 * @return array<string, mixed>
	 */
	function jpkcom_harden_trim_list_args_without( array $args, array $ids ): array {
		// An include that an earlier pass already emptied stays as it is (nobody is listed).
		if ( array( 0 ) === array_values( (array) ( $args['include'] ?? array() ) ) ) {
			return $args;
		}

		$include = jpkcom_harden_trim_id_list( $args['include'] ?? array() );

		if ( array() !== $include ) {
			$args['include'] = array_values( array_diff( $include, $ids ) );

			if ( array() === $args['include'] ) {
				$args['include'] = array( 0 );
			}

			return $args;
		}

		$args['exclude'] = array_values( array_unique( array_merge( jpkcom_harden_trim_id_list( $args['exclude'] ?? array() ), $ids ) ) );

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

if ( ! function_exists( function: 'jpkcom_harden_trim_can_edit_slug' ) ) {

	/**
	 * Whether the current user may change this user's author URL.
	 *
	 * The same authority rule as the REST guard
	 * (jpkcom_harden_trim_rest_slug_guard()). Multisite: super admins only
	 * (the slug is network-wide, self-service is not offered). Single site:
	 * the own slug needs self-service or `manage_options`, another user's slug
	 * needs `manage_options`; both need `edit_user` on the target.
	 *
	 * Loaded on every request (since 1.4.2): the save backstop needs it over XML-RPC.
	 *
	 * @since 1.3.0
	 *
	 * @param WP_User $user The profile's user.
	 * @return bool
	 */
	function jpkcom_harden_trim_can_edit_slug( WP_User $user ): bool {
		$current = (int) get_current_user_id();

		if ( $current <= 0 || (int) $user->ID <= 0 ) {
			return false;
		}

		if ( is_multisite() ) {
			return is_super_admin( $current );
		}

		if ( ! current_user_can( 'edit_user', (int) $user->ID ) ) {
			return false;
		}

		if ( (int) $user->ID === $current ) {
			return true === jpkcom_harden_trim_author_slug_policy()['self_service'] || current_user_can( 'manage_options' );
		}

		return current_user_can( 'manage_options' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_enforce_slug_on_save' ) ) {

	/**
	 * `wp_pre_insert_user_data` callback: the backstop for every write path.
	 *
	 * Validates the raw `$userdata['user_nicename']` (`$data` already carries
	 * core's `-2` suffix). A save that does not change the slug is never
	 * touched. On an update a rule break (or core deriving the login because
	 * no slug was sent) puts the stored slug back, and so does an XML-RPC
	 * profile edit by a user who may not change the slug (since 1.4.2). A new user keeps an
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
		if ( ! is_array( $data ) || array() === $data || ! jpkcom_harden_trim_slug_protection_active() ) {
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

			if ( $candidate === $stored ) {
				return $data;
			}

			// The profile screen and REST refuse a user who may not change the slug before they
			// save; `wp.editProfile` (XML-RPC) has no such check and saves straight away. Other
			// callers of wp_update_user() (WP-CLI, imports, plugins) stay free to set a good slug.
			$xmlrpc = defined( constant_name: 'XMLRPC_REQUEST' ) && (bool) constant( name: 'XMLRPC_REQUEST' );

			if ( null === jpkcom_harden_trim_slug_violation( $candidate, $user ) && ( ! $xmlrpc || jpkcom_harden_trim_can_edit_slug( $user ) ) ) {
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

		if ( null === $slug || ! jpkcom_harden_trim_slug_protection_active() ) {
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
		if ( ! is_array( $columns ) || ! in_array( needle: 'user_login', haystack: $columns, strict: true ) || ( defined( constant_name: 'WP_CLI' ) && WP_CLI ) || current_user_can( 'list_users' ) || ! jpkcom_harden_trim_slug_protection_active() ) {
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

// ---------------------------------------------------------------------------
// Byline rewrite (display only): a mapped author appears as the placeholder.
// ---------------------------------------------------------------------------

if ( ! function_exists( function: 'jpkcom_harden_trim_register_byline_hooks' ) ) {

	/**
	 * Register the byline rewrite hooks (while `byline_placeholders` is on).
	 *
	 * Argument lists verified against WordPress 7.2: the_post
	 * (class-wp-query.php:4936), get_the_author_{field} (author-template.php:200),
	 * the_author (:40), the_modified_author (:118), author_link (:420),
	 * author_feed_link (link-template.php:905), pre_get_avatar_data (:4528),
	 * the `post_author` display filter (post.php:3403), comment_class
	 * (comment-template.php:600), get_comment_author_url (:381), oembed_response_data (embed.php:629),
	 * get_usernumposts (user.php:645), wp_list_authors_args (:502).
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_register_byline_hooks(): void {
		add_action( 'the_post', 'jpkcom_harden_trim_byline_the_post', PHP_INT_MAX );

		// Core's legacy names (user_description, ...) resolve to the same properties.
		foreach ( array( 'display_name', 'user_nicename', 'user_url', 'description', 'first_name', 'last_name', 'nickname', 'ID', 'user_description', 'user_firstname', 'user_lastname' ) as $field ) {
			add_filter( 'get_the_author_' . $field, 'jpkcom_harden_trim_byline_author_field', 10, 3 );
		}

		add_filter( 'the_author', 'jpkcom_harden_trim_byline_the_author' );
		add_filter( 'author_link', 'jpkcom_harden_trim_byline_author_link', 10, 3 );
		add_filter( 'author_feed_link', 'jpkcom_harden_trim_byline_feed_link', 10, 2 );
		add_filter( 'post_author', 'jpkcom_harden_trim_byline_post_author', 10, 3 );
		add_filter( 'pre_get_avatar_data', 'jpkcom_harden_trim_byline_avatar', 90, 2 );
		add_filter( 'oembed_response_data', 'jpkcom_harden_trim_byline_oembed', 15, 2 );
		add_filter( 'get_usernumposts', 'jpkcom_harden_trim_byline_usernumposts', 10, 4 );
		add_filter( 'the_modified_author', 'jpkcom_harden_trim_byline_modified_author' );
		add_filter( 'comment_class', 'jpkcom_harden_trim_byline_comment_class', 10, 5 );
		add_filter( 'get_comment_author_url', 'jpkcom_harden_trim_byline_comment_author_url', 10, 3 );
		// After the hidden-author callback (10): both apply the same include/exclude rule.
		add_filter( 'wp_list_authors_args', 'jpkcom_harden_trim_byline_list_authors', 11, 2 );
		add_action( 'rest_api_init', 'jpkcom_harden_trim_byline_register_rest' );
		// The two core abilities exist from WordPress 7.2 on.
		add_action( 'wp_before_execute_ability', 'jpkcom_harden_trim_byline_ability_start' );
		add_filter( 'wp_ability_execute_result', 'jpkcom_harden_trim_byline_ability_result', 10, 2 );

		// A placeholder's archive lists its mapped users' posts; the list, counts and sitemap follow.
		add_action( 'pre_get_posts', 'jpkcom_harden_trim_placeholder_archive_query' );
		add_filter( 'pre_wp_list_authors_post_counts_query', 'jpkcom_harden_trim_placeholders_post_counts', 10, 2 );
		add_action( 'init', 'jpkcom_harden_trim_register_placeholder_sitemap' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_register_rest' ) ) {

	/**
	 * `rest_api_init`: hook the REST post responses and queries of every REST post type.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_byline_register_rest(): void {
		foreach ( (array) get_post_types( array( 'show_in_rest' => true ), 'names' ) as $type ) {
			add_filter( 'rest_prepare_' . $type, 'jpkcom_harden_trim_byline_rest_post', 10, 3 );
			add_filter( 'rest_' . $type . '_query', 'jpkcom_harden_trim_byline_rest_query', 10, 2 );
		}

		add_filter( 'rest_prepare_comment', 'jpkcom_harden_trim_byline_rest_comment', 10, 3 );
		add_filter( 'rest_user_query', 'jpkcom_harden_trim_byline_rest_user_query', 10, 2 );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_applies' ) ) {

	/**
	 * Whether the byline rewrite applies to this request.
	 *
	 * Front-end requests, feeds included, for every visitor (also an internal
	 * rest_do_request() during a page render); REST and `admin-ajax.php`
	 * requests unless the current user can `edit_posts` (the editor); never
	 * an admin screen, WP-CLI or cron. Not memoised: the current user
	 * may be settled only after the first call, and every check is a flag
	 * read. The filter has the final say.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_byline_applies(): bool {
		$rest = function_exists( function: 'wp_is_serving_rest_request' ) ? wp_is_serving_rest_request() : ( defined( constant_name: 'REST_REQUEST' ) && REST_REQUEST );

		if ( ( defined( constant_name: 'WP_CLI' ) && WP_CLI ) || ( function_exists( function: 'wp_doing_cron' ) && wp_doing_cron() ) ) {
			$applies = false;
		} elseif ( $rest || ( function_exists( function: 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
			// Everyone but the editors: a subscriber must not read real authors over REST or AJAX.
			$applies = ! current_user_can( 'edit_posts' );
		} else {
			// Front end, including an internal rest_do_request() during a page render, for any visitor.
			$applies = jpkcom_harden_trim_is_front_end();
		}

		/**
		 * Filters whether the byline rewrite applies to this request.
		 *
		 * @since 1.3.0
		 *
		 * @param bool $applies Decision of the plugin's rules.
		 */
		return (bool) apply_filters( 'jpkcom_harden_trim_byline_applies', $applies );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_target' ) ) {

	/**
	 * The placeholder a user is shown as in this request, or 0.
	 *
	 * @since 1.3.0
	 *
	 * @param int $user_id Real author.
	 * @return int
	 */
	function jpkcom_harden_trim_byline_target( int $user_id ): int {
		$placeholder = $user_id > 0 ? jpkcom_harden_trim_byline_for( $user_id ) : 0;

		return $placeholder > 0 && jpkcom_harden_trim_byline_applies() ? $placeholder : 0;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_visible_id' ) ) {

	/**
	 * The user ID visitors see for a user: the placeholder when mapped and the rewrite applies.
	 *
	 * @since 1.3.0
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	function jpkcom_harden_trim_byline_visible_id( int $user_id ): int {
		$placeholder = jpkcom_harden_trim_byline_target( $user_id );

		return $placeholder > 0 ? $placeholder : $user_id;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_mapped_ids' ) ) {

	/**
	 * The users of this site mapped to a placeholder (those whose mapping counts).
	 *
	 * @since 1.3.0
	 *
	 * @param bool $reset Only drop the memo.
	 * @return int[]
	 */
	function jpkcom_harden_trim_byline_mapped_ids( bool $reset = false ): array {
		global $wpdb;

		static $memo = array();

		if ( $reset ) {
			$memo = array();

			return array();
		}

		$blog = function_exists( function: 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;

		if ( ! isset( $memo[ $blog ] ) ) {
			$found = get_users(
				array(
					'blog_id'      => 0,
					'fields'       => 'ids',
					'meta_key'     => $wpdb->get_blog_prefix() . 'jpkcom_harden_trim_byline', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_compare' => 'EXISTS',
				)
			);

			$memo[ $blog ] = array_values( array_filter( array_map( 'intval', (array) $found ), static fn( int $id ): bool => jpkcom_harden_trim_byline_for( $id ) > 0 ) );
		}

		return $memo[ $blog ];
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_the_post' ) ) {

	/**
	 * `the_post`: swap the global `$authordata` for the placeholder.
	 *
	 * Runs last, after core set the author up (class-wp-query.php:4918).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $post The post.
	 * @return void
	 */
	function jpkcom_harden_trim_byline_the_post( mixed $post = null ): void {
		if ( ! is_object( $post ) || ! isset( $post->post_author ) ) {
			return;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $post->post_author );
		$user        = $placeholder > 0 ? get_userdata( $placeholder ) : false;

		if ( $user instanceof WP_User ) {
			$GLOBALS['authordata'] = $user;
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_author_field' ) ) {

	/**
	 * `get_the_author_{field}`: the placeholder's value for a mapped user.
	 *
	 * The field comes from the filter's name. Login and e-mail are not hooked.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value    Value of the field.
	 * @param mixed $user_id  User the value belongs to.
	 * @param mixed $original The ID as passed to get_the_author_meta().
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_author_field( mixed $value, mixed $user_id = 0, mixed $original = false ): mixed {
		$placeholder = is_scalar( $user_id ) ? jpkcom_harden_trim_byline_target( (int) $user_id ) : 0;
		$hook        = (string) current_filter();

		if ( $placeholder <= 0 || ! str_starts_with( haystack: $hook, needle: 'get_the_author_' ) ) {
			return $value;
		}

		$field = array(
			'user_description' => 'description',
			'user_firstname'   => 'first_name',
			'user_lastname'    => 'last_name',
		)[ substr( string: $hook, offset: strlen( string: 'get_the_author_' ) ) ] ?? substr( string: $hook, offset: strlen( string: 'get_the_author_' ) );
		$user  = get_userdata( $placeholder );

		if ( ! $user instanceof WP_User ) {
			return $value;
		}

		return 'ID' === $field ? (int) $user->ID : (string) ( $user->$field ?? '' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_the_author' ) ) {

	/**
	 * `the_author` (a display name): the placeholder's, mapped through `$authordata`.
	 *
	 * Classic themes print the author in `wp_head` before the loop
	 * (class-wp.php:679-681), where `$authordata` may be unset; a singular
	 * view then maps through the queried post's author.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $name Display name.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_the_author( mixed $name ): mixed {
		global $authordata;

		$real = 0;

		if ( is_object( $authordata ) && isset( $authordata->ID ) ) {
			$real = (int) $authordata->ID;
		} elseif ( function_exists( function: 'is_singular' ) && is_singular() ) {
			$queried = get_queried_object();
			$real    = is_object( $queried ) && isset( $queried->post_author ) ? (int) $queried->post_author : 0;
		}

		$placeholder = jpkcom_harden_trim_byline_target( $real );
		$user        = $placeholder > 0 ? get_userdata( $placeholder ) : false;

		return $user instanceof WP_User ? (string) $user->display_name : $name;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_author_link' ) ) {

	/**
	 * `author_link`: a mapped user's URL is the placeholder's.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $link            The URL.
	 * @param mixed $author_id       The author's ID.
	 * @param mixed $author_nicename The author's nicename.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_author_link( mixed $link, mixed $author_id = 0, mixed $author_nicename = '' ): mixed {
		static $busy = false;

		if ( $busy || ! is_scalar( $author_id ) ) {
			return $link;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $author_id );

		if ( $placeholder <= 0 ) {
			return $link;
		}

		$busy = true;

		try {
			$url = get_author_posts_url( $placeholder );
		} finally {
			$busy = false;
		}

		return is_string( $url ) && '' !== $url ? $url : $link;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_feed_link' ) ) {

	/**
	 * `author_feed_link`: under plain permalinks the link carries `author=<real ID>`.
	 *
	 * Core builds it without `author_link` (link-template.php:884-905); the
	 * pretty form goes through get_author_posts_url() and is mapped already.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $link The feed link.
	 * @param mixed $feed Feed type.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_feed_link( mixed $link, mixed $feed = '' ): mixed {
		if ( ! is_string( $link ) || 1 !== preg_match( '/[?&](?:amp;)?author=(\d+)(?:&|$)/', $link, $match ) ) {
			return $link;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $match[1] );

		return $placeholder > 0 ? get_author_feed_link( $placeholder, is_string( $feed ) ? $feed : '' ) : $link;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_post_author' ) ) {

	/**
	 * `post_author` (every context but raw, edit and db, as core's display branch, post.php:3337-3375): the placeholder's ID.
	 *
	 * Core's author blocks read the author through get_post_field()
	 * (post.php:3403, display context).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value   The stored author ID.
	 * @param mixed $post_id Post ID.
	 * @param mixed $context Sanitising context.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_post_author( mixed $value, mixed $post_id = 0, mixed $context = '' ): mixed {
		if ( in_array( $context, array( 'raw', 'edit', 'db' ), true ) || ! is_string( $context ) || ! is_scalar( $value ) ) {
			return $value;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $value );

		return $placeholder > 0 ? (string) $placeholder : $value;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_avatar' ) ) {

	/**
	 * `pre_get_avatar_data` @90: the placeholder's avatar URL for a mapped user.
	 *
	 * Takes a user ID, WP_User, WP_Post or WP_Comment; a preset `url` of a
	 * mapped user is replaced (it is the real person's). Below `local_avatars` @99.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args        Avatar arguments.
	 * @param mixed $id_or_email What the avatar is for.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_avatar( mixed $args, mixed $id_or_email = null ): mixed {
		if ( ! is_array( $args ) ) {
			return $args;
		}

		$real = 0;

		if ( $id_or_email instanceof WP_User ) {
			$real = (int) $id_or_email->ID;
		} elseif ( $id_or_email instanceof WP_Post ) {
			$real = (int) ( $id_or_email->post_author ?? 0 );
		} elseif ( is_object( $id_or_email ) && isset( $id_or_email->user_id ) ) {
			$real = (int) $id_or_email->user_id;
		} elseif ( is_int( $id_or_email ) || ( is_string( $id_or_email ) && ctype_digit( text: $id_or_email ) ) ) {
			$real = (int) $id_or_email;
		}

		$placeholder = jpkcom_harden_trim_byline_target( $real );

		if ( $placeholder <= 0 ) {
			return $args;
		}

		// A URL another plugin preset is the real person's avatar: always replaced.
		$call = $args;
		unset( $call['url'] );
		$data = get_avatar_data( $placeholder, $call );

		if ( is_array( $data ) && isset( $data['url'] ) ) {
			$args['url'] = $data['url'];

			if ( isset( $data['found_avatar'] ) ) {
				$args['found_avatar'] = $data['found_avatar'];
			}
		}

		return $args;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_oembed' ) ) {

	/**
	 * `oembed_response_data` @15: the placeholder as author.
	 *
	 * Before `oembed_author` @20, which still wins when it is on.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data oEmbed data.
	 * @param mixed $post The post.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_oembed( mixed $data, mixed $post = null ): mixed {
		if ( ! is_array( $data ) || ! is_object( $post ) || ! isset( $post->post_author ) ) {
			return $data;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $post->post_author );
		$user        = $placeholder > 0 ? get_userdata( $placeholder ) : false;

		if ( $user instanceof WP_User ) {
			$data['author_name'] = (string) $user->display_name;
			$data['author_url']  = get_author_posts_url( $placeholder );
		}

		return $data;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_edit_context' ) ) {

	/**
	 * Whether a REST request asks for the `edit` context.
	 *
	 * Core restricts that context to users who may edit, so it is never rewritten
	 * (this covers editors of custom post types without `edit_posts`).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $request The request.
	 * @return bool
	 */
	function jpkcom_harden_trim_byline_edit_context( mixed $request ): bool {
		return is_object( $request ) && method_exists( $request, 'get_param' ) && 'edit' === $request->get_param( 'context' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_rest_post' ) ) {

	/**
	 * `rest_prepare_{post_type}`: responses name the placeholder where the rewrite applies.
	 *
	 * `author` and the `author` link (class-wp-rest-posts-controller.php:2055,
	 * :2239). The embedded users route is the REST users controller's business.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $response The response.
	 * @param mixed $post     The post.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_rest_post( mixed $response, mixed $post = null, mixed $request = null ): mixed {
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! is_object( $post ) || ! isset( $post->post_author ) || jpkcom_harden_trim_byline_edit_context( $request ) ) {
			return $response;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $post->post_author );

		if ( $placeholder <= 0 ) {
			return $response;
		}

		$data = $response->get_data();

		if ( is_array( $data ) && isset( $data['author'] ) ) {
			$data['author'] = $placeholder;
			$response->set_data( $data );
		}

		$links = method_exists( $response, 'get_links' ) ? $response->get_links() : array();

		if ( isset( $links['author'] ) ) {
			$response->remove_link( 'author' );
			$response->add_link( 'author', rest_url( 'wp/v2/users/' . $placeholder ), array( 'embeddable' => true ) );
		}

		return $response;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_rest_query' ) ) {

	/**
	 * `rest_{post_type}_query`: `?author=<real ID>` finds nothing where the rewrite applies.
	 *
	 * Mapped real IDs leave `author__in` (nothing left: `post__in` = 0, no
	 * results) and `author__not_in`; a placeholder ID stands for itself and its
	 * mapped users in both (class-wp-rest-posts-controller.php:444).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args    WP_Query arguments.
	 * @param mixed $request The request.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_rest_query( mixed $args, mixed $request = null ): mixed {
		if ( ! is_array( $args ) || ( empty( $args['author__in'] ) && empty( $args['author__not_in'] ) ) || jpkcom_harden_trim_byline_edit_context( $request ) || ! jpkcom_harden_trim_byline_applies() ) {
			return $args;
		}

		// Posts shown as by a placeholder are stored under its mapped users: a placeholder stands for all of them.
		$expand = static function ( mixed $list ): array {
			$out = array();

			foreach ( (array) $list as $id ) {
				$id = is_scalar( $id ) ? (int) $id : 0;

				if ( $id > 0 && jpkcom_harden_trim_byline_for( $id ) > 0 ) {
					continue;
				}

				$out[ $id ] = $id;

				if ( $id > 0 && jpkcom_harden_trim_is_placeholder( $id ) ) {
					foreach ( jpkcom_harden_trim_byline_mapped_ids() as $mapped ) {
						if ( jpkcom_harden_trim_byline_for( $mapped ) === $id ) {
							$out[ $mapped ] = $mapped;
						}
					}
				}
			}

			return array_values( $out );
		};

		if ( ! empty( $args['author__in'] ) ) {
			$args['author__in'] = $expand( $args['author__in'] );

			if ( array() === $args['author__in'] ) {
				// Nothing is left to ask for: no results. author__in = 0 would match posts stored with author 0.
				unset( $args['author__in'] );
				$args['post__in'] = array( 0 );
			}
		}

		// Excluding a mapped real ID changes nothing; excluding a placeholder excludes its mapped users too.
		if ( ! empty( $args['author__not_in'] ) ) {
			$args['author__not_in'] = $expand( $args['author__not_in'] );
		}

		return $args;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_usernumposts' ) ) {

	/**
	 * `get_usernumposts`: the counts as visitors see them.
	 *
	 * A mapped real user has 0 posts (so `/wp/v2/users/<real>` answers like a
	 * user without posts); a placeholder counts its own posts plus its mapped
	 * users', which is what lets the REST users controller treat it as an
	 * author. wp_list_authors() does not use this filter: it counts by SQL.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $count       Post count (numeric string).
	 * @param mixed $user_id     User ID.
	 * @param mixed $post_type   Post type or types.
	 * @param mixed $public_only Whether only public posts count.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_usernumposts( mixed $count, mixed $user_id = 0, mixed $post_type = 'post', mixed $public_only = false ): mixed {
		static $summing = false;

		$id = is_scalar( $user_id ) ? (int) $user_id : 0;

		// The placeholder's own sum asks for the mapped users' real counts.
		if ( $summing || $id <= 0 || ! jpkcom_harden_trim_byline_applies() ) {
			return $count;
		}

		if ( jpkcom_harden_trim_byline_for( $id ) > 0 ) {
			return '0';
		}

		if ( ! jpkcom_harden_trim_is_placeholder( $id ) ) {
			return $count;
		}

		$sum     = is_numeric( $count ) ? (int) $count : 0;
		$summing = true;

		try {
			foreach ( jpkcom_harden_trim_byline_mapped_ids() as $mapped ) {
				if ( jpkcom_harden_trim_byline_for( $mapped ) === $id ) {
					$sum += (int) count_user_posts( $mapped, $post_type, (bool) $public_only );
				}
			}
		} finally {
			$summing = false;
		}

		return (string) $sum;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_modified_author' ) ) {

	/**
	 * `the_modified_author` (a display name): the placeholder's for a mapped last editor.
	 *
	 * The filter gets only the name (author-template.php:118), and the post it
	 * belongs to may not be the global one, so the name is matched against
	 * the mapped users' display names on this site.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $name Display name.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_modified_author( mixed $name ): mixed {
		if ( ! is_string( $name ) || '' === $name || ! jpkcom_harden_trim_byline_applies() ) {
			return $name;
		}

		foreach ( jpkcom_harden_trim_byline_mapped_ids() as $id ) {
			$user = get_userdata( $id );

			if ( $user instanceof WP_User && (string) $user->display_name === $name ) {
				$placeholder = get_userdata( jpkcom_harden_trim_byline_for( $id ) );

				return $placeholder instanceof WP_User ? (string) $placeholder->display_name : $name;
			}
		}

		return $name;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_comment_class' ) ) {

	/**
	 * `comment_class`: no `bypostauthor` and no `comment-author-<nicename>` for a mapped user.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $classes   Classes.
	 * @param mixed $css_class Added classes (unused).
	 * @param mixed $comment_id Comment ID (unused).
	 * @param mixed $comment   The comment.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_comment_class( mixed $classes, mixed $css_class = array(), mixed $comment_id = 0, mixed $comment = null, mixed $post = null ): mixed {
		if ( ! is_array( $classes ) || ! is_object( $comment ) || ! isset( $comment->user_id ) || jpkcom_harden_trim_byline_target( (int) $comment->user_id ) <= 0 ) {
			return $classes;
		}

		$user    = get_userdata( (int) $comment->user_id );
		$remove  = array( 'bypostauthor' );

		if ( $user instanceof WP_User ) {
			$remove[] = 'comment-author-' . sanitize_html_class( (string) $user->user_nicename, (string) $comment->user_id );
		}

		// Core's fallback when the nicename sanitises to nothing (comment-template.php:538).
		$remove[] = 'comment-author-' . (int) $comment->user_id;

		return array_values( array_diff( $classes, $remove ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_comment_author_url' ) ) {

	/**
	 * `get_comment_author_url`: a mapped commenter links the placeholder's website.
	 *
	 * Core copies the real `user_url` into `comment_author_url` at submission
	 * (comment.php:4201), and get_comment_author_link() links it. Mirrors the
	 * REST rewrite of `author_url` (jpkcom_harden_trim_byline_rest_comment()):
	 * the placeholder's `user_url`, escaped as core escapes the stored value
	 * (comment-template.php:368), or '' when it has none. The stored name
	 * stays (a documented leak).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $url        The comment author's URL.
	 * @param mixed $comment_id Comment ID (unused).
	 * @param mixed $comment    The comment.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_comment_author_url( mixed $url, mixed $comment_id = 0, mixed $comment = null ): mixed {
		if ( ! is_object( $comment ) || ! isset( $comment->user_id ) ) {
			return $url;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $comment->user_id );

		if ( $placeholder <= 0 ) {
			return $url;
		}

		$user = get_userdata( $placeholder );
		$link = $user instanceof WP_User ? (string) ( $user->user_url ?? '' ) : '';

		return '' === $link ? '' : esc_url( $link, array( 'http', 'https' ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_list_authors' ) ) {

	/**
	 * `wp_list_authors_args` @11: mapped users leave the list.
	 *
	 * Same include/exclude rule as the hidden-author callback (10).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args        Query args.
	 * @param mixed $parsed_args Parsed wp_list_authors() args (unused).
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_list_authors( mixed $args, mixed $parsed_args = array() ): mixed {
		if ( ! is_array( $args ) || ! jpkcom_harden_trim_byline_applies() ) {
			return $args;
		}

		$mapped = jpkcom_harden_trim_byline_mapped_ids();

		return array() === $mapped ? $args : jpkcom_harden_trim_list_args_without( $args, $mapped );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_rest_comment' ) ) {

	/**
	 * `rest_prepare_comment`: a mapped commenter's `author`, link, `author_url` and avatars are the placeholder's.
	 *
	 * Only `author_name` stays (the stored comment name, a documented leak).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $response The response.
	 * @param mixed $comment  The comment.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_rest_comment( mixed $response, mixed $comment = null, mixed $request = null ): mixed {
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! is_object( $comment ) || ! isset( $comment->user_id ) || jpkcom_harden_trim_byline_edit_context( $request ) ) {
			return $response;
		}

		$placeholder = jpkcom_harden_trim_byline_target( (int) $comment->user_id );

		if ( $placeholder <= 0 ) {
			return $response;
		}

		$data = $response->get_data();

		if ( is_array( $data ) ) {
			if ( isset( $data['author'] ) ) {
				$data['author'] = $placeholder;
			}

			if ( isset( $data['author_url'] ) ) {
				// Core copies the real user_url into comment_author_url at submission (comment.php:4201).
				$user                = get_userdata( $placeholder );
				$data['author_url'] = $user instanceof WP_User ? (string) ( $user->user_url ?? '' ) : '';
			}

			if ( isset( $data['author_avatar_urls'] ) ) {
				$data['author_avatar_urls'] = rest_get_avatar_urls( $placeholder );
			}

			$response->set_data( $data );
		}

		$links = method_exists( $response, 'get_links' ) ? $response->get_links() : array();

		if ( isset( $links['author'] ) ) {
			$response->remove_link( 'author' );
			$response->add_link( 'author', rest_url( 'wp/v2/users/' . $placeholder ), array( 'embeddable' => true ) );
		}

		return $response;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_rest_user_query' ) ) {

	/**
	 * `rest_user_query`: mapped real users are not listed over REST.
	 *
	 * Same include/exclude rule as the author list (class-wp-rest-users-controller.php:381).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $args    WP_User_Query arguments.
	 * @param mixed $request The request.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_rest_user_query( mixed $args, mixed $request = null ): mixed {
		if ( ! is_array( $args ) || ! jpkcom_harden_trim_byline_applies() ) {
			return $args;
		}

		$mapped = jpkcom_harden_trim_byline_mapped_ids();

		return array() === $mapped ? $args : jpkcom_harden_trim_list_args_without( $args, $mapped );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_ability_start' ) ) {

	/**
	 * `wp_before_execute_ability`: rewrite the two core abilities that name authors.
	 *
	 * `core/users-query` and `core/content-query` (WordPress 7.2) run
	 * WP_User_Query and WP_Query directly, so none of the `wp/v2` filters above
	 * fires. The query filters added here live for the one run only: core
	 * fires this action after the input and permission checks, so an early
	 * exit adds nothing, and it applies `wp_ability_execute_result`
	 * (jpkcom_harden_trim_byline_ability_result(), which removes them) after
	 * the callback in every case, also when it failed.
	 *
	 * @since 1.4.2
	 *
	 * @param mixed $name Ability name.
	 * @return void
	 */
	function jpkcom_harden_trim_byline_ability_start( mixed $name = '' ): void {
		if ( ! in_array( $name, array( 'core/users-query', 'core/content-query' ), true ) || ! jpkcom_harden_trim_byline_applies() ) {
			return;
		}

		// Looked up before the query filters are added: the lookup is a user query itself.
		if ( array() === jpkcom_harden_trim_byline_mapped_ids() ) {
			return;
		}

		jpkcom_harden_trim_byline_ability_posts( array() );

		if ( 'core/users-query' === $name ) {
			add_action( 'pre_get_users', 'jpkcom_harden_trim_byline_ability_users', PHP_INT_MAX );
		} else {
			add_action( 'pre_get_posts', 'jpkcom_harden_trim_byline_ability_content', PHP_INT_MAX );
			add_filter( 'the_posts', 'jpkcom_harden_trim_byline_ability_posts', PHP_INT_MAX );
			add_action( 'the_post', 'jpkcom_harden_trim_byline_ability_stop', 0 );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_ability_stop' ) ) {

	/**
	 * Remove the query filters of an ability run.
	 *
	 * Also a `the_post` callback: `core/content-query` sets a post up only
	 * after its own queries are done, and queries inside the rendered content
	 * are none of this rewrite's business.
	 *
	 * @since 1.4.2
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_byline_ability_stop(): void {
		remove_action( 'pre_get_users', 'jpkcom_harden_trim_byline_ability_users', PHP_INT_MAX );
		remove_action( 'pre_get_posts', 'jpkcom_harden_trim_byline_ability_content', PHP_INT_MAX );
		remove_filter( 'the_posts', 'jpkcom_harden_trim_byline_ability_posts', PHP_INT_MAX );
		remove_action( 'the_post', 'jpkcom_harden_trim_byline_ability_stop', 0 );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_ability_users' ) ) {

	/**
	 * `pre_get_users` during `core/users-query`: mapped real users are not found.
	 *
	 * Same include/exclude rule as over `wp/v2/users`; it also covers
	 * `where.ids` (`include`), `where.slugs` and the totals.
	 *
	 * @since 1.4.2
	 *
	 * @param mixed $query The WP_User_Query.
	 * @return void
	 */
	function jpkcom_harden_trim_byline_ability_users( mixed $query = null ): void {
		if ( is_object( $query ) && isset( $query->query_vars ) && is_array( $query->query_vars ) ) {
			$query->query_vars = jpkcom_harden_trim_list_args_without( $query->query_vars, jpkcom_harden_trim_byline_mapped_ids() );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_ability_content' ) ) {

	/**
	 * `pre_get_posts` during `core/content-query`: the author filter works on the author shown.
	 *
	 * The ability turns `where.author` (id or slug) into the `author` query
	 * var. As in jpkcom_harden_trim_byline_rest_query(), a mapped real ID finds
	 * nothing and a placeholder finds the posts of its mapped users.
	 *
	 * @since 1.4.2
	 *
	 * @param mixed $query The WP_Query.
	 * @return void
	 */
	function jpkcom_harden_trim_byline_ability_content( mixed $query = null ): void {
		$author = $query instanceof WP_Query ? (int) $query->get( 'author' ) : 0;

		if ( $author <= 0 ) {
			return;
		}

		$query->set( 'author', '' );

		foreach ( jpkcom_harden_trim_byline_rest_query( array( 'author__in' => array( $author ) ) ) as $key => $value ) {
			$query->set( $key, $value );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_ability_posts' ) ) {

	/**
	 * `the_posts` during `core/content-query`: remember the authors in list order.
	 *
	 * Needed for a request that asks for neither the post ID nor the author ID:
	 * its rows do not say whose post they are.
	 *
	 * @since 1.4.2
	 *
	 * @param mixed $posts The posts found (returned unchanged), or null to read the list.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_ability_posts( mixed $posts = null ): mixed {
		static $authors = array();

		if ( null === $posts ) {
			return $authors;
		}

		$authors = array();

		foreach ( is_array( $posts ) ? $posts : array() as $post ) {
			$authors[] = is_object( $post ) ? (int) ( $post->post_author ?? 0 ) : 0;
		}

		return $posts;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_byline_ability_result' ) ) {

	/**
	 * `wp_ability_execute_result`: end the rewrite and name the placeholder in the posts.
	 *
	 * Only the author keys a row already has are replaced. If a row's author
	 * cannot be told (posts the ability left out, and neither ID requested),
	 * its name and slug become null, which the ability's schema allows.
	 *
	 * @since 1.4.2
	 *
	 * @param mixed $result The ability's result, possibly a WP_Error.
	 * @param mixed $name   Ability name.
	 * @return mixed
	 */
	function jpkcom_harden_trim_byline_ability_result( mixed $result, mixed $name = '' ): mixed {
		if ( ! in_array( $name, array( 'core/users-query', 'core/content-query' ), true ) ) {
			return $result;
		}

		jpkcom_harden_trim_byline_ability_stop();

		$listed = jpkcom_harden_trim_byline_ability_posts();

		// A run inside the rendered content of another one must not leave its list to that one.
		jpkcom_harden_trim_byline_ability_posts( array() );

		if ( 'core/content-query' !== $name || ! is_array( $result ) || ! is_array( $result['items'] ?? null ) || ! jpkcom_harden_trim_byline_applies() || array() === jpkcom_harden_trim_byline_mapped_ids() ) {
			return $result;
		}

		$aligned = count( $listed ) === count( $result['items'] );

		foreach ( array_values( $result['items'] ) as $index => $item ) {
			if ( ! is_array( $item ) || ! is_array( $item['author'] ?? null ) ) {
				continue;
			}

			$author = $item['author'];

			if ( isset( $author['id'] ) ) {
				$real = (int) $author['id'];
			} elseif ( isset( $item['id'] ) ) {
				$post = get_post( (int) $item['id'] );
				$real = is_object( $post ) ? (int) $post->post_author : 0;
			} else {
				$real = $aligned ? $listed[ $index ] : 0;
			}

			$shown = jpkcom_harden_trim_byline_target( $real );
			$user  = $shown > 0 ? get_userdata( $shown ) : false;

			if ( $real > 0 && ! $user instanceof WP_User ) {
				continue;
			}

			$values = array(
				'id'   => $shown,
				'name' => $user instanceof WP_User ? (string) $user->display_name : null,
				'slug' => $user instanceof WP_User ? (string) $user->user_nicename : null,
			);

			// Without a known author there is no ID in the row either, so `id` is never set to 0.
			$result['items'][ $index ]['author'] = array_replace( $author, array_intersect_key( $values, $author ) );
		}

		return $result;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholder_archive_query' ) ) {

	/**
	 * `pre_get_posts`: a placeholder's archive lists the posts of its mapped users.
	 *
	 * Acts on the main query only, and on every main query whose author
	 * constraint names a placeholder with the page flag on (not just the
	 * archive template: `?author=<placeholder>&s=x` and the archive's feeds
	 * would otherwise reveal that the byline is not the stored author), while
	 * the byline rewrite applies. Without the page flag the archive gate
	 * (template_redirect @0) answers 404 first, so the query is left alone.
	 *
	 * Sets `author_name` to `''` (it would restrict the query to the
	 * placeholder's own posts, class-wp-query.php:2456-2461), `author` to the
	 * placeholder (core keeps it as the queried object, :4088-4093, and adds
	 * it to `author__in` itself, :2412-2420) and merges the IDs mapped to the
	 * placeholder on this site into `author__in`. A negative placeholder ID
	 * adds the mapped users to `author__not_in`.
	 *
	 * When nobody is mapped and the constraint names only placeholders, no
	 * result is forced with `post__in = array( 0 )`, never with
	 * `author__in = array( 0 )` (that would match posts stored with
	 * post_author 0). The archive then renders core's empty 200, because a
	 * placeholder is a member of the site (class-wp.php:1045).
	 *
	 * @since 1.3.0
	 *
	 * @param WP_Query $query The query.
	 * @return void
	 */
	function jpkcom_harden_trim_placeholder_archive_query( WP_Query $query ): void {
		if ( ! $query->is_main_query() || ! jpkcom_harden_trim_byline_applies() ) {
			return;
		}

		$raw = $query->get( 'author' );
		$raw = is_scalar( $raw ) ? preg_replace( '|[^0-9,-]|', '', (string) $raw ) : '';
		$raw = is_string( $raw ) ? $raw : '';
		$ids = array();

		foreach ( '' === $raw ? array() : preg_split( '/[,\s]+/', $raw ) as $part ) {
			$ids[] = (int) $part;
		}

		$name  = $query->get( 'author_name' );
		$named = 0;

		if ( is_string( $name ) && '' !== $name ) {
			// As WP_Query (:2447): a hierarchical value counts by its last segment.
			$slug = sanitize_title_for_query( basename( $name ) );
			$user = '' !== $slug ? get_user_by( 'slug', $slug ) : false;

			if ( $user instanceof WP_User && jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
				$named = (int) $user->ID;
			}
		}

		$positive = array();
		$negative = array();
		$real     = false;

		foreach ( $ids as $id ) {
			if ( 0 === $id ) {
				continue;
			}

			if ( $id > 0 && jpkcom_harden_trim_is_placeholder( $id ) ) {
				$positive[ $id ] = $id;
			} elseif ( $id < 0 && jpkcom_harden_trim_is_placeholder( -$id ) ) {
				$negative[ -$id ] = -$id;
			} elseif ( $id > 0 ) {
				$real = true;
			}
		}

		if ( $named > 0 ) {
			$positive[ $named ] = $named;
		}

		// Only a placeholder with its page flag on has an archive; without it the gate answers 404.
		$positive = array_filter( $positive, static fn( int $id ): bool => '1' === jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_placeholder_page' ) );

		if ( array() === $positive && array() === $negative ) {
			return;
		}

		$mapped_by = array();

		foreach ( jpkcom_harden_trim_byline_mapped_ids() as $user_id ) {
			$target = jpkcom_harden_trim_byline_for( $user_id );

			if ( $target > 0 ) {
				$mapped_by[ $target ][] = $user_id;
			}
		}

		if ( array() !== $positive ) {
			if ( $named > 0 && isset( $positive[ $named ] ) ) {
				// The queried object is found by `author` once `author_name` is gone.
				$query->set( 'author_name', '' );

				if ( '' === $raw ) {
					$query->set( 'author', (string) $named );
				} else {
					$query->set( 'author', $raw . ',' . $named );
				}
			}

			$mapped = array();

			foreach ( $positive as $id ) {
				$mapped = array_merge( $mapped, $mapped_by[ $id ] ?? array() );
			}

			$in = array_merge( array_map( 'intval', (array) $query->get( 'author__in' ) ), $mapped );
			$in = array_values( array_unique( $in ) );

			$query->set( 'author__in', $in );

			if ( array() === $in && ! $real && array() === $negative ) {
				// Nothing is mapped: no results, without matching posts stored with post_author 0.
				$query->set( 'post__in', array( 0 ) );
			}
		}

		if ( array() !== $negative ) {
			$out = array_map( 'intval', (array) $query->get( 'author__not_in' ) );

			foreach ( $negative as $id ) {
				$out = array_merge( $out, $mapped_by[ $id ] ?? array() );
			}

			$query->set( 'author__not_in', array_values( array_unique( $out ) ) );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholders_post_counts' ) ) {

	/**
	 * `pre_wp_list_authors_post_counts_query`: a placeholder with an author page counts its mapped users' posts.
	 *
	 * Core (author-template.php:514-531) skips authors with no posts when
	 * `hide_empty` is on, and a placeholder owns none, so it would never be
	 * listed. The filter replaces core's counting query, so the same query is
	 * run here (same SQL as core) unless an earlier callback supplied counts;
	 * then the sum of the mapped users' counts is added under each placeholder
	 * with the page flag. Mapped users stay in the counts (the list callbacks
	 * remove them from the list). Returns the input untouched when the byline
	 * does not apply, no placeholder has an author page or nobody is mapped.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $counts      Counts keyed by author ID, or false.
	 * @param mixed $parsed_args Parsed wp_list_authors() args (unused).
	 * @return mixed
	 */
	function jpkcom_harden_trim_placeholders_post_counts( mixed $counts, mixed $parsed_args = array() ): mixed {
		global $wpdb;

		if ( ! jpkcom_harden_trim_byline_applies() ) {
			return $counts;
		}

		$mapped = jpkcom_harden_trim_byline_mapped_ids();

		if ( array() === $mapped ) {
			return $counts;
		}

		$targets = array();

		foreach ( $mapped as $user_id ) {
			$target = jpkcom_harden_trim_byline_for( $user_id );

			if ( $target > 0 && '1' === jpkcom_harden_trim_get_user_flag( $target, 'jpkcom_harden_trim_placeholder_page' ) ) {
				$targets[ $user_id ] = $target;
			}
		}

		if ( array() === $targets ) {
			return $counts;
		}

		if ( ! is_array( $counts ) ) {
			$counts = array();
			$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the query core runs itself, author-template.php:517.
				"SELECT DISTINCT post_author, COUNT(ID) AS count
				FROM $wpdb->posts
				WHERE " . get_private_posts_cap_sql( 'post' ) . '
				GROUP BY post_author'
			);

			foreach ( (array) $rows as $row ) {
				$counts[ (int) $row->post_author ] = $row->count;
			}
		}

		foreach ( $targets as $user_id => $target ) {
			$counts[ $target ] = (int) ( $counts[ $target ] ?? 0 ) + (int) ( $counts[ $user_id ] ?? 0 );
		}

		return $counts;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_register_placeholder_sitemap' ) ) {

	/**
	 * `init`: register the sitemap provider of the placeholder archives.
	 *
	 * Only while `byline_placeholders` is on, the section is not paused and
	 * `sitemap_users` is off (that switch removes the users sitemap, and the
	 * placeholder archives with it). The provider class lives in its own file,
	 * loaded here, because it extends a core class that must exist first.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_register_placeholder_sitemap(): void {
		if ( ! function_exists( function: 'wp_register_sitemap_provider' ) || ! class_exists( class: 'WP_Sitemaps_Provider' ) || jpkcom_harden_trim_authors_paused() ) {
			return;
		}

		$settings = jpkcom_harden_trim_settings();

		if ( true !== ( $settings['byline_placeholders'] ?? false ) || true === ( $settings['sitemap_users'] ?? false ) ) {
			return;
		}

		require_once __DIR__ . '/authors-sitemap-provider.php';

		$class = 'jpkcom_harden_trim_placeholders_sitemap_provider';

		wp_register_sitemap_provider( 'jhtbylines', new $class() );
	}

}
