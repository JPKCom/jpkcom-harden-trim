<?php
/**
 * Tests for removing hidden authors from links, lists and sitemaps
 * (includes/features-authors.php, includes/features-authors-seo.php).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-users.php';
require_once __DIR__ . '/stubs-query.php';

$root = dirname( path: __DIR__ );

$al_php_errors = array();
set_error_handler( static function ( int $no, string $str, string $file, int $line ) use ( &$al_php_errors ): bool {
	if ( $no & ( E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_WARNING | E_USER_DEPRECATED ) ) {
		$al_php_errors[] = "$str ($file:$line)";
	}
	return true;
} );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_URL' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_URL', value: 'https://example.test/wp-content/plugins/jpkcom-harden-trim/' );
}

foreach ( array( 'settings-schema', 'settings-store', 'features', 'authors', 'features-authors', 'features-authors-seo' ) as $jht_module ) {
	require_once $root . '/includes/' . $jht_module . '.php';
}

if ( ! function_exists( function: 'get_comment' ) ) {
	function get_comment( $comment = null ) {
		return null;
	}
}
if ( ! function_exists( function: 'get_post_field' ) ) {
	function get_post_field( string $field, $post = null ) {
		return $GLOBALS['jht_posts'][ (int) $post ][ $field ] ?? '';
	}
}
if ( ! function_exists( function: 'get_query_var' ) ) {
	function get_query_var( string $var ) {
		return $GLOBALS['jht_query_vars'][ $var ] ?? '';
	}
}
if ( ! function_exists( function: 'get_author_posts_url' ) ) {
	function get_author_posts_url( $author_id, $slug = '' ): string {
		return 'https://example.test/author/u' . (int) $author_id . '/';
	}
}

/**
 * Fresh state with the given settings stored.
 *
 * @param array<string,mixed> $settings Overrides.
 * @return array<string,mixed> The effective settings.
 */
function jht_al_setup( array $settings = array() ): array {
	jht_reset_wp();
	jht_reset_users();
	$GLOBALS['jht_caps']    = array();
	$GLOBALS['jht_user_id'] = 0;
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $settings ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	jpkcom_harden_trim_hidden_author_ids( true );

	return jpkcom_harden_trim_settings();
}

/**
 * A user with published posts.
 *
 * @param string   $login Login.
 * @param string[] $roles Roles.
 * @return int
 */
function jht_al_author( string $login, array $roles, int $posts = 3 ): int {
	$id = jht_add_user( array( 'user_login' => $login, 'roles' => $roles ) );
	$GLOBALS['jht_post_counts'][ $id ] = $posts;

	return $id;
}

$restricted = array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) );

/**
 * Hidden and visible fixture: one public author, two hidden (role subscriber, override hidden), one hidden without posts.
 *
 * @return array{pub:int,hid:int,hid2:int,nopost:int}
 */
function jht_al_fixture(): array {
	$pub  = jht_al_author( 'pub', array( 'author' ) );
	$hid  = jht_al_author( 'hid', array( 'subscriber' ) );
	$hid2 = jht_al_author( 'hid2', array( 'author' ) );
	jpkcom_harden_trim_set_user_flag( $hid2, 'jpkcom_harden_trim_author_archive', 'hidden' );
	$nopost = jht_al_author( 'nopost', array( 'subscriber' ), 0 );

	return array( 'pub' => $pub, 'hid' => $hid, 'hid2' => $hid2, 'nopost' => $nopost );
}

// Registration.
$s = jht_al_setup();
jpkcom_harden_trim_register_authors_features( $s );
$hooks = array(
	'wp_sitemaps_users_query_args', 'the_author_posts_link', 'render_block_core/post-author',
	'render_block_core/post-author-name', 'render_block_core/avatar', 'wp_list_authors_args',
);
$any = false;
foreach ( $hooks as $h ) {
	$any = $any || false !== has_filter( $h );
}
chk( 'default settings: none of the link/list/sitemap hooks is registered', false === $any );

