<?php
/**
 * Tests for includes/authors-slugs.php: the slug rules, the random slug, the
 * slug from a name and the multisite policy resolver.
 *
 * The constant cases run in tests/fixture-authors-slugs-constant.php (a
 * constant cannot be undefined).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-cli.php';
require_once __DIR__ . '/stubs-users.php';

foreach ( array( 'settings-schema', 'settings-store', 'status', 'authors', 'authors-slugs', 'features-authors' ) as $sl_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $sl_module . '.php';
}

/**
 * Store settings of the current stub site and forget the cache.
 *
 * @param array<string, mixed> $settings Overrides.
 * @return void
 */
function sl_store( array $settings ): void {
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $settings ),
	);
	jpkcom_harden_trim_settings_reset_cache();
}

jht_reset_admin();
jht_reset_users();
$GLOBALS['wp_rewrite']  = new JhtRewrite();
$GLOBALS['jht_random_base'] = 'zufall';

$sl_me    = jht_add_user( array( 'user_login' => 'site-admin', 'user_nicename' => 'redaktion' ) );
$sl_other = jht_add_user( array( 'user_login' => 'JDoe', 'user_nicename' => 'maxi-mustermann' ) );
$sl_short = jht_add_user( array( 'user_login' => 'jo', 'user_nicename' => 'joanna' ) );
$me       = get_userdata( $sl_me );
$short    = get_userdata( $sl_short );

// One case per rule code.
chk( 'rule length: ab', 'length' === jpkcom_harden_trim_slug_violation( 'ab', $me ) );
chk( 'rule length: 51 characters', 'length' === jpkcom_harden_trim_slug_violation( str_repeat( 'a', 51 ), $me ) );
chk( 'rule length: 50 characters is fine', null === jpkcom_harden_trim_slug_violation( str_repeat( 'a', 50 ), $me ) );
chk( 'rule format: Max_M', 'format' === jpkcom_harden_trim_slug_violation( 'Max_M', $me ) );
chk( 'rule format: double hyphen', 'format' === jpkcom_harden_trim_slug_violation( 'max--m', $me ) );
chk( 'rule format: leading hyphen', 'format' === jpkcom_harden_trim_slug_violation( '-maxm', $me ) );
chk( 'rule format: empty', 'format' === jpkcom_harden_trim_slug_violation( '', $me ) );
chk( 'rule digits: 12345', 'digits' === jpkcom_harden_trim_slug_violation( '12345', $me ) );
chk( 'rule taken: another user nicename', 'taken' === jpkcom_harden_trim_slug_violation( 'maxi-mustermann', $me ) );
chk( 'rule taken: ignores the own nicename', null === jpkcom_harden_trim_slug_violation( 'redaktion', $me ) );
chk( 'rule taken: a new user (null) sees every nicename', 'taken' === jpkcom_harden_trim_slug_violation( 'redaktion', null ) );
chk( 'rule login: another user login jdoe', 'login' === jpkcom_harden_trim_slug_violation( 'jdoe', $me ) );
chk( 'rule login: stub lookup is case-insensitive (login JDoe, candidate jdoe)', $sl_other === username_exists( 'jdoe' ) && $sl_other === get_user_by( 'slug', 'MAXI-mustermann' )->ID );
$sl_dot = jht_add_user( array( 'user_login' => 'john.doe', 'user_nicename' => 'someone-else' ) );
chk( 'rule login: john.doe vs candidate john-doe', 'login' === jpkcom_harden_trim_slug_violation( 'john-doe', $me ) );
chk( 'rule login: no hyphen, no extra lookup needed', null === jpkcom_harden_trim_slug_violation( 'johndoe', $me ) );
chk( 'rule login: the own login too', 'login' === jpkcom_harden_trim_slug_violation( 'site-admin', $me ) );
chk( 'rule own_login: login as a hyphen-segment run', 'own_login' === jpkcom_harden_trim_slug_violation( 'the-site-admin-x', $me ) );
chk( 'rule own_login: not a whole segment is fine', null === jpkcom_harden_trim_slug_violation( 'the-site-administrator', $me ) );
chk( 'rule own_login: login jo (2 characters) rules nothing out', null === jpkcom_harden_trim_slug_violation( 'jo-hanna', $short ) );
chk( 'rule reserved: feed', 'reserved' === jpkcom_harden_trim_slug_violation( 'feed', $me ) );
chk( 'rule reserved: page, embed, admin, random, author', array( 'reserved' ) === array_values( array_unique( array_map( static fn( string $s ): ?string => jpkcom_harden_trim_slug_violation( $s, $me ), array( 'page', 'embed', 'admin', 'random', 'author' ) ) ) ) );
chk( 'rule reserved: zufall with random base zufall', 'reserved' === jpkcom_harden_trim_slug_violation( 'zufall', $me ) );
$GLOBALS['jht_random_base'] = 'wuerfel';
chk( 'rule reserved: follows the random base, zufall is then fine', null === jpkcom_harden_trim_slug_violation( 'zufall', $me ) && 'reserved' === jpkcom_harden_trim_slug_violation( 'wuerfel', $me ) );
$GLOBALS['wp_rewrite']->author_base = 'autor';
chk( 'rule reserved: the author base of the rewrite object', 'reserved' === jpkcom_harden_trim_slug_violation( 'autor', $me ) );
$GLOBALS['wp_rewrite']->author_base = 'author';
$GLOBALS['jht_random_base']         = 'zufall';
chk( 'a good slug passes', null === jpkcom_harden_trim_slug_violation( 'max-mustermann', $me ) );
chk( 'one indexed lookup: no user scan', 0 === (int) ( $GLOBALS['jht_get_users_calls'] ?? 0 ) && array() === $GLOBALS['jht_user_queries'] );

// Messages.
foreach ( array( 'format', 'length', 'digits', 'taken', 'login', 'own_login', 'reserved' ) as $code ) {
	chk( "message for $code is a non-empty string", '' !== jpkcom_harden_trim_slug_rule_message( $code ) );
}
chk( 'message for an unknown code is a string', is_string( jpkcom_harden_trim_slug_rule_message( 'nope' ) ) );

