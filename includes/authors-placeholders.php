<?php
/**
 * Author protection part 3: byline placeholder accounts and login guards
 *
 * A placeholder is a user account that only appears as a byline on the front
 * end. It cannot be used to authenticate in any path: the guards below act on
 * the global marker meta `jpkcom_harden_trim_placeholder` alone, are added at
 * plugin load outside the kill switch and do not depend on any switch.
 *
 * Required at plugin file load (before features.php), on every request: only
 * function definitions here, so nothing runs until a guard is called.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholder_ids' ) ) {

	/**
	 * The IDs of every placeholder account, by the marker meta, in one query.
	 *
	 * Always `blog_id` 0: the accounts are global, and a membership filter would
	 * hide a placeholder that is not (yet) a member of this site.
	 *
	 * @since 1.3.0
	 *
	 * @return list<int>
	 */
	function jpkcom_harden_trim_placeholder_ids(): array {
		$args = array(
			'blog_id'    => 0,
			'fields'     => 'ids',
			'meta_key'   => 'jpkcom_harden_trim_placeholder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		);

		return array_values( array: array_map( 'intval', get_users( $args ) ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholders' ) ) {

	/**
	 * Every placeholder account (the users carrying the marker).
	 *
	 * @since 1.3.0
	 *
	 * @return list<WP_User>
	 */
	function jpkcom_harden_trim_placeholders(): array {
		$args = array(
			'blog_id'    => 0,
			'meta_key'   => 'jpkcom_harden_trim_placeholder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		);

		return array_values( array: array_filter( array: get_users( $args ), callback: static fn( mixed $user ): bool => $user instanceof WP_User ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_can_manage_placeholders' ) ) {

	/**
	 * Whether the current user may create, edit and delete placeholders.
	 *
	 * The accounts are global on multisite, so there it takes
	 * `manage_network_users` (super admins); on a single site `manage_options`.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_can_manage_placeholders(): bool {
		return is_multisite() ? current_user_can( 'manage_network_users' ) : current_user_can( 'manage_options' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_random_placeholder_login' ) ) {

	/**
	 * A random placeholder login: `jht-byline-` and 12 characters from [a-z0-9].
	 *
	 * @since 1.3.0
	 *
	 * @return string|null Null when five draws all collide (practically unreachable).
	 */
	function jpkcom_harden_trim_random_placeholder_login(): ?string {
		$chars = 'abcdefghijklmnopqrstuvwxyz0123456789';

		for ( $draw = 0; $draw < 5; $draw++ ) {
			$login = 'jht-byline-';

			for ( $i = 0; $i < 12; $i++ ) {
				$login .= $chars[ random_int( 0, 35 ) ];
			}

			if ( ! username_exists( $login ) ) {
				return $login;
			}
		}

		return null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_remove_account' ) ) {

	/**
	 * Delete the account itself: `wpmu_delete_user()` on multisite (the account
	 * is network-wide), `wp_delete_user()` on a single site. No checks.
	 *
	 * @since 1.3.0
	 *
	 * @param int $id User ID.
	 * @return bool
	 */
	function jpkcom_harden_trim_remove_account( int $id ): bool {
		if ( is_multisite() ) {
			if ( ! function_exists( function: 'wpmu_delete_user' ) && defined( constant_name: 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/ms.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
			}

			return (bool) wpmu_delete_user( $id );
		}

		if ( ! function_exists( function: 'wp_delete_user' ) && defined( constant_name: 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/user.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		return (bool) wp_delete_user( $id );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_create_placeholder' ) ) {

	/**
	 * Create a placeholder account.
	 *
	 * `$fields`: `display_name` (required), `slug` (optional; validated with
	 * the slug rules, random when empty), `bio`, `author_page` (bool, this
	 * site). The account gets a random login, a random 64-character password,
	 * an empty e-mail address and `role => ''` (membership of the current site
	 * without any capability). Right after the insert `user_pass` is stored as
	 * the raw `'*'`, which never verifies, and the marker meta is set.
	 *
	 * The slug is passed to `wp_insert_user()` as `user_nicename` already
	 * validated (or freshly drawn): at insert time the marker does not exist
	 * yet, so the slug backstop of the `author_slugs` protection treats the
	 * account like any new user and keeps an explicit rule-valid slug.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @return int|WP_Error The new user ID.
	 */
	function jpkcom_harden_trim_create_placeholder( array $fields ): int|WP_Error {
		if ( jpkcom_harden_trim_authors_paused() ) {
			return new WP_Error( 'jht_paused', __( 'Placeholders cannot be created while the authors section is paused.', 'jpkcom-harden-trim' ) );
		}

		$name = trim( string: sanitize_text_field( (string) ( $fields['display_name'] ?? '' ) ) );

		if ( '' === $name ) {
			return new WP_Error( 'jht_display_name', __( 'A placeholder needs a display name.', 'jpkcom-harden-trim' ) );
		}

		$slug = trim( string: (string) ( $fields['slug'] ?? '' ) );

		if ( '' !== $slug ) {
			$violation = jpkcom_harden_trim_slug_violation( $slug, null );

			if ( null !== $violation ) {
				return new WP_Error( 'jht_slug', jpkcom_harden_trim_slug_rule_message( $violation ) );
			}
		} else {
			$slug = jpkcom_harden_trim_random_slug();

			// Without a slug core would derive one from the jht-byline login: refuse instead.
			if ( null === $slug ) {
				return new WP_Error( 'jht_slug', __( 'No free author URL could be drawn. Please try again.', 'jpkcom-harden-trim' ) );
			}
		}

		$login = jpkcom_harden_trim_random_placeholder_login();

		if ( null === $login ) {
			return new WP_Error( 'jht_login', __( 'No free login name could be drawn. Please try again.', 'jpkcom-harden-trim' ) );
		}

		$userdata = array(
			'user_login'   => $login,
			'user_pass'    => bin2hex( random_bytes( 32 ) ),
			'user_email'   => '',
			'display_name' => $name,
			'nickname'     => $name,
			'description'  => sanitize_textarea_field( (string) ( $fields['bio'] ?? '' ) ),
			'role'         => '',
		);

		$userdata['user_nicename'] = $slug;

		$id = wp_insert_user( $userdata );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$id = (int) $id;

		update_user_meta( $id, 'jpkcom_harden_trim_placeholder', '1' );

		// '*' is no hash a password check can ever match; stored raw, past every filter.
		global $wpdb;
		$stored = $wpdb->update( $wpdb->users, array( 'user_pass' => '*' ), array( 'ID' => $id ) );
		clean_user_cache( $id );

		if ( false === $stored ) {
			// Never leave an account that still carries a hashed random password: remove it again.
			jpkcom_harden_trim_remove_account( $id );

			return new WP_Error( 'jht_store', __( 'The placeholder could not be stored safely and was not created.', 'jpkcom-harden-trim' ) );
		}

		jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_placeholder_page', ! empty( $fields['author_page'] ) ? '1' : '' );

		return $id;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_update_placeholder' ) ) {

	/**
	 * Edit a placeholder: display name, slug, bio and the page flag of this site.
	 *
	 * Only the keys present in `$fields` change. Refused for a user without the
	 * marker. The password stays `'*'` and the e-mail empty (the user-data
	 * guard enforces both whatever the update carries).
	 *
	 * @since 1.3.0
	 *
	 * @param int                  $id     User ID.
	 * @param array<string, mixed> $fields Fields, as for creation.
	 * @return true|WP_Error
	 */
	function jpkcom_harden_trim_update_placeholder( int $id, array $fields ): true|WP_Error {
		$user = $id > 0 && jpkcom_harden_trim_is_placeholder( $id ) ? get_userdata( $id ) : false;

		if ( ! $user ) {
			return new WP_Error( 'jht_not_placeholder', __( 'This account is not a placeholder.', 'jpkcom-harden-trim' ) );
		}

		$update = array( 'ID' => $id );

		if ( array_key_exists( key: 'display_name', array: $fields ) ) {
			$name = trim( string: sanitize_text_field( (string) $fields['display_name'] ) );

			if ( '' === $name ) {
				return new WP_Error( 'jht_display_name', __( 'A placeholder needs a display name.', 'jpkcom-harden-trim' ) );
			}

			$update['display_name'] = $name;
			$update['nickname']     = $name;
		}

		if ( array_key_exists( key: 'slug', array: $fields ) ) {
			$slug = trim( string: (string) $fields['slug'] );

			if ( '' !== $slug && $slug !== (string) $user->user_nicename ) {
				$violation = jpkcom_harden_trim_slug_violation( $slug, $user );

				if ( null !== $violation ) {
					return new WP_Error( 'jht_slug', jpkcom_harden_trim_slug_rule_message( $violation ) );
				}

				$update['user_nicename'] = $slug;
			}
		}

		if ( array_key_exists( key: 'bio', array: $fields ) ) {
			$update['description'] = sanitize_textarea_field( (string) $fields['bio'] );
		}

		if ( count( $update ) > 1 ) {
			$result = wp_update_user( $update );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( array_key_exists( key: 'author_page', array: $fields ) ) {
			jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_placeholder_page', ! empty( $fields['author_page'] ) ? '1' : '' );
		}

		return true;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholder_mapped_sites' ) ) {

	/**
	 * The sites on which some user is mapped to a placeholder.
	 *
	 * One `get_users()` query per site, on that site's blog-prefixed
	 * `jpkcom_harden_trim_byline` key (`blog_id` 0: no membership filter, the
	 * mapped user may no longer belong to the site).
	 *
	 * @since 1.3.0
	 *
	 * @param int $id Placeholder ID.
	 * @return list<int> Blog IDs.
	 */
	function jpkcom_harden_trim_placeholder_mapped_sites( int $id ): array {
		global $wpdb;

		$sites = is_multisite() && function_exists( function: 'get_sites' )
			? array_map( 'intval', get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) )
			: array( get_current_blog_id() );
		$out   = array();

		foreach ( $sites as $blog_id ) {
			$found = get_users(
				array(
					'blog_id'    => 0,
					'fields'     => 'ids',
					'number'     => 1,
					'meta_key'   => $wpdb->get_blog_prefix( $blog_id ) . 'jpkcom_harden_trim_byline', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			if ( array() !== $found ) {
				$out[] = $blog_id;
			}
		}

		return $out;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_delete_placeholder' ) ) {

	/**
	 * Delete a placeholder account.
	 *
	 * Refused for a non-placeholder and while any site still maps a user to it.
	 * Then `wp_delete_user()` on a single site, `wpmu_delete_user()` on
	 * multisite (the account is network-wide).
	 *
	 * @since 1.3.0
	 *
	 * @param int $id User ID.
	 * @return true|WP_Error
	 */
	function jpkcom_harden_trim_delete_placeholder( int $id ): true|WP_Error {
		if ( $id <= 0 || ! jpkcom_harden_trim_is_placeholder( $id ) || false === get_userdata( $id ) ) {
			return new WP_Error( 'jht_not_placeholder', __( 'This account is not a placeholder.', 'jpkcom-harden-trim' ) );
		}

		if ( array() !== jpkcom_harden_trim_placeholder_mapped_sites( $id ) ) {
			return new WP_Error( 'jht_mapped', __( 'This placeholder is still in use: users are mapped to it. Map them to "Themself" or another placeholder first.', 'jpkcom-harden-trim' ) );
		}

		return jpkcom_harden_trim_remove_account( $id ) ? true : new WP_Error( 'jht_delete_failed', __( 'The placeholder could not be deleted.', 'jpkcom-harden-trim' ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholder_join_site' ) ) {

	/**
	 * Make a placeholder a member of this site (empty role), on multisite.
	 *
	 * The empty author archive answers 200 only for a member of the site
	 * (class-wp.php:1045). `add_user_to_blog()` directly: the capability
	 * checks of core's user screens say `do_not_allow` for a placeholder.
	 *
	 * @since 1.3.0
	 *
	 * @param int $id Placeholder ID.
	 * @return void
	 */
	function jpkcom_harden_trim_placeholder_join_site( int $id ): void {
		$blog_id = (int) get_current_blog_id();

		if ( is_multisite() && $id > 0 && ! is_user_member_of_blog( $id, $blog_id ) ) {
			add_user_to_blog( $blog_id, $id, '' );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholder_mapped_counts' ) ) {

	/**
	 * How many users of this site are mapped to each placeholder.
	 *
	 * One query for every user carrying a mapping on this site, then one
	 * option read per mapped user (the meta cache is primed first).
	 *
	 * @since 1.3.0
	 *
	 * @return array<int, int> Placeholder ID => count.
	 */
	function jpkcom_harden_trim_placeholder_mapped_counts(): array {
		global $wpdb;

		$ids = get_users(
			array(
				'blog_id'      => 0,
				'fields'       => 'ids',
				'meta_key'     => $wpdb->get_blog_prefix() . 'jpkcom_harden_trim_byline', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_compare' => 'EXISTS',
			)
		);
		$ids = array_map( 'intval', (array) $ids );

		if ( array() !== $ids && function_exists( function: 'update_meta_cache' ) ) {
			update_meta_cache( 'user', $ids );
		}

		$counts = array();

		foreach ( $ids as $id ) {
			$target = (int) jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_byline' );

			if ( $target > 0 ) {
				$counts[ $target ] = ( $counts[ $target ] ?? 0 ) + 1;
			}
		}

		return $counts;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_save_placeholder' ) ) {

	/**
	 * Create or edit a placeholder and give it membership of this site when it gets the page flag.
	 *
	 * The one write path of the settings page and `wp harden-trim placeholder`.
	 * `$id` 0 creates (unless `$page_only`); `$page_only` changes the per-site
	 * page flag alone. Setting the page flag adds the placeholder to the current
	 * site on multisite (jpkcom_harden_trim_placeholder_join_site()). The
	 * caller checks rights, pause and switches.
	 *
	 * @since 1.3.0
	 *
	 * @param int                  $id        Placeholder ID, 0 to create.
	 * @param array<string, mixed> $fields    Fields, as for jpkcom_harden_trim_create_placeholder().
	 * @param bool                 $page_only Only the page flag of this site.
	 * @return int|WP_Error The placeholder ID.
	 */
	function jpkcom_harden_trim_save_placeholder( int $id, array $fields, bool $page_only = false ): int|WP_Error {
		if ( $page_only ) {
			$result = $id > 0 ? jpkcom_harden_trim_update_placeholder( $id, array( 'author_page' => ! empty( $fields['author_page'] ) ) ) : new WP_Error( 'jht_not_placeholder', __( 'This account is not a placeholder.', 'jpkcom-harden-trim' ) );
		} elseif ( $id > 0 ) {
			$result = jpkcom_harden_trim_update_placeholder( $id, $fields );
		} else {
			$result = jpkcom_harden_trim_create_placeholder( $fields );
			$id     = is_int( $result ) ? $result : 0;
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! empty( $fields['author_page'] ) && $id > 0 ) {
			jpkcom_harden_trim_placeholder_join_site( $id );
		}

		return $id;
	}

}

// ---------------------------------------------------------------------------
// Login guards. Each decides only by the global marker.
// ---------------------------------------------------------------------------

if ( ! function_exists( function: 'jpkcom_harden_trim_placeholder_login_error' ) ) {

	/**
	 * Core's "username is not registered" error, as for an unknown login.
	 *
	 * The same code and text core answers for a login that does not exist, so a
	 * placeholder is indistinguishable from a missing account. The string is
	 * core's, in the default text domain.
	 *
	 * @since 1.3.0
	 *
	 * @param string $username The name the caller supplied.
	 * @return WP_Error
	 */
	function jpkcom_harden_trim_placeholder_login_error( string $username ): WP_Error {
		return new WP_Error(
			'invalid_username',
			sprintf(
				/* translators: %s: User name. */
				__( '<strong>Error:</strong> The username <strong>%s</strong> is not registered on this site. If you are unsure of your username, try your email address instead.' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
				esc_html( $username )
			)
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_authenticate' ) ) {

	/**
	 * `authenticate` @PHP_INT_MAX (3 args): a placeholder never authenticates.
	 *
	 * Covers username, e-mail, cookie and XML-RPC logins (core:
	 * `pluggable.php:712`, arguments `$user, $username, $password`).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user     `null|WP_User|WP_Error`.
	 * @param mixed $username Username or e-mail address.
	 * @param mixed $password Password.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_authenticate( mixed $user, mixed $username = '', mixed $password = '' ): mixed {
		if ( $user instanceof WP_User && jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
			return jpkcom_harden_trim_placeholder_login_error( is_scalar( $username ) ? (string) $username : '' );
		}

		return $user;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_authenticate_user' ) ) {

	/**
	 * `wp_authenticate_user` @PHP_INT_MAX (2 args): the same error before the
	 * password check, so there is no `incorrect_password` oracle
	 * (core: `user.php:203`, `:285`).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user     `WP_User|WP_Error`.
	 * @param mixed $password Password.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_authenticate_user( mixed $user, mixed $password = '' ): mixed {
		if ( $user instanceof WP_User && jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
			return jpkcom_harden_trim_placeholder_login_error( (string) ( $user->user_login ?? '' ) );
		}

		return $user;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_current_user' ) ) {

	/**
	 * `determine_current_user` @PHP_INT_MAX (1 arg): false for a placeholder.
	 *
	 * Covers the auth cookie, the logged-in cookie and application passwords
	 * over REST (core: `user.php:3876`). Runs on every request: an anonymous
	 * visitor (false / 0) returns before any lookup, a logged-in user costs one
	 * cached meta read.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user_id User ID or false.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_current_user( mixed $user_id ): mixed {
		if ( ! $user_id || ! is_numeric( $user_id ) ) {
			return $user_id;
		}

		return jpkcom_harden_trim_is_placeholder( (int) $user_id ) ? false : $user_id;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_app_passwords' ) ) {

	/**
	 * `wp_is_application_passwords_available_for_user` @PHP_INT_MAX (2 args):
	 * false for a placeholder, which also blocks creating one (core:
	 * `user.php:5259`).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $available Whether available.
	 * @param mixed $user      The user.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_app_passwords( mixed $available, mixed $user = null ): mixed {
		return $user instanceof WP_User && jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ? false : $available;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_app_password_meta' ) ) {

	/**
	 * `add_user_metadata` and `update_user_metadata` @PHP_INT_MAX (4 args): no
	 * application password is added for a placeholder.
	 *
	 * WP-CLI `wp user application-password create` calls
	 * WP_Application_Passwords::create_new_application_password() without the
	 * availability check, and that stores the list as the user meta
	 * `_application_passwords` (class-wp-application-passwords.php:116, :464).
	 * A non-null return short-circuits the write (meta.php:90, :250), so core answers
	 * `db_error` and nothing is stored.
	 *
	 * Only a write that adds a password is refused: an `add_` of a non-empty
	 * list (a first row, or a second row next to the stored one), or an
	 * `update_` whose list is longer than the stored one or holds a UUID the
	 * stored list does not (or a stored UUID with another password hash).
	 * Shrinking and equal updates pass, so core can
	 * still delete a password a placeholder already holds
	 * (delete_application_password() :386, delete_all_application_passwords()
	 * :421, e.g. one created before the guard existed) and record its use. A
	 * value that is not a list (or an entry without a UUID) is refused, fail
	 * closed. Any other key, or any other user, returns the incoming value
	 * unchanged.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $check      Null, or an earlier short-circuit value.
	 * @param mixed $object_id  User ID.
	 * @param mixed $meta_key   Meta key.
	 * @param mixed $meta_value The new value (core passes it unslashed).
	 * @return mixed False for a write that adds a placeholder's application password, else `$check`.
	 */
	function jpkcom_harden_trim_guard_app_password_meta( mixed $check, mixed $object_id = 0, mixed $meta_key = '', mixed $meta_value = null ): mixed {
		if ( '_application_passwords' !== $meta_key || ! is_numeric( $object_id ) || ! jpkcom_harden_trim_is_placeholder( (int) $object_id ) ) {
			return $check;
		}

		$new = jpkcom_harden_trim_app_password_hashes( $meta_value );

		if ( null === $new ) {
			return false;
		}

		if ( 'add_user_metadata' === current_filter() ) {
			return array() === $new ? $check : false;
		}

		$stored = jpkcom_harden_trim_app_password_hashes( get_user_meta( (int) $object_id, '_application_passwords', true ) ) ?? array();

		if ( count( $new ) > count( $stored ) ) {
			return false;
		}

		foreach ( $new as $entry ) {
			// A new UUID, or a stored UUID with another hash, is a password the placeholder did not hold.
			if ( ! in_array( needle: $entry, haystack: $stored, strict: true ) ) {
				return false;
			}
		}

		return $check;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_app_password_hashes' ) ) {

	/**
	 * UUID and password hash of each entry of an `_application_passwords` list.
	 *
	 * An empty value is an empty list (core reads a non-array as no
	 * passwords). Null for anything else that is not a list of entries with
	 * a string UUID, so the guard can refuse it.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value Meta value.
	 * @return list<array{0: string, 1: mixed}>|null
	 */
	function jpkcom_harden_trim_app_password_hashes( mixed $value ): ?array {
		if ( null === $value || '' === $value || false === $value ) {
			return array();
		}

		if ( ! is_array( $value ) ) {
			return null;
		}

		$entries = array();

		foreach ( $value as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['uuid'] ) || ! is_string( $item['uuid'] ) ) {
				return null;
			}

			$entries[] = array( $item['uuid'], $item['password'] ?? null );
		}

		return $entries;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_password_reset' ) ) {

	/**
	 * `allow_password_reset` @PHP_INT_MAX (2 args): no reset for a placeholder
	 * (core: `user.php:5348`, the second argument is the user ID).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $allow   `bool|WP_Error`.
	 * @param mixed $user_id User ID.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_password_reset( mixed $allow, mixed $user_id = 0 ): mixed {
		return is_numeric( $user_id ) && jpkcom_harden_trim_is_placeholder( (int) $user_id ) ? false : $allow;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_lostpassword_user' ) ) {

	/**
	 * `lostpassword_user_data` @PHP_INT_MAX (2 args): false for a placeholder.
	 *
	 * Core then answers the generic `invalidcombo` error, exactly as for an
	 * unknown account (core: `user.php:3331`, `:3366`), so the form is no oracle.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user_data `WP_User|false`.
	 * @param mixed $errors    The error object.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_lostpassword_user( mixed $user_data, mixed $errors = null ): mixed {
		return $user_data instanceof WP_User && jpkcom_harden_trim_is_placeholder( (int) $user_data->ID ) ? false : $user_data;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_auth_cookies' ) ) {

	/**
	 * `send_auth_cookies` @PHP_INT_MAX (6 args in core 7.2): backstop, no auth
	 * cookie is sent for a placeholder. The user ID is the fourth argument
	 * (core: `pluggable.php:1195`; the clearing call passes 0).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $send       Whether to send.
	 * @param mixed $expire     Grace period end.
	 * @param mixed $expiration Cookie expiry.
	 * @param mixed $user_id    User ID.
	 * @param mixed $scheme     Scheme.
	 * @param mixed $token      Session token.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_auth_cookies( mixed $send, mixed $expire = 0, mixed $expiration = 0, mixed $user_id = 0, mixed $scheme = '', mixed $token = '' ): mixed {
		return is_numeric( $user_id ) && (int) $user_id > 0 && jpkcom_harden_trim_is_placeholder( (int) $user_id ) ? false : $send;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_meta_cap' ) ) {

	/**
	 * `map_meta_cap` @PHP_INT_MAX (4 args): `switch_to_user`, `edit_user` and
	 * `promote_user` on a placeholder map to `do_not_allow`. That blocks super
	 * admins and User Switching; `delete_user` stays allowed.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $caps    Required primitive capabilities.
	 * @param mixed $cap     The meta capability.
	 * @param mixed $user_id The acting user.
	 * @param mixed $args    Arguments; the first is the target user ID.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_meta_cap( mixed $caps, mixed $cap = '', mixed $user_id = 0, mixed $args = array() ): mixed {
		if ( ! is_array( $caps ) || ! in_array( needle: $cap, haystack: array( 'switch_to_user', 'edit_user', 'promote_user' ), strict: true ) ) {
			return $caps;
		}

		$target = is_array( $args ) && isset( $args[0] ) && is_numeric( $args[0] ) ? (int) $args[0] : 0;

		if ( $target > 0 && jpkcom_harden_trim_is_placeholder( $target ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_user_data' ) ) {

	/**
	 * `wp_pre_insert_user_data` @PHP_INT_MAX (4 args): an update of a
	 * placeholder keeps `user_pass` = `'*'` and an empty e-mail address,
	 * whatever the caller sent. A create is left alone (the marker does not
	 * exist yet; the create function stores both itself).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data     Row data.
	 * @param mixed $update   Whether this is an update.
	 * @param mixed $user_id  The user ID, null for a new user.
	 * @param mixed $userdata Raw data passed to wp_insert_user().
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_user_data( mixed $data, mixed $update = false, mixed $user_id = null, mixed $userdata = array() ): mixed {
		if ( ! is_array( $data ) || ! $update || ! is_numeric( $user_id ) || ! jpkcom_harden_trim_is_placeholder( (int) $user_id ) ) {
			return $data;
		}

		$data['user_pass']  = '*';
		$data['user_email'] = '';

		return $data;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_dropdown' ) ) {

	/**
	 * `wp_dropdown_users_args` 10 (1 arg): placeholders are not offered in user
	 * dropdowns. UI only.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $query_args `get_users()` arguments.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_dropdown( mixed $query_args ): mixed {
		if ( ! is_array( $query_args ) ) {
			return $query_args;
		}

		$placeholders = jpkcom_harden_trim_placeholder_ids();

		if ( array() === $placeholders ) {
			return $query_args;
		}

		// The multisite reassign dropdown passes `include` (ms.php:929-935); WP_User_Query ignores `exclude` then.
		if ( ! empty( $query_args['include'] ) ) {
			$include = array_values( array: array_diff( wp_parse_id_list( $query_args['include'] ), $placeholders ) );

			$query_args['include'] = array() === $include ? array( 0 ) : $include;
		}

		$query_args['exclude'] = array_values( array: array_unique( array: array_merge( wp_parse_id_list( $query_args['exclude'] ?? array() ), $placeholders ) ) );

		return $query_args;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_reassign' ) ) {

	/**
	 * `delete_user` 1 (3 args): refuse a placeholder as the reassign target.
	 *
	 * The action fires before anything is reassigned (core:
	 * `wp-admin/includes/user.php:386`), so `wp_die( 403 )` stops the request
	 * with nothing moved. `users.php` and WP-CLI `--reassign` pass the ID
	 * unchecked.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $id       ID of the user to delete.
	 * @param mixed $reassign ID to reassign posts to, or null.
	 * @param mixed $user     The user object.
	 * @return void
	 */
	function jpkcom_harden_trim_guard_reassign( mixed $id, mixed $reassign = null, mixed $user = null ): void {
		if ( is_numeric( $reassign ) && (int) $reassign > 0 && jpkcom_harden_trim_is_placeholder( (int) $reassign ) ) {
			wp_die(
				esc_html__( 'Posts cannot be reassigned to a placeholder account: it is display only and never an author.', 'jpkcom-harden-trim' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_remove_reassign' ) ) {

	/**
	 * `remove_user_from_blog` 1 (3 args): refuse a placeholder as reassign target.
	 *
	 * The network-admin delete flow reassigns through
	 * `remove_user_from_blog( $id, $blog_id, $reassign )` (`ms-functions.php:258`,
	 * the raw UPDATE follows at `:302`); `delete_user` never fires there.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user_id  ID of the user being removed.
	 * @param mixed $blog_id  Blog ID.
	 * @param mixed $reassign ID to reassign posts to.
	 * @return void
	 */
	function jpkcom_harden_trim_guard_remove_reassign( mixed $user_id, mixed $blog_id = 0, mixed $reassign = null ): void {
		jpkcom_harden_trim_guard_reassign( $user_id, $reassign );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_set_password' ) ) {

	/**
	 * `wp_set_password` @PHP_INT_MAX (3 args: password, user ID, user data):
	 * whatever sets a placeholder's password, the stored value ends at `'*'`.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $password Plaintext password just set.
	 * @param mixed $user_id  User ID.
	 * @param mixed $user     User data.
	 * @return void
	 */
	function jpkcom_harden_trim_guard_set_password( mixed $password, mixed $user_id = 0, mixed $user = null ): void {
		if ( ! is_numeric( $user_id ) || ! jpkcom_harden_trim_is_placeholder( (int) $user_id ) ) {
			return;
		}

		global $wpdb;
		$wpdb->update( $wpdb->users, array( 'user_pass' => '*' ), array( 'ID' => (int) $user_id ) );
		clean_user_cache( (int) $user_id );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_set_current_user' ) ) {

	/**
	 * `set_current_user` @PHP_INT_MAX (no args): a placeholder never stays the
	 * current user, whoever called `wp_set_current_user()`.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_guard_set_current_user(): void {
		$user = $GLOBALS['current_user'] ?? null;

		if ( $user instanceof WP_User && (int) $user->ID > 0 && jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
			wp_set_current_user( 0 );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_reset_placeholder_session' ) ) {

	/**
	 * Forget a placeholder that is already cached as the current user.
	 *
	 * `pluggable.php` loads before `plugins_loaded`, and the first
	 * `wp_get_current_user()` caches the user (`user.php:3839-3842`). When
	 * something read it before the guards existed, that cache is dropped here.
	 * `wp_set_current_user()` may not be defined yet at plugin file load; then
	 * the global is emptied, which makes core determine the user again.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_reset_placeholder_session(): void {
		$user = $GLOBALS['current_user'] ?? null;

		if ( ! $user instanceof WP_User || (int) $user->ID <= 0 || ! jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
			return;
		}

		if ( function_exists( function: 'wp_set_current_user' ) ) {
			wp_set_current_user( 0 );
		} else {
			$GLOBALS['current_user'] = null;
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_guard_post_author' ) ) {

	/**
	 * `wp_insert_post_data` @PHP_INT_MAX (4 args): `post_author` is never a
	 * placeholder. The stored author stays on an update, the current user is
	 * the author of a new post. Keeps "display only" true against direct
	 * callers (REST, XML-RPC, code).
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $data                Slashed post data.
	 * @param mixed $postarr             Sanitised post array.
	 * @param mixed $unsanitized_postarr Unsanitised post array.
	 * @param mixed $update              Whether this is an update.
	 * @return mixed
	 */
	function jpkcom_harden_trim_guard_post_author( mixed $data, mixed $postarr = array(), mixed $unsanitized_postarr = array(), mixed $update = false ): mixed {
		if ( ! is_array( $data ) || ! isset( $data['post_author'] ) || ! is_numeric( $data['post_author'] ) || ! jpkcom_harden_trim_is_placeholder( (int) $data['post_author'] ) ) {
			return $data;
		}

		$author  = 0;
		$post_id = is_array( $postarr ) ? (int) ( $postarr['ID'] ?? 0 ) : 0;

		if ( $update && $post_id > 0 ) {
			$stored = get_post( $post_id );
			$author = is_object( $stored ) ? (int) ( $stored->post_author ?? 0 ) : 0;
		}

		if ( $author <= 0 || jpkcom_harden_trim_is_placeholder( $author ) ) {
			$author = (int) get_current_user_id();
		}

		$data['post_author'] = $author;

		return $data;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_cleanup_mappings' ) ) {

	/**
	 * `deleted_user` (1 arg) and `remove_user_from_blog` (2 args): drop the
	 * byline mappings that can no longer be valid.
	 *
	 * Without a blog ID (a deleted user): on every site, every mapping pointing
	 * to that ID, and the user's own per-site options. With a blog ID (a user
	 * removed from one site): that site's mappings pointing to the user and the
	 * user's own byline, archive and page options of that site.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $user_id User ID.
	 * @param mixed $blog_id Blog ID, only for `remove_user_from_blog`.
	 * @return void
	 */
	function jpkcom_harden_trim_cleanup_mappings( mixed $user_id, mixed $blog_id = null ): void {
		global $wpdb;

		$user_id = is_numeric( $user_id ) ? (int) $user_id : 0;

		if ( $user_id <= 0 ) {
			return;
		}

		// On multisite wp_delete_user() only removes the user from the current site yet fires
		// deleted_user (wp-admin/includes/user.php:441-469); wpmu_delete_user() deletes the row first
		// (ms.php:211). While the account lives on, its options and mappings on other sites stay.
		if ( null === $blog_id && is_multisite() && false !== get_userdata( $user_id ) ) {
			return;
		}

		// remove_user_from_blog passes 0 for the current site; deleted_user passes no blog at all.
		if ( is_numeric( $blog_id ) && (int) $blog_id > 0 ) {
			$sites = array( (int) $blog_id );
		} elseif ( is_numeric( $blog_id ) ) {
			$sites = array( get_current_blog_id() );
		} elseif ( is_multisite() && function_exists( function: 'get_sites' ) ) {
			$sites = array_map( 'intval', get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) );
		} else {
			$sites = array( get_current_blog_id() );
		}

		foreach ( $sites as $site ) {
			$prefix = $wpdb->get_blog_prefix( $site );

			// Mappings on this site that point to the user (one query per site).
			$pointing = get_users(
				array(
					'blog_id'    => 0,
					'fields'     => 'ids',
					'meta_key'   => $prefix . 'jpkcom_harden_trim_byline', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => (string) $user_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			foreach ( $pointing as $holder ) {
				delete_user_meta( (int) $holder, $prefix . 'jpkcom_harden_trim_byline' );
			}

			// The user's own options of this site.
			foreach ( array( 'jpkcom_harden_trim_byline', 'jpkcom_harden_trim_author_archive', 'jpkcom_harden_trim_placeholder_page' ) as $name ) {
				delete_user_meta( $user_id, $prefix . $name );
			}
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_register_placeholder_guards' ) ) {

	/**
	 * Add the always-on placeholder guards.
	 *
	 * Called from the main file after the modules are loaded and before the
	 * kill switch is honoured: the guards decide only by the global marker and
	 * need no setting, so the kill switch, a paused section and every switch
	 * being off leave them in place.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_register_placeholder_guards(): void {
		add_filter( 'authenticate', 'jpkcom_harden_trim_guard_authenticate', PHP_INT_MAX, 3 );
		add_filter( 'wp_authenticate_user', 'jpkcom_harden_trim_guard_authenticate_user', PHP_INT_MAX, 2 );
		add_filter( 'determine_current_user', 'jpkcom_harden_trim_guard_current_user', PHP_INT_MAX, 1 );
		add_filter( 'wp_is_application_passwords_available_for_user', 'jpkcom_harden_trim_guard_app_passwords', PHP_INT_MAX, 2 );
		add_filter( 'allow_password_reset', 'jpkcom_harden_trim_guard_password_reset', PHP_INT_MAX, 2 );
		add_filter( 'lostpassword_user_data', 'jpkcom_harden_trim_guard_lostpassword_user', PHP_INT_MAX, 2 );
		add_filter( 'send_auth_cookies', 'jpkcom_harden_trim_guard_auth_cookies', PHP_INT_MAX, 6 );
		add_filter( 'map_meta_cap', 'jpkcom_harden_trim_guard_meta_cap', PHP_INT_MAX, 4 );
		add_filter( 'wp_pre_insert_user_data', 'jpkcom_harden_trim_guard_user_data', PHP_INT_MAX, 4 );
		add_filter( 'wp_dropdown_users_args', 'jpkcom_harden_trim_guard_dropdown', 10, 1 );
		add_action( 'delete_user', 'jpkcom_harden_trim_guard_reassign', 1, 3 );
		add_filter( 'wp_insert_post_data', 'jpkcom_harden_trim_guard_post_author', PHP_INT_MAX, 4 );
		add_action( 'deleted_user', 'jpkcom_harden_trim_cleanup_mappings', 10, 1 );
		add_action( 'remove_user_from_blog', 'jpkcom_harden_trim_cleanup_mappings', 10, 2 );
		add_action( 'remove_user_from_blog', 'jpkcom_harden_trim_guard_remove_reassign', 1, 3 );
		add_action( 'wp_set_password', 'jpkcom_harden_trim_guard_set_password', PHP_INT_MAX, 3 );
		add_action( 'set_current_user', 'jpkcom_harden_trim_guard_set_current_user', PHP_INT_MAX, 0 );
		add_filter( 'add_user_metadata', 'jpkcom_harden_trim_guard_app_password_meta', PHP_INT_MAX, 4 );
		add_filter( 'update_user_metadata', 'jpkcom_harden_trim_guard_app_password_meta', PHP_INT_MAX, 4 );

		jpkcom_harden_trim_reset_placeholder_session();
	}

}
