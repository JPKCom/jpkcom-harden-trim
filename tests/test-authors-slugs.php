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

foreach ( array( 'settings-schema', 'settings-store', 'status', 'authors', 'authors-slugs' ) as $sl_module ) {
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
		chk( 'kill switch on multisite: core, no reason, no switch', 'core' === ( $out['mode'] ?? null ) && array_key_exists( 'reason', (array) $out ) && null === $out['reason'] && array() === ( $out['switched'] ?? null ) );
	}
}

summary();