// Reveals the login.
$rv = static fn( string $login, string $nicename ): bool => jpkcom_harden_trim_slug_reveals_login( new JHT_User( 5, array( 'user_login' => $login, 'user_nicename' => $nicename ) ) );
chk( 'reveals: nicename equals the login', true === $rv( 'jane-doe', 'jane-doe' ) );
chk( 'reveals: login with dots sanitised by sanitize_title', true === $rv( 'Jane Doe', 'jane-doe' ) );
chk( 'reveals: login as a segment run', true === $rv( 'admin', 'the-admin-page' ) );
chk( 'reveals: not as a whole segment', false === $rv( 'admin', 'administrator' ) );
chk( 'reveals: short login (2) is no run', false === $rv( 'jo', 'jo-hanna' ) );
chk( 'reveals: random slug does not', false === $rv( 'site-admin', 'k3j9x0q1m2zp' ) );

// Random slug.
$ok = true;
for ( $i = 0; $i < 50; $i++ ) {
	$ok = $ok && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) jpkcom_harden_trim_random_slug() );
}
chk( 'random slug matches ^[a-z][a-z0-9]{11}$', $ok );
$draws = 0;
add_filter( 'jpkcom_harden_trim_random_slug_candidate', static function ( string $c ) use ( &$draws ): string {
	++$draws;
	return 'redaktion'; // Collides with a stored nicename.
} );
chk( 'every draw collides: null', null === jpkcom_harden_trim_random_slug() );
chk( 'every draw collides: exactly 5 draws', 5 === $draws );
$GLOBALS['jht_hooks'] = array();
$draws                = 0;
add_filter( 'jpkcom_harden_trim_random_slug_candidate', static function ( string $c ) use ( &$draws ): string {
	return ++$draws < 3 ? 'jdoe' : 'fresh00000ab'; // A login collides, then a nicename does not.
} );
chk( 'a login collision draws again, the third draw wins', 'fresh00000ab' === jpkcom_harden_trim_random_slug() && 3 === $draws );
$GLOBALS['jht_hooks'] = array();

// From name.
$nm = static fn( string $first, string $last, int $id = 7 ): ?string => jpkcom_harden_trim_slug_from_name( new JHT_User( $id, array( 'user_login' => 'site-admin', 'user_nicename' => 'redaktion', 'first_name' => $first, 'last_name' => $last ) ) );
chk( 'from name: Max Mustermann', 'max-mustermann' === $nm( 'Max', 'Mustermann' ) );
chk( 'from name: empty names → null', null === $nm( '', '' ) );
chk( 'from name: refused when it reveals the login', null === $nm( 'Site', 'Admin' ) );
chk( 'from name: Site Admin Team refused through own_login', null === $nm( 'Site Admin', 'Team' ) && 'own_login' === jpkcom_harden_trim_slug_violation( 'site-admin-team', $me ) );
chk( 'from name: refused when taken by someone else', null === $nm( 'Maxi', 'Mustermann' ) );
chk( 'from name: the own nicename is fine', 'redaktion' === $nm( 'Redaktion', '', $sl_me ) );

// Policy: single site.
$policy_reset = static function (): void {
	jpkcom_harden_trim_author_slug_policy_reset();
	jpkcom_harden_trim_settings_reset_cache();
};
sl_store( array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ) );
$policy_reset();
$GLOBALS['jht_switch_log'] = array();
$p = jpkcom_harden_trim_author_slug_policy();
chk( 'single site: the effective values, no reason', array( 'mode' => 'protected', 'self_service' => true, 'reason' => null ) === $p );
chk( 'single site: never switches', array() === $GLOBALS['jht_switch_log'] );

// Multisite.
$GLOBALS['jht_state']['multisite'] = true;
$GLOBALS['jht_state']['main_site'] = 1;
$GLOBALS['jht_state']['blog_id']   = 1;
$net_file                          = 'jpkcom-harden-trim/jpkcom-harden-trim.php';

// Not network-active.
$GLOBALS['jht_network'] = array( 'sitewide' => array(), 'sites' => array() );
$policy_reset();
$p = jpkcom_harden_trim_author_slug_policy();
chk( 'multisite, not network-active: core, reason network', 'core' === $p['mode'] && false === $p['self_service'] && 'network' === $p['reason'] );

// Network-active, main site protected, seen from sub-site 2.
$GLOBALS['jht_network']['sitewide'] = array( $net_file );
$main_options                       = array(
	jpkcom_harden_trim_option_name() => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_slugs' => 'protected', 'author_slug_self_service' => true ) ) ),
);
$sub_options                        = array(
	jpkcom_harden_trim_option_name() => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_slugs' => 'core' ) ) ),
);
$GLOBALS['jht_sites'][1]          = $main_options;
$GLOBALS['jht_options']           = $sub_options;
$GLOBALS['jht_state']['blog_id']  = 2;
$policy_reset();
$GLOBALS['jht_switch_log'] = array();
$p                         = jpkcom_harden_trim_author_slug_policy();
chk( 'sub-site: main site protected wins, reason main_site', 'protected' === $p['mode'] && true === $p['self_service'] && 'main_site' === $p['reason'] );
chk( 'sub-site: switched to the main site exactly once', array( 1 ) === $GLOBALS['jht_switch_log'] );
chk( 'sub-site: restored to blog 2, stack empty', 2 === get_current_blog_id() && array() === $GLOBALS['jht_blog_stack'] );
chk( 'sub-site: settings cache was reset after the restore (sub-site value read)', 'core' === jpkcom_harden_trim_settings()['author_slugs'] );
chk( 'sub-site: the result is memoised (no second switch)', $p === jpkcom_harden_trim_author_slug_policy() && array( 1 ) === $GLOBALS['jht_switch_log'] );

// On the main site: no switch, no reason.
$GLOBALS['jht_options']          = $main_options;
$GLOBALS['jht_state']['blog_id'] = 1;
$policy_reset();
$GLOBALS['jht_switch_log'] = array();
$p                         = jpkcom_harden_trim_author_slug_policy();
chk( 'main site: own values, no reason, no switch', 'protected' === $p['mode'] && null === $p['reason'] && array() === $GLOBALS['jht_switch_log'] );

