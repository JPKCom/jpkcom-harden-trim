<?php
/**
 * Tests for the byline rewrite on the front end (includes/features-authors.php).
 *
 * Mapped user 5 -> placeholder 9; user 6 is unmapped.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-users.php';
require_once __DIR__ . '/stubs-query.php';

$root = dirname( path: __DIR__ );

$bl_php_errors = array();
set_error_handler( static function ( int $no, string $str, string $file, int $line ) use ( &$bl_php_errors ): bool {
	if ( $no & ( E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_WARNING | E_USER_DEPRECATED ) ) {
		$bl_php_errors[] = "$str ($file:$line)";
	}
	return true;
} );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_URL' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_URL', value: 'https://example.test/wp-content/plugins/jpkcom-harden-trim/' );
}

foreach ( array( 'settings-schema', 'settings-store', 'features', 'authors', 'authors-slugs', 'authors-placeholders', 'features-privacy', 'features-authors', 'features-authors-seo' ) as $jht_module ) {
	require_once $root . '/includes/' . $jht_module . '.php';
}

// Core stubs this suite needs.

class JhtBlPost extends WP_Post {
	public int $post_author = 0;
}

if ( ! class_exists( class: 'WP_Comment' ) ) {
	class WP_Comment {
		public int $comment_ID = 0;
		public int $user_id    = 0;
	}
}

class JhtBlComment extends WP_Comment {
}

if ( ! class_exists( class: 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		/** @var array<string,mixed> */
		public array $data = array();
		/** @var array<string,list<array<string,mixed>>> */
		public array $links = array();

		public function get_data(): array {
			return $this->data;
		}

		public function set_data( array $data ): void {
			$this->data = $data;
		}

		public function get_links(): array {
			return $this->links;
		}

		public function remove_link( string $rel, ?string $href = null ): void {
			unset( $this->links[ $rel ] );
		}

		public function add_link( string $rel, string $href, array $attributes = array() ): void {
			$this->links[ $rel ][] = array( 'href' => $href, 'attributes' => $attributes );
		}
	}
}

if ( ! function_exists( function: 'wp_doing_ajax' ) ) {
	function wp_doing_ajax(): bool {
		return ! empty( $GLOBALS['jht_ajax'] );
	}
}
if ( ! function_exists( function: 'wp_is_serving_rest_request' ) ) {
	function wp_is_serving_rest_request(): bool {
		return ! empty( $GLOBALS['jht_rest'] );
	}
}
if ( ! function_exists( function: 'wp_doing_cron' ) ) {
	function wp_doing_cron(): bool {
		return ! empty( $GLOBALS['jht_cron'] );
	}
}
if ( ! function_exists( function: 'rest_get_avatar_urls' ) ) {
	function rest_get_avatar_urls( $id_or_email ): array {
		$id = $id_or_email instanceof WP_User ? $id_or_email->ID : (int) $id_or_email;
		return array( '96' => 'https://gravatar.test/' . $id . '?s=96' );
	}
}
if ( ! function_exists( function: 'is_singular' ) ) {
	function is_singular(): bool {
		return ! empty( $GLOBALS['jht_singular'] );
	}
}
if ( ! function_exists( function: 'get_queried_object' ) ) {
	function get_queried_object() {
		return $GLOBALS['jht_queried'] ?? null;
	}
}
if ( ! function_exists( function: 'get_comment' ) ) {
	function get_comment( $comment = null ) {
		return $GLOBALS['jht_comments'][ (int) $comment ] ?? null;
	}
}
if ( ! function_exists( function: 'get_post' ) ) {
	function get_post( $post = null ) {
		return $GLOBALS['jht_cur_post'] ?? null;
	}
}
if ( ! function_exists( function: 'get_post_meta' ) ) {
	function get_post_meta( int $id, string $key = '', bool $single = false ) {
		return $GLOBALS['jht_postmeta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( function: 'get_post_field' ) ) {
	function get_post_field( string $field, $post = null, string $context = 'display' ) {
		$value = $GLOBALS['jht_posts'][ (int) $post ][ $field ] ?? '';
		return 'display' === $context && 'post_author' === $field ? apply_filters( 'post_author', $value, (int) $post, $context ) : $value;
	}
}
if ( ! function_exists( function: 'get_query_var' ) ) {
	function get_query_var( string $var ) {
		return $GLOBALS['jht_query_vars'][ $var ] ?? '';
	}
}
if ( ! function_exists( function: 'get_post_types' ) ) {
	function get_post_types( $args = array() ): array {
		return array( 'post' => 'post', 'page' => 'page' );
	}
}
if ( ! function_exists( function: 'rest_url' ) ) {
	function rest_url( string $path = '' ): string {
		return 'https://example.test/wp-json/' . $path;
	}
}
if ( ! function_exists( function: 'sanitize_html_class' ) ) {
	function sanitize_html_class( $c, $fallback = '' ): string {
		$out = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c );
		return '' === $out ? (string) $fallback : $out;
	}
}
if ( ! function_exists( function: 'get_author_posts_url' ) ) {
	function get_author_posts_url( $author_id, $slug = '' ): string {
		$user = get_userdata( (int) $author_id );
		$nice = $user ? (string) $user->user_nicename : '';
		return (string) apply_filters( 'author_link', 'https://example.test/author/' . $nice . '/', (int) $author_id, $nice );
	}
}
if ( ! function_exists( function: 'get_author_feed_link' ) ) {
	function get_author_feed_link( $author_id, $feed = '' ): string {
		return (string) apply_filters( 'author_feed_link', 'https://example.test/?feed=' . $feed . '&amp;author=' . (int) $author_id, $feed );
	}
}
if ( ! function_exists( function: 'get_avatar_data' ) ) {
	function get_avatar_data( $id_or_email, $args = null ): array {
		$args = is_array( $args ) ? $args : array();
		$args = apply_filters( 'pre_get_avatar_data', $args, $id_or_email );
		if ( isset( $args['url'] ) ) {
			return $args;
		}
		$id          = $id_or_email instanceof WP_User ? $id_or_email->ID : (int) $id_or_email;
		$args['url'] = 'https://gravatar.test/' . $id;
		return $args;
	}
}

/** @return array<string,mixed> */
function jht_bl_setup( array $settings = array( 'byline_placeholders' => true ) ): array {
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
	unset( $GLOBALS['authordata'] );

	jht_add_user( array( 'ID' => 5, 'user_login' => 'real5', 'user_nicename' => 'real-five', 'display_name' => 'Real Five', 'description' => 'real bio', 'first_name' => 'Real', 'last_name' => 'Five', 'nickname' => 'rf', 'user_url' => 'https://real.test' ) );
	jht_add_user( array( 'ID' => 6, 'user_login' => 'real6', 'user_nicename' => 'real-six', 'display_name' => 'Real Six', 'description' => 'six bio', 'first_name' => 'Six', 'last_name' => 'Real', 'nickname' => 'rs', 'user_url' => 'https://six.test' ) );
	jht_add_user( array( 'ID' => 9, 'user_login' => 'ph9', 'user_nicename' => 'redaktion', 'display_name' => 'Redaktion', 'description' => 'team bio', 'first_name' => 'Red', 'last_name' => 'Team', 'nickname' => 'red', 'user_url' => 'https://ph.test' ) );
	update_user_meta( 9, 'jpkcom_harden_trim_placeholder', '1' );
	jpkcom_harden_trim_set_user_flag( 5, 'jpkcom_harden_trim_byline', '9' );
	$GLOBALS['jht_post_counts'] = array( 5 => 4, 6 => 2, 9 => 1 );

	return jpkcom_harden_trim_settings();
}

/** Switch the request context. */
function jht_bl_ctx( string $ctx ): void {
	$GLOBALS['jht_state']['is_admin']  = in_array( $ctx, array( 'admin', 'ajax_anon', 'ajax_sub', 'ajax_auth' ), true );
	$GLOBALS['jht_state']['logged_in'] = in_array( $ctx, array( 'front_auth', 'front_editor', 'admin', 'rest_sub', 'rest_auth', 'ajax_sub', 'ajax_auth', 'cron' ), true );
	$GLOBALS['jht_rest']               = in_array( $ctx, array( 'rest_anon', 'rest_sub', 'rest_auth' ), true );
	$GLOBALS['jht_ajax']               = in_array( $ctx, array( 'ajax_anon', 'ajax_sub', 'ajax_auth' ), true );
	$GLOBALS['jht_cron']               = 'cron' === $ctx;
	// The *_auth contexts are users who can edit posts (the editor); *_sub is a subscriber.
	$GLOBALS['jht_caps']['edit_posts'] = in_array( $ctx, array( 'front_editor', 'admin', 'rest_auth', 'ajax_auth' ), true );
}

/** Setup with the features registered, front end. */
function jht_bl_on( array $settings = array( 'byline_placeholders' => true ) ): void {
	$s = jht_bl_setup( $settings );
	jht_bl_ctx( 'front' );
	jpkcom_harden_trim_register_authors_features( $s );
}

// Registration.

$s = jht_bl_setup( array() );
jpkcom_harden_trim_register_authors_features( $s );
$names = array( 'the_post', 'the_author', 'author_link', 'author_feed_link', 'post_author', 'pre_get_avatar_data', 'oembed_response_data', 'get_usernumposts', 'the_modified_author', 'comment_class', 'get_the_author_display_name', 'rest_api_init' );
$any   = false;
foreach ( $names as $h ) {
	$any = $any || false !== has_filter( $h );
}
chk( 'default settings: no byline hook', false === $any );

jht_bl_on();
$all = true;
foreach ( $names as $h ) {
	$all = $all && false !== has_filter( $h );
}
chk( 'byline on: every byline hook is registered', $all );
chk( 'the_post at PHP_INT_MAX', PHP_INT_MAX === has_filter( 'the_post', 'jpkcom_harden_trim_byline_the_post' ) );
chk( 'avatar at 90', 90 === has_filter( 'pre_get_avatar_data', 'jpkcom_harden_trim_byline_avatar' ) );
chk( 'oembed at 15', 15 === has_filter( 'oembed_response_data', 'jpkcom_harden_trim_byline_oembed' ) );
$fields = true;
foreach ( array( 'display_name', 'user_nicename', 'user_url', 'description', 'first_name', 'last_name', 'nickname', 'ID' ) as $f ) {
	$fields = $fields && false !== has_filter( 'get_the_author_' . $f, 'jpkcom_harden_trim_byline_author_field' );
}
chk( 'every public author field is hooked', $fields );
chk( 'login and e-mail are not hooked', false === has_filter( 'get_the_author_user_login' ) && false === has_filter( 'get_the_author_user_email' ) );
do_action( 'rest_api_init' );
chk( 'rest_api_init adds rest_prepare_{type} and rest_{type}_query for show_in_rest types', false !== has_filter( 'rest_prepare_post', 'jpkcom_harden_trim_byline_rest_post' ) && false !== has_filter( 'rest_page_query', 'jpkcom_harden_trim_byline_rest_query' ) );

$s = jht_bl_setup();
add_filter( 'jpkcom_harden_trim_authors_paused', static fn() => true );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'paused: no byline hook', false === has_filter( 'the_post' ) && false === has_filter( 'author_link' ) );

