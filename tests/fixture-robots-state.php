<?php
/**
 * Fixture for test-features-crawlers.php: prints jpkcom_harden_trim_robots_state().
 *
 * One process per case, because ABSPATH is a constant. JHT_ABSPATH sets it,
 * JHT_OPTIONS overrides the options home, siteurl and permalink_structure as
 * JSON. A home_url() that adds a language path, as multilingual plugins do,
 * must not change the answer. Not a suite, hence not named test-*.php.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.4.0
 */

declare(strict_types=1);

error_reporting( error_level: -1 );
ini_set( option: 'display_errors', value: '1' );

define( 'ABSPATH', (string) getenv( 'JHT_ABSPATH' ) );

function home_url( string $path = '' ): string {
	return 'https://example.test/en' . $path;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-crawlers.php';
require_once dirname( path: __DIR__ ) . '/includes/features-crawlers.php';

$GLOBALS['jht_options'] = array_merge(
	array( 'home' => 'https://example.test', 'siteurl' => 'https://example.test', 'permalink_structure' => '/%postname%/' ),
	(array) json_decode( json: (string) getenv( 'JHT_OPTIONS' ), associative: true )
);

if ( false !== getenv( 'JHT_BASEDIR' ) ) {
	ini_set( option: 'open_basedir', value: (string) getenv( 'JHT_BASEDIR' ) );
}

echo json_encode( jpkcom_harden_trim_robots_state() ) === 'null' ? 'null' : jpkcom_harden_trim_robots_state();