$s = jht_al_setup( $restricted );
jpkcom_harden_trim_register_authors_features( $s );
$all = true;
foreach ( $hooks as $h ) {
	$all = $all && false !== has_filter( $h );
}
chk( 'restricted: every link/list/sitemap hook is registered', $all );
chk( 'restricted: no SEO hook without Rank Math or Yoast', false === has_filter( 'rank_math/sitemap/entry' ) && false === has_filter( 'wpseo_sitemap_entry' ) );

$s = jht_al_setup( array( 'byline_placeholders' => true ) );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'placeholders only: hooks are registered too', false !== has_filter( 'wp_list_authors_args' ) );

// Hidden IDs.
$s = jht_al_setup( $restricted );
$f = jht_al_fixture();
$ids = jpkcom_harden_trim_hidden_author_ids();
sort( $ids );
$want = array( $f['hid'], $f['hid2'] );
sort( $want );
chk( 'hidden ids: hidden users with posts, as ints, not the public or post-less one', $want === $ids );
chk( 'hidden ids: every entry is an int', array() === array_filter( $ids, static fn( $v ) => ! is_int( $v ) ) );
$GLOBALS['jht_post_counts'][ $f['nopost'] ] = 5;
$again = jpkcom_harden_trim_hidden_author_ids();
sort( $again );
chk( 'hidden ids: second call returns the memo, not a new query', $want === $again );
chk( 'hidden ids: reset returns an empty list', array() === jpkcom_harden_trim_hidden_author_ids( true ) );
chk( 'hidden ids: after a reset it recomputes', 3 === count( jpkcom_harden_trim_hidden_author_ids() ) );

$s = jht_al_setup();
jht_al_fixture();
chk( 'hidden ids: core mode hides nobody', array() === jpkcom_harden_trim_hidden_author_ids() );

// Core sitemap.
$s = jht_al_setup( $restricted );
$f = jht_al_fixture();
$args = jpkcom_harden_trim_filter_sitemap_users_args( array( 'orderby' => 'ID' ) );
$ex   = array_map( 'intval', (array) $args['exclude'] );
sort( $ex );
chk( 'sitemap: exclude holds the hidden ids', $want === $ex );
chk( 'sitemap: no include is set, other args kept', ! isset( $args['include'] ) && 'ID' === $args['orderby'] );
$args = jpkcom_harden_trim_filter_sitemap_users_args( array( 'exclude' => array( 999 ) ) );
chk( 'sitemap: an existing exclude is kept and extended', in_array( 999, array_map( 'intval', $args['exclude'] ), true ) && 3 === count( $args['exclude'] ) );
$args = jpkcom_harden_trim_filter_sitemap_users_args( array( 'exclude' => '999, 998' ) );
chk( 'sitemap: a string exclude is parsed', in_array( 998, array_map( 'intval', $args['exclude'] ), true ) && 4 === count( $args['exclude'] ) );
$args = jpkcom_harden_trim_filter_sitemap_users_args( array( 'include' => array( 5 ) ) );
chk( 'sitemap: a foreign include is left alone', array( 5 ) === $args['include'] );

// the_author_posts_link.
$link = '<a href="https://example.test/author/hid/" rel="author">Max &amp; Co</a>';
$GLOBALS['authordata'] = get_userdata( $f['hid'] );
chk( 'posts link: hidden author gets the escaped name', 'Max &amp; Co' === jpkcom_harden_trim_filter_author_posts_link( $link, 'Max & Co', 'Posts by Max' ) );
$GLOBALS['authordata'] = get_userdata( $f['pub'] );
chk( 'posts link: public author keeps the link', $link === jpkcom_harden_trim_filter_author_posts_link( $link, 'Max & Co', 'Posts by Max' ) );
$GLOBALS['authordata'] = null;
chk( 'posts link: no authordata keeps the link', $link === jpkcom_harden_trim_filter_author_posts_link( $link, 'Max', 'x' ) );
$GLOBALS['authordata'] = get_userdata( $f['hid'] );
chk( 'posts link: markup in the name is escaped', '&lt;b&gt;' === jpkcom_harden_trim_filter_author_posts_link( $link, '<b>', 'x' ) );
unset( $GLOBALS['authordata'] );

