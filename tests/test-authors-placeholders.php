<?php
/**
 * Tests for includes/authors-placeholders.php: the placeholder accounts
 * (create, update, delete, mappings, list) and the always-on login guards.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-admin.php';
require_once __DIR__ . '/stubs-cli.php';
require_once __DIR__ . '/stubs-users.php';

// Any notice, warning or deprecation is a failure (checked at the end).
$pl_php_errors = array();
set_error_handler( static function ( int $no, string $str, string $file, int $line ) use ( &$pl_php_errors ): bool {
	if ( $no & ( E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_WARNING | E_USER_DEPRECATED ) ) {
		$pl_php_errors[] = "$str ($file:$line)";
	}
	return true;
} );

foreach ( array( 'settings-schema', 'settings-store', 'features', 'authors', 'authors-slugs', 'features-authors', 'authors-placeholders' ) as $pl_module ) {
	$pl_file = dirname( path: __DIR__ ) . '/includes/' . $pl_module . '.php';
	if ( is_file( $pl_file ) ) {
		require_once $pl_file;
	}
}

if ( ! function_exists( function: 'get_post' ) ) {
	/** Posts of the test: id => author. */
	function get_post( $id = null ) {
		$author = $GLOBALS['jht_posts'][ (int) $id ] ?? null;
		return null === $author ? null : (object) array( 'ID' => (int) $id, 'post_author' => (string) $author );
	}
}

if ( ! function_exists( function: 'wp_set_current_user' ) ) {
	/** Core's wp_set_current_user() in miniature: sets the global and fires set_current_user. */
	function wp_set_current_user( $id ) {
		$GLOBALS['current_user'] = (int) $id > 0 ? get_userdata( (int) $id ) : new WP_User( 0 );
		do_action( 'set_current_user' );
		return $GLOBALS['current_user'];
	}
}

/**
 * Fresh state: users, hooks, settings, a single site.
 *
 * @param array<string, mixed> $settings Overrides.
 * @return void
 */
function pl_setup( array $settings = array() ): void {
	jht_reset_wp();
	jht_reset_users();
	$GLOBALS['wp_rewrite']      = new JhtRewrite();
	$GLOBALS['jht_random_base'] = 'zufall';
	$GLOBALS['jht_caps']        = array();
	$GLOBALS['jht_posts']       = array();
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $settings ),
	);
	jpkcom_harden_trim_settings_reset_cache();
	if ( function_exists( function: 'jpkcom_harden_trim_author_slug_policy_reset' ) ) {
		jpkcom_harden_trim_author_slug_policy_reset();
	}
}

pl_setup();

chk( 'module loaded: create function exists', function_exists( function: 'jpkcom_harden_trim_create_placeholder' ) );
chk( 'module loaded: register function exists', function_exists( function: 'jpkcom_harden_trim_register_placeholder_guards' ) );

if ( ! function_exists( function: 'jpkcom_harden_trim_create_placeholder' ) ) {
	summary();
}

// ---------------------------------------------------------------- create.

$pl_real = jht_add_user( array( 'user_login' => 'JDoe', 'user_nicename' => 'maxi-mustermann', 'roles' => array( 'author' ) ) );
add_filter( 'wp_pre_insert_user_data', static function ( $data ) {
	$GLOBALS['jht_first_insert_pass'] = is_array( $data ) ? (string) ( $data['user_pass'] ?? '' ) : '';
	return $data;
}, 5, 1 );
$pl_id   = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Redaktion', 'slug' => 'redaktion-team', 'bio' => 'About us', 'author_page' => true ) );
$GLOBALS['jht_hooks']['wp_pre_insert_user_data'] = array();

chk( 'create: returns a user ID', is_int( $pl_id ) && $pl_id > 0 );
$pl_row = $GLOBALS['jht_users'][ $pl_id ] ?? array();
chk( 'create: marker meta is 1', '1' === ( $GLOBALS['jht_usermeta'][ $pl_id ]['jpkcom_harden_trim_placeholder'] ?? null ) && jpkcom_harden_trim_is_placeholder( (int) $pl_id ) );
chk( 'create: user_pass is the raw asterisk', '*' === ( $pl_row['user_pass'] ?? null ) );
chk( 'create: the asterisk was stored with $wpdb->update on the users table by ID', in_array( needle: array( 'wp_users', array( 'user_pass' => '*' ), array( 'ID' => $pl_id ) ), haystack: $GLOBALS['jht_wpdb_updates'], strict: true ) );
chk( 'create: the user cache was cleaned after the write', in_array( needle: $pl_id, haystack: $GLOBALS['jht_cleaned_users'], strict: true ) );
chk( 'create: empty e-mail address', '' === ( $pl_row['user_email'] ?? null ) );
chk( 'create: login matches ^jht-byline-[a-z0-9]{12}$', 1 === preg_match( '/^jht-byline-[a-z0-9]{12}$/', (string) ( $pl_row['user_login'] ?? '' ) ) );
chk( 'create: display name stored', 'Redaktion' === ( $pl_row['display_name'] ?? null ) );
chk( 'create: the given slug is the nicename', 'redaktion-team' === ( $pl_row['user_nicename'] ?? null ) );
chk( 'create: the slug passes the rules', null === jpkcom_harden_trim_slug_violation( (string) $pl_row['user_nicename'], get_userdata( $pl_id ) ) );
chk( 'create: role is empty (no caps), the account stays a member of the site', array() === ( $pl_row['roles'] ?? null ) && is_user_member_of_blog( $pl_id, 1 ) );
chk( 'create: bio stored as description', 'About us' === ( $pl_row['description'] ?? null ) );
chk( 'create: page flag set on this site', '1' === jpkcom_harden_trim_get_user_flag( $pl_id, 'jpkcom_harden_trim_placeholder_page' ) );
chk( 'create: a long random password (at least 32 characters) went into the insert, the asterisk came after', strlen( (string) ( $GLOBALS['jht_first_insert_pass'] ?? '' ) ) >= strlen( 'hashed:' ) + 32 );

$pl_id2 = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Team' ) );
chk( 'create without slug: a random slug is used', is_int( $pl_id2 ) && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][ $pl_id2 ]['user_nicename'] ) );
chk( 'create without author_page: no page flag', '' === jpkcom_harden_trim_get_user_flag( (int) $pl_id2, 'jpkcom_harden_trim_placeholder_page' ) );
chk( 'create: two accounts get two different logins', $GLOBALS['jht_users'][ $pl_id ]['user_login'] !== $GLOBALS['jht_users'][ $pl_id2 ]['user_login'] );

