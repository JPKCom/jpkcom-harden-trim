<?php
/**
 * User, user meta, site transient and network stubs for the author-protection
 * tests (archive, slugs, placeholders, CLI).
 *
 * Storage: $GLOBALS['jht_users'] (id => row with user_login, user_nicename,
 * display_name, user_email, user_pass, first_name, last_name, nickname,
 * description, roles) and $GLOBALS['jht_usermeta'] (id => key => value; the
 * per-site user options live under "wp_" + name for blog 1 and single
 * site, "wp_{blog}_" + name for other blogs). Only as faithful to core as the tests need.
 *
 * Capabilities: current_user_can() reads $GLOBALS['jht_caps'] (capability =>
 * bool); user_can() reads $GLOBALS['jht_user_caps'][ id ] when set, else the
 * same map.
 *
 * Network: $GLOBALS['jht_network'] = array( 'sitewide' => list of plugin
 * files, 'sites' => id => list of plugin files ) feeds get_site_option(
 * 'active_sitewide_plugins' ), get_sites() and get_blog_option( ..,
 * 'active_plugins' ).
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if ( ! defined( constant_name: 'HOUR_IN_SECONDS' ) ) {
	define( constant_name: 'HOUR_IN_SECONDS', value: 3600 );
}

if ( ! class_exists( class: 'JHT_User' ) ) {
	/** A WP_User that carries the users-table row as properties. */
	#[\AllowDynamicProperties]
	class JHT_User extends WP_User {
		/**
		 * @param int                 $id  User ID.
		 * @param array<string,mixed> $row Stored row.
		 */
		public function __construct( int $id, array $row ) {
			parent::__construct( $id, (array) ( $row['roles'] ?? array() ) );
			foreach ( $row as $key => $value ) {
				if ( 'roles' !== $key ) {
					$this->$key = $value;
				}
			}
		}
	}
}

/**
 * Reset users, user meta, post counts, transients, network and call logs.
 *
 * Does not touch $GLOBALS['jht_caps'] or the current blog id.
 *
 * @return void
 */
function jht_reset_users(): void {
	$GLOBALS['jht_users']           = array();
	$GLOBALS['jht_usermeta']        = array();
	$GLOBALS['jht_post_counts']     = array();
	$GLOBALS['jht_user_caps']       = array();
	$GLOBALS['jht_site_transients'] = array();
	$GLOBALS['jht_network']         = array( 'sitewide' => array(), 'sites' => array() );
	$GLOBALS['jht_deleted_users']   = array();
	$GLOBALS['jht_wpmu_deleted']    = array();
	$GLOBALS['jht_wpdb_updates']    = array();
	$GLOBALS['jht_cleaned_users']   = array();
	$GLOBALS['jht_next_user_id']    = 100;
	$GLOBALS['jht_blog_stack']      = array();
	$GLOBALS['jht_switch_log']      = array();
	$GLOBALS['jht_nonmembers']      = array();
	$GLOBALS['jht_added_to_blog']   = array();
	$GLOBALS['jht_user_queries']    = array();
	$GLOBALS['jht_get_users_args']  = array();
	if ( ! isset( $GLOBALS['wpdb'] ) ) {
		$GLOBALS['wpdb'] = new JhtWpdbPrefix();
	}
}

/**
 * Add a user to the store and return the ID.
 *
 * @param array<string,mixed> $row Fields; user_login is required, ID optional.
 * @return int
 */
function jht_add_user( array $row ): int {
	$id = (int) ( $row['ID'] ?? $GLOBALS['jht_next_user_id']++ );
	unset( $row['ID'] );
	$login = (string) $row['user_login'];

	$GLOBALS['jht_users'][ $id ] = array_merge(
		array(
			'user_login'    => $login,
			'user_nicename' => sanitize_title( $login ),
			'display_name'  => $login,
			'user_email'    => $login . '@example.test',
			'user_pass'     => 'hash',
			'first_name'    => '',
			'last_name'     => '',
			'nickname'      => $login,
			'description'   => '',
			'roles'         => array( 'subscriber' ),
		),
		$row
	);

	return $id;
}

