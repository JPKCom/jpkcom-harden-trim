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

foreach ( array( 'settings-schema', 'settings-store', 'authors', 'authors-slugs', 'features-authors', 'authors-placeholders', 'admin-page', 'admin-authors', 'admin-profile' ) as $jht_module ) {
	if ( is_file( filename: $root . '/includes/' . $jht_module . '.php' ) ) {
		require_once $root . '/includes/' . $jht_module . '.php';
	}
}

chk( 'admin-authors API exists', function_exists( function: 'jpkcom_harden_trim_render_authors_extras' ) && function_exists( function: 'jpkcom_harden_trim_authors_warnings' ) );
chk( 'user table API exists', function_exists( function: 'jpkcom_harden_trim_render_authors_users' ) && function_exists( function: 'jpkcom_harden_trim_handle_authors_users' ) );
chk( 'placeholder handlers are on admin_post', false !== has_action( 'admin_post_jpkcom_harden_trim_placeholder_save', 'jpkcom_harden_trim_handle_placeholder_save' ) && false !== has_action( 'admin_post_jpkcom_harden_trim_placeholder_delete', 'jpkcom_harden_trim_handle_placeholder_delete' ) );

chk( 'the admin screens use the shared placeholder query (no second local placeholder helper)', ! function_exists( function: 'jpkcom_harden_trim_authors_placeholder_users' ) && function_exists( function: 'jpkcom_harden_trim_placeholders' ) );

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
	// Each render is its own request: the slug policy is memoised per request.
	jpkcom_harden_trim_author_slug_policy_reset();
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
// With %author% the request for a post carries author_name, so the archive gate answers it like the hidden archive.
define( 'WPOSTS', '/<p class="jht-warning">[^<]*%author%[^<]*answer 404 too/' );
$jht_restricted = array( 'author_archives' => 'restricted', 'author_archive_roles' => array( 'administrator' ) );
chk( '%author% 404 warning: restricted archives', 1 === preg_match( WPOSTS, render_with( $jht_restricted, '/%author%/%postname%/' ) ) );
chk( '%author% 404 warning: byline placeholders in core mode', 1 === preg_match( WPOSTS, render_with( array( 'byline_placeholders' => true ), '/%author%/%postname%/' ) ) );
chk( '%author% 404 warning absent: core mode without placeholders', 1 !== preg_match( WPOSTS, render_with( array(), '/%author%/%postname%/' ) ) );
chk( '%author% 404 warning absent: structure without %author%', 1 !== preg_match( WPOSTS, render_with( $jht_restricted ) ) );
define( 'WSLUG', '/<p class="jht-warning">[^<]*carry the real author slug/' );
chk( '%author% slug warning: byline placeholders', 1 === preg_match( WSLUG, render_with( array( 'byline_placeholders' => true ), '/%author%/%postname%/' ) ) );
chk( '%author% slug warning absent: restricted archives without placeholders', 1 !== preg_match( WSLUG, render_with( $jht_restricted, '/%author%/%postname%/' ) ) );
chk( '%author% slug warning absent: structure without %author%', 1 !== preg_match( WSLUG, render_with( array( 'byline_placeholders' => true ) ) ) );
chk( 'no paused warning without ActivityPub', ! str_contains( $authors_part, 'currently paused' ) );

$out = shell_exec( 'php ' . escapeshellarg( __DIR__ . '/fixture-authors-admin.php' ) );
$rep = json_decode( (string) $out, true );
chk( 'fixture ran', is_array( $rep ) );
chk( 'paused warning under ActivityPub', is_array( $rep ) && true === ( $rep['paused_warning'] ?? null ) );
chk( 'warnings list holds the paused text first', is_array( $rep ) && true === ( $rep['paused_first'] ?? null ) );
chk( 'no %author% 404 warning under ActivityPub (the gate is not registered)', is_array( $rep ) && false === ( $rep['posts_404'] ?? null ) );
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
chk( 'user table: the user is the row header', str_contains( $html, '<th scope="row"><span title="anna">' ) );
chk( 'user table: both fields name the user', 1 === preg_match( '#<label class="screen-reader-text" for="jht-user-201-archive">Author archive of (Anna[^<]*)</label>#', $html, $m ) && str_contains( $html, 'for="jht-user-201-byline">' . $m[1] . ' appears as</label>' ) );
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


// Part 2: "Author URL" profile field, save and bulk action (Task 9).

chk( 'profile API exists', function_exists( function: 'jpkcom_harden_trim_render_slug_field' ) && function_exists( function: 'jpkcom_harden_trim_can_edit_slug' ) && function_exists( function: 'jpkcom_harden_trim_save_slug_field' ) && function_exists( function: 'jpkcom_harden_trim_count_revealing_slugs' ) && function_exists( function: 'jpkcom_harden_trim_handle_protect_slugs' ) );