$pl_count = count( $GLOBALS['jht_users'] );
$pl_err   = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'X', 'slug' => 'jdoe' ) );
chk( 'create: a slug equal to a login is a WP_Error (jht_slug)', $pl_err instanceof WP_Error && 'jht_slug' === $pl_err->get_error_code() );
$pl_err = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'X', 'slug' => 'maxi-mustermann' ) );
chk( 'create: a slug of another user is a WP_Error', $pl_err instanceof WP_Error && 'jht_slug' === $pl_err->get_error_code() );
$pl_err = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'X', 'slug' => 'Not Valid' ) );
chk( 'create: an invalid slug is a WP_Error', $pl_err instanceof WP_Error && 'jht_slug' === $pl_err->get_error_code() );
$pl_err = jpkcom_harden_trim_create_placeholder( array( 'display_name' => '   ' ) );
chk( 'create: an empty display name is a WP_Error', $pl_err instanceof WP_Error && 'jht_display_name' === $pl_err->get_error_code() );
chk( 'create: no user was written by a refusal', count( $GLOBALS['jht_users'] ) === $pl_count );

add_filter( 'jpkcom_harden_trim_authors_paused', static fn(): bool => true );
$pl_err = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Paused' ) );
chk( 'create while paused: WP_Error jht_paused', $pl_err instanceof WP_Error && 'jht_paused' === $pl_err->get_error_code() );
chk( 'create while paused: nothing written', count( $GLOBALS['jht_users'] ) === $pl_count );
$GLOBALS['jht_hooks']['jpkcom_harden_trim_authors_paused'] = array();

// Protected slug mode: the wp_pre_insert_user_data backstop keeps the explicit slug.
pl_setup( array( 'author_slugs' => 'protected' ) );
add_filter( 'wp_pre_insert_user_data', 'jpkcom_harden_trim_enforce_slug_on_save', 10, 4 );
$pl_prot = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Protected', 'slug' => 'chefredaktion' ) );
chk( 'create in protected mode: the backstop keeps the validated explicit slug', is_int( $pl_prot ) && 'chefredaktion' === $GLOBALS['jht_users'][ $pl_prot ]['user_nicename'] );
$pl_prot2 = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Protected 2' ) );
chk( 'create in protected mode without slug: the random slug passed explicitly survives', is_int( $pl_prot2 ) && 1 === preg_match( '/^[a-z][a-z0-9]{11}$/', (string) $GLOBALS['jht_users'][ $pl_prot2 ]['user_nicename'] ) );

// ---------------------------------------------------------------- update.

pl_setup();
$pl_real = jht_add_user( array( 'user_login' => 'JDoe', 'user_nicename' => 'maxi-mustermann', 'roles' => array( 'author' ) ) );
$pl_id   = (int) jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Redaktion', 'slug' => 'redaktion-team', 'author_page' => true ) );

chk( 'update: returns true', true === jpkcom_harden_trim_update_placeholder( $pl_id, array( 'display_name' => 'Newsroom', 'bio' => 'New bio', 'author_page' => false ) ) );
chk( 'update: display name and bio changed', 'Newsroom' === $GLOBALS['jht_users'][ $pl_id ]['display_name'] && 'New bio' === $GLOBALS['jht_users'][ $pl_id ]['description'] );
chk( 'update: author_page false removes the flag', '' === jpkcom_harden_trim_get_user_flag( $pl_id, 'jpkcom_harden_trim_placeholder_page' ) );
chk( 'update: user_pass is still the asterisk and the e-mail empty', '*' === $GLOBALS['jht_users'][ $pl_id ]['user_pass'] && '' === $GLOBALS['jht_users'][ $pl_id ]['user_email'] );
chk( 'update: a new valid slug is stored', true === jpkcom_harden_trim_update_placeholder( $pl_id, array( 'slug' => 'newsroom' ) ) && 'newsroom' === $GLOBALS['jht_users'][ $pl_id ]['user_nicename'] );
$pl_err = jpkcom_harden_trim_update_placeholder( $pl_id, array( 'slug' => 'jdoe' ) );
chk( 'update: a slug equal to a login is refused, the stored slug stays', $pl_err instanceof WP_Error && 'jht_slug' === $pl_err->get_error_code() && 'newsroom' === $GLOBALS['jht_users'][ $pl_id ]['user_nicename'] );
chk( 'update: its own current slug is no violation', true === jpkcom_harden_trim_update_placeholder( $pl_id, array( 'slug' => 'newsroom' ) ) );
$pl_err = jpkcom_harden_trim_update_placeholder( $pl_real, array( 'display_name' => 'Hacked' ) );
chk( 'update: a non-placeholder is refused and untouched', $pl_err instanceof WP_Error && 'jht_not_placeholder' === $pl_err->get_error_code() && 'JDoe' === $GLOBALS['jht_users'][ $pl_real ]['display_name'] );
$pl_err = jpkcom_harden_trim_update_placeholder( 99999, array( 'display_name' => 'Nobody' ) );
chk( 'update: an unknown ID is refused', $pl_err instanceof WP_Error );
$pl_err = jpkcom_harden_trim_update_placeholder( $pl_id, array( 'display_name' => '' ) );
chk( 'update: an empty display name is refused', $pl_err instanceof WP_Error && 'jht_display_name' === $pl_err->get_error_code() );

// ---------------------------------------------------------------- mappings, list, delete.

update_user_option( $pl_real, 'jpkcom_harden_trim_byline', (string) $pl_id );
chk( 'mapped_sites (single site): the current site while a user maps to it', array( 1 ) === jpkcom_harden_trim_placeholder_mapped_sites( $pl_id ) );
chk( 'mapped_sites: another placeholder is not mapped', array() === jpkcom_harden_trim_placeholder_mapped_sites( $pl_real ) );
$pl_calls = count( $GLOBALS['jht_get_users_args'] );
jpkcom_harden_trim_placeholder_mapped_sites( $pl_id );
chk( 'mapped_sites (single site): one get_users query', 1 === count( $GLOBALS['jht_get_users_args'] ) - $pl_calls );
$pl_err = jpkcom_harden_trim_delete_placeholder( $pl_id );
chk( 'delete: refused while mapped (jht_mapped)', $pl_err instanceof WP_Error && 'jht_mapped' === $pl_err->get_error_code() && isset( $GLOBALS['jht_users'][ $pl_id ] ) );
$pl_err = jpkcom_harden_trim_delete_placeholder( $pl_real );
chk( 'delete: a non-placeholder is refused and kept', $pl_err instanceof WP_Error && 'jht_not_placeholder' === $pl_err->get_error_code() && isset( $GLOBALS['jht_users'][ $pl_real ] ) );
delete_user_option( $pl_real, 'jpkcom_harden_trim_byline' );
chk( 'delete (single site): true once unmapped, wp_delete_user ran, wpmu_delete_user did not', true === jpkcom_harden_trim_delete_placeholder( $pl_id ) && array( $pl_id ) === $GLOBALS['jht_deleted_users'] && array() === $GLOBALS['jht_wpmu_deleted'] );