// Blocks.
$GLOBALS['jht_posts'] = array(
	10 => array( 'post_author' => (string) $f['hid'] ),
	11 => array( 'post_author' => (string) $f['pub'] ),
);
/**
 * Minimal WP_Block stand-in.
 *
 * @param array<string,mixed> $context Block context.
 * @return object
 */
function jht_al_block( array $context ): object {
	return (object) array( 'context' => $context );
}
$hurl = esc_url( get_author_posts_url( $f['hid'] ) );
$purl = esc_url( get_author_posts_url( $f['pub'] ) );

$html = '<div class="wp-block-post-author-name"><a href="' . $hurl . '" target="_self" class="wp-block-post-author-name__link">Max</a></div>';
$out  = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author-name', 'attrs' => array( 'isLink' => true ) ), jht_al_block( array( 'postId' => 10 ) ) );
chk( 'post-author-name: hidden author, anchor dropped, text kept', '<div class="wp-block-post-author-name">Max</div>' === $out );
// A PCRE failure (preg_replace_callback() returns null) must never blank the block.
$jht_pcre = array( 'pcre.jit' => (string) ini_get( 'pcre.jit' ), 'pcre.backtrack_limit' => (string) ini_get( 'pcre.backtrack_limit' ) );
ini_set( 'pcre.jit', '0' );
ini_set( 'pcre.backtrack_limit', '1' );
$out = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author-name', 'attrs' => array( 'isLink' => true ) ), jht_al_block( array( 'postId' => 10 ) ) );
$jht_pcre_failed = PREG_BACKTRACK_LIMIT_ERROR === preg_last_error();
foreach ( $jht_pcre as $jht_ini => $jht_val ) {
	ini_set( $jht_ini, $jht_val );
}
chk( 'post-author-name: the forced PCRE failure happened (backtrack limit)', $jht_pcre_failed );
chk( 'post-author-name: a PCRE failure returns the block unchanged, never empty', $html === $out );
$html = str_replace( $hurl, $purl, $html );
chk( 'post-author-name: public author untouched', $html === jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author-name', 'attrs' => array() ), jht_al_block( array( 'postId' => 11 ) ) ) );

$html = '<div class="wp-block-post-author"><div class="wp-block-post-author__avatar"><img src="a.jpg" alt=""></div><div class="wp-block-post-author__content"><p class="wp-block-post-author__name"><a href="' . $hurl . '" target="_self">Max</a></p><p class="wp-block-post-author__bio">See <a href="https://other.test/">my site</a></p></div></div>';
$out  = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author', 'attrs' => array( 'isLink' => true, 'linkTarget' => '_self' ) ), jht_al_block( array( 'postId' => 10 ) ) );
chk( 'post-author: author anchor dropped', str_contains( $out, '<p class="wp-block-post-author__name">Max</p>' ) );
chk( 'post-author: avatar image and a foreign link in the bio stay', str_contains( $out, '<img src="a.jpg" alt="">' ) && str_contains( $out, '<a href="https://other.test/">my site</a>' ) );

$html = '<div class="wp-block-avatar"><a href="' . $hurl . '" target="_self" class="wp-block-avatar__link"><img src="a.jpg" class="wp-block-avatar__image"></a></div>';
$out  = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/avatar', 'attrs' => array( 'userId' => $f['hid'], 'isLink' => true ) ), jht_al_block( array() ) );
chk( 'avatar: userId attribute decides, anchor dropped, image kept', '<div class="wp-block-avatar"><img src="a.jpg" class="wp-block-avatar__image"></div>' === $out );
$out = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/avatar', 'attrs' => array( 'isLink' => true ) ), jht_al_block( array( 'postId' => 10 ) ) );
chk( 'avatar: without userId the post author decides', ! str_contains( $out, '<a ' ) );
$out = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/avatar', 'attrs' => array( 'userId' => $f['pub'] ) ), jht_al_block( array( 'postId' => 10 ) ) );
chk( 'avatar: userId of a public author wins over a hidden post author', $html === $out );
$out = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/avatar', 'attrs' => array( 'userId' => $f['hid'] ) ), jht_al_block( array( 'commentId' => 5 ) ) );
chk( 'avatar: a comment avatar is not an author link', $html === $out );
$GLOBALS['jht_query_vars']['author'] = (string) $f['hid'];
$out = jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author-name', 'attrs' => array() ), jht_al_block( array() ) );
chk( 'no postId: the author query var decides', ! str_contains( $out, '<a ' ) );
unset( $GLOBALS['jht_query_vars'] );
chk( 'no author at all: untouched', $html === jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author-name', 'attrs' => array() ), jht_al_block( array() ) ) );
chk( 'no block instance: untouched, no error', $html === jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/avatar', 'attrs' => array() ), null ) );

// wp_list_authors.
$a = jpkcom_harden_trim_filter_list_authors_args( array( 'orderby' => 'name', 'exclude' => '', 'include' => '' ) );
$ex = array_map( 'intval', (array) $a['exclude'] );
sort( $ex );
chk( 'list authors: empty exclude gets the hidden ids', $want === $ex );
chk( 'list authors: empty include stays empty', '' === $a['include'] );
$a = jpkcom_harden_trim_filter_list_authors_args( array( 'exclude' => '77,78', 'include' => '' ) );
chk( 'list authors: a caller exclude is extended', 4 === count( (array) $a['exclude'] ) && in_array( 77, array_map( 'intval', (array) $a['exclude'] ), true ) );
$a = jpkcom_harden_trim_filter_list_authors_args( array( 'exclude' => '', 'include' => array( $f['pub'], $f['hid'] ) ) );
chk( 'list authors: include given, hidden ids removed from it', array( $f['pub'] ) === array_values( array_map( 'intval', $a['include'] ) ) );
chk( 'list authors: include given, exclude not touched', '' === $a['exclude'] );
$a = jpkcom_harden_trim_filter_list_authors_args( array( 'exclude' => '', 'include' => "{$f['hid']}, {$f['hid2']}" ) );
chk( 'list authors: include of only hidden ids lists nobody (never everybody)', array( 0 ) === $a['include'] );

// Rank Math and Yoast.
eval( 'namespace RankMath; class Helper { public static function get_settings( $key, $default = false ) { return $GLOBALS[\'jht_rm_settings\'][ $key ] ?? $default; } }' );
eval( 'class WPSEO_Options {}' );
$s = jht_al_setup( $restricted );
$f = jht_al_fixture();
jpkcom_harden_trim_register_authors_seo( $s );
chk( 'seo: Rank Math hooks registered when its class exists', false !== has_filter( 'rank_math/sitemap/author/query' ) && false !== has_filter( 'rank_math/sitemap/entry' ) );
chk( 'seo: Yoast hooks registered when its class exists', false !== has_filter( 'wpseo_sitemap_exclude_author' ) && false !== has_filter( 'wpseo_sitemap_entry' ) );

$rm = jpkcom_harden_trim_filter_rank_math_author_query( array( 'number' => 10, 'has_published_posts' => true ) );
$ex = array_map( 'intval', (array) $rm['exclude'] );
sort( $ex );
chk( 'rank math: author query excludes the hidden ids', $want === $ex && 10 === $rm['number'] );

$url = array( 'loc' => 'https://example.test/author/x/' );
chk( 'sitemap entry: hidden user returns false', false === jpkcom_harden_trim_filter_sitemap_entry( $url, 'user', get_userdata( $f['hid'] ) ) );
chk( 'sitemap entry: public user keeps the entry', $url === jpkcom_harden_trim_filter_sitemap_entry( $url, 'user', get_userdata( $f['pub'] ) ) );
chk( 'sitemap entry: another type is untouched', $url === jpkcom_harden_trim_filter_sitemap_entry( $url, 'post', get_userdata( $f['hid'] ) ) );
chk( 'sitemap entry: no user object is untouched', $url === jpkcom_harden_trim_filter_sitemap_entry( $url, 'user', null ) );

// The sitemap index: Rank Math builds the author pages from its own SQL, hidden authors included.
$rm_index = static function ( int $pages, int $per_page = 100, string $type = 'author' ): array {
	if ( function_exists( function: 'jpkcom_harden_trim_rank_math_author_count' ) ) {
		jpkcom_harden_trim_rank_math_author_count( true );
	}
	$GLOBALS['jht_rm_settings'] = array( 'sitemap.items_per_page' => (string) $per_page );
	$out                        = array();
	for ( $n = 1; $n <= $pages; $n++ ) {
		$item = apply_filters( 'rank_math/sitemap/index/entry', array( 'loc' => 'https://example.test/' . $type . '-sitemap' . ( $pages > 1 ? $n : '' ) . '.xml', 'lastmod' => '@1' ), $type, new stdClass() );
		if ( $item ) {
			$out[] = substr( $item['loc'], 21 );
		}
	}
	return $out;
};
add_filter( 'rank_math/sitemap/author/query', static fn( array $args ): array => $args + array( 'has_published_posts' => array( 'post' ) ), 5 );
chk( 'rank math index: the author sitemap stays while an author is public', array( 'author-sitemap.xml' ) === $rm_index( 1 ) );
chk( 'rank math index: pages without a public author go, the only page left has no number', array( 'author-sitemap.xml' ) === $rm_index( 3, 1 ) );
chk( 'rank math index: other sitemaps are untouched', array( 'post-sitemap1.xml', 'post-sitemap2.xml' ) === $rm_index( 2, 1, 'post' ) );
$pub2 = jht_al_author( 'pub2', array( 'author' ) );
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'rank math index: two pages with public authors stay numbered', array( 'author-sitemap1.xml', 'author-sitemap2.xml' ) === $rm_index( 4, 1 ) );
foreach ( array( $f['pub'], $pub2 ) as $id ) {
	jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_author_archive', 'hidden' );
}
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'rank math index: no public author, no author sitemap', array() === $rm_index( 1 ) && array() === $rm_index( 3, 1 ) );
foreach ( array( $f['pub'], $f['hid'], $f['hid2'], $f['nopost'], $pub2 ) as $id ) {
	jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_author_archive', 'public' );
}
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'rank math index: nobody hidden, Rank Math\'s own list stays', array( 'author-sitemap1.xml', 'author-sitemap2.xml', 'author-sitemap3.xml', 'author-sitemap4.xml', 'author-sitemap5.xml', 'author-sitemap6.xml' ) === $rm_index( 6, 1 ) );
$s = jht_al_setup( $restricted );
$f = jht_al_fixture();
jpkcom_harden_trim_register_authors_seo( $s );

