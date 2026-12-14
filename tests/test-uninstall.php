<?php
/**
 * Tests for uninstall.php: nothing happens without WP_UNINSTALL_PLUGIN; the
 * option and leftover notice transients go on a single site and on every site
 * of a network.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.0.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$root = dirname( path: __DIR__ );

chk( 'uninstall.php exists', is_file( filename: $root . '/uninstall.php' ) );

if ( ! is_file( filename: $root . '/uninstall.php' ) ) {
	summary();
}

/**
 * Run one uninstall scenario.
 *
 * @param string $mode direct, single or multisite.
 * @param array  $env  Extra environment for the fixture (JHT_PLACEHOLDERS, JHT_POSTS).
 * @return array{exit: int, log: ?array, out: string}
 */
function jht_uninstall( string $mode, array $env = array() ): array {
	$run = jht_run_fixture( __DIR__ . '/fixture-uninstall.php', array_merge( array( 'JHT_MODE' => $mode, 'JHT_PLACEHOLDERS' => '', 'JHT_POSTS' => '' ), $env ) );
	$log = json_decode( $run['out'], true );
	return array( 'exit' => $run['exit'], 'log' => is_array( $log ) ? $log : null, 'out' => $run['out'] );
}

/**
 * Entries of one kind from a log.
 *
 * @param array  $log  Log.
 * @param string $kind First element of an entry.
 * @return list<array>
 */
function jht_entries( array $log, string $kind ): array {
	return array_values( array: array_filter( array: $log, callback: static fn( array $e ): bool => $kind === $e[0] ) );
}

// Without WP_UNINSTALL_PLUGIN.

$run = jht_uninstall( 'direct' );
chk( 'direct: clean output (' . substr( string: $run['out'], offset: 0, length: 300 ) . ')', is_array( $run['log'] ) );
chk( 'direct: nothing deleted, nothing queried', array() === $run['log'] );

// Single site.

$run = jht_uninstall( 'single' );
$log = $run['log'] ?? array();
chk( 'single: exits 0, clean output (' . substr( string: $run['out'], offset: 0, length: 300 ) . ')', 0 === $run['exit'] && is_array( $run['log'] ) );
chk( 'single: settings and random content rules record deleted', array( array( 'delete_option', 1, 'jpkcom_harden_trim_settings' ), array( 'delete_option', 1, 'jpkcom_harden_trim_random_rules' ) ) === jht_entries( $log, 'delete_option' ) );
$jht_q = jht_entries( $log, 'get_col' );
chk( 'single: one query for leftover notice transients', 1 === count( $jht_q ) );
chk( 'single: LIKE pattern escapes the underscores', isset( $jht_q[0][2] ) && str_contains( haystack: $jht_q[0][2], needle: "wp_options WHERE option_name LIKE '\\_transient\\_jpkcom\\_harden\\_trim\\_notice\\_%'" ) );
// The family updater caches under jpk_git_update_<md5 of the plugin directory> (+ _fail, _lock).
$jht_upd = 'jpk_git_update_' . md5( string: basename( path: $root ) );
$jht_notice_only = static fn( array $entries ): array => array_values( array: array_filter( array: $entries, callback: static fn( array $e ): bool => str_starts_with( haystack: (string) $e[2], needle: 'jpkcom_harden_trim_notice_' ) ) );
$jht_updater_only = static fn( array $entries ): array => array_values( array: array_filter( array: $entries, callback: static fn( array $e ): bool => str_starts_with( haystack: (string) $e[2], needle: 'jpk_git_update_' ) ) );
chk( 'single: leftover transient deleted through delete_transient', array( array( 'delete_transient', 1, 'jpkcom_harden_trim_notice_1' ) ) === $jht_notice_only( jht_entries( $log, 'delete_transient' ) ) );
chk( 'single: updater cache transients deleted', array( array( 'delete_transient', 1, $jht_upd ), array( 'delete_transient', 1, $jht_upd . '_fail' ), array( 'delete_transient', 1, $jht_upd . '_lock' ) ) === $jht_updater_only( jht_entries( $log, 'delete_transient' ) ) );
chk( 'single: network-wide updater cache deleted once', array( array( 'delete_site_transient', 1, $jht_upd ), array( 'delete_site_transient', 1, $jht_upd . '_fail' ), array( 'delete_site_transient', 1, $jht_upd . '_lock' ) ) === $jht_updater_only( jht_entries( $log, 'delete_site_transient' ) ) );
chk( 'single: no site switching', array() === jht_entries( $log, 'switch_to_blog' ) && array() === jht_entries( $log, 'get_sites' ) );

