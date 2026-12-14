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

foreach ( array( 'settings-schema', 'settings-store', 'features', 'authors', 'features-privacy', 'features-authors', 'features-authors-seo' ) as $jht_module ) {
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
	function sanitize_html_class( $c ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c );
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
	$GLOBALS['jht_state']['is_admin']  = in_array( $ctx, array( 'admin', 'ajax_anon', 'ajax_auth' ), true );
	$GLOBALS['jht_state']['logged_in'] = in_array( $ctx, array( 'front_auth', 'admin', 'rest_auth', 'ajax_auth' ), true );
	$GLOBALS['jht_rest']               = in_array( $ctx, array( 'rest_anon', 'rest_auth' ), true );
	$GLOBALS['jht_ajax']               = in_array( $ctx, array( 'ajax_anon', 'ajax_auth' ), true );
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
$matrix = array( 'front' => true, 'front_auth' => true, 'admin' => false, 'rest_anon' => true, 'rest_auth' => false, 'ajax_anon' => true, 'ajax_auth' => false );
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
chk( 'feed link: plain ?feed=rss2&author=5 -> &author=9', 'http://example.test/?feed=rss2&author=9' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=5', 'rss2' ) || 'https://example.test/?feed=rss2&amp;author=9' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=5', 'rss2' ) );
chk( 'feed link: the amp spelling is mapped', str_ends_with( haystack: (string) apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&amp;author=5', 'rss2' ), needle: 'author=9' ) );
chk( 'feed link: unmapped author unchanged', 'http://example.test/?feed=rss2&author=6' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=6', 'rss2' ) );
chk( 'feed link: pretty link without author= unchanged', 'https://example.test/author/real-six/feed/' === apply_filters( 'author_feed_link', 'https://example.test/author/real-six/feed/', 'rss2' ) );
chk( 'feed link: author=55 is not author=5', 'http://example.test/?feed=rss2&author=55' === apply_filters( 'author_feed_link', 'http://example.test/?feed=rss2&author=55', 'rss2' ) );

// post_author
chk( 'post_author display: mapped -> placeholder ID as string', '9' === apply_filters( 'post_author', '5', 50, 'display' ) );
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
chk( 'avatar: a preset URL is left alone', 'https://preset.test/a.png' === $a['url'] );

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
chk( 'rest query (anon): a mapped ID in author__in becomes 0', array( 0, 6 ) === array_values( $q['author__in'] ) );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 6 ) ), new WP_REST_Request() );
chk( 'rest query (anon): unmapped list unchanged', array( 6 ) === $q['author__in'] );
$q = apply_filters( 'rest_post_query', array( 'orderby' => 'date' ), new WP_REST_Request() );
chk( 'rest query (anon): no author__in unchanged', array( 'orderby' => 'date' ) === $q );
jht_bl_ctx( 'rest_auth' );
$q = apply_filters( 'rest_post_query', array( 'author__in' => array( 5 ) ), new WP_REST_Request() );
chk( 'rest query (authenticated): untouched', array( 5 ) === $q['author__in'] );

// usernumposts
jht_bl_ctx( 'front' );
chk( 'usernumposts: placeholder -> own plus mapped users count', '5' === apply_filters( 'get_usernumposts', '1', 9, 'post', true ) );
chk( 'usernumposts: a mapped real user unchanged', '4' === apply_filters( 'get_usernumposts', '4', 5, 'post', true ) );
chk( 'usernumposts: unmapped real user unchanged', '2' === apply_filters( 'get_usernumposts', '2', 6, 'post', true ) );
jht_bl_ctx( 'admin' );
chk( 'usernumposts: admin untouched', '1' === apply_filters( 'get_usernumposts', '1', 9, 'post', true ) );
jht_bl_ctx( 'front' );

// modified author
$GLOBALS['jht_cur_post']              = $post5;
$GLOBALS['jht_postmeta'][50]['_edit_last'] = '5';
chk( 'modified author: _edit_last mapped -> placeholder name', 'Redaktion' === apply_filters( 'the_modified_author', 'Real Five' ) );
$GLOBALS['jht_postmeta'][50]['_edit_last'] = '6';
chk( 'modified author: unmapped unchanged', 'Real Six' === apply_filters( 'the_modified_author', 'Real Six' ) );
$GLOBALS['jht_cur_post'] = null;
chk( 'modified author: no post unchanged', 'x' === apply_filters( 'the_modified_author', 'x' ) );

// comment_class
$c          = new JhtBlComment();
$c->user_id = 5;
$cls        = apply_filters( 'comment_class', array( 'comment', 'byuser', 'comment-author-real-five', 'bypostauthor', 'even' ), array(), '1', $c, $post5 );
chk( 'comment_class: mapped drops bypostauthor and comment-author-<nicename>', array( 'comment', 'byuser', 'even' ) === array_values( $cls ) );
$c->user_id = 6;
$in         = array( 'comment', 'byuser', 'comment-author-real-six', 'bypostauthor' );
chk( 'comment_class: unmapped unchanged', $in === apply_filters( 'comment_class', $in, array(), '1', $c, $post6 ) );
$c->user_id = 0;
chk( 'comment_class: guest comment unchanged', $in === apply_filters( 'comment_class', $in, array(), '1', $c, $post6 ) );

// list authors: mapped users leave the list, include/exclude rule of Task 5 kept
$GLOBALS['jht_post_counts'] = array( 5 => 4, 6 => 2, 9 => 1 );
jpkcom_harden_trim_hidden_author_ids( true );
$args = apply_filters( 'wp_list_authors_args', array( 'exclude' => array( 6 ) ), array( 'hide_empty' => true ) );
chk( 'list authors: mapped ID is excluded, caller exclusion kept', in_array( 5, $args['exclude'], true ) && in_array( 6, $args['exclude'], true ) );
$args = apply_filters( 'wp_list_authors_args', array( 'include' => array( 5, 6 ) ), array( 'hide_empty' => true ) );
chk( 'list authors: mapped ID leaves an include list', array( 6 ) === array_values( $args['include'] ) && ! isset( $args['exclude'] ) );
$args = apply_filters( 'wp_list_authors_args', array( 'include' => array( 5 ) ), array( 'hide_empty' => true ) );
chk( 'list authors: an include that ends up empty never lists everybody', array( 0 ) === array_values( $args['include'] ) );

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

chk( 'no PHP notice, warning or deprecation', array() === $bl_php_errors );
if ( array() !== $bl_php_errors ) {
	fwrite( STDERR, implode( "\n", $bl_php_errors ) . "\n" );
}

summary();