if ( ! function_exists( function: 'jpkcom_harden_trim_render_slug_field' ) ) {
	summary();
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

/**
 * Store settings and reset the caches that depend on them.
 *
 * @param string $mode Slug mode.
 * @param bool   $self Self-service.
 * @return void
 */
function pf_cfg( string $mode = 'protected', bool $self = false ): void {
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_slugs' => $mode, 'author_slug_self_service' => $self ) ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	jpkcom_harden_trim_author_slug_policy_reset();
}

/**
 * Seed users 201..205 (204 placeholder) and register the enforcement hooks.
 *
 * @param string $mode Slug mode.
 * @param bool   $self Self-service.
 * @return void
 */
function pf_seed( string $mode = 'protected', bool $self = false ): void {
	seed_users();
	$GLOBALS['jht_state']['multisite'] = false;
	$GLOBALS['jht_state']['super_admins'] = array();
	$GLOBALS['jht_caps'] = array( 'manage_options' => true, 'edit_user' => true );
	$GLOBALS['jht_user_id'] = 7;
	$GLOBALS['jht_users'][202]['first_name'] = 'Max';
	$GLOBALS['jht_users'][202]['last_name']  = 'Mustermann';
	$_POST    = array();
	$_REQUEST = array();
	pf_cfg( $mode, $self );
	$GLOBALS['jht_hooks'] = array();
	jpkcom_harden_trim_register_authors_features( jpkcom_harden_trim_settings() );
	add_action( 'user_profile_update_errors', 'jpkcom_harden_trim_add_slug_profile_errors' );
	jpkcom_harden_trim_slug_profile_errors( 'reset' );
}

/**
 * The field output for a user.
 *
 * @param int $id User ID.
 * @return string
 */
function pf_field( int $id ): string {
	ob_start();
	jpkcom_harden_trim_render_slug_field( get_userdata( $id ) );
	return (string) ob_get_clean();
}

/**
 * Run the save callback with a posted choice.
 *
 * @param int                  $id    User ID.
 * @param array<string,string> $post  Posted fields.
 * @param bool                 $nonce Whether the nonce is valid.
 * @return string die:<status> or returned.
 */
function pf_save( int $id, array $post, bool $nonce = true ): string {
	$_POST    = $post;
	$_REQUEST = $nonce ? array( 'jpkcom_harden_trim_slug_nonce' => 'nonce-jpkcom_harden_trim_slug_' . $id ) : array();
	try {
		jpkcom_harden_trim_save_slug_field( $id );
	} catch ( JhtDie $e ) {
		return 'die:' . $e->status;
	}
	return 'returned';
}

/**
 * The errors the profile update would collect.
 *
 * @return WP_Error
 */
function pf_errors(): WP_Error {
	$errors = new WP_Error();
	do_action( 'user_profile_update_errors', $errors, true, new stdClass() );
	return $errors;
}

chk( 'profile hooks registered', isset( $GLOBALS['jht_hooks']['show_user_profile'], $GLOBALS['jht_hooks']['edit_user_profile'], $GLOBALS['jht_hooks']['personal_options_update'], $GLOBALS['jht_hooks']['edit_user_profile_update'], $GLOBALS['jht_hooks']['user_profile_update_errors'], $GLOBALS['jht_hooks']['admin_post_jpkcom_harden_trim_protect_slugs'] ) );

// Field visibility.
pf_seed( 'core' );
chk( 'field: nothing in core mode', '' === pf_field( 202 ) );
pf_seed();
$html = pf_field( 202 );
chk( 'field: admin gets radios keep/random/name/custom', 1 === preg_match( '/name="jpkcom_harden_trim_slug_action"[^>]*value="keep"/', $html ) && str_contains( $html, 'value="random"' ) && str_contains( $html, 'value="name"' ) && str_contains( $html, 'value="custom"' ) && str_contains( $html, 'name="jpkcom_harden_trim_slug_custom"' ) );
chk( 'field: current URL shown', str_contains( $html, '/author/bernd/' ) );
chk( 'field: nonce for this user', str_contains( $html, 'name="jpkcom_harden_trim_slug_nonce"' ) && str_contains( $html, 'nonce-jpkcom_harden_trim_slug_202' ) );
chk( 'field: keep preselected', 1 === preg_match( '/value="keep"[^>]*checked/', $html ) );

$GLOBALS['jht_caps'] = array( 'manage_options' => false, 'edit_user' => true );
$GLOBALS['jht_user_id'] = 205;
$html = pf_field( 205 );
chk( 'field: subscriber without self-service sees a read-only line', ! str_contains( $html, '<input' ) && str_contains( $html, '/author/sub/' ) );
$html = pf_field( 201 );
chk( 'field: another user without manage_options is read-only', ! str_contains( $html, '<input' ) );
pf_seed( 'protected', true );
$GLOBALS['jht_caps'] = array( 'manage_options' => false, 'edit_user' => true );
$GLOBALS['jht_user_id'] = 205;
chk( 'field: own profile with self-service is editable', str_contains( pf_field( 205 ), 'value="random"' ) );
chk( 'field: self-service does not open other profiles', ! str_contains( pf_field( 201 ), '<input' ) );
chk( 'field: placeholder user shows nothing', '' === pf_field( 204 ) );

// Display name / nickname equals login (case-insensitive).
pf_seed();
$GLOBALS['jht_users'][201]['nickname']     = 'Annie';
$GLOBALS['jht_users'][201]['display_name'] = 'Anna K';
chk( 'warning: none when names differ', ! str_contains( pf_field( 201 ), 'jht-warning' ) );
$GLOBALS['jht_users'][201]['display_name'] = 'ANNA';
chk( 'warning: display name equals the login, case-insensitive', str_contains( pf_field( 201 ), 'jht-warning' ) );
$GLOBALS['jht_users'][201]['display_name'] = 'Anna K';
$GLOBALS['jht_users'][201]['nickname']     = 'Anna';
chk( 'warning: nickname equals the login, case-insensitive', str_contains( pf_field( 201 ), 'jht-warning' ) );

// Multisite: super admins only.
pf_seed();
$GLOBALS['jht_state']['multisite']    = true;
$GLOBALS['jht_state']['super_admins'] = array( 9 );
$GLOBALS['jht_caps']    = array( 'manage_options' => true, 'edit_user' => true );
$GLOBALS['jht_user_id'] = 7;
chk( 'multisite: a site admin is read-only', ! str_contains( pf_field( 202 ), '<input' ) && ! jpkcom_harden_trim_can_edit_slug( get_userdata( 202 ) ) );
$GLOBALS['jht_user_id'] = 9;
chk( 'multisite: a super admin may edit', jpkcom_harden_trim_can_edit_slug( get_userdata( 202 ) ) );

// The field and the REST guard answer alike.
$agree = true;
$trace = array();
foreach ( array( false, true ) as $ms ) {
	foreach ( array( false, true ) as $super ) {
		foreach ( array( false, true ) as $manage ) {
			foreach ( array( false, true ) as $self ) {
				foreach ( array( 'own', 'other' ) as $who ) {
					pf_seed( 'protected', $self );
					$GLOBALS['jht_state']['multisite']    = $ms;
					$GLOBALS['jht_state']['super_admins'] = $super ? array( 205 ) : array();
					// On multisite slug protection needs network activation; the guard resolves the policy lazily.
					$GLOBALS['jht_network']['sitewide']   = $ms ? array( 'jpkcom-harden-trim/jpkcom-harden-trim.php' ) : array();
					jpkcom_harden_trim_author_slug_policy_reset();
					$GLOBALS['jht_caps']    = array( 'manage_options' => $manage, 'edit_user' => true );
					$GLOBALS['jht_user_id'] = 205;
					$target  = 'own' === $who ? 205 : 201;
					$route   = 'own' === $who ? '/wp/v2/users/me' : '/wp/v2/users/201';
					$request = new WP_REST_Request( 'POST', $route, array(), array( 'slug' => 'zebra-slug' ) );
					$out     = jpkcom_harden_trim_rest_slug_guard( new stdClass(), array(), $request );
					$guard   = ! ( $out instanceof WP_Error && isset( $out->errors['rest_cannot_edit_slug'] ) );
					$field   = jpkcom_harden_trim_can_edit_slug( get_userdata( $target ) );
					if ( $guard !== $field ) {
						$agree   = false;
						$trace[] = sprintf( 'ms=%d super=%d manage=%d self=%d %s guard=%d field=%d', $ms, $super, $manage, $self, $who, $guard, $field );
					}
				}
			}
		}
	}
}
chk( 'can_edit_slug agrees with the REST guard in every combination' . ( array() === $trace ? '' : ' ' . implode( '; ', $trace ) ), $agree );

// edit_user false: not editable, as the REST guard (it returns the response unchanged then).
pf_seed();
$GLOBALS['jht_caps'] = array( 'manage_options' => true, 'edit_user' => false );
chk( 'can_edit_slug: false without edit_user, even with manage_options', ! jpkcom_harden_trim_can_edit_slug( get_userdata( 202 ) ) );

// Every draw collides: an `unavailable` error, nothing written.
pf_seed();
add_filter( 'jpkcom_harden_trim_random_slug_candidate', static fn(): string => 'bernd' );
pf_save( 201, array( 'jpkcom_harden_trim_slug_action' => 'random' ) );
chk( 'random: five colliding draws give an error and no write', 'anna' === $GLOBALS['jht_users'][201]['user_nicename'] && str_contains( pf_errors()->errors['jpkcom_harden_trim_slug'][0] ?? '', 'random author URL' ) );
unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_random_slug_candidate'] );

// Save.
pf_seed();
$GLOBALS['jht_user_id'] = 7;
chk( 'save random: runs', 'returned' === pf_save( 201, array( 'jpkcom_harden_trim_slug_action' => 'random' ) ) );
chk( 'save random: nicename is 12 characters, a letter first', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][201]['user_nicename'] ) );
chk( 'save random: no error collected', array() === pf_errors()->errors );

pf_seed();
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'name' ) );
chk( 'save name: max-mustermann', 'max-mustermann' === $GLOBALS['jht_users'][202]['user_nicename'] );

