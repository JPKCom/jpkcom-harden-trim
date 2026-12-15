<?php
/**
 * Fixture for test-admin-authors.php: ActivityPub is found, the settings page
 * is rendered and a JSON report of the Authors section is printed.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-users.php';

define( 'JPKCOM_HARDEN_TRIM_FILE', dirname( path: __DIR__ ) . '/jpkcom-harden-trim.php' );
define( 'ACTIVITYPUB_PLUGIN_VERSION', '9.5.0' );

foreach ( array( 'settings-schema', 'settings-store', 'authors', 'authors-placeholders', 'admin-page', 'admin-authors' ) as $jht_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $jht_module . '.php';
}

jht_reset_admin();
jht_reset_users();

jpkcom_harden_trim_settings_reset_cache();
ob_start();
jpkcom_harden_trim_render_page();
$html = (string) ob_get_clean();

$start   = (int) strpos( $html, 'id="jht-authors"' );
$end     = (int) strpos( $html, 'id="jht-security"' );
$section = substr( $html, $start, $end - $start );
$warns   = jpkcom_harden_trim_authors_warnings( jpkcom_harden_trim_settings() );

$GLOBALS['jht_options']['permalink_structure'] = '/%author%/%postname%/';
$posts_404 = str_contains( implode( ' ', jpkcom_harden_trim_authors_warnings( array( 'author_archives' => 'restricted' ) + jpkcom_harden_trim_settings() ) ), 'answer 404 too' );

echo json_encode(
	array(
		'paused_warning' => str_contains( $section, 'jht-warning' ) && str_contains( $section, 'currently paused' ),
		'paused_first'   => array() !== $warns && str_contains( $warns[0], 'currently paused' ),
		'posts_404'      => $posts_404,
		'note'           => str_contains( $section, 'not its target group' ),
	)
);
