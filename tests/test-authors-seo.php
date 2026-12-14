<?php
/**
 * Tests for the byline rewrite in the SEO plugins' public output
 * (includes/features-authors-seo.php): Rank Math, Yoast SEO, The SEO Framework.
 *
 * Mapped user 5 -> placeholder 9; user 6 is unmapped. Fixture arrays copy the
 * output shapes of the plugins (see the report for file:line evidence).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-users.php';
require_once __DIR__ . '/stubs-query.php';

$root = dirname( path: __DIR__ );

$sx_php_errors = array();
set_error_handler( static function ( int $no, string $str, string $file, int $line ) use ( &$sx_php_errors ): bool {
	if ( $no & ( E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_WARNING | E_USER_DEPRECATED ) ) {
		$sx_php_errors[] = "$str ($file:$line)";
	}
	return true;
} );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_URL' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_URL', value: 'https://example.test/wp-content/plugins/jpkcom-harden-trim/' );
}

foreach ( array( 'settings-schema', 'settings-store', 'features', 'authors', 'authors-slugs', 'authors-placeholders', 'features-privacy', 'features-authors', 'features-authors-seo' ) as $jht_module ) {
	require_once $root . '/includes/' . $jht_module . '.php';
}

// Core and plugin stubs.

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
if ( ! function_exists( function: 'get_author_posts_url' ) ) {
	function get_author_posts_url( $author_id, $slug = '' ): string {
		$user = get_userdata( (int) $author_id );
		$nice = $user ? (string) $user->user_nicename : '';
		return (string) apply_filters( 'author_link', 'https://example.test/author/' . $nice . '/', (int) $author_id, $nice );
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
if ( ! function_exists( function: 'get_avatar_url' ) ) {
	function get_avatar_url( $id_or_email, $args = null ) {
		$data = get_avatar_data( $id_or_email, $args );
		return $data['url'] ?? false;
	}
}
if ( ! function_exists( function: 'translate' ) ) {
	function translate( string $text, string $domain = 'default' ): string {
		return $text;
	}
}
if ( ! function_exists( function: 'wp_hash' ) ) {
	function wp_hash( string $data ): string {
		return 'h' . md5( $data );
	}
}
if ( ! function_exists( function: 'YoastSEO' ) ) {
	function YoastSEO() {
		if ( ! empty( $GLOBALS['jht_yoast_off'] ) ) {
			return null;
		}
		return new class() {
			public object $helpers;

			public function __construct() {
				$id            = new class() {
					public function get_user_schema_id( $user_id, $context ): string {
						$user = get_userdata( (int) $user_id );
						return $user ? $context->site_url . '#/schema/person/y' . md5( $user->user_login . $user_id ) : '';
					}
				};
				$this->helpers = (object) array( 'schema' => (object) array( 'id' => $id ) );
				// The container (Classes_Surface::get()): the indexable repository and the head action.
				$this->classes = new class() {
					public function get( string $class_name ): object {
						$class_name = ltrim( $class_name, '\\' );
						if ( ! empty( $GLOBALS['yh_yoast_throw'] ) || ! isset( $GLOBALS['yh_yoast_classes'][ $class_name ] ) ) {
							throw new RuntimeException( 'no service ' . $class_name );
						}
						return $GLOBALS['yh_yoast_classes'][ $class_name ];
					}
				};
			}

			public object $classes;
		};
	}
}

eval( 'namespace RankMath; class Helper {}' );
eval( 'class WPSEO_Options { public static function get( $key, $default = null ) { return $GLOBALS["jht_wpseo"][ $key ] ?? $default; } }' );
if ( ! function_exists( function: 'is_singular' ) ) {
	function is_singular(): bool {
		return $GLOBALS['jht_singular'] ?? true;
	}
}
eval( 'namespace The_SEO_Framework; class Load {}' );

/** @return array<string,mixed> */
function jht_sx_setup( array $settings = array( 'byline_placeholders' => true ), int $post_author = 5 ): array {
	jht_reset_wp();
	jht_reset_users();
	$GLOBALS['jht_caps']    = array();
	$GLOBALS['jht_user_id'] = 0;
	$GLOBALS['jht_yoast_off'] = false;
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $settings ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	jpkcom_harden_trim_hidden_author_ids( true );
	unset( $GLOBALS['authordata'] );

	jht_add_user( array( 'ID' => 5, 'user_login' => 'real5', 'user_nicename' => 'real-five', 'display_name' => 'Real Five', 'description' => 'real bio', 'user_url' => 'https://real.test' ) );
	jht_add_user( array( 'ID' => 6, 'user_login' => 'real6', 'user_nicename' => 'real-six', 'display_name' => 'Real Six', 'description' => 'six bio', 'user_url' => 'https://six.test' ) );
	jht_add_user( array( 'ID' => 9, 'user_login' => 'ph9', 'user_nicename' => 'redaktion', 'display_name' => 'Redaktion', 'description' => 'team bio', 'user_url' => 'https://ph.test' ) );
	update_user_meta( 9, 'jpkcom_harden_trim_placeholder', '1' );
	jpkcom_harden_trim_set_user_flag( 5, 'jpkcom_harden_trim_byline', '9' );

	$GLOBALS['post'] = (object) array( 'ID' => 100, 'post_author' => $post_author );

	return jpkcom_harden_trim_settings();
}

function jht_sx_ctx( string $ctx ): void {
	$GLOBALS['jht_state']['is_admin']  = 'admin' === $ctx;
	$GLOBALS['jht_state']['logged_in'] = in_array( $ctx, array( 'admin', 'cron' ), true );
	$GLOBALS['jht_rest']               = false;
	$GLOBALS['jht_ajax']               = false;
	$GLOBALS['jht_cron']               = 'cron' === $ctx;
	$GLOBALS['jht_caps']['edit_posts'] = 'admin' === $ctx;
}

function jht_sx_on( int $post_author = 5 ): void {
	$s = jht_sx_setup( array( 'byline_placeholders' => true ), $post_author );
	jht_sx_ctx( 'front' );
	jpkcom_harden_trim_register_authors_features( $s );
}

$RM_URL_REAL = 'https://example.test/author/real-five/';
$RM_URL_PH   = 'https://example.test/author/redaktion/';

// Registration.

$seo_hooks = array(
	'rank_math/json_ld', 'rank_math/opengraph/facebook/article_author', 'rank_math/opengraph/twitter/twitter_creator',
	'rank_math/opengraph/slack_enhanced_data', 'rank_math/replacements',
	'wpseo_schema_person_user_id', 'wpseo_schema_article', 'wpseo_schema_webpage', 'wpseo_meta_author', 'wpseo_enhanced_slack_data',
	'wpseo_opengraph_author_facebook', 'wpseo_twitter_creator_account',
	'the_seo_framework_schema_graph_data', 'the_seo_framework_meta_render_data',
);

