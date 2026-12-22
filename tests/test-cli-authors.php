<?php
/**
 * Tests for `wp harden-trim placeholder|byline|archive|slug` (includes/cli-authors.php).
 *
 * Every refusal is asserted to write nothing: user meta, users, options and the
 * multisite membership log are compared before and after. The kill switch
 * cases come last (a constant cannot be undefined).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-cli.php';
require_once __DIR__ . '/stubs-users.php';

$root = dirname( path: __DIR__ );

if ( ! defined( constant_name: 'JPKCOM_HARDEN_TRIM_FILE' ) ) {
	define( constant_name: 'JPKCOM_HARDEN_TRIM_FILE', value: $root . '/jpkcom-harden-trim.php' );
}

// The admin modules are deliberately NOT loaded: WP-CLI is not is_admin().
foreach ( array( 'settings-schema', 'settings-store', 'authors', 'authors-slugs', 'features-authors', 'authors-placeholders', 'cli-authors' ) as $ca_module ) {
	if ( is_file( filename: $root . '/includes/' . $ca_module . '.php' ) ) {
		require_once $root . '/includes/' . $ca_module . '.php';
	}
}

$ca_classes = array(
	'placeholder' => 'JPKCom_Harden_Trim_Placeholder_CLI',
	'byline'      => 'JPKCom_Harden_Trim_Byline_CLI',
	'archive'     => 'JPKCom_Harden_Trim_Archive_CLI',
	'slug'        => 'JPKCom_Harden_Trim_Slug_CLI',
);

foreach ( $ca_classes as $ca_name => $ca_class ) {
	chk( "command harden-trim {$ca_name} registered", $ca_class === ( $GLOBALS['jht_cli_commands'][ 'harden-trim ' . $ca_name ] ?? null ) && class_exists( $ca_class ) );
}

if ( ! class_exists( 'JPKCom_Harden_Trim_Slug_CLI' ) || ! class_exists( 'JPKCom_Harden_Trim_Placeholder_CLI' ) ) {
	summary();
}

if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
	}
}

/**
 * Run one subcommand.
 *
 * @param string               $group      placeholder, byline, archive or slug.
 * @param string               $sub        Method name.
 * @param list<string>         $args       Positional arguments.
 * @param array<string, mixed> $assoc_args Associative arguments.
 * @return string|null Halt message, null when it ran through.
 */
function ca_run( string $group, string $sub, array $args = array(), array $assoc_args = array() ): ?string {
	global $ca_classes;
	WP_CLI::$log = array();
	$object      = new $ca_classes[ $group ]();

	try {
		$object->$sub( $args, $assoc_args );
	} catch ( JHT_CLI_Halt $halt ) {
		return $halt->getMessage();
	}

	return null;
}

/**
 * Seed: 201 anna (editor), 202 bernd, 203 carla (nicename = login, reveals), 204 placeholder, 205 sub.
 *
 * @param array<string, mixed> $settings Overrides over the defaults.
 * @return void
 */
function ca_seed( array $settings = array() ): void {
	jht_reset_users();
	$GLOBALS['jht_state']['blog_id']      = 1;
	$GLOBALS['jht_state']['multisite']    = false;
	$GLOBALS['jht_state']['main_site']    = 1;
	$GLOBALS['jht_state']['super_admins'] = array();
	$GLOBALS['jht_hooks']                 = array();
	$GLOBALS['jht_network']               = array( 'sitewide' => array(), 'sites' => array() );

	foreach ( array( 201 => 'anna', 202 => 'bernd', 203 => 'carla', 204 => 'ph-redaktion', 205 => 'sub' ) as $id => $login ) {
		jht_add_user( array( 'ID' => $id, 'user_login' => $login, 'display_name' => ucfirst( $login ), 'user_email' => $login . '@example.test', 'roles' => 205 === $id ? array( 'subscriber' ) : array( 'editor' ) ) );
	}

	$GLOBALS['jht_users'][204]['user_nicename']                     = 'redaktion';
	$GLOBALS['jht_users'][204]['display_name']                      = 'Redaktion';
	$GLOBALS['jht_usermeta'][204]['jpkcom_harden_trim_placeholder'] = '1';
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ]     = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $settings ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	jpkcom_harden_trim_author_slug_policy_reset();
}

/**
 * Everything a command could write.
 *
 * @return string
 */
