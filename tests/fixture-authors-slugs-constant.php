<?php
/**
 * Fixture for test-authors-slugs.php: the multisite slug policy with a
 * wp-config constant (JHT_SLUG_MODE=constant) or the kill switch
 * (JHT_SLUG_MODE=killswitch). Prints a JSON report. Not named test-*.php.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-cli.php';
require_once __DIR__ . '/stubs-users.php';

foreach ( array( 'settings-schema', 'settings-store', 'status', 'authors', 'authors-slugs' ) as $jht_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $jht_module . '.php';
}

jht_reset_admin();
jht_reset_users();

$GLOBALS['jht_state']['multisite'] = true;
$GLOBALS['jht_state']['main_site'] = 1;
$GLOBALS['jht_state']['blog_id']   = 2;
$GLOBALS['jht_network']            = array( 'sitewide' => array( 'jpkcom-harden-trim/jpkcom-harden-trim.php' ), 'sites' => array() );

$name = jpkcom_harden_trim_option_name();
$GLOBALS['jht_sites'][1] = array( $name => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_slugs' => 'core', 'author_slug_self_service' => true ) ) ) );
$GLOBALS['jht_options']  = array( $name => array( 'schema' => 1, 'updated' => '', 'settings' => jpkcom_harden_trim_defaults() ) );
jpkcom_harden_trim_settings_reset_cache();

$out = array();

if ( 'killswitch' === getenv( 'JHT_SLUG_MODE' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );
	define( 'JPKCOM_HARDEN_TRIM_AUTHOR_SLUGS', 'protected' );
	$p               = jpkcom_harden_trim_author_slug_policy();
	$out['mode']     = $p['mode'];
	$out['reason']   = $p['reason'];
	$out['switched'] = $GLOBALS['jht_switch_log'];
} else {
	// One constant only: the other key still comes from the main site.
	define( 'JPKCOM_HARDEN_TRIM_AUTHOR_SLUGS', 'protected' );
	$p                            = jpkcom_harden_trim_author_slug_policy();
	$out['partial_mode']          = $p['mode'];
	$out['partial_self_service']  = $p['self_service'];
	define( 'JPKCOM_HARDEN_TRIM_AUTHOR_SLUG_SELF_SERVICE', false );
	jpkcom_harden_trim_author_slug_policy_reset();
	$GLOBALS['jht_switch_log'] = array();
	$p                         = jpkcom_harden_trim_author_slug_policy();
	$out['mode']               = $p['mode'];
	$out['self_service']       = $p['self_service'];
	$out['reason']             = $p['reason'];
	$out['switched']           = $GLOBALS['jht_switch_log'];
}

echo json_encode( $out );