// Applies matrix.

jht_bl_setup();
$matrix = array( 'front' => true, 'front_auth' => true, 'front_editor' => true, 'admin' => false, 'rest_anon' => true, 'rest_sub' => true, 'rest_auth' => false, 'ajax_anon' => true, 'ajax_sub' => true, 'ajax_auth' => false, 'cron' => false );
foreach ( $matrix as $ctx => $want ) {
	jht_bl_ctx( $ctx );
	chk( "applies in context $ctx is " . ( $want ? 'true' : 'false' ), $want === jpkcom_harden_trim_byline_applies() );
}
jht_bl_ctx( 'admin' );
add_filter( 'jpkcom_harden_trim_byline_applies', static fn( $a ) => true );
chk( 'the filter has the final say', true === jpkcom_harden_trim_byline_applies() );

// Callbacks, mapped vs unmapped (front end).

jht_bl_on();
$post5          = new JhtBlPost( 50 );
$post5->post_author = 5;
$post6          = new JhtBlPost( 60 );
$post6->post_author = 6;

// the_post
$GLOBALS['authordata'] = get_userdata( 5 );
do_action( 'the_post', $post5 );
chk( 'the_post: mapped author -> placeholder WP_User', $GLOBALS['authordata'] instanceof WP_User && 9 === (int) $GLOBALS['authordata']->ID );
$GLOBALS['authordata'] = get_userdata( 6 );
do_action( 'the_post', $post6 );
chk( 'the_post: unmapped author unchanged', 6 === (int) $GLOBALS['authordata']->ID );

// field filters
$expect = array( 'display_name' => 'Redaktion', 'user_nicename' => 'redaktion', 'user_url' => 'https://ph.test', 'description' => 'team bio', 'first_name' => 'Red', 'last_name' => 'Team', 'nickname' => 'red', 'ID' => 9 );
$orig   = array( 'display_name' => 'Real Five', 'user_nicename' => 'real-five', 'user_url' => 'https://real.test', 'description' => 'real bio', 'first_name' => 'Real', 'last_name' => 'Five', 'nickname' => 'rf', 'ID' => 5 );
foreach ( $expect as $f => $want ) {
	chk( "get_the_author_$f: mapped user gets the placeholder's value", $want === apply_filters( 'get_the_author_' . $f, $orig[ $f ], 5, false ) );
	chk( "get_the_author_$f: unmapped user unchanged", 'x' === apply_filters( 'get_the_author_' . $f, 'x', 6, false ) );
}
chk( 'get_the_author_ID: the placeholder itself is not remapped', 9 === apply_filters( 'get_the_author_ID', 9, 9, false ) );

// the_author
$GLOBALS['authordata'] = get_userdata( 5 );
chk( 'the_author: mapped $authordata -> placeholder name', 'Redaktion' === apply_filters( 'the_author', 'Real Five' ) );
$GLOBALS['authordata'] = get_userdata( 6 );
chk( 'the_author: unmapped unchanged', 'Real Six' === apply_filters( 'the_author', 'Real Six' ) );
unset( $GLOBALS['authordata'] );
$GLOBALS['jht_singular'] = true;
$GLOBALS['jht_queried']  = $post5;
chk( 'the_author: no authordata, singular queried post of a mapped author -> placeholder', 'Redaktion' === apply_filters( 'the_author', '' ) );
$GLOBALS['jht_queried'] = $post6;
chk( 'the_author: singular unmapped unchanged', '' === apply_filters( 'the_author', '' ) );
$GLOBALS['jht_singular'] = false;
chk( 'the_author: not singular and no authordata unchanged', '' === apply_filters( 'the_author', '' ) );

// author_link
$link5 = get_author_posts_url( 5 );
chk( 'author_link: mapped -> placeholder URL', 'https://example.test/author/redaktion/' === $link5 );
chk( 'author_link: unmapped unchanged', 'https://example.test/author/real-six/' === get_author_posts_url( 6 ) );
chk( 'author_link: placeholder URL unchanged', 'https://example.test/author/redaktion/' === get_author_posts_url( 9 ) );
chk( 'author_link: re-entry guard releases', 'https://example.test/author/redaktion/' === get_author_posts_url( 5 ) && 'https://example.test/author/real-six/' === get_author_posts_url( 6 ) );

