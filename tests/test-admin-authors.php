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
chk( 'user table API exists', function_exists( function: 'jpkcom_harden_trim_render_authors_users' ) && function_exists( function: 'jpkcom_harden_trim_handle_authors_users' ) );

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

// Per-site user table and its handler.

/**
 * Seed users: ids 201..203 authors, 204 a placeholder, 205 a subscriber.
 *
 * @return void
 */
function seed_users(): void {
	jht_reset_users();
	$GLOBALS['jht_state']['blog_id']   = 1;
	$GLOBALS['jht_state']['multisite'] = false;
	foreach ( array( 201 => 'anna', 202 => 'bernd', 203 => 'carla', 204 => 'ph-redaktion', 205 => 'sub' ) as $id => $login ) {
		jht_add_user( array( 'ID' => $id, 'user_login' => $login, 'display_name' => ucfirst( $login ), 'roles' => 205 === $id ? array( 'subscriber' ) : array( 'author' ) ) );
		$GLOBALS['jht_user_caps'][ $id ] = array( 'edit_posts' => 205 !== $id );
	}
	$GLOBALS['jht_usermeta'][204]['jpkcom_harden_trim_placeholder'] = '1';
}

/**
 * Render the table.
 *
 * @param array<string, mixed> $overrides Settings.
 * @param array<string, mixed> $get       $_GET.
 * @return string
 */
function render_users( array $overrides = array(), array $get = array() ): string {
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $overrides ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	$_GET = $get;
	ob_start();
	jpkcom_harden_trim_render_authors_users( jpkcom_harden_trim_settings() );
	$out = (string) ob_get_clean();
	$_GET = array();
	return $out;
}

/**
 * Run the handler with a POST body; returns die status or redirect URL.
 *
 * @param array<string, mixed> $users  Posted rows.
 * @param bool                 $nonce  Whether the nonce is valid.
 * @return string
 */
function run_users_handler( array $users, bool $nonce = true ): string {
	$_POST    = array( 'jht_users' => $users );
	$_REQUEST = $nonce ? array( '_wpnonce' => 'nonce-jpkcom_harden_trim_authors_users' ) : array();
	try {
		jpkcom_harden_trim_handle_authors_users();
	} catch ( JhtDie $e ) {
		return 'die:' . $e->status;
	} catch ( JhtRedirect $e ) {
		return $e->url;
	}
	return 'returned';
}

seed_users();
$html = render_users( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
chk( 'table is its own form to admin-post with the action', str_contains( $html, '<form' ) && str_contains( $html, 'admin-post.php' ) && str_contains( $html, 'value="jpkcom_harden_trim_authors_users"' ) );
chk( 'nonce field present', str_contains( $html, 'nonce-jpkcom_harden_trim_authors_users' ) );
chk( 'edit_posts users listed', str_contains( $html, 'name="jht_users[201][archive]"' ) && str_contains( $html, 'name="jht_users[203][archive]"' ) );
chk( 'subscriber (no edit_posts) not listed', ! str_contains( $html, 'jht_users[205]' ) );
chk( 'placeholder is not a row', ! str_contains( $html, 'jht_users[204]' ) );
chk( 'display name shown, login only as title', str_contains( $html, 'Anna' ) && str_contains( $html, 'title="anna"' ) );
chk( 'archive select has role/public/hidden', str_contains( $html, '<option value="role"' ) && str_contains( $html, '<option value="public"' ) && str_contains( $html, '<option value="hidden"' ) );
chk( 'appears-as hidden while placeholders are off', ! str_contains( $html, '[byline]' ) );
chk( 'restricted header counts public archives', str_contains( $html, 'jht-public-count' ) && 1 === preg_match( '/jht-public-count">3</', $html ) );

$GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] = 'hidden';
$html = render_users( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
chk( 'stored flag preselected', 1 === preg_match( '/name="jht_users\[201\]\[archive\]".*?<option value="hidden" selected/s', $html ) );
chk( 'public count follows overrides', 1 === preg_match( '/jht-public-count">2</', $html ) );
chk( 'no count outside restricted', ! str_contains( render_users(), 'jht-public-count' ) );

$html = render_users( array( 'byline_placeholders' => true ) );
chk( 'appears-as shown with placeholders on', str_contains( $html, 'name="jht_users[201][byline]"' ) && str_contains( $html, '<option value="self"' ) );
chk( 'placeholder offered as target', str_contains( $html, '<option value="204"' ) && str_contains( $html, 'Ph-redaktion' ) );
$GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] = '204';
$html = render_users( array( 'byline_placeholders' => true ) );
chk( 'stored byline preselected', 1 === preg_match( '/name="jht_users\[202\]\[byline\]".*?<option value="204" selected/s', $html ) );