// Kill switch on multisite is covered by the fixture (a constant). Filter-less status:
$GLOBALS['jht_options']          = $sub_options;
$GLOBALS['jht_state']['blog_id'] = 2;
$policy_reset();
$st  = jpkcom_harden_trim_status();
$row = array_column( $st['settings'], null, 'key' );
chk( 'status sub-site: author_slugs reason main_site, value of the main site', 'main_site' === $row['author_slugs']['reason'] && 'protected' === $row['author_slugs']['value'] && false === $row['author_slugs']['acts'] );
chk( 'status sub-site: self service reason main_site with the main value', 'main_site' === $row['author_slug_self_service']['reason'] && true === $row['author_slug_self_service']['value'] );
chk( 'status sub-site: source stays the sub-site own (default), not filter', 'default' === $row['author_slugs']['source'] && 'default' === $row['author_slug_self_service']['source'] );
chk( 'status sub-site: the stored own value stays reported', 'core' === $row['author_slugs']['stored'] );

add_filter( 'jpkcom_harden_trim_settings', $sl_filter = static fn( array $s ): array => array_merge( $s, array( 'author_slugs' => 'protected' ) ) );
$policy_reset();
$row = array_column( jpkcom_harden_trim_status()['settings'], null, 'key' );
chk( 'status sub-site: a real filter on the own value still reports source filter', 'filter' === $row['author_slugs']['source'] );
$GLOBALS['jht_hooks'] = array();

// The policy resolution leaves this site's cached settings alone (R14): a filter added late stays ignored.
$policy_reset();
jpkcom_harden_trim_settings();
jpkcom_harden_trim_author_slug_policy();
add_filter( 'jpkcom_harden_trim_settings', static fn( array $s ): array => array_merge( $s, array( 'author_slugs' => 'protected' ) ) );
chk( 'policy on a sub-site keeps the cached settings (late filter has no effect)', 'core' === jpkcom_harden_trim_settings()['author_slugs'] );
$GLOBALS['jht_hooks'] = array();
$policy_reset();

$GLOBALS['jht_network']['sitewide'] = array();
$policy_reset();
$row = array_column( jpkcom_harden_trim_status()['settings'], null, 'key' );
chk( 'status not network-active: reason network on both keys', 'network' === $row['author_slugs']['reason'] && 'network' === $row['author_slug_self_service']['reason'] );

// Self service 'unused' reads the policy mode, not this site's own key.
$GLOBALS['jht_network']['sitewide'] = array( $net_file );
$GLOBALS['jht_options']             = $main_options;
$GLOBALS['jht_state']['blog_id']    = 1;
$policy_reset();
$row = array_column( jpkcom_harden_trim_status()['settings'], null, 'key' );
chk( 'status main site protected + self service: acts', null === $row['author_slug_self_service']['reason'] );
$main_core = $main_options;
$main_core[ jpkcom_harden_trim_option_name() ]['settings']['author_slugs'] = 'core';
$GLOBALS['jht_options'] = $main_core;
$policy_reset();
$row = array_column( jpkcom_harden_trim_status()['settings'], null, 'key' );
chk( 'status main site core mode: self service unused', 'unused' === $row['author_slug_self_service']['reason'] );

// A save resets the settings cache and with it the policy memo.
$GLOBALS['jht_options']          = $main_core;
$GLOBALS['jht_state']['blog_id'] = 1;
$policy_reset();
chk( 'memo: main site core mode before the save', 'core' === jpkcom_harden_trim_author_slug_policy()['mode'] );
sl_store( array( 'author_slugs' => 'protected' ) );
chk( 'memo: a same-request save is seen by the next policy read', 'protected' === jpkcom_harden_trim_author_slug_policy()['mode'] );

// Constant and kill switch: separate processes.
foreach ( array( 'constant', 'killswitch' ) as $mode ) {
	$run = jht_run_fixture( __DIR__ . '/fixture-authors-slugs-constant.php', array( 'JHT_SLUG_MODE' => $mode ) );
	$out = json_decode( json: $run['out'], associative: true );
	chk( "fixture $mode ran (" . trim( string: $run['out'] ) . ')', 0 === $run['exit'] && is_array( $out ) );
	if ( 'constant' === $mode ) {
		chk( 'constant: wp-config value wins over the main site, no switch needed for both keys', 'protected' === ( $out['mode'] ?? null ) && false === ( $out['self_service'] ?? null ) && 'main_site' === ( $out['reason'] ?? null ) && array() === ( $out['switched'] ?? null ) );
		chk( 'constant: a constant for one key only: that key from wp-config, the other from the main site', true === ( $out['partial_self_service'] ?? null ) && 'protected' === ( $out['partial_mode'] ?? null ) );
	} else {
		chk( 'kill switch on a multisite sub-site: core, reason main_site (a sub-site never decides), no switch', 'core' === ( $out['mode'] ?? null ) && 'main_site' === ( $out['reason'] ?? null ) && array() === ( $out['switched'] ?? null ) );
	}
}

// ---------------------------------------------------------------------------
// Task 8: enforcement on every write path (protected mode only).
// ---------------------------------------------------------------------------

/**
 * Protected single-site setup with the write-path hooks registered.
 *
 * @param array<string,mixed> $extra Setting overrides.
 * @param string              $mode  Slug mode.
 * @return void
 */
function sl_enforce_setup( array $extra = array(), string $mode = 'protected' ): void {
	$GLOBALS['jht_hooks']                = array();
	$GLOBALS['jht_caps']                 = array();
	$GLOBALS['jht_user_id']              = 0;
	$GLOBALS['jht_state']['multisite']   = false;
	$GLOBALS['jht_state']['blog_id']     = 1;
	$GLOBALS['jht_state']['super_admins'] = array();
	$GLOBALS['jht_network']              = array( 'sitewide' => array(), 'sites' => array() );
	jht_reset_users();
	sl_store( array_merge( array( 'author_slugs' => $mode ), $extra ) );
	jpkcom_harden_trim_author_slug_policy_reset();
	jpkcom_harden_trim_register_authors_features( jpkcom_harden_trim_settings() );
}