// Multisite: three sites, mappings on 2 and 3.
pl_setup();
$GLOBALS['jht_state']['multisite'] = true;
$GLOBALS['jht_network']['sites']   = array( 1 => array(), 2 => array(), 3 => array() );
$pl_a  = jht_add_user( array( 'user_login' => 'anna', 'user_nicename' => 'anna-a' ) );
$pl_b  = jht_add_user( array( 'user_login' => 'ben', 'user_nicename' => 'ben-b' ) );
$pl_p  = (int) jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Network team', 'slug' => 'network-team' ) );
$GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_byline'] = (string) $pl_p;
$GLOBALS['jht_usermeta'][ $pl_b ]['wp_3_jpkcom_harden_trim_byline'] = (string) $pl_p;
$GLOBALS['jht_usermeta'][ $pl_b ]['wp_jpkcom_harden_trim_byline']   = '999';
$pl_calls = count( $GLOBALS['jht_get_users_args'] );
chk( 'mapped_sites (multisite): the blog IDs where a user maps to it', array( 2, 3 ) === jpkcom_harden_trim_placeholder_mapped_sites( $pl_p ) );
chk( 'mapped_sites (multisite): one get_users query per site', 3 === count( $GLOBALS['jht_get_users_args'] ) - $pl_calls );
$pl_err = jpkcom_harden_trim_delete_placeholder( $pl_p );
chk( 'delete (multisite): refused while mapped on any site', $pl_err instanceof WP_Error && 'jht_mapped' === $pl_err->get_error_code() );
unset( $GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_byline'], $GLOBALS['jht_usermeta'][ $pl_b ]['wp_3_jpkcom_harden_trim_byline'] );
chk( 'delete (multisite): calls wpmu_delete_user', true === jpkcom_harden_trim_delete_placeholder( $pl_p ) && array( $pl_p ) === $GLOBALS['jht_wpmu_deleted'] );

// placeholders(): the marker, network-wide on multisite.
pl_setup();
$pl_real = jht_add_user( array( 'user_login' => 'real', 'user_nicename' => 'real-person' ) );
$pl_p1   = (int) jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'One', 'slug' => 'one-team' ) );
$pl_p2   = (int) jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Two', 'slug' => 'two-team' ) );
$pl_list = jpkcom_harden_trim_placeholders();
chk( 'placeholders(): every marked user, as WP_User, no unmarked user', array( $pl_p1, $pl_p2 ) === array_map( static fn( WP_User $u ): int => (int) $u->ID, $pl_list ) );
$pl_ids = jpkcom_harden_trim_placeholder_ids();
chk( 'placeholder_ids(): the same IDs as ints from one query', array( $pl_p1, $pl_p2 ) === $pl_ids );
$GLOBALS['jht_state']['multisite'] = true;
jpkcom_harden_trim_placeholders();
$pl_last = end( $GLOBALS['jht_get_users_args'] );
chk( 'placeholders() on multisite: network-wide (blog_id 0)', 0 === ( $pl_last['blog_id'] ?? null ) );
$GLOBALS['jht_state']['multisite'] = false;

// can_manage.
$GLOBALS['jht_caps'] = array( 'manage_options' => true );
chk( 'can_manage (single site): manage_options', true === jpkcom_harden_trim_can_manage_placeholders() );
$GLOBALS['jht_caps'] = array( 'manage_network_users' => true );
chk( 'can_manage (single site): manage_network_users alone is not enough', false === jpkcom_harden_trim_can_manage_placeholders() );
$GLOBALS['jht_state']['multisite'] = true;
chk( 'can_manage (multisite): manage_network_users', true === jpkcom_harden_trim_can_manage_placeholders() );
$GLOBALS['jht_caps'] = array( 'manage_options' => true );
chk( 'can_manage (multisite): manage_options alone is not enough', false === jpkcom_harden_trim_can_manage_placeholders() );
$GLOBALS['jht_state']['multisite'] = false;
$GLOBALS['jht_caps']               = array();

// ---------------------------------------------------------------- guard registration.

pl_setup();
jpkcom_harden_trim_register_placeholder_guards();

$pl_table = array(
	array( 'authenticate', 'jpkcom_harden_trim_guard_authenticate', PHP_INT_MAX, 3 ),
	array( 'wp_authenticate_user', 'jpkcom_harden_trim_guard_authenticate_user', PHP_INT_MAX, 2 ),
	array( 'determine_current_user', 'jpkcom_harden_trim_guard_current_user', PHP_INT_MAX, 1 ),
	array( 'wp_is_application_passwords_available_for_user', 'jpkcom_harden_trim_guard_app_passwords', PHP_INT_MAX, 2 ),
	array( 'allow_password_reset', 'jpkcom_harden_trim_guard_password_reset', PHP_INT_MAX, 2 ),
	array( 'lostpassword_user_data', 'jpkcom_harden_trim_guard_lostpassword_user', PHP_INT_MAX, 2 ),
	// Core 7.2 passes six arguments (pluggable.php:1195); the user ID is the fourth.
	array( 'send_auth_cookies', 'jpkcom_harden_trim_guard_auth_cookies', PHP_INT_MAX, 6 ),
	array( 'map_meta_cap', 'jpkcom_harden_trim_guard_meta_cap', PHP_INT_MAX, 4 ),
	array( 'wp_pre_insert_user_data', 'jpkcom_harden_trim_guard_user_data', PHP_INT_MAX, 4 ),
	array( 'wp_dropdown_users_args', 'jpkcom_harden_trim_guard_dropdown', 10, 1 ),
	array( 'delete_user', 'jpkcom_harden_trim_guard_reassign', 1, 3 ),
	array( 'wp_insert_post_data', 'jpkcom_harden_trim_guard_post_author', PHP_INT_MAX, 4 ),
	array( 'deleted_user', 'jpkcom_harden_trim_cleanup_mappings', 10, 1 ),
	array( 'remove_user_from_blog', 'jpkcom_harden_trim_cleanup_mappings', 10, 2 ),
	array( 'remove_user_from_blog', 'jpkcom_harden_trim_guard_remove_reassign', 1, 3 ),
	array( 'wp_set_password', 'jpkcom_harden_trim_guard_set_password', PHP_INT_MAX, 3 ),
	array( 'set_current_user', 'jpkcom_harden_trim_guard_set_current_user', PHP_INT_MAX, 0 ),
	// WP_Application_Passwords stores through update_user_meta() (class-wp-application-passwords.php:464).
	// Four arguments: the guard compares the new list (the fourth) with the stored one.
	array( 'add_user_metadata', 'jpkcom_harden_trim_guard_app_password_meta', PHP_INT_MAX, 4 ),
	array( 'update_user_metadata', 'jpkcom_harden_trim_guard_app_password_meta', PHP_INT_MAX, 4 ),
);