/**
 * The per-site key prefix of the current stub blog.
 *
 * @return string
 */
function jht_blog_prefix( ?int $blog_id = null ): string {
	// Core: the bare base prefix on a single site and for blog 1, wp_{id}_ for other blogs (class-wpdb.php).
	$blog = $blog_id ?? (int) ( $GLOBALS['jht_state']['blog_id'] ?? 1 );
	return $blog > 1 ? 'wp_' . $blog . '_' : 'wp_';
}

// Read stubs.

if ( ! function_exists( function: 'get_userdata' ) ) {
	function get_userdata( $user_id ) {
		$user_id = (int) $user_id;
		return isset( $GLOBALS['jht_users'][ $user_id ] ) ? new JHT_User( $user_id, $GLOBALS['jht_users'][ $user_id ] ) : false;
	}
}

if ( ! function_exists( function: 'get_user_by' ) ) {
	function get_user_by( string $field, $value ) {
		$column = array( 'slug' => 'user_nicename', 'login' => 'user_login', 'email' => 'user_email' )[ $field ] ?? null;

		if ( 'id' === $field ) {
			return get_userdata( $value );
		}

		foreach ( $GLOBALS['jht_users'] as $id => $row ) {
			// MySQL's default collation compares login, nicename and e-mail case-insensitively.
			if ( null !== $column && 0 === strcasecmp( string1: (string) $value, string2: (string) $row[ $column ] ) ) {
				return new JHT_User( $id, $row );
			}
		}

		return false;
	}
}

if ( ! function_exists( function: 'username_exists' ) ) {
	function username_exists( $username ) {
		$user = get_user_by( 'login', $username );
		return $user ? $user->ID : null;
	}
}

if ( ! function_exists( function: 'get_user_meta' ) ) {
	function get_user_meta( int $user_id, string $key = '', bool $single = false ) {
		$GLOBALS['jht_meta_reads'] = (int) ( $GLOBALS['jht_meta_reads'] ?? 0 ) + 1;
		$meta = $GLOBALS['jht_usermeta'][ $user_id ] ?? array();

		if ( array_key_exists( key: $key, array: $meta ) ) {
			return $single ? $meta[ $key ] : array( $meta[ $key ] );
		}

		// Profile fields core keeps in user meta live in the row here.
		if ( in_array( needle: $key, haystack: array( 'first_name', 'last_name', 'nickname', 'description' ), strict: true ) && isset( $GLOBALS['jht_users'][ $user_id ] ) ) {
			$value = $GLOBALS['jht_users'][ $user_id ][ $key ] ?? '';
			return $single ? $value : array( $value );
		}

		return $single ? '' : array();
	}
}

if ( ! function_exists( function: 'get_user_option' ) ) {
	function get_user_option( string $option, $user = 0 ) {
		$user_id = is_object( $user ) ? (int) $user->ID : (int) $user;
		// Core: an empty user means the current user (user.php get_user_option()).
		if ( empty( $user_id ) ) {
			$user_id = (int) ( $GLOBALS['jht_user_id'] ?? 0 );
		}
		$meta = $GLOBALS['jht_usermeta'][ $user_id ] ?? array();

		foreach ( array( jht_blog_prefix() . $option, $option ) as $key ) {
			if ( array_key_exists( key: $key, array: $meta ) ) {
				return $meta[ $key ];
			}
		}

		return false;
	}
}