// author_feed_link
chk( 'feed link: plain ?feed=rss2&author=5 -> core feed link of author 9', 'https://example.test/?feed=rss2&amp;author=9' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=5', 'rss2' ) );
chk( 'feed link: the amp spelling is mapped', str_ends_with( haystack: (string) apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&amp;author=5', 'rss2' ), needle: 'author=9' ) );
chk( 'feed link: unmapped author unchanged', 'http://example.test/?feed=rss2&author=6' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=6', 'rss2' ) );
chk( 'feed link: pretty link without author= unchanged', 'https://example.test/author/real-six/feed/' === apply_filters( 'author_feed_link', 'https://example.test/author/real-six/feed/', 'rss2' ) );
chk( 'feed link: author=55 is not author=5', 'http://example.test/?feed=rss2&author=55' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=55', 'rss2' ) );

// post_author
chk( 'post_author display: mapped -> placeholder ID as string', '9' === apply_filters( 'post_author', '5', 50, 'display' ) );
chk( 'post_author: every context but raw, edit and db is mapped', '9' === apply_filters( 'post_author', '5', 50, 'attribute' ) && '9' === apply_filters( 'post_author', '5', 50, 'js' ) && '9' === apply_filters( 'post_author', '5', 50, 'sample' ) && '9' === apply_filters( 'post_author', '5', 50, 'anything' ) );
chk( 'post_author raw/edit contexts unchanged', '5' === apply_filters( 'post_author', '5', 50, 'raw' ) && '5' === apply_filters( 'post_author', '5', 50, 'edit' ) && '5' === apply_filters( 'post_author', '5', 50, 'db' ) );
chk( 'post_author display: unmapped unchanged', '6' === apply_filters( 'post_author', '6', 60, 'display' ) );

// avatar
$a = apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), 5 );
chk( 'avatar: int mapped -> placeholder url', 'https://gravatar.test/9' === ( $a['url'] ?? null ) );
$a = apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), get_userdata( 5 ) );
chk( 'avatar: WP_User mapped -> placeholder url', 'https://gravatar.test/9' === ( $a['url'] ?? null ) );
$a = apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), $post5 );
chk( 'avatar: WP_Post mapped -> placeholder url', 'https://gravatar.test/9' === ( $a['url'] ?? null ) );
$c          = new JhtBlComment();
$c->user_id = 5;
$a          = apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), $c );
chk( 'avatar: WP_Comment of a mapped user -> placeholder url', 'https://gravatar.test/9' === ( $a['url'] ?? null ) );
$c->user_id = 6;
chk( 'avatar: comment of an unmapped user unchanged', ! isset( apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), $c )['url'] ) );
chk( 'avatar: unmapped int unchanged', ! isset( apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), 6 )['url'] ) );
chk( 'avatar: e-mail string unchanged', ! isset( apply_filters( 'pre_get_avatar_data', array( 'size' => 96 ), 'a@b.test' )['url'] ) );
$a = apply_filters( 'pre_get_avatar_data', array( 'size' => 96, 'url' => 'https://preset.test/a.png' ), 5 );
chk( 'avatar: a third-party preset URL of a mapped user is replaced by the placeholder avatar', 'https://gravatar.test/9' === $a['url'] );
$a = apply_filters( 'pre_get_avatar_data', array( 'size' => 96, 'url' => 'https://preset.test/a.png' ), 6 );
chk( 'avatar: the preset URL of an unmapped user stays', 'https://preset.test/a.png' === $a['url'] );

// oEmbed, with oembed_author @20 winning (site name)
jht_bl_setup( array( 'byline_placeholders' => true, 'oembed_author' => true ) );
$s = jpkcom_harden_trim_settings();
jht_bl_ctx( 'front' );
jpkcom_harden_trim_register_features( $s );
$data = array( 'author_name' => 'Real Five', 'author_url' => 'https://example.test/author/real-five/', 'title' => 't' );
$out  = apply_filters( 'oembed_response_data', $data, $post5, 600, 338 );
chk( 'oembed: with oembed_author the site name wins (placeholder @15, privacy @20)', 'Example Site' === $out['author_name'] );
jht_bl_on();
$out = apply_filters( 'oembed_response_data', $data, $post5, 600, 338 );
chk( 'oembed: mapped -> placeholder name and url', 'Redaktion' === $out['author_name'] && 'https://example.test/author/redaktion/' === $out['author_url'] );
$out = apply_filters( 'oembed_response_data', $data, $post6, 600, 338 );
chk( 'oembed: unmapped unchanged', 'Real Five' === $out['author_name'] );

// REST post (anonymous)
do_action( 'rest_api_init' );
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 50, 'author' => 5 ) );
$resp->add_link( 'author', 'https://example.test/wp-json/wp/v2/users/5', array( 'embeddable' => true ) );
jht_bl_ctx( 'rest_anon' );
$out = apply_filters( 'rest_prepare_post', $resp, $post5, new WP_REST_Request() );
chk( 'rest post (anon): author -> placeholder ID', 9 === $out->get_data()['author'] );
$links = $out->get_links();
chk( 'rest post (anon): author link -> placeholder', 1 === count( $links['author'] ) && 'https://example.test/wp-json/wp/v2/users/9' === $links['author'][0]['href'] && true === ( $links['author'][0]['attributes']['embeddable'] ?? null ) );
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 50, 'author' => 5 ) );
jht_bl_ctx( 'rest_auth' );
$out = apply_filters( 'rest_prepare_post', $resp, $post5, new WP_REST_Request() );
chk( 'rest post (authenticated): untouched', 5 === $out->get_data()['author'] );
jht_bl_ctx( 'rest_anon' );
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 60, 'author' => 6 ) );
chk( 'rest post (anon): unmapped untouched', 6 === apply_filters( 'rest_prepare_post', $resp, $post6, new WP_REST_Request() )->get_data()['author'] );
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 50 ) );
chk( 'rest post (anon): response without author (_fields) untouched', array( 'id' => 50 ) === apply_filters( 'rest_prepare_post', $resp, $post5, new WP_REST_Request() )->get_data() );

// REST query (anonymous)
jht_bl_ctx( 'rest_anon' );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 5, 6 ) ), new WP_REST_Request() );
chk( 'rest query (anon): a mapped ID is dropped from author__in', array( 6 ) === array_values( $q['author__in'] ) && ! isset( $q['post__in'] ) );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 6 ) ), new WP_REST_Request() );
chk( 'rest query (anon): unmapped list unchanged', array( 6 ) === $q['author__in'] );
$q = apply_filters( 'rest_post_query', array( 'orderby' => 'date' ), new WP_REST_Request() );
chk( 'rest query (anon): no author__in unchanged', array( 'orderby' => 'date' ) === $q );
$q = apply_filters( 'rest_post_query', array( 'author__not_in' => array( 5, 6 ) ), new WP_REST_Request() );
chk( 'rest query: a mapped ID leaves author__not_in, so excluding it changes nothing', array( 6 ) === array_values( $q['author__not_in'] ) );
jht_bl_ctx( 'rest_sub' );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 5 ) ), new WP_REST_Request() );
chk( 'rest query (subscriber): only mapped IDs -> no results through post__in, never author__in = 0', array( 0 ) === $q['post__in'] && empty( $q['author__in'] ) );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 9 ), 'author__not_in' => array() ), new WP_REST_Request() );
chk( 'rest query: a placeholder in author__in expands to itself plus its mapped users', array( 5, 9 ) === ( static function ( array $v ): array { sort( $v ); return $v; } )( $q['author__in'] ) );
$q = apply_filters( 'rest_post_query', array( 'author__not_in' => array( 9 ) ), new WP_REST_Request() );
chk( 'rest query: a placeholder in author__not_in expands to its mapped users too', array( 5, 9 ) === ( static function ( array $v ): array { sort( $v ); return $v; } )( $q['author__not_in'] ) );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 9, 6 ) ), new WP_REST_Request() );
chk( 'rest query: mixed list keeps unmapped users', array( 5, 6, 9 ) === ( static function ( array $v ): array { sort( $v ); return $v; } )( $q['author__in'] ) );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 5 ) ), new WP_REST_Request( 'GET', '/wp/v2/posts', array( 'context' => 'edit' ) ) );
chk( 'rest query: context=edit untouched', array( 5 ) === $q['author__in'] );
jht_bl_ctx( 'rest_auth' );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 5 ), 'author__not_in' => array( 5 ) ), new WP_REST_Request() );
chk( 'rest query (editor): untouched', array( 5 ) === $q['author__in'] && array( 5 ) === $q['author__not_in'] );

// REST users query, comments, usernumposts of a mapped user.
jht_bl_ctx( 'rest_anon' );
$u = apply_filters( 'rest_user_query', array( 'orderby' => 'name', 'exclude' => array( 6 ) ), new WP_REST_Request() );
chk( 'rest users (anon): mapped IDs added to exclude, the caller exclusion kept', in_array( 5, $u['exclude'], true ) && in_array( 6, $u['exclude'], true ) );
$u = apply_filters( 'rest_user_query', array( 'include' => array( 5, 6 ) ), new WP_REST_Request() );
chk( 'rest users (anon): mapped ID leaves an include list', array( 6 ) === array_values( $u['include'] ) );
jht_bl_ctx( 'rest_sub' );
chk( 'rest users (subscriber): mapped', in_array( 5, apply_filters( 'rest_user_query', array(), new WP_REST_Request() )['exclude'], true ) );
jht_bl_ctx( 'rest_auth' );
chk( 'rest users (editor): untouched', array() === apply_filters( 'rest_user_query', array(), new WP_REST_Request() ) );
jht_bl_ctx( 'rest_anon' );
chk( 'usernumposts: a mapped real user has 0 posts for visitors', '0' === apply_filters( 'get_usernumposts', '4', 5, 'post', true ) );
jht_bl_ctx( 'rest_auth' );
chk( 'usernumposts: a mapped real user unchanged for an editor', '4' === apply_filters( 'get_usernumposts', '4', 5, 'post', true ) );