foreach ( $pl_table as $pl_row_def ) {
	list( $pl_hook, $pl_cb, $pl_prio, $pl_argc ) = $pl_row_def;
	$pl_idx = array_search( needle: $pl_cb, haystack: $GLOBALS['jht_hooks'][ $pl_hook ][ $pl_prio ] ?? array(), strict: true );
	chk( "registered: {$pl_cb} on {$pl_hook} @{$pl_prio}", false !== $pl_idx && function_exists( function: $pl_cb ) );
	chk( "registered: {$pl_cb} accepts {$pl_argc} args", false !== $pl_idx && $pl_argc === ( $GLOBALS['jht_hook_argc'][ $pl_hook ][ $pl_prio ][ $pl_idx ] ?? null ) );
}

// ---------------------------------------------------------------- guard behaviour.

pl_setup();
jpkcom_harden_trim_register_placeholder_guards();
$pl_real = jht_add_user( array( 'user_login' => 'real', 'user_nicename' => 'real-person', 'roles' => array( 'editor' ) ) );
$pl_ph   = jht_add_user( array( 'user_login' => 'jht-byline-abcdefghijkl', 'user_nicename' => 'team', 'user_email' => '', 'user_pass' => '*', 'roles' => array() ) );
update_user_meta( $pl_ph, 'jpkcom_harden_trim_placeholder', '1' );
$pl_ph_user   = get_userdata( $pl_ph );
$pl_real_user = get_userdata( $pl_real );
$pl_core_text = '<strong>Error:</strong> The username <strong>%s</strong> is not registered on this site. If you are unsure of your username, try your email address instead.';

$pl_r = jpkcom_harden_trim_guard_authenticate( $pl_ph_user, 'jht-byline-abcdefghijkl', 'x' );
chk( 'authenticate: placeholder user becomes WP_Error invalid_username with core text', $pl_r instanceof WP_Error && 'invalid_username' === $pl_r->get_error_code() && sprintf( $pl_core_text, 'jht-byline-abcdefghijkl' ) === $pl_r->get_error_message() );
chk( 'authenticate: a normal user passes unchanged', $pl_real_user === jpkcom_harden_trim_guard_authenticate( $pl_real_user, 'real', 'x' ) );
$pl_null = null;
chk( 'authenticate: null and WP_Error pass unchanged', null === jpkcom_harden_trim_guard_authenticate( $pl_null, 'a', 'b' ) );
$pl_e = new WP_Error( 'incorrect_password', 'x' );
chk( 'authenticate: an earlier WP_Error is not replaced', $pl_e === jpkcom_harden_trim_guard_authenticate( $pl_e, 'a', 'b' ) );

$pl_r = jpkcom_harden_trim_guard_authenticate_user( $pl_ph_user, 'secret' );
chk( 'wp_authenticate_user: placeholder gets the same invalid_username error (no incorrect_password oracle)', $pl_r instanceof WP_Error && 'invalid_username' === $pl_r->get_error_code() );
chk( 'wp_authenticate_user: normal user passes unchanged', $pl_real_user === jpkcom_harden_trim_guard_authenticate_user( $pl_real_user, 'secret' ) );
chk( 'wp_authenticate_user: an earlier WP_Error passes unchanged', $pl_e === jpkcom_harden_trim_guard_authenticate_user( $pl_e, 'secret' ) );

chk( 'determine_current_user: placeholder ID becomes false', false === jpkcom_harden_trim_guard_current_user( $pl_ph ) );
chk( 'determine_current_user: normal ID unchanged', $pl_real === jpkcom_harden_trim_guard_current_user( $pl_real ) );
$GLOBALS['jht_meta_reads'] = 0;
chk( 'determine_current_user: false and 0 return unchanged without any meta read (anonymous visitors cost nothing)', false === jpkcom_harden_trim_guard_current_user( false ) && 0 === jpkcom_harden_trim_guard_current_user( 0 ) && 0 === $GLOBALS['jht_meta_reads'] );
$GLOBALS['jht_meta_reads'] = 0;
jpkcom_harden_trim_guard_current_user( $pl_real );
chk( 'determine_current_user: a logged-in user costs exactly one meta read', 1 === $GLOBALS['jht_meta_reads'] );

chk( 'app passwords: placeholder false', false === jpkcom_harden_trim_guard_app_passwords( true, $pl_ph_user ) );
chk( 'app passwords: normal user keeps the incoming value', true === jpkcom_harden_trim_guard_app_passwords( true, $pl_real_user ) && false === jpkcom_harden_trim_guard_app_passwords( false, $pl_real_user ) );
// WP-CLI `user application-password create` skips the availability check and stores the meta directly.
$pl_pw = static fn( string $uuid ): array => array( 'uuid' => $uuid, 'app_id' => '', 'name' => 'App ' . $uuid, 'password' => 'hash-' . $uuid, 'created' => 1, 'last_used' => null, 'last_ip' => null );
chk( 'app password meta: storing a first _application_passwords list for a placeholder is refused (false short-circuits the write)', false === jpkcom_harden_trim_guard_app_password_meta( null, $pl_ph, '_application_passwords', array( $pl_pw( 'u1' ) ) ) );
chk( 'app password meta: a normal user is unchanged (null lets core write)', null === jpkcom_harden_trim_guard_app_password_meta( null, $pl_real, '_application_passwords', array( $pl_pw( 'u1' ) ) ) );
chk( 'app password meta: another key of a placeholder is unchanged', null === jpkcom_harden_trim_guard_app_password_meta( null, $pl_ph, 'description', 'x' ) );
chk( 'app password meta: an earlier short-circuit of another key is kept', true === jpkcom_harden_trim_guard_app_password_meta( true, $pl_ph, 'nickname', 'x' ) );
chk( 'app password meta: a numeric-string object ID counts', false === jpkcom_harden_trim_guard_app_password_meta( null, (string) $pl_ph, '_application_passwords', array( $pl_pw( 'u1' ) ) ) );

