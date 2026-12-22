<?php
/**
 * WP-CLI commands for the author protection data
 *
 * `wp harden-trim placeholder|byline|archive|slug`. Like cli.php they run the
 * settings page's and the profile field's own functions and never re-derive a
 * rule: placeholders through jpkcom_harden_trim_save_placeholder() and
 * jpkcom_harden_trim_delete_placeholder(), the per-site mapping and archive
 * override through jpkcom_harden_trim_apply_byline() and
 * jpkcom_harden_trim_apply_archive_override(), slugs through
 * jpkcom_harden_trim_slug_violation() and the generators of
 * authors-slugs.php, the bulk action through jpkcom_harden_trim_protect_all_slugs().
 *
 * Stricter than the form: a refusal writes nothing and names the rule or the
 * switch. A command that writes is refused while the feature is paused for
 * ActivityPub, while the kill switch is on, and while the key that governs it
 * is off; reads (list, get, audit) always work. `placeholder delete` is a
 * clean-up and follows the pause only. The CLI has no current user, so
 * capability checks do not apply; the network-wide rules do (slug commands on
 * multisite need the plugin to be network-active, the main site's policy
 * decides, a mapped placeholder is never deleted). The slug rule messages are
 * the specific ones (the genericised wording of REST and the profile does not
 * apply to an operator).
 *
 * Output is English, no gettext. Per site through the global --url.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_cli_authors_guard' ) ) {

	/**
	 * Refuse a command that must not run now, with `WP_CLI::error()`.
	 *
	 * Order: kill switch, ActivityPub pause, the governing key. `$governing`
	 * is `byline_placeholders`, `author_archives` or `author_slugs`
	 * (the last follows the multisite policy: not network-active is refused
	 * with its own reason); '' checks the pause only.
	 *
	 * @since 1.3.0
	 *
	 * @param string $governing Governing settings key, or ''.
	 * @param bool   $kill      Whether the kill switch refuses this command.
	 * @return void
	 */
	function jpkcom_harden_trim_cli_authors_guard( string $governing = '', bool $kill = true ): void {
		if ( $kill && jpkcom_harden_trim_kill_switch() ) {
			WP_CLI::error( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL is set: author protection is off on this site; nothing was changed.' );
		}

		if ( jpkcom_harden_trim_authors_paused() ) {
			WP_CLI::error( 'ActivityPub found; the authors feature is paused.' );
		}

		if ( 'byline_placeholders' === $governing && true !== ( jpkcom_harden_trim_settings()['byline_placeholders'] ?? false ) ) {
			WP_CLI::error( 'byline_placeholders is off; enable it with: wp harden-trim set byline_placeholders true' );
		}

		if ( 'author_archives' === $governing && 'restricted' !== ( jpkcom_harden_trim_settings()['author_archives'] ?? 'core' ) ) {
			WP_CLI::error( 'author_archives is off; enable it with: wp harden-trim set author_archives restricted' );
		}

		if ( 'author_slugs' === $governing ) {
			$policy = jpkcom_harden_trim_author_slug_policy();

			if ( 'network' === $policy['reason'] ) {
				WP_CLI::error( 'Author URL protection needs the plugin to be network-active; nothing was changed.' );
			}

			if ( 'protected' !== $policy['mode'] ) {
				WP_CLI::error( 'author_slugs is off; enable it with: wp harden-trim set author_slugs protected' . ( 'main_site' === $policy['reason'] ? ' (the main site decides: use --url of the main site)' : '' ) );
			}
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_cli_user' ) ) {

	/**
	 * Resolve a user the way WP-CLI's own user fetcher does.
	 *
	 * A numeric argument is an ID only (no fallback to a login that merely
	 * looks like a number); an e-mail address is tried as e-mail, then as
	 * login; anything else is a login.
	 *
	 * @since 1.3.0
	 *
	 * @param string $ident ID, e-mail or login.
	 * @return WP_User
	 */
	function jpkcom_harden_trim_cli_user( string $ident ): WP_User {
		if ( is_numeric( $ident ) ) {
			$user = get_user_by( 'id', (int) $ident );
		} elseif ( is_email( $ident ) ) {
			$user = get_user_by( 'email', $ident );

			if ( ! $user ) {
				$user = get_user_by( 'login', $ident );
			}
		} else {
			$user = get_user_by( 'login', $ident );
		}

		if ( ! $user instanceof WP_User ) {
			WP_CLI::error( "Invalid user ID, email or login: '{$ident}'." );
		}

		return $user;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_cli_placeholder' ) ) {

	/**
	 * Resolve a user and require that it is a placeholder.
	 *
	 * @since 1.3.0
	 *
	 * @param string $ident ID, login or e-mail.
	 * @return WP_User
	 */
	function jpkcom_harden_trim_cli_placeholder( string $ident ): WP_User {
		$user = jpkcom_harden_trim_cli_user( $ident );

		if ( ! jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
			WP_CLI::error( "User {$user->ID} ({$user->user_login}) is not a placeholder." );
		}

		return $user;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_cli_flag_bool' ) ) {

	/**
	 * Read a boolean flag: absent is false, bare `--flag` true, `--flag=false` false.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $assoc_args Flags.
	 * @param string               $flag       Flag name.
	 * @return bool|null Null when the value is not a boolean (the caller errors).
	 */
	function jpkcom_harden_trim_cli_flag_bool( array $assoc_args, string $flag ): ?bool {
		$value = WP_CLI\Utils\get_flag_value( $assoc_args, $flag, false );

		if ( is_bool( $value ) ) {
			return $value;
		}

		return is_string( $value ) && '' !== $value ? filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) : null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_cli_flag_string' ) ) {

	/**
	 * Read a text flag; null when absent. A bare `--flag` (no value) is an error.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $assoc_args Flags.
	 * @param string               $flag       Flag name.
	 * @return string|null
	 */
	function jpkcom_harden_trim_cli_flag_string( array $assoc_args, string $flag ): ?string {
		$value = WP_CLI\Utils\get_flag_value( $assoc_args, $flag, null );

		if ( null === $value ) {
			return null;
		}

		if ( ! is_string( $value ) ) {
			WP_CLI::error( "--{$flag} needs a value." );
		}

		return $value;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_cli_slug_check' ) ) {

	/**
	 * Refuse a slug that breaks a rule, naming the code and the specific English text.
	 *
	 * @since 1.3.0
	 *
	 * @param string       $candidate Raw candidate.
	 * @param WP_User|null $user      The user it is for; null for a new account.
	 * @return void
	 */
	function jpkcom_harden_trim_cli_slug_check( string $candidate, ?WP_User $user ): void {
		$code = jpkcom_harden_trim_slug_violation( $candidate, $user );

		if ( null !== $code ) {
			WP_CLI::error( 'Author URL "' . $candidate . '" refused (' . $code . '): ' . jpkcom_harden_trim_slug_rule_message( $code ) );
		}
	}

}

if ( ! class_exists( class: 'JPKCom_Harden_Trim_Placeholder_CLI' ) ) {

	/**
	 * Manage the byline placeholders (dummy authors) of the network.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp harden-trim placeholder list
	 *     $ wp harden-trim placeholder create --display-name=Redaktion --author-page
	 *     $ wp harden-trim placeholder update 12 --author-page=false
	 *     $ wp harden-trim placeholder delete 12 --yes
	 *
	 * @since 1.3.0
	 */
	final class JPKCom_Harden_Trim_Placeholder_CLI {

		/**
		 * List the placeholders.
		 *
		 * Shows the ID, display name, author URL slug, whether this site gives
		 * the placeholder an author page, and how many users of this site are
		 * mapped to it.
		 *
		 * ## OPTIONS
		 *
		 * [--format=<format>]
		 * : Render output in a particular format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - csv
		 *   - json
		 *   - yaml
		 *   - ids
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim placeholder list --format=json
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments (none).
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function list( array $args, array $assoc_args ): void {
			$counts = jpkcom_harden_trim_placeholder_mapped_counts();
			$items  = array();

			foreach ( jpkcom_harden_trim_placeholders() as $user ) {
				$id      = (int) $user->ID;
				$items[] = array(
					'id'           => $id,
					'display_name' => (string) $user->display_name,
					'slug'         => (string) $user->user_nicename,
					'author_page'  => '1' === jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_placeholder_page' ) ? 'yes' : 'no',
					'mapped_users' => (int) ( $counts[ $id ] ?? 0 ),
				);
			}

			$format = (string) ( $assoc_args['format'] ?? 'table' );

			// WP-CLI prints `ids` with implode(): it needs the bare IDs, not rows.
			WP_CLI\Utils\format_items( $format, 'ids' === $format ? array_column( $items, 'id' ) : $items, array( 'id', 'display_name', 'slug', 'author_page', 'mapped_users' ) );
		}

		/**
		 * Create a placeholder.
		 *
		 * Needs byline_placeholders on. Without --slug a random author URL is
		 * drawn. The slug rules apply exactly as on the settings page.
		 *
		 * ## OPTIONS
		 *
		 * --display-name=<name>
		 * : The name the byline shows.
		 *
		 * [--slug=<slug>]
		 * : The author URL slug.
		 *
		 * [--bio=<bio>]
		 * : The biography text.
		 *
		 * [--author-page]
		 * : Give the placeholder a public author page on this site.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim placeholder create --display-name=Redaktion --slug=redaktion
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments (none).
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function create( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( 'byline_placeholders' );

			$name = trim( string: (string) jpkcom_harden_trim_cli_flag_string( $assoc_args, 'display-name' ) );
			$slug = trim( string: (string) jpkcom_harden_trim_cli_flag_string( $assoc_args, 'slug' ) );
			$bio  = jpkcom_harden_trim_cli_flag_string( $assoc_args, 'bio' );
			$page = jpkcom_harden_trim_cli_flag_bool( $assoc_args, 'author-page' );

			if ( '' === $name ) {
				WP_CLI::error( 'A placeholder needs a display name: --display-name=<name>.' );
			}

			if ( null === $page ) {
				WP_CLI::error( '--author-page takes true or false.' );
			}

			if ( '' !== $slug ) {
				jpkcom_harden_trim_cli_slug_check( $slug, null );
			}

			$fields = array( 'display_name' => $name, 'slug' => $slug, 'author_page' => $page );

			if ( null !== $bio ) {
				$fields['bio'] = $bio;
			}

			$id = jpkcom_harden_trim_save_placeholder( 0, $fields );

			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id->get_error_message() );
			}

			$user = get_userdata( $id );

			WP_CLI::success( "Created placeholder {$id} ({$name}) with the author URL \"" . ( $user ? $user->user_nicename : '' ) . '".' );
		}

		/**
		 * Change a placeholder.
		 *
		 * Only the given fields change. Needs byline_placeholders on.
		 *
		 * ## OPTIONS
		 *
		 * <placeholder>
		 * : Placeholder ID, login or e-mail.
		 *
		 * [--display-name=<name>]
		 * : The name the byline shows.
		 *
		 * [--slug=<slug>]
		 * : The author URL slug.
		 *
		 * [--bio=<bio>]
		 * : The biography text.
		 *
		 * [--author-page=<bool>]
		 * : Whether this site gives the placeholder a public author page (true or false).
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim placeholder update 12 --display-name="Die Redaktion"
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: the placeholder.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function update( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( 'byline_placeholders' );

			$user   = jpkcom_harden_trim_cli_placeholder( (string) ( $args[0] ?? '' ) );
			$fields = array();
			$name   = jpkcom_harden_trim_cli_flag_string( $assoc_args, 'display-name' );
			$slug   = jpkcom_harden_trim_cli_flag_string( $assoc_args, 'slug' );
			$bio    = jpkcom_harden_trim_cli_flag_string( $assoc_args, 'bio' );

			if ( null !== $name ) {
				$fields['display_name'] = $name;
			}

			if ( null !== $slug ) {
				$fields['slug'] = trim( string: $slug );

				if ( '' !== $fields['slug'] && $fields['slug'] !== (string) $user->user_nicename ) {
					jpkcom_harden_trim_cli_slug_check( $fields['slug'], $user );
				}
			}

			if ( null !== $bio ) {
				$fields['bio'] = $bio;
			}

			if ( array_key_exists( key: 'author-page', array: $assoc_args ) ) {
				$page = jpkcom_harden_trim_cli_flag_bool( $assoc_args, 'author-page' );

				if ( null === $page ) {
					WP_CLI::error( '--author-page takes true or false.' );
				}

				$fields['author_page'] = $page;
			}

			if ( array() === $fields ) {
				WP_CLI::error( 'Nothing to update: give --display-name, --slug, --bio or --author-page.' );
			}

			$result = jpkcom_harden_trim_save_placeholder( (int) $user->ID, $fields );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}

			WP_CLI::success( "Updated placeholder {$user->ID}." );
		}

		/**
		 * Delete a placeholder.
		 *
		 * Refused while any site of the network still maps a user to it.
		 *
		 * ## OPTIONS
		 *
		 * <placeholder>
		 * : Placeholder ID, login or e-mail.
		 *
		 * [--yes]
		 * : Answer yes to the confirmation.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim placeholder delete 12 --yes
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: the placeholder.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function delete( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( '', false );

			$user  = jpkcom_harden_trim_cli_placeholder( (string) ( $args[0] ?? '' ) );
			$sites = jpkcom_harden_trim_placeholder_mapped_sites( (int) $user->ID );

			if ( array() !== $sites ) {
				WP_CLI::error( "Placeholder {$user->ID} is still in use on site " . implode( separator: ', ', array: $sites ) . '; map those users to "self" or another placeholder first.' );
			}

			WP_CLI::confirm( "Delete placeholder {$user->ID} ({$user->display_name})?", $assoc_args );

			$result = jpkcom_harden_trim_delete_placeholder( (int) $user->ID );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}

			WP_CLI::success( "Deleted placeholder {$user->ID}." );
		}

	}

}

if ( ! class_exists( class: 'JPKCom_Harden_Trim_Byline_CLI' ) ) {

	/**
	 * Map users to a byline placeholder on this site.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp harden-trim byline get anna
	 *     $ wp harden-trim byline set anna 12
	 *     $ wp harden-trim byline set anna self
	 *
	 * @since 1.3.0
	 */
	final class JPKCom_Harden_Trim_Byline_CLI {

		/**
		 * Show the byline of a user on this site.
		 *
		 * Prints `self` or the placeholder ID. A mapping whose placeholder is
		 * gone is shown as stale; while byline_placeholders is off it is inactive.
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login or e-mail.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim byline get anna
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: the user.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function get( array $args, array $assoc_args ): void {
			$user = jpkcom_harden_trim_cli_user( (string) ( $args[0] ?? '' ) );
			$raw  = jpkcom_harden_trim_get_user_flag( (int) $user->ID, 'jpkcom_harden_trim_byline' );

			if ( '' === $raw ) {
				WP_CLI::line( 'self' );
				return;
			}

			$valid = 1 === preg_match( '/^[1-9][0-9]{0,9}$/', $raw ) && jpkcom_harden_trim_is_placeholder( (int) $raw ) && false !== get_userdata( (int) $raw );
			$line  = $valid ? $raw : $raw . ' (stale: not a placeholder any more; the byline is the user)';

			if ( $valid && true !== ( jpkcom_harden_trim_settings()['byline_placeholders'] ?? false ) ) {
				$line .= ' (inactive: byline_placeholders is off)';
			}

			WP_CLI::line( $line );
		}

		/**
		 * Map a user to a placeholder, or back to themself.
		 *
		 * Needs byline_placeholders on. On multisite the placeholder joins this
		 * site (empty role) when it is not a member yet.
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login or e-mail.
		 *
		 * <placeholder>
		 * : A placeholder ID, or `self` to show the user's own name.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim byline set anna 12
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: user, placeholder or self.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function set( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( 'byline_placeholders' );

			$user   = jpkcom_harden_trim_cli_user( (string) ( $args[0] ?? '' ) );
			$target = (string) ( $args[1] ?? '' );
			$id     = (int) $user->ID;

			if ( jpkcom_harden_trim_is_placeholder( $id ) ) {
				WP_CLI::error( "User {$id} is a placeholder; only real users are mapped to a placeholder." );
			}

			if ( ! jpkcom_harden_trim_user_table_eligible( $id ) ) {
				WP_CLI::error( "User {$id} is not a member of this site." );
			}

			if ( 'self' !== $target ) {
				if ( 1 !== preg_match( '/^[1-9][0-9]{0,9}$/', $target ) ) {
					WP_CLI::error( 'Give a placeholder ID or "self".' );
				}

				if ( ! jpkcom_harden_trim_is_placeholder( (int) $target ) || false === get_userdata( (int) $target ) ) {
					WP_CLI::error( "User {$target} is not a placeholder." );
				}
			}

			$outcome = jpkcom_harden_trim_apply_byline( $id, $target );

			if ( 'rejected' === $outcome ) {
				WP_CLI::error( "The byline of user {$id} could not be set to {$target}." );
			}

			WP_CLI::success( 'self' === $target ? "User {$id} appears under their own name." : "User {$id} appears under placeholder {$target}." );
		}

	}

}

if ( ! class_exists( class: 'JPKCom_Harden_Trim_Archive_CLI' ) ) {

	/**
	 * Override the author archive visibility of a user on this site.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp harden-trim archive get anna
	 *     $ wp harden-trim archive set anna public
	 *
	 * @since 1.3.0
	 */
	final class JPKCom_Harden_Trim_Archive_CLI {

		/**
		 * Show the archive override of a user and what it means now.
		 *
		 * Prints `role`, `public` or `hidden`, then whether the archive is
		 * public right now (all rules applied).
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login or e-mail.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim archive get anna
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: the user.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function get( array $args, array $assoc_args ): void {
			$user     = jpkcom_harden_trim_cli_user( (string) ( $args[0] ?? '' ) );
			$override = jpkcom_harden_trim_get_user_flag( (int) $user->ID, 'jpkcom_harden_trim_author_archive' );
			$override = in_array( needle: $override, haystack: array( 'public', 'hidden' ), strict: true ) ? $override : 'role';
			$public   = jpkcom_harden_trim_author_archive_public( $user, jpkcom_harden_trim_settings() );

			WP_CLI::line( $override . ' (the archive is ' . ( $public ? 'public' : 'hidden' ) . ' now)' );
		}

		/**
		 * Override the archive visibility of a user on this site.
		 *
		 * Needs author_archives restricted. `role` removes the override and
		 * follows the role list again.
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login or e-mail.
		 *
		 * <visibility>
		 * : `role`, `public` or `hidden`.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim archive set anna hidden
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: user, visibility.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function set( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( 'author_archives' );

			$user  = jpkcom_harden_trim_cli_user( (string) ( $args[0] ?? '' ) );
			$value = (string) ( $args[1] ?? '' );
			$id    = (int) $user->ID;

			if ( jpkcom_harden_trim_is_placeholder( $id ) ) {
				WP_CLI::error( "User {$id} is a placeholder; its archive follows the placeholder's author page (wp harden-trim placeholder update {$id} --author-page=<bool>)." );
			}

			if ( ! jpkcom_harden_trim_user_table_eligible( $id ) ) {
				WP_CLI::error( "User {$id} is not a member of this site." );
			}

			if ( ! jpkcom_harden_trim_apply_archive_override( $id, $value ) ) {
				WP_CLI::error( 'Give role, public or hidden.' );
			}

			WP_CLI::success( "The archive override of user {$id} is now {$value}." );
		}

	}

}

if ( ! class_exists( class: 'JPKCom_Harden_Trim_Slug_CLI' ) ) {

	/**
	 * Inspect and change author URL slugs (user_nicename).
	 *
	 * Slugs are network-wide. On multisite the commands that write need the
	 * plugin to be network-active; the main site's policy decides.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp harden-trim slug audit
	 *     $ wp harden-trim slug set anna --random
	 *     $ wp harden-trim slug protect-all --yes
	 *
	 * @since 1.3.0
	 */
	final class JPKCom_Harden_Trim_Slug_CLI {

		/**
		 * Show the slug of a user and whether it reveals the login.
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login or e-mail.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim slug get anna
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: the user.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function get( array $args, array $assoc_args ): void {
			$user = jpkcom_harden_trim_cli_user( (string) ( $args[0] ?? '' ) );

			WP_CLI::line( "{$user->user_login}: slug \"{$user->user_nicename}\"; reveals the login: " . ( jpkcom_harden_trim_slug_reveals_login( $user ) ? 'yes' : 'no' ) );
		}

		/**
		 * Change the slug of a user.
		 *
		 * Give exactly one of <slug>, --random or --from-name. The slug rules
		 * apply (format, length, digits, taken, login, own_login, reserved);
		 * a refusal names the rule. Needs author_slugs protected.
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login or e-mail.
		 *
		 * [<slug>]
		 * : The new slug.
		 *
		 * [--random]
		 * : Draw a random slug.
		 *
		 * [--from-name]
		 * : Build the slug from the first and last name.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim slug set anna anna-schmidt
		 *     $ wp harden-trim slug set anna --random
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments: user, optional slug.
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function set( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( 'author_slugs' );

			if ( 'main_site' === jpkcom_harden_trim_author_slug_policy()['reason'] ) {
				WP_CLI::error( 'Author URLs are network-wide and the main site decides: run slug set with --url of the main site; nothing was changed.' );
			}

			$user      = jpkcom_harden_trim_cli_user( (string) ( $args[0] ?? '' ) );
			$id        = (int) $user->ID;
			$given     = isset( $args[1] ) ? trim( string: $args[1] ) : '';
			$random    = jpkcom_harden_trim_cli_flag_bool( $assoc_args, 'random' );
			$from_name = jpkcom_harden_trim_cli_flag_bool( $assoc_args, 'from-name' );

			if ( null === $random || null === $from_name ) {
				WP_CLI::error( '--random and --from-name take no value (or true or false).' );
			}

			if ( 1 !== ( '' !== $given ? 1 : 0 ) + ( $random ? 1 : 0 ) + ( $from_name ? 1 : 0 ) ) {
				WP_CLI::error( 'Give exactly one of <slug>, --random or --from-name.' );
			}

			if ( jpkcom_harden_trim_is_placeholder( $id ) ) {
				WP_CLI::error( "User {$id} is a placeholder; change its author URL with: wp harden-trim placeholder update {$id} --slug=<slug>" );
			}

			if ( $random ) {
				$slug = jpkcom_harden_trim_random_slug();

				if ( null === $slug ) {
					WP_CLI::error( 'No free author URL could be drawn. Please try again.' );
				}
			} elseif ( $from_name ) {
				$slug = jpkcom_harden_trim_slug_from_name( $user );

				if ( null === $slug ) {
					WP_CLI::error( "The name of user {$id} gives no usable author URL (no first and last name, or a rule refuses the result)." );
				}
			} else {
				$slug = $given;
				jpkcom_harden_trim_cli_slug_check( $slug, $user );
			}

			if ( (string) $user->user_nicename === $slug ) {
				WP_CLI::success( "User {$id} already has the author URL \"{$slug}\"." );
				return;
			}

			$result = wp_update_user( array( 'ID' => $id, 'user_nicename' => $slug ) );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}

			$stored = get_userdata( $id );

			if ( ! $stored || (string) $stored->user_nicename !== $slug ) {
				WP_CLI::error( "The author URL of user {$id} was not stored as \"{$slug}\"." );
			}

			WP_CLI::success( "The author URL of user {$id} is now \"{$slug}\"." );
		}

		/**
		 * List the users whose author URL reveals their login.
		 *
		 * ## OPTIONS
		 *
		 * [--format=<format>]
		 * : Render output in a particular format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - csv
		 *   - json
		 *   - yaml
		 *   - ids
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim slug audit
		 *
		 * @since 1.3.0
		 *
		 * @param list<string>         $args       Positional arguments (none).
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function audit( array $args, array $assoc_args ): void {
			$ids    = jpkcom_harden_trim_revealing_slug_ids();
			$items  = array();
			$format = (string) ( $assoc_args['format'] ?? 'table' );

			// WP-CLI prints `ids` with implode(): it needs the bare IDs, not rows.
			if ( 'ids' === $format ) {
				WP_CLI\Utils\format_items( $format, $ids, array( 'id' ) );
				return;
			}

			foreach ( array_chunk( array: $ids, length: 200 ) as $chunk ) {
				foreach ( get_users( array( 'blog_id' => 0, 'include' => $chunk, 'orderby' => 'ID' ) ) as $user ) {
					$items[] = array(
						'id'            => (int) $user->ID,
						'user_login'    => (string) $user->user_login,
						'user_nicename' => (string) $user->user_nicename,
					);
				}
			}

			WP_CLI\Utils\format_items( $format, $items, array( 'id', 'user_login', 'user_nicename' ) );
		}

		/**
		 * Give every user whose author URL reveals the login a random one.
		 *
		 * The old author URLs stop working. Placeholders are skipped. Needs
		 * author_slugs protected.
		 *
		 * ## OPTIONS
		 *
		 * [--yes]
		 * : Answer yes to the confirmation.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp harden-trim slug protect-all --yes
		 *
		 * @since 1.3.0
		 *
		 * @subcommand protect-all
		 *
		 * @param list<string>         $args       Positional arguments (none).
		 * @param array<string, mixed> $assoc_args Associative arguments.
		 * @return void
		 */
		public function protect_all( array $args, array $assoc_args ): void {
			jpkcom_harden_trim_cli_authors_guard( 'author_slugs' );

			$count = count( jpkcom_harden_trim_revealing_slug_ids() );

			if ( 0 === $count ) {
				WP_CLI::success( 'No author URL reveals a login; nothing to do.' );
				return;
			}

			WP_CLI::confirm( "Give {$count} user(s) a random author URL? Their old author URLs stop working.", $assoc_args );

			$result = jpkcom_harden_trim_protect_all_slugs();

			if ( array() !== $result['failed'] ) {
				WP_CLI::warning( 'Could not be changed: ' . implode( separator: ', ', array: $result['failed'] ) . '.' );
			}

			if ( array() !== $result['failed'] ) {
				WP_CLI::error( "{$result['done']} user(s) now have a random author URL; " . count( $result['failed'] ) . ' could not be changed.' );
			}

			WP_CLI::success( "{$result['done']} user(s) now have a random author URL." );
		}

	}

}

WP_CLI::add_command( 'harden-trim placeholder', 'JPKCom_Harden_Trim_Placeholder_CLI' );
WP_CLI::add_command( 'harden-trim byline', 'JPKCom_Harden_Trim_Byline_CLI' );
WP_CLI::add_command( 'harden-trim archive', 'JPKCom_Harden_Trim_Archive_CLI' );
WP_CLI::add_command( 'harden-trim slug', 'JPKCom_Harden_Trim_Slug_CLI' );