$s = jht_sx_setup( array( 'author_archives' => 'restricted' ) );
jpkcom_harden_trim_register_authors_features( $s );
$any = false;
foreach ( $seo_hooks as $h ) {
	$any = $any || false !== has_filter( $h );
}
chk( 'registration: byline off (restricted only) registers no SEO byline hook', false === $any );
chk( 'registration: the sitemap hooks of restricted mode stay', false !== has_filter( 'rank_math/sitemap/entry' ) );

$s = jht_sx_setup( array() );
jpkcom_harden_trim_register_authors_features( $s );
$any = false;
foreach ( $seo_hooks as $h ) {
	$any = $any || false !== has_filter( $h );
}
chk( 'registration: default settings register no SEO byline hook', false === $any );

jht_sx_on();
$all = true;
foreach ( $seo_hooks as $h ) {
	$all = $all && false !== has_filter( $h );
}
chk( 'registration: byline on registers every SEO byline hook', $all );
chk( 'registration: yoast author handles and replacements', false !== has_filter( 'get_the_author_twitter' ) && false !== has_filter( 'get_the_author_facebook' ) && false !== has_filter( 'wpseo_replacements' ) );
chk( 'registration: json_ld at 15, below the theme at 20', 15 === has_filter( 'rank_math/json_ld', 'jpkcom_harden_trim_rank_math_json_ld' ) );

// Rank Math.

/** @return array<string,mixed> */
function jht_sx_rm_data( string $url, string $name = 'Real Five' ): array {
	return array(
		'WebPage'     => array( '@type' => 'WebPage', '@id' => 'https://example.test/p/#webpage', 'url' => 'https://example.test/p/' ),
		'ProfilePage' => array(
			'@type'       => 'Person',
			'@id'         => $url,
			'name'        => $name,
			'description' => 'real bio',
			'url'         => $url,
			'image'       => array( '@type' => 'ImageObject', '@id' => 'https://gravatar.test/5', 'url' => 'https://gravatar.test/5', 'caption' => $name, 'inLanguage' => 'de' ),
			'sameAs'      => array( 'https://real.test', 'https://facebook.com/real' ),
			'worksFor'    => array( '@id' => 'https://example.test/#organization' ),
		),
		'richSnippet' => array(
			'@type'     => 'Article',
			'headline'  => 'Hello',
			'author'    => array( '@id' => $url, 'name' => $name ),
			'publisher' => array( '@id' => 'https://example.test/#organization' ),
		),
		'schema-9'    => array( '@type' => 'BlogPosting', 'author' => array( '@type' => 'Person', 'name' => $name ) ),
	);
}

$in  = jht_sx_rm_data( $RM_URL_REAL );
$out = jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() );
chk( 'rank math: ProfilePage @id is the placeholder URL', $RM_URL_PH === $out['ProfilePage']['@id'] );
chk( 'rank math: ProfilePage url is the placeholder URL', $RM_URL_PH === $out['ProfilePage']['url'] );
chk( 'rank math: ProfilePage name is the placeholder name', 'Redaktion' === $out['ProfilePage']['name'] );
chk( 'rank math: sameAs and description of the real user are dropped', ! array_key_exists( 'sameAs', $out['ProfilePage'] ) && ! array_key_exists( 'description', $out['ProfilePage'] ) );
chk( 'rank math: image is the placeholder avatar, caption its name', 'https://gravatar.test/9' === $out['ProfilePage']['image']['url'] && 'https://gravatar.test/9' === $out['ProfilePage']['image']['@id'] && 'Redaktion' === $out['ProfilePage']['image']['caption'] && 'de' === $out['ProfilePage']['image']['inLanguage'] );
chk( 'rank math: worksFor and @type stay', array( '@id' => 'https://example.test/#organization' ) === $out['ProfilePage']['worksFor'] && 'Person' === $out['ProfilePage']['@type'] );
chk( 'rank math: Article author reference follows', array( '@id' => $RM_URL_PH, 'name' => 'Redaktion' ) === $out['richSnippet']['author'] );
chk( 'rank math: a name-only author in a stored schema follows', array( '@type' => 'Person', 'name' => 'Redaktion' ) === $out['schema-9']['author'] );
chk( 'rank math: other entities untouched', $in['WebPage'] === $out['WebPage'] && $in['richSnippet']['publisher'] === $out['richSnippet']['publisher'] && 'Hello' === $out['richSnippet']['headline'] );

// A mapped author whose id is the page URL + #author (archives disabled in Rank Math).
$in  = jht_sx_rm_data( 'https://example.test/p/#author' );
$in['ProfilePage']['url'] = '';
$out = jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() );
chk( 'rank math: the #author id is kept, empty url stays empty, name and references follow', 'https://example.test/p/#author' === $out['ProfilePage']['@id'] && '' === $out['ProfilePage']['url'] && 'Redaktion' === $out['ProfilePage']['name'] && 'https://example.test/p/#author' === $out['richSnippet']['author']['@id'] && 'Redaktion' === $out['richSnippet']['author']['name'] );

// With the author link already mapped by the byline hook, the snippet's own @id is the placeholder's.
$in  = jht_sx_rm_data( $RM_URL_PH );
$out = jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() );
chk( 'rank math: an @id that is already the placeholder URL still loses sameAs and description', ! isset( $out['ProfilePage']['sameAs'] ) && ! isset( $out['ProfilePage']['description'] ) && $RM_URL_PH === $out['ProfilePage']['@id'] );

// Unmapped author: identical.
jht_sx_on( 6 );
$in = jht_sx_rm_data( 'https://example.test/author/real-six/', 'Real Six' );
chk( 'rank math: an unmapped author gives the identical array', $in === jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() ) );
chk( 'rank math: a non-array passes through', 'x' === jpkcom_harden_trim_rank_math_json_ld( 'x', null ) );

jht_sx_on( 5 );
jht_sx_ctx( 'cron' );
$in = jht_sx_rm_data( $RM_URL_REAL );
chk( 'rank math: where the byline does not apply (cron) the array is identical', $in === jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() ) );
jht_sx_ctx( 'front' );
unset( $GLOBALS['post'] );
chk( 'rank math: no global post gives the identical array', $in === jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() ) );
$GLOBALS['post'] = (object) array( 'ID' => 100, 'post_author' => 5 );

chk( 'rank math og: facebook article:author blank for a mapped author', '' === jpkcom_harden_trim_seo_blank_author( 'https://facebook.com/real' ) );
chk( 'rank math og: twitter:creator blank for a mapped author', '' === jpkcom_harden_trim_seo_blank_author( '@real' ) );
$GLOBALS['post']->post_author = 6;
chk( 'rank math og: an unmapped author keeps the value', 'https://facebook.com/six' === jpkcom_harden_trim_seo_blank_author( 'https://facebook.com/six' ) );
$GLOBALS['post']->post_author = 5;