jht_bl_ctx( 'rest_anon' );
$cm = new JhtBlComment();
$cm->user_id = 5;
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 1, 'author' => 5, 'author_url' => 'https://real.test', 'author_name' => 'Real Five', 'author_avatar_urls' => array( '96' => 'https://real.test/a.png' ) ) );
$resp->add_link( 'author', 'https://example.test/wp-json/wp/v2/users/5', array( 'embeddable' => true ) );
$out = apply_filters( 'rest_prepare_comment', $resp, $cm, new WP_REST_Request() );
chk( 'rest comment: author -> placeholder ID, avatar urls -> placeholder, author_name stays (documented leak)', 9 === $out->get_data()['author'] && 'https://gravatar.test/9?s=96' === $out->get_data()['author_avatar_urls']['96'] && 'Real Five' === $out->get_data()['author_name'] );
chk( 'rest comment: author_url -> placeholder user_url', 'https://ph.test' === $out->get_data()['author_url'] );
chk( 'rest comment: author link -> placeholder', 'https://example.test/wp-json/wp/v2/users/9' === $out->get_links()['author'][0]['href'] );
$cm->user_id = 6;
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 2, 'author' => 6 ) );
$cm->user_id = 5;
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 1, 'author' => 5 ) );
chk( 'rest comment: context=edit untouched', 5 === apply_filters( 'rest_prepare_comment', $resp, $cm, new WP_REST_Request( 'GET', '/wp/v2/comments', array( 'context' => 'edit' ) ) )->get_data()['author'] );
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 50, 'author' => 5 ) );
chk( 'rest post: context=edit untouched', 5 === apply_filters( 'rest_prepare_post', $resp, $post5, new WP_REST_Request( 'GET', '/wp/v2/posts', array( 'context' => 'edit' ) ) )->get_data()['author'] );
$cm->user_id = 6;
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 2, 'author' => 6 ) );
chk( 'rest comment: unmapped untouched', 6 === apply_filters( 'rest_prepare_comment', $resp, $cm, new WP_REST_Request() )->get_data()['author'] );
$cm->user_id = 5;
jht_bl_ctx( 'rest_auth' );
$resp = new WP_REST_Response();
$resp->set_data( array( 'id' => 1, 'author' => 5 ) );
chk( 'rest comment (editor): untouched', 5 === apply_filters( 'rest_prepare_comment', $resp, $cm, new WP_REST_Request() )->get_data()['author'] );

// usernumposts
jht_bl_ctx( 'front' );
chk( 'usernumposts: placeholder -> own plus mapped users count', '5' === apply_filters( 'get_usernumposts', '1', 9, 'post', true ) );
chk( 'usernumposts: a mapped real user counts 0 (R21)', '0' === apply_filters( 'get_usernumposts', '4', 5, 'post', true ) );
chk( 'usernumposts: unmapped real user unchanged', '2' === apply_filters( 'get_usernumposts', '2', 6, 'post', true ) );
jht_bl_ctx( 'admin' );
chk( 'usernumposts: admin untouched', '1' === apply_filters( 'get_usernumposts', '1', 9, 'post', true ) );
jht_bl_ctx( 'front' );

// modified author: by the incoming display name, not by the global post
$GLOBALS['jht_cur_post'] = $post6;
chk( 'modified author: the name of a mapped user -> placeholder name (global post is another one)', 'Redaktion' === apply_filters( 'the_modified_author', 'Real Five' ) );
chk( 'modified author: the name of an unmapped user unchanged', 'Real Six' === apply_filters( 'the_modified_author', 'Real Six' ) );
chk( 'modified author: empty name unchanged', '' === apply_filters( 'the_modified_author', '' ) );
jht_bl_ctx( 'admin' );
chk( 'modified author: admin unchanged', 'Real Five' === apply_filters( 'the_modified_author', 'Real Five' ) );
jht_bl_ctx( 'front' );

// comment_class
$c          = new JhtBlComment();
$c->user_id = 5;
$cls        = apply_filters( 'comment_class', array( 'comment', 'byuser', 'comment-author-real-five', 'bypostauthor', 'even' ), array(), '1', $c, $post5 );
chk( 'comment_class: mapped drops bypostauthor and comment-author-<nicename>', array( 'comment', 'byuser', 'even' ) === array_values( $cls ) );
$cls = apply_filters( 'comment_class', array( 'comment', 'byuser', 'comment-author-5', 'bypostauthor' ), array(), '1', $c, $post5 );
chk( 'comment_class: mapped also drops the comment-author-<user_id> fallback class', array( 'comment', 'byuser' ) === array_values( $cls ) );
$c->user_id = 6;
$in         = array( 'comment', 'byuser', 'comment-author-real-six', 'bypostauthor' );
chk( 'comment_class: unmapped unchanged', $in === apply_filters( 'comment_class', $in, array(), '1', $c, $post6 ) );
$c->user_id = 0;
chk( 'comment_class: guest comment unchanged', $in === apply_filters( 'comment_class', $in, array(), '1', $c, $post6 ) );

// get_comment_author_url: core stored the real user_url in comment_author_url at submission (comment.php:4201).
chk( 'comment author url: hooked while the byline rewrite is on', false !== has_filter( 'get_comment_author_url', 'jpkcom_harden_trim_byline_comment_author_url' ) );
$c->user_id = 5;
chk( 'comment author url: a mapped commenter links the placeholder user_url', 'https://ph.test' === apply_filters( 'get_comment_author_url', 'https://real.test', '1', $c ) );
$GLOBALS['jht_users'][9]['user_url'] = '';
chk( 'comment author url: a placeholder without user_url gives an empty URL', '' === apply_filters( 'get_comment_author_url', 'https://real.test', '1', $c ) );
$GLOBALS['jht_users'][9]['user_url'] = 'https://ph.test';
$c->user_id = 6;
chk( 'comment author url: an unmapped commenter unchanged', 'https://six.test' === apply_filters( 'get_comment_author_url', 'https://six.test', '1', $c ) );
$c->user_id = 0;
chk( 'comment author url: a guest comment unchanged', 'https://guest.test' === apply_filters( 'get_comment_author_url', 'https://guest.test', '1', $c ) );
chk( 'comment author url: no comment object unchanged', 'https://x.test' === apply_filters( 'get_comment_author_url', 'https://x.test', 0, null ) );
$c->user_id = 5;
jht_bl_ctx( 'admin' );
chk( 'comment author url: admin screens unchanged', 'https://real.test' === apply_filters( 'get_comment_author_url', 'https://real.test', '1', $c ) );
jht_bl_ctx( 'front' );

// list authors: mapped users leave the list, include/exclude rule of Task 5 kept
$GLOBALS['jht_post_counts'] = array( 5 => 4, 6 => 2, 9 => 1 );
jpkcom_harden_trim_hidden_author_ids( true );
$args = apply_filters( 'wp_list_authors_args', array( 'exclude' => array( 6 ) ), array( 'hide_empty' => true ) );
chk( 'list authors: mapped ID is excluded, caller exclusion kept', in_array( 5, $args['exclude'], true ) && in_array( 6, $args['exclude'], true ) );
$args = apply_filters( 'wp_list_authors_args', array( 'include' => array( 5, 6 ) ), array( 'hide_empty' => true ) );
chk( 'list authors: mapped ID leaves an include list', array( 6 ) === array_values( $args['include'] ) && ! isset( $args['exclude'] ) );
$args = apply_filters( 'wp_list_authors_args', array( 'include' => array( 5 ) ), array( 'hide_empty' => true ) );
chk( 'list authors: an include that ends up empty never lists everybody', array( 0 ) === array_values( $args['include'] ) );