/**
 * update_user_meta() the way core's update_metadata() runs (meta.php:196-300):
 * the update short-circuit, then add_metadata() (with its own short-circuit)
 * when no row exists yet, else the row is replaced. Returns what core returns.
 *
 * @param int    $user_id User ID.
 * @param string $key     Meta key.
 * @param mixed  $value   New value (already unslashed, as the filters see it).
 * @return mixed
 */
function pl_core_update_meta( int $user_id, string $key, mixed $value ): mixed {
	$check = apply_filters( 'update_user_metadata', null, $user_id, $key, $value, '' );
	if ( null !== $check ) {
		return (bool) $check;
	}
	if ( ! array_key_exists( key: $key, array: $GLOBALS['jht_usermeta'][ $user_id ] ?? array() ) ) {
		$check = apply_filters( 'add_user_metadata', null, $user_id, $key, $value, false );
		if ( null !== $check ) {
			return $check;
		}
		$GLOBALS['jht_usermeta'][ $user_id ][ $key ] = $value;
		return 1;
	}
	if ( $GLOBALS['jht_usermeta'][ $user_id ][ $key ] === $value ) {
		return false;
	}
	$GLOBALS['jht_usermeta'][ $user_id ][ $key ] = $value;
	return true;
}

/**
 * WP_Application_Passwords::delete_application_password() (class-wp-application-passwords.php:380).
 *
 * @param int    $user_id User ID.
 * @param string $uuid    Password UUID.
 * @return true|WP_Error
 */
function pl_core_delete_app_password( int $user_id, string $uuid ): bool|WP_Error {
	$passwords = (array) ( $GLOBALS['jht_usermeta'][ $user_id ]['_application_passwords'] ?? array() );
	foreach ( $passwords as $i => $item ) {
		if ( $item['uuid'] === $uuid ) {
			unset( $passwords[ $i ] );
			return pl_core_update_meta( $user_id, '_application_passwords', $passwords ) ? true : new WP_Error( 'db_error', 'Could not delete application password.' );
		}
	}
	return new WP_Error( 'application_password_not_found', 'x' );
}

// Core's own write path (class-wp-application-passwords.php:116, :386, :421, :464) for a
// placeholder that already holds passwords, e.g. created by WP-CLI before the guard existed.
$GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] = array( $pl_pw( 'u1' ), $pl_pw( 'u2' ) );
chk( 'app password meta: deleting one existing password of a placeholder works (core: true, not db_error)', true === pl_core_delete_app_password( $pl_ph, 'u1' ) && array( 'u2' ) === array_values( array_column( $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'], 'uuid' ) ) );
$GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] = array( $pl_pw( 'u1' ), $pl_pw( 'u2' ) );
chk( 'app password meta: deleting all passwords of a placeholder works (empty list stored)', true === pl_core_update_meta( $pl_ph, '_application_passwords', array() ) && array() === $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] );
$GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] = array( $pl_pw( 'u1' ) );
$pl_used                = $pl_pw( 'u1' );
$pl_used['last_used']   = 2;
$pl_used['last_ip']     = '127.0.0.1';
chk( 'app password meta: an equal-length update of the same password (usage record, rename) passes', true === pl_core_update_meta( $pl_ph, '_application_passwords', array( $pl_used ) ) );
$GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] = array( $pl_pw( 'u1' ) );
chk( 'app password meta: adding a second password to a placeholder that holds one is refused, the stored list unchanged', false === pl_core_update_meta( $pl_ph, '_application_passwords', array( $pl_pw( 'u1' ), $pl_pw( 'u3' ) ) ) && array( 'u1' ) === array_column( $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'], 'uuid' ) );
chk( 'app password meta: swapping a stored password for a new one (equal length, new uuid) is refused', false === pl_core_update_meta( $pl_ph, '_application_passwords', array( $pl_pw( 'u9' ) ) ) && array( 'u1' ) === array_column( $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'], 'uuid' ) );
$pl_swap             = $pl_pw( 'u1' );
$pl_swap['password'] = 'hash-of-a-new-secret';
chk( 'app password meta: replacing the hash of a stored password (same uuid) is refused', false === pl_core_update_meta( $pl_ph, '_application_passwords', array( $pl_swap ) ) && 'hash-u1' === $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'][0]['password'] );
chk( 'app password meta: a non-list value for a placeholder is refused (fail closed)', false === pl_core_update_meta( $pl_ph, '_application_passwords', 'garbage' ) );
unset( $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] );
chk( 'app password meta: a first password for a placeholder without one is refused (update falls through to add_)', false === pl_core_update_meta( $pl_ph, '_application_passwords', array( $pl_pw( 'u1' ) ) ) && ! isset( $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] ) );
$GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'] = array( $pl_pw( 'u1' ), $pl_pw( 'u2' ) );
chk( 'app password meta: add_ of a non-empty list on a placeholder is refused even while it holds more (a second row adds)', false === apply_filters( 'add_user_metadata', null, $pl_ph, '_application_passwords', array( $pl_pw( 'u1' ) ), false ) );
chk( 'app password meta: add_ of an empty list adds nothing and passes', null === apply_filters( 'add_user_metadata', null, $pl_ph, '_application_passwords', array(), false ) );
chk( 'app password meta: a normal user may add through core\'s path', 1 === pl_core_update_meta( $pl_real, '_application_passwords', array( $pl_pw( 'r1' ) ) ) && true === pl_core_update_meta( $pl_real, '_application_passwords', array( $pl_pw( 'r1' ), $pl_pw( 'r2' ) ) ) );
unset( $GLOBALS['jht_usermeta'][ $pl_ph ]['_application_passwords'], $GLOBALS['jht_usermeta'][ $pl_real ]['_application_passwords'] );

chk( 'allow_password_reset: placeholder false', false === jpkcom_harden_trim_guard_password_reset( true, $pl_ph ) );
chk( 'allow_password_reset: normal user keeps the incoming value (also a WP_Error)', true === jpkcom_harden_trim_guard_password_reset( true, $pl_real ) && $pl_e === jpkcom_harden_trim_guard_password_reset( $pl_e, $pl_real ) );

$pl_errors = new WP_Error();
chk( 'lostpassword_user_data: placeholder becomes false (core answers the generic invalidcombo)', false === jpkcom_harden_trim_guard_lostpassword_user( $pl_ph_user, $pl_errors ) );
chk( 'lostpassword_user_data: normal user and false pass unchanged', $pl_real_user === jpkcom_harden_trim_guard_lostpassword_user( $pl_real_user, $pl_errors ) && false === jpkcom_harden_trim_guard_lostpassword_user( false, $pl_errors ) );

chk( 'send_auth_cookies: placeholder false', false === jpkcom_harden_trim_guard_auth_cookies( true, 1, 2, $pl_ph, 'auth', 'tok' ) );
chk( 'send_auth_cookies: normal user and the clearing call (user 0) keep true', true === jpkcom_harden_trim_guard_auth_cookies( true, 1, 2, $pl_real, 'auth', 'tok' ) && true === jpkcom_harden_trim_guard_auth_cookies( true, 0, 0, 0, '', '' ) );

foreach ( array( 'switch_to_user', 'edit_user', 'promote_user' ) as $pl_cap ) {
	chk( "map_meta_cap: {$pl_cap} on a placeholder adds do_not_allow", array( 'edit_users', 'do_not_allow' ) === jpkcom_harden_trim_guard_meta_cap( array( 'edit_users' ), $pl_cap, $pl_real, array( $pl_ph ) ) );
	chk( "map_meta_cap: {$pl_cap} on a normal user is untouched", array( 'edit_users' ) === jpkcom_harden_trim_guard_meta_cap( array( 'edit_users' ), $pl_cap, $pl_real, array( $pl_real ) ) );
}
chk( 'map_meta_cap: delete_user stays allowed for a placeholder', array( 'delete_users' ) === jpkcom_harden_trim_guard_meta_cap( array( 'delete_users' ), 'delete_user', $pl_real, array( $pl_ph ) ) );
chk( 'map_meta_cap: another capability is untouched and costs no meta read', 0 === ( static function () use ( $pl_ph ): int {
	$GLOBALS['jht_meta_reads'] = 0;
	jpkcom_harden_trim_guard_meta_cap( array( 'read' ), 'read', 1, array( $pl_ph ) );
	return $GLOBALS['jht_meta_reads'];
} )() );
chk( 'map_meta_cap: a missing target argument is harmless', array( 'edit_users' ) === jpkcom_harden_trim_guard_meta_cap( array( 'edit_users' ), 'edit_user', $pl_real, array() ) );

$pl_data = array( 'user_pass' => 'hashed', 'user_email' => 'a@example.test', 'user_nicename' => 'team' );
$pl_out  = jpkcom_harden_trim_guard_user_data( $pl_data, true, $pl_ph, array() );
chk( 'wp_pre_insert_user_data: an update of a placeholder gets user_pass * and an empty e-mail', '*' === $pl_out['user_pass'] && '' === $pl_out['user_email'] && 'team' === $pl_out['user_nicename'] );
chk( 'wp_pre_insert_user_data: an update of a normal user is untouched', $pl_data === jpkcom_harden_trim_guard_user_data( $pl_data, true, $pl_real, array() ) );
chk( 'wp_pre_insert_user_data: a create is untouched (the marker does not exist yet)', $pl_data === jpkcom_harden_trim_guard_user_data( $pl_data, false, null, array() ) );
chk( 'wp_pre_insert_user_data: a non-array passes unchanged', null === jpkcom_harden_trim_guard_user_data( null, true, $pl_ph, array() ) );
wp_update_user( array( 'ID' => $pl_ph, 'user_pass' => 'newpass', 'user_email' => 'x@example.test' ) );
chk( 'wp_update_user end to end: the stored row keeps * and no e-mail', '*' === $GLOBALS['jht_users'][ $pl_ph ]['user_pass'] && '' === $GLOBALS['jht_users'][ $pl_ph ]['user_email'] );

$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'role' => 'author' ), array() );
chk( 'wp_dropdown_users_args: placeholder IDs added to exclude, other args kept', array( $pl_ph ) === $pl_args['exclude'] && 'author' === $pl_args['role'] );
$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'exclude' => array( 7 ) ), array() );
chk( 'wp_dropdown_users_args: an existing exclude array is merged', array( 7, $pl_ph ) === $pl_args['exclude'] );
$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'exclude' => '7,8' ), array() );
chk( 'wp_dropdown_users_args: an existing exclude string is merged', array( 7, 8, $pl_ph ) === $pl_args['exclude'] );