// Multisite.

$run = jht_uninstall( 'multisite' );
$log = $run['log'] ?? array();
chk( 'multisite: exits 0, clean output (' . substr( string: $run['out'], offset: 0, length: 300 ) . ')', 0 === $run['exit'] && is_array( $run['log'] ) );
chk( 'multisite: every site queried, without a limit', array( array( 'get_sites', array( 'fields' => 'ids', 'number' => 0 ) ) ) === jht_entries( $log, 'get_sites' ) );
chk( 'multisite: switches to every site', array( array( 'switch_to_blog', 1 ), array( 'switch_to_blog', 2 ), array( 'switch_to_blog', 3 ) ) === jht_entries( $log, 'switch_to_blog' ) );
chk( 'multisite: restores after every switch', 3 === count( jht_entries( $log, 'restore_current_blog' ) ) );
chk(
	'multisite: settings and random content rules record deleted on every site',
	array(
		array( 'delete_option', 1, 'jpkcom_harden_trim_settings' ),
		array( 'delete_option', 1, 'jpkcom_harden_trim_random_rules' ),
		array( 'delete_option', 2, 'jpkcom_harden_trim_settings' ),
		array( 'delete_option', 2, 'jpkcom_harden_trim_random_rules' ),
		array( 'delete_option', 3, 'jpkcom_harden_trim_settings' ),
		array( 'delete_option', 3, 'jpkcom_harden_trim_random_rules' ),
	) === jht_entries( $log, 'delete_option' )
);
chk(
	'multisite: leftover transients deleted on every site',
	array(
		array( 'delete_transient', 1, 'jpkcom_harden_trim_notice_1' ),
		array( 'delete_transient', 2, 'jpkcom_harden_trim_notice_2' ),
		array( 'delete_transient', 3, 'jpkcom_harden_trim_notice_3' ),
	) === $jht_notice_only( jht_entries( $log, 'delete_transient' ) )
);
chk( 'multisite: updater cache transients deleted on every site', 9 === count( $jht_updater_only( jht_entries( $log, 'delete_transient' ) ) ) && array( 1, 1, 1, 2, 2, 2, 3, 3, 3 ) === array_map( callback: static fn( array $e ): int => (int) $e[1], array: $jht_updater_only( jht_entries( $log, 'delete_transient' ) ) ) );
chk( 'multisite: network-wide updater cache deleted once, not per site', array( array( 'delete_site_transient', 1, $jht_upd ), array( 'delete_site_transient', 1, $jht_upd . '_fail' ), array( 'delete_site_transient', 1, $jht_upd . '_lock' ) ) === $jht_updater_only( jht_entries( $log, 'delete_site_transient' ) ) );
$jht_order = array_map( callback: static fn( array $e ): string => $e[0], array: array_values( array: array_filter( array: $log, callback: static fn( array $e ): bool => in_array( needle: $e[0], haystack: array( 'switch_to_blog', 'delete_option', 'restore_current_blog' ), strict: true ) ) ) );
chk( 'multisite: each delete happens between switch and restore', array( 'switch_to_blog', 'delete_option', 'delete_option', 'restore_current_blog', 'switch_to_blog', 'delete_option', 'delete_option', 'restore_current_blog', 'switch_to_blog', 'delete_option', 'delete_option', 'restore_current_blog' ) === $jht_order );

// Authors data (§9).

$jht_arch = 'jpkcom_harden_trim_author_archive';
$jht_byl  = 'jpkcom_harden_trim_byline';
$jht_page = 'jpkcom_harden_trim_placeholder_page';
$jht_mark = 'jpkcom_harden_trim_placeholder';
$jht_meta = static fn( array $log ): array => array_map( callback: static fn( array $e ): array => array( $e[1], $e[4], $e[3], $e[5], $e[6] ), array: jht_entries( $log, 'delete_metadata' ) );