seed_users();
for ( $i = 0; $i < 25; $i++ ) {
	$id = 300 + $i;
	jht_add_user( array( 'ID' => $id, 'user_login' => 'u' . $i, 'display_name' => 'User' . $i, 'roles' => array( 'author' ) ) );
	$GLOBALS['jht_user_caps'][ $id ] = array( 'edit_posts' => true );
}
$html = render_users();
chk( '20 rows per page', 20 === substr_count( $html, '[archive]"' ) );
$html2 = render_users( array(), array( 'jht_users_page' => '2' ) );
chk( 'page 2 holds the rest (8 of 28)', 8 === substr_count( $html2, '[archive]"' ) );
$html3 = render_users( array(), array( 'jht_users_s' => 'User7' ) );
chk( 'search narrows the list', 1 === substr_count( $html3, '[archive]"' ) && str_contains( $html3, 'jht_users[307]' ) );
chk( 'search term echoed escaped', str_contains( render_users( array(), array( 'jht_users_s' => '"x' ) ), 'value="&quot;x"' ) );

// Handler.
seed_users();
$GLOBALS['jht_caps'] = array( 'manage_options' => false );
chk( '403 without manage_options', 'die:403' === run_users_handler( array( '201' => array( 'archive' => 'hidden' ) ) ) );
chk( 'no write without the cap', array() === ( $GLOBALS['jht_usermeta'][201] ?? array() ) );
$GLOBALS['jht_caps'] = array( 'manage_options' => true );
chk( 'nonce failure dies 403', 'die:403' === run_users_handler( array( '201' => array( 'archive' => 'hidden' ) ), false ) );
chk( 'no write on nonce failure', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] ) );

$url = run_users_handler( array( '201' => array( 'archive' => 'hidden' ), '202' => array( 'archive' => 'public' ) ) );
chk( 'redirects with authors_saved', str_contains( $url, 'jht_msg=authors_saved' ) );
chk( 'flag written blog-prefixed', 'hidden' === ( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] ?? null ) && 'public' === ( $GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_author_archive'] ?? null ) );
chk( 'unprefixed key never written', ! isset( $GLOBALS['jht_usermeta'][201]['jpkcom_harden_trim_author_archive'] ) );

run_users_handler( array( '201' => array( 'archive' => 'role' ) ) );
chk( '"role" deletes the flag', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] ) );

jht_switch_site( 1 );
$GLOBALS['jht_state']['blog_id'] = 3;
run_users_handler( array( '203' => array( 'archive' => 'hidden' ) ) );
chk( 'write goes to the current site prefix', 'hidden' === ( $GLOBALS['jht_usermeta'][203]['wp_3_jpkcom_harden_trim_author_archive'] ?? null ) && ! isset( $GLOBALS['jht_usermeta'][203]['wp_jpkcom_harden_trim_author_archive'] ) );
$GLOBALS['jht_state']['blog_id'] = 1;