$pl_die = null;
try {
	jpkcom_harden_trim_guard_reassign( $pl_real, $pl_ph, $pl_real_user );
} catch ( JhtDie $e ) {
	$pl_die = $e->status ?? $e->getCode();
}
chk( 'delete_user: a placeholder as reassign target stops with wp_die 403', 403 === $pl_die );
chk( 'delete_user: no reassign (null) and a normal target pass', null === jpkcom_harden_trim_guard_reassign( $pl_real, null, $pl_real_user ) && null === jpkcom_harden_trim_guard_reassign( $pl_ph, $pl_real, $pl_ph_user ) );

$GLOBALS['jht_posts'] = array( 50 => $pl_real );
$GLOBALS['jht_user_id'] = $pl_real;
$pl_post = jpkcom_harden_trim_guard_post_author( array( 'post_author' => $pl_ph, 'post_title' => 't' ), array( 'ID' => 50 ), array(), true );
chk( 'wp_insert_post_data: an update naming a placeholder keeps the stored author', $pl_real === (int) $pl_post['post_author'] && 't' === $pl_post['post_title'] );
$pl_post = jpkcom_harden_trim_guard_post_author( array( 'post_author' => $pl_ph ), array(), array(), false );
chk( 'wp_insert_post_data: a new post naming a placeholder gets the current user', $pl_real === (int) $pl_post['post_author'] );
$pl_post = jpkcom_harden_trim_guard_post_author( array( 'post_author' => (string) $pl_real ), array( 'ID' => 50 ), array(), true );
chk( 'wp_insert_post_data: a normal author is untouched', $pl_real === (int) $pl_post['post_author'] );
chk( 'wp_insert_post_data: data without post_author is untouched', array( 'post_title' => 'x' ) === jpkcom_harden_trim_guard_post_author( array( 'post_title' => 'x' ), array(), array(), false ) );
$GLOBALS['jht_user_id'] = 0;

// Multisite reassignment: remove_user_from_blog( $user_id, $blog_id, $reassign ) (ms-functions.php:258).
$pl_die = null;
try {
	jpkcom_harden_trim_guard_remove_reassign( $pl_real, 2, $pl_ph );
} catch ( JhtDie $e ) {
	$pl_die = $e->status;
}
chk( 'remove_user_from_blog: a placeholder as reassign target stops with wp_die 403', 403 === $pl_die );
chk( 'remove_user_from_blog: no reassign (null, 0) and a normal target pass', null === jpkcom_harden_trim_guard_remove_reassign( $pl_real, 2, null ) && null === jpkcom_harden_trim_guard_remove_reassign( $pl_real, 2, 0 ) && null === jpkcom_harden_trim_guard_remove_reassign( $pl_ph, 2, $pl_real ) );

