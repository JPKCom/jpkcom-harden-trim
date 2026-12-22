<?php
/**
 * Author protection part 2: slug rules, generator and multisite policy
 *
 * `user_nicename` is the author URL. In `protected` mode it must never reveal
 * a login. This module holds the pure pieces: the rules a slug must satisfy,
 * the random slug, the slug built from a name and the resolver that says
 * which slug mode governs a request (on multisite the main site's). The write
 * paths (REST, wp_pre_insert_user_data) and the profile field build on it.
 * Loaded on every request, right after authors.php.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_reserved' ) ) {

	/**
	 * The slugs no author may have: the author base, `feed`, `page`, `embed`,
	 * `admin`, `random` and the site's random base.
	 *
	 * The random base comes from core 7.2's `WP_Rewrite::get_random_base()`
	 * (translated per site locale, overridable by the `wp_random_base`
	 * option); before 7.2 the method does not exist and `random` alone stays.
	 *
	 * @since 1.3.0
	 *
	 * @return list<string> Lower-case reserved slugs.
	 */
	function jpkcom_harden_trim_slug_reserved(): array {
		$reserved = array( 'feed', 'page', 'embed', 'admin', 'random' );
		$rewrite  = $GLOBALS['wp_rewrite'] ?? null;

		if ( is_object( $rewrite ) ) {
			$base = isset( $rewrite->author_base ) && is_string( $rewrite->author_base ) && '' !== $rewrite->author_base ? $rewrite->author_base : 'author';

			$reserved[] = strtolower( string: $base );

			if ( method_exists( object_or_class: $rewrite, method: 'get_random_base' ) ) {
				$random = $rewrite->get_random_base();

				if ( is_string( $random ) && '' !== $random ) {
					$reserved[] = strtolower( string: $random );
				}
			}
		} else {
			$reserved[] = 'author';
		}

		return array_values( array: array_unique( $reserved ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_contains_run' ) ) {

	/**
	 * Whether a slug contains a login as a whole hyphen segment or segment run.
	 *
	 * @since 1.3.0
	 *
	 * @param string $slug  Slug, already through sanitize_title().
	 * @param string $login Login, already through sanitize_title().
	 * @return bool
	 */
	function jpkcom_harden_trim_slug_contains_run( string $slug, string $login ): bool {
		return '' !== $login && str_contains( haystack: '-' . $slug . '-', needle: '-' . $login . '-' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_violation' ) ) {

	/**
	 * The first rule a candidate slug breaks, or null when it is allowed.
	 *
	 * Codes, in this order: `format` (not `sanitize_title( sanitize_user() )`
	 * of itself, or not lower-case words joined by single hyphens), `length`
	 * (3 to 50), `digits` (all digits), `taken` (another user's nicename; the
	 * user's own current one is ignored), `login` (equal to any user's login:
	 * one indexed equality lookup, case-insensitive like MySQL, plus one more
	 * with every hyphen read as a dot, so `john.doe` is caught for `john-doe`;
	 * mixed separators, `@` logins and the like stay uncovered), `own_login` (contains the user's own login as a hyphen
	 * segment run, once it has 3 characters) and `reserved`.
	 *
	 * @since 1.3.0
	 *
	 * @param string       $candidate Raw candidate.
	 * @param WP_User|null $user      The user the slug is for; null for a new user.
	 * @return string|null Rule code, or null.
	 */
	function jpkcom_harden_trim_slug_violation( string $candidate, ?WP_User $user ): ?string {
		if ( $candidate !== sanitize_title( sanitize_user( $candidate, true ) ) || 1 !== preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $candidate ) ) {
			return 'format';
		}

		$length = strlen( string: $candidate );

		if ( $length < 3 || $length > 50 ) {
			return 'length';
		}

		if ( ctype_digit( text: $candidate ) ) {
			return 'digits';
		}

		$owner = get_user_by( 'slug', $candidate );

		if ( $owner && ( null === $user || (int) $owner->ID !== (int) $user->ID ) ) {
			return 'taken';
		}

		// The common `first.last` login convention becomes `first-last` through sanitize_title().
		if ( get_user_by( 'login', $candidate ) || ( str_contains( haystack: $candidate, needle: '-' ) && get_user_by( 'login', str_replace( '-', '.', $candidate ) ) ) ) {
			return 'login';
		}

		if ( null !== $user ) {
			$own = sanitize_title( (string) ( $user->user_login ?? '' ) );

			if ( strlen( string: $own ) >= 3 && jpkcom_harden_trim_slug_contains_run( $candidate, $own ) ) {
				return 'own_login';
			}
		}

		if ( in_array( needle: $candidate, haystack: jpkcom_harden_trim_slug_reserved(), strict: true ) ) {
			return 'reserved';
		}

		return null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_rule_message' ) ) {

	/**
	 * The translated explanation of a rule code.
	 *
	 * @since 1.3.0
	 *
	 * @param string $code Rule code from jpkcom_harden_trim_slug_violation().
	 * @return string
	 */
	function jpkcom_harden_trim_slug_rule_message( string $code ): string {
		return match ( $code ) {
			'format'    => __( 'The author URL may only contain lower-case letters, digits and single hyphens between them.', 'jpkcom-harden-trim' ),
			'length'    => __( 'The author URL must be 3 to 50 characters long.', 'jpkcom-harden-trim' ),
			'digits'    => __( 'The author URL must not consist of digits only.', 'jpkcom-harden-trim' ),
			'taken'     => __( 'Another user already has this author URL.', 'jpkcom-harden-trim' ),
			'login'     => __( 'The author URL must not be the login name of any user.', 'jpkcom-harden-trim' ),
			'own_login' => __( 'The author URL must not contain the user\'s own login name.', 'jpkcom-harden-trim' ),
			'reserved'  => __( 'This author URL is reserved by WordPress.', 'jpkcom-harden-trim' ),
			default     => __( 'This author URL is not allowed.', 'jpkcom-harden-trim' ),
		};
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_rule_message_for' ) ) {

	/**
	 * The rule message a given caller may see.
	 *
	 * A caller who cannot list users (on multisite: who is not a super admin)
	 * must not learn by exact guess whether a candidate is a login: `login`,
	 * `own_login` and `taken` all become one generic message, so a login guess
	 * looks like a public slug already in use. Other codes and privileged
	 * callers keep the specific message.
	 *
	 * @since 1.3.0
	 *
	 * @param string $code      Rule code from jpkcom_harden_trim_slug_violation().
	 * @param int    $caller_id The user who submitted the slug.
	 * @return string
	 */
	function jpkcom_harden_trim_slug_rule_message_for( string $code, int $caller_id ): string {
		if ( in_array( needle: $code, haystack: array( 'login', 'own_login', 'taken' ), strict: true ) ) {
			$privileged = is_multisite() ? is_super_admin( $caller_id ) : user_can( $caller_id, 'list_users' );

			if ( ! $privileged ) {
				return __( 'This author URL is not available.', 'jpkcom-harden-trim' );
			}
		}

		return jpkcom_harden_trim_slug_rule_message( $code );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_reveals_login' ) ) {

	/**
	 * Whether a user's nicename reveals the login.
	 *
	 * True when the nicename equals `sanitize_title( login )`, or contains it
	 * as a hyphen-segment run (login of at least 3 characters).
	 *
	 * @since 1.3.0
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	function jpkcom_harden_trim_slug_reveals_login( WP_User $user ): bool {
		$login = sanitize_title( (string) ( $user->user_login ?? '' ) );
		$slug  = (string) ( $user->user_nicename ?? '' );

		if ( '' === $login || '' === $slug ) {
			return false;
		}

		return $slug === $login || ( strlen( string: $login ) >= 3 && jpkcom_harden_trim_slug_contains_run( $slug, $login ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_random_slug' ) ) {

	/**
	 * A random author slug: a letter, then 11 characters from [a-z0-9].
	 *
	 * Checked against existing nicenames and logins by equality only. At most
	 * 5 draws; null when every one collides (practically unreachable at 36^11).
	 *
	 * @since 1.3.0
	 *
	 * @return string|null
	 */
	function jpkcom_harden_trim_random_slug(): ?string {
		$letters = 'abcdefghijklmnopqrstuvwxyz';
		$chars   = 'abcdefghijklmnopqrstuvwxyz0123456789';

		for ( $draw = 0; $draw < 5; $draw++ ) {
			$slug = $letters[ random_int( 0, 25 ) ];

			for ( $i = 0; $i < 11; $i++ ) {
				$slug .= $chars[ random_int( 0, 35 ) ];
			}

			/**
			 * Filters one random slug draw (tests use it to force collisions).
			 *
			 * @since 1.3.0
			 *
			 * @param string $slug The drawn slug.
			 */
			$slug = (string) apply_filters( 'jpkcom_harden_trim_random_slug_candidate', $slug );

			if ( ! get_user_by( 'slug', $slug ) && ! get_user_by( 'login', $slug ) ) {
				return $slug;
			}
		}

		return null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_from_name' ) ) {

	/**
	 * A slug built from the user's first and last name.
	 *
	 * @since 1.3.0
	 *
	 * @param WP_User $user User.
	 * @return string|null Null when the name gives nothing or a rule refuses it
	 *                     (which includes a result that reveals the login).
	 */
	function jpkcom_harden_trim_slug_from_name( WP_User $user ): ?string {
		$slug = sanitize_title( trim( string: (string) ( $user->first_name ?? '' ) . ' ' . (string) ( $user->last_name ?? '' ) ) );

		if ( '' === $slug || null !== jpkcom_harden_trim_slug_violation( $slug, $user ) ) {
			return null;
		}

		return $slug;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_slug_policy_cache' ) ) {

	/**
	 * Per-request memo of the slug policy, keyed by the current site.
	 *
	 * @since 1.3.0
	 *
	 * @param string                                                          $action `get`, `set` or `reset`.
	 * @param array{mode: string, self_service: bool, reason: ?string}|null $value  Value for `set`.
	 * @return array{mode: string, self_service: bool, reason: ?string}|null
	 */
	function jpkcom_harden_trim_author_slug_policy_cache( string $action = 'get', ?array $value = null ): ?array {
		static $cache = array();

		$site = function_exists( function: 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;

		if ( 'reset' === $action ) {
			$cache = array();
		} elseif ( 'set' === $action && null !== $value ) {
			$cache[ $site ] = $value;
		}

		return $cache[ $site ] ?? null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_slug_policy_reset' ) ) {

	/**
	 * Forget the memoised slug policy.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_author_slug_policy_reset(): void {
		jpkcom_harden_trim_author_slug_policy_cache( 'reset' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_author_slug_policy' ) ) {

	/**
	 * Which slug mode governs this request.
	 *
	 * Users and their slugs are network-wide, so on multisite the main site's
	 * effective `author_slugs` and `author_slug_self_service` decide for every
	 * site: when the plugin is not network-active, mode `core` with reason
	 * `network` (a site without the plugin would let users set any slug);
	 * under the kill switch mode `core` without reading the main site; else a
	 * valid plugin constant (wp-config is shared by every site) and for the
	 * rest the main site's settings, read after `switch_to_blog()`. `reason`
	 * is `main_site` when the current site is not the main site, also under
	 * the kill switch: a sub-site never decides the slug settings, so the
	 * settings page keeps them disabled and unsaved there. Network activation is read from the
	 * `active_sitewide_plugins` network option directly, so no wp-admin file
	 * is needed on the front end. Single site: the effective values, no reason.
	 * Memoised per request and site.
	 *
	 * @since 1.3.0
	 *
	 * @return array{mode: string, self_service: bool, reason: ?string}
	 */
	function jpkcom_harden_trim_author_slug_policy(): array {
		$memo = jpkcom_harden_trim_author_slug_policy_cache();

		if ( null !== $memo ) {
			return $memo;
		}

		if ( ! is_multisite() ) {
			$settings = jpkcom_harden_trim_settings();
			$policy   = array( 'mode' => (string) $settings['author_slugs'], 'self_service' => (bool) $settings['author_slug_self_service'], 'reason' => null );
		} else {
			$file    = defined( constant_name: 'JPKCOM_HARDEN_TRIM_FILE' ) ? plugin_basename( JPKCOM_HARDEN_TRIM_FILE ) : 'jpkcom-harden-trim/jpkcom-harden-trim.php';
			$network = get_site_option( 'active_sitewide_plugins', array() );

			if ( ! is_array( $network ) || ! array_key_exists( key: $file, array: $network ) ) {
				$policy = array( 'mode' => 'core', 'self_service' => false, 'reason' => 'network' );
			} elseif ( jpkcom_harden_trim_kill_switch() ) {
				// Nothing acts, so the main site's values are not read; a sub-site still never decides.
				$policy = array( 'mode' => 'core', 'self_service' => false, 'reason' => (int) get_current_blog_id() === (int) get_main_site_id() ? null : 'main_site' );
			} else {
				$mode_constant = jpkcom_harden_trim_constant_state( 'author_slugs' );
				$self_constant = jpkcom_harden_trim_constant_state( 'author_slug_self_service' );
				$main          = (int) get_main_site_id();
				$on_main       = (int) get_current_blog_id() === $main;
				$values        = array();

				if ( ! $mode_constant['valid'] || ! $self_constant['valid'] ) {
					if ( $on_main ) {
						$values = jpkcom_harden_trim_settings();
					} else {
						// The settings cache is keyed by blog id: the main site's entry is
						// computed under its own key and this site's entry stays untouched.
						switch_to_blog( $main );

						try {
							$values = jpkcom_harden_trim_settings();
						} finally {
							restore_current_blog();
						}
					}
				}

				$policy = array(
					'mode'         => (string) ( $mode_constant['valid'] ? $mode_constant['value'] : ( $values['author_slugs'] ?? 'core' ) ),
					'self_service' => (bool) ( $self_constant['valid'] ? $self_constant['value'] : ( $values['author_slug_self_service'] ?? false ) ),
					'reason'       => $on_main ? null : 'main_site',
				);
			}
		}

		jpkcom_harden_trim_author_slug_policy_cache( 'set', $policy );

		return $policy;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_revealing_slug_ids' ) ) {

	/**
	 * The users whose author URL reveals their login.
	 *
	 * Queries over every user of the network (`blog_id` 0; on a single site
	 * every user), limited to the three columns the test needs, so no user
	 * meta is primed, in pages of 200 (a large site is never loaded at once).
	 * Placeholders are skipped (one meta query, only when something reveals).
	 *
	 * @since 1.3.0
	 *
	 * @return int[]
	 */
	function jpkcom_harden_trim_revealing_slug_ids(): array {
		$per_page = 200;
		$ids      = array();

		for ( $page = 1; ; $page++ ) {
			$rows = get_users(
				array(
					'blog_id' => 0,
					'fields'  => array( 'ID', 'user_login', 'user_nicename' ),
					'number'  => $per_page,
					'paged'   => $page,
					'orderby' => 'ID',
				)
			);

			foreach ( $rows as $row ) {
				$id = (int) ( $row->ID ?? 0 );

				if ( $id > 0 && jpkcom_harden_trim_slug_reveals_login_text( (string) ( $row->user_nicename ?? '' ), (string) ( $row->user_login ?? '' ) ) ) {
					$ids[] = $id;
				}
			}

			if ( count( $rows ) < $per_page ) {
				break;
			}
		}

		if ( array() === $ids ) {
			return array();
		}

		// One meta query for every placeholder of the network, not one read per revealing user.
		$placeholders = jpkcom_harden_trim_placeholder_ids();

		return array_values( array_diff( $ids, $placeholders ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_count_revealing_slugs' ) ) {

	/**
	 * How many users have an author URL that reveals their login.
	 *
	 * @since 1.3.0
	 *
	 * @return int
	 */
	function jpkcom_harden_trim_count_revealing_slugs(): int {
		return count( jpkcom_harden_trim_revealing_slug_ids() );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_protect_all_slugs' ) ) {

	/**
	 * Give every user whose author URL reveals the login a random one.
	 *
	 * The bulk action of the settings page and `wp harden-trim slug
	 * protect-all`. The caller checks the policy, the pause and the kill
	 * switch first. Every revealing, non-placeholder user gets a random slug
	 * through wp_update_user().
	 *
	 * With `$seconds` it stops once that much time has passed (at least one
	 * user is handled) and reports how many are left. The next run starts with
	 * those: a changed user no longer reveals the login.
	 *
	 * @since 1.3.0
	 * @since 1.4.2 The `$seconds` parameter and `left`.
	 *
	 * @param float|null $seconds Time budget, null for none (WP-CLI).
	 * @return array{done: int, failed: list<string>, left: int} Changed count, `user:<id>` of those that could not be changed, users not reached.
	 */
	function jpkcom_harden_trim_protect_all_slugs( ?float $seconds = null ): array {
		$start  = microtime( as_float: true );
		$done   = 0;
		$failed = array();
		$ids    = jpkcom_harden_trim_revealing_slug_ids();

		foreach ( $ids as $id ) {
			if ( null !== $seconds && $done + count( $failed ) > 0 && microtime( as_float: true ) - $start >= $seconds ) {
				break;
			}

			$slug = jpkcom_harden_trim_random_slug();

			if ( null !== $slug && ! is_wp_error( wp_update_user( array( 'ID' => $id, 'user_nicename' => $slug ) ) ) ) {
				++$done;
			} else {
				$failed[] = 'user:' . $id;
			}
		}

		return array( 'done' => $done, 'failed' => $failed, 'left' => count( $ids ) - $done - count( $failed ) );
	}

}