$sl_names = array( 'wp_pre_insert_user_data' => 'jpkcom_harden_trim_enforce_slug_on_save', 'rest_request_before_callbacks' => 'jpkcom_harden_trim_rest_slug_guard', 'user_search_columns' => 'jpkcom_harden_trim_filter_user_search_columns' );

// Registration.
sl_enforce_setup();
foreach ( $sl_names as $hook => $callback ) {
	chk( "protected: $callback on $hook", false !== has_filter( $hook, $callback ) );
}
sl_enforce_setup( array(), 'core' );
chk( 'core mode: none of the three registered', array() === array_filter( array_map( static fn( string $h ) => has_filter( $h ), array_keys( $sl_names ) ) ) );
sl_enforce_setup();
$GLOBALS['jht_hooks'] = array();
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
jpkcom_harden_trim_register_authors_features( jpkcom_harden_trim_settings() );
chk( 'paused: none of the three registered', array() === array_filter( array_map( static fn( string $h ) => has_filter( $h ), array_keys( $sl_names ) ) ) );

$sl_pass = new stdClass();

// Harmless defaults on multisite: a request with every Authors key off reads no pause, never
// switches to the main site and adds no gate; the slug hooks are added and decide lazily.
$sl_pause_calls = 0;
$sl_ms_setup    = static function ( array $sub, array $main ) use ( &$sl_pause_calls, $net_file ): void {
	$GLOBALS['jht_hooks']                 = array();
	$GLOBALS['jht_caps']                  = array();
	$GLOBALS['jht_user_id']               = 0;
	$GLOBALS['jht_state']['multisite']    = true;
	$GLOBALS['jht_state']['main_site']    = 1;
	$GLOBALS['jht_state']['blog_id']      = 2;
	$GLOBALS['jht_state']['super_admins'] = array();
	jht_reset_users();
	$GLOBALS['jht_network']['sitewide']   = array( $net_file );
	$GLOBALS['jht_sites'][1]              = array( jpkcom_harden_trim_option_name() => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), $main ) ) );
	sl_store( $sub );
	jpkcom_harden_trim_author_slug_policy_reset();
	$sl_pause_calls = 0;
	add_filter( 'jpkcom_harden_trim_authors_paused', static function ( bool $p ) use ( &$sl_pause_calls ): bool {
		++$sl_pause_calls;
		return $p;
	} );
	$GLOBALS['jht_site_transient_reads'] = array();
	$GLOBALS['jht_switch_log']           = array();
	$GLOBALS['jht_blog_option_reads']    = array();
	jpkcom_harden_trim_register_authors_features( jpkcom_harden_trim_settings() );
};
$sl_ms_setup( array(), array( 'author_slugs' => 'protected' ) );
chk( 'multisite defaults: no pause check per request', 0 === $sl_pause_calls );
chk( 'multisite defaults: no site transient read per request', array() === $GLOBALS['jht_site_transient_reads'] );
chk( 'multisite defaults: no switch to the main site per request', array() === $GLOBALS['jht_switch_log'] );
chk( 'multisite defaults: no network scan', array() === $GLOBALS['jht_blog_option_reads'] );
chk( 'multisite defaults: no archive gate', false === has_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate' ) );
foreach ( $sl_names as $hook => $callback ) {
	chk( "multisite: $callback is added for the lazy policy", false !== has_filter( $hook, $callback ) );
}
$sl_lazy = wp_insert_user( array( 'user_login' => 'lazy-user', 'user_pass' => 'x' ) );
chk( 'multisite: the lazy hook enforces the main site\'s protected mode on a user write', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', get_userdata( $sl_lazy )->user_nicename ) && array( 1 ) === $GLOBALS['jht_switch_log'] );
add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true, 99 );
$sl_lazy = wp_insert_user( array( 'user_login' => 'paused-user', 'user_pass' => 'x' ) );
chk( 'multisite: the lazy hook does nothing while paused', 'paused-user' === get_userdata( $sl_lazy )->user_nicename );
// A sub-site user with edit_user on the own profile: protected mode answers 403 (super admins only), paused it passes.
$GLOBALS['jht_user_id'] = $sl_lazy;
$GLOBALS['jht_caps']    = array( 'edit_user' => true );
chk( 'multisite: the lazy REST guard does nothing while paused', $sl_pass === jpkcom_harden_trim_rest_slug_guard( $sl_pass, array(), new WP_REST_Request( 'POST', '/wp/v2/users/me', array(), array( 'slug' => 'other-name' ) ) ) );
$GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] = array();
$sl_err = jpkcom_harden_trim_rest_slug_guard( $sl_pass, array(), new WP_REST_Request( 'POST', '/wp/v2/users/me', array(), array( 'slug' => 'other-name' ) ) );
chk( 'multisite: the lazy REST guard acts on the main site\'s protected mode', $sl_err instanceof WP_Error && 'rest_cannot_edit_slug' === $sl_err->get_error_code() );
$GLOBALS['jht_user_id'] = 0;
$GLOBALS['jht_caps']    = array();
$sl_ms_setup( array(), array() );
$sl_lazy = wp_insert_user( array( 'user_login' => 'core-user', 'user_pass' => 'x' ) );
chk( 'multisite: main site in core mode, the lazy hook keeps core\'s slug', 'core-user' === get_userdata( $sl_lazy )->user_nicename );
// Item 4 (open items): a sub-site's OWN stored author_slugs=protected is a value the policy ignores
// on multisite (the main site decides), so it must not cost a pause read per request either.
$sl_ms_setup( array( 'author_slugs' => 'protected' ), array() );
chk( 'multisite, only the sub-site\'s own author_slugs protected: no pause check per request', 0 === $sl_pause_calls );
chk( 'multisite, only the sub-site\'s own author_slugs protected: no site transient read, no switch, no scan', array() === $GLOBALS['jht_site_transient_reads'] && array() === $GLOBALS['jht_switch_log'] && array() === $GLOBALS['jht_blog_option_reads'] );
chk( 'multisite, only the sub-site\'s own author_slugs protected: the slug hooks are still added (lazy), no gate', false !== has_filter( 'wp_pre_insert_user_data', 'jpkcom_harden_trim_enforce_slug_on_save' ) && false === has_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate' ) );
$sl_ms_setup( array( 'author_archives' => 'restricted' ), array() );
chk( 'multisite, a key of this site on: the pause is checked and the gate added', $sl_pause_calls > 0 && false !== has_action( 'template_redirect', 'jpkcom_harden_trim_author_archive_gate' ) );
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_state']['blog_id']   = 1;

// Single site, every key off: no pause check either.
sl_enforce_setup( array(), 'core' );
$sl_pause_calls = 0;
add_filter( 'jpkcom_harden_trim_authors_paused', static function ( bool $p ) use ( &$sl_pause_calls ): bool {
	++$sl_pause_calls;
	return $p;
} );
jpkcom_harden_trim_register_authors_features( jpkcom_harden_trim_settings() );
chk( 'single site defaults: no pause check', 0 === $sl_pause_calls );

// Save backstop.
sl_enforce_setup();
$ed   = jht_add_user( array( 'user_login' => 'site-admin', 'user_nicename' => 'redaktion', 'roles' => array( 'administrator' ) ) );
$old  = jht_add_user( array( 'user_login' => 'legacy', 'user_nicename' => 'legacy' ) );
$jd   = jht_add_user( array( 'user_login' => 'jdoe', 'user_nicename' => 'someone-else' ) );
wp_update_user( array( 'ID' => $ed, 'display_name' => 'Chief' ) );
chk( 'save: unchanged slug untouched', 'redaktion' === get_userdata( $ed )->user_nicename );
wp_update_user( array( 'ID' => $old, 'display_name' => 'Legacy' ) );
chk( 'save: a pre-existing login-like slug is not touched by an unchanged save', 'legacy' === get_userdata( $old )->user_nicename );
wp_update_user( array( 'ID' => $ed, 'user_nicename' => 'site-admin' ) );
chk( 'save: own login as new slug keeps the stored slug (WP-CLI shape)', 'redaktion' === get_userdata( $ed )->user_nicename );
wp_update_user( array( 'ID' => $ed, 'user_nicename' => 'jdoe' ) );
chk( 'save: another login keeps the stored slug', 'redaktion' === get_userdata( $ed )->user_nicename );
wp_update_user( array( 'ID' => $ed, 'user_nicename' => 'the-site-admin-x' ) );
chk( 'save: a slug containing the own login keeps the stored slug', 'redaktion' === get_userdata( $ed )->user_nicename );
wp_update_user( array( 'ID' => $ed, 'user_nicename' => 'chief-editor' ) );
chk( 'save: a rule-conform new slug is stored', 'chief-editor' === get_userdata( $ed )->user_nicename );
$res = jpkcom_harden_trim_enforce_slug_on_save( array( 'user_nicename' => 'site-admin', 'user_email' => 'a@b.test' ), true, $ed, array( 'user_login' => 'site-admin', 'user_nicename' => '' ) );
chk( 'save: empty raw slug on an update (core derives the login) restores the stored one', 'chief-editor' === $res['user_nicename'] && 'a@b.test' === $res['user_email'] );
chk( 'save: never returns empty data', array() !== jpkcom_harden_trim_enforce_slug_on_save( array( 'user_nicename' => 'x' ), true, $ed, array( 'user_nicename' => 'site-admin' ) ) );
chk( 'save: non-array data passes through', 'x' === jpkcom_harden_trim_enforce_slug_on_save( 'x', true, $ed, array() ) );

// A placeholder keeps its own path.
$ph = jht_add_user( array( 'user_login' => 'phuser', 'user_nicename' => 'redaktion-2' ) );
update_user_meta( $ph, 'jpkcom_harden_trim_placeholder', '1' );
wp_update_user( array( 'ID' => $ph, 'user_nicename' => 'phuser' ) );
chk( 'save: a placeholder is skipped (Task 10 owns it)', 'phuser' === get_userdata( $ph )->user_nicename );

// New users: without the hooks core shows the login as slug.
$GLOBALS['jht_hooks'] = array();
$bare = wp_insert_user( array( 'user_login' => 'plain-user', 'user_pass' => 'x' ) );
chk( 'baseline (no hooks): the core-derived nicename is the sanitised login', 'plain-user' === get_userdata( $bare )->user_nicename );
jpkcom_harden_trim_register_authors_features( jpkcom_harden_trim_settings() );
$new = wp_insert_user( array( 'user_login' => 'plain-user-2', 'user_pass' => 'x' ) );
chk( 'new user without a slug gets a random slug', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', get_userdata( $new )->user_nicename ) );
$new = wp_insert_user( array( 'user_login' => 'Mixed.Case', 'user_pass' => 'x' ) );
chk( 'new user: the sanitised-login nicename is replaced', 'mixed-case' !== get_userdata( $new )->user_nicename && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', get_userdata( $new )->user_nicename ) );
$new = wp_insert_user( array( 'user_login' => 'writer-one', 'user_pass' => 'x', 'user_nicename' => 'valid-author' ) );
chk( 'new user: an explicit valid slug is kept', 'valid-author' === get_userdata( $new )->user_nicename );
$new = wp_insert_user( array( 'user_login' => 'zed-person', 'user_pass' => 'x', 'user_nicename' => 'the-zed-person' ) );
chk( 'new user: an explicit slug containing the own login becomes random', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', get_userdata( $new )->user_nicename ) );
$new = wp_insert_user( array( 'user_login' => 'other-new', 'user_pass' => 'x', 'user_nicename' => 'jdoe' ) );
chk( 'new user: an explicit slug equal to another login becomes random', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', get_userdata( $new )->user_nicename ) );
$new = wp_insert_user( array( 'user_login' => 'taken-new', 'user_pass' => 'x', 'user_nicename' => 'chief-editor' ) );
chk( 'new user: an explicit slug that is taken becomes random (no -2 suffix)', 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', get_userdata( $new )->user_nicename ) );
add_filter( 'jpkcom_harden_trim_random_slug_candidate', static fn( string $c ): string => 'chief-editor' );
$new = wp_insert_user( array( 'user_login' => 'unlucky', 'user_pass' => 'x' ) );
chk( 'new user: random_slug() null keeps core\'s value', 'unlucky' === get_userdata( $new )->user_nicename );

// REST guard.
$sl_user = static function ( string $login, string $slug, string $role = 'subscriber' ): int {
	return jht_add_user( array( 'user_login' => $login, 'user_nicename' => $slug, 'roles' => array( $role ) ) );
};
$sl_rest = static fn( string $method, string $route, array $json = array(), array $query = array() ): WP_REST_Request => new WP_REST_Request( $method, $route, $query, $json );
$sl_pass = new stdClass();
$guard   = static fn( WP_REST_Request $r ) => jpkcom_harden_trim_rest_slug_guard( $sl_pass, array(), $r );
$sl_code = static fn( mixed $r ): string => $r instanceof WP_Error ? (string) $r->get_error_code() : 'pass';

// Single site, self-service on: a subscriber may edit the own profile (edit_user).
sl_enforce_setup( array( 'author_slug_self_service' => true ) );
$sub = $sl_user( 'sub-user', 'xyz-sub' );
$GLOBALS['jht_user_id'] = $sub;
$GLOBALS['jht_caps']    = array( 'edit_user' => true );
$err = $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'sub-user' ) ) );
chk( 'rest: self-update to the own login: 400 rest_invalid_param', 'rest_invalid_param' === $sl_code( $err ) && 400 === ( $err->get_error_data()['status'] ?? 0 ) );
chk( 'rest: the error carries the caller-visible message in params.slug and as message', jpkcom_harden_trim_slug_rule_message_for( 'login', $sub ) === ( $err->get_error_data()['params']['slug'] ?? '' ) && jpkcom_harden_trim_slug_rule_message_for( 'login', $sub ) === $err->get_error_message() );
$err = $guard( $sl_rest( 'PUT', '/wp/v2/users/' . $sub, array( 'slug' => 'the-sub-user-x' ) ) );
chk( 'rest: a slug containing the own login: 400 with the own_login message', 'rest_invalid_param' === $sl_code( $err ) && jpkcom_harden_trim_slug_rule_message_for( 'own_login', $sub ) === $err->get_error_message() );
chk( 'rest: a good slug passes (response unchanged)', $sl_pass === $guard( $sl_rest( 'PATCH', '/wp/v2/users/me', array( 'slug' => 'nice-author-name' ) ) ) );
chk( 'rest: /me resolves to the current user (own_login uses the current user)', 'rest_invalid_param' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'a-sub-user' ) ) ) ) );
chk( 'rest: route match is case-insensitive', 'rest_invalid_param' === $sl_code( $guard( $sl_rest( 'POST', '/WP/V2/Users/ME', array( 'slug' => 'sub-user' ) ) ) ) );
chk( 'rest: GET untouched', $sl_pass === $guard( $sl_rest( 'GET', '/wp/v2/users/me', array( 'slug' => 'sub-user' ) ) ) );
chk( 'rest: another route untouched', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/posts/5', array( 'slug' => 'sub-user' ) ) ) );
chk( 'rest: a sub-route untouched', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/me/application-passwords', array( 'slug' => 'sub-user' ) ) ) );
chk( 'rest: no slug param untouched', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'name' => 'x' ) ) ) );
$earlier = new WP_Error( 'x', 'early' );
chk( 'rest: an earlier WP_Error comes back unchanged', $earlier === jpkcom_harden_trim_rest_slug_guard( $earlier, array(), $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'sub-user' ) ) ) );
chk( 'rest: an unchanged slug is no change (no rule check)', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'xyz-sub' ) ) ) );