function ca_snap(): string {
	return serialize( array( $GLOBALS['jht_usermeta'], $GLOBALS['jht_users'], $GLOBALS['jht_options'], $GLOBALS['jht_added_to_blog'], $GLOBALS['jht_deleted_users'] ?? array(), $GLOBALS['jht_wpmu_deleted'] ?? array() ) );
}

/**
 * Run a command that must refuse with a message, and assert nothing was written.
 *
 * @param string               $label      Case.
 * @param string               $group      Group.
 * @param string               $sub        Method.
 * @param list<string>         $args       Positional.
 * @param array<string, mixed> $assoc_args Flags.
 * @param string               $needle     Text the error must contain.
 * @return void
 */
function ca_refuses( string $label, string $group, string $sub, array $args, array $assoc_args, string $needle ): void {
	$before  = ca_snap();
	$message = ca_run( $group, $sub, $args, $assoc_args );
	chk( "{$label}: refused", null !== $message && str_contains( $message, $needle ) && 1 === count( WP_CLI::of( 'error' ) ) );
	chk( "{$label}: nothing written", ca_snap() === $before );
}

/**
 * Filter callback: true.
 *
 * @return bool
 */
function ca_true(): bool {
	return true;
}

define( 'CA_ON', array( 'byline_placeholders' => true, 'author_archives' => 'restricted', 'author_slugs' => 'protected' ) );

// ---------------------------------------------------------------- placeholder list.
ca_seed( CA_ON );
$GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] = '204';
$GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] = '204';
$GLOBALS['jht_usermeta'][204]['wp_jpkcom_harden_trim_placeholder_page'] = '1';
chk( 'list runs through', null === ca_run( 'placeholder', 'list' ) );
$ca_items = WP_CLI::of( 'items' )[0] ?? array();
chk( 'list: default format table, fields', 'table' === ( $ca_items['format'] ?? null ) && array( 'id', 'display_name', 'slug', 'author_page', 'mapped_users' ) === ( $ca_items['fields'] ?? null ) );
chk( 'list: one row, mapped users counted, page flag of this site', 1 === count( $ca_items['items'] ?? array() ) && 204 === $ca_items['items'][0]['id'] && 'Redaktion' === $ca_items['items'][0]['display_name'] && 'redaktion' === $ca_items['items'][0]['slug'] && 'yes' === $ca_items['items'][0]['author_page'] && 2 === $ca_items['items'][0]['mapped_users'] );
foreach ( array( array( 'placeholder', 'list' ), array( 'slug', 'audit' ) ) as $ca_cmd ) {
	ca_run( $ca_cmd[0], $ca_cmd[1], array(), array( 'format' => 'json' ) );
	$ca_want = array_column( WP_CLI::of( 'items' )[0]['items'] ?? array(), 'id' );
	try {
		ca_run( $ca_cmd[0], $ca_cmd[1], array(), array( 'format' => 'ids' ) );
		$ca_ids = WP_CLI::of( 'items' )[0]['items'] ?? null;
	} catch ( UnexpectedValueException $e ) {
		$ca_ids = $e->getMessage();
	}
	chk( "$ca_cmd[0] $ca_cmd[1]: --format=ids gets the bare IDs", array() !== $ca_want && $ca_want === $ca_ids );
}
ca_run( 'placeholder', 'list', array(), array( 'format' => 'json' ) );
chk( 'list: --format passed on', 'json' === ( WP_CLI::of( 'items' )[0]['format'] ?? null ) );

// list is a read: it works with the switch off.
ca_seed();
chk( 'list works while byline_placeholders is off', null === ca_run( 'placeholder', 'list' ) );