// The byline callback on its own: Task 5's callback sees a public archive, ours still excludes the mapped user.
add_filter( 'jpkcom_harden_trim_author_archive_public', static fn() => true );
jpkcom_harden_trim_hidden_author_ids( true );
$args = apply_filters( 'wp_list_authors_args', array(), array( 'hide_empty' => true ) );
chk( 'list authors: with a public archive the byline callback alone still excludes the mapped user', array( 5 ) === array_values( $args['exclude'] ?? array() ) );
jht_bl_ctx( 'admin' );
chk( 'list authors: not in the admin', array() === apply_filters( 'wp_list_authors_args', array(), array( 'hide_empty' => true ) ) );
jht_bl_ctx( 'front' );
remove_filter( 'jpkcom_harden_trim_author_archive_public', $GLOBALS['jht_hooks']['jpkcom_harden_trim_author_archive_public'][10][0] );

// Contexts: nothing changes where the rewrite does not apply.
foreach ( array( 'admin', 'rest_auth', 'ajax_auth' ) as $ctx ) {
	jht_bl_ctx( $ctx );
	$GLOBALS['authordata'] = get_userdata( 5 );
	do_action( 'the_post', $post5 );
	chk( "context $ctx: the_post leaves authordata", 5 === (int) $GLOBALS['authordata']->ID );
	chk( "context $ctx: author field unchanged", 'Real Five' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
	chk( "context $ctx: author_link unchanged", 'https://example.test/author/real-five/' === get_author_posts_url( 5 ) );
	chk( "context $ctx: post_author unchanged", '5' === apply_filters( 'post_author', '5', 50, 'display' ) );
	chk( "context $ctx: avatar unchanged", ! isset( apply_filters( 'pre_get_avatar_data', array(), 5 )['url'] ) );
}
jht_bl_ctx( 'cron' );
chk( 'cron: author field unchanged', 'Real Five' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
jht_bl_ctx( 'rest_sub' );
chk( 'subscriber REST: author field mapped', 'Redaktion' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
jht_bl_ctx( 'ajax_sub' );
chk( 'subscriber AJAX: author field mapped', 'Redaktion' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
jht_bl_ctx( 'front_editor' );
chk( 'internal REST during a front-end render for a logged-in editor: mapped', 'Redaktion' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
jht_bl_ctx( 'ajax_anon' );
chk( 'logged-out AJAX: author field mapped', 'Redaktion' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
jht_bl_ctx( 'rest_anon' );
chk( 'anonymous REST: author field mapped', 'Redaktion' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
jht_bl_ctx( 'front_auth' );
chk( 'logged-in front end: author field mapped', 'Redaktion' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );

// Fallback: placeholder lost its marker or is deleted.
jht_bl_ctx( 'front' );
delete_user_meta( 9, 'jpkcom_harden_trim_placeholder' );
chk( 'lost marker: field unchanged', 'Real Five' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
chk( 'lost marker: link unchanged', 'https://example.test/author/real-five/' === get_author_posts_url( 5 ) );
chk( 'lost marker: post_author unchanged', '5' === apply_filters( 'post_author', '5', 50, 'display' ) );
chk( 'lost marker: avatar unchanged', ! isset( apply_filters( 'pre_get_avatar_data', array(), 5 )['url'] ) );
$GLOBALS['authordata'] = get_userdata( 5 );
do_action( 'the_post', $post5 );
chk( 'lost marker: the_post leaves authordata', 5 === (int) $GLOBALS['authordata']->ID );
update_user_meta( 9, 'jpkcom_harden_trim_placeholder', '1' );
unset( $GLOBALS['jht_users'][9] );
chk( 'deleted placeholder: field unchanged', 'Real Five' === apply_filters( 'get_the_author_display_name', 'Real Five', 5, false ) );
$GLOBALS['authordata'] = get_userdata( 5 );
do_action( 'the_post', $post5 );
chk( 'deleted placeholder: the_post leaves authordata', 5 === (int) $GLOBALS['authordata']->ID );

// Interplay with the link removal of hidden authors (Task 5).

/** What get_the_author_posts_link() builds for the global authordata. */
function jht_bl_posts_link(): string {
	global $authordata;

	$id   = (int) apply_filters( 'get_the_author_ID', $authordata->ID, $authordata->ID, false );
	$name = (string) apply_filters( 'get_the_author_display_name', $authordata->display_name, $authordata->ID, false );

	return (string) apply_filters( 'the_author_posts_link', '<a href="' . get_author_posts_url( $id ) . '">' . $name . '</a>', $name, '' );
}

jht_bl_on();
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '1' );
jpkcom_harden_trim_hidden_author_ids( true );
$GLOBALS['authordata'] = get_userdata( 5 );
do_action( 'the_post', $post5 );
$html = jht_bl_posts_link();
chk( 'posts link, page on, after the_post: kept, points to the placeholder archive', str_contains( haystack: $html, needle: 'href="https://example.test/author/redaktion/"' ) && str_contains( haystack: $html, needle: '>Redaktion<' ) );
chk( 'posts link, page on: the real slug and name never appear', ! str_contains( haystack: $html, needle: 'real-five' ) && ! str_contains( haystack: $html, needle: 'Real Five' ) );
$GLOBALS['authordata'] = get_userdata( 5 );
$html = jht_bl_posts_link();
chk( 'posts link, page on, authordata still the real user: kept via the placeholder', str_contains( haystack: $html, needle: 'href="https://example.test/author/redaktion/"' ) && ! str_contains( haystack: $html, needle: 'real-five' ) );

jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '' );
jpkcom_harden_trim_author_public_for( 0, true );
jpkcom_harden_trim_hidden_author_ids( true );
$GLOBALS['authordata'] = get_userdata( 5 );
do_action( 'the_post', $post5 );
$html = jht_bl_posts_link();
chk( 'posts link, page off: unwrapped to the placeholder name', 'Redaktion' === $html );
$GLOBALS['authordata'] = get_userdata( 5 );
$html = jht_bl_posts_link();
chk( 'posts link, page off, authordata still the real user: unwrapped, no real slug or name', 'Redaktion' === $html );

// Author blocks.
$GLOBALS['jht_posts'][50] = array( 'post_author' => '5' );
$block                    = (object) array( 'context' => array( 'postId' => 50 ) );
$parsed                   = array( 'blockName' => 'core/post-author', 'attrs' => array() );
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '1' );
jpkcom_harden_trim_author_public_for( 0, true );
jpkcom_harden_trim_hidden_author_ids( true );
$content = '<div><a href="https://example.test/author/redaktion/">Redaktion</a></div>';
chk( 'author block, page on: link to the placeholder archive kept', $content === jpkcom_harden_trim_filter_author_block_link( $content, $parsed, $block ) );
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '' );
jpkcom_harden_trim_author_public_for( 0, true );
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'author block, page off: link unwrapped', '<div>Redaktion</div>' === jpkcom_harden_trim_filter_author_block_link( $content, $parsed, $block ) );
$avatar = array( 'blockName' => 'core/avatar', 'attrs' => array( 'userId' => 5 ) );
$ablock = (object) array( 'context' => array() );
$img    = '<div><a href="https://example.test/author/redaktion/"><img src="x"></a></div>';
chk( 'avatar block with the real userId, page off: link to the placeholder archive unwrapped', '<div><img src="x"></div>' === jpkcom_harden_trim_filter_author_block_link( $img, $avatar, $ablock ) );
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '1' );
jpkcom_harden_trim_author_public_for( 0, true );
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'avatar block with the real userId, page on: link kept', $img === jpkcom_harden_trim_filter_author_block_link( $img, $avatar, $ablock ) );


// ---------------------------------------------------------------------------
// Task 12: placeholder archive query, wp_list_authors counts, sitemap provider.
// ---------------------------------------------------------------------------

if ( ! function_exists( function: 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return (int) ( $GLOBALS['jht_user_id'] ?? 0 );
	}
}
if ( ! function_exists( function: 'status_header' ) ) {
	function status_header( int $code, string $description = '' ): void {
		$GLOBALS['jht_status'] = $code;
	}
}
if ( ! function_exists( function: 'nocache_headers' ) ) {
	function nocache_headers(): void {
		$GLOBALS['jht_nocache'] = true;
	}
}
if ( ! function_exists( function: 'get_private_posts_cap_sql' ) ) {
	function get_private_posts_cap_sql( $post_type ): string {
		return "post_type = '" . $post_type . "'";
	}
}
if ( ! function_exists( function: 'wp_sitemaps_get_max_urls' ) ) {
	function wp_sitemaps_get_max_urls( $object_type = '' ): int {
		return (int) ( $GLOBALS['jht_sitemap_max'] ?? 2000 );
	}
}
if ( ! function_exists( function: 'wp_register_sitemap_provider' ) ) {
	function wp_register_sitemap_provider( string $name, WP_Sitemaps_Provider $provider ): bool {
		$GLOBALS['jht_sitemap_providers'][ $name ] = $provider;
		return true;
	}
}
if ( ! class_exists( class: 'WP_Sitemaps_Provider' ) ) {
	// As core 7.2 (wp-includes/sitemaps/class-wp-sitemaps-provider.php:18, :48, :58).
	abstract class WP_Sitemaps_Provider {
		protected $name        = '';
		protected $object_type = '';

		abstract public function get_url_list( $page_num, $object_subtype = '' );

		abstract public function get_max_num_pages( $object_subtype = '' );
	}
}

/** A wpdb whose posts count query reads the stubbed per-author counts. */
class JhtBlWpdb extends JhtWpdbPrefix {
	public string $posts = 'wp_posts';
	public int $queries  = 0;

	/** @return list<object> */
	public function get_results( string $sql ): array {
		++$this->queries;
		$rows = array();
		foreach ( $GLOBALS['jht_post_counts'] as $author => $count ) {
			$rows[] = (object) array( 'post_author' => (string) $author, 'count' => (string) $count );
		}
		return $rows;
	}
}
$GLOBALS['wpdb'] = new JhtBlWpdb();

/** A main query with the query-var accessors of core's WP_Query. */
class JhtPhQuery extends WP_Query {
	/** @var array<string,mixed> */
	public array $query_vars = array();
	public bool $main        = true;

	/** @param array<string,mixed> $vars Query vars. */
	public function __construct( array $vars = array(), bool $main = true ) {
		$this->query_vars = $vars + array( 'author' => '', 'author_name' => '', 'author__in' => array(), 'author__not_in' => array(), 'post__in' => array() );
		$this->main       = $main;
	}

	public function get( $key, $default_value = '' ) {
		return $this->query_vars[ $key ] ?? $default_value;
	}

	public function set( $key, $value ): void {
		$this->query_vars[ $key ] = $value;
	}

	public function is_main_query(): bool {
		return $this->main;
	}
}

/** Setup: byline on, placeholder 9 with the page flag, user 5 mapped to it. */
function jht_ph_on( bool $flag = true, array $settings = array( 'byline_placeholders' => true, 'sitemap_users' => false ) ): void {
	jht_bl_on( $settings );
	jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', $flag ? '1' : '' );
	jpkcom_harden_trim_author_public_for( 0, true );
	jpkcom_harden_trim_hidden_author_ids( true );
	jpkcom_harden_trim_byline_mapped_ids( true );
}

jht_ph_on();
chk( 'archive query is registered on pre_get_posts', false !== has_action( 'pre_get_posts', 'jpkcom_harden_trim_placeholder_archive_query' ) );
chk( 'list-authors counts and sitemap init are registered', false !== has_filter( 'pre_wp_list_authors_post_counts_query', 'jpkcom_harden_trim_placeholders_post_counts' ) && false !== has_action( 'init', 'jpkcom_harden_trim_register_placeholder_sitemap' ) );
$s = jht_bl_setup( array() );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'default settings: none of the three is registered', false === has_action( 'pre_get_posts' ) && false === has_filter( 'pre_wp_list_authors_post_counts_query' ) && false === has_action( 'init' ) );

