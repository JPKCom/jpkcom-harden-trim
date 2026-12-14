<?php
/**
 * Fixture for test-authors-common.php: ActivityPub is found.
 *
 * JHT_AP_MODE selects how: `constant` defines ACTIVITYPUB_PLUGIN_VERSION,
 * `class` declares \Activitypub\Activitypub. Prints a JSON report of the
 * pause and of the status reasons. Not named test-*.php: it is the subject of
 * a suite (constants cannot be undefined in the parent process).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-cli.php';
require_once __DIR__ . '/stubs-users.php';

foreach ( array( 'settings-schema', 'settings-store', 'status', 'authors' ) as $jht_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $jht_module . '.php';
}

if ( 'class' === getenv( 'JHT_AP_MODE' ) ) {
	eval( 'namespace Activitypub; class Activitypub {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
} else {
	define( 'ACTIVITYPUB_PLUGIN_VERSION', '9.5.0' );
}

jht_reset_admin();
jht_reset_users();

$out = array(
	'found'  => jpkcom_harden_trim_activitypub_found(),
	'paused' => jpkcom_harden_trim_authors_paused(),
);

add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => false );
$out['filtered'] = jpkcom_harden_trim_authors_paused();
$GLOBALS['jht_hooks'] = array();

$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
	'schema'   => 1,
	'updated'  => '',
	'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_archives' => 'restricted', 'author_slugs' => 'protected' ) ),
);
jpkcom_harden_trim_settings_reset_cache();

$rows    = array_column( jpkcom_harden_trim_status()['settings'], null, 'key' );
$authors = array_filter( $rows, static fn( array $r ): bool => 'authors' === $r['group'] );

$out['author_reasons'] = array_values( array_unique( array_column( $authors, 'reason' ) ) );
$out['author_count']   = count( $authors );
$out['other_reason']   = $rows['asset_version']['reason'];

define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );
$rows                  = array_column( jpkcom_harden_trim_status()['settings'], null, 'key' );
$out['killed_reason']  = $rows['author_archives']['reason'];

echo json_encode( $out );