// Rejections.
seed_users();
$GLOBALS['jht_nonmembers'] = array( 203 );
$url = run_users_handler( array( '203' => array( 'archive' => 'hidden' ), '201' => array( 'archive' => 'bogus' ), '204' => array( 'archive' => 'hidden' ), '999' => array( 'archive' => 'hidden' ) ) );
chk( 'non-member rejected', ! isset( $GLOBALS['jht_usermeta'][203]['wp_jpkcom_harden_trim_author_archive'] ) );
chk( 'invalid value rejected', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] ) );
chk( 'placeholder as a row rejected', ! isset( $GLOBALS['jht_usermeta'][204]['wp_jpkcom_harden_trim_author_archive'] ) );
chk( 'unknown user rejected', ! isset( $GLOBALS['jht_usermeta'][999] ) );
$notice = $GLOBALS['jht_transients']['jpkcom_harden_trim_notice_7']['value'] ?? array();
chk( 'rejected count reaches the notice', 4 === count( (array) ( $notice['rejected'] ?? array() ) ) );

// Byline mapping.
seed_users();
$cfg = static function ( bool $on ): void {
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'byline_placeholders' => $on ) ) );
	jpkcom_harden_trim_settings_reset_cache();
};
$cfg( true );
$url = run_users_handler( array( '201' => array( 'byline' => '204' ), '202' => array( 'byline' => '203' ), '203' => array( 'byline' => '999' ) ) );
chk( 'byline written as string', '204' === ( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ?? null ) );
chk( 'mapping to a non-placeholder ignored', ! isset( $GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] ) );
chk( 'mapping to an unknown id ignored', ! isset( $GLOBALS['jht_usermeta'][203]['wp_jpkcom_harden_trim_byline'] ) );
$notice = $GLOBALS['jht_transients']['jpkcom_harden_trim_notice_7']['value'] ?? array();
chk( 'two byline rejections counted', 2 === count( (array) ( $notice['rejected'] ?? array() ) ) );
run_users_handler( array( '201' => array( 'byline' => 'self' ) ) );
chk( '"self" deletes the byline flag', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ) );

$GLOBALS['jht_nonmembers'] = array( 204 );
$GLOBALS['jht_state']['multisite'] = true;
run_users_handler( array( '202' => array( 'byline' => '204' ) ) );
chk( 'multisite: placeholder not yet a member is added with an empty role', array( array( 1, 204, '' ) ) === ( $GLOBALS['jht_added_to_blog'] ?? array() ) );
chk( 'multisite: mapping stored after the add', '204' === ( $GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] ?? null ) );
$GLOBALS['jht_added_to_blog'] = array();
run_users_handler( array( '203' => array( 'byline' => '204' ) ) );
chk( 'multisite: member placeholder not added again', array() === $GLOBALS['jht_added_to_blog'] );
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_nonmembers']         = array();

$cfg( false );
run_users_handler( array( '201' => array( 'byline' => '204' ) ) );
chk( 'byline ignored while placeholders are off', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ) );

// Paused.
seed_users();
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
$url = run_users_handler( array( '201' => array( 'archive' => 'hidden' ) ) );
chk( 'paused: notice authors_paused', str_contains( $url, 'jht_msg=authors_paused' ) );
chk( 'paused: nothing written', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] ) );
chk( 'paused: table not rendered', ! str_contains( render_users(), 'jht_users[' ) );
chk( 'notice codes known', isset( jpkcom_harden_trim_notice_messages()['authors_saved'], jpkcom_harden_trim_notice_messages()['authors_paused'] ) );
unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );

// Placement: after the main form, never nested.
seed_users();
$html = render_with( array() );
$end_main = strpos( $html, '</form>' );
$pos_form = strpos( $html, 'jpkcom_harden_trim_authors_users' );
chk( 'user table sits after the main form closes', false !== $end_main && false !== $pos_form && $pos_form > $end_main );
chk( 'admin_post hook registered', isset( $GLOBALS['jht_hooks']['admin_post_jpkcom_harden_trim_authors_users'] ) );