$in  = array( 'Written by' => 'Real Five', 'Time to read' => '3 minutes' );
chk( 'rank math slack: Written by is the placeholder name', array( 'Written by' => 'Redaktion', 'Time to read' => '3 minutes' ) === jpkcom_harden_trim_rank_math_slack( $in ) );
$in  = array( 'Geschrieben von' => 'Real Five', 'Time to read' => '3 minutes' );
chk( 'rank math slack: a translated label is found by the real name', 'Redaktion' === jpkcom_harden_trim_rank_math_slack( $in )['Geschrieben von'] );
$GLOBALS['post']->post_author = 6;
$in = array( 'Written by' => 'Real Six', 'Time to read' => '3 minutes' );
chk( 'rank math slack: unmapped identical', $in === jpkcom_harden_trim_rank_math_slack( $in ) );
chk( 'rank math slack: a non-array passes through', 'x' === jpkcom_harden_trim_rank_math_slack( 'x' ) );
$GLOBALS['post']->post_author = 5;

$in  = array( '%name%' => 'Real Five', '%post_author%' => 'Real Five', '%sep%' => '-', '%title%' => 'T' );
$out = jpkcom_harden_trim_rank_math_replacements( $in, (object) array( 'post_author' => 5 ) );
chk( 'rank math replacements: %name% and %post_author% are the placeholder name, the rest untouched', array( '%name%' => 'Redaktion', '%post_author%' => 'Redaktion', '%sep%' => '-', '%title%' => 'T' ) === $out );
$in = array( '%name%' => 'Real Six', '%post_author%' => 'Real Six' );
chk( 'rank math replacements: args naming an unmapped author, global post mapped: identical', $in === jpkcom_harden_trim_rank_math_replacements( $in, (object) array( 'post_author' => 6 ) ) );
$in = array( '%name%' => 'Real Five' );
chk( 'rank math replacements: no args falls back to the global post', array( '%name%' => 'Redaktion' ) === jpkcom_harden_trim_rank_math_replacements( $in, array() ) );
chk( 'rank math replacements: a set without the keys is identical', array( '%sep%' => '-' ) === jpkcom_harden_trim_rank_math_replacements( array( '%sep%' => '-' ), (object) array( 'post_author' => 5 ) ) );

// Yoast.

// Author piece on a mapped post: the incoming id is the post's mapped author, not the site user.
$GLOBALS['jht_wpseo'] = array( 'company_or_person' => 'person', 'company_or_person_user_id' => 6 );
chk( 'yoast person id: the Author piece of a mapped post becomes the placeholder', 9 === jpkcom_harden_trim_yoast_person_user_id( 5 ) );
chk( 'yoast person id: the site Person (another user) on a mapped post stays', 6 === jpkcom_harden_trim_yoast_person_user_id( 6 ) );
$GLOBALS['jht_wpseo'] = array( 'company_or_person' => 'person', 'company_or_person_user_id' => 5 );
chk( 'yoast person id: the site Person being the mapped user is never rewritten', 5 === jpkcom_harden_trim_yoast_person_user_id( 5 ) );
$GLOBALS['jht_wpseo'] = array( 'company_or_person' => 'company', 'company_or_person_user_id' => 5 );
chk( 'yoast person id: company mode with a leftover user id still swaps the Author piece', 9 === jpkcom_harden_trim_yoast_person_user_id( 5 ) );
unset( $GLOBALS['jht_wpseo'] );
$GLOBALS['post']->post_author = 6;
chk( 'yoast person id: an unmapped id stays', 6 === jpkcom_harden_trim_yoast_person_user_id( 6 ) );
unset( $GLOBALS['post'] );
chk( 'yoast person id: no global post (REST get_head), mapped author: the placeholder', 9 === jpkcom_harden_trim_yoast_person_user_id( 5 ) && 6 === jpkcom_harden_trim_yoast_person_user_id( 6 ) );
$GLOBALS['post'] = (object) array( 'ID' => 100, 'post_author' => 5 );
chk( 'yoast person id: false and 0 pass through', false === jpkcom_harden_trim_yoast_person_user_id( false ) && 0 === jpkcom_harden_trim_yoast_person_user_id( 0 ) );
jht_sx_ctx( 'cron' );
chk( 'yoast person id: not applied in cron', 5 === jpkcom_harden_trim_yoast_person_user_id( 5 ) );
jht_sx_ctx( 'front' );

$ctx = (object) array( 'site_url' => 'https://example.test/', 'post' => (object) array( 'ID' => 100, 'post_author' => 5 ) );
$real_id = $ctx->site_url . '#/schema/person/y' . md5( 'real5' . 5 );
$ph_id   = $ctx->site_url . '#/schema/person/y' . md5( 'ph9' . 9 );
$article = array( '@type' => 'Article', '@id' => 'https://example.test/p/#article', 'headline' => 'H', 'author' => array( 'name' => 'Real Five', '@id' => $real_id ), 'isPartOf' => array( '@id' => 'https://example.test/p/#webpage' ) );
$out     = jpkcom_harden_trim_yoast_schema_author( $article, $ctx );
chk( 'yoast article: author @id and name are the placeholder\'s', array( 'name' => 'Redaktion', '@id' => $ph_id ) === $out['author'] && $article['isPartOf'] === $out['isPartOf'] && 'H' === $out['headline'] );
$webpage = array( '@type' => 'WebPage', '@id' => 'https://example.test/p/#webpage', 'author' => array( '@id' => $real_id ) );
$out     = jpkcom_harden_trim_yoast_schema_author( $webpage, $ctx );
chk( 'yoast webpage: author @id is the placeholder\'s Person id', array( '@id' => $ph_id ) === $out['author'] );
$plain = array( '@type' => 'WebPage', '@id' => 'https://example.test/p/#webpage' );
chk( 'yoast webpage: without an author the piece is identical', $plain === jpkcom_harden_trim_yoast_schema_author( $plain, $ctx ) );
$ctx6 = (object) array( 'site_url' => 'https://example.test/', 'post' => (object) array( 'ID' => 101, 'post_author' => 6 ) );
$art6 = array( '@type' => 'Article', 'author' => array( 'name' => 'Real Six', '@id' => $ctx->site_url . '#/schema/person/y6' ) );
chk( 'yoast article: an unmapped author gives the identical piece', $art6 === jpkcom_harden_trim_yoast_schema_author( $art6, $ctx6 ) );
$GLOBALS['jht_yoast_off'] = true;
$out = jpkcom_harden_trim_yoast_schema_author( $article, $ctx );
chk( 'yoast article: id helper absent: @id left, name still the placeholder\'s', $real_id === $out['author']['@id'] && 'Redaktion' === $out['author']['name'] );
$GLOBALS['jht_yoast_off'] = false;
chk( 'yoast article: false (a removed piece) passes through', false === jpkcom_harden_trim_yoast_schema_author( false, $ctx ) );

