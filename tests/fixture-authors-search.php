<?php
/**
 * Fixture for test-authors-slugs.php: the user_search_columns filter in a
 * process without WP_CLI (the main suite loads the WP-CLI stubs, which define
 * the constant). Prints a JSON report. Not named test-*.php.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-users.php';

foreach ( array( 'settings-schema', 'settings-store', 'authors', 'features-authors' ) as $jht_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $jht_module . '.php';
}

$f   = 'jpkcom_harden_trim_filter_user_search_columns';
$out = array( 'wp_cli' => defined( constant_name: 'WP_CLI' ) );

$GLOBALS['jht_caps'] = array();
$out['plain']        = $f( array( 'user_login' ), 'x', null );
$out['mixed']        = $f( array( 'user_login', 'user_email' ), 'x', null );
$out['dedupe']       = $f( array( 'ID', 'user_login', 'user_email' ), 'x', null );
$out['without']      = $f( array( 'user_url' ), 'x', null );
$out['empty']        = $f( array(), 'x', null );

add_filter( 'user_search_columns', $f, 10, 3 );
$out['rest']         = apply_filters( 'user_search_columns', array( 'user_login' ), 'admin', null );

$GLOBALS['jht_caps'] = array( 'list_users' => true );
$out['list_users']   = $f( array( 'user_login' ), 'x', null );

echo json_encode( $out );