// The multisite reassign dropdown passes include (ms.php:929-935); exclude is ignored then.
$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'include' => array( 5, $pl_ph, 9 ) ) );
chk( 'wp_dropdown_users_args: placeholders are removed from a non-empty include', array( 5, 9 ) === array_values( $pl_args['include'] ) );
$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'include' => '5, ' . $pl_ph . ',9' ) );
chk( 'wp_dropdown_users_args: a comma-separated string include keeps every ID but the placeholders', array( 5, 9 ) === array_values( $pl_args['include'] ) );
$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'include' => array( $pl_ph ) ) );
chk( 'wp_dropdown_users_args: an include that becomes empty is array( 0 ) (never "everybody")', array( 0 ) === $pl_args['include'] );
$pl_args = jpkcom_harden_trim_guard_dropdown( array( 'include' => array( 5 ) ) );
chk( 'wp_dropdown_users_args: an include without placeholders keeps its members', array( 5 ) === array_values( $pl_args['include'] ) );

// wp_set_password backstop: whatever sets a password, a placeholder ends at the asterisk.
$GLOBALS['jht_users'][ $pl_ph ]['user_pass'] = 'hashed:evil';
$GLOBALS['jht_cleaned_users']               = array();
jpkcom_harden_trim_guard_set_password( 'evil', $pl_ph, $pl_ph_user );
chk( 'wp_set_password: a placeholder\'s password is rewritten to * and the cache cleaned', '*' === $GLOBALS['jht_users'][ $pl_ph ]['user_pass'] && in_array( needle: $pl_ph, haystack: $GLOBALS['jht_cleaned_users'], strict: true ) );
$GLOBALS['jht_users'][ $pl_real ]['user_pass'] = 'hashed:fine';
jpkcom_harden_trim_guard_set_password( 'fine', $pl_real, $pl_real_user );
chk( 'wp_set_password: a normal user keeps the new password', 'hashed:fine' === $GLOBALS['jht_users'][ $pl_real ]['user_pass'] );

// set_current_user backstop: a direct wp_set_current_user( placeholder ) ends at user 0.
wp_set_current_user( $pl_ph );
chk( 'set_current_user: wp_set_current_user( placeholder ) is reset to user 0 by the hook', 0 === (int) $GLOBALS['current_user']->ID );
wp_set_current_user( $pl_real );
chk( 'set_current_user: a normal user stays current', $pl_real === (int) $GLOBALS['current_user']->ID );

// Early window: a placeholder already cached as current user when the guards are registered.
$GLOBALS['current_user'] = $pl_ph_user;
jpkcom_harden_trim_reset_placeholder_session();
chk( 'registration: an already-set placeholder current user is reset to 0', 0 === (int) $GLOBALS['current_user']->ID );
$GLOBALS['current_user'] = $pl_real_user;
jpkcom_harden_trim_reset_placeholder_session();
chk( 'registration: a normal current user is left alone', $pl_real === (int) $GLOBALS['current_user']->ID );
$GLOBALS['current_user'] = $pl_ph_user;
$GLOBALS['jht_hooks']    = array();
jpkcom_harden_trim_register_placeholder_guards();
chk( 'register_placeholder_guards() itself performs that reset', 0 === (int) $GLOBALS['current_user']->ID );
unset( $GLOBALS['current_user'] );

// An unmarked user is untouched by every guard, even with a placeholder-like login.
$pl_fake = jht_add_user( array( 'user_login' => 'jht-byline-zzzzzzzzzzzz', 'user_nicename' => 'fake', 'user_pass' => 'hash' ) );
$pl_fake_user = get_userdata( $pl_fake );
chk( 'unmarked user (placeholder-like login): authenticate, wp_authenticate_user, current user, app passwords, reset and lostpassword are untouched',
	$pl_fake_user === jpkcom_harden_trim_guard_authenticate( $pl_fake_user, 'x', 'y' )
	&& $pl_fake_user === jpkcom_harden_trim_guard_authenticate_user( $pl_fake_user, 'y' )
	&& $pl_fake === jpkcom_harden_trim_guard_current_user( $pl_fake )
	&& true === jpkcom_harden_trim_guard_app_passwords( true, $pl_fake_user )
	&& true === jpkcom_harden_trim_guard_password_reset( true, $pl_fake )
	&& $pl_fake_user === jpkcom_harden_trim_guard_lostpassword_user( $pl_fake_user, $pl_errors )
);
chk( 'unmarked user: cookies, meta caps, user data and post author are untouched',
	true === jpkcom_harden_trim_guard_auth_cookies( true, 1, 2, $pl_fake, 'auth', 't' )
	&& array( 'edit_users' ) === jpkcom_harden_trim_guard_meta_cap( array( 'edit_users' ), 'edit_user', $pl_real, array( $pl_fake ) )
	&& $pl_data === jpkcom_harden_trim_guard_user_data( $pl_data, true, $pl_fake, array() )
	&& $pl_fake === (int) jpkcom_harden_trim_guard_post_author( array( 'post_author' => $pl_fake ), array(), array(), false )['post_author']
	&& null === jpkcom_harden_trim_guard_reassign( $pl_real, $pl_fake, $pl_real_user )
);

// ---------------------------------------------------------------- cleanup of mappings.

pl_setup();
$pl_a  = jht_add_user( array( 'user_login' => 'anna', 'user_nicename' => 'anna-a' ) );
$pl_b  = jht_add_user( array( 'user_login' => 'ben', 'user_nicename' => 'ben-b' ) );
$pl_c  = jht_add_user( array( 'user_login' => 'cara', 'user_nicename' => 'cara-c' ) );
$pl_pp = jht_add_user( array( 'user_login' => 'jht-byline-aaaaaaaaaaaa', 'user_nicename' => 'one-team', 'roles' => array() ) );
$pl_pq = jht_add_user( array( 'user_login' => 'jht-byline-bbbbbbbbbbbb', 'user_nicename' => 'two-team', 'roles' => array() ) );
$GLOBALS['jht_network']['sites'] = array( 1 => array(), 2 => array() );
$GLOBALS['jht_usermeta'][ $pl_a ] = array( 'wp_jpkcom_harden_trim_byline' => (string) $pl_pp, 'wp_2_jpkcom_harden_trim_byline' => (string) $pl_pp, 'wp_jpkcom_harden_trim_author_archive' => 'public' );
$GLOBALS['jht_usermeta'][ $pl_b ] = array( 'wp_jpkcom_harden_trim_byline' => (string) $pl_pq, 'wp_2_jpkcom_harden_trim_byline' => (string) $pl_pp );
$GLOBALS['jht_usermeta'][ $pl_c ] = array( 'wp_2_jpkcom_harden_trim_byline' => (string) $pl_pq, 'wp_2_jpkcom_harden_trim_author_archive' => 'hidden' );
$GLOBALS['jht_state']['multisite'] = true;