$users = array( get_userdata( $f['pub'] ), get_userdata( $f['hid'] ), get_userdata( $f['hid2'] ) );
$left  = jpkcom_harden_trim_filter_yoast_exclude_author( $users );
chk( 'yoast: hidden users removed from the author list, list reindexed', array( $f['pub'] ) === array_map( static fn( $u ) => $u->ID, $left ) && array_is_list( $left ) );
chk( 'yoast: a non-array passes through', 'x' === jpkcom_harden_trim_filter_yoast_exclude_author( 'x' ) );

// R12 / fix round 1: attribute order and quoting of the author anchor.
$s = jht_al_setup( $restricted );
$f = jht_al_fixture();
$GLOBALS['jht_posts'] = array( 10 => array( 'post_author' => (string) $f['hid'] ) );
$hurl = esc_url( get_author_posts_url( $f['hid'] ) );
$mk   = static fn( string $attrs ): string => '<div class="b"><a ' . $attrs . '>Max</a></div>';
$unw  = static fn( string $html ): string => jpkcom_harden_trim_filter_author_block_link( $html, array( 'blockName' => 'core/post-author-name', 'attrs' => array() ), jht_al_block( array( 'postId' => 10 ) ) );
foreach ( array(
	'rel before href'          => 'rel="author" href="' . $hurl . '"',
	'class before href'        => 'class="x y" href="' . $hurl . '"',
	'single quotes'            => "href='" . $hurl . "'",
	'attributes after href'    => 'href="' . $hurl . '" target="_self" class="k" rel="author"',
	'upper-case attribute'     => 'HREF="' . $hurl . '"',
	'quoted > before href'     => 'title="a > b" href="' . $hurl . '"',
	'data-href decoy first'    => 'data-href="https://decoy.test/" href="' . $hurl . '"',
) as $label => $attrs ) {
	chk( "block link: $label is unwrapped", '<div class="b">Max</div>' === $unw( $mk( $attrs ) ) );
}
$foreign = $mk( 'rel="author" href="https://other.test/"' );
chk( 'block link: a foreign link stays', $foreign === $unw( $foreign ) );
$decoy = $mk( 'data-href="' . $hurl . '" href="https://other.test/"' );
chk( 'block link: data-href is not href', $decoy === $unw( $decoy ) );