pf_seed();
pf_save( 201, array( 'jpkcom_harden_trim_slug_action' => 'custom', 'jpkcom_harden_trim_slug_custom' => ' dr-k-writes ' ) );
chk( 'save custom: a valid slug is stored (trimmed)', 'dr-k-writes' === $GLOBALS['jht_users'][201]['user_nicename'] );

pf_seed();
$GLOBALS['jht_caps']['list_users'] = true;
$GLOBALS['jht_users'][201]['user_nicename'] = 'ann-x';
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'custom', 'jpkcom_harden_trim_slug_custom' => 'anna' ) );
$errs = pf_errors();
chk( 'save custom violating: nicename unchanged', 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );
chk( 'save custom violating: error with the rule message on user_profile_update_errors', isset( $errs->errors['jpkcom_harden_trim_slug'] ) && str_contains( $errs->errors['jpkcom_harden_trim_slug'][0], 'login name' ) );
chk( 'stash is cleared once added', array() === pf_errors()->errors );

pf_seed();
$GLOBALS['jht_caps']['list_users'] = false;
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'custom', 'jpkcom_harden_trim_slug_custom' => 'anna' ) );
chk( 'save custom: a caller without list_users gets the generic message (R17)', 'This author URL is not available.' === ( pf_errors()->errors['jpkcom_harden_trim_slug'][0] ?? '' ) );

pf_seed();
$GLOBALS['jht_users'][202]['first_name'] = '';
$GLOBALS['jht_users'][202]['last_name']  = '';
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'name' ) );
chk( 'save name without a usable name: error, nicename unchanged', 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] && isset( pf_errors()->errors['jpkcom_harden_trim_slug'] ) );

pf_seed();
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'keep' ) );
chk( 'save keep: nothing changes, no error', 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] && array() === pf_errors()->errors );
chk( 'save without the field posted: returns, no nonce needed', 'returned' === pf_save( 202, array(), false ) && 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );
chk( 'save with a bad nonce dies 403 and writes nothing', 'die:403' === pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'random' ), false ) && 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );
chk( 'save: an unknown action changes nothing', 'returned' === pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'bogus' ) ) && 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );

pf_seed();
$GLOBALS['jht_caps'] = array( 'manage_options' => false, 'edit_user' => true );
chk( 'save without the cap: returns without writing, even with a valid nonce', 'returned' === pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'random' ) ) && 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );

pf_seed( 'protected', true );
$GLOBALS['jht_caps'] = array( 'manage_options' => false, 'edit_user' => true );
$GLOBALS['jht_user_id'] = 205;
pf_save( 205, array( 'jpkcom_harden_trim_slug_action' => 'random' ) );
chk( 'save own slug with self-service', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][205]['user_nicename'] ) );

pf_seed( 'core' );
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'random' ) );
chk( 'save in core mode writes nothing', 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );

pf_seed();
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
pf_save( 202, array( 'jpkcom_harden_trim_slug_action' => 'random' ) );
chk( 'save while paused writes nothing', 'bernd' === $GLOBALS['jht_users'][202]['user_nicename'] );
chk( 'field while paused is read-only', ! str_contains( pf_field( 202 ), '<input' ) );
unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );

// Kill switch (single site: the policy ignores it, the field and the save check it themselves).
$out = shell_exec( 'php ' . escapeshellarg( __DIR__ . '/fixture-profile-kill.php' ) );
$rep = json_decode( (string) $out, true );
chk( 'kill fixture ran', is_array( $rep ) );
chk( 'kill switch: policy still says protected (premise)', is_array( $rep ) && 'protected' === ( $rep['policy'] ?? null ) );
chk( 'kill switch: nothing editable in the field', is_array( $rep ) && false === ( $rep['editable'] ?? null ) );
chk( 'kill switch: the save writes nothing', is_array( $rep ) && true === ( $rep['save_unchanged'] ?? null ) );
chk( 'kill switch: the bulk handler writes nothing and redirects authors_disabled', is_array( $rep ) && true === ( $rep['bulk_unchanged'] ?? null ) && str_contains( (string) ( $rep['bulk_url'] ?? '' ), 'jht_msg=authors_disabled' ) );
chk( 'kill switch: no bulk form', is_array( $rep ) && false === ( $rep['bulk_form'] ?? null ) );
chk( 'kill switch: the user table save is refused with authors_disabled', is_array( $rep ) && str_contains( (string) ( $rep['users_url'] ?? '' ), 'jht_msg=authors_disabled' ) );
chk( 'kill switch: the user table save writes no archive override', is_array( $rep ) && true === ( $rep['users_kept'] ?? null ) );
chk( 'kill switch: placeholder create refused with authors_disabled, nothing created', is_array( $rep ) && str_contains( (string) ( $rep['ph_create'] ?? '' ), 'jht_msg=authors_disabled' ) && false === ( $rep['ph_created'] ?? null ) );
chk( 'kill switch: placeholder edit refused with authors_disabled', is_array( $rep ) && str_contains( (string) ( $rep['ph_edit'] ?? '' ), 'jht_msg=authors_disabled' ) );
chk( 'kill switch: placeholder page flag refused with authors_disabled', is_array( $rep ) && str_contains( (string) ( $rep['ph_flag'] ?? '' ), 'jht_msg=authors_disabled' ) );
chk( 'kill switch: the placeholder and every user meta stay untouched', is_array( $rep ) && true === ( $rep['ph_kept'] ?? null ) );
chk( 'kill switch: the capability is still checked first (403)', is_array( $rep ) && 'die:403' === ( $rep['ph_nocap'] ?? null ) );
chk( 'kill switch: placeholder delete stays allowed (clean-up path)', is_array( $rep ) && str_contains( (string) ( $rep['ph_delete'] ?? '' ), 'jht_msg=placeholder_deleted' ) && true === ( $rep['ph_deleted'] ?? null ) );

// Bulk action.
/**
 * Seed users whose slugs reveal the login (201, 202, 203) and one that does not (205).
 *
 * @return void
 */
function pf_seed_bulk(): void {
	pf_seed();
	$GLOBALS['jht_users'][203]['user_nicename'] = 'redaktion-carla';
	$GLOBALS['jht_users'][205]['user_nicename'] = 'zorro';
	$GLOBALS['jht_users'][204]['user_nicename'] = 'ph-redaktion';
	$GLOBALS['jht_users'][204]['user_login']    = 'ph-redaktion';
}

/**
 * Run the bulk handler.
 *
 * @param bool $nonce Whether the nonce is valid.
 * @return string die:<status> or the redirect URL.
 */
function pf_bulk( bool $nonce = true ): string {
	$_POST    = array( 'action' => 'jpkcom_harden_trim_protect_slugs' );
	$_REQUEST = $nonce ? array( '_wpnonce' => 'nonce-jpkcom_harden_trim_protect_slugs' ) : array();
	try {
		jpkcom_harden_trim_handle_protect_slugs();
	} catch ( JhtDie $e ) {
		return 'die:' . $e->status;
	} catch ( JhtRedirect $e ) {
		return $e->url;
	}
	return 'returned';
}

pf_seed_bulk();
chk( 'count: the revealing users, placeholder skipped', 3 === jpkcom_harden_trim_count_revealing_slugs() );
$GLOBALS['jht_get_users_args'] = array();
jpkcom_harden_trim_count_revealing_slugs();
chk( 'count: a fields-limited query over all users (blog_id 0), plus one placeholder query', 2 === count( $GLOBALS['jht_get_users_args'] ) && 'ids' === ( $GLOBALS['jht_get_users_args'][1]['fields'] ?? null ) && 0 === ( $GLOBALS['jht_get_users_args'][1]['blog_id'] ?? null ) && array( 'ID', 'user_login', 'user_nicename' ) === ( $GLOBALS['jht_get_users_args'][0]['fields'] ?? null ) && 0 === ( $GLOBALS['jht_get_users_args'][0]['blog_id'] ?? null ) );