$pres = (object) array(
	'context' => (object) array( 'post' => (object) array( 'post_author' => 5 ) ),
	'source'  => (object) array( 'post_author' => 5 ),
);
chk( 'yoast meta author: the placeholder name', 'Redaktion' === jpkcom_harden_trim_yoast_meta_author( 'Real Five', $pres ) );
$pres6 = (object) array( 'context' => (object) array( 'post' => (object) array( 'post_author' => 6 ) ), 'source' => (object) array( 'post_author' => 6 ) );
chk( 'yoast meta author: an unmapped author keeps the name even when the global post is mapped', 'Real Six' === jpkcom_harden_trim_yoast_meta_author( 'Real Six', $pres6 ) );
chk( 'yoast meta author: an empty value stays empty', '' === jpkcom_harden_trim_yoast_meta_author( '', $pres ) );
$in = array( 'Written by' => 'Real Five', 'Est. reading time' => '2 minutes' );
chk( 'yoast slack: Written by is the placeholder name', array( 'Written by' => 'Redaktion', 'Est. reading time' => '2 minutes' ) === jpkcom_harden_trim_yoast_slack( $in, $pres ) );
$in = array( 'Written by' => 'Real Six' );
chk( 'yoast slack: unmapped identical', $in === jpkcom_harden_trim_yoast_slack( $in, $pres6 ) );
chk( 'yoast og/twitter: facebook blank for a mapped author', '' === jpkcom_harden_trim_seo_blank_author( 'https://facebook.com/real', $pres ) );
chk( 'yoast og/twitter: twitter blank for a mapped author (no presentation: global post)', '' === jpkcom_harden_trim_seo_blank_author( 'real' ) );
chk( 'yoast og/twitter: unmapped keeps', 'six' === jpkcom_harden_trim_seo_blank_author( 'six', $pres6 ) );

// The SEO Framework.

$h5 = wp_hash( 'tsf+5' );
$h9 = wp_hash( 'tsf+9' );
$h8 = wp_hash( 'tsf+8' );
$tsf_graph = array(
	array( '@type' => 'WebSite', '@id' => 'https://example.test/#/schema/WebSite/abc', 'name' => 'Site' ),
	array( '@type' => 'WebPage', '@id' => 'https://example.test/p/#/schema/WebPage/def', 'author' => array( '@id' => 'https://example.test/#/schema/Person/' . $h5 ) ),
	array( '@type' => 'Person', '@id' => 'https://example.test/#/schema/Person/' . $h5, 'name' => 'Real Five', 'sameAs' => array( 'https://facebook.com/real' ), 'description' => 'real bio' ),
	array( '@type' => 'Person', '@id' => 'https://example.test/#/schema/Person/' . $h8, 'name' => 'Someone Else', 'sameAs' => array( 'https://x.test' ) ),
);
$out = jpkcom_harden_trim_tsf_graph( $tsf_graph, null );
chk( 'tsf: the Author entity has the placeholder @id (wp_hash tsf+ scheme, same prefix) and name', 'https://example.test/#/schema/Person/' . $h9 === $out[2]['@id'] && 'Redaktion' === $out[2]['name'] );
chk( 'tsf: sameAs and description of the real user are dropped', ! array_key_exists( 'sameAs', $out[2] ) && ! array_key_exists( 'description', $out[2] ) );
chk( 'tsf: WebPage.author reference follows', array( '@id' => 'https://example.test/#/schema/Person/' . $h9 ) === $out[1]['author'] );
chk( 'tsf: other entities (even another Person) untouched', $tsf_graph[0] === $out[0] && $tsf_graph[3] === $out[3] );

$GLOBALS['post']->post_author = 6;
chk( 'tsf: an unmapped author gives the identical graph', $tsf_graph === jpkcom_harden_trim_tsf_graph( $tsf_graph, null ) );
$GLOBALS['post']->post_author = 5;
$other = array( $tsf_graph[3] );
chk( 'tsf: a graph whose Person hash is not the post author\'s is untouched', $other === jpkcom_harden_trim_tsf_graph( $other, null ) );
chk( 'tsf: a non-array passes through', 'x' === jpkcom_harden_trim_tsf_graph( 'x', null ) );
jht_sx_ctx( 'cron' );
chk( 'tsf: not applied in cron', $tsf_graph === jpkcom_harden_trim_tsf_graph( $tsf_graph, null ) );
jht_sx_ctx( 'front' );

$tags = array(
	'og:title'       => array( 'attributes' => array( 'property' => 'og:title', 'content' => 'T' ) ),
	'article:author' => array( 'attributes' => array( 'property' => 'article:author', 'content' => 'https://facebook.com/real' ) ),
	'twitter:creator' => array( 'attributes' => array( 'name' => 'twitter:creator', 'content' => '@real' ) ),
);
$out = jpkcom_harden_trim_tsf_render_data( $tags );
chk( 'tsf render data: article:author and twitter:creator are unset for a mapped author', array( 'og:title' ) === array_keys( $out ) && $tags['og:title'] === $out['og:title'] );
$GLOBALS['post']->post_author = 6;
chk( 'tsf render data: an unmapped author gives the identical array', $tags === jpkcom_harden_trim_tsf_render_data( $tags ) );
$GLOBALS['post']->post_author = 5;
chk( 'tsf render data: a non-array passes through', 'x' === jpkcom_harden_trim_tsf_render_data( 'x' ) );


// Fix round 1.

// get_the_author_{twitter,facebook} (Yoast reads the handle by user id; REST get_head has no global post).
unset( $GLOBALS['post'] );
chk( 'yoast author meta: a mapped user has no twitter handle, no global post needed', '' === jpkcom_harden_trim_seo_blank_author_meta( 'real', 5 ) );
chk( 'yoast author meta: facebook too', '' === jpkcom_harden_trim_seo_blank_author_meta( 'https://facebook.com/real', 5, 5 ) );
chk( 'yoast author meta: an unmapped user keeps it', 'six' === jpkcom_harden_trim_seo_blank_author_meta( 'six', 6 ) );
chk( 'yoast author meta: a placeholder keeps its own', 'team' === jpkcom_harden_trim_seo_blank_author_meta( 'team', 9 ) );
$GLOBALS['jht_wpseo'] = array( 'company_or_person' => 'person', 'company_or_person_user_id' => 5 );
chk( 'yoast author meta: the site-representation user keeps site-level handles', 'real' === jpkcom_harden_trim_seo_blank_author_meta( 'real', 5 ) );
$GLOBALS['jht_wpseo'] = array( 'company_or_person' => 'company', 'company_or_person_user_id' => 5 );
chk( 'yoast author meta: company mode with a leftover id still blanks', '' === jpkcom_harden_trim_seo_blank_author_meta( 'real', 5 ) );
unset( $GLOBALS['jht_wpseo'] );
jht_sx_ctx( 'cron' );
chk( 'yoast author meta: not applied in cron', 'real' === jpkcom_harden_trim_seo_blank_author_meta( 'real', 5 ) );
jht_sx_ctx( 'front' );
chk( 'yoast author meta: a non-string passes through', array( 'x' ) === jpkcom_harden_trim_seo_blank_author_meta( array( 'x' ), 5 ) );
$GLOBALS['post'] = (object) array( 'ID' => 100, 'post_author' => 5 );