$run = jht_uninstall( 'single' );
$log = $run['log'] ?? array();
chk(
	'single: blog-prefixed user options deleted for every user, in order, then the marker',
	array(
		array( 1, 'wp_' . $jht_arch, 0, '', true ),
		array( 1, 'wp_' . $jht_byl, 0, '', true ),
		array( 1, 'wp_' . $jht_page, 0, '', true ),
		array( 1, $jht_mark, 0, '', true ),
	) === $jht_meta( $log )
);
chk( 'single: user deletions use the user meta type', array( 'user' ) === array_values( array_unique( array_map( callback: static fn( array $e ): string => $e[2], array: jht_entries( $log, 'delete_metadata' ) ) ) ) );
chk( 'single: the ActivityPub detection cache is a site transient and deleted', in_array( needle: array( 'delete_site_transient', 1, 'jpkcom_harden_trim_activitypub' ), haystack: jht_entries( $log, 'delete_site_transient' ), strict: true ) );
chk( 'single: the ActivityPub scan lock is deleted too', in_array( needle: array( 'delete_site_transient', 1, 'jpkcom_harden_trim_activitypub_lock' ), haystack: jht_entries( $log, 'delete_site_transient' ), strict: true ) );
chk( 'single: user.php loaded, ms.php not', array( array( 'require', 'user.php' ) ) === jht_entries( $log, 'require' ) );
chk( 'single: no placeholders, no deletion, no post count', array() === jht_entries( $log, 'wp_delete_user' ) && array() === jht_entries( $log, 'wpmu_delete_user' ) && array() === jht_entries( $log, 'count_posts' ) );
chk( 'single: slugs untouched (no nicename or user_login write, no update_user)', ! str_contains( haystack: (string) $run['out'], needle: 'user_nicename' ) );

$run = jht_uninstall( 'single', array( 'JHT_PLACEHOLDERS' => '10,11', 'JHT_POSTS' => '11:1' ) );
$log = $run['log'] ?? array();
chk( 'single: placeholder without posts deleted with wp_delete_user, no reassign', array( array( 'wp_delete_user', 1, 10, null ) ) === jht_entries( $log, 'wp_delete_user' ) );
chk( 'single: placeholder owning a post is kept', array() === array_filter( array: jht_entries( $log, 'wp_delete_user' ), callback: static fn( array $e ): bool => 11 === $e[2] ) );
chk( 'single: wpmu_delete_user not used', array() === jht_entries( $log, 'wpmu_delete_user' ) );
$jht_kinds = array_column( array: $log, column_key: 0 );
chk( 'single: the marker is deleted after the placeholder deletion', array_search( needle: 'wp_delete_user', haystack: $jht_kinds, strict: true ) < array_key_last( array: $jht_kinds ) && array_search( needle: 'wp_delete_user', haystack: $jht_kinds, strict: true ) < array_search( needle: 'delete_metadata', haystack: array_reverse( array: $jht_kinds, preserve_keys: true ), strict: true ) );

$run = jht_uninstall( 'multisite' );
$log = $run['log'] ?? array();
$jht_ms_meta = array();
foreach ( array( 1, 2, 3 ) as $b ) {
	$p = 1 === $b ? 'wp_' : 'wp_' . $b . '_';
	foreach ( array( $jht_arch, $jht_byl, $jht_page ) as $n ) {
		$jht_ms_meta[] = array( $b, $p . $n, 0, '', true );
	}
}
$jht_ms_meta[] = array( 1, $jht_mark, 0, '', true );
chk( 'multisite: user options deleted per site with that site\'s prefix, the marker once after the loop', $jht_ms_meta === $jht_meta( $log ) );
chk( 'multisite: the marker is deleted exactly once', 1 === count( array_filter( array: jht_entries( $log, 'delete_metadata' ), callback: static fn( array $e ): bool => $jht_mark === $e[4] ) ) );
chk( 'multisite: user.php and ms.php loaded', array( array( 'require', 'user.php' ), array( 'require', 'ms.php' ) ) === jht_entries( $log, 'require' ) );
chk( 'multisite: the ActivityPub site transient deleted once', 1 === count( array_filter( array: jht_entries( $log, 'delete_site_transient' ), callback: static fn( array $e ): bool => 'jpkcom_harden_trim_activitypub' === $e[2] ) ) );