// R17: a login guess is indistinguishable from a public slug already in use for callers without list_users.
$gen = jpkcom_harden_trim_slug_rule_message_for( 'login', $sub );
jht_add_user( array( 'user_login' => 'pubguess', 'user_nicename' => 'pubguess-slug' ) );
jht_add_user( array( 'user_login' => 'loginguess', 'user_nicename' => 'someone-else-1' ) );
$e_login = $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'loginguess' ) ) );
$e_taken = $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'pubguess-slug' ) ) );
chk( 'R17: a subscriber guessing a login gets the generic message', $e_login instanceof WP_Error && 'This author URL is not available.' === $e_login->get_error_message() );
chk( 'R17: login guess and taken slug answer identically (message and params.slug)', $e_login instanceof WP_Error && $e_taken instanceof WP_Error && $e_login->get_error_message() === $e_taken->get_error_message() && $e_login->get_error_data() === $e_taken->get_error_data() );
chk( 'R17: the own login too (own_login) is generic', 'This author URL is not available.' === jpkcom_harden_trim_slug_rule_message_for( 'own_login', $sub ) );
chk( 'R17: other codes keep the specific message for a subscriber', jpkcom_harden_trim_slug_rule_message( 'format' ) === jpkcom_harden_trim_slug_rule_message_for( 'format', $sub ) && jpkcom_harden_trim_slug_rule_message( 'reserved' ) === jpkcom_harden_trim_slug_rule_message_for( 'reserved', $sub ) );
$GLOBALS['jht_caps'] = array( 'edit_user' => true, 'list_users' => true );
$e_admin = $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'loginguess' ) ) );
chk( 'R17: a caller with list_users still gets the specific login message', $e_admin instanceof WP_Error && jpkcom_harden_trim_slug_rule_message( 'login' ) === $e_admin->get_error_message() );
$GLOBALS['jht_caps'] = array( 'edit_user' => true );