// ---------------------------------------------------------------- placeholder refusals.
ca_seed( CA_ON );
add_filter( 'jpkcom_harden_trim_authors_paused', 'ca_true' );
ca_refuses( 'create while paused', 'placeholder', 'create', array(), array( 'display-name' => 'Team' ), 'ActivityPub found; the authors feature is paused.' );
ca_refuses( 'update while paused', 'placeholder', 'update', array( '204' ), array( 'display-name' => 'Team' ), 'ActivityPub found; the authors feature is paused.' );
ca_refuses( 'delete while paused', 'placeholder', 'delete', array( '204' ), array( 'yes' => true ), 'ActivityPub found; the authors feature is paused.' );
ca_refuses( 'byline set while paused', 'byline', 'set', array( '201', '204' ), array(), 'ActivityPub found; the authors feature is paused.' );
ca_refuses( 'archive set while paused', 'archive', 'set', array( '201', 'hidden' ), array(), 'ActivityPub found; the authors feature is paused.' );
ca_refuses( 'slug set while paused', 'slug', 'set', array( '201', 'neue-url' ), array(), 'ActivityPub found; the authors feature is paused.' );
ca_refuses( 'slug protect-all while paused', 'slug', 'protect_all', array(), array( 'yes' => true ), 'ActivityPub found; the authors feature is paused.' );
chk( 'reads still work while paused', null === ca_run( 'slug', 'get', array( '203' ) ) && null === ca_run( 'byline', 'get', array( '201' ) ) && null === ca_run( 'archive', 'get', array( '201' ) ) && null === ca_run( 'slug', 'audit' ) && null === ca_run( 'placeholder', 'list' ) );
remove_filter( 'jpkcom_harden_trim_authors_paused', 'ca_true' );

ca_seed();
ca_refuses( 'create, switch off', 'placeholder', 'create', array(), array( 'display-name' => 'Team' ), 'byline_placeholders is off; enable it with: wp harden-trim set byline_placeholders true' );
ca_refuses( 'update, switch off', 'placeholder', 'update', array( '204' ), array( 'display-name' => 'Team' ), 'byline_placeholders is off; enable it with: wp harden-trim set byline_placeholders true' );
ca_refuses( 'byline set, switch off', 'byline', 'set', array( '201', '204' ), array(), 'byline_placeholders is off; enable it with: wp harden-trim set byline_placeholders true' );
ca_refuses( 'archive set, switch off', 'archive', 'set', array( '201', 'hidden' ), array(), 'author_archives is off; enable it with: wp harden-trim set author_archives restricted' );
ca_refuses( 'slug set, switch off', 'slug', 'set', array( '201', 'neue-url' ), array(), 'author_slugs is off; enable it with: wp harden-trim set author_slugs protected' );
ca_refuses( 'slug protect-all, switch off', 'slug', 'protect_all', array(), array( 'yes' => true ), 'author_slugs is off; enable it with: wp harden-trim set author_slugs protected' );

// ---------------------------------------------------------------- placeholder create.
ca_seed( CA_ON );
ca_refuses( 'create without a display name', 'placeholder', 'create', array(), array(), 'display name' );
ca_refuses( 'create, slug too short', 'placeholder', 'create', array(), array( 'display-name' => 'Team', 'slug' => 'ab' ), 'length' );
ca_refuses( 'create, slug is a login', 'placeholder', 'create', array(), array( 'display-name' => 'Team', 'slug' => 'ph-redaktion' ), 'login' );

$ca_before = array_keys( $GLOBALS['jht_users'] );
chk( 'create runs through', null === ca_run( 'placeholder', 'create', array(), array( 'display-name' => 'Team', 'slug' => 'das-team', 'bio' => 'Wir.', 'author-page' => true ) ) );
$ca_new = array_values( array_diff( array_keys( $GLOBALS['jht_users'] ), $ca_before ) )[0] ?? 0;
chk( 'create: a placeholder with name, slug, bio, marker and page flag', $ca_new > 0 && 'Team' === $GLOBALS['jht_users'][ $ca_new ]['display_name'] && 'das-team' === $GLOBALS['jht_users'][ $ca_new ]['user_nicename'] && 'Wir.' === $GLOBALS['jht_users'][ $ca_new ]['description'] && '1' === ( $GLOBALS['jht_usermeta'][ $ca_new ]['jpkcom_harden_trim_placeholder'] ?? null ) && '1' === ( $GLOBALS['jht_usermeta'][ $ca_new ]['wp_jpkcom_harden_trim_placeholder_page'] ?? null ) );
chk( 'create: success line names the ID', 1 === count( WP_CLI::of( 'success' ) ) && str_contains( WP_CLI::of( 'success' )[0], (string) $ca_new ) );

$ca_before = array_keys( $GLOBALS['jht_users'] );
ca_run( 'placeholder', 'create', array(), array( 'display-name' => 'Zufall' ) );
$ca_rand = array_values( array_diff( array_keys( $GLOBALS['jht_users'] ), $ca_before ) )[0] ?? 0;
chk( 'create without slug: a random one, no page flag', $ca_rand > 0 && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][ $ca_rand ]['user_nicename'] ) && ! isset( $GLOBALS['jht_usermeta'][ $ca_rand ]['wp_jpkcom_harden_trim_placeholder_page'] ) );

