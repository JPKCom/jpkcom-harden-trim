<?php
/**
 * Fixture for test-admin-authors.php: the kill switch on a multisite. A
 * sub-site never decides the slug settings, also while the kill switch is
 * on: the settings page shows both fields disabled with the main-site note
 * and the value in effect (the core default: nothing acts), a save keeps the
 * sub-site's stored values, and the status agrees. The main site keeps both
 * fields editable. Prints a JSON report. Not named test-*.php.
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

foreach ( array( 'settings-schema', 'settings-store', 'status', 'authors', 'authors-slugs', 'features-authors', 'authors-placeholders', 'admin-page', 'admin-authors', 'admin-profile' ) as $jht_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $jht_module . '.php';
}

jht_reset_admin();
jht_reset_users();

$name = jpkcom_harden_trim_option_name();
$net  = 'jpkcom-harden-trim/jpkcom-harden-trim.php';

/**
 * Set up a network request on $blog: the sub-site's own values and the main site's.
 *
 * @param array<string, mixed> $sub     Sub-site settings.
 * @param array<string, mixed> $main    Main-site settings.
 * @param bool                 $network Whether the plugin is network-active.
 * @param int                  $blog    Current blog.
 * @return void
 */
function sk_site( array $sub, array $main, bool $network = true, int $blog = 2 ): void {
	global $name, $net;
	$GLOBALS['jht_state']['multisite']    = true;
	$GLOBALS['jht_state']['main_site']    = 1;
	$GLOBALS['jht_state']['blog_id']      = $blog;
	$GLOBALS['jht_state']['super_admins'] = array();
	$GLOBALS['jht_network']               = array( 'sitewide' => $network ? array( $net ) : array(), 'sites' => array() );
	$GLOBALS['jht_sites'][1]              = array( $name => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), $main ) ) );
	$GLOBALS['jht_caps']                  = array( 'manage_options' => true );
	$GLOBALS['jht_options'][ $name ]      = array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), 1 === $blog ? $main : $sub ) );
	$GLOBALS['jht_options']['permalink_structure'] = '/%postname%/';
	jpkcom_harden_trim_settings_reset_cache();
	jpkcom_harden_trim_author_slug_policy_reset();
}

/**
 * The page's HTML.
 *
 * @return string
 */
function sk_render(): string {
	ob_start();
	jpkcom_harden_trim_render_page();
	return (string) ob_get_clean();
}

/**
 * One field row.
 *
 * @param string $html Page.
 * @param string $key  Setting key.
 * @return string
 */
function sk_field( string $html, string $key ): string {
	return preg_match( '/<tr class="jht-field jht-field-' . $key . '">.*?<\/tr>/s', $html, $m ) ? $m[0] : '';
}

/**
 * Whether an input with that id is checked.
 *
 * @param string $row Row HTML.
 * @param string $id  Input id.
 * @return bool
 */
function sk_on( string $row, string $id ): bool {
	return 1 === preg_match( '/<input[^>]*id="' . $id . '"[^>]*checked="checked"/', $row );
}

/**
 * A status row.
 *
 * @param string $key Setting key.
 * @return array<string, mixed>
 */
function sk_status( string $key ): array {
	foreach ( jpkcom_harden_trim_status()['settings'] as $row ) {
		if ( $key === $row['key'] ) {
			return $row;
		}
	}
	return array();
}

$out = array();

// Sub-site, network-active: own and main-site values protected + self-service on; in effect is core.
sk_site( array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ), array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ) );
$html = sk_render();
$row  = sk_field( $html, 'author_slugs' );
$self = sk_field( $html, 'author_slug_self_service' );

$out['sub_disabled']      = str_contains( $row, 'disabled="disabled"' ) && str_contains( $self, 'disabled="disabled"' );
$out['sub_badge_note']    = str_contains( $row, 'jht-badge-main-site' ) && str_contains( $self, 'jht-badge-main-site' ) && str_contains( $row, 'main site decides' ) && str_contains( $self, 'main site decides' );
$out['sub_shows_core']    = sk_on( $row, 'jpkcom-harden-trim-author-slugs-core' ) && ! sk_on( $row, 'jpkcom-harden-trim-author-slugs-protected' ) && ! sk_on( $self, 'jpkcom-harden-trim-author-slug-self-service' );
$out['sub_kill_notice']   = str_contains( $html, 'JPKCOM_HARDEN_TRIM_DISABLE_ALL' );
$out['sub_other_enabled'] = ! str_contains( sk_field( $html, 'author_archives' ), 'disabled="disabled"' );

$st_slugs                  = sk_status( 'author_slugs' );
$st_self                   = sk_status( 'author_slug_self_service' );
$out['status_reason']      = array( $st_slugs['reason'] ?? null, $st_self['reason'] ?? null );
$out['status_value']       = array( $st_slugs['value'] ?? null, $st_self['value'] ?? null );
$out['status_stored']      = array( $st_slugs['stored'] ?? null, $st_self['stored'] ?? null );
$out['policy']             = jpkcom_harden_trim_author_slug_policy();
$out['switched']           = $GLOBALS['jht_switch_log'];

// Save on the sub-site: both slug keys keep the stored value, the rest is saved.
sk_site( array( 'author_slugs' => 'core', 'author_slug_self_service' => false ), array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ) );
$_REQUEST = array( 'jpkcom_harden_trim_nonce' => 'nonce-jpkcom_harden_trim_save' );
$_POST    = array( 'jpkcom_harden_trim' => array( 'author_slugs' => 'protected', 'author_slug_self_service' => '1', 'emoji' => '1' ) );
$url      = '';
try {
	jpkcom_harden_trim_handle_save();
} catch ( JhtRedirect $e ) {
	$url = $e->url;
}
$stored               = $GLOBALS['jht_options'][ $name ]['settings'] ?? array();
$out['save_url']      = $url;
$out['save_kept']     = 'core' === ( $stored['author_slugs'] ?? null ) && false === ( $stored['author_slug_self_service'] ?? null );
$out['save_others']   = true === ( $stored['emoji'] ?? null );

// Not network-active: reason `network` as without the kill switch (fields editable, warning shown).
sk_site( array( 'author_slugs' => 'protected' ), array(), false );
$html                  = sk_render();
$out['net_reason']     = jpkcom_harden_trim_author_slug_policy()['reason'];
$out['net_editable']   = ! str_contains( sk_field( $html, 'author_slugs' ), 'disabled="disabled"' );
$out['net_status']     = sk_status( 'author_slugs' )['reason'] ?? null;

// Main site, network-active: both editable, no main-site badge, saved as submitted.
sk_site( array(), array( 'author_slugs' => 'core' ), true, 1 );
$html                 = sk_render();
$out['main_editable'] = ! str_contains( sk_field( $html, 'author_slugs' ), 'disabled="disabled"' ) && ! str_contains( sk_field( $html, 'author_slug_self_service' ), 'disabled="disabled"' ) && ! str_contains( $html, 'jht-badge-main-site' );
$out['main_reason']   = jpkcom_harden_trim_author_slug_policy()['reason'];
$_POST                = array( 'jpkcom_harden_trim' => array( 'author_slugs' => 'protected' ) );
try {
	jpkcom_harden_trim_handle_save();
} catch ( JhtRedirect $e ) {
	unset( $e );
}
$out['main_saved'] = 'protected' === ( $GLOBALS['jht_options'][ $name ]['settings']['author_slugs'] ?? null );

echo json_encode( $out );
