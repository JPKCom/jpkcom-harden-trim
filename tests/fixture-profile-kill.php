<?php
/**
 * Fixture for test-admin-authors.php: the kill switch is on while the slug
 * mode is `protected` (the single-site policy ignores the kill switch, so the
 * field, the save and the bulk handler must check it themselves). Prints a
 * JSON report.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-users.php';

define( 'JPKCOM_HARDEN_TRIM_FILE', dirname( path: __DIR__ ) . '/jpkcom-harden-trim.php' );
define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );

foreach ( array( 'settings-schema', 'settings-store', 'authors', 'authors-slugs', 'features-authors', 'authors-placeholders', 'admin-page', 'admin-authors', 'admin-profile' ) as $jht_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $jht_module . '.php';
}

if ( ! function_exists( function: 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( function: 'get_author_posts_url' ) ) {
	function get_author_posts_url( $author_id, $author_nicename = '' ) {
		return home_url( '/author/' . $author_nicename . '/' );
	}
}

jht_reset_admin();
jht_reset_users();
$GLOBALS['jht_state']['blog_id']   = 1;
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_caps']               = array( 'manage_options' => true, 'edit_user' => true );
jht_add_user( array( 'ID' => 201, 'user_login' => 'anna', 'display_name' => 'Anna', 'roles' => array( 'author' ) ) );
jht_add_user( array( 'ID' => 202, 'user_login' => 'bernd', 'display_name' => 'Bernd', 'roles' => array( 'author' ) ) );

$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
	'schema'   => 1,
	'updated'  => '',
	'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_slugs' => 'protected' ) ),
);
jpkcom_harden_trim_settings_reset_cache();

ob_start();
jpkcom_harden_trim_render_slug_field( get_userdata( 202 ) );
$field = (string) ob_get_clean();

$_POST    = array( 'jpkcom_harden_trim_slug_action' => 'random' );
$_REQUEST = array( 'jpkcom_harden_trim_slug_nonce' => 'nonce-jpkcom_harden_trim_slug_202' );
jpkcom_harden_trim_save_slug_field( 202 );

$_POST    = array();
$_REQUEST = array( '_wpnonce' => 'nonce-jpkcom_harden_trim_protect_slugs' );
$url      = '';
try {
	jpkcom_harden_trim_handle_protect_slugs();
} catch ( JhtRedirect $e ) {
	$url = $e->url;
}

ob_start();
jpkcom_harden_trim_render_authors_users( jpkcom_harden_trim_settings() );
$users_html = (string) ob_get_clean();

echo json_encode(
	array(
		'policy'         => jpkcom_harden_trim_author_slug_policy()['mode'],
		'editable'       => str_contains( $field, '<input' ),
		'save_unchanged' => 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'],
		'bulk_unchanged' => 'anna' === $GLOBALS['jht_users'][201]['user_nicename'],
		'bulk_url'       => $url,
		'bulk_form'      => str_contains( $users_html, 'jpkcom_harden_trim_protect_slugs' ),
	)
);