// Multisite: the page flag makes the placeholder a member of this site.
$GLOBALS['jht_state']['multisite']  = true;
$GLOBALS['jht_state']['blog_id']    = 3;
$GLOBALS['jht_added_to_blog']       = array();
$ca_before                          = array_keys( $GLOBALS['jht_users'] );
$GLOBALS['jht_nonmembers']          = array( 204 );
ca_run( 'placeholder', 'update', array( '204' ), array( 'author-page' => 'true' ) );
chk( 'update --author-page=true on multisite: flag set and the placeholder joins the site with an empty role', '1' === ( $GLOBALS['jht_usermeta'][204]['wp_3_jpkcom_harden_trim_placeholder_page'] ?? null ) && array( array( 3, 204, '' ) ) === $GLOBALS['jht_added_to_blog'] );
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_state']['blog_id']   = 1;

// ---------------------------------------------------------------- placeholder update.
ca_seed( CA_ON );
chk( 'update runs through', null === ca_run( 'placeholder', 'update', array( '204' ), array( 'display-name' => 'Redaktion neu', 'slug' => 'redaktion-neu', 'bio' => 'Neu.', 'author-page' => 'true' ) ) );
chk( 'update: every given field stored', 'Redaktion neu' === $GLOBALS['jht_users'][204]['display_name'] && 'redaktion-neu' === $GLOBALS['jht_users'][204]['user_nicename'] && 'Neu.' === $GLOBALS['jht_users'][204]['description'] && '1' === $GLOBALS['jht_usermeta'][204]['wp_jpkcom_harden_trim_placeholder_page'] );
ca_run( 'placeholder', 'update', array( '204' ), array( 'author-page' => 'false' ) );
chk( 'update --author-page=false clears the flag and keeps the rest', ! isset( $GLOBALS['jht_usermeta'][204]['wp_jpkcom_harden_trim_placeholder_page'] ) && 'Redaktion neu' === $GLOBALS['jht_users'][204]['display_name'] );
ca_refuses( 'update: an unknown user', 'placeholder', 'update', array( '999' ), array( 'display-name' => 'X' ), '999' );
ca_refuses( 'update: a real user, not a placeholder', 'placeholder', 'update', array( '201' ), array( 'display-name' => 'X' ), 'not a placeholder' );
ca_refuses( 'update: nothing to change', 'placeholder', 'update', array( '204' ), array(), 'Nothing to update' );
ca_refuses( 'update: bad boolean', 'placeholder', 'update', array( '204' ), array( 'author-page' => 'maybe' ), 'author-page' );
ca_refuses( 'update: slug rule', 'placeholder', 'update', array( '204' ), array( 'slug' => '12345' ), 'digits' );
ca_refuses( 'update: empty display name', 'placeholder', 'update', array( '204' ), array( 'display-name' => '  ' ), 'display name' );

// ---------------------------------------------------------------- placeholder delete.
ca_seed( CA_ON );
$GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] = '204';
ca_refuses( 'delete while mapped', 'placeholder', 'delete', array( '204' ), array( 'yes' => true ), 'still in use' );
chk( 'delete while mapped: the blog IDs are named', str_contains( (string) ( WP_CLI::of( 'error' )[0] ?? '' ), '1' ) );
ca_refuses( 'delete a real user', 'placeholder', 'delete', array( '201' ), array( 'yes' => true ), 'not a placeholder' );
ca_refuses( 'delete an unknown user', 'placeholder', 'delete', array( '999' ), array( 'yes' => true ), '999' );
unset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] );
$ca_before = ca_snap();
chk( 'delete without --yes asks and stops', 'confirm declined' === ca_run( 'placeholder', 'delete', array( '204' ) ) && 1 === count( WP_CLI::of( 'confirm' ) ) && ca_snap() === $ca_before );
chk( 'delete --yes runs through', null === ca_run( 'placeholder', 'delete', array( '204' ), array( 'yes' => true ) ) && ! isset( $GLOBALS['jht_users'][204] ) && 1 === count( WP_CLI::of( 'success' ) ) );