// R12: hidden users without published posts.
$s = jht_al_setup( $restricted );
$f = jht_al_fixture();
$np = $f['nopost'];
$GLOBALS['jht_posts'] = array( 12 => array( 'post_author' => (string) $np ) );
$url = array( 'loc' => 'x' );
chk( 'R12 sitemap entry: a hidden user without posts is dropped', false === jpkcom_harden_trim_filter_sitemap_entry( $url, 'user', get_userdata( $np ) ) );
chk( 'R12 yoast: a hidden user without posts is removed', array() === jpkcom_harden_trim_filter_yoast_exclude_author( array( get_userdata( $np ) ) ) );
$GLOBALS['authordata'] = get_userdata( $np );
chk( 'R12 posts link: a hidden user without posts gets the plain name', 'Zed' === jpkcom_harden_trim_filter_author_posts_link( '<a href="x">Zed</a>', 'Zed', '' ) );
unset( $GLOBALS['authordata'] );
$h = esc_url( get_author_posts_url( $np ) );
$out = jpkcom_harden_trim_filter_author_block_link( '<div><a href="' . $h . '">Z</a></div>', array( 'blockName' => 'core/post-author-name', 'attrs' => array() ), jht_al_block( array( 'postId' => 12 ) ) );
chk( 'R12 block link: a hidden user without posts is unwrapped', '<div>Z</div>' === $out );