$GLOBALS['jht_caps'] = array( 'manage_options' => false );
chk( 'bulk: 403 without the cap', 'die:403' === pf_bulk() && 'anna' === $GLOBALS['jht_users'][201]['user_nicename'] );
$GLOBALS['jht_caps'] = array( 'manage_options' => true );
chk( 'bulk: nonce failure dies 403', 'die:403' === pf_bulk( false ) && 'anna' === $GLOBALS['jht_users'][201]['user_nicename'] );

$url = pf_bulk();
chk( 'bulk: redirects with slugs_protected', str_contains( $url, 'jht_msg=slugs_protected' ) );
$ok = true;
foreach ( array( 201, 202, 203 ) as $uid ) {
	$ok = $ok && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][ $uid ]['user_nicename'] );
}
chk( 'bulk: exactly the revealing users got a random slug', $ok && 'zorro' === $GLOBALS['jht_users'][205]['user_nicename'] && 'ph-redaktion' === $GLOBALS['jht_users'][204]['user_nicename'] );
$notice = $GLOBALS['jht_transients']['jpkcom_harden_trim_notice_7']['value'] ?? array();
chk( 'bulk: the count reaches the notice', array( '3' ) === ( $notice['protected'] ?? null ) );
chk( 'bulk: nothing reveals afterwards', 0 === jpkcom_harden_trim_count_revealing_slugs() );

chk( 'bulk: everything done, no rest in the notice', ! isset( $notice['left'] ) );

pf_seed_bulk();
$run = jpkcom_harden_trim_protect_all_slugs( 0.0 );
chk( 'bulk with the time used up: one user, the rest is reported', array( 'done' => 1, 'failed' => array(), 'left' => 2 ) === $run && 2 === jpkcom_harden_trim_count_revealing_slugs() );
$run = jpkcom_harden_trim_protect_all_slugs( 60.0 );
chk( 'bulk: the next run finishes the rest', array( 'done' => 2, 'failed' => array(), 'left' => 0 ) === $run );
pf_seed_bulk();
chk( 'bulk without a budget (WP-CLI): all in one go', array( 'done' => 3, 'failed' => array(), 'left' => 0 ) === jpkcom_harden_trim_protect_all_slugs() );

$msgs = jpkcom_harden_trim_notice_messages();
chk( 'notice codes slugs_protected and slugs_off exist', isset( $msgs['slugs_protected'], $msgs['slugs_off'], $msgs['authors_disabled'] ) && ! str_contains( $msgs['authors_disabled'], 'ActivityPub' ) );
$_GET = array( 'page' => jpkcom_harden_trim_page_slug(), 'jht_msg' => 'slugs_protected' );
set_transient( jpkcom_harden_trim_notice_transient(), array( 'code' => 'slugs_protected', 'protected' => array( '3' ) ), 60 );
ob_start();
jpkcom_harden_trim_render_page();
$page = (string) ob_get_clean();
$_GET = array();
chk( 'notice: the page names the count', 1 === preg_match( '/notice-success/', $page ) && str_contains( $page, '3 users now have a random author URL.' ) );

$_GET = array( 'page' => jpkcom_harden_trim_page_slug(), 'jht_msg' => 'slugs_protected' );
set_transient( jpkcom_harden_trim_notice_transient(), array( 'code' => 'slugs_protected', 'protected' => array( '1' ) ), 60 );
ob_start();
jpkcom_harden_trim_render_page();
$page = (string) ob_get_clean();
chk( 'notice: singular line', str_contains( $page, '1 user now has a random author URL.' ) );
set_transient( jpkcom_harden_trim_notice_transient(), array( 'code' => 'slugs_protected', 'protected' => array( '40' ), 'left' => array( '7' ) ), 60 );
ob_start();
jpkcom_harden_trim_render_page();
$page = (string) ob_get_clean();
chk( 'notice: an unfinished run names both numbers and asks to run again', str_contains( $page, 'notice-warning' ) && str_contains( $page, '40 users now have a random author URL.' ) && str_contains( $page, '7 users are left' ) && str_contains( $page, 'Run the action again' ) );
set_transient( jpkcom_harden_trim_notice_transient(), array( 'code' => 'slugs_protected', 'protected' => array( '0' ), 'rejected' => array( 'user:201' ) ), 60 );
ob_start();
jpkcom_harden_trim_render_page();
$page = (string) ob_get_clean();
$_GET = array();
chk( 'notice: nothing changed is no success notice', ! str_contains( $page, 'notice-success' ) && str_contains( $page, 'notice-warning' ) );

pf_seed_bulk();
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
$url = pf_bulk();
chk( 'bulk paused: authors_paused, nothing written', str_contains( $url, 'jht_msg=authors_paused' ) && 'anna' === $GLOBALS['jht_users'][201]['user_nicename'] );
unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );

pf_seed_bulk();
pf_cfg( 'core' );
$url = pf_bulk();
chk( 'bulk in core mode: slugs_off, nothing written', str_contains( $url, 'jht_msg=slugs_off' ) && 'anna' === $GLOBALS['jht_users'][201]['user_nicename'] );

pf_seed_bulk();
$GLOBALS['jht_state']['multisite']    = true;
$GLOBALS['jht_state']['super_admins'] = array( 9 );
$GLOBALS['jht_caps']    = array( 'manage_options' => true );
$GLOBALS['jht_user_id'] = 7;
chk( 'bulk multisite: a site admin gets 403', 'die:403' === pf_bulk() && 'anna' === $GLOBALS['jht_users'][201]['user_nicename'] );

// N+1: placeholder detection is one query, not one meta read per user.
$meta_reads = static function ( int $users ): int {
	pf_seed_bulk();
	for ( $i = 0; $i < $users; $i++ ) {
		jht_add_user( array( 'ID' => 400 + $i, 'user_login' => 'rev' . $i . 'xx', 'user_nicename' => 'rev' . $i . 'xx' ) );
	}
	$GLOBALS['jht_meta_reads'] = 0;
	jpkcom_harden_trim_count_revealing_slugs();
	return (int) $GLOBALS['jht_meta_reads'];
};
$few  = $meta_reads( 2 );
$many = $meta_reads( 30 );
chk( 'count: meta reads do not grow with the number of users', $few === $many && $many <= 1 );
chk( 'count: still excludes the placeholder with many users', 3 + 30 === jpkcom_harden_trim_count_revealing_slugs() );
pf_seed_bulk();
$GLOBALS['jht_get_users_args'] = array();
pf_bulk();
chk( 'bulk handler: the same two lookups, no per-user query', 2 === count( $GLOBALS['jht_get_users_args'] ) );