// ---------------------------------------------------------------- user resolution.
ca_seed( CA_ON );
chk( 'resolve by ID', null === ca_run( 'slug', 'get', array( '203' ) ) && str_contains( (string) ( WP_CLI::of( 'line' )[0] ?? '' ), 'carla' ) );
chk( 'resolve by login', null === ca_run( 'slug', 'get', array( 'carla' ) ) );
chk( 'resolve by e-mail', null === ca_run( 'slug', 'get', array( 'carla@example.test' ) ) );
jht_add_user( array( 'ID' => 300, 'user_login' => '999', 'user_nicename' => 'numlogin' ) );
jht_add_user( array( 'ID' => 301, 'user_login' => 'mail@login.test', 'user_nicename' => 'maillogin', 'user_email' => 'other@example.test' ) );
ca_refuses( 'a numeric argument is an ID only, never a login named like it', 'byline', 'set', array( '999', '204' ), array(), '999' );
chk( 'a login that is a number is not resolved by the number', ! isset( $GLOBALS['jht_usermeta'][300]['wp_jpkcom_harden_trim_byline'] ) );
chk( 'an e-mail-shaped login is resolved (e-mail first, then login)', null === ca_run( 'slug', 'get', array( 'mail@login.test' ) ) && str_contains( (string) ( WP_CLI::of( 'line' )[0] ?? '' ), 'maillogin' ) );
ca_refuses( 'an unknown user', 'slug', 'get', array( 'nobody' ), array(), 'nobody' );
ca_refuses( 'an unknown user ID on byline set', 'byline', 'set', array( '999', '204' ), array(), '999' );

// ---------------------------------------------------------------- byline.
ca_seed( CA_ON );
ca_run( 'byline', 'get', array( '201' ) );
chk( 'byline get: self by default', array( 'self' ) === WP_CLI::of( 'line' ) );
chk( 'byline set to a placeholder', null === ca_run( 'byline', 'set', array( 'anna', '204' ) ) && '204' === $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] && 1 === count( WP_CLI::of( 'success' ) ) );
ca_run( 'byline', 'get', array( '201' ) );
chk( 'byline get: the placeholder ID', array( '204' ) === WP_CLI::of( 'line' ) );
chk( 'byline set self clears it', null === ca_run( 'byline', 'set', array( '201', 'self' ) ) && ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_byline'] ) );
ca_refuses( 'byline set to a real user', 'byline', 'set', array( '201', '202' ), array(), 'not a placeholder' );
ca_refuses( 'byline set to junk', 'byline', 'set', array( '201', 'foo' ), array(), 'placeholder ID or "self"' );
ca_refuses( 'byline set for a placeholder', 'byline', 'set', array( '204', '204' ), array(), 'placeholder' );
$GLOBALS['jht_nonmembers'] = array( 202 );
ca_refuses( 'byline set for a user outside this site', 'byline', 'set', array( '202', '204' ), array(), 'not a member' );
$GLOBALS['jht_nonmembers'] = array();
$GLOBALS['jht_state']['multisite'] = true;
$GLOBALS['jht_nonmembers']         = array( 204 );
$GLOBALS['jht_added_to_blog']      = array();
ca_run( 'byline', 'set', array( '201', '204' ) );
chk( 'byline set on multisite adds the placeholder to the site', array( array( 1, 204, '' ) ) === $GLOBALS['jht_added_to_blog'] );
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_nonmembers']         = array();

// A stale mapping (placeholder gone) stays readable.
$GLOBALS['jht_usermeta'][202]['wp_jpkcom_harden_trim_byline'] = '777';
ca_run( 'byline', 'get', array( '202' ) );
chk( 'byline get: a stale mapping is flagged', 1 === count( WP_CLI::of( 'line' ) ) && str_contains( WP_CLI::of( 'line' )[0], '777' ) && str_contains( WP_CLI::of( 'line' )[0], 'stale' ) );

// ---------------------------------------------------------------- archive.
ca_seed( CA_ON );
ca_run( 'archive', 'get', array( '201' ) );
chk( 'archive get: role by default, with the effective answer', 1 === count( WP_CLI::of( 'line' ) ) && str_starts_with( WP_CLI::of( 'line' )[0], 'role' ) && str_contains( WP_CLI::of( 'line' )[0], 'hidden' ) );
chk( 'archive set public', null === ca_run( 'archive', 'set', array( 'anna', 'public' ) ) && 'public' === $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] );
ca_run( 'archive', 'get', array( '201' ) );
chk( 'archive get: public', str_starts_with( WP_CLI::of( 'line' )[0], 'public' ) && str_contains( WP_CLI::of( 'line' )[0], 'public' ) );
chk( 'archive set hidden', null === ca_run( 'archive', 'set', array( '201', 'hidden' ) ) && 'hidden' === $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] );
chk( 'archive set role deletes the override', null === ca_run( 'archive', 'set', array( '201', 'role' ) ) && ! isset( $GLOBALS['jht_usermeta'][201]['wp_jpkcom_harden_trim_author_archive'] ) );
ca_refuses( 'archive set, bad value', 'archive', 'set', array( '201', 'maybe' ), array(), 'role, public or hidden' );
ca_refuses( 'archive set for a placeholder', 'archive', 'set', array( '204', 'public' ), array(), 'placeholder' );
$GLOBALS['jht_nonmembers'] = array( 202 );
ca_refuses( 'archive set for a user outside this site', 'archive', 'set', array( '202', 'public' ), array(), 'not a member' );
$GLOBALS['jht_nonmembers'] = array();