// No login oracle before authorisation (core runs this filter before permission_callback).
$jd_login = jht_add_user( array( 'user_login' => 'admin', 'user_nicename' => 'redaktion-x', 'roles' => array( 'administrator' ) ) );
$victim   = $sl_user( 'victim', 'victim-slug' );
foreach ( array( 'anonymous (user 0)' => 0, 'subscriber without the caps' => $sub ) as $who => $uid ) {
	$GLOBALS['jht_user_id'] = $uid;
	$GLOBALS['jht_caps']    = array();
	foreach ( array( 'POST /users' => '/wp/v2/users', 'POST /users/<other>' => '/wp/v2/users/' . $victim, 'POST /users/me' => '/wp/v2/users/me', 'POST /users/<unknown>' => '/wp/v2/users/99999' ) as $label => $route ) {
		chk( "oracle: $who, $label, slug = an existing login: response unchanged", $sl_pass === $guard( $sl_rest( 'POST', $route, array( 'slug' => 'admin' ) ) ) );
	}
}
$GLOBALS['jht_user_id'] = $sub;
$GLOBALS['jht_caps']    = array( 'edit_user' => true );
chk( 'oracle: an id override to 0 returns the response unchanged', $sl_pass === $guard( new WP_REST_Request( 'POST', '/wp/v2/users/' . $sub, array(), array( 'slug' => 'admin', 'id' => '0' ) ) ) );
chk( 'oracle: an id override to an unknown user returns the response unchanged', $sl_pass === $guard( new WP_REST_Request( 'POST', '/wp/v2/users/' . $sub, array(), array( 'slug' => 'admin', 'id' => '99999' ) ) ) );
chk( 'oracle: a non-numeric id override returns the response unchanged', $sl_pass === $guard( new WP_REST_Request( 'POST', '/wp/v2/users/' . $sub, array(), array( 'slug' => 'admin', 'id' => 'x' ) ) ) );