if ( ! function_exists( function: 'jht_filter_user_ids' ) ) {
	/**
	 * The filtering of get_users() / WP_User_Query, without paging.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return list<int>
	 */
	function jht_filter_user_ids( array $args ): array {
		$out = array();

		foreach ( $GLOBALS['jht_users'] as $id => $row ) {
			if ( isset( $args['include'] ) && ! in_array( needle: $id, haystack: array_map( 'intval', (array) $args['include'] ), strict: true ) ) {
				continue;
			}
			if ( isset( $args['exclude'] ) && in_array( needle: $id, haystack: array_map( 'intval', (array) $args['exclude'] ), strict: true ) ) {
				continue;
			}
			if ( ! empty( $args['has_published_posts'] ) && (int) ( $GLOBALS['jht_post_counts'][ $id ] ?? 0 ) < 1 ) {
				continue;
			}
			if ( isset( $args['capability'] ) && ! user_can( $id, (string) $args['capability'] ) ) {
				continue;
			}
			if ( isset( $args['search'] ) && '' !== trim( string: (string) $args['search'], characters: '*' ) ) {
				$needle = strtolower( string: trim( string: (string) $args['search'], characters: '*' ) );
				$row    = $GLOBALS['jht_users'][ $id ];
				if ( ! str_contains( haystack: strtolower( string: $row['user_login'] . ' ' . $row['display_name'] ), needle: $needle ) ) {
					continue;
				}
			}
			if ( isset( $args['meta_key'] ) ) {
				$meta = $GLOBALS['jht_usermeta'][ $id ] ?? array();
				if ( ! array_key_exists( key: $args['meta_key'], array: $meta ) ) {
					continue;
				}
				if ( isset( $args['meta_value'] ) && (string) $meta[ $args['meta_key'] ] !== (string) $args['meta_value'] ) {
					continue;
				}
			}
			$out[] = $id;
		}

		return $out;
	}
}

if ( ! function_exists( function: 'get_users' ) ) {
	function get_users( array $args = array() ): array {
		$GLOBALS['jht_get_users_calls']  = (int) ( $GLOBALS['jht_get_users_calls'] ?? 0 ) + 1;
		$GLOBALS['jht_get_users_args'][] = $args;
		$out                             = jht_filter_user_ids( $args );

		if ( isset( $args['number'] ) && (int) $args['number'] > 0 ) {
			$out = array_slice( array: $out, offset: ( max( 1, (int) ( $args['paged'] ?? 1 ) ) - 1 ) * (int) $args['number'], length: (int) $args['number'] );
		}

		if ( 'ids' === ( $args['fields'] ?? 'all' ) ) {
			// Core's get_col() returns numeric strings.
			return array_map( 'strval', $out );
		}

		return array_map( static fn( int $id ) => new JHT_User( $id, $GLOBALS['jht_users'][ $id ] ), $out );
	}
}

if ( ! class_exists( class: 'WP_User_Query' ) ) {
	/** WP_User_Query stub: number/paged, get_total() counts the unpaged match. */
	class WP_User_Query {
		/** @var list<JHT_User> */
		private array $results = array();
		private int $total     = 0;

		/** @param array<string,mixed> $args Query args. */
		public function __construct( array $args = array() ) {
			$GLOBALS['jht_user_queries'][] = $args;
			$ids                           = jht_filter_user_ids( $args );
			$this->total                   = count( $ids );

			if ( isset( $args['number'] ) && (int) $args['number'] > 0 ) {
				$ids = array_slice( array: $ids, offset: ( max( 1, (int) ( $args['paged'] ?? 1 ) ) - 1 ) * (int) $args['number'], length: (int) $args['number'] );
			}

			$this->results = array_map( static fn( int $id ) => new JHT_User( $id, $GLOBALS['jht_users'][ $id ] ), $ids );
		}

		/** @return list<JHT_User> */
		public function get_results(): array {
			return $this->results;
		}

		public function get_total(): int {
			return $this->total;
		}
	}
}

if ( ! class_exists( class: 'JhtWpdbPrefix' ) ) {
	/** Minimal $wpdb: the per-site prefix and the users table update. */
	class JhtWpdbPrefix {
		public string $users = 'wp_users';

		public function get_blog_prefix( ?int $blog_id = null ): string {
			return jht_blog_prefix( $blog_id );
		}

		/**
		 * Update rows of the users table (the only table the stub knows).
		 *
		 * @param string              $table Table name.
		 * @param array<string,mixed> $data  Columns.
		 * @param array<string,mixed> $where Match, by ID.
		 * @return int|false Rows changed.
		 */
		public function update( string $table, array $data, array $where ): int|false {
			if ( ! empty( $GLOBALS['jht_wpdb_fail'] ) ) {
				return false;
			}

			$GLOBALS['jht_wpdb_updates'][] = array( $table, $data, $where );
			$id                            = (int) ( $where['ID'] ?? 0 );

			if ( $table !== $this->users || ! isset( $GLOBALS['jht_users'][ $id ] ) ) {
				return 0;
			}

			$GLOBALS['jht_users'][ $id ] = array_merge( $GLOBALS['jht_users'][ $id ], $data );

			return 1;
		}
	}
}