// Multisite wp_delete_user() only removes the user from the current site yet fires deleted_user:
// the account survives, so nothing is wiped (wp-admin/includes/user.php:441-469).
jpkcom_harden_trim_cleanup_mappings( $pl_pp );
chk( 'deleted_user on multisite while the account still exists: no option and no mapping is touched', (string) $pl_pp === $GLOBALS['jht_usermeta'][ $pl_a ]['wp_jpkcom_harden_trim_byline'] && (string) $pl_pp === $GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_byline'] && (string) $pl_pp === $GLOBALS['jht_usermeta'][ $pl_b ]['wp_2_jpkcom_harden_trim_byline'] );
unset( $GLOBALS['jht_users'][ $pl_pp ] );
jpkcom_harden_trim_cleanup_mappings( $pl_pp );
chk( 'deleted_user: every site\'s mapping pointing to that ID is deleted', ! isset( $GLOBALS['jht_usermeta'][ $pl_a ]['wp_jpkcom_harden_trim_byline'], $GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_byline'], $GLOBALS['jht_usermeta'][ $pl_b ]['wp_2_jpkcom_harden_trim_byline'] ) );
chk( 'deleted_user: mappings to another ID and other flags stay', (string) $pl_pq === $GLOBALS['jht_usermeta'][ $pl_b ]['wp_jpkcom_harden_trim_byline'] && (string) $pl_pq === $GLOBALS['jht_usermeta'][ $pl_c ]['wp_2_jpkcom_harden_trim_byline'] && 'public' === $GLOBALS['jht_usermeta'][ $pl_a ]['wp_jpkcom_harden_trim_author_archive'] );

// A user that is deleted: its own options on every site go too.
$GLOBALS['jht_usermeta'][ $pl_c ]['wp_jpkcom_harden_trim_byline'] = (string) $pl_pq;
unset( $GLOBALS['jht_users'][ $pl_c ] );
jpkcom_harden_trim_cleanup_mappings( $pl_c );
chk( 'deleted_user: the deleted user\'s own mappings on every site are removed', ! isset( $GLOBALS['jht_usermeta'][ $pl_c ]['wp_jpkcom_harden_trim_byline'], $GLOBALS['jht_usermeta'][ $pl_c ]['wp_2_jpkcom_harden_trim_byline'] ) );

// remove_user_from_blog( $user_id, $blog_id ): only that site.
$GLOBALS['jht_usermeta'][ $pl_a ] = array( 'wp_jpkcom_harden_trim_byline' => (string) $pl_pq, 'wp_2_jpkcom_harden_trim_byline' => (string) $pl_pq, 'wp_2_jpkcom_harden_trim_author_archive' => 'public', 'wp_jpkcom_harden_trim_author_archive' => 'hidden' );
$GLOBALS['jht_usermeta'][ $pl_b ] = array( 'wp_2_jpkcom_harden_trim_byline' => (string) $pl_a, 'wp_jpkcom_harden_trim_byline' => (string) $pl_a );
jpkcom_harden_trim_cleanup_mappings( $pl_a, 2 );
chk( 'remove_user_from_blog: that site\'s byline and archive options of the user are deleted', ! isset( $GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_byline'], $GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_author_archive'] ) );
chk( 'remove_user_from_blog: the user\'s options on the other site stay', (string) $pl_pq === $GLOBALS['jht_usermeta'][ $pl_a ]['wp_jpkcom_harden_trim_byline'] && 'hidden' === $GLOBALS['jht_usermeta'][ $pl_a ]['wp_jpkcom_harden_trim_author_archive'] );
chk( 'remove_user_from_blog: mappings on that site pointing to the user go, those on other sites stay', ! isset( $GLOBALS['jht_usermeta'][ $pl_b ]['wp_2_jpkcom_harden_trim_byline'] ) && (string) $pl_a === $GLOBALS['jht_usermeta'][ $pl_b ]['wp_jpkcom_harden_trim_byline'] );
// remove_user_from_blog fires with blog 0 for the current site (ms-functions.php): map 0 to the current blog.
$GLOBALS['jht_usermeta'][ $pl_a ] = array( 'wp_jpkcom_harden_trim_byline' => (string) $pl_pq, 'wp_2_jpkcom_harden_trim_byline' => (string) $pl_pq );
jpkcom_harden_trim_cleanup_mappings( $pl_a, 0 );
chk( 'remove_user_from_blog with blog 0: acts on the current site only', ! isset( $GLOBALS['jht_usermeta'][ $pl_a ]['wp_jpkcom_harden_trim_byline'] ) && isset( $GLOBALS['jht_usermeta'][ $pl_a ]['wp_2_jpkcom_harden_trim_byline'] ) );
$GLOBALS['jht_state']['multisite'] = false;

// create: failure paths.
pl_setup();
$pl_taken = jht_add_user( array( 'user_login' => 'taken-user', 'user_nicename' => 'collide-slug' ) );
add_filter( 'jpkcom_harden_trim_random_slug_candidate', static fn( $slug ) => 'collide-slug' );
$pl_count = count( $GLOBALS['jht_users'] );
$pl_err   = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'No slug' ) );
chk( 'create: when no random slug can be drawn it is a WP_Error and nothing is written (core never derives one from the login)', $pl_err instanceof WP_Error && 'jht_slug' === $pl_err->get_error_code() && count( $GLOBALS['jht_users'] ) === $pl_count );
$GLOBALS['jht_hooks']['jpkcom_harden_trim_random_slug_candidate'] = array();
$GLOBALS['jht_wpdb_fail'] = true;
$pl_err = jpkcom_harden_trim_create_placeholder( array( 'display_name' => 'Store fails', 'slug' => 'store-fails' ) );
chk( 'create: a failed $wpdb->update of the asterisk is a WP_Error (jht_store)', $pl_err instanceof WP_Error && 'jht_store' === $pl_err->get_error_code() );
chk( 'create: the half-created account is deleted again, never left with a hashed password', count( $GLOBALS['jht_users'] ) === $pl_count && 1 === count( $GLOBALS['jht_deleted_users'] ) );
unset( $GLOBALS['jht_wpdb_fail'] );

chk( 'no PHP notice, warning or deprecation in any case', array() === $pl_php_errors );
if ( array() !== $pl_php_errors ) {
	echo implode( separator: "\n", array: $pl_php_errors ) . "\n";
}

summary();