$run = jht_uninstall( 'multisite', array( 'JHT_PLACEHOLDERS' => '10,11', 'JHT_POSTS' => '11:2' ) );
$log = $run['log'] ?? array();
chk( 'multisite: a placeholder without posts on any site is deleted with wpmu_delete_user', 1 === count( jht_entries( $log, 'wpmu_delete_user' ) ) && 10 === ( jht_entries( $log, 'wpmu_delete_user' )[0][2] ?? 0 ) );
chk( 'multisite: a placeholder with posts on site 2 is kept', ! in_array( needle: 11, haystack: array_column( array: jht_entries( $log, 'wpmu_delete_user' ), column_key: 2 ), strict: true ) );
chk( 'multisite: wp_delete_user not used', array() === jht_entries( $log, 'wp_delete_user' ) );
$jht_counts = array_values( array: array_filter( array: jht_entries( $log, 'count_posts' ), callback: static fn( array $e ): bool => 10 === $e[2] ) );
chk( 'multisite: posts counted on every site for every placeholder', array( 1, 2, 3 ) === array_map( callback: static fn( array $e ): int => (int) $e[1], array: $jht_counts ) );
chk( 'multisite: the count covers every post type and status', ! str_contains( haystack: (string) ( $jht_counts[0][3] ?? '' ), needle: 'post_status' ) && ! str_contains( haystack: (string) ( $jht_counts[0][3] ?? '' ), needle: 'post_type' ) );
chk( 'multisite: no deletion before the last site was counted', ( static function () use ( $log ): bool {
	$last_count = -1;
	$first_del  = PHP_INT_MAX;
	foreach ( $log as $i => $e ) {
		if ( 'count_posts' === $e[0] ) {
			$last_count = $i;
		}
		if ( in_array( needle: $e[0], haystack: array( 'wpmu_delete_user', 'wp_delete_user' ), strict: true ) ) {
			$first_del = min( $first_del, $i );
		}
	}
	return $last_count >= 0 && $last_count < $first_del;
} )() );

// The literal names in uninstall.php are the plugin's own names.
$jht_src = (string) file_get_contents( filename: $root . '/uninstall.php' );
foreach ( array( 'authors.php', 'authors-placeholders.php', 'features-authors.php' ) as $jht_f ) {
	$jht_plugin_src = (string) file_get_contents( filename: $root . '/includes/' . $jht_f );
	foreach ( array( $jht_arch, $jht_byl, $jht_page, $jht_mark ) as $jht_n ) {
		if ( str_contains( haystack: $jht_plugin_src, needle: "'" . $jht_n . "'" ) ) {
			$jht_seen[ $jht_n ] = true;
		}
	}
}
chk( 'pin: each literal uninstall.php uses appears as a literal in the plugin code', 4 === count( $jht_seen ?? array() ) );
foreach ( array( $jht_arch, $jht_byl, $jht_page, $jht_mark, 'jpkcom_harden_trim_activitypub' ) as $jht_n ) {
	chk( 'pin: uninstall.php carries ' . $jht_n, str_contains( haystack: $jht_src, needle: "'" . $jht_n . "'" ) );
}
chk( 'pin: the ActivityPub transient is the one the plugin sets', str_contains( haystack: (string) file_get_contents( filename: $root . '/includes/authors.php' ), needle: "set_site_transient( 'jpkcom_harden_trim_activitypub'" ) );
chk( 'pin: the ActivityPub scan lock is the one the plugin sets, and uninstall.php deletes it', str_contains( haystack: (string) file_get_contents( filename: $root . '/includes/authors.php' ), needle: "set_site_transient( 'jpkcom_harden_trim_activitypub_lock'" ) && str_contains( haystack: $jht_src, needle: "delete_site_transient( 'jpkcom_harden_trim_activitypub_lock' )" ) );
chk( 'pin: uninstall.php never rewrites slugs', ! str_contains( haystack: $jht_src, needle: 'wp_update_user' ) && ! str_contains( haystack: $jht_src, needle: '$wpdb->update' ) );

// Source guards.

$jht_src = (string) file_get_contents( filename: $root . '/uninstall.php' );
chk( 'source: strict types', str_contains( haystack: $jht_src, needle: 'declare(strict_types=1);' ) );
chk( 'source: WP_UNINSTALL_PLUGIN guard before any work', 1 === preg_match( '/^<\?php.*?if \( ! defined\( constant_name: \'WP_UNINSTALL_PLUGIN\' \) \) \{\s*exit;\s*\}/s', $jht_src ) && strpos( haystack: $jht_src, needle: 'WP_UNINSTALL_PLUGIN' ) < strpos( haystack: $jht_src, needle: 'delete_option' ) );

summary();