if ( ! function_exists( function: 'is_user_member_of_blog' ) ) {
	function is_user_member_of_blog( $user_id = 0, $blog_id = 0 ): bool {
		$user_id = (int) $user_id;
		return isset( $GLOBALS['jht_users'][ $user_id ] ) && ! in_array( needle: $user_id, haystack: (array) ( $GLOBALS['jht_nonmembers'] ?? array() ), strict: true );
	}
}

if ( ! function_exists( function: 'add_user_to_blog' ) ) {
	function add_user_to_blog( $blog_id, $user_id, $role ) {
		$GLOBALS['jht_added_to_blog'][] = array( (int) $blog_id, (int) $user_id, (string) $role );
		$GLOBALS['jht_nonmembers']      = array_values( array: array_diff( (array) ( $GLOBALS['jht_nonmembers'] ?? array() ), array( (int) $user_id ) ) );
		return true;
	}
}

if ( ! function_exists( function: 'cache_users' ) ) {
	function cache_users( array $user_ids ): void {
		$GLOBALS['jht_cache_users_calls'][] = array_values( array: $user_ids );
	}
}

if ( ! function_exists( function: 'count_user_posts' ) ) {
	function count_user_posts( $user_id, $post_type = 'post', $public_only = false ): string {
		return (string) ( $GLOBALS['jht_post_counts'][ (int) $user_id ] ?? 0 );
	}
}

if ( ! function_exists( function: 'user_can' ) ) {
	function user_can( $user, string $capability, ...$args ): bool {
		$id = is_object( $user ) ? (int) $user->ID : (int) $user;

		if ( isset( $GLOBALS['jht_user_caps'][ $id ] ) ) {
			return ! empty( $GLOBALS['jht_user_caps'][ $id ][ $capability ] );
		}

		return ! empty( $GLOBALS['jht_caps'][ $capability ] );
	}
}

if ( ! function_exists( function: 'current_user_can' ) ) {
	function current_user_can( string $capability, ...$args ): bool {
		return ! empty( $GLOBALS['jht_caps'][ $capability ] );
	}
}

// Write stubs.