// %userid% / %%userid%%.
$out = jpkcom_harden_trim_rank_math_replacements( array( '%userid%' => '5', '%name%' => 'Real Five' ), (object) array( 'post_author' => 5 ) );
chk( 'rank math replacements: %userid% is the placeholder id', '9' === $out['%userid%'] && 'Redaktion' === $out['%name%'] );
chk( 'rank math replacements: %userid% of an unmapped author stays', array( '%userid%' => '6' ) === jpkcom_harden_trim_rank_math_replacements( array( '%userid%' => '6' ), (object) array( 'post_author' => 6 ) ) );
$out = jpkcom_harden_trim_yoast_replacements( array( '%%userid%%' => '5', '%%title%%' => 'T' ), (object) array( 'post_author' => 5 ) );
chk( 'yoast replacements: %%userid%% is the placeholder id, the rest untouched', array( '%%userid%%' => '9', '%%title%%' => 'T' ) === $out );
$r6 = array( '%%userid%%' => '6' );
chk( 'yoast replacements: unmapped identical', $r6 === jpkcom_harden_trim_yoast_replacements( $r6, (object) array( 'post_author' => 6 ) ) );
chk( 'yoast replacements: no userid key identical', array( '%%title%%' => 'T' ) === jpkcom_harden_trim_yoast_replacements( array( '%%title%%' => 'T' ), null ) );

// Rank Math: the placeholder's own ProfilePage (archive) is not touched; author lists.
$GLOBALS['jht_singular'] = false;
$in = jht_sx_rm_data( $RM_URL_PH, 'Redaktion' );
$in['ProfilePage']['description'] = 'team bio';
$in['ProfilePage']['sameAs']      = array( 'https://ph.test' );
chk( 'rank math: the placeholder archive\'s own ProfilePage keeps description and sameAs', $in === jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() ) );
$GLOBALS['jht_singular'] = true;
$in = array( 'richSnippet' => array( '@type' => 'Article', 'author' => array( array( '@type' => 'Person', 'name' => 'Real Five' ), array( '@type' => 'Person', 'name' => 'Real Six' ) ) ) );
$out = jpkcom_harden_trim_rank_math_json_ld( $in, new stdClass() );
chk( 'rank math: names inside an author list are matched', 'Redaktion' === $out['richSnippet']['author'][0]['name'] && 'Real Six' === $out['richSnippet']['author'][1]['name'] );

// Yoast's public REST route /yoast/v1/get_head?url=<author archive> (Indexables_Head_Route; read in Yoast 28.8, the leak measured live on 29.1):
// a hidden author's archive answers exactly what Yoast answers for a nonexistent URL.
if ( ! function_exists( function: 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return (int) ( $GLOBALS['jht_user_id'] ?? 0 );
	}
}
if ( ! function_exists( function: 'esc_url_raw' ) ) {
	function esc_url_raw( $url ): string {
		return trim( string: (string) $url );
	}
}
if ( ! function_exists( function: 'utf8_uri_encode' ) ) {
	function utf8_uri_encode( $utf8_string, $length = 0, $encode_ascii_characters = false ): string {
		return (string) $utf8_string;
	}
}
if ( ! class_exists( class: 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		public function __construct( public mixed $data = null, public int $status = 200 ) {
		}

		public function get_data(): mixed {
			return $this->data;
		}

		public function get_status(): int {
			return $this->status;
		}

		public function set_status( int $code ): void {
			$this->status = $code;
		}

		public function set_data( mixed $data ): void {
			$this->data = $data;
		}
	}
}

$GLOBALS['yh_yoast_404']     = (object) array( 'html' => '<title>Page not found - Site</title>', 'json' => array( 'title' => 'Page not found - Site' ), 'status' => 404 );
$GLOBALS['yh_yoast_classes'] = array(
	'Yoast\WP\SEO\Repositories\Indexable_Repository'        => new class() {
		public function find_by_permalink( $permalink ) {
			$GLOBALS['yh_yoast_lookups'][] = $permalink;
			return $GLOBALS['yh_yoast_indexables'][ $permalink ] ?? false;
		}
	},
	'Yoast\WP\SEO\Actions\Indexables\Indexable_Head_Action' => new class() {
		public function for_404() {
			return $GLOBALS['yh_yoast_404'];
		}
	},
);
$GLOBALS['yh_yoast_indexables'] = array(
	'https://example.test/author/real-five/' => (object) array( 'object_type' => 'user', 'object_id' => 5 ),
	'https://example.test/author/real-six/'  => (object) array( 'object_type' => 'user', 'object_id' => 6 ),
	'https://example.test/author/redaktion/' => (object) array( 'object_type' => 'user', 'object_id' => 9 ),
	'https://example.test/a-post/'           => (object) array( 'object_type' => 'post', 'object_id' => 100 ),
);
$yh_route = '/yoast/v1/get_head';
$yh       = static function ( string $url, mixed $earlier = null, string $route = '/yoast/v1/get_head' ): mixed {
	return jpkcom_harden_trim_yoast_head_gate( $earlier, new WP_REST_Request( 'GET', $route, array( 'url' => $url ) ), $route, array() );
};
$yh_is404 = static fn( mixed $r ): bool => $r instanceof WP_REST_Response && 404 === $r->get_status() && $GLOBALS['yh_yoast_404'] === $r->get_data();

$s = jht_sx_setup( array() );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'yoast head: default settings do not hook the REST route', false === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_yoast_head_gate' ) );