$rm = jpkcom_harden_trim_filter_rank_math_author_query( array( 'has_published_posts' => false ) );
chk( 'R12 rank math: authors without posts, hidden user without posts is excluded', in_array( $np, array_map( 'intval', $rm['exclude'] ), true ) );
$rm = jpkcom_harden_trim_filter_rank_math_author_query( array() );
chk( 'R12 rank math: no published-posts requirement also covers users without posts', in_array( $np, array_map( 'intval', $rm['exclude'] ), true ) );
$rm = jpkcom_harden_trim_filter_rank_math_author_query( array( 'has_published_posts' => true ) );
chk( 'R12 rank math: published posts required, a post-less user is not queried anyway', ! in_array( $np, array_map( 'intval', $rm['exclude'] ), true ) );
$la = jpkcom_harden_trim_filter_list_authors_args( array( 'exclude' => '', 'include' => '' ), array( 'hide_empty' => false ) );
chk( 'R12 list authors: hide_empty false excludes the hidden user without posts', in_array( $np, array_map( 'intval', $la['exclude'] ), true ) );
$la = jpkcom_harden_trim_filter_list_authors_args( array( 'exclude' => '', 'include' => '' ), array( 'hide_empty' => true ) );
chk( 'R12 list authors: hide_empty true keeps the published-posts set', ! in_array( $np, array_map( 'intval', $la['exclude'] ), true ) );

// Ordinary page: one author link, no site-wide query.
jpkcom_harden_trim_hidden_author_ids( true );
$GLOBALS['jht_get_users_calls'] = 0;
$GLOBALS['authordata'] = get_userdata( $f['hid'] );
jpkcom_harden_trim_filter_author_posts_link( '<a>x</a>', 'x', '' );
jpkcom_harden_trim_filter_author_block_link( '<a href="' . esc_url( get_author_posts_url( $f['hid'] ) ) . '">x</a>', array( 'blockName' => 'core/avatar', 'attrs' => array( 'userId' => $f['hid'] ) ), jht_al_block( array() ) );
jpkcom_harden_trim_filter_sitemap_entry( array(), 'user', get_userdata( $f['hid'] ) );
unset( $GLOBALS['authordata'] );
chk( 'per-object callbacks run no get_users() query', 0 === $GLOBALS['jht_get_users_calls'] );

restore_error_handler();
chk( 'no PHP notice, warning or deprecation: ' . implode( ' | ', $al_php_errors ), array() === $al_php_errors );

summary();