if ( ! function_exists( function: 'update_user_meta' ) ) {
	function update_user_meta( int $user_id, string $key, $value ): bool {
		$GLOBALS['jht_usermeta'][ $user_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( function: 'delete_user_meta' ) ) {
	function delete_user_meta( int $user_id, string $key ): bool {
		unset( $GLOBALS['jht_usermeta'][ $user_id ][ $key ] );
		return true;
	}
}

if ( ! function_exists( function: 'update_user_option' ) ) {
	function update_user_option( int $user_id, string $name, $value, bool $is_global = false ): bool {
		$GLOBALS['jht_usermeta'][ $user_id ][ ( $is_global ? '' : jht_blog_prefix() ) . $name ] = $value;
		return true;
	}
}

if ( ! function_exists( function: 'delete_user_option' ) ) {
	function delete_user_option( int $user_id, string $name, bool $is_global = false ): bool {
		unset( $GLOBALS['jht_usermeta'][ $user_id ][ ( $is_global ? '' : jht_blog_prefix() ) . $name ] );
		return true;
	}
}

if ( ! function_exists( function: 'jht_derive_nicename' ) ) {
	/**
	 * Core's wp_insert_user() nicename: the sanitised raw value, else the login
	 * (50 characters), through sanitize_title(), then the "-2" uniqueness suffix
	 * (user.php:2373-2412) before wp_pre_insert_user_data runs.
	 *
	 * @param array<string,mixed> $userdata Raw data.
	 * @param string              $login    Sanitised login.
	 * @return string
	 */
	function jht_derive_nicename( array $userdata, string $login ): string {
		$nicename = ! empty( $userdata['user_nicename'] ) ? sanitize_user( (string) $userdata['user_nicename'], true ) : mb_substr( $login, 0, 50 );
		$nicename = sanitize_title( $nicename );
		$candidate = $nicename;

		for ( $suffix = 2; false !== get_user_by( 'slug', $candidate ); ++$suffix ) {
			$candidate = mb_substr( $nicename, 0, 49 - strlen( (string) $suffix ) ) . '-' . $suffix;
		}

		return $candidate;
	}
}

if ( ! class_exists( class: 'WP_REST_Request' ) ) {
	/**
	 * Minimal request: method, route and the parameters by source; get_param()
	 * follows core's precedence (JSON body, form body for POST/PUT/PATCH/DELETE,
	 * query string, URL parameters; null counts as absent).
	 */
	class WP_REST_Request {
		/**
		 * @param array<string,mixed> $params Query-string parameters.
		 * @param array<string,mixed> $json   JSON body parameters.
		 * @param array<string,mixed> $body   Form body parameters.
		 * @param array<string,mixed> $url    URL parameters.
		 */
		public function __construct(
			private string $method = 'GET',
			private string $route = '',
			private array $params = array(),
			private array $json = array(),
			private array $body = array(),
			private array $url = array()
		) {
		}

		public function get_method(): string {
			return $this->method;
		}

		public function get_route(): string {
			return $this->route;
		}

		public function get_param( string $key ): mixed {
			$order = array( $this->json );

			if ( in_array( $this->method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
				$order[] = $this->body;
			}

			$order[] = $this->params;
			$order[] = $this->url;

			foreach ( $order as $source ) {
				if ( isset( $source[ $key ] ) ) {
					return $source[ $key ];
				}
			}

			return null;
		}
	}
}

if ( ! function_exists( function: 'wp_insert_user' ) ) {
	/**
	 * Insert (no ID) or update (with ID) a user; applies wp_pre_insert_user_data.
	 *
	 * @param array<string,mixed> $userdata Fields.
	 * @return int|WP_Error
	 */
	function wp_insert_user( $userdata ) {
		$userdata = (array) $userdata;

		if ( ! empty( $userdata['ID'] ) ) {
			return wp_update_user( $userdata );
		}

		$login = sanitize_user( (string) ( $userdata['user_login'] ?? '' ), true );

		if ( '' === $login ) {
			return new WP_Error( 'empty_user_login', 'Cannot create a user with an empty login name.' );
		}
		if ( username_exists( $login ) ) {
			return new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
		}

		$data = array(
			// Core hashes before wp_pre_insert_user_data; only a filter can store a raw value.
			'user_pass'     => 'hashed:' . (string) ( $userdata['user_pass'] ?? '' ),
			'user_email'    => (string) ( $userdata['user_email'] ?? '' ),
			'user_nicename' => jht_derive_nicename( $userdata, $login ),
			'display_name'  => (string) ( $userdata['display_name'] ?? $login ),
			'user_login'    => $login,
		);

		$filtered = apply_filters( 'wp_pre_insert_user_data', $data, false, null, $userdata );
		$data     = is_array( $filtered ) ? $filtered : $data;

		$id = jht_add_user(
			array_merge(
				$data,
				array(
					'first_name'  => (string) ( $userdata['first_name'] ?? '' ),
					'last_name'   => (string) ( $userdata['last_name'] ?? '' ),
					'nickname'    => (string) ( $userdata['nickname'] ?? $login ),
					'description' => (string) ( $userdata['description'] ?? '' ),
					'roles'       => array_key_exists( key: 'role', array: $userdata ) ? ( '' === $userdata['role'] ? array() : array( (string) $userdata['role'] ) ) : array( 'subscriber' ),
				)
			)
		);

		do_action( 'user_register', $id, $userdata );

		return $id;
	}
}

if ( ! function_exists( function: 'wp_update_user' ) ) {
	/**
	 * Update a user; applies wp_pre_insert_user_data with ( data, true, id, userdata ).
	 *
	 * @param array<string,mixed> $userdata Fields, with ID.
	 * @return int|WP_Error
	 */
	function wp_update_user( $userdata ) {
		$userdata = (array) $userdata;
		$id       = (int) ( $userdata['ID'] ?? 0 );

		if ( ! isset( $GLOBALS['jht_users'][ $id ] ) ) {
			return new WP_Error( 'invalid_user_id', 'Invalid user ID.' );
		}

		// Core merges the stored row with the caller's data (wp_update_user) and
		// passes that merged array on; user_login is part of an insert only.
		$old      = get_userdata( $id );
		$userdata = array_merge( array_diff_key( $GLOBALS['jht_users'][ $id ], array( 'roles' => 1 ) ), $userdata );
		$data     = array();
		foreach ( array( 'user_pass', 'user_email', 'user_nicename', 'display_name' ) as $column ) {
			$data[ $column ] = (string) $userdata[ $column ];
		}

		$filtered = apply_filters( 'wp_pre_insert_user_data', $data, true, $id, $userdata );
		$data     = is_array( $filtered ) ? $filtered : $data;

		$GLOBALS['jht_users'][ $id ] = array_merge( $GLOBALS['jht_users'][ $id ], $data );

		foreach ( array( 'first_name', 'last_name', 'nickname', 'description' ) as $field ) {
			$GLOBALS['jht_users'][ $id ][ $field ] = (string) $userdata[ $field ];
		}
		if ( array_key_exists( key: 'role', array: $userdata ) ) {
			$GLOBALS['jht_users'][ $id ]['roles'] = '' === $userdata['role'] ? array() : array( (string) $userdata['role'] );
		}

		do_action( 'profile_update', $id, $old, $userdata );

		return $id;
	}
}

if ( ! function_exists( function: 'wp_delete_user' ) ) {
	function wp_delete_user( int $id, $reassign = null ): bool {
		if ( ! isset( $GLOBALS['jht_users'][ $id ] ) ) {
			return false;
		}
		$GLOBALS['jht_deleted_users'][] = $id;
		unset( $GLOBALS['jht_users'][ $id ], $GLOBALS['jht_usermeta'][ $id ] );
		return true;
	}
}

if ( ! function_exists( function: 'wpmu_delete_user' ) ) {
	function wpmu_delete_user( int $id ): bool {
		$GLOBALS['jht_wpmu_deleted'][] = $id;
		return wp_delete_user( $id );
	}
}

if ( ! function_exists( function: 'clean_user_cache' ) ) {
	function clean_user_cache( $user ): void {
		$GLOBALS['jht_cleaned_users'][] = is_object( $user ) ? (int) $user->ID : (int) $user;
	}
}

// Sanitising.

if ( ! function_exists( function: 'wp_parse_id_list' ) ) {
	/** Core: a list or a comma/whitespace separated string to unique absint IDs. */
	function wp_parse_id_list( $input_list ): array {
		$list = is_array( $input_list ) ? $input_list : preg_split( '/[\s,]+/', (string) $input_list, -1, PREG_SPLIT_NO_EMPTY );

		return array_values( array_unique( array_map( 'absint', $list ) ) );
	}
}

if ( ! function_exists( function: 'absint' ) ) {
	function absint( $maybeint ): int {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( function: 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ): string {
		return trim( string: strip_tags( string: (string) $str ) );
	}
}

if ( ! function_exists( function: 'sanitize_title' ) ) {
	function sanitize_title( $title ): string {
		return trim( string: (string) preg_replace( '/[^a-z0-9_\-]+/', '-', strtolower( string: strip_tags( string: (string) $title ) ) ), characters: '-' );
	}
}

if ( ! function_exists( function: 'sanitize_title_for_query' ) ) {
	function sanitize_title_for_query( $title ): string {
		$GLOBALS['jht_stfq_calls'][] = (string) $title;
		return sanitize_title( $title );
	}
}

if ( ! function_exists( function: 'sanitize_user' ) ) {
	function sanitize_user( $username, $strict = false ): string {
		$username = trim( string: strip_tags( string: (string) $username ) );
		$username = (string) preg_replace( '|%([a-fA-F0-9][a-fA-F0-9])|', '', $username );

		if ( $strict ) {
			$username = (string) preg_replace( '|[^a-z0-9 _.\-@]|i', '', $username );
		}

		return trim( string: (string) preg_replace( '|\s+|', ' ', $username ) );
	}
}

// Site transients and the network.

if ( ! function_exists( function: 'get_site_transient' ) ) {
	function get_site_transient( string $transient ) {
		$GLOBALS['jht_site_transient_reads'][] = $transient;
		return $GLOBALS['jht_site_transients'][ $transient ]['value'] ?? false;
	}
}

if ( ! function_exists( function: 'set_site_transient' ) ) {
	function set_site_transient( string $transient, $value, int $expiration = 0 ): bool {
		$GLOBALS['jht_site_transients'][ $transient ] = array( 'value' => $value, 'expiration' => $expiration );
		$GLOBALS['jht_site_transient_log'][]          = array( 'set', $transient );
		return true;
	}
}

if ( ! function_exists( function: 'delete_site_transient' ) ) {
	function delete_site_transient( string $transient ): bool {
		$existed = isset( $GLOBALS['jht_site_transients'][ $transient ] );
		unset( $GLOBALS['jht_site_transients'][ $transient ] );
		$GLOBALS['jht_site_transient_log'][] = array( 'delete', $transient );
		return $existed;
	}
}

if ( ! function_exists( function: 'get_site_option' ) ) {
	function get_site_option( string $option, $default = false ) {
		if ( 'active_sitewide_plugins' === $option ) {
			return array_fill_keys( (array) ( $GLOBALS['jht_network']['sitewide'] ?? array() ), 1700000000 );
		}
		return $default;
	}
}

if ( ! function_exists( function: 'get_blog_option' ) ) {
	function get_blog_option( int $blog_id, string $option, $default = false ) {
		if ( 'active_plugins' === $option ) {
			$GLOBALS['jht_blog_option_reads'][] = $blog_id;
			return (array) ( $GLOBALS['jht_network']['sites'][ $blog_id ] ?? array() );
		}
		return $default;
	}
}

if ( ! function_exists( function: 'get_sites' ) ) {
	function get_sites( $args = array() ): array {
		$GLOBALS['jht_get_sites_scan'][] = $args;
		return array_keys( array: (array) ( $GLOBALS['jht_network']['sites'] ?? array() ) );
	}
}

// Multisite switching: main site id, a blog stack, the rewrite object.

if ( ! function_exists( function: 'get_main_site_id' ) ) {
	function get_main_site_id(): int {
		return (int) ( $GLOBALS['jht_state']['main_site'] ?? 1 );
	}
}

if ( ! function_exists( function: 'switch_to_blog' ) ) {
	function switch_to_blog( int $blog_id ): bool {
		$GLOBALS['jht_blog_stack'][] = (int) ( $GLOBALS['jht_state']['blog_id'] ?? 1 );
		$GLOBALS['jht_switch_log'][] = $blog_id;
		jht_switch_site( $blog_id );
		return true;
	}
}

if ( ! function_exists( function: 'restore_current_blog' ) ) {
	function restore_current_blog(): bool {
		$back = array_pop( array: $GLOBALS['jht_blog_stack'] );
		if ( null === $back ) {
			return false;
		}
		jht_switch_site( (int) $back );
		return true;
	}
}

if ( ! class_exists( class: 'JhtRewrite' ) ) {
	/** WP_Rewrite stub: the author base and, like core 7.2, a random base. */
	class JhtRewrite {
		public string $author_base = 'author';

		public function get_random_base(): string {
			return (string) ( $GLOBALS['jht_random_base'] ?? 'random' );
		}
	}
}

jht_reset_users();
