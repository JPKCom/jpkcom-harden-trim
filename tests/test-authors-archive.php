<?php
/**
 * Tests for the author archive decision and the template_redirect gate
 * (includes/authors.php, includes/features-authors.php).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-users.php';
require_once __DIR__ . '/stubs-query.php';

$root = dirname( path: __DIR__ );

// Any notice, warning or deprecation is a failure (checked at the end).
$au_php_errors = array();
set_error_handler( static function ( int $no, string $str, string $file, int $line ) use ( &$au_php_errors ): bool {
	if ( $no & ( E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_WARNING | E_USER_DEPRECATED ) ) {
		$au_php_errors[] = "$str ($file:$line)";
	}
	return true;
} );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_URL' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_URL', value: 'https://example.test/wp-content/plugins/jpkcom-harden-trim/' );
}

foreach ( array( 'settings-schema', 'settings-store', 'features', 'authors', 'features-authors' ) as $jht_module ) {
	require_once $root . '/includes/' . $jht_module . '.php';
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

if ( ! function_exists( function: 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return (int) ( $GLOBALS['jht_user_id'] ?? 0 );
	}
}

/**
 * Fresh state with the given settings stored.
 *
 * @param array<string,mixed> $settings Overrides.
 * @return array<string,mixed> The effective settings.
 */
function jht_au_setup( array $settings = array() ): array {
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

	return jpkcom_harden_trim_settings();
}

/**
 * Run the gate on a request.
 *
 * @param array<string,mixed> $vars  Parsed request.
 * @param array<string,mixed> $flags Query flags.
 * @param WP_User|null        $obj   Queried object.
 * @return WP_Query
 */
function jht_au_gate( array $vars, array $flags = array(), ?WP_User $obj = null ): WP_Query {
	unset( $GLOBALS['jht_status'], $GLOBALS['jht_nocache'] );
	$GLOBALS['wp']       = (object) array( 'query_vars' => $vars );
	$GLOBALS['wp_query'] = jht_query_with_posts( $flags );
	if ( null !== $obj ) {
		$GLOBALS['wp_query']->queried_object    = $obj;
		$GLOBALS['wp_query']->queried_object_id = $obj->ID;
	}
	jpkcom_harden_trim_author_archive_gate();

	return $GLOBALS['wp_query'];
}

$restricted = array( 'author_archives' => 'restricted' );

// Decision.
$s      = jht_au_setup();
$author = jht_add_user( array( 'user_login' => 'anna', 'roles' => array( 'author' ) ) );
$u      = get_userdata( $author );
chk( 'core mode, no placeholders: always public', true === jpkcom_harden_trim_author_archive_public( $u, $s ) );

$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'author' ) ) );
$author = jht_add_user( array( 'user_login' => 'anna', 'roles' => array( 'author' ) ) );
$u = get_userdata( $author );
chk( 'restricted, role listed: public', true === jpkcom_harden_trim_author_archive_public( $u, $s ) );

$s = jht_au_setup( $restricted );
$author = jht_add_user( array( 'user_login' => 'anna', 'roles' => array( 'author' ) ) );
$u = get_userdata( $author );
chk( 'restricted, empty roles: hidden', false === jpkcom_harden_trim_author_archive_public( $u, $s ) );

jpkcom_harden_trim_set_user_flag( $author, 'jpkcom_harden_trim_author_archive', 'public' );
chk( 'override public beats role list', true === jpkcom_harden_trim_author_archive_public( $u, $s ) );

$s2 = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'author' ) ) );
$author = jht_add_user( array( 'user_login' => 'anna', 'roles' => array( 'author' ) ) );
$u = get_userdata( $author );
jpkcom_harden_trim_set_user_flag( $author, 'jpkcom_harden_trim_author_archive', 'hidden' );
chk( 'override hidden beats role list', false === jpkcom_harden_trim_author_archive_public( $u, $s2 ) );
jpkcom_harden_trim_set_user_flag( $author, 'jpkcom_harden_trim_author_archive', 'bogus' );
chk( 'unknown override value is ignored', true === jpkcom_harden_trim_author_archive_public( $u, $s2 ) );

$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'administrator' ) ) );
$sa = jht_add_user( array( 'user_login' => 'root', 'roles' => array() ) );
$GLOBALS['jht_state']['multisite'] = true;
$GLOBALS['jht_state']['super_admins'] = array( $sa );
$sau = get_userdata( $sa );
chk( 'super admin counts as administrator on multisite', true === jpkcom_harden_trim_author_archive_public( $sau, $s ) );
$GLOBALS['jht_state']['multisite'] = false;
chk( 'single site: the same user without roles is hidden', false === jpkcom_harden_trim_author_archive_public( $sau, $s ) );