// ---------------------------------------------------------------- slug get / set.
ca_seed( CA_ON );
ca_run( 'slug', 'get', array( '203' ) );
chk( 'slug get: slug and the revealing flag', 1 === count( WP_CLI::of( 'line' ) ) && str_contains( WP_CLI::of( 'line' )[0], 'carla' ) && str_contains( WP_CLI::of( 'line' )[0], 'reveals the login: yes' ) );
$GLOBALS['jht_users'][202]['user_nicename'] = 'zq7x';
ca_run( 'slug', 'get', array( '202' ) );
chk( 'slug get: not revealing', str_contains( WP_CLI::of( 'line' )[0], 'reveals the login: no' ) );

chk( 'slug set runs through', null === ca_run( 'slug', 'set', array( 'anna', 'schreiber-a' ) ) && 'schreiber-a' === $GLOBALS['jht_users'][201]['user_nicename'] && 1 === count( WP_CLI::of( 'success' ) ) );
chk( 'slug set to the current value is a no-op', null === ca_run( 'slug', 'set', array( '201', 'schreiber-a' ) ) && 1 === count( WP_CLI::of( 'success' ) ) );

$ca_rules = array(
	'format'    => 'Anna Mueller',
	'length'    => 'ab',
	'digits'    => '123456',
	'taken'     => 'zq7x',
	'login'     => 'bernd',
	'own_login' => 'der-anna-blog',
	'reserved'  => 'admin',
);
// The slug rules are applied exactly: the expected code comes from the rule function itself.
foreach ( $ca_rules as $ca_code => $ca_slug ) {
	$ca_actual = jpkcom_harden_trim_slug_violation( $ca_slug, get_userdata( 201 ) );
	chk( "rule fixture {$ca_code} really violates {$ca_code}", $ca_code === $ca_actual || ( 'reserved' === $ca_code && null !== $ca_actual ) );
	if ( null !== $ca_actual ) {
		ca_refuses( "slug set, rule {$ca_code}", 'slug', 'set', array( '201', $ca_slug ), array(), "({$ca_actual}): " . jpkcom_harden_trim_slug_rule_message( $ca_actual ) );
	}
}
// The English text is the specific one, never the genericised message.
ca_run( 'slug', 'set', array( '201', 'bernd' ) );
chk( 'slug set: the login rule keeps its specific text (R17 does not apply to the CLI)', str_contains( (string) ( WP_CLI::of( 'error' )[0] ?? '' ), 'must not be the login name of any user' ) );

ca_refuses( 'slug set: none of the three sources', 'slug', 'set', array( '201' ), array(), 'exactly one' );
ca_refuses( 'slug set: two sources', 'slug', 'set', array( '201', 'neue-url' ), array( 'random' => true ), 'exactly one' );
ca_refuses( 'slug set for a placeholder', 'slug', 'set', array( '204', 'neue-url' ), array(), 'placeholder update' );

