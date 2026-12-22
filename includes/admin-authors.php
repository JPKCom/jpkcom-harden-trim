<?php
/**
 * Settings page: the "Authors" section
 *
 * The note and the warnings that go with the five author-protection fields,
 * and the per-site user table with its own admin-post handler. The fields
 * themselves are rendered by admin-page.php like every other key.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_authors_stale_mappings' ) ) {

	/**
	 * Users of this site whose byline mapping points to nothing usable.
	 *
	 * One meta query on this site's blog-prefixed `jpkcom_harden_trim_byline`
	 * key; only the users that carry a mapping are looked at. A mapping is
	 * stale when its target no longer exists or no longer carries the
	 * placeholder marker.
	 *
	 * @since 1.3.0
	 *
	 * @return array<int, string> User ID => stored value.
	 */
	function jpkcom_harden_trim_authors_stale_mappings(): array {
		$prefix = isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && method_exists( object_or_class: $GLOBALS['wpdb'], method: 'get_blog_prefix' ) ? (string) $GLOBALS['wpdb']->get_blog_prefix() : '';
		$ids    = get_users(
			array(
				'meta_key' => $prefix . 'jpkcom_harden_trim_byline', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'   => 'ids',
			)
		);
		$stale  = array();

		foreach ( $ids as $raw_id ) {
			$id    = (int) $raw_id;
			$value = jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_byline' );

			if ( 1 !== preg_match( '/^[1-9][0-9]{0,9}$/', $value ) ) {
				continue;
			}

			if ( ! jpkcom_harden_trim_is_placeholder( (int) $value ) || false === get_userdata( (int) $value ) ) {
				$stale[ $id ] = $value;
			}
		}

		return $stale;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_authors_warnings' ) ) {

	/**
	 * The warnings for the Authors section, each for one condition.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $effective Effective settings.
	 * @return list<string> Translated warning texts, in a fixed order.
	 */
	function jpkcom_harden_trim_authors_warnings( array $effective ): array {
		$warnings = array();
		$paused   = function_exists( function: 'jpkcom_harden_trim_authors_paused' ) && jpkcom_harden_trim_authors_paused();

		if ( $paused ) {
			$warnings[] = __( 'ActivityPub was found on this site or network, so this section is currently paused: none of these settings has an effect. Only the login lock of placeholder accounts stays active.', 'jpkcom-harden-trim' );
		}

		if ( 'restricted' === ( $effective['author_archives'] ?? 'core' ) && array() === (array) ( $effective['author_archive_roles'] ?? array() ) ) {
			$warnings[] = __( 'No role is selected, so every author archive without a "public" override answers 404.', 'jpkcom-harden-trim' );
		}

		// The slug mode that governs this site: on multisite the main site's (or `core` while not network-active).
		$slug_mode = function_exists( function: 'jpkcom_harden_trim_author_slug_policy' ) ? jpkcom_harden_trim_author_slug_policy()['mode'] : ( $effective['author_slugs'] ?? 'core' );

		if ( function_exists( function: 'jpkcom_harden_trim_slug_policy_reason' ) && 'network' === jpkcom_harden_trim_slug_policy_reason( 'author_slugs' ) ) {
			$warnings[] = __( 'Users and their author URLs are shared by every site of the network, so the author URL settings only take effect while this plugin is network-activated. Until then WordPress decides the author URLs.', 'jpkcom-harden-trim' );
		}

		if ( 'protected' === $slug_mode && empty( $effective['hide_rest_users'] ) ) {
			$warnings[] = sprintf(
				/* translators: %s: label of the Privacy setting. */
				__( 'Protected slugs keep the login name out of author URLs, but the REST API user list still names every author. Switch on "%s" in the Privacy section as well.', 'jpkcom-harden-trim' ),
				jpkcom_harden_trim_field_label( 'hide_rest_users' )
			);
		}

		$structure   = get_option( 'permalink_structure', '' );
		$author_tag  = is_string( $structure ) && str_contains( haystack: $structure, needle: '%author%' );
		$gate_active = 'restricted' === ( $effective['author_archives'] ?? 'core' ) || ! empty( $effective['byline_placeholders'] );

		// With %author% core sets author_name on requests for single posts too, so jpkcom_harden_trim_author_archive_gate() answers them.
		if ( $author_tag && $gate_active && ! $paused ) {
			$warnings[] = __( 'The permalink structure contains %author%, so the posts of every author with a hidden archive answer 404 too, including the posts of users shown as a placeholder. Administrators and the author still see them; check while logged out.', 'jpkcom-harden-trim' );
		}

		if ( ! empty( $effective['byline_placeholders'] ) && $author_tag ) {
			$warnings[] = __( 'The permalink structure contains %author%, so post URLs still carry the real author slug even where a placeholder is shown in the byline.', 'jpkcom-harden-trim' );
		}

		if ( ! empty( $effective['byline_placeholders'] ) ) {
			$names = array();

			foreach ( array_keys( jpkcom_harden_trim_authors_stale_mappings() ) as $stale_id ) {
				$user    = get_userdata( $stale_id );
				$names[] = false === $user ? '#' . $stale_id : (string) $user->display_name;
			}

			if ( array() !== $names ) {
				$warnings[] = sprintf(
					/* translators: %s: comma-separated display names. */
					__( 'These users are mapped to a placeholder that no longer exists or is no longer a placeholder, so their posts still show their own name: %s. Choose a new placeholder or "Themself" in the table below.', 'jpkcom-harden-trim' ),
					implode( ', ', array_slice( array: $names, offset: 0, length: 10 ) )
				);
			}
		}

		return $warnings;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_render_authors_extras' ) ) {

	/**
	 * Print the note and the warnings below the Authors table.
	 *
	 * Later tasks add the user table and the placeholder list here.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $effective Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_render_authors_extras( array $effective ): void {
		echo '<p class="jht-authors-note">' . esc_html__( 'Not for sites that federate their content, for example with the ActivityPub plugin. If you run such a site, do without this feature: such sites are not its target group, and it must not have side effects on the Fediverse or for their operators. While ActivityPub is active anywhere on this site or network, the whole section is paused; only the login lock of placeholder accounts stays active.', 'jpkcom-harden-trim' ) . '</p>';

		foreach ( jpkcom_harden_trim_authors_warnings( $effective ) as $warning ) {
			echo '<p class="jht-warning">' . esc_html( $warning ) . '</p>';
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_authors_users_per_page' ) ) {

	/**
	 * Rows per page of the per-site user table.
	 *
	 * @since 1.3.0
	 *
	 * @return int
	 */
	function jpkcom_harden_trim_authors_users_per_page(): int {
		return 20;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_render_authors_users' ) ) {

	/**
	 * Print the per-site user table: archive visibility and byline per user.
	 *
	 * Its own form posting to admin-post.php; it cannot sit inside the main
	 * settings form, so render_page() calls it after that form closes. Lists the
	 * users of this site who can edit posts, 20 per page with a search box.
	 * Placeholders are never rows. Nothing is printed while the section is paused.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $effective Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_render_authors_users( array $effective ): void {
		if ( jpkcom_harden_trim_authors_paused() ) {
			return;
		}

		jpkcom_harden_trim_render_slug_bulk();

		$placeholders = jpkcom_harden_trim_placeholders();
		$exclude      = array_map( static fn( WP_User $user ): int => (int) $user->ID, $placeholders );
		$base         = array(
			'capability' => 'edit_posts',
			'exclude'    => $exclude,
			'orderby'    => 'display_name',
			'order'      => 'ASC',
		);
		$search       = isset( $_GET['jht_users_s'] ) && is_string( $_GET['jht_users_s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['jht_users_s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$page         = isset( $_GET['jht_users_page'] ) && is_string( $_GET['jht_users_page'] ) ? max( 1, absint( wp_unslash( $_GET['jht_users_page'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$per_page     = jpkcom_harden_trim_authors_users_per_page();
		$restricted   = 'restricted' === ( $effective['author_archives'] ?? 'core' );
		$byline_on    = true === ( $effective['byline_placeholders'] ?? false );

		$query_args = $base + array(
			'number'      => $per_page,
			'paged'       => $page,
			'count_total' => true,
		);

		if ( '' !== $search ) {
			$query_args['search']         = '*' . $search . '*';
			$query_args['search_columns'] = array( 'user_login', 'user_nicename', 'display_name' );
		}

		$query = new WP_User_Query( $query_args );
		$total = (int) $query->get_total();
		$pages = max( 1, (int) ceil( $total / $per_page ) );

		if ( $page > $pages ) {
			$page                = $pages;
			$query_args['paged'] = $page;
			$query               = new WP_User_Query( $query_args );
		}

		$rows = array_values( array: (array) $query->get_results() );

		echo '<h2 id="jht-authors-users">' . esc_html__( 'Authors: settings per user', 'jpkcom-harden-trim' ) . '</h2>';
		echo '<p>' . esc_html__( 'These values belong to this site only. "By role" follows the roles chosen above; "public" and "hidden" override them for one user.', 'jpkcom-harden-trim' ) . '</p>';

		if ( $restricted ) {
			$public = 0;

			// Only here is the full set needed: the public count covers every listed user, not one page.
			foreach ( get_users( $base ) as $user ) {
				if ( $user instanceof WP_User && jpkcom_harden_trim_author_archive_public( $user, $effective ) ) {
					++$public;
				}
			}

			echo '<p>' . esc_html__( 'Users with a public author archive:', 'jpkcom-harden-trim' ) . ' <span class="jht-public-count">' . (int) $public . '</span></p>';
		}

		$page_url = add_query_arg( array( 'page' => jpkcom_harden_trim_page_slug() ), admin_url( 'options-general.php' ) );

		echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" class="jht-users-search">';
		echo '<input type="hidden" name="page" value="' . esc_attr( jpkcom_harden_trim_page_slug() ) . '" />';
		echo '<label class="screen-reader-text" for="jht-users-s">' . esc_html__( 'Search users', 'jpkcom-harden-trim' ) . '</label>';
		echo '<input type="search" id="jht-users-s" name="jht_users_s" value="' . esc_attr( $search ) . '" /> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Search users', 'jpkcom-harden-trim' ) . '</button>';
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jht-users-form">';
		wp_nonce_field( 'jpkcom_harden_trim_authors_users' );
		echo '<input type="hidden" name="action" value="jpkcom_harden_trim_authors_users" />';
		echo '<table class="widefat striped jht-users-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'User', 'jpkcom-harden-trim' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Author archive', 'jpkcom-harden-trim' ) . '</th>';

		if ( $byline_on ) {
			echo '<th scope="col">' . esc_html__( 'Appears as', 'jpkcom-harden-trim' ) . '</th>';
		}

		echo '</tr></thead><tbody>';

		if ( array() === $rows ) {
			echo '<tr><td colspan="' . ( $byline_on ? '3' : '2' ) . '">' . esc_html__( 'No users found.', 'jpkcom-harden-trim' ) . '</td></tr>';
		}

		$archive_choices = array(
			'role'   => __( 'By role', 'jpkcom-harden-trim' ),
			'public' => __( 'Public', 'jpkcom-harden-trim' ),
			'hidden' => __( 'Hidden', 'jpkcom-harden-trim' ),
		);

		foreach ( $rows as $user ) {
			if ( ! $user instanceof WP_User ) {
				continue;
			}

			$id       = (int) $user->ID;
			$archive  = jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_author_archive' );
			$archive  = in_array( needle: $archive, haystack: array( 'public', 'hidden' ), strict: true ) ? $archive : 'role';
			$byline   = jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_byline' );
			$name_for = 'jht-user-' . $id;
			$name     = (string) $user->display_name;

			echo '<tr class="jht-user-row">';
			echo '<th scope="row"><span title="' . esc_attr( (string) $user->user_login ) . '">' . esc_html( $name ) . '</span></th>';
			/* translators: %s: display name of the user. */
			echo '<td><label class="screen-reader-text" for="' . esc_attr( $name_for ) . '-archive">' . esc_html( sprintf( __( 'Author archive of %s', 'jpkcom-harden-trim' ), $name ) ) . '</label>';
			echo '<select id="' . esc_attr( $name_for ) . '-archive" name="jht_users[' . $id . '][archive]">';

			foreach ( $archive_choices as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"' . ( $archive === $value ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
			}

			echo '</select></td>';

			if ( $byline_on ) {
				/* translators: %s: display name of the user. */
				echo '<td><label class="screen-reader-text" for="' . esc_attr( $name_for ) . '-byline">' . esc_html( sprintf( __( '%s appears as', 'jpkcom-harden-trim' ), $name ) ) . '</label>';
				echo '<select id="' . esc_attr( $name_for ) . '-byline" name="jht_users[' . $id . '][byline]">';
				echo '<option value="self"' . ( '' === $byline || 'self' === $byline ? ' selected="selected"' : '' ) . '>' . esc_html__( 'Themself', 'jpkcom-harden-trim' ) . '</option>';

				$known = array();

				foreach ( $placeholders as $placeholder ) {
					$known[] = (string) $placeholder->ID;
					echo '<option value="' . (int) $placeholder->ID . '"' . ( (string) $placeholder->ID === $byline ? ' selected="selected"' : '' ) . '>' . esc_html( (string) $placeholder->display_name ) . '</option>';
				}

				// A stale mapping stays visible and selected, so saving the page does not silently drop it.
				if ( 1 === preg_match( '/^[1-9][0-9]{0,9}$/', $byline ) && ! in_array( needle: $byline, haystack: $known, strict: true ) ) {
					/* translators: %d: ID of the user the mapping points to. */
					echo '<option value="' . esc_attr( $byline ) . '" selected="selected">' . esc_html( sprintf( __( 'Missing placeholder (#%d)', 'jpkcom-harden-trim' ), (int) $byline ) ) . '</option>';
				}

				echo '</select></td>';
			}

			echo '</tr>';
		}

		echo '</tbody></table>';
		submit_button( __( 'Save user settings', 'jpkcom-harden-trim' ) );
		echo '</form>';

		if ( $pages > 1 ) {
			$link = static fn( int $n ): string => esc_url( add_query_arg( array_filter( array( 'jht_users_page' => $n, 'jht_users_s' => $search ) ), $page_url ) . '#jht-authors-users' );

			echo '<p class="jht-users-paging">';

			if ( $page > 1 ) {
				echo '<a class="button" href="' . $link( $page - 1 ) . '">' . esc_html__( 'Previous', 'jpkcom-harden-trim' ) . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			}

			/* translators: 1: current page, 2: number of pages. */
			echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'jpkcom-harden-trim' ), $page, $pages ) ) . ' ';

			if ( $page < $pages ) {
				echo '<a class="button" href="' . $link( $page + 1 ) . '">' . esc_html__( 'Next', 'jpkcom-harden-trim' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.
			}

			echo '</p>';
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_handle_authors_users' ) ) {

	/**
	 * Store the per-site user table (admin_post_jpkcom_harden_trim_authors_users).
	 *
	 * Per posted user, which must be a non-placeholder member of this site:
	 * archive `role|public|hidden` (`role` deletes the flag) and, while
	 * placeholders are on, `self` or a placeholder ID. Anything else is
	 * rejected and counted; nothing is written under the kill switch
	 * (`authors_disabled`, as WP-CLI) or while the section is paused.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_handle_authors_users(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'jpkcom-harden-trim' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'jpkcom_harden_trim_authors_users' );

		// Like WP-CLI `archive set` / `byline set` under JPKCOM_HARDEN_TRIM_DISABLE_ALL: nothing is written.
		if ( jpkcom_harden_trim_kill_switch() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_disabled' );
		}

		if ( jpkcom_harden_trim_authors_paused() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_paused' );
		}

		$input    = isset( $_POST['jht_users'] ) && is_array( $_POST['jht_users'] ) ? wp_unslash( $_POST['jht_users'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is compared with a fixed list or an ID.
		$byline   = true === ( jpkcom_harden_trim_settings()['byline_placeholders'] ?? false );
		$rejected = array();
		$changed  = array();

		foreach ( $input as $raw_id => $row ) {
			$id = absint( $raw_id );

			if ( $id <= 0 || ! is_array( $row ) || ! jpkcom_harden_trim_user_table_eligible( $id ) ) {
				$rejected[] = 'user:' . $id;
				continue;
			}

			if ( isset( $row['archive'] ) ) {
				if ( jpkcom_harden_trim_apply_archive_override( $id, is_string( $row['archive'] ) ? $row['archive'] : '' ) ) {
					$changed[] = 'user:' . $id;
				} else {
					$rejected[] = 'user:' . $id;
				}
			}

			if ( $byline && isset( $row['byline'] ) ) {
				$outcome = jpkcom_harden_trim_apply_byline( $id, is_string( $row['byline'] ) ? $row['byline'] : '' );

				if ( 'changed' === $outcome ) {
					$changed[] = 'user:' . $id;
				} elseif ( 'rejected' === $outcome ) {
					$rejected[] = 'user:' . $id;
				}
			}
		}

		jpkcom_harden_trim_redirect_with_notice( 'authors_saved', array( 'rejected' => $rejected ) );
	}

}

add_action( 'admin_post_jpkcom_harden_trim_authors_users', 'jpkcom_harden_trim_handle_authors_users' );

if ( ! function_exists( function: 'jpkcom_harden_trim_can_bulk_slugs' ) ) {

	/**
	 * Whether the current user may run the bulk slug action.
	 *
	 * Slugs are network-wide: `manage_network_users` on multisite (a super
	 * admin, as for the profile field and the REST guard), `manage_options`
	 * on a single site.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_can_bulk_slugs(): bool {
		return is_multisite() ? is_super_admin( (int) get_current_user_id() ) : current_user_can( 'manage_options' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_render_slug_bulk' ) ) {

	/**
	 * Print the bulk action: give every revealing user a random slug.
	 *
	 * Only while the slug mode is `protected`, the section is not paused, the
	 * kill switch is off and the user may run it. Its own form (the main form
	 * is closed by then), with the count first and a confirm.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_render_slug_bulk(): void {
		if ( jpkcom_harden_trim_kill_switch() || jpkcom_harden_trim_authors_paused() || 'protected' !== jpkcom_harden_trim_author_slug_policy()['mode'] || ! jpkcom_harden_trim_can_bulk_slugs() ) {
			return;
		}

		$count = jpkcom_harden_trim_count_revealing_slugs();

		echo '<div class="jht-slug-bulk"><h3>' . esc_html__( 'Author URLs that reveal the login', 'jpkcom-harden-trim' ) . '</h3>';
		echo '<p>' . esc_html__( 'Users whose author URL is, or contains, their login name:', 'jpkcom-harden-trim' ) . ' <span class="jht-revealing-count">' . (int) $count . '</span></p>';

		if ( $count > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'jpkcom_harden_trim_protect_slugs' );
			echo '<input type="hidden" name="action" value="jpkcom_harden_trim_protect_slugs" />';
			/* translators: %d: number of users. */
			$confirm = sprintf( _n( 'Give %d user a random author URL? The old author URL stops working.', 'Give %d users a random author URL? Their old author URLs stop working.', $count, 'jpkcom-harden-trim' ), $count );
			echo '<button type="submit" class="button" data-jht-confirm="' . esc_attr( $confirm ) . '">' . esc_html__( 'Give every user whose author URL reveals the login a random one', 'jpkcom-harden-trim' ) . '</button>';
			echo '</form>';

			if ( $count > 500 ) {
				/* translators: %s: a WP-CLI command. */
				echo '<p class="description jht-slug-bulk-cli">' . sprintf( esc_html__( 'With this many users the button may have to be used several times. %s does it in one go.', 'jpkcom-harden-trim' ), '<code>wp harden-trim slug protect-all</code>' ) . '</p>';
			}
		}

		echo '</div>';
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_handle_protect_slugs' ) ) {

	/**
	 * Run the bulk action (admin_post_jpkcom_harden_trim_protect_slugs).
	 *
	 * Capability, nonce, then: the kill switch or a paused section redirects
	 * `authors_paused`, a mode other than `protected` redirects `slugs_off`,
	 * both without writing. Otherwise every revealing, non-placeholder user
	 * gets a random slug through wp_update_user(); the notice carries the
	 * count of changed users and the IDs that could not be changed. The run
	 * stops after 20 seconds, or half of PHP's time limit if that is less, so
	 * that it ends before the server cuts it off; the notice then says how many
	 * users are left.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_handle_protect_slugs(): void {
		if ( ! jpkcom_harden_trim_can_bulk_slugs() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'jpkcom-harden-trim' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'jpkcom_harden_trim_protect_slugs' );

		if ( jpkcom_harden_trim_kill_switch() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_disabled' );
		}

		if ( jpkcom_harden_trim_authors_paused() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_paused' );
		}

		if ( 'protected' !== jpkcom_harden_trim_author_slug_policy()['mode'] ) {
			jpkcom_harden_trim_redirect_with_notice( 'slugs_off' );
		}

		$limit  = (int) ini_get( option: 'max_execution_time' );
		$result = jpkcom_harden_trim_protect_all_slugs( $limit > 0 ? min( 20.0, $limit / 2 ) : 20.0 );

		jpkcom_harden_trim_redirect_with_notice( 'slugs_protected', array( 'protected' => array( (string) $result['done'] ), 'left' => $result['left'] > 0 ? array( (string) $result['left'] ) : array(), 'rejected' => $result['failed'] ) );
	}

}

add_action( 'admin_post_jpkcom_harden_trim_protect_slugs', 'jpkcom_harden_trim_handle_protect_slugs' );

if ( ! function_exists( function: 'jpkcom_harden_trim_render_placeholders' ) ) {

	/**
	 * Print the "Placeholders" section: the list and the create / edit form.
	 *
	 * Own forms posting to admin-post.php, so render_page() calls it after the
	 * main settings form closes. Shown while `byline_placeholders` is on and
	 * the section is not paused. The list is network-wide. Whoever may manage
	 * placeholders (jpkcom_harden_trim_can_manage_placeholders()) also gets the
	 * create / edit form and a delete button; a site administrator on
	 * multisite only gets the per-site page flag of each row.
	 *
	 * @since 1.3.0
	 *
	 * @param array<string, mixed> $effective Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_render_placeholders( array $effective ): void {
		if ( true !== ( $effective['byline_placeholders'] ?? false ) || jpkcom_harden_trim_authors_paused() ) {
			return;
		}

		$manage = jpkcom_harden_trim_can_manage_placeholders();
		$site   = current_user_can( 'manage_options' );

		if ( ! $manage && ! $site ) {
			return;
		}

		$rows   = jpkcom_harden_trim_placeholders();
		$counts = jpkcom_harden_trim_placeholder_mapped_counts();
		$action = esc_url( admin_url( 'admin-post.php' ) );
		$edit   = 0;

		if ( $manage && isset( $_GET['jht_ph_edit'] ) && is_string( $_GET['jht_ph_edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$edit = absint( wp_unslash( $_GET['jht_ph_edit'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$edit = jpkcom_harden_trim_is_placeholder( $edit ) && false !== get_userdata( $edit ) ? $edit : 0;
		}

		echo '<h2 id="jht-placeholders">' . esc_html__( 'Placeholders', 'jpkcom-harden-trim' ) . '</h2>';
		echo '<p>' . esc_html__( 'Placeholder accounts stand in for real authors in the byline. They cannot log in. Whoever is mapped to a placeholder (see the user table above) appears under its name; its author page, if switched on, lists the posts of everyone mapped to it.', 'jpkcom-harden-trim' ) . '</p>';

		echo '<table class="widefat striped jht-placeholders-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Name', 'jpkcom-harden-trim' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'URL slug', 'jpkcom-harden-trim' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Author page on this site', 'jpkcom-harden-trim' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Mapped users on this site', 'jpkcom-harden-trim' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Actions', 'jpkcom-harden-trim' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( array() === $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No placeholders yet.', 'jpkcom-harden-trim' ) . '</td></tr>';
		}

		foreach ( $rows as $user ) {
			$id   = (int) $user->ID;
			$page = '1' === jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_placeholder_page' );

			echo '<tr class="jht-placeholder-row">';
			echo '<th scope="row">' . esc_html( (string) $user->display_name ) . '</th>';
			echo '<td>' . esc_html( (string) $user->user_nicename ) . '</td>';
			echo '<td><span class="jht-ph-page">' . ( $page ? esc_html__( 'Yes', 'jpkcom-harden-trim' ) : esc_html__( 'No', 'jpkcom-harden-trim' ) ) . '</span>';

			if ( ! $manage ) {
				// A site administrator may only switch the page of this site.
				echo ' <form method="post" action="' . $action . '" class="jht-ph-page-form">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				wp_nonce_field( 'jpkcom_harden_trim_placeholder_save' );
				echo '<input type="hidden" name="action" value="jpkcom_harden_trim_placeholder_save" />';
				echo '<input type="hidden" name="jht_ph_scope" value="page" />';
				echo '<input type="hidden" name="jht_ph[id]" value="' . $id . '" />';
				echo '<label><input type="checkbox" name="jht_ph[author_page]" value="1"' . ( $page ? ' checked="checked"' : '' ) . ' /> ' . esc_html__( 'Author page', 'jpkcom-harden-trim' ) . '</label> ';
				echo '<button type="submit" class="button">' . esc_html__( 'Save', 'jpkcom-harden-trim' ) . '</button>';
				echo '</form>';
			}

			echo '</td>';
			echo '<td><span class="jht-ph-mapped">' . (int) ( $counts[ $id ] ?? 0 ) . '</span></td>';
			echo '<td>';

			if ( $manage ) {
				$edit_url = add_query_arg( array( 'page' => jpkcom_harden_trim_page_slug(), 'jht_ph_edit' => $id ), admin_url( 'options-general.php' ) ) . '#jht-placeholders';

				$for      = '<span class="screen-reader-text"> ' . esc_html( (string) $user->display_name ) . '</span>';

				echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'jpkcom-harden-trim' ) . $for . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				echo '<form method="post" action="' . $action . '" class="jht-ph-delete-form" style="display:inline">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				wp_nonce_field( 'jpkcom_harden_trim_placeholder_delete' );
				echo '<input type="hidden" name="action" value="jpkcom_harden_trim_placeholder_delete" />';
				echo '<input type="hidden" name="jht_ph_id" value="' . $id . '" />';
				/* translators: %s: name of the placeholder. */
				$confirm = sprintf( __( 'Delete the placeholder "%s"? This cannot be undone.', 'jpkcom-harden-trim' ), (string) $user->display_name );
				echo '<button type="submit" class="button-link button-link-delete" data-jht-confirm="' . esc_attr( $confirm ) . '">' . esc_html__( 'Delete', 'jpkcom-harden-trim' ) . $for . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				echo '</form>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';

		if ( ! $manage ) {
			return;
		}

		$current = $edit > 0 ? get_userdata( $edit ) : false;

		echo '<h3>' . ( $current ? esc_html__( 'Edit placeholder', 'jpkcom-harden-trim' ) : esc_html__( 'Create placeholder', 'jpkcom-harden-trim' ) ) . '</h3>';
		echo '<form method="post" action="' . $action . '" class="jht-ph-form">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		wp_nonce_field( 'jpkcom_harden_trim_placeholder_save' );
		echo '<input type="hidden" name="action" value="jpkcom_harden_trim_placeholder_save" />';

		if ( $current ) {
			echo '<input type="hidden" name="jht_ph[id]" value="' . (int) $current->ID . '" />';
		}

		$page = $current && '1' === jpkcom_harden_trim_get_user_flag( (int) $current->ID, 'jpkcom_harden_trim_placeholder_page' );

		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="jht-ph-name">' . esc_html__( 'Display name', 'jpkcom-harden-trim' ) . '</label></th>';
		echo '<td><input type="text" class="regular-text" id="jht-ph-name" name="jht_ph[display_name]" value="' . esc_attr( $current ? (string) $current->display_name : '' ) . '" required="required" /></td></tr>';
		echo '<tr><th scope="row"><label for="jht-ph-slug">' . esc_html__( 'URL slug', 'jpkcom-harden-trim' ) . '</label></th>';
		echo '<td><input type="text" class="regular-text" id="jht-ph-slug" name="jht_ph[slug]" value="' . esc_attr( $current ? (string) $current->user_nicename : '' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Optional when creating: left empty, a random slug is drawn. 3 to 50 lowercase letters, digits and single hyphens.', 'jpkcom-harden-trim' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="jht-ph-bio">' . esc_html__( 'Biography', 'jpkcom-harden-trim' ) . '</label></th>';
		echo '<td><textarea class="large-text" rows="3" id="jht-ph-bio" name="jht_ph[bio]">' . esc_textarea( $current ? (string) $current->description : '' ) . '</textarea></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Author page', 'jpkcom-harden-trim' ) . '</th>';
		echo '<td><label><input type="checkbox" name="jht_ph[author_page]" value="1"' . ( $page ? ' checked="checked"' : '' ) . ' /> ' . esc_html__( 'Give this placeholder an author page on this site', 'jpkcom-harden-trim' ) . '</label></td></tr>';
		echo '</tbody></table>';
		submit_button( $current ? __( 'Save placeholder', 'jpkcom-harden-trim' ) : __( 'Create placeholder', 'jpkcom-harden-trim' ) );
		echo '</form>';
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_handle_placeholder_save' ) ) {

	/**
	 * Create or edit a placeholder (admin_post_jpkcom_harden_trim_placeholder_save).
	 *
	 * Whoever may manage placeholders creates and edits them
	 * (jpkcom_harden_trim_can_manage_placeholders()). The per-site page flag
	 * alone (`jht_ph_scope` = `page`) needs only `manage_options` of this
	 * site and changes nothing else. The capability is checked before the
	 * nonce, then the kill switch (`authors_disabled`), the pause
	 * (`authors_paused`) and `byline_placeholders` (`placeholders_off`), as
	 * WP-CLI refuses `placeholder create` and `update`. Delete stays allowed
	 * under the kill switch (jpkcom_harden_trim_handle_placeholder_delete()). Refusals redirect with `placeholder_refused` and the message
	 * of the rule that failed (the reader is an administrator).
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_handle_placeholder_save(): void {
		$page_only = isset( $_POST['jht_ph_scope'] ) && is_string( $_POST['jht_ph_scope'] ) && 'page' === sanitize_key( wp_unslash( $_POST['jht_ph_scope'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below, after the capability.
		$allowed   = $page_only ? current_user_can( 'manage_options' ) : jpkcom_harden_trim_can_manage_placeholders();

		if ( ! $allowed ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change placeholders.', 'jpkcom-harden-trim' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'jpkcom_harden_trim_placeholder_save' );

		// Like WP-CLI `placeholder create` / `update` under JPKCOM_HARDEN_TRIM_DISABLE_ALL: nothing is written.
		if ( jpkcom_harden_trim_kill_switch() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_disabled' );
		}

		if ( jpkcom_harden_trim_authors_paused() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_paused' );
		}

		// Like WP-CLI `placeholder create` / `update`: nothing is created or changed while the switch is off.
		if ( true !== ( jpkcom_harden_trim_settings()['byline_placeholders'] ?? false ) ) {
			jpkcom_harden_trim_redirect_with_notice( 'placeholders_off' );
		}

		$input = isset( $_POST['jht_ph'] ) && is_array( $_POST['jht_ph'] ) ? wp_unslash( $_POST['jht_ph'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value goes through the placeholder functions' sanitising.
		$id    = isset( $input['id'] ) && is_scalar( $input['id'] ) ? absint( $input['id'] ) : 0;
		$page  = ! empty( $input['author_page'] );

		if ( $page_only ) {
			$fields = array( 'author_page' => $page );
		} else {
			$fields = array(
				'display_name' => isset( $input['display_name'] ) && is_scalar( $input['display_name'] ) ? (string) $input['display_name'] : '',
				'slug'         => isset( $input['slug'] ) && is_scalar( $input['slug'] ) ? (string) $input['slug'] : '',
				'bio'          => isset( $input['bio'] ) && is_scalar( $input['bio'] ) ? (string) $input['bio'] : '',
				'author_page'  => $page,
			);
		}

		$result = jpkcom_harden_trim_save_placeholder( $id, $fields, $page_only );

		if ( is_wp_error( $result ) ) {
			jpkcom_harden_trim_redirect_with_notice( 'placeholder_refused', array( 'reason' => array( $result->get_error_message() ) ) );
		}

		$created = ! $page_only && ! isset( $input['id'] );

		jpkcom_harden_trim_redirect_with_notice( $created ? 'placeholder_created' : 'placeholder_updated' );
	}

}

add_action( 'admin_post_jpkcom_harden_trim_placeholder_save', 'jpkcom_harden_trim_handle_placeholder_save' );

if ( ! function_exists( function: 'jpkcom_harden_trim_handle_placeholder_delete' ) ) {

	/**
	 * Delete a placeholder (admin_post_jpkcom_harden_trim_placeholder_delete).
	 *
	 * Needs jpkcom_harden_trim_can_manage_placeholders() (a super admin on
	 * multisite); the capability is checked before the nonce. Refused while any
	 * site still maps a user to it. Allowed while `byline_placeholders` is off
	 * and under the kill switch, as WP-CLI `placeholder delete` is: that is how
	 * leftover accounts go.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_handle_placeholder_delete(): void {
		if ( ! jpkcom_harden_trim_can_manage_placeholders() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to delete placeholders.', 'jpkcom-harden-trim' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'jpkcom_harden_trim_placeholder_delete' );

		if ( jpkcom_harden_trim_authors_paused() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_paused' );
		}

		$id     = isset( $_POST['jht_ph_id'] ) && is_scalar( $_POST['jht_ph_id'] ) ? absint( wp_unslash( $_POST['jht_ph_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$result = jpkcom_harden_trim_delete_placeholder( $id );

		if ( is_wp_error( $result ) ) {
			jpkcom_harden_trim_redirect_with_notice( 'placeholder_refused', array( 'reason' => array( $result->get_error_message() ) ) );
		}

		jpkcom_harden_trim_redirect_with_notice( 'placeholder_deleted' );
	}

}

add_action( 'admin_post_jpkcom_harden_trim_placeholder_delete', 'jpkcom_harden_trim_handle_placeholder_delete' );
