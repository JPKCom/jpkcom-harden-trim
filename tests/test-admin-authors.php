<?php
/**
 * Tests for the "Authors" settings section: placement, the note, the five
 * fields and the warnings (including the ActivityPub pause, in a subprocess).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-users.php';

$root = dirname( path: __DIR__ );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_FILE' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_FILE', value: $root . '/jpkcom-harden-trim.php' );
}

jht_reset_admin();
jht_reset_users();

foreach ( array( 'settings-schema', 'settings-store', 'authors', 'admin-page', 'admin-authors' ) as $jht_module ) {
	if ( is_file( filename: $root . '/includes/' . $jht_module . '.php' ) ) {
		require_once $root . '/includes/' . $jht_module . '.php';
	}
}

chk( 'admin-authors API exists', function_exists( function: 'jpkcom_harden_trim_render_authors_extras' ) && function_exists( function: 'jpkcom_harden_trim_authors_warnings' ) );

if ( ! function_exists( function: 'jpkcom_harden_trim_render_authors_extras' ) ) {
	summary();
}

/**
 * Render the page with overrides over the defaults.
 *
 * @param array<string, mixed> $overrides Settings.
 * @param string               $permalink permalink_structure option.
 * @return string
 */
function render_with( array $overrides, string $permalink = '/%postname%/' ): string {
	$GLOBALS['jht_options']['permalink_structure']              = $permalink;
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $overrides ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	ob_start();
	jpkcom_harden_trim_render_page();
	return (string) ob_get_clean();
}

define( 'W404', '/<p class="jht-warning">[^<]*answers 404/' );

$html         = render_with( array() );
$p_privacy    = strpos( $html, 'id="jht-privacy"' );
$p_authors    = strpos( $html, 'id="jht-authors"' );
$p_security   = strpos( $html, 'id="jht-security"' );
$authors_part = substr( $html, (int) $p_authors, (int) $p_security - (int) $p_authors );

chk( 'section heading present between privacy and security', false !== $p_privacy && $p_privacy < $p_authors && $p_authors < $p_security );
chk( 'note always shown, names ActivityPub', str_contains( $authors_part, 'ActivityPub' ) && str_contains( $authors_part, 'not its target group' ) );
chk( 'five fields rendered', 5 === substr_count( $authors_part, '<tr class="jht-field' ) );
chk( 'no warning by default', ! str_contains( $authors_part, 'jht-warning' ) );
chk( 'no irreversible badge anywhere', ! str_contains( $html, 'jht-badge-irreversible' ) );
chk( 'empty roles warning only in restricted', 1 === preg_match( W404, render_with( array( 'author_archives' => 'restricted' ) ) ) && 1 !== preg_match( W404, render_with( array() ) ) );
chk( 'no roles warning when a role is set', 1 !== preg_match( W404, render_with( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'administrator' ) ) ) ) );
define( 'WHIDE', '/<p class="jht-warning">[^<]*REST API user list/' );
chk( 'hide_rest_users warning: protected + off', 1 === preg_match( WHIDE, render_with( array( 'author_slugs' => 'protected', 'hide_rest_users' => false ) ) ) );
chk( 'hide_rest_users warning absent: protected + on', 1 !== preg_match( WHIDE, render_with( array( 'author_slugs' => 'protected', 'hide_rest_users' => true ) ) ) );
chk( 'hide_rest_users warning absent: core mode', 1 !== preg_match( WHIDE, render_with( array( 'author_slugs' => 'core', 'hide_rest_users' => false ) ) ) );
chk( '%author% warning only with placeholders on', str_contains( render_with( array( 'byline_placeholders' => true ), '/%author%/%postname%/' ), '%author%' ) && ! str_contains( render_with( array( 'byline_placeholders' => false ), '/%author%/%postname%/' ), 'jht-warning' ) && ! str_contains( render_with( array( 'byline_placeholders' => true ) ), 'jht-warning' ) );
chk( 'no paused warning without ActivityPub', ! str_contains( $authors_part, 'currently paused' ) );

$out = shell_exec( 'php ' . escapeshellarg( __DIR__ . '/fixture-authors-admin.php' ) );
$rep = json_decode( (string) $out, true );
chk( 'fixture ran', is_array( $rep ) );
chk( 'paused warning under ActivityPub', is_array( $rep ) && true === ( $rep['paused_warning'] ?? null ) );
chk( 'warnings list holds the paused text first', is_array( $rep ) && true === ( $rep['paused_first'] ?? null ) );
chk( 'note still shown under ActivityPub', is_array( $rep ) && true === ( $rep['note'] ?? null ) );

summary();