// Rendering of the bulk form.
pf_seed_bulk();
$html = render_users( array( 'author_slugs' => 'protected' ) );
chk( 'bulk form: own form with action, nonce, count and a confirm', str_contains( $html, 'value="jpkcom_harden_trim_protect_slugs"' ) && str_contains( $html, 'nonce-jpkcom_harden_trim_protect_slugs' ) && str_contains( $html, 'jht-revealing-count">3<' ) && str_contains( $html, 'data-jht-confirm=' ) );
chk( 'bulk form: no WP-CLI hint for a few users', ! str_contains( $html, 'slug protect-all' ) );
for ( $i = 1000; $i < 1500; $i++ ) {
	jht_add_user( array( 'ID' => $i, 'user_login' => 'many' . $i, 'user_nicename' => 'many' . $i, 'display_name' => 'Many ' . $i ) );
}
$html = render_users( array( 'author_slugs' => 'protected' ) );
chk( 'bulk form: the WP-CLI command for many users', str_contains( $html, '<code>wp harden-trim slug protect-all</code>' ) );
chk( 'bulk form: no form in core mode', ! str_contains( render_users( array( 'author_slugs' => 'core' ) ), 'jpkcom_harden_trim_protect_slugs' ) );
pf_seed_bulk();
foreach ( array( 201, 202, 203 ) as $uid ) {
	$GLOBALS['jht_users'][ $uid ]['user_nicename'] = 'safe' . $uid . 'abc';
}
$html = render_users( array( 'author_slugs' => 'protected' ) );
chk( 'bulk form: nothing to do, no form, a note instead', ! str_contains( $html, 'value="jpkcom_harden_trim_protect_slugs"' ) && str_contains( $html, 'jht-revealing-count">0<' ) );
pf_seed_bulk();
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
chk( 'bulk form: absent while paused', ! str_contains( render_users( array( 'author_slugs' => 'protected' ) ), 'jpkcom_harden_trim_protect_slugs' ) );
unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );
pf_seed_bulk();
$page = render_with( array( 'author_slugs' => 'protected' ) );
$end_main = strpos( $page, '</form>' );
$pos_bulk = strpos( $page, 'value="jpkcom_harden_trim_protect_slugs"' );
chk( 'bulk form sits after the main form closes', false !== $end_main && false !== $pos_bulk && $pos_bulk > $end_main );

// ---------------------------------------------------------------------------
// Task 12: the "Placeholders" section and its handlers.
// ---------------------------------------------------------------------------

/**
 * Fresh state: placeholder 204 (marker), mapped user 201, a placeholder page flag per test.
 *
 * @param bool $multisite Multisite request.
 * @return void
 */
function ph_seed( bool $multisite = false ): void {
	seed_users();
	$GLOBALS['jht_transients']          = array();
	$GLOBALS['jht_state']['multisite']  = $multisite;
	$GLOBALS['jht_state']['blog_id']    = 1;
	$GLOBALS['jht_user_id']             = 7;
	$GLOBALS['jht_caps']                = array( 'manage_options' => true );
	unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'byline_placeholders' => true ) ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	$GLOBALS['jht_users'][204]['display_name']  = 'Redaktion';
	$GLOBALS['jht_users'][204]['user_nicename'] = 'redaktion';
}

/** @param array<string,mixed> $post POST body. @return string die:<status> or the redirect URL. */
function ph_run( string $fn, array $post, string $action, bool $nonce = true ): string {
	$_POST    = $post;
	$_REQUEST = $nonce ? array( '_wpnonce' => 'nonce-' . $action ) : array();
	try {
		$fn();
	} catch ( JhtDie $e ) {
		return 'die:' . $e->status;
	} catch ( JhtRedirect $e ) {
		return $e->url;
	}
	return 'returned';
}

/** Render only the placeholder section. */
function ph_render( array $get = array() ): string {
	$_GET = $get;
	ob_start();
	jpkcom_harden_trim_render_placeholders( jpkcom_harden_trim_settings() );
	$out = (string) ob_get_clean();
	$_GET = array();
	return $out;
}

chk( 'placeholder admin API exists', function_exists( function: 'jpkcom_harden_trim_render_placeholders' ) && function_exists( function: 'jpkcom_harden_trim_handle_placeholder_save' ) && function_exists( function: 'jpkcom_harden_trim_handle_placeholder_delete' ) );
$msgs = jpkcom_harden_trim_notice_messages();
chk( 'notice codes exist', isset( $msgs['placeholder_created'], $msgs['placeholder_updated'], $msgs['placeholder_deleted'], $msgs['placeholder_refused'] ) );

if ( function_exists( function: 'jpkcom_harden_trim_render_placeholders' ) ) {
	// Rendering.
	ph_seed();
	$GLOBALS['jht_usermeta'][204]['wp_jpkcom_harden_trim_placeholder_page'] = '1';
	$GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline']           = '204';
	$GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline']           = '204';
	$html = ph_render();
	chk( 'section heading', str_contains( $html, 'id="jht-placeholders"' ) );
	chk( 'list row: name, slug, page flag and mapped count', 1 === preg_match( '/jht-placeholder-row.*Redaktion.*redaktion.*jht-ph-mapped">2</s', $html ) && str_contains( $html, 'jht-ph-page">' ) );
	chk( 'create form for a manager: own form with the save action and nonce', str_contains( $html, 'value="jpkcom_harden_trim_placeholder_save"' ) && str_contains( $html, 'nonce-jpkcom_harden_trim_placeholder_save' ) && str_contains( $html, 'name="jht_ph[display_name]"' ) );
	chk( 'delete form with its own action and nonce', str_contains( $html, 'value="jpkcom_harden_trim_placeholder_delete"' ) && str_contains( $html, 'nonce-jpkcom_harden_trim_placeholder_delete' ) );
	chk( 'edit link', str_contains( $html, 'jht_ph_edit=204' ) );
	chk( 'list: the name is the row header', str_contains( $html, '<th scope="row">Redaktion</th>' ) );
	chk( 'list: Edit and Delete name the placeholder for screen readers', 1 === preg_match( '#<a [^>]*jht_ph_edit=204[^>]*>Edit<span class="screen-reader-text"> Redaktion</span></a>#', $html ) && 1 === preg_match( '#<button [^>]*button-link-delete[^>]*>Delete<span class="screen-reader-text"> Redaktion</span></button>#', $html ) );
	chk( 'list: Delete asks first and names the placeholder', 1 === preg_match( '#button-link-delete" data-jht-confirm="Delete the placeholder &quot;Redaktion&quot;\?#', $html ) );
	chk( 'every post-writing form carries a nonce', substr_count( $html, '<form method="post"' ) <= substr_count( $html, 'name="_wpnonce"' ) );

	$html = ph_render( array( 'jht_ph_edit' => '204' ) );
	chk( 'edit form is prefilled and carries the id', str_contains( $html, 'name="jht_ph[id]" value="204"' ) && str_contains( $html, 'value="Redaktion"' ) && str_contains( $html, 'value="redaktion"' ) );

	$GLOBALS['jht_users'][204]['display_name'] = '<b>"x"</b>';
	$html = ph_render();
	chk( 'display name is escaped', ! str_contains( $html, '<b>"x"</b>' ) && str_contains( $html, '&lt;b&gt;' ) );
	$GLOBALS['jht_users'][204]['display_name'] = 'Redaktion';

	// Absent when off or paused.
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['byline_placeholders'] = false;
	jpkcom_harden_trim_settings_reset_cache();
	chk( 'nothing while placeholders are off', '' === ph_render() );
	ph_seed();
	add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
	chk( 'nothing while paused', '' === ph_render() );
	unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );

	// Multisite: a site admin sees the list and the flag toggle, no create, edit or delete.
	ph_seed( true );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true, 'manage_network_users' => false );
	$html = ph_render();
	chk( 'multisite site admin: list shown', str_contains( $html, 'Redaktion' ) );
	chk( 'multisite site admin: no create, no delete, no edit link', ! str_contains( $html, 'name="jht_ph[display_name]"' ) && ! str_contains( $html, 'jpkcom_harden_trim_placeholder_delete' ) && ! str_contains( $html, 'jht_ph_edit=' ) );
	chk( 'multisite site admin: a page-flag form per row', str_contains( $html, 'name="jht_ph_scope" value="page"' ) && str_contains( $html, 'name="jht_ph[id]" value="204"' ) );
	$GLOBALS['jht_caps']['manage_network_users'] = true;
	chk( 'multisite super admin: create and delete forms', str_contains( ph_render(), 'name="jht_ph[display_name]"' ) && str_contains( ph_render(), 'jpkcom_harden_trim_placeholder_delete' ) );

	// The page: after the main form closes.
	ph_seed();
	$page = render_with( array( 'byline_placeholders' => true ) );
	$end  = strpos( $page, '</form>' );
	$pos  = strpos( $page, 'id="jht-placeholders"' );
	chk( 'section sits after the main form closes', false !== $end && false !== $pos && $pos > $end );
}