// Placeholders.
$s = jht_au_setup( array( 'byline_placeholders' => true ) );
$real = jht_add_user( array( 'user_login' => 'real', 'roles' => array( 'author' ) ) );
$ph   = jht_add_user( array( 'user_login' => 'redaktion', 'roles' => array() ) );
update_user_meta( $ph, 'jpkcom_harden_trim_placeholder', '1' );
$ru = get_userdata( $real );
$pu = get_userdata( $ph );
chk( 'byline_for: not mapped is 0', 0 === jpkcom_harden_trim_byline_for( $real ) );
jpkcom_harden_trim_set_user_flag( $real, 'jpkcom_harden_trim_byline', (string) $ph );
chk( 'byline_for: string ID compared as int', $ph === jpkcom_harden_trim_byline_for( $real ) );
chk( 'mapped real author hidden even in core mode with placeholders on', false === jpkcom_harden_trim_author_archive_public( $ru, $s ) );
chk( 'placeholder without page flag hidden', false === jpkcom_harden_trim_author_archive_public( $pu, $s ) );
jpkcom_harden_trim_set_user_flag( $ph, 'jpkcom_harden_trim_placeholder_page', '1' );
chk( 'placeholder with page flag public', true === jpkcom_harden_trim_author_archive_public( $pu, $s ) );
jpkcom_harden_trim_set_user_flag( $real, 'jpkcom_harden_trim_byline', '99999' );
chk( 'byline_for: mapped ID that is no placeholder is 0', 0 === jpkcom_harden_trim_byline_for( $real ) );
chk( 'unmapped real author public again in core mode', true === jpkcom_harden_trim_author_archive_public( $ru, $s ) );
jpkcom_harden_trim_set_user_flag( $real, 'jpkcom_harden_trim_byline', (string) $ph );
chk( 'byline_for: 0 for a user that is gone', 0 === jpkcom_harden_trim_byline_for( 4242 ) );
$off = jht_au_setup( array( 'byline_placeholders' => false ) );
chk( 'byline_for: 0 when placeholders are off', 0 === jpkcom_harden_trim_byline_for( $real ) );

// Restricted with a public role: rule 2 still hides the mapped author.
$s = jht_au_setup( $restricted + array( 'byline_placeholders' => true, 'author_archive_roles' => array( 'author' ) ) );
$real = jht_add_user( array( 'user_login' => 'real', 'roles' => array( 'author' ) ) );
$ph   = jht_add_user( array( 'user_login' => 'redaktion', 'roles' => array( 'author' ) ) );
update_user_meta( $ph, 'jpkcom_harden_trim_placeholder', '1' );
jpkcom_harden_trim_set_user_flag( $real, 'jpkcom_harden_trim_byline', (string) $ph );
chk( 'restricted: mapped author hidden although the role is listed', false === jpkcom_harden_trim_author_archive_public( get_userdata( $real ), $s ) );
chk( 'restricted: placeholder hidden without page flag although the role is listed', false === jpkcom_harden_trim_author_archive_public( get_userdata( $ph ), $s ) );

// Filter.
$s = jht_au_setup();
$author = jht_add_user( array( 'user_login' => 'anna' ) );
add_filter( 'jpkcom_harden_trim_author_archive_public', static fn( bool $p, WP_User $user ): bool => false, 10, 2 );
chk( 'filter has the final say', false === jpkcom_harden_trim_author_archive_public( get_userdata( $author ), $s ) );

// Registration.
$s = jht_au_setup();
jpkcom_harden_trim_register_authors_features( $s );
chk( 'defaults: no hook', array() === array_filter( $GLOBALS['jht_hooks'] ) );
$s = jht_au_setup( $restricted );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'restricted: gate on template_redirect@0', in_array( needle: 'jpkcom_harden_trim_author_archive_gate', haystack: $GLOBALS['jht_hooks']['template_redirect'][0] ?? array(), strict: true ) );
$s = jht_au_setup( array( 'byline_placeholders' => true ) );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'placeholders on: gate registered', in_array( needle: 'jpkcom_harden_trim_author_archive_gate', haystack: $GLOBALS['jht_hooks']['template_redirect'][0] ?? array(), strict: true ) );
$s = jht_au_setup( $restricted );
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
jpkcom_harden_trim_register_authors_features( $s );
chk( 'paused: nothing registered', array() === array_filter( $GLOBALS['jht_hooks']['template_redirect'] ?? array() ) );

