<?php
/**
 * Fixture for test-cli.php: `wp harden-trim` on a multisite, where the slug
 * keys `author_slugs` and `author_slug_self_service` follow the main site's
 * policy (authors-slugs.php) and a sub-site never decides them. Runs as its
 * own process, once per constant combination (a constant cannot be undefined).
 *
 * JHT_DEFINE  JSON object constant name => value, defined before the modules load.
 * JHT_CASES   JSON list of cases, each
 *             {
 *               "blog":    current blog id (the main site is 1),
 *               "multisite": bool (default true),
 *               "network": whether the plugin is network-active (default true),
 *               "sub":     this site's stored settings (overrides over the defaults),
 *               "main":    the main site's stored settings (multisite),
 *               "call":    [subcommand, args, assoc_args],
 *               "file":    optional JSON text written to a temp file whose path
 *                          replaces the argument "@file"
 *             }
 *
 * Prints a JSON list, per case: the halt message, the CLI log, this site's
 * stored settings after the call, whether the option was written, and the
 * main site's stored settings.
 *
 * The admin modules are deliberately NOT loaded: WP-CLI is not is_admin().
 *
 * Not named test-*.php on purpose: CI runs tests/test-*.php and this is not a
 * suite, it is the subject of one.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-cli.php';
require_once __DIR__ . '/stubs-users.php';

$fcs_defines = json_decode( json: (string) getenv( 'JHT_DEFINE' ), associative: true );

foreach ( is_array( $fcs_defines ) ? $fcs_defines : array() as $fcs_name => $fcs_value ) {
	define( $fcs_name, $fcs_value );
}

define( 'JPKCOM_HARDEN_TRIM_FILE', dirname( path: __DIR__ ) . '/jpkcom-harden-trim.php' );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_VERSION' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_VERSION', value: '1.3.0' );
}

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_IMPORT_MAX_BYTES' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_IMPORT_MAX_BYTES', value: 65536 );
}

foreach ( array( 'settings-schema', 'settings-store', 'status', 'authors', 'authors-slugs', 'import-export', 'cli' ) as $fcs_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $fcs_module . '.php';
}

$fcs_cases = json_decode( json: (string) getenv( 'JHT_CASES' ), associative: true );
$fcs_name  = jpkcom_harden_trim_option_name();
$fcs_net   = 'jpkcom-harden-trim/jpkcom-harden-trim.php';
$fcs_tmp   = sys_get_temp_dir() . '/jht-cli-subsite-' . getmypid() . '.json';
$fcs_out   = array();

foreach ( is_array( $fcs_cases ) ? $fcs_cases : array() as $fcs_case ) {
	jht_reset_admin();
	jht_reset_users();

	$fcs_blog = (int) ( $fcs_case['blog'] ?? 2 );
	$fcs_main = array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), (array) ( $fcs_case['main'] ?? array() ) ) );

	$GLOBALS['jht_state']['multisite']    = (bool) ( $fcs_case['multisite'] ?? true );
	$GLOBALS['jht_state']['main_site']    = 1;
	$GLOBALS['jht_state']['blog_id']      = $fcs_blog;
	$GLOBALS['jht_state']['super_admins'] = array();
	$GLOBALS['jht_network']               = array( 'sitewide' => ( $fcs_case['network'] ?? true ) ? array( $fcs_net ) : array(), 'sites' => array() );
	$GLOBALS['jht_sites']                 = array( 1 => array( $fcs_name => $fcs_main ) );
	$GLOBALS['jht_options'][ $fcs_name ]  = 1 === $fcs_blog ? $fcs_main : array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), (array) ( $fcs_case['sub'] ?? array() ) ) );
	jpkcom_harden_trim_settings_reset_cache();
	jpkcom_harden_trim_author_slug_policy_reset();

	$fcs_call = (array) $fcs_case['call'];
	$fcs_args = (array) ( $fcs_call[1] ?? array() );

	if ( isset( $fcs_case['file'] ) ) {
		file_put_contents( $fcs_tmp, (string) $fcs_case['file'] );
		$fcs_args = array_map( static fn( $a ) => '@file' === $a ? $fcs_tmp : $a, $fcs_args );
	}

	$fcs_halt  = jht_cli( (string) $fcs_call[0], $fcs_args, (array) ( $fcs_call[2] ?? array() ) );
	$fcs_out[] = array(
		'halt'    => $fcs_halt,
		'log'     => WP_CLI::$log,
		'stored'  => $GLOBALS['jht_options'][ $fcs_name ]['settings'] ?? array(),
		'written' => '' !== ( $GLOBALS['jht_options'][ $fcs_name ]['updated'] ?? '' ),
		'main'    => 1 === $fcs_blog ? ( $GLOBALS['jht_options'][ $fcs_name ]['settings'] ?? array() ) : ( $GLOBALS['jht_sites'][1][ $fcs_name ]['settings'] ?? array() ),
	);
}

@unlink( $fcs_tmp );

echo json_encode( $fcs_out );
exit( 0 );