ca_seed( CA_ON );
chk( 'slug set --random', null === ca_run( 'slug', 'set', array( '203' ), array( 'random' => true ) ) && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][203]['user_nicename'] ) );
$GLOBALS['jht_users'][202]['first_name'] = 'Berni';
$GLOBALS['jht_users'][202]['last_name']  = 'Brot';
chk( 'slug set --from-name', null === ca_run( 'slug', 'set', array( '202' ), array( 'from-name' => true ) ) && 'berni-brot' === $GLOBALS['jht_users'][202]['user_nicename'] );
ca_refuses( 'slug set --from-name without a usable name', 'slug', 'set', array( '201' ), array( 'from-name' => true ), 'name' );

// Multisite: slugs are network-wide.
ca_seed( CA_ON );
$GLOBALS['jht_state']['multisite'] = true;
ca_refuses( 'slug set on multisite, plugin not network-active (reason network)', 'slug', 'set', array( '201', 'neue-url' ), array(), 'network-active' );
ca_refuses( 'slug protect-all on multisite, plugin not network-active (reason network)', 'slug', 'protect_all', array(), array( 'yes' => true ), 'network-active' );
$GLOBALS['jht_network']['sitewide'] = array( 'jpkcom-harden-trim/jpkcom-harden-trim.php' );
jpkcom_harden_trim_author_slug_policy_reset();
chk( 'slug set on multisite, network-active: works', null === ca_run( 'slug', 'set', array( '201', 'neue-url' ) ) && 'neue-url' === $GLOBALS['jht_users'][201]['user_nicename'] );
$GLOBALS['jht_state']['multisite'] = false;

// A sub-site (plugin network-active, main site protected): slug set is refused, protect-all is not.
ca_seed( CA_ON );
$GLOBALS['jht_state']['multisite']  = true;
$GLOBALS['jht_network']['sitewide'] = array( 'jpkcom-harden-trim/jpkcom-harden-trim.php' );
jht_switch_site( 3 );
jpkcom_harden_trim_settings_reset_cache();
jpkcom_harden_trim_author_slug_policy_reset();
chk( 'sub-site fixture: reason main_site, main site protected', 'main_site' === jpkcom_harden_trim_author_slug_policy()['reason'] && 'protected' === jpkcom_harden_trim_author_slug_policy()['mode'] );
ca_refuses( 'slug set on a sub-site (reason main_site)', 'slug', 'set', array( '201', 'neue-url' ), array(), '--url of the main site' );
chk( 'slug set on a sub-site: says nothing was changed', str_contains( (string) ( WP_CLI::of( 'error' )[0] ?? '' ), 'nothing was changed' ) );
chk( 'slug protect-all still runs on a sub-site', null === ca_run( 'slug', 'protect_all', array(), array( 'yes' => true ) ) );
jht_switch_site( 1 );
$GLOBALS['jht_state']['multisite'] = false;
jpkcom_harden_trim_settings_reset_cache();
jpkcom_harden_trim_author_slug_policy_reset();

// ---------------------------------------------------------------- slug audit and protect-all.
ca_seed( CA_ON );
$GLOBALS['jht_users'][201]['user_nicename'] = 'anna';
$GLOBALS['jht_users'][202]['user_nicename'] = 'zq7x';
$GLOBALS['jht_users'][205]['user_nicename'] = 'wer-ist-sub';
$GLOBALS['jht_users'][204]['user_login']    = 'ph-redaktion';
$GLOBALS['jht_users'][204]['user_nicename'] = 'ph-redaktion';
chk( 'audit runs through', null === ca_run( 'slug', 'audit' ) );
$ca_items = WP_CLI::of( 'items' )[0] ?? array();
$ca_ids   = array_map( static fn( array $r ): int => (int) $r['id'], $ca_items['items'] ?? array() );
sort( $ca_ids );
chk( 'audit: the revealing users, the placeholder skipped', array( 201, 203, 205 ) === $ca_ids && array( 'id', 'user_login', 'user_nicename' ) === ( $ca_items['fields'] ?? null ) );
ca_run( 'slug', 'audit', array(), array( 'format' => 'csv' ) );
chk( 'audit: --format passed on', 'csv' === ( WP_CLI::of( 'items' )[0]['format'] ?? null ) );