// Gate.
$s = jht_au_setup( $restricted );
$hidden = jht_add_user( array( 'user_login' => 'anna', 'roles' => array( 'author' ) ) );
$hu     = get_userdata( $hidden );
$flags  = array( 'is_author' => true, 'is_archive' => true );

$q = jht_au_gate( array( 'author_name' => 'anna' ), $flags, $hu );
chk( '/author/<slug>/ of hidden author: 404, status, nocache', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) && true === ( $GLOBALS['jht_nocache'] ?? null ) );
chk( '/author/<slug>/: queried object, posts cleared', null === $q->queried_object && array() === $q->posts && null === ( $GLOBALS['post'] ?? null ) );

$q = jht_au_gate( array( 'author' => (string) $hidden ) );
chk( '?author=N plain permalinks, logged-in non-admin: 404', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
$GLOBALS['jht_state']['logged_in'] = true;
$GLOBALS['jht_user_id'] = 555;
$q = jht_au_gate( array( 'author' => (string) $hidden ) );
chk( '?author=N, other logged-in user: 404', true === $q->is_404 );

$q = jht_au_gate( array( 'author_name' => 'anna' ) );
chk( '?author_name=<slug> without archive flag: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author_name' => 'random/anna' ) );
chk( 'hierarchical author_name resolves by its last segment', true === $q->is_404 );

$q = jht_au_gate( array( 'author' => (string) $hidden, 'feed' => 'rss2' ), $flags + array( 'is_feed' => true ), $hu );
chk( 'author feed of hidden author: 404, is_feed cleared', true === $q->is_404 && false === $q->is_feed );

