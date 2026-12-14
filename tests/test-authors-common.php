<?php
/**
 * Tests for includes/authors.php (the shared author-protection helpers) and
 * for tests/stubs-users.php, the stub layer later author tasks build on.
 *
 * The ActivityPub-found cases run in tests/fixture-authors-activitypub.php,
 * because a constant cannot be undefined.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-users.php';
require_once dirname( path: __DIR__ ) . '/includes/authors.php';

// Not found: not paused.
jht_reset_wp();
jht_reset_users();
chk( 'no ActivityPub: not found', false === jpkcom_harden_trim_activitypub_found() );
chk( 'no ActivityPub: not paused', false === jpkcom_harden_trim_authors_paused() );
chk( 'single site: no transient written', array() === $GLOBALS['jht_site_transients'] );

// The filter has the last word, both ways.
add_filter( 'jpkcom_harden_trim_authors_paused', '__return_true' );
function __return_true(): bool {
	return true;
}
chk( 'filter can pause', true === jpkcom_harden_trim_authors_paused() );
$GLOBALS['jht_hooks'] = array();

// Multisite scan: site 3 lists ActivityPub, the network does not.
$GLOBALS['jht_state']['multisite'] = true;
$GLOBALS['jht_network']            = array(
	'sitewide' => array( 'akismet/akismet.php' ),
	'sites'    => array(
		1 => array( 'foo/not-activitypub.php', 'activitypub-extra/foo.php' ),
		2 => array(),
		3 => array( 'hello/hello.php', 'activitypub/activitypub.php' ),
	),
);
chk( 'multisite: a site with ActivityPub active pauses every site', true === jpkcom_harden_trim_activitypub_found() );
chk( 'multisite: cached in the site transient for an hour', 'yes' === ( $GLOBALS['jht_site_transients']['jpkcom_harden_trim_activitypub']['value'] ?? null ) && 3600 === ( $GLOBALS['jht_site_transients']['jpkcom_harden_trim_activitypub']['expiration'] ?? null ) );
chk( 'multisite: paused on site 1 although site 3 holds the plugin', true === jpkcom_harden_trim_authors_paused() );

$GLOBALS['jht_network']['sites'][3] = array();
$GLOBALS['jht_get_sites_scan']      = array();
chk( 'multisite: the cached answer is served without a rescan', true === jpkcom_harden_trim_activitypub_found() && array() === $GLOBALS['jht_get_sites_scan'] );

// Fresh scans.
$GLOBALS['jht_site_transients'] = array();
chk( 'multisite: nothing found when no file ends in /activitypub.php', false === jpkcom_harden_trim_activitypub_found() );
chk( 'multisite: negative answer cached', 'no' === ( $GLOBALS['jht_site_transients']['jpkcom_harden_trim_activitypub']['value'] ?? null ) );

$GLOBALS['jht_site_transients']   = array();
$GLOBALS['jht_network']['sitewide'] = array( 'activitypub/activitypub.php' );
$GLOBALS['jht_get_sites_scan']    = array();
chk( 'multisite: network-active ActivityPub is found without reading any site', true === jpkcom_harden_trim_activitypub_found() && array() === $GLOBALS['jht_get_sites_scan'] );

$GLOBALS['jht_site_transients'] = array();
$GLOBALS['jht_network']         = array( 'sitewide' => array(), 'sites' => array( 2 => array( 'x/activitypub.php' ) ) );
$GLOBALS['jht_get_sites_scan']  = array();
jpkcom_harden_trim_activitypub_found();
chk( 'multisite scan: every site, no limit', array( array( 'fields' => 'ids', 'number' => 0 ) ) === $GLOBALS['jht_get_sites_scan'] );
$GLOBALS['jht_state']['multisite'] = false;

// Per-site user flags.
jht_reset_users();
$GLOBALS['jht_state']['blog_id'] = 1;
$uid = jht_add_user( array( 'user_login' => 'anna' ) );
chk( 'flag absent reads as empty', '' === jpkcom_harden_trim_get_user_flag( $uid, 'jpkcom_harden_trim_author_archive' ) );
jpkcom_harden_trim_set_user_flag( $uid, 'jpkcom_harden_trim_author_archive', 'hidden' );
chk( 'flag round trip', 'hidden' === jpkcom_harden_trim_get_user_flag( $uid, 'jpkcom_harden_trim_author_archive' ) );
chk( 'flag is stored blog-prefixed', 'hidden' === ( $GLOBALS['jht_usermeta'][ $uid ]['wp_jpkcom_harden_trim_author_archive'] ?? null ) );
chk( 'flag of user 0 is never the current visitor\'s', ( function () use ( $uid ) { $GLOBALS['jht_user_id'] = $uid; $r = '' === jpkcom_harden_trim_get_user_flag( 0, 'jpkcom_harden_trim_author_archive' ) && 'hidden' === get_user_option( 'jpkcom_harden_trim_author_archive', 0 ); jpkcom_harden_trim_set_user_flag( 0, 'jpkcom_harden_trim_author_archive', 'x' ); return $r && 'hidden' === jpkcom_harden_trim_get_user_flag( $uid, 'jpkcom_harden_trim_author_archive' ); } )() );
jht_switch_site( 2 );
chk( 'flag absent on another site', '' === jpkcom_harden_trim_get_user_flag( $uid, 'jpkcom_harden_trim_author_archive' ) );
jpkcom_harden_trim_set_user_flag( $uid, 'jpkcom_harden_trim_author_archive', 'public' );
chk( 'flag on site 2 is stored as wp_2_', 'public' === ( $GLOBALS['jht_usermeta'][ $uid ]['wp_2_jpkcom_harden_trim_author_archive'] ?? null ) );
jht_switch_site( 1 );
chk( 'flag of site 1 untouched by site 2', 'hidden' === jpkcom_harden_trim_get_user_flag( $uid, 'jpkcom_harden_trim_author_archive' ) );
jpkcom_harden_trim_set_user_flag( $uid, 'jpkcom_harden_trim_author_archive', '' );
chk( 'an empty value deletes the flag', '' === jpkcom_harden_trim_get_user_flag( $uid, 'jpkcom_harden_trim_author_archive' ) && ! array_key_exists( key: 'wp_jpkcom_harden_trim_author_archive', array: $GLOBALS['jht_usermeta'][ $uid ] ) );

// Placeholder marker.
chk( 'unmarked user is no placeholder', false === jpkcom_harden_trim_is_placeholder( $uid ) );
update_user_meta( $uid, 'jpkcom_harden_trim_placeholder', '1' );
chk( 'marker "1" makes a placeholder', true === jpkcom_harden_trim_is_placeholder( $uid ) );
update_user_meta( $uid, 'jpkcom_harden_trim_placeholder', '0' );
chk( 'any other marker value does not', false === jpkcom_harden_trim_is_placeholder( $uid ) );
chk( 'unknown and zero IDs are no placeholder', false === jpkcom_harden_trim_is_placeholder( 99999 ) && false === jpkcom_harden_trim_is_placeholder( 0 ) );

// The stub layer itself.
$a = jht_add_user( array( 'user_login' => 'bob', 'user_nicename' => 'bobby', 'roles' => array( 'author' ) ) );
chk( 'stub: get_user_by id, slug and login', get_user_by( 'id', $a )->user_login === 'bob' && get_user_by( 'slug', 'bobby' )->ID === $a && get_user_by( 'login', 'bob' )->ID === $a && false === get_user_by( 'slug', 'nope' ) );
chk( 'stub: get_userdata carries roles and fields', array( 'author' ) === get_userdata( $a )->roles && 'bobby' === get_userdata( $a )->user_nicename );
chk( 'stub: username_exists', $a === username_exists( 'bob' ) && null === username_exists( 'nobody' ) );
update_user_meta( $a, 'k', 'v' );
chk( 'stub: get_users include, exclude, meta, fields', array( (string) $a ) === get_users( array( 'include' => array( $a ), 'fields' => 'ids' ) ) && array( (string) $uid ) === get_users( array( 'exclude' => array( $a ), 'fields' => 'ids' ) ) && array( (string) $a ) === get_users( array( 'meta_key' => 'k', 'meta_value' => 'v', 'fields' => 'ids' ) ) && array() === get_users( array( 'meta_key' => 'k', 'meta_value' => 'x', 'fields' => 'ids' ) ) && $a === get_users( array( 'include' => array( $a ) ) )[0]->ID );
$GLOBALS['jht_post_counts'][ $a ] = 4;
chk( 'stub: count_user_posts', '4' === count_user_posts( $a ) && '0' === count_user_posts( $uid ) );
$GLOBALS['jht_caps']               = array( 'list_users' => true );
$GLOBALS['jht_user_caps'][ $uid ]  = array( 'edit_users' => true );
chk( 'stub: caps', current_user_can( 'list_users' ) && user_can( $a, 'list_users' ) && user_can( $uid, 'edit_users' ) && ! user_can( $uid, 'list_users' ) );

$seen = array();
add_filter(
	'wp_pre_insert_user_data',
	static function ( $data, $update, $id, $userdata ) use ( &$seen ) {
		$seen[]               = array( $update, $id, $userdata['ID'] ?? null );
		$GLOBALS['jht_seen_data'][] = array( 'data' => $data, 'userdata' => $userdata );
		$data['user_nicename'] = 'filtered-' . $data['user_nicename'];
		return $data;
	},
	10,
	4
);
$res = wp_update_user( array( 'ID' => $a, 'display_name' => 'Bob B' ) );
chk( 'stub: wp_update_user applies wp_pre_insert_user_data with 4 args and keeps the result', $a === $res && array( true, $a, $a ) === $seen[0] && 'bob' === $GLOBALS['jht_seen_data'][0]['userdata']['user_login'] && 'bobby' === $GLOBALS['jht_seen_data'][0]['userdata']['user_nicename'] && ! array_key_exists( key: 'user_login', array: $GLOBALS['jht_seen_data'][0]['data'] ) && 'filtered-bobby' === $GLOBALS['jht_users'][ $a ]['user_nicename'] && 'Bob B' === $GLOBALS['jht_users'][ $a ]['display_name'] );
$new = wp_insert_user( array( 'user_login' => 'cy', 'user_pass' => '*', 'role' => '', 'user_email' => '' ) );
chk( 'stub: wp_insert_user applies the filter as an insert, hashes the pass before the filter and stores an empty role', is_int( $new ) && array( false, null, null ) === $seen[1] && 'hashed:*' === $GLOBALS['jht_seen_data'][1]['data']['user_pass'] && 'hashed:*' === $GLOBALS['jht_users'][ $new ]['user_pass'] && array() === $GLOBALS['jht_users'][ $new ]['roles'] );
chk( 'stub: wp_insert_user refuses a duplicate login', wp_insert_user( array( 'user_login' => 'cy' ) ) instanceof WP_Error );
$pu = array();
add_action( 'profile_update', static function ( $id, $old, $ud ) use ( &$pu ) { $pu = array( $id, $old->display_name, $ud['display_name'] ); }, 10, 3 );
wp_update_user( array( 'ID' => $a, 'display_name' => 'Bob C' ) );
chk( 'stub: profile_update gets the old user object and the merged data', array( $a, 'Bob B', 'Bob C' ) === $pu );
chk( 'stub: get_users fields=ids returns numeric strings', array( (string) $a ) === get_users( array( 'include' => array( $a ), 'fields' => 'ids' ) ) );
wp_delete_user( $new );
chk( 'stub: wp_delete_user removes user and meta and logs it', false === get_userdata( $new ) && array( $new ) === $GLOBALS['jht_deleted_users'] );
chk( 'stub: sanitize_title and sanitize_user', 'hello-world' === sanitize_title( 'Hello World!' ) && 'ab c' === sanitize_user( 'ab  c<b>', true ) );

// ActivityPub found, in subprocesses.
foreach ( array( 'constant', 'class' ) as $mode ) {
	$run = jht_run_fixture( __DIR__ . '/fixture-authors-activitypub.php', array( 'JHT_AP_MODE' => $mode ) );
	$out = json_decode( json: $run['out'], associative: true );
	chk( "ActivityPub via {$mode}: fixture ran (" . trim( string: $run['out'] ) . ')', 0 === $run['exit'] && is_array( $out ) );
	chk( "ActivityPub via {$mode}: found and paused", true === ( $out['found'] ?? null ) && true === ( $out['paused'] ?? null ) );
	chk( "ActivityPub via {$mode}: the filter can still unpause", false === ( $out['filtered'] ?? null ) );
	chk( "ActivityPub via {$mode}: all five authors keys report activitypub", array( 'activitypub' ) === ( $out['author_reasons'] ?? null ) && 5 === ( $out['author_count'] ?? null ) );
	chk( "ActivityPub via {$mode}: other keys keep their own reason", 'off' === ( $out['other_reason'] ?? null ) );
	chk( "ActivityPub via {$mode}: the kill switch still comes first", 'kill_switch' === ( $out['killed_reason'] ?? null ) );
}

summary();