// Create (single site: managing slugs of other users needs manage_options).
$GLOBALS['jht_user_id'] = $ed;
$GLOBALS['jht_caps']    = array( 'create_users' => true );
chk( 'rest create: create_users alone may not choose a slug: 403', 'rest_cannot_edit_slug' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users', array( 'slug' => 'fine-name', 'username' => 'newone' ) ) ) ) );
$GLOBALS['jht_caps'] = array( 'create_users' => true, 'manage_options' => true );
$err = $guard( $sl_rest( 'POST', '/wp/v2/users', array( 'slug' => 'admin', 'username' => 'newone' ) ) );
chk( 'rest create: a slug equal to a login: 400 rest_invalid_param', 'rest_invalid_param' === $sl_code( $err ) && 400 === ( $err->get_error_data()['status'] ?? 0 ) );
chk( 'rest create: a good slug passes', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users', array( 'slug' => 'fine-name', 'username' => 'newone' ) ) ) );
chk( 'rest create: the own-login rule uses the username of the new user', 'rest_invalid_param' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users', array( 'slug' => 'the-newone-x', 'username' => 'newone' ) ) ) ) );

// Self-service off.
sl_enforce_setup( array( 'author_slug_self_service' => false ) );
$sub = $sl_user( 'sub-user', 'xyz-sub' );
$oth = $sl_user( 'other-user', 'abc-other' );
$GLOBALS['jht_user_id'] = $sub;
$GLOBALS['jht_caps']    = array( 'edit_user' => true );
$err = $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'fine-name' ) ) );
chk( 'rest: subscriber, self-service off: 403 rest_cannot_edit_slug with the neutral text', 'rest_cannot_edit_slug' === $sl_code( $err ) && 'You are not allowed to change this author URL.' === $err->get_error_message() && 403 === ( $err->get_error_data()['status'] ?? 0 ) );
chk( 'rest: the numeric own route is a self-change too', 'rest_cannot_edit_slug' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/' . $sub, array( 'slug' => 'fine-name' ) ) ) ) );
chk( 'rest: an unchanged slug is fine with self-service off', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'xyz-sub' ) ) ) );
chk( 'rest: the id parameter overriding the route id still hits the self-change check', 'rest_cannot_edit_slug' === $sl_code( $guard( new WP_REST_Request( 'POST', '/wp/v2/users/' . $oth, array(), array( 'slug' => 'fine-name', 'id' => (string) $sub ) ) ) ) );
$GLOBALS['jht_user_id'] = $ed;
$GLOBALS['jht_caps']    = array( 'edit_user' => true );
chk( 'rest: another user\'s slug without manage_options: 403 rest_cannot_edit_slug', 'rest_cannot_edit_slug' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/' . $oth, array( 'slug' => 'fine-name' ) ) ) ) );
$GLOBALS['jht_caps'] = array( 'edit_user' => true, 'manage_options' => true );
chk( 'rest: another user\'s slug with manage_options is rule-checked only', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/' . $oth, array( 'slug' => 'fine-name' ) ) ) && 'rest_invalid_param' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/' . $oth, array( 'slug' => 'other-user' ) ) ) ) );
$GLOBALS['jht_user_id'] = $sub;
$GLOBALS['jht_caps']    = array( 'edit_user' => true, 'manage_options' => true );
chk( 'rest: manage_options may change the own slug with self-service off', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'fine-name' ) ) ) );
chk( 'rest: manage_options is still bound by the rules', 'rest_invalid_param' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'sub-user' ) ) ) ) );