if ( function_exists( function: 'jpkcom_harden_trim_handle_placeholder_save' ) ) {
	$save   = 'jpkcom_harden_trim_handle_placeholder_save';
	$act    = 'jpkcom_harden_trim_placeholder_save';
	$before = static fn(): int => count( $GLOBALS['jht_users'] );

	// Cap before nonce.
	ph_seed();
	$GLOBALS['jht_caps'] = array( 'manage_options' => false );
	$n = $before();
	chk( 'save: 403 without the cap, even with a valid nonce', 'die:403' === ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neu' ) ), $act ) && $n === $before() );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true );
	chk( 'save: 403 on a bad nonce, nothing created', 'die:403' === ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neu' ) ), $act, false ) && $n === $before() );

	// Create.
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neue Redaktion', 'slug' => 'neue-redaktion', 'bio' => 'Bio', 'author_page' => '1' ) ), $act );
	chk( 'create: placeholder_created', str_contains( $url, 'jht_msg=placeholder_created' ) );
	$new = get_user_by( 'slug', 'neue-redaktion' );
	chk( 'create: the account exists, marked, with the page flag', $new instanceof WP_User && '1' === get_user_meta( (int) $new->ID, 'jpkcom_harden_trim_placeholder', true ) && 'Neue Redaktion' === $new->display_name && '1' === jpkcom_harden_trim_get_user_flag( (int) $new->ID, 'jpkcom_harden_trim_placeholder_page' ) );

	// Create without a slug draws a random one; a bad slug is refused with the reason.
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Zufall' ) ), $act );
	chk( 'create without slug: created', str_contains( $url, 'jht_msg=placeholder_created' ) );
	$n   = $before();
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Kaputt', 'slug' => 'Bad Slug!' ) ), $act );
	$notice = $GLOBALS['jht_transients']['jpkcom_harden_trim_notice_7']['value'] ?? array();
	chk( 'create: a rule-breaking slug is refused with the rule message', str_contains( $url, 'jht_msg=placeholder_refused' ) && $n === $before() && is_string( $notice['reason'][0] ?? null ) && '' !== $notice['reason'][0] );
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => '   ' ) ), $act );
	chk( 'create: an empty name is refused', str_contains( $url, 'jht_msg=placeholder_refused' ) );

	// Update.
	$url = ph_run( $save, array( 'jht_ph' => array( 'id' => '204', 'display_name' => 'Redaktion neu', 'slug' => 'redaktion-neu', 'bio' => 'x', 'author_page' => '1' ) ), $act );
	chk( 'update: placeholder_updated, fields and flag stored', str_contains( $url, 'jht_msg=placeholder_updated' ) && 'Redaktion neu' === $GLOBALS['jht_users'][204]['display_name'] && 'redaktion-neu' === $GLOBALS['jht_users'][204]['user_nicename'] && '1' === jpkcom_harden_trim_get_user_flag( 204, 'jpkcom_harden_trim_placeholder_page' ) );
	$url = ph_run( $save, array( 'jht_ph' => array( 'id' => '204', 'display_name' => 'Redaktion neu' ) ), $act );
	chk( 'update: an unticked page flag clears it', str_contains( $url, 'jht_msg=placeholder_updated' ) && '' === jpkcom_harden_trim_get_user_flag( 204, 'jpkcom_harden_trim_placeholder_page' ) );
	$url = ph_run( $save, array( 'jht_ph' => array( 'id' => '201', 'display_name' => 'Hijack' ) ), $act );
	chk( 'update: a non-placeholder is refused and untouched', str_contains( $url, 'jht_msg=placeholder_refused' ) && 'Anna' === $GLOBALS['jht_users'][201]['display_name'] );

	// Paused.
	add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
	$n   = $before();
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Pause' ) ), $act );
	chk( 'paused: authors_paused, nothing created', str_contains( $url, 'jht_msg=authors_paused' ) && $n === $before() );
	unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );

	// Multisite.
	ph_seed( true );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true, 'manage_network_users' => false );
	$n = $before();
	chk( 'multisite: a site admin cannot create (403)', 'die:403' === ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neu' ) ), $act ) && $n === $before() );
	chk( 'multisite: a site admin cannot edit (403)', 'die:403' === ph_run( $save, array( 'jht_ph' => array( 'id' => '204', 'display_name' => 'Hijack' ) ), $act ) && 'Redaktion' === $GLOBALS['jht_users'][204]['display_name'] );
	$GLOBALS['jht_nonmembers'] = array( 204 );
	$url = ph_run( $save, array( 'jht_ph_scope' => 'page', 'jht_ph' => array( 'id' => '204', 'author_page' => '1', 'display_name' => 'Hijack' ) ), $act );
	chk( 'multisite: a site admin can set the page flag', str_contains( $url, 'jht_msg=placeholder_updated' ) && '1' === jpkcom_harden_trim_get_user_flag( 204, 'jpkcom_harden_trim_placeholder_page' ) );
	chk( 'multisite: the flag form changes nothing else', 'Redaktion' === $GLOBALS['jht_users'][204]['display_name'] );
	chk( 'multisite: enabling the page adds the placeholder to this site with an empty role', array( array( 1, 204, '' ) ) === $GLOBALS['jht_added_to_blog'] );
	$url = ph_run( $save, array( 'jht_ph_scope' => 'page', 'jht_ph' => array( 'id' => '204' ) ), $act );
	chk( 'multisite: clearing the flag', str_contains( $url, 'jht_msg=placeholder_updated' ) && '' === jpkcom_harden_trim_get_user_flag( 204, 'jpkcom_harden_trim_placeholder_page' ) );
	$url = ph_run( $save, array( 'jht_ph_scope' => 'page', 'jht_ph' => array( 'id' => '201', 'author_page' => '1' ) ), $act );
	chk( 'multisite: the flag form refuses a non-placeholder', str_contains( $url, 'jht_msg=placeholder_refused' ) && '' === jpkcom_harden_trim_get_user_flag( 201, 'jpkcom_harden_trim_placeholder_page' ) );
	$GLOBALS['jht_caps'] = array( 'manage_options' => false );
	chk( 'multisite: the flag form needs manage_options (403)', 'die:403' === ph_run( $save, array( 'jht_ph_scope' => 'page', 'jht_ph' => array( 'id' => '204', 'author_page' => '1' ) ), $act ) );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true, 'manage_network_users' => true );
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Netz', 'slug' => 'netz-team' ) ), $act );
	chk( 'multisite: a super admin creates', str_contains( $url, 'jht_msg=placeholder_created' ) && get_user_by( 'slug', 'netz-team' ) instanceof WP_User );

	// byline_placeholders off: create, edit and the page flag are refused (like WP-CLI), nothing is written.
	$ph_off = static function (): void {
		ph_seed();
		$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['byline_placeholders'] = false;
		jpkcom_harden_trim_settings_reset_cache();
	};
	$ph_off();
	$n   = $before();
	$url = ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neu', 'slug' => 'neu-team' ) ), $act );
	chk( 'switch off: create is refused with placeholders_off, no account', str_contains( $url, 'jht_msg=placeholders_off' ) && $n === $before() && false === get_user_by( 'slug', 'neu-team' ) );
	$url = ph_run( $save, array( 'jht_ph' => array( 'id' => '204', 'display_name' => 'Anders' ) ), $act );
	chk( 'switch off: edit is refused, the account unchanged', str_contains( $url, 'jht_msg=placeholders_off' ) && 'Redaktion' === $GLOBALS['jht_users'][204]['display_name'] );
	$url = ph_run( $save, array( 'jht_ph_scope' => 'page', 'jht_ph' => array( 'id' => '204', 'author_page' => '1' ) ), $act );
	chk( 'switch off: the page flag is refused, nothing stored', str_contains( $url, 'jht_msg=placeholders_off' ) && '' === jpkcom_harden_trim_get_user_flag( 204, 'jpkcom_harden_trim_placeholder_page' ) );
	$GLOBALS['jht_caps'] = array( 'manage_options' => false );
	chk( 'switch off: capability still checked first (403)', 'die:403' === ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neu' ) ), $act ) );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true );
	chk( 'switch off: nonce still checked before the switch (403)', 'die:403' === ph_run( $save, array( 'jht_ph' => array( 'display_name' => 'Neu' ) ), $act, false ) );
	$msgs = jpkcom_harden_trim_notice_messages();
	chk( 'switch off: the notice names the switch', isset( $msgs['placeholders_off'] ) && str_contains( $msgs['placeholders_off'], jpkcom_harden_trim_field_label( 'byline_placeholders' ) ) );
}