// Restricted: 5 (subscriber) hidden, 6 (author) public.
$s = jht_sx_setup( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
$GLOBALS['jht_users'][6]['roles'] = array( 'author' );
jht_sx_ctx( 'front' );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'yoast head: restricted hooks rest_dispatch_request (after routing and permission, so the matched route stays)', 10 === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_yoast_head_gate' ) );
$GLOBALS['yh_yoast_lookups'] = array();
chk( 'yoast head: a hidden author archive gets Yoast\'s own 404 answer (status and body of for_404())', $yh_is404( $yh( 'https://example.test/author/real-five/' ) ) );
chk( 'yoast head: looked up the way Yoast does (scheme of site_url, host, path)', array( 'https://example.test/author/real-five/' ) === $GLOBALS['yh_yoast_lookups'] );
$GLOBALS['yh_yoast_lookups'] = array();
chk( 'yoast head: query string and http scheme are dropped as Yoast drops them', $yh_is404( $yh( 'http://example.test/author/real-five/?x=1#y' ) ) && array( 'https://example.test/author/real-five/' ) === $GLOBALS['yh_yoast_lookups'] );
chk( 'yoast head: a public author is Yoast\'s business (null)', null === $yh( 'https://example.test/author/real-six/' ) );
chk( 'yoast head: an unknown URL is Yoast\'s business (it answers the 404 itself)', null === $yh( 'https://example.test/author/nobody/' ) );
chk( 'yoast head: a post indexable is not touched', null === $yh( 'https://example.test/a-post/' ) );
$GLOBALS['yh_yoast_lookups'] = array();
chk( 'yoast head: another host is not looked up (Yoast answers 404)', null === $yh( 'https://other.test/author/real-five/' ) && array() === $GLOBALS['yh_yoast_lookups'] );
chk( 'yoast head: another route is untouched', null === $yh( 'https://example.test/author/real-five/', null, '/yoast/v1/indexing' ) );
chk( 'yoast head: the route is compared case-insensitively', $yh_is404( $yh( 'https://example.test/author/real-five/', null, '/Yoast/V1/Get_Head' ) ) );
$yh_earlier = new WP_REST_Response( array( 'x' ), 418 );
chk( 'yoast head: an earlier dispatch result is kept', $yh_earlier === $yh( 'https://example.test/author/real-five/', $yh_earlier ) );
chk( 'yoast head: a non-string url is untouched', null === jpkcom_harden_trim_yoast_head_gate( null, new WP_REST_Request( 'GET', $yh_route, array( 'url' => array( 'x' ) ) ), $yh_route, array() ) );
$GLOBALS['yh_yoast_throw'] = true;
chk( 'yoast head: a failing Yoast container leaves the response to Yoast', null === $yh( 'https://example.test/author/real-five/' ) );
$GLOBALS['yh_yoast_throw'] = false;
// The archive gate's audience: the author themself and manage_options still see it.
$GLOBALS['jht_user_id'] = 5;
chk( 'yoast head: the hidden author themself gets Yoast\'s answer', null === $yh( 'https://example.test/author/real-five/' ) );
$GLOBALS['jht_user_id'] = 0;
$GLOBALS['jht_caps']['manage_options'] = true;
chk( 'yoast head: an administrator gets Yoast\'s answer', null === $yh( 'https://example.test/author/real-five/' ) );
$GLOBALS['jht_caps']['manage_options'] = false;

// Byline placeholders only: a mapped user and a placeholder without page flag are hidden.
$s = jht_sx_setup( array( 'byline_placeholders' => true ) );
jht_sx_ctx( 'front' );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'yoast head: placeholders on, a mapped user\'s archive gets the 404', $yh_is404( $yh( 'https://example.test/author/real-five/' ) ) );
chk( 'yoast head: placeholders on, a placeholder without its page gets the 404', $yh_is404( $yh( 'https://example.test/author/redaktion/' ) ) );
chk( 'yoast head: placeholders on, an unmapped user is untouched', null === $yh( 'https://example.test/author/real-six/' ) );
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '1' );
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'yoast head: a placeholder with its page is untouched', null === $yh( 'https://example.test/author/redaktion/' ) );

// Rank Math's opt-in headless route /rankmath/v1/getHead?url= (includes/rest/class-headless.php, read in Rank Math 1.0.284):
// it runs wp() for the URL but never template_redirect, so the archive gate must decide inside that wp() run.
// A hidden author's URL answers exactly what Rank Math answers for a nonexistent author URL.
require_once __DIR__ . '/stubs-rankmath.php';
require_once __DIR__ . '/stubs-rankmath-headless.php';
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

$rm_paper = new ReflectionProperty( \RankMath\Paper\Paper::class, 'instance' );
// One REST request: WP_REST_Server::respond_to_request() (class-wp-rest-server.php:1489, :1522) around Rank Math's callback.
$rm = static function ( string $url, array $get = array(), mixed $earlier = null, string $route = '/rankmath/v1/getHead' ) use ( $rm_paper ): mixed {
	$rm_paper->setValue( null, null );
	unset( $GLOBALS['jht_hooks']['rank_math/head'], $GLOBALS['jht_status'], $GLOBALS['jht_nocache'] );
	$GLOBALS['wp'] = new WP();
	$saved_get     = $_GET;
	$saved_uri     = $_SERVER['REQUEST_URI'] ?? null;
	$_GET          = array( 'url' => $url ) + $get;
	$request       = new WP_REST_Request( 'GET', $route, array( 'url' => $url ) + $get );
	$handler       = array( 'callback' => array( new \RankMath\Rest\Headless(), 'get_head' ), 'permission_callback' => '__return_true' );
	$result        = apply_filters( 'rest_dispatch_request', $earlier, $request, $route, $handler );
	if ( null === $result ) {
		$result = call_user_func( $handler['callback'], $request );
	}
	$result = apply_filters( 'rest_request_after_callbacks', $result, $handler, $request );
	$_GET   = $saved_get;
	if ( null === $saved_uri ) {
		unset( $_SERVER['REQUEST_URI'] );
	} else {
		$_SERVER['REQUEST_URI'] = $saved_uri;
	}
	return $result;
};
$rm_head  = static fn( mixed $r ): string => $r instanceof WP_REST_Response && is_array( $r->get_data() ) ? (string) ( $r->get_data()['head'] ?? '' ) : '';
$rm_same  = static fn( mixed $a, mixed $b ): bool => $a instanceof WP_REST_Response && $b instanceof WP_REST_Response && $a->get_status() === $b->get_status() && $a->get_data() === $b->get_data();
$rm_armed = static fn(): bool => false !== has_filter( 'pre_handle_404', 'jpkcom_harden_trim_rank_math_head_404' );