if ( function_exists( function: 'jpkcom_harden_trim_placeholder_archive_query' ) ) {
	jht_ph_on();
	$q = new JhtPhQuery( array( 'author' => '9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'archive: author__in is the mapped users, author_name empty, author the placeholder', array( 5 ) === $q->get( 'author__in' ) && '' === $q->get( 'author_name' ) && '9' === (string) $q->get( 'author' ) );
	chk( 'archive: no no-results side effect while users are mapped', array() === $q->get( 'post__in' ) );

	$q = new JhtPhQuery( array( 'author_name' => 'redaktion' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'archive by slug: author_name cleared, author set to the placeholder (queried object stays it), author__in mapped', '' === $q->get( 'author_name' ) && '9' === (string) $q->get( 'author' ) && array( 5 ) === $q->get( 'author__in' ) );

	$q = new JhtPhQuery( array( 'author' => '9', 's' => 'x' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'filtered listing (?author=9&s=x) is rewritten too', array( 5 ) === $q->get( 'author__in' ) && 'x' === $q->get( 's' ) );

	$q = new JhtPhQuery( array( 'author' => '9' ), false );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'a secondary query is untouched', array() === $q->get( 'author__in' ) );

	$q = new JhtPhQuery( array( 'author' => '6' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'a real author query is untouched', array() === $q->get( 'author__in' ) && '6' === (string) $q->get( 'author' ) );

	$q = new JhtPhQuery( array() );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'a query without an author constraint is untouched', array() === $q->get( 'author__in' ) && array() === $q->get( 'post__in' ) );

	$q = new JhtPhQuery( array( 'author' => '6,9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'real and placeholder in one list: the mapped users are added, no empty result', array( 5 ) === $q->get( 'author__in' ) && array() === $q->get( 'post__in' ) );

	$q = new JhtPhQuery( array( 'author' => '-9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'excluding the placeholder excludes its mapped users', array( 5 ) === $q->get( 'author__not_in' ) );

	jht_bl_ctx( 'admin' );
	$q = new JhtPhQuery( array( 'author' => '9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'where the byline does not apply (admin): untouched', array() === $q->get( 'author__in' ) );
	jht_bl_ctx( 'front' );

	jht_bl_ctx( 'front_editor' );
	$q = new JhtPhQuery( array( 'author' => '9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'front end for an editor: rewritten as for everyone', array( 5 ) === $q->get( 'author__in' ) );
	jht_bl_ctx( 'front' );

	jht_ph_on( false );
	$q = new JhtPhQuery( array( 'author' => '9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'no page flag: query untouched', array() === $q->get( 'author__in' ) );
	$q = new JhtPhQuery( array( 'author_name' => 'redaktion' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'no page flag, by slug: author_name stays', 'redaktion' === $q->get( 'author_name' ) );

	// Without the flag the Task 4 gate answers 404 first.
	unset( $GLOBALS['jht_status'], $GLOBALS['jht_nocache'] );
	$GLOBALS['wp']       = (object) array( 'query_vars' => array( 'author' => '9' ) );
	$GLOBALS['wp_query'] = jht_query_with_posts( array( 'is_author' => true ) );
	jpkcom_harden_trim_author_archive_gate();
	chk( 'no page flag: the archive gate answers 404', true === $GLOBALS['wp_query']->is_404 && 404 === ( $GLOBALS['jht_status'] ?? 0 ) );

	jht_ph_on();
	unset( $GLOBALS['jht_status'] );
	$GLOBALS['wp']       = (object) array( 'query_vars' => array( 'author' => '9' ) );
	$GLOBALS['wp_query'] = jht_query_with_posts( array( 'is_author' => true ) );
	jpkcom_harden_trim_author_archive_gate();
	chk( 'page flag on: the gate lets the archive through', false === $GLOBALS['wp_query']->is_404 );

	// No mapped user: no author 0 side effect.
	jht_ph_on();
	jpkcom_harden_trim_set_user_flag( 5, 'jpkcom_harden_trim_byline', '' );
	jpkcom_harden_trim_byline_mapped_ids( true );
	$q = new JhtPhQuery( array( 'author' => '9' ) );
	jpkcom_harden_trim_placeholder_archive_query( $q );
	chk( 'nobody mapped: no results through post__in, never author__in = 0', array( 0 ) === $q->get( 'post__in' ) && array() === $q->get( 'author__in' ) && '9' === (string) $q->get( 'author' ) );
}

// wp_list_authors counts.

jht_ph_on();
$GLOBALS['jht_post_counts'] = array( 5 => 4, 6 => 2, 9 => 0 );
$GLOBALS['wpdb']->queries   = 0;
if ( function_exists( function: 'jpkcom_harden_trim_placeholders_post_counts' ) ) {
	$counts = apply_filters( 'pre_wp_list_authors_post_counts_query', false, array() );
	chk( 'list authors: the flagged placeholder counts its mapped users\' posts', is_array( $counts ) && 4 === (int) ( $counts[9] ?? 0 ) );
	chk( 'list authors: real authors keep their counts, one query', 4 === (int) ( $counts[5] ?? -1 ) && 2 === (int) ( $counts[6] ?? -1 ) && 1 === $GLOBALS['wpdb']->queries );

	jht_ph_on( false );
	chk( 'list authors: no page flag, core computes (false)', false === apply_filters( 'pre_wp_list_authors_post_counts_query', false, array() ) );

	jht_ph_on();
	$prior = array( 5 => 10, 9 => 1 );
	$out   = jpkcom_harden_trim_placeholders_post_counts( $prior, array() );
	chk( 'list authors: another plugin\'s counts are the base, not recomputed', is_array( $out ) && 11 === (int) $out[9] && 10 === (int) $out[5] );

	jht_bl_ctx( 'admin' );
	chk( 'list authors: not where the byline does not apply', false === apply_filters( 'pre_wp_list_authors_post_counts_query', false, array() ) );
	jht_bl_ctx( 'front' );
}

// Sitemap provider.

jht_ph_on();
$GLOBALS['jht_sitemap_providers'] = array();
do_action( 'init' );
chk( 'sitemap: registered as jhtbylines while placeholders are on', isset( $GLOBALS['jht_sitemap_providers']['jhtbylines'] ) && $GLOBALS['jht_sitemap_providers']['jhtbylines'] instanceof WP_Sitemaps_Provider );
$prov = $GLOBALS['jht_sitemap_providers']['jhtbylines'] ?? null;
chk( 'sitemap: the class has the announced name', is_object( $prov ) && 'jpkcom_harden_trim_placeholders_sitemap_provider' === get_class( $prov ) );

jht_ph_on( true, array( 'byline_placeholders' => true, 'sitemap_users' => true ) );
$GLOBALS['jht_sitemap_providers'] = array();
do_action( 'init' );
chk( 'sitemap: not registered while sitemap_users is on', array() === $GLOBALS['jht_sitemap_providers'] );

$s = jht_bl_setup( array( 'byline_placeholders' => true ) );
add_filter( 'jpkcom_harden_trim_authors_paused', static fn() => true );
jpkcom_harden_trim_register_authors_features( $s );
$GLOBALS['jht_sitemap_providers'] = array();
do_action( 'init' );
chk( 'sitemap: not registered while paused', array() === $GLOBALS['jht_sitemap_providers'] );

if ( is_object( $prov ) ) {
	jht_ph_on();
	$GLOBALS['jht_post_counts'] = array( 5 => 4, 6 => 2, 9 => 0 );
	$GLOBALS['jht_sitemap_providers'] = array();
	do_action( 'init' );
	$prov = $GLOBALS['jht_sitemap_providers']['jhtbylines'];
	$list = $prov->get_url_list( 1 );
	chk( 'sitemap: lists the flagged placeholder with posts through its mapped users', array( array( 'loc' => 'https://example.test/author/redaktion/' ) ) === $list );
	chk( 'sitemap: one page', 1 === $prov->get_max_num_pages() );

	// A second placeholder with the flag but without mapped users with posts, a third without the flag.
	jht_add_user( array( 'ID' => 10, 'user_login' => 'ph10', 'user_nicename' => 'leer', 'display_name' => 'Leer' ) );
	update_user_meta( 10, 'jpkcom_harden_trim_placeholder', '1' );
	jpkcom_harden_trim_set_user_flag( 10, 'jpkcom_harden_trim_placeholder_page', '1' );
	jht_add_user( array( 'ID' => 11, 'user_login' => 'ph11', 'user_nicename' => 'ohne', 'display_name' => 'Ohne' ) );
	update_user_meta( 11, 'jpkcom_harden_trim_placeholder', '1' );
	jht_add_user( array( 'ID' => 7, 'user_login' => 'real7', 'user_nicename' => 'real-seven', 'display_name' => 'Real Seven' ) );
	jpkcom_harden_trim_set_user_flag( 7, 'jpkcom_harden_trim_byline', '11' );
	$GLOBALS['jht_post_counts'][7] = 3;
	$GLOBALS['jht_sitemap_providers'] = array();
	do_action( 'init' );
	$list = $GLOBALS['jht_sitemap_providers']['jhtbylines']->get_url_list( 1 );
	chk( 'sitemap: exactly the flagged placeholders that have posts', array( array( 'loc' => 'https://example.test/author/redaktion/' ) ) === $list );

	$GLOBALS['jht_post_counts'][5] = 0;
	$GLOBALS['jht_sitemap_providers'] = array();
	do_action( 'init' );
	chk( 'sitemap: a placeholder whose mapped users have no posts is not listed', array() === $GLOBALS['jht_sitemap_providers']['jhtbylines']->get_url_list( 1 ) && 0 === $GLOBALS['jht_sitemap_providers']['jhtbylines']->get_max_num_pages() );

	$GLOBALS['jht_post_counts'][5] = 4;
	$GLOBALS['jht_get_users_args'] = array();
	$GLOBALS['jht_sitemap_providers'] = array();
	do_action( 'init' );
	$prov = $GLOBALS['jht_sitemap_providers']['jhtbylines'];
	$prov->get_max_num_pages();
	$prov->get_url_list( 1 );
	chk( 'sitemap: the id list is built once per request (max pages and list share it)', count( $GLOBALS['jht_get_users_args'] ) <= 3 );
}

// The abilities core/users-query and core/content-query (WordPress 7.2) run their queries
// directly. The two runners below fire the hooks in core's order (class-wp-ability.php:1019-1108,
// abilities/class-wp-abilities-users.php:176, class-wp-abilities-content.php:401).

/** One entry of the posts table for the content runner. */
function jht_ab_post( int $id, int $author ): WP_Post {
	$post              = new JhtBlPost( $id, 'post' );
	$post->post_author = $author;
	return $post;
}

/**
 * core/users-query: the IDs found. `$where` holds WP_User_Query vars.
 *
 * @return int[]|WP_Error
 */
function jht_ab_users( array $where = array(), bool $allowed = true, bool $fails = false ) {
	if ( ! $allowed ) {
		return new WP_Error( 'ability_invalid_permissions' );
	}
	do_action( 'wp_before_execute_ability', 'core/users-query', $where, null );
	$query             = new stdClass();
	$query->query_vars = $where + array( 'include' => array(), 'exclude' => array(), 'has_published_posts' => array( 'post' ) );
	do_action( 'pre_get_users', $query );
	$vars = array_filter( $query->query_vars );
	$rows = array_map( static fn( int $id ): array => array( 'id' => $id ), jht_filter_user_ids( $vars ) );
	$out  = $fails ? new WP_Error( 'failed' ) : array( 'items' => $rows, 'pagination' => array( 'total' => count( $rows ), 'total_pages' => 1 ) );
	$out  = apply_filters( 'wp_ability_execute_result', $out, 'core/users-query', $where, null );
	return $out instanceof WP_Error ? $out : array_column( $out['items'], 'id' );
}

/**
 * core/content-query over posts 501 (author 5, mapped), 502 (author 6) and 503 (author 9, the placeholder).
 *
 * @param array<string,int> $args   `author` as the ability passes it to WP_Query.
 * @param string[]          $fields Requested row keys: id, author.id, author.name, author.slug.
 * @param int[]             $skip   Posts the ability leaves out of the rows.
 * @param callable|null     $render Runs while the first post is set up.
 */
function jht_ab_content( array $args = array(), array $fields = array( 'id', 'author.id', 'author.name', 'author.slug' ), array $skip = array(), ?callable $render = null ): array {
	do_action( 'wp_before_execute_ability', 'core/content-query', $args, null );
	$query = new JhtPhQuery( $args, false );
	do_action( 'pre_get_posts', $query );
	$in = array() !== $query->get( 'author__in' ) ? $query->get( 'author__in' ) : array_filter( array( (int) $query->get( 'author' ) ) );
	$db = array( 501 => 5, 502 => 6, 503 => 9 );
	if ( array() !== $query->get( 'post__in' ) ) {
		$db = array_intersect_key( $db, array_flip( $query->get( 'post__in' ) ) );
	}
	if ( array() !== $in ) {
		$db = array_intersect( $db, $in );
	}
	$posts = apply_filters( 'the_posts', array_map( 'jht_ab_post', array_keys( $db ), $db ), $query );
	$items = array();
	foreach ( $posts as $post ) {
		if ( in_array( $post->ID, $skip, true ) ) {
			continue;
		}
		do_action( 'the_post', $post, $query );
		if ( null !== $render ) {
			$render();
			$render = null;
		}
		$user  = get_userdata( $post->post_author );
		$row   = array( 'id' => $post->ID );
		$full  = array( 'id' => $post->post_author, 'name' => $user->display_name, 'slug' => $user->user_nicename );
		foreach ( $full as $key => $value ) {
			if ( in_array( 'author.' . $key, $fields, true ) ) {
				$row['author'][ $key ] = $value;
			}
		}
		if ( ! in_array( 'id', $fields, true ) ) {
			unset( $row['id'] );
		}
		$items[] = $row;
	}
	return apply_filters( 'wp_ability_execute_result', array( 'items' => $items, 'pagination' => array( 'total' => count( $posts ), 'total_pages' => 1 ) ), 'core/content-query', $args, null );
}

/** Whether a query filter of a run is still registered. */
function jht_ab_left(): bool {
	return false !== has_filter( 'pre_get_users' ) || false !== has_filter( 'the_posts' ) || false !== has_filter( 'pre_get_posts', 'jpkcom_harden_trim_byline_ability_content' ) || 0 === has_filter( 'the_post' );
}

jht_bl_on();
jht_bl_ctx( 'rest_sub' );
chk( 'ability users (subscriber): the mapped author is not listed', array( 6, 9 ) === jht_ab_users() );
chk( 'ability users: where.ids with the mapped author finds nobody', array() === jht_ab_users( array( 'include' => array( 5 ) ) ) );
chk( 'ability users: where.ids keeps the others', array( 6 ) === jht_ab_users( array( 'include' => array( 5, 6 ) ) ) );
chk( 'ability users: no filter left after the run', ! jht_ab_left() );
jht_ab_users( array(), true, true );
chk( 'ability users: no filter left after a failed run', ! jht_ab_left() );
jht_ab_users( array(), false );
chk( 'ability users: an early exit leaves no filter', ! jht_ab_left() );
do_action( 'wp_before_execute_ability', 'core/users-query', array(), null );
$GLOBALS['jht_ab_slugs']             = new stdClass();
$GLOBALS['jht_ab_slugs']->query_vars = array( 'nicename__in' => array( 'real-five' ), 'include' => array(), 'exclude' => '' );
do_action( 'pre_get_users', $GLOBALS['jht_ab_slugs'] );
chk( 'ability users: where.slugs keeps the slug list and excludes the mapped author', array( 'real-five' ) === $GLOBALS['jht_ab_slugs']->query_vars['nicename__in'] && array( 5 ) === array_values( (array) $GLOBALS['jht_ab_slugs']->query_vars['exclude'] ) );
apply_filters( 'wp_ability_execute_result', array(), 'core/users-query', array(), null );
do_action( 'wp_before_execute_ability', 'core/get-site-info', array(), null );
chk( 'another ability arms nothing', ! jht_ab_left() );

$names = static fn( array $r ): array => array_map( static fn( array $i ): array => array_values( $i['author'] ), $r['items'] );
$ph    = array( 9, 'Redaktion', 'redaktion' );
$six   = array( 6, 'Real Six', 'real-six' );
chk( 'ability content (subscriber): the mapped author is shown as the placeholder', array( $ph, $six, $ph ) === $names( jht_ab_content() ) );
chk( 'ability content: where.author with the mapped author finds nothing', array() === jht_ab_content( array( 'author' => 5 ) )['items'] );
chk( 'ability content: where.author with the placeholder finds its mapped users\' posts', array( 501, 503 ) === array_column( jht_ab_content( array( 'author' => 9 ) )['items'], 'id' ) );
chk( 'ability content: where.author with an unmapped author', array( 502 ) === array_column( jht_ab_content( array( 'author' => 6 ) )['items'], 'id' ) );
chk( 'ability content: only the requested author keys are in the row', array( array( 'slug' => 'redaktion' ), array( 'slug' => 'real-six' ), array( 'slug' => 'redaktion' ) ) === array_column( jht_ab_content( array(), array( 'author.slug' ) )['items'], 'author' ) );
chk( 'ability content: a row whose author cannot be told names nobody', array( array( 'name' => null ), array( 'name' => null ) ) === array_column( jht_ab_content( array(), array( 'author.name' ), array( 502 ) )['items'], 'author' ) );
chk( 'ability content: with the author ID a skipped row does not matter', array( array( 6, 'Real Six' ), array( 9, 'Redaktion' ) ) === $names( jht_ab_content( array(), array( 'author.id', 'author.name' ), array( 501 ) ) ) );
chk( 'ability content: rows without an author are left alone', array( array( 'id' => 501 ), array( 'id' => 502 ), array( 'id' => 503 ) ) === jht_ab_content( array(), array( 'id' ) )['items'] );
$seen = null;
jht_ab_content( array(), array( 'id' ), array(), static function () use ( &$seen ): void {
	$inner = new JhtPhQuery( array( 'author' => 5 ), false );
	do_action( 'pre_get_posts', $inner );
	$seen = $inner->get( 'author' );
} );
chk( 'ability content: a query inside the rendered content is not changed', 5 === $seen );
$nested = jht_ab_content( array(), array( 'author.name' ), array(), static function (): void {
	jht_ab_content( array( 'author' => 6 ) );
} );
chk( 'ability content: a run inside another one leaks no real name', ! str_contains( (string) json_encode( $nested ), 'Real Five' ) );
chk( 'ability content: no filter left after the run', ! jht_ab_left() );

jht_bl_ctx( 'rest_auth' );
chk( 'ability users (editor): untouched', array( 5, 6, 9 ) === jht_ab_users() );
chk( 'ability content (editor): untouched', array( array( 5, 'Real Five', 'real-five' ), $six, $ph ) === $names( jht_ab_content() ) );
chk( 'ability content (editor): where.author is the real author', array( 501 ) === array_column( jht_ab_content( array( 'author' => 5 ) )['items'], 'id' ) );
jpkcom_harden_trim_set_user_flag( 5, 'jpkcom_harden_trim_byline', '' );
jpkcom_harden_trim_byline_mapped_ids( true );
jht_bl_ctx( 'rest_sub' );
chk( 'ability content: nobody mapped, untouched', array( 5, 'Real Five', 'real-five' ) === $names( jht_ab_content() )[0] );

// The avatar block of a comment links the stored comment_author_url, past get_comment_author_url.
jht_bl_on();
$GLOBALS['jht_comments'] = array( 71 => new JhtBlComment(), 72 => new JhtBlComment() );
$GLOBALS['jht_comments'][71]->user_id = 5;
$GLOBALS['jht_comments'][72]->user_id = 6;
$avatar = static fn( int $comment, string $html ): mixed => apply_filters( 'render_block_core/avatar', $html, array( 'blockName' => 'core/avatar', 'attrs' => array( 'isLink' => true ) ), (object) array( 'context' => array( 'commentId' => $comment ) ) );
$html   = static fn( string $url ): string => '<div class="wp-block-avatar"><a href="' . $url . '" target="_blank" aria-label="(x &gt; y website link)" class="wp-block-avatar__link"><img src="a.jpg" alt=""></a></div>';
chk( 'comment avatar: a mapped commenter links the placeholder\'s website', $html( 'https://ph.test' ) === $avatar( 71, $html( 'https://real.test' ) ) );
chk( 'comment avatar: an unmapped commenter unchanged', $html( 'https://six.test' ) === $avatar( 72, $html( 'https://six.test' ) ) );
chk( 'comment avatar: an unknown comment unchanged', $html( 'https://x.test' ) === $avatar( 73, $html( 'https://x.test' ) ) );
$GLOBALS['jht_users'][9]['user_url'] = '';
chk( 'comment avatar: without a placeholder website the link goes, the image stays', '<div class="wp-block-avatar"><img src="a.jpg" alt=""></div>' === $avatar( 71, $html( 'https://real.test' ) ) );
jht_bl_ctx( 'admin' );
chk( 'comment avatar: admin screens unchanged', $html( 'https://real.test' ) === $avatar( 71, $html( 'https://real.test' ) ) );

chk( 'no PHP notice, warning or deprecation', array() === $bl_php_errors );
if ( array() !== $bl_php_errors ) {
	fwrite( STDERR, implode( "\n", $bl_php_errors ) . "\n" );
}

summary();