if ( function_exists( function: 'jpkcom_harden_trim_handle_placeholder_delete' ) ) {
	$del = 'jpkcom_harden_trim_handle_placeholder_delete';
	$act = 'jpkcom_harden_trim_placeholder_delete';

	ph_seed();
	$GLOBALS['jht_caps'] = array( 'manage_options' => false );
	chk( 'delete: 403 without the cap', 'die:403' === ph_run( $del, array( 'jht_ph_id' => '204' ), $act ) && isset( $GLOBALS['jht_users'][204] ) );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true );
	chk( 'delete: 403 on a bad nonce', 'die:403' === ph_run( $del, array( 'jht_ph_id' => '204' ), $act, false ) && isset( $GLOBALS['jht_users'][204] ) );

	$GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] = '204';
	$url    = ph_run( $del, array( 'jht_ph_id' => '204' ), $act );
	$notice = $GLOBALS['jht_transients']['jpkcom_harden_trim_notice_7']['value'] ?? array();
	chk( 'delete while mapped: placeholder_refused with the reason, account kept', str_contains( $url, 'jht_msg=placeholder_refused' ) && isset( $GLOBALS['jht_users'][204] ) && str_contains( (string) ( $notice['reason'][0] ?? '' ), 'still in use' ) );

	unset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] );
	$url = ph_run( $del, array( 'jht_ph_id' => '201' ), $act );
	chk( 'delete: a non-placeholder is refused and kept', str_contains( $url, 'jht_msg=placeholder_refused' ) && isset( $GLOBALS['jht_users'][201] ) );
	$url = ph_run( $del, array( 'jht_ph_id' => '204' ), $act );
	chk( 'delete: unmapped placeholder is deleted', str_contains( $url, 'jht_msg=placeholder_deleted' ) && ! isset( $GLOBALS['jht_users'][204] ) );

	ph_seed( true );
	$GLOBALS['jht_caps'] = array( 'manage_options' => true, 'manage_network_users' => false );
	chk( 'delete multisite: a site admin gets 403', 'die:403' === ph_run( $del, array( 'jht_ph_id' => '204' ), $act ) && isset( $GLOBALS['jht_users'][204] ) );
	$GLOBALS['jht_caps']['manage_network_users'] = true;
	$url = ph_run( $del, array( 'jht_ph_id' => '204' ), $act );
	chk( 'delete multisite: a super admin deletes the network account', str_contains( $url, 'jht_msg=placeholder_deleted' ) && array( 204 ) === $GLOBALS['jht_wpmu_deleted'] );

	// Delete stays allowed while the switch is off (the cleanup path; WP-CLI placeholder delete allows it too).
	ph_seed();
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['byline_placeholders'] = false;
	jpkcom_harden_trim_settings_reset_cache();
	$url = ph_run( $del, array( 'jht_ph_id' => '204' ), $act );
	chk( 'delete with the switch off: allowed, as in WP-CLI', str_contains( $url, 'jht_msg=placeholder_deleted' ) && ! isset( $GLOBALS['jht_users'][204] ) );

	ph_seed();
	add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
	$url = ph_run( $del, array( 'jht_ph_id' => '204' ), $act );
	chk( 'delete paused: authors_paused, account kept', str_contains( $url, 'jht_msg=authors_paused' ) && isset( $GLOBALS['jht_users'][204] ) );
	unset( $GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] );
}

// The refused notice shows the reason, escaped.
ph_seed();
$_GET = array( 'page' => jpkcom_harden_trim_page_slug(), 'jht_msg' => 'placeholder_refused' );
set_transient( jpkcom_harden_trim_notice_transient(), array( 'code' => 'placeholder_refused', 'reason' => array( 'Slug <b>bad</b>' ) ), 60 );
ob_start();
jpkcom_harden_trim_render_page();
$page = (string) ob_get_clean();
$_GET = array();
chk( 'refused notice: an error notice naming the reason, escaped', str_contains( $page, 'notice-error' ) && str_contains( $page, 'Slug &lt;b&gt;bad&lt;/b&gt;' ) );

// FR-1: on a multisite sub-site the main site decides the two slug settings (users are network-wide).
$fr_net  = 'jpkcom-harden-trim/jpkcom-harden-trim.php';
$fr_site = static function ( array $sub, array $main, bool $network = true, int $blog = 2 ) use ( $fr_net ): string {
	$GLOBALS['jht_state']['multisite']    = true;
	$GLOBALS['jht_state']['main_site']    = 1;
	$GLOBALS['jht_state']['blog_id']      = $blog;
	$GLOBALS['jht_state']['super_admins'] = array();
	$GLOBALS['jht_network']               = array( 'sitewide' => $network ? array( $fr_net ) : array(), 'sites' => array() );
	$GLOBALS['jht_sites'][1]              = array( jpkcom_harden_trim_option_name() => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), $main ) ) );
	$GLOBALS['jht_caps']                  = array( 'manage_options' => true );
	return 1 === $blog ? render_with( $main ) : render_with( $sub );
};
$fr_field = static function ( string $html, string $key ): string {
	return preg_match( '/<tr class="jht-field jht-field-' . $key . '">.*?<\/tr>/s', $html, $m ) ? $m[0] : '';
};
$fr_on = static fn( string $row, string $id ): bool => 1 === preg_match( '/<input[^>]*id="' . $id . '"[^>]*checked="checked"/', $row );
$fr_dis = static fn( string $row ): bool => str_contains( $row, 'disabled="disabled"' );