// Rank Math alone (no hook of this plugin): its answers to compare with.
$s = jht_sx_setup( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
$rm_nobody = $rm( 'https://example.test/author/nobody/' );
$rm_home   = $rm( 'https://example.test/' );
chk( 'rank math head: a nonexistent author URL is Rank Math\'s 404 head with 200 (the reference)', $rm_nobody instanceof WP_REST_Response && 200 === $rm_nobody->get_status() && '<title>Page Not Found - Example Site</title>' === $rm_head( $rm_nobody ) );
chk( 'rank math head: without the gate a hidden author\'s URL names them (the leak)', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-five/' ) ), needle: 'Real Five, Author at' ) );

$s = jht_sx_setup( array() );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'rank math head: default settings do not hook the REST route', false === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_rank_math_head_gate' ) );

// Restricted: 5 (subscriber) hidden, 6 (author) public.
$s = jht_sx_setup( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
$GLOBALS['jht_users'][6]['roles'] = array( 'author' );
jht_sx_ctx( 'front' );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'rank math head: restricted hooks rest_dispatch_request', 10 === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_rank_math_head_gate' ) );
chk( 'rank math head: nothing is armed outside the route', ! $rm_armed() );
$rm_r = $rm( 'https://example.test/author/real-five/' );
chk( 'rank math head: a hidden author\'s URL answers exactly as a nonexistent author URL', $rm_same( $rm_nobody, $rm_r ) );
chk( 'rank math head: the hook is disarmed after the request', ! $rm_armed() );
chk( 'rank math head: without trailing slash', $rm_same( $rm_nobody, $rm( 'https://example.test/author/real-five' ) ) );
chk( 'rank math head: with query and fragment', $rm_same( $rm_nobody, $rm( 'https://example.test/author/real-five/?x=1#y' ) ) );
chk( 'rank math head: a later page', $rm_same( $rm_nobody, $rm( 'https://example.test/author/real-five/page/2/' ) ) );
chk( 'rank math head: ?author=N of the REST request reaches wp() and is gated', $rm_same( $rm_nobody, $rm( 'https://example.test/', array( 'author' => '5' ) ) ) );
chk( 'rank math head: ?author_name= of the REST request reaches wp() and is gated', $rm_same( $rm_nobody, $rm( 'https://example.test/', array( 'author_name' => 'real-five' ) ) ) );
chk( 'rank math head: ?author=N inside the url is ignored by Rank Math (home head, untouched)', $rm_same( $rm_home, $rm( 'https://example.test/?author=5' ) ) );
chk( 'rank math head: a nonexistent author URL keeps Rank Math\'s answer', $rm_same( $rm_nobody, $rm( 'https://example.test/author/nobody/' ) ) );
chk( 'rank math head: a public author is Rank Math\'s business', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-six/' ) ), needle: 'Real Six, Author at' ) );
chk( 'rank math head: the home page is Rank Math\'s business', $rm_same( $rm_home, $rm( 'https://example.test/' ) ) );
$rm_earlier = new WP_REST_Response( array( 'x' ), 418 );
chk( 'rank math head: an earlier dispatch result is kept and nothing is armed', $rm_earlier === $rm( 'https://example.test/author/real-five/', array(), $rm_earlier ) && ! $rm_armed() );
chk( 'rank math head: another route is untouched', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-five/', array(), null, '/rankmath/v1/other' ) ), needle: 'Real Five, Author at' ) );
// The archive gate's audience: the author themself and manage_options still see it.
$GLOBALS['jht_user_id'] = 5;
chk( 'rank math head: the hidden author themself gets Rank Math\'s answer', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-five/' ) ), needle: 'Real Five, Author at' ) );
$GLOBALS['jht_user_id']                = 0;
$GLOBALS['jht_caps']['manage_options'] = true;
chk( 'rank math head: an administrator gets Rank Math\'s answer', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-five/' ) ), needle: 'Real Five, Author at' ) );
$GLOBALS['jht_caps']['manage_options'] = false;

// Byline placeholders only: a mapped user and a placeholder without page flag are hidden.
$s = jht_sx_setup( array( 'byline_placeholders' => true ) );
jht_sx_ctx( 'front' );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'rank math head: placeholders on, a mapped user\'s URL answers as a nonexistent one', $rm_same( $rm_nobody, $rm( 'https://example.test/author/real-five/' ) ) );
chk( 'rank math head: placeholders on, a placeholder without its page answers as a nonexistent one', $rm_same( $rm_nobody, $rm( 'https://example.test/author/redaktion/' ) ) );
chk( 'rank math head: placeholders on, an unmapped user is untouched', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-six/' ) ), needle: 'Real Six, Author at' ) );
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '1' );
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'rank math head: a placeholder with its page is untouched', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/redaktion/' ) ), needle: 'Redaktion, Author at' ) );

// block_author_enum on the same route: no template_redirect runs there, so an `author=N` argument of the REST
// request mapped the ID to the name and canonical archive URL that the front end's ?author=N answers with a 404.
// The archive part is off here (author_archives core, placeholders off), so only the enumeration guard decides.
$rm_enum = static function ( array $settings ): array {
	$s = jht_sx_setup( $settings );
	$GLOBALS['jht_users'][6]['roles']              = array( 'author' );
	$GLOBALS['jht_options']['permalink_structure'] = '/%postname%/';
	jht_sx_ctx( 'front' );
	jpkcom_harden_trim_register_authors_features( $s );
	jpkcom_harden_trim_register_privacy_features( $s );
	return $s;
};
$rm_enum( array( 'block_author_enum' => true ) );
chk( 'rank math head enum: block_author_enum hooks the route without the archive part', 10 === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_rank_math_head_gate' ) && false === has_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate' ) );
chk( 'rank math head enum: ?author=N of the REST request with a path answers as a nonexistent author URL', $rm_same( $rm_nobody, $rm( 'https://example.test/page/1', array( 'author' => '6' ) ) ) );
chk( 'rank math head enum: the hook is disarmed after the request', ! $rm_armed() );
chk( 'rank math head enum: ?author=N of the REST request with the home URL answers as a nonexistent author URL', $rm_same( $rm_nobody, $rm( 'https://example.test/', array( 'author' => '6' ) ) ) );
chk( 'rank math head enum: a nonexistent ID answers the same', $rm_same( $rm_nobody, $rm( 'https://example.test/page/1', array( 'author' => '77' ) ) ) );
chk( 'rank math head enum: author_name is no enumeration probe (as on the front end)', str_contains( haystack: $rm_head( $rm( 'https://example.test/', array( 'author_name' => 'real-six' ) ) ), needle: 'Real Six, Author at' ) );
chk( 'rank math head enum: a pretty author URL is Rank Math\'s business', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-six/' ) ), needle: 'Real Six, Author at' ) );
chk( 'rank math head enum: the home page is Rank Math\'s business', $rm_same( $rm_home, $rm( 'https://example.test/' ) ) );
add_filter( 'jpkcom_harden_trim_author_enum_exempt', '__return_true' );
chk( 'rank math head enum: no exemption on the route (ActivityPub never answers it)', $rm_same( $rm_nobody, $rm( 'https://example.test/page/1', array( 'author' => '6' ) ) ) );
remove_filter( 'jpkcom_harden_trim_author_enum_exempt', '__return_true' );
$GLOBALS['jht_state']['logged_in'] = true;
chk( 'rank math head enum: a logged-in request gets Rank Math\'s answer (as on the front end)', str_contains( haystack: $rm_head( $rm( 'https://example.test/page/1', array( 'author' => '6' ) ) ), needle: 'Real Six, Author at' ) );
$GLOBALS['jht_state']['logged_in']             = false;
$GLOBALS['jht_options']['permalink_structure'] = '';
chk( 'rank math head enum: plain permalinks get Rank Math\'s answer (as on the front end)', str_contains( haystack: $rm_head( $rm( 'https://example.test/page/1', array( 'author' => '6' ) ) ), needle: 'Real Six, Author at' ) );
$rm_enum( array( 'block_author_enum' => false ) );
chk( 'rank math head enum: switched off, nothing hooks the route', false === has_filter( 'rest_dispatch_request', 'jpkcom_harden_trim_rank_math_head_gate' ) );
chk( 'rank math head enum: switched off, Rank Math answers as before', str_contains( haystack: $rm_head( $rm( 'https://example.test/page/1', array( 'author' => '6' ) ) ), needle: 'Real Six, Author at' ) );
// Both parts on: each decides by its own rules inside the one run.
$rm_enum( array( 'block_author_enum' => true, 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
chk( 'rank math head enum: with the archive part, a hidden author\'s URL still answers as a nonexistent one', $rm_same( $rm_nobody, $rm( 'https://example.test/author/real-five/' ) ) );
chk( 'rank math head enum: with the archive part, ?author=N of a public author answers as a nonexistent one', $rm_same( $rm_nobody, $rm( 'https://example.test/page/1', array( 'author' => '6' ) ) ) );
chk( 'rank math head enum: with the archive part, a public author\'s pretty URL is Rank Math\'s business', str_contains( haystack: $rm_head( $rm( 'https://example.test/author/real-six/' ) ), needle: 'Real Six, Author at' ) );

// Yoast's REST fields yoast_head and yoast_head_json on users (src/routes/yoast-head-rest-field.php:111, :194-199; read in Yoast 28.8):
// registered with register_rest_field() while its headless REST endpoints are on; core adds them in
// prepare_item_for_response() (class-wp-rest-users-controller.php:1132) before rest_prepare_user (:1151).
// For a user Yoast cannot answer, for_author() falls back to for_404() and the field is null
// (yoast-head-rest-field.php:158-162, :209-212). A hidden author's fields answer that null.
$yu      = static function ( int $user_id, array $fields = array( 'yoast_head', 'yoast_head_json' ) ): array {
	$user = get_userdata( $user_id );
	$data = array(
		'id'   => $user_id,
		'name' => $user->display_name,
		'link' => 'https://example.test/author/' . $user->user_nicename . '/',
	);
	foreach ( $fields as $field ) {
		$data[ $field ] = 'yoast_head' === $field ? '<title>' . $user->display_name . ', Author at Example Site</title>' : array( 'title' => $user->display_name . ', Author at Example Site', 'canonical' => $data['link'] );
	}
	$response = apply_filters( 'rest_prepare_user', new WP_REST_Response( $data, 200 ), $user, new WP_REST_Request( 'GET', '/wp/v2/users/' . $user_id ) );
	return array( 'in' => $data, 'out' => $response instanceof WP_REST_Response ? $response->get_data() : $response );
};
$yu_nulled = static fn( array $r ): bool => array_key_exists( 'yoast_head', $r['out'] ) && null === $r['out']['yoast_head'] && array_key_exists( 'yoast_head_json', $r['out'] ) && null === $r['out']['yoast_head_json']
	&& $r['in']['name'] === $r['out']['name'] && $r['in']['link'] === $r['out']['link'] && $r['in']['id'] === $r['out']['id'];
$yu_kept   = static fn( array $r ): bool => $r['in'] === $r['out'];

$s = jht_sx_setup( array() );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'yoast user head: default settings do not hook rest_prepare_user', false === has_filter( 'rest_prepare_user', 'jpkcom_harden_trim_yoast_user_head' ) );

// Restricted: 5 (subscriber) hidden, 6 (author) public.
$s = jht_sx_setup( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
$GLOBALS['jht_users'][6]['roles'] = array( 'author' );
jht_sx_ctx( 'front' );
$GLOBALS['jht_rest'] = true;
jpkcom_harden_trim_register_authors_features( $s );
chk( 'yoast user head: restricted hooks rest_prepare_user', 10 === has_filter( 'rest_prepare_user', 'jpkcom_harden_trim_yoast_user_head' ) );
chk( 'yoast user head: a hidden author\'s yoast_head and yoast_head_json are Yoast\'s null, the rest of the response untouched', $yu_nulled( $yu( 5 ) ) );
$r = $yu( 5, array( 'yoast_head_json' ) );
chk( 'yoast user head: only the requested field is answered (_fields), none is added', array_key_exists( 'yoast_head_json', $r['out'] ) && null === $r['out']['yoast_head_json'] && ! array_key_exists( 'yoast_head', $r['out'] ) );
chk( 'yoast user head: without Yoast\'s fields the response is untouched', $yu_kept( $yu( 5, array() ) ) );
chk( 'yoast user head: a public author keeps Yoast\'s fields', $yu_kept( $yu( 6 ) ) );
chk( 'yoast user head: a non-response is passed through', 'x' === apply_filters( 'rest_prepare_user', 'x', get_userdata( 5 ), null ) );
// The archive gate's audience (the author themself, manage_options) and, as for the byline rewrite over REST,
// every user with edit_posts: core's own fields of the same response (name, slug, link) already give them the
// archive, so Yoast's head of it reveals nothing more to them.
$GLOBALS['jht_user_id'] = 5;
chk( 'yoast user head: the hidden author themself keeps Yoast\'s fields', $yu_kept( $yu( 5 ) ) );
$GLOBALS['jht_user_id']                = 0;
$GLOBALS['jht_caps']['manage_options'] = true;
chk( 'yoast user head: an administrator keeps Yoast\'s fields', $yu_kept( $yu( 5 ) ) );
$GLOBALS['jht_caps']['manage_options'] = false;
$GLOBALS['jht_caps']['edit_posts']     = true;
chk( 'yoast user head: an editor without manage_options keeps Yoast\'s fields (edit_posts, as the byline rewrite\'s REST audience)', $yu_kept( $yu( 5 ) ) );
$GLOBALS['jht_caps']['edit_posts'] = false;
$GLOBALS['jht_user_id']            = 12;
chk( 'yoast user head: a logged-in user without edit_posts (subscriber) gets the null', $yu_nulled( $yu( 5 ) ) );
$GLOBALS['jht_user_id'] = 0;
$GLOBALS['jht_caps']['edit_posts'] = false;

// Byline placeholders only: a mapped user and a placeholder without page flag are hidden.
$s = jht_sx_setup( array( 'byline_placeholders' => true ) );
jht_sx_ctx( 'front' );
$GLOBALS['jht_rest'] = true;
jpkcom_harden_trim_register_authors_features( $s );
chk( 'yoast user head: placeholders on, a mapped user\'s fields are null', $yu_nulled( $yu( 5 ) ) );
$GLOBALS['jht_caps']['edit_posts'] = true;
chk( 'yoast user head: placeholders on, an editor keeps a mapped user\'s fields (the byline rewrite leaves authenticated REST of editors untouched)', $yu_kept( $yu( 5 ) ) );
chk( 'yoast user head: placeholders on, an editor keeps a page-less placeholder\'s fields', $yu_kept( $yu( 9 ) ) );
$GLOBALS['jht_caps']['edit_posts'] = false;
chk( 'yoast user head: placeholders on, a placeholder without its page is null', $yu_nulled( $yu( 9 ) ) );
chk( 'yoast user head: placeholders on, an unmapped user keeps Yoast\'s fields', $yu_kept( $yu( 6 ) ) );
jpkcom_harden_trim_set_user_flag( 9, 'jpkcom_harden_trim_placeholder_page', '1' );
jpkcom_harden_trim_hidden_author_ids( true );
chk( 'yoast user head: a placeholder with its page keeps Yoast\'s fields', $yu_kept( $yu( 9 ) ) );
$GLOBALS['jht_rest'] = false;

chk( 'no PHP notice, warning or deprecation', array() === $sx_php_errors );
if ( array() !== $sx_php_errors ) {
	fwrite( STDERR, implode( "\n", $sx_php_errors ) . "\n" );
}

summary();
