<?php
/**
 * Router script for the built-in web server (`php -S`), used by
 * test-features-crawlers.php: real headers of the short 403 and 404.
 *
 * Plays index.php: registers the features, fires `init`, then `send_headers`
 * and `template_redirect`, then prints THEME where the theme would render.
 * Request headers steer it: X-Jht-On and X-Jht-Off (setting keys),
 * X-Jht-Code (the status WordPress decided on), X-Jht-Nosniff (another plugin
 * already sent that header), X-Jht-Found (WordPress found something, whatever
 * the status says), X-Jht-Printed (output before `init`).
 * X-Jht-Donotcachepage in the answer tells whether DONOTCACHEPAGE is defined.
 * Not a suite, hence not named test-*.php.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.4.0
 */

declare(strict_types=1);

define( 'WP_USE_THEMES', true );

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-crawlers.php';

foreach ( array( 'settings-schema', 'settings-store', 'features', 'features-security', 'features-crawlers' ) as $fx_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $fx_module . '.php';
}

// Both guard on headers_sent() like core.
function status_header( int $code, string $description = '' ): void {
	if ( ! headers_sent() ) {
		http_response_code( $code );
	}
}

function nocache_headers(): void {
	if ( ! headers_sent() ) {
		header( 'Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private' );
	}
}

function is_404(): bool {
	return ! isset( $_SERVER['HTTP_X_JHT_FOUND'] ) && ( 404 === $GLOBALS['fx_code'] || 410 === $GLOBALS['fx_code'] );
}

$fx_code     = (int) ( $_SERVER['HTTP_X_JHT_CODE'] ?? 200 );
$fx_keys     = static fn( string $name ): array => array_filter( explode( separator: ',', string: (string) ( $_SERVER[ $name ] ?? '' ) ) );
$fx_settings = array_merge( jpkcom_harden_trim_defaults(), array_fill_keys( $fx_keys( 'HTTP_X_JHT_ON' ), true ), array_fill_keys( $fx_keys( 'HTTP_X_JHT_OFF' ), false ) );

$GLOBALS['jht_options'] = array(
	'home'                             => 'https://example.test',
	'siteurl'                          => 'https://example.test',
	'permalink_structure'              => '/%postname%/',
	jpkcom_harden_trim_option_name() => array( 'schema' => 1, 'updated' => '', 'settings' => $fx_settings ),
);

header_register_callback( callback: static function (): void {
	header( 'X-Jht-Donotcachepage: ' . ( defined( 'DONOTCACHEPAGE' ) ? '1' : '0' ) );
} );

if ( isset( $_SERVER['HTTP_X_JHT_NOSNIFF'] ) ) {
	header( 'X-Content-Type-Options: nosniff' );
}

if ( isset( $_SERVER['HTTP_X_JHT_PRINTED'] ) ) {
	echo "printed\n";
	flush();
}

jpkcom_harden_trim_register_security_features( jpkcom_harden_trim_settings() );
jpkcom_harden_trim_register_crawlers_features( jpkcom_harden_trim_settings() );

do_action( 'init' );
status_header( $fx_code );
do_action( 'send_headers' );
do_action( 'template_redirect' );

echo 'THEME';