$html = $fr_site( array( 'author_slugs' => 'core', 'author_slug_self_service' => false, 'hide_rest_users' => false ), array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ) );
$row  = $fr_field( $html, 'author_slugs' );
$self = $fr_field( $html, 'author_slug_self_service' );
chk( 'sub-site: author_slugs disabled', $fr_dis( $row ) );
chk( 'sub-site: author_slugs shows the main site\'s value (protected), not its own (core)', $fr_on( $row, 'jpkcom-harden-trim-author-slugs-protected' ) && ! $fr_on( $row, 'jpkcom-harden-trim-author-slugs-core' ) );
chk( 'sub-site: self-service disabled and shows the main site\'s value', $fr_dis( $self ) && $fr_on( $self, 'jpkcom-harden-trim-author-slug-self-service' ) );
chk( 'sub-site: both carry the main-site badge and note', str_contains( $row, 'jht-badge-main-site' ) && str_contains( $self, 'jht-badge-main-site' ) && str_contains( $row, 'main site decides' ) && str_contains( $self, 'main site decides' ) );
chk( 'sub-site: no "changed by a filter" note for a policy value', ! str_contains( $row, 'jht-filtered-note' ) && ! str_contains( $self, 'jht-filtered-note' ) );
chk( 'sub-site: other authors fields stay editable', ! $fr_dis( $fr_field( $html, 'author_archives' ) ) && ! $fr_dis( $fr_field( $html, 'byline_placeholders' ) ) );
chk( 'sub-site: hide_rest_users warning follows the policy (main protected, own core)', 1 === preg_match( WHIDE, $html ) );
$html = $fr_site( array( 'author_slugs' => 'protected', 'hide_rest_users' => false ), array( 'author_slugs' => 'core' ) );
chk( 'sub-site: no hide_rest_users warning while the main site is in core mode (own protected)', 1 !== preg_match( WHIDE, $html ) && $fr_on( $fr_field( $html, 'author_slugs' ), 'jpkcom-harden-trim-author-slugs-core' ) );
chk( 'sub-site: no network warning when network-active', ! str_contains( $html, 'network-activated' ) );

$html = $fr_site( array(), array( 'author_slugs' => 'protected' ), true, 1 );
chk( 'main site: both editable, no main-site badge', ! $fr_dis( $fr_field( $html, 'author_slugs' ) ) && ! $fr_dis( $fr_field( $html, 'author_slug_self_service' ) ) && ! str_contains( $html, 'jht-badge-main-site' ) );

$html = $fr_site( array( 'author_slugs' => 'protected', 'hide_rest_users' => false ), array( 'author_slugs' => 'protected' ), false );
chk( 'not network-active: a warning that author URLs need network activation', 1 === preg_match( '/<p class="jht-warning">[^<]*network-activated/', $html ) );
chk( 'not network-active: fields stay editable (the setting takes effect once network-activated)', ! $fr_dis( $fr_field( $html, 'author_slugs' ) ) );
chk( 'not network-active: no hide_rest_users warning (the policy is core)', 1 !== preg_match( WHIDE, $html ) );
$html = $fr_site( array(), array(), false, 1 );
chk( 'not network-active, main site too: the warning', 1 === preg_match( '/<p class="jht-warning">[^<]*network-activated/', $html ) );

// Save on the sub-site keeps the stored values of both keys, the rest is saved.
$fr_site( array( 'author_slugs' => 'core', 'author_slug_self_service' => false ), array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ) );
jpkcom_harden_trim_author_slug_policy_reset();
$_REQUEST = array( 'jpkcom_harden_trim_nonce' => 'nonce-jpkcom_harden_trim_save' );
$_POST    = array( 'jpkcom_harden_trim' => array( 'author_slugs' => 'protected', 'author_slug_self_service' => '1', 'emoji' => '1' ) );
try {
	jpkcom_harden_trim_handle_save();
	$fr_url = 'returned';
} catch ( JhtDie $e ) {
	$fr_url = 'die:' . $e->status;
} catch ( JhtRedirect $e ) {
	$fr_url = $e->url;
}
$fr_stored = $GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings'] ?? array();
chk( 'sub-site save: redirected with saved', str_contains( $fr_url, 'jht_msg=saved' ) );
chk( 'sub-site save: author_slugs and self-service keep the stored value', 'core' === ( $fr_stored['author_slugs'] ?? null ) && false === ( $fr_stored['author_slug_self_service'] ?? null ) );
chk( 'sub-site save: the other keys are saved', true === ( $fr_stored['emoji'] ?? null ) );
$fr_site( array( 'author_slugs' => 'core' ), array(), true, 1 );
jpkcom_harden_trim_author_slug_policy_reset();
$_POST = array( 'jpkcom_harden_trim' => array( 'author_slugs' => 'protected' ) );
try {
	jpkcom_harden_trim_handle_save();
} catch ( JhtRedirect $e ) {
	unset( $e );
}
chk( 'main site save: author_slugs is saved', 'protected' === ( $GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]['settings']['author_slugs'] ?? null ) );
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_state']['blog_id']   = 1;
$_POST    = array();
$_REQUEST = array();

// Item 1 (open items): under the kill switch a sub-site still never decides the slug settings.
$sk_run = jht_run_fixture( __DIR__ . '/fixture-subsite-kill.php' );
$sk     = json_decode( json: $sk_run['out'], associative: true );
chk( 'kill switch sub-site fixture ran (' . trim( string: $sk_run['out'] ) . ')', 0 === $sk_run['exit'] && is_array( $sk ) );
$sk = is_array( $sk ) ? $sk : array();
chk( 'kill switch, sub-site: both slug fields disabled', true === ( $sk['sub_disabled'] ?? null ) );
chk( 'kill switch, sub-site: main-site badge and note on both', true === ( $sk['sub_badge_note'] ?? null ) );
chk( 'kill switch, sub-site: the fields show the value in effect, the core default (neither its own nor the main site\'s protected)', true === ( $sk['sub_shows_core'] ?? null ) );
chk( 'kill switch, sub-site: the kill-switch notice is shown', true === ( $sk['sub_kill_notice'] ?? null ) );
chk( 'kill switch, sub-site: other authors fields stay editable', true === ( $sk['sub_other_enabled'] ?? null ) );
chk( 'kill switch, sub-site: policy core, reason main_site, no switch_to_blog', 'core' === ( $sk['policy']['mode'] ?? null ) && false === ( $sk['policy']['self_service'] ?? null ) && 'main_site' === ( $sk['policy']['reason'] ?? null ) && array() === ( $sk['switched'] ?? null ) );
chk( 'kill switch, sub-site: status reason kill_switch for both, value the policy\'s (core, false), stored its own', array( 'kill_switch', 'kill_switch' ) === ( $sk['status_reason'] ?? null ) && array( 'core', false ) === ( $sk['status_value'] ?? null ) && array( 'protected', true ) === ( $sk['status_stored'] ?? null ) );
chk( 'kill switch, sub-site save: redirected with saved', str_contains( (string) ( $sk['save_url'] ?? '' ), 'jht_msg=saved' ) );
chk( 'kill switch, sub-site save: both slug keys keep the stored value', true === ( $sk['save_kept'] ?? null ) );
chk( 'kill switch, sub-site save: the other keys are saved', true === ( $sk['save_others'] ?? null ) );
chk( 'kill switch, not network-active: reason network, field editable, status kill_switch', 'network' === ( $sk['net_reason'] ?? null ) && true === ( $sk['net_editable'] ?? null ) && 'kill_switch' === ( $sk['net_status'] ?? null ) );
chk( 'kill switch, main site: both editable, no reason, saved as submitted', true === ( $sk['main_editable'] ?? null ) && array_key_exists( 'main_reason', $sk ) && null === $sk['main_reason'] && true === ( $sk['main_saved'] ?? null ) );

summary();