$GLOBALS['jht_user_id'] = $hidden;
$q = jht_au_gate( array( 'author_name' => 'anna' ), $flags, $hu );
chk( 'the author themself sees it: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) && null !== $q->queried_object );
$GLOBALS['jht_user_id'] = 555;
$GLOBALS['jht_caps']['manage_options'] = true;
$q = jht_au_gate( array( 'author_name' => 'anna' ), $flags, $hu );
chk( 'manage_options sees it: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$GLOBALS['jht_caps'] = array();

$q = jht_au_gate( array( 'author' => '9999' ) );
chk( 'unknown author ID: 404 (R10, was untouched)', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
$q = jht_au_gate( array( 'author_name' => 'nobody' ) );
chk( 'unknown author_name: 404 (R10, was untouched)', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
$q = jht_au_gate( array( 'author' => '1,2' ) );
chk( 'author list of nonexistent users: 404 (compound, no hidden-vs-nonexistent oracle)', true === $q->is_404 );
$q = jht_au_gate( array() );
chk( 'no author request: untouched', false === $q->is_404 );

jpkcom_harden_trim_set_user_flag( $hidden, 'jpkcom_harden_trim_author_archive', 'public' );
$q = jht_au_gate( array( 'author_name' => 'anna' ), $flags, $hu );
chk( 'public archive: untouched', false === $q->is_404 );

// Fix rounds: singular requests, author list parsing, sanitize_title_for_query.
$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'author' ) ) );
$pub  = jht_add_user( array( 'user_login' => 'pub', 'roles' => array( 'author' ) ) );
$hid  = jht_add_user( array( 'user_login' => 'hid', 'roles' => array( 'subscriber' ) ) );
$hid2 = jht_add_user( array( 'user_login' => 'hid2', 'roles' => array( 'subscriber' ) ) );
$pub2 = jht_add_user( array( 'user_login' => 'pub2', 'roles' => array( 'author' ) ) );
$GLOBALS['jht_user_id'] = 555;

$GLOBALS['jht_cache_users_calls'] = array();
$q = jht_au_gate( array( 'author' => (string) $hid ), array( 'is_singular' => true, 'is_single' => true ) );
chk( 'singular + ?author=<hidden ID>: 404 (core applies the author clause to singular queries too)', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
$q = jht_au_gate( array( 'author_name' => 'hid' ), array( 'is_singular' => true ) );
chk( 'singular + ?author_name=<hidden slug>: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author' => (string) $pub2 ), array( 'is_singular' => true, 'is_single' => true ) );
chk( 'singular + ?author=<public non-author>: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => '9999' ), array( 'is_singular' => true ) );
chk( 'single nonexistent ID: 404 (R10, was untouched)', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );

// Compound constraints: every referenced user must exist, be a member and be public.
foreach ( array(
	'public,nonexistent'      => "$pub,9999",
	'public,hidden'           => "$pub,$hid",
	'-hidden'                 => "-$hid",
	'-nonexistent'            => '-9999',
	'public,-nonexistent'     => "$pub,-9999",
) as $label => $value ) {
	$q = jht_au_gate( array( 'author' => $value ), array( 'is_singular' => true ) );
	chk( "compound ($label): 404", true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
}
$q = jht_au_gate( array( 'author' => "$pub,$pub2" ), array( 'is_singular' => true ) );
chk( 'compound public,public (members): untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => "-$pub" ), array( 'is_singular' => true ) );
chk( 'compound -public (member): untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$GLOBALS['jht_nonmembers'] = array( $pub2 );
$q = jht_au_gate( array( 'author' => "$pub,$pub2" ), array( 'is_singular' => true ) );
chk( 'compound with a public non-member of this blog: untouched (R11, was 404: membership not required)', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$GLOBALS['jht_nonmembers'] = array();
$q = jht_au_gate( array( 'author' => (string) $pub, 'author_name' => 'pub2' ), array( 'is_singular' => true ) );
chk( 'author=public & author_name=public (members): untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => '9999', 'author_name' => 'pub2' ), array( 'is_singular' => true ) );
chk( 'author=nonexistent & public author_name: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author' => (string) $pub, 'author_name' => 'nobodyxyz' ), array( 'is_singular' => true ) );
chk( 'author=public & nonexistent author_name: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author' => (string) $pub, 'author_name' => 'hid' ), array( 'is_singular' => true ) );
chk( 'author=public & hidden author_name: 404', true === $q->is_404 );

$GLOBALS['jht_cache_users_calls'] = array();
jht_au_gate( array( 'author' => "$pub,$pub2,$hid" ) );
chk( 'cache_users() primes the whole ID list once', array( array( $pub, $pub2, $hid ) ) === $GLOBALS['jht_cache_users_calls'] );

$pu = get_userdata( $pub );
foreach ( array(
	'list 5,6'          => "$pub,$hid",
	'negative -5,6'     => "-$pub,$hid",
	'whitespace (deliberate over-block, core would read 56)' => "$hid $pub2",
	'encoded comma'     => "$pub%2C$hid",
	'hidden first'      => "$hid,$pub",
	'second hidden'     => "$pub,$pub2,$hid2",
) as $label => $value ) {
	$q = jht_au_gate( array( 'author' => $value ), array( 'is_author' => true, 'is_archive' => true ), $pu );
	chk( "author list ($label): 404", true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
}
$q = jht_au_gate( array( 'author' => "-$pub,$hid" ) );
chk( 'author list -5,6 without queried object: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author' => "$pub,$pub2" ), array( 'is_author' => true ), $pu );
chk( 'author list of public authors only: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => "-$hid,$pub" ), array( 'is_author' => true ), $pu );
chk( 'negative hidden ID: 404 (no which-post-did-H-write oracle)', true === $q->is_404 );

$GLOBALS['jht_stfq_calls'] = array();
jht_au_gate( array( 'author_name' => 'hid' ) );
chk( 'author_name goes through sanitize_title_for_query()', array( 'hid' ) === $GLOBALS['jht_stfq_calls'] );

// Mapping to an existing user without the marker, and to a deleted placeholder.
$s = jht_au_setup( $restricted + array( 'byline_placeholders' => true, 'author_archive_roles' => array( 'author' ) ) );
$real = jht_add_user( array( 'user_login' => 'real', 'roles' => array( 'author' ) ) );
$notph = jht_add_user( array( 'user_login' => 'notph', 'roles' => array( 'author' ) ) );
jpkcom_harden_trim_set_user_flag( $real, 'jpkcom_harden_trim_byline', (string) $notph );
chk( 'mapped to an existing non-placeholder: byline_for 0', 0 === jpkcom_harden_trim_byline_for( $real ) );
chk( 'mapped to a non-placeholder: falls back to the role rule, no notice', true === jpkcom_harden_trim_author_archive_public( get_userdata( $real ), $s ) && ! isset( $GLOBALS['jht_doing_it_wrong'] ) );
$gone = jht_add_user( array( 'user_login' => 'gone', 'roles' => array() ) );
update_user_meta( $gone, 'jpkcom_harden_trim_placeholder', '1' );
jpkcom_harden_trim_set_user_flag( $real, 'jpkcom_harden_trim_byline', (string) $gone );
chk( 'mapped to a live placeholder: mapped', $gone === jpkcom_harden_trim_byline_for( $real ) );
$GLOBALS['jht_usermeta'][ $gone ]['jpkcom_harden_trim_placeholder'] = '1';
unset( $GLOBALS['jht_users'][ $real ] );
chk( 'the real user is gone (placeholder still valid): byline_for 0 via get_userdata', 0 === jpkcom_harden_trim_byline_for( $real ) );

// R10: any author constraint needs every referenced user to exist, be a member and be public.
$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'author' ) ) );
$pub = jht_add_user( array( 'user_login' => 'pub', 'roles' => array( 'author' ) ) );
$hid = jht_add_user( array( 'user_login' => 'hid', 'roles' => array( 'subscriber' ) ) );
$GLOBALS['jht_user_id'] = 555;
foreach ( array(
	'hidden,'    => "$hid,",
	'nonexistent,' => '9999,',
	'public,'    => "$pub,",
	'N,0'        => "$pub,0",
	'0,N'        => "0,$pub",
	'N,-'        => "$pub,-",
	','          => ',',
	'0,0'        => '0,0',
) as $label => $value ) {
	$q = jht_au_gate( array( 'author' => $value ), array( 'is_author' => true, 'is_archive' => true ) );
	chk( "author=$label: 404", true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
}
$q = jht_au_gate( array( 'author_name' => 'nobodyxyz', 'feed' => 'feed' ), array( 'is_feed' => true ) );
chk( '/author/<nonexistent>/feed/ shape: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author_name' => 'nobodyxyz', 's' => 'y' ), array( 'is_search' => true ) );
chk( 'search + nonexistent author_name: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author_name' => 'nobodyxyz', 'category_name' => 'news' ), array( 'is_archive' => true ) );
chk( 'term archive + nonexistent author_name: 404', true === $q->is_404 );
$q = jht_au_gate( array( 'author_name' => 'pub' ), array( 'is_author' => true, 'is_archive' => true ), get_userdata( $pub ) );
chk( 'plain public author archive: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => (string) $pub ), array( 'is_singular' => true ) );
chk( 'public author on singular: untouched', false === $q->is_404 );
$q = jht_au_gate( array( 'author' => '0' ) );
chk( 'author=0: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => '' ) );
chk( 'empty author: untouched', false === $q->is_404 );
$q = jht_au_gate( array( 'p' => '7' ), array( 'is_singular' => true ) );
chk( 'no author constraint: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );

// R11: no membership requirement; constraint and invalid parts from the stripped reading only.
$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'administrator' ) ) );
$sa = jht_add_user( array( 'user_login' => 'root', 'roles' => array() ) );
$GLOBALS['jht_state']['multisite']    = true;
$GLOBALS['jht_state']['super_admins'] = array( $sa );
$GLOBALS['jht_nonmembers']            = array( $sa );
$GLOBALS['jht_user_id']               = 555;
$q = jht_au_gate( array( 'author_name' => 'root' ), array( 'is_author' => true, 'is_archive' => true ), get_userdata( $sa ) );
chk( 'super admin without a role on this site, public by the role rule: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$q = jht_au_gate( array( 'author' => (string) $sa ) );
chk( '?author=<super admin without site role>: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$GLOBALS['jht_state']['multisite']    = false;
$GLOBALS['jht_state']['super_admins'] = array();
$GLOBALS['jht_nonmembers']            = array();

$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'author' ) ) );
$removed = jht_add_user( array( 'user_login' => 'removed', 'roles' => array() ) );
$GLOBALS['jht_nonmembers'] = array( $removed );
$GLOBALS['jht_user_id']    = 555;
$q = jht_au_gate( array( 'author' => (string) $removed ) );
chk( 'removed user (exists, no role), restricted: 404', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
$s = jht_au_setup( array( 'byline_placeholders' => true ) );
$removed = jht_add_user( array( 'user_login' => 'removed', 'roles' => array() ) );
$GLOBALS['jht_nonmembers'] = array( $removed );
$GLOBALS['jht_user_id']    = 555;
$q = jht_au_gate( array( 'author' => (string) $removed ) );
chk( 'removed user, core mode with placeholders on: untouched', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
$GLOBALS['jht_nonmembers'] = array();

$s = jht_au_setup( $restricted + array( 'author_archive_roles' => array( 'author' ) ) );
$pub = jht_add_user( array( 'user_login' => 'pub', 'roles' => array( 'author' ) ) );
$GLOBALS['jht_user_id'] = 555;
foreach ( array(
	'5%20' => "$pub ",
	'%205' => " $pub",
	'5+'   => "$pub+",
) as $label => $value ) {
	$q = jht_au_gate( array( 'author' => $value ) );
	chk( "author=$label of a public author: untouched (core strips to the ID)", false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
}
$q = jht_au_gate( array( 'author' => 'abc' ) );
chk( 'author=abc: untouched (no constraint after stripping)', false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
chk( 'author_ids(abc): no constraint, not invalid, no IDs', array( 'constraint' => false, 'invalid' => false, 'ids' => array() ) === jpkcom_harden_trim_author_ids( 'abc' ) );
foreach ( array( '00', '-0' ) as $value ) {
	$q = jht_au_gate( array( 'author' => $value ) );
	chk( "author=$value: untouched (core: '0' == value, no author clause)", false === $q->is_404 && ! isset( $GLOBALS['jht_status'] ) );
}
jht_add_user( array( 'ID' => 1020, 'user_login' => 'pub1020', 'roles' => array( 'author' ) ) );
jht_add_user( array( 'ID' => 10, 'user_login' => 'hid10', 'roles' => array( 'subscriber' ) ) );
$q = jht_au_gate( array( 'author' => '1020' ) );
chk( 'author=1020 (public): untouched', false === $q->is_404 );
$q = jht_au_gate( array( 'author' => '10 20' ) );
chk( 'author="10 20": core reads public 1020, the decoded reading adds hidden 10: 404', true === $q->is_404 );

$au_before = count( $au_php_errors );
$q = jht_au_gate( array( 'author' => '-9223372036854775808' ) );
chk( 'author=PHP_INT_MIN: 404', true === $q->is_404 && 404 === ( $GLOBALS['jht_status'] ?? null ) );
chk( 'author=PHP_INT_MIN: no deprecation', count( $au_php_errors ) === $au_before );
$q = jht_au_gate( array( 'author' => "$pub,123456789012345678901" ) );
chk( 'author part with more than 19 digits: 404', true === $q->is_404 && count( $au_php_errors ) === $au_before );
chk( 'author_ids: PHP_INT_MIN part is invalid', true === jpkcom_harden_trim_author_ids( '-9223372036854775808' )['invalid'] && count( $au_php_errors ) === $au_before );


// Rank Math builds its Paper (title, og:title, og:url, JSON-LD WebPage) on `wp`, before this gate:
// the forced 404 must rebuild it, or the head of the 404 names the hidden author.
$q = jht_au_gate( array( 'author' => '10' ) );
chk( 'Rank Math absent: the 404 is answered without it', true === $q->is_404 && ! class_exists( class: '\RankMath\Paper\Paper', autoload: false ) );
require_once __DIR__ . '/stubs-rankmath.php';
\RankMath\Paper\Paper::get();
$GLOBALS['jht_rm_paper_resets'] = array();
$q = jht_au_gate( array( 'author' => '10' ) );
chk( 'Rank Math: the forced 404 resets the cached Paper exactly once', true === $q->is_404 && 1 === count( $GLOBALS['jht_rm_paper_resets'] ) );
chk( 'Rank Math: the Paper is rebuilt from the 404 (is_404, no author, no queried object)', array( array( 'is_404' => true, 'is_author' => false, 'queried' => null ) ) === $GLOBALS['jht_rm_paper_resets'] );
$GLOBALS['jht_rm_paper_resets'] = array();
$q = jht_au_gate( array( 'author' => '1020' ) );
chk( 'Rank Math: a public author leaves the Paper alone', false === $q->is_404 && array() === $GLOBALS['jht_rm_paper_resets'] );
$GLOBALS['jht_rm_paper_resets'] = array();
jpkcom_harden_trim_force_404( $GLOBALS['wp_query'] );
chk( 'Rank Math: every force_404() caller (block_author_enum too) resets the Paper', 1 === count( $GLOBALS['jht_rm_paper_resets'] ) );

restore_error_handler();
chk( 'no PHP notice, warning or deprecation: ' . implode( ' | ', $au_php_errors ), array() === $au_php_errors );

summary();