// Placeholder target.
$php = $sl_user( 'ph-login', 'redaktion-3' );
update_user_meta( $php, 'jpkcom_harden_trim_placeholder', '1' );
chk( 'rest: a placeholder target is untouched by this guard', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/' . $php, array( 'slug' => 'ph-login' ) ) ) );

// Multisite (R15): super admins only, self-service is not offered.
sl_enforce_setup( array( 'author_slug_self_service' => true ) );
$GLOBALS['jht_state']['multisite']  = true;
$GLOBALS['jht_state']['main_site']  = 1;
$GLOBALS['jht_network']['sitewide'] = array( 'jpkcom-harden-trim/jpkcom-harden-trim.php' );
jpkcom_harden_trim_author_slug_policy_reset();
chk( 'multisite setup: the main-site policy has self-service on', true === jpkcom_harden_trim_author_slug_policy()['self_service'] );
$sub = $sl_user( 'sub-user', 'xyz-sub' );
$oth = $sl_user( 'other-user', 'abc-other' );
$GLOBALS['jht_user_id'] = $sub;
$GLOBALS['jht_caps']    = array( 'edit_user' => true );
chk( 'multisite: a subscriber with main-site self-service on: 403', 'rest_cannot_edit_slug' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'fine-name' ) ) ) ) );
$GLOBALS['jht_caps'] = array( 'edit_user' => true, 'manage_options' => true );
chk( 'multisite: a sub-site admin (manage_options) changing the own slug: 403', 'rest_cannot_edit_slug' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'fine-name' ) ) ) ) );
chk( 'multisite: a sub-site admin changing another user\'s slug: 403', 'rest_cannot_edit_slug' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/' . $oth, array( 'slug' => 'fine-name' ) ) ) ) );
$GLOBALS['jht_state']['super_admins'] = array( $sub );
chk( 'multisite: a super admin passes with a good slug', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'fine-name' ) ) ) );
chk( 'multisite: a super admin is still bound by the rules', 'rest_invalid_param' === $sl_code( $guard( $sl_rest( 'POST', '/wp/v2/users/me', array( 'slug' => 'sub-user' ) ) ) ) );
chk( 'multisite: a super admin changing another user\'s slug: rules apply', $sl_pass === $guard( $sl_rest( 'POST', '/wp/v2/users/' . $oth, array( 'slug' => 'fine-name' ) ) ) );

// Login search oracle: a process without WP_CLI (this suite loads the WP-CLI stubs).
$run = jht_run_fixture( __DIR__ . '/fixture-authors-search.php' );
$out = json_decode( json: $run['out'], associative: true );
chk( 'search fixture ran (' . trim( string: $run['out'] ) . ')', 0 === $run['exit'] && is_array( $out ) && false === ( $out['wp_cli'] ?? null ) );
chk( 'search: user_login replaced by ID without list_users', array( 'ID' ) === ( $out['plain'] ?? null ) );
chk( 'search: the other columns keep their order', array( 'ID', 'user_email' ) === ( $out['mixed'] ?? null ) );
chk( 'search: no duplicate ID', array( 'ID', 'user_email' ) === ( $out['dedupe'] ?? null ) );
chk( 'search: a list without user_login is unchanged', array( 'user_url' ) === ( $out['without'] ?? null ) );
chk( 'search: an empty list stays as it is (nothing to replace)', array() === ( $out['empty'] ?? null ) );
chk( 'search: REST search_columns=[user_login] without list_users becomes [ID]', array( 'ID' ) === ( $out['rest'] ?? null ) );
chk( 'search: unchanged with list_users', array( 'user_login' ) === ( $out['list_users'] ?? null ) );
chk( 'search: unchanged in core mode (the filter decides lazily by the policy)', array( 'user_login' ) === ( $out['core_mode'] ?? null ) );
chk( 'search: unchanged while paused', array( 'user_login' ) === ( $out['paused'] ?? null ) );

// WP-CLI is trusted: here (WP_CLI defined) the filter does nothing.
$GLOBALS['jht_caps'] = array();
chk( 'search: under WP-CLI user_login stays', defined( 'WP_CLI' ) && array( 'user_login' ) === jpkcom_harden_trim_filter_user_search_columns( array( 'user_login' ), 'x', null ) );

// XML-RPC (`wp.editProfile`): the only save that reaches wp_update_user() without a right check on
// the slug. Last, because the constant cannot be undefined again.
define( constant_name: 'XMLRPC_REQUEST', value: true );
$sl_xmlrpc = static function ( array $caps, array $extra = array(), string $slug = 'other-name', bool $super = false, bool $multisite = false ) use ( $net_file ): string {
	sl_enforce_setup( $extra );
	$id = jht_add_user( array( 'user_login' => 'xr-user', 'user_nicename' => 'random12slug', 'display_name' => 'XR', 'roles' => array( 'subscriber' ) ) );
	if ( $multisite ) {
		$GLOBALS['jht_state']['multisite'] = true;
		$GLOBALS['jht_state']['main_site'] = 1;
		$GLOBALS['jht_network']['sitewide'] = array( $net_file );
		$GLOBALS['jht_sites'][1]           = array( jpkcom_harden_trim_option_name() => array( 'schema' => 1, 'updated' => '', 'settings' => array_merge( jpkcom_harden_trim_defaults(), array( 'author_slugs' => 'protected' ), $extra ) ) );
		$GLOBALS['jht_state']['super_admins'] = $super ? array( $id ) : array();
		jpkcom_harden_trim_author_slug_policy_reset();
	}
	$GLOBALS['jht_user_id'] = $id;
	$GLOBALS['jht_caps']    = $caps;
	wp_update_user( array( 'ID' => $id, 'user_nicename' => $slug, 'display_name' => 'New name' ) );
	return get_userdata( $id )->user_nicename . '|' . get_userdata( $id )->display_name;
};
chk( 'xmlrpc: a user without the right keeps the slug, the rest of the profile is saved', 'random12slug|New name' === $sl_xmlrpc( array( 'edit_user' => true ) ) );
chk( 'xmlrpc: with self-service the user changes the slug', 'other-name|New name' === $sl_xmlrpc( array( 'edit_user' => true ), array( 'author_slug_self_service' => true ) ) );
chk( 'xmlrpc: an administrator changes the slug', 'other-name|New name' === $sl_xmlrpc( array( 'edit_user' => true, 'manage_options' => true ) ) );
chk( 'xmlrpc: a slug that breaks a rule is refused for an administrator too', 'random12slug|New name' === $sl_xmlrpc( array( 'edit_user' => true, 'manage_options' => true ), array(), 'xr-user' ) );
chk( 'xmlrpc, multisite: a site administrator keeps the slug', 'random12slug|New name' === $sl_xmlrpc( array( 'edit_user' => true, 'manage_options' => true ), array( 'author_slug_self_service' => true ), 'other-name', false, true ) );
chk( 'xmlrpc, multisite: a super admin changes the slug', 'other-name|New name' === $sl_xmlrpc( array( 'edit_user' => true ), array(), 'other-name', true, true ) );

summary();