$ca_before = ca_snap();
chk( 'protect-all without --yes asks and stops', 'confirm declined' === ca_run( 'slug', 'protect_all' ) && 1 === count( WP_CLI::of( 'confirm' ) ) && str_contains( WP_CLI::of( 'confirm' )[0], '3' ) && ca_snap() === $ca_before );
$GLOBALS['jht_get_users_args'] = array();
chk( 'protect-all --yes runs through', null === ca_run( 'slug', 'protect_all', array(), array( 'yes' => true ) ) );
chk( 'protect-all: exactly the revealing users got a random slug, placeholder untouched', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][201]['user_nicename'] ) && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][203]['user_nicename'] ) && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][205]['user_nicename'] ) && 'zq7x' === $GLOBALS['jht_users'][202]['user_nicename'] && 'ph-redaktion' === $GLOBALS['jht_users'][204]['user_nicename'] );
chk( 'protect-all: success line with the count', 1 === count( WP_CLI::of( 'success' ) ) && str_contains( WP_CLI::of( 'success' )[0], '3' ) );
chk( 'protect-all: nothing left to do, no confirm', null === ca_run( 'slug', 'protect_all' ) && array() === WP_CLI::of( 'confirm' ) && 1 === count( WP_CLI::of( 'success' ) ) );

// A user that cannot be changed: warning, then an error (exit code 1).
ca_seed( CA_ON );
add_filter( 'jpkcom_harden_trim_random_slug_candidate', static fn( string $slug ): string => 'carla' );
$ca_msg = ca_run( 'slug', 'protect_all', array(), array( 'yes' => true ) );
chk( 'protect-all with failures: warning, then an error', null !== $ca_msg && 1 === count( WP_CLI::of( 'error' ) ) && 1 === count( WP_CLI::of( 'warning' ) ) && array() === WP_CLI::of( 'success' ) );
$GLOBALS['jht_hooks'] = array();

// Paged user query.
ca_seed( CA_ON );
for ( $ca_i = 0; $ca_i < 450; $ca_i++ ) {
	jht_add_user( array( 'ID' => 1000 + $ca_i, 'user_login' => 'mass' . $ca_i, 'user_nicename' => 'mass' . $ca_i ) );
}
$GLOBALS['jht_get_users_args'] = array();
ca_run( 'slug', 'audit' );
$ca_paged = array_filter( $GLOBALS['jht_get_users_args'], static fn( array $a ): bool => isset( $a['number'] ) );
chk( 'audit: 450 revealing users, all listed', 454 === count( WP_CLI::of( 'items' )[0]['items'] ?? array() ) );
chk( 'audit: the user query is paged (200 per page, 3 pages)', 3 === count( $ca_paged ) && 200 === ( array_values( $ca_paged )[0]['number'] ?? null ) && 3 === ( array_values( $ca_paged )[2]['paged'] ?? null ) );
ca_run( 'slug', 'protect_all', array(), array( 'yes' => true ) );
chk( 'protect-all over 450 users: every one protected', 0 === jpkcom_harden_trim_count_revealing_slugs() );

// ---------------------------------------------------------------- kill switch (last: a constant stays defined).
ca_seed( CA_ON );
define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );
$ca_msg = 'JPKCOM_HARDEN_TRIM_DISABLE_ALL is set';
ca_refuses( 'create, kill switch', 'placeholder', 'create', array(), array( 'display-name' => 'Team' ), $ca_msg );
ca_refuses( 'update, kill switch', 'placeholder', 'update', array( '204' ), array( 'display-name' => 'Team' ), $ca_msg );
ca_refuses( 'byline set, kill switch', 'byline', 'set', array( '201', '204' ), array(), $ca_msg );
ca_refuses( 'archive set, kill switch', 'archive', 'set', array( '201', 'hidden' ), array(), $ca_msg );
ca_refuses( 'slug set, kill switch', 'slug', 'set', array( '201', 'neue-url' ), array(), $ca_msg );
ca_refuses( 'protect-all, kill switch', 'slug', 'protect_all', array(), array( 'yes' => true ), $ca_msg );
chk( 'reads work under the kill switch', null === ca_run( 'slug', 'get', array( '203' ) ) && null === ca_run( 'slug', 'audit' ) && null === ca_run( 'placeholder', 'list' ) && null === ca_run( 'byline', 'get', array( '201' ) ) && null === ca_run( 'archive', 'get', array( '201' ) ) );
chk( 'delete of an unused placeholder works under the kill switch (clean-up)', null === ca_run( 'placeholder', 'delete', array( '204' ), array( 'yes' => true ) ) );

summary();