// Fix round 1: paged query, full set only in restricted mode.
seed_users();
$GLOBALS['jht_user_queries']   = array();
$GLOBALS['jht_get_users_args'] = array();
render_users();
$full = array_filter( $GLOBALS['jht_get_users_args'], static fn( array $a ): bool => isset( $a['capability'] ) );
chk( 'outside restricted: one paged WP_User_Query, no full-set get_users', 1 === count( $GLOBALS['jht_user_queries'] ) && 20 === ( $GLOBALS['jht_user_queries'][0]['number'] ?? 0 ) && array() === $full );
$GLOBALS['jht_user_queries']   = array();
$GLOBALS['jht_get_users_args'] = array();
render_users( array(), array( 'jht_users_s' => 'anna' ) );
chk( 'search: still a single paged query', 1 === count( $GLOBALS['jht_user_queries'] ) && isset( $GLOBALS['jht_user_queries'][0]['search'] ) );
$GLOBALS['jht_get_users_args'] = array();
render_users( array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'author' ) ) );
$full = array_filter( $GLOBALS['jht_get_users_args'], static fn( array $a ): bool => isset( $a['capability'] ) );
chk( 'restricted: the full set is loaded for the public count', 1 === count( $full ) );

// Fix round 1: stale byline mapping (spec 8.2, R13).
seed_users();
$cfg( true );
$GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] = '777';   // user does not exist
$GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] = '203';   // exists, no marker
$GLOBALS['jht_usermeta'][203]['wp_jpkcom_harden_trim_byline'] = '204';   // valid
$warn = jpkcom_harden_trim_authors_warnings( jpkcom_harden_trim_settings() );
$stale_warn = array_values( array_filter( $warn, static fn( string $w ): bool => str_contains( $w, 'Anna' ) ) );
chk( 'stale warning names both stale users, not the valid one', 1 === count( $stale_warn ) && str_contains( $stale_warn[0], 'Bernd' ) && ! str_contains( $stale_warn[0], 'Carla' ) );
$cfg( false );
chk( 'no stale warning while placeholders are off', array() === array_filter( jpkcom_harden_trim_authors_warnings( jpkcom_harden_trim_settings() ), static fn( string $w ): bool => str_contains( $w, 'Anna' ) ) );
$cfg( true );
$GLOBALS['jht_get_users_args'] = array();
jpkcom_harden_trim_authors_warnings( jpkcom_harden_trim_settings() );
$meta_q = array_filter( $GLOBALS['jht_get_users_args'], static fn( array $a ): bool => 'wp_jpkcom_harden_trim_byline' === ( $a['meta_key'] ?? '' ) );
chk( 'stale lookup is one meta query on the blog-prefixed key', 1 === count( $meta_q ) );
$html = render_users( array( 'byline_placeholders' => true ) );
chk( 'stale value shown as a selected extra option', 1 === preg_match( '/name="jht_users\[201\]\[byline\]".*?<option value="777" selected="selected">Missing placeholder \(#777\)/s', $html ) );
chk( 'stale value of an existing non-placeholder too', str_contains( $html, 'Missing placeholder (#203)' ) );
chk( 'valid mapping gets no extra option', ! str_contains( $html, 'Missing placeholder (#204)' ) );

run_users_handler( array( '201' => array( 'byline' => '777' ), '202' => array( 'byline' => '777' ) ) );
chk( 'posting the row\'s own stale value back keeps it', '777' === ( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ?? null ) );
$notice = $GLOBALS['jht_transients']['jpkcom_harden_trim_notice_7']['value'] ?? array();
chk( 'only the foreign stale value is rejected', array( 'user:202' ) === ( $notice['rejected'] ?? null ) && '203' === ( $GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] ?? null ) );
run_users_handler( array( '201' => array( 'byline' => '203' ) ) );
chk( 'another non-placeholder target stays rejected', '777' === ( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ?? null ) );
run_users_handler( array( '201' => array( 'byline' => 'self' ) ) );
chk( 'the stale mapping can still be cleared with self', ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ) );

summary();
