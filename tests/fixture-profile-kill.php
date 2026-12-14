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

// The user table under the kill switch (author_archives restricted): refused with
// authors_disabled, no archive override written (as WP-CLI `archive set` / `byline set`).
$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['author_archives'] = 'restricted';
jpkcom_harden_trim_settings_reset_cache();
$ut_meta  = $GLOBALS['jht_usermeta'] ?? array();
$_POST    = array( 'jht_users' => array( '201' => array( 'archive' => 'hidden' ), '202' => array( 'archive' => 'public' ) ) );
$_REQUEST = array( '_wpnonce' => 'nonce-jpkcom_harden_trim_authors_users' );
$ut_url   = 'returned';
try {
	jpkcom_harden_trim_handle_authors_users();
} catch ( JhtRedirect $e ) {
	$ut_url = $e->url;
}
$ut_kept = $ut_meta === ( $GLOBALS['jht_usermeta'] ?? array() );
$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['author_archives'] = 'core';
jpkcom_harden_trim_settings_reset_cache();

// Placeholders under the kill switch (byline_placeholders on): create, edit and
// the page flag are refused with authors_disabled and write nothing; delete stays
// allowed (clean-up path, as WP-CLI `placeholder delete`).
$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['byline_placeholders'] = true;
jpkcom_harden_trim_settings_reset_cache();
jht_add_user( array( 'ID' => 204, 'user_login' => 'ph-redaktion', 'display_name' => 'Redaktion', 'roles' => array( 'author' ) ) );
$GLOBALS['jht_usermeta'][204]['jpkcom_harden_trim_placeholder'] = '1';
$GLOBALS['jht_user_id']                                         = 7;

/**
 * Run a placeholder handler; die:<status>, the redirect URL or `returned`.
 *
 * @param string               $fn     Handler.
 * @param array<string, mixed> $post   POST body.
 * @param string               $action Nonce action.
 * @return string
 */
function pk_run( string $fn, array $post, string $action ): string {
	$_POST    = $post;
	$_REQUEST = array( '_wpnonce' => 'nonce-' . $action );
	try {
		$fn();
	} catch ( JhtDie $e ) {
		return 'die:' . $e->status;
	} catch ( JhtRedirect $e ) {
		return $e->url;
	}
	return 'returned';
}

$pk_users   = count( $GLOBALS['jht_users'] );
$pk_meta    = $GLOBALS['jht_usermeta'];
$pk_save    = 'jpkcom_harden_trim_handle_placeholder_save';
$pk_act     = 'jpkcom_harden_trim_placeholder_save';
$ph_create  = pk_run( $pk_save, array( 'jht_ph' => array( 'display_name' => 'Neu', 'slug' => 'neu' ) ), $pk_act );
$ph_created = count( $GLOBALS['jht_users'] ) !== $pk_users;
$ph_edit    = pk_run( $pk_save, array( 'jht_ph' => array( 'id' => '204', 'display_name' => 'Hijack', 'slug' => 'hijack', 'author_page' => '1' ) ), $pk_act );
$ph_flag    = pk_run( $pk_save, array( 'jht_ph_scope' => 'page', 'jht_ph' => array( 'id' => '204', 'author_page' => '1' ) ), $pk_act );
$ph_kept    = 'Redaktion' === $GLOBALS['jht_users'][204]['display_name'] && 'ph-redaktion' === $GLOBALS['jht_users'][204]['user_nicename'] && $pk_meta === $GLOBALS['jht_usermeta'];
$GLOBALS['jht_caps']['manage_options'] = false;
$ph_nocap   = pk_run( $pk_save, array( 'jht_ph' => array( 'display_name' => 'Neu' ) ), $pk_act );
$GLOBALS['jht_caps']['manage_options'] = true;
$ph_delete  = pk_run( 'jpkcom_harden_trim_handle_placeholder_delete', array( 'jht_ph_id' => '204' ), 'jpkcom_harden_trim_placeholder_delete' );

echo json_encode(
	array(
		'users_url'      => $ut_url,
		'users_kept'     => $ut_kept,
		'ph_create'      => $ph_create,
		'ph_created'     => $ph_created,
		'ph_edit'        => $ph_edit,
		'ph_flag'        => $ph_flag,
		'ph_kept'        => $ph_kept,
		'ph_nocap'       => $ph_nocap,
		'ph_delete'      => $ph_delete,
		'ph_deleted'     => ! isset( $GLOBALS['jht_users'][204] ),
		'policy'         => jpkcom_harden_trim_author_slug_policy()['mode'],
		'editable'       => str_contains( $field, '<input' ),
		'save_unchanged' => 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'],
		'bulk_unchanged' => 'anna' === $GLOBALS['jht_users'][201]['user_nicename'],
		'bulk_url'       => $url,
		'bulk_form'      => str_contains( $users_html, 'jpkcom_harden_trim_protect_slugs' ),
	)
);
