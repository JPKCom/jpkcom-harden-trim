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

		if ( function_exists( function: 'jpkcom_harden_trim_authors_paused' ) && jpkcom_harden_trim_authors_paused() ) {
			$warnings[] = __( 'ActivityPub was found on this site or network, so this section is currently paused: none of these settings has an effect. Only the login lock of placeholder accounts stays active.', 'jpkcom-harden-trim' );
		}

		if ( 'restricted' === ( $effective['author_archives'] ?? 'core' ) && array() === (array) ( $effective['author_archive_roles'] ?? array() ) ) {
			$warnings[] = __( 'No role is selected, so every author archive without a "public" override answers 404.', 'jpkcom-harden-trim' );
		}

		if ( 'protected' === ( $effective['author_slugs'] ?? 'core' ) && empty( $effective['hide_rest_users'] ) ) {
			$warnings[] = sprintf(
				/* translators: %s: label of the Privacy setting. */
				__( 'Protected slugs keep the login name out of author URLs, but the REST API user list still names every author. Switch on "%s" in the Privacy section as well.', 'jpkcom-harden-trim' ),
				jpkcom_harden_trim_field_label( 'hide_rest_users' )
			);
		}

		$structure = get_option( 'permalink_structure', '' );

		if ( ! empty( $effective['byline_placeholders'] ) && is_string( $structure ) && str_contains( haystack: $structure, needle: '%author%' ) ) {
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

if ( ! function_exists( function: 'jpkcom_harden_trim_authors_placeholder_users' ) ) {

	/**
	 * The placeholder accounts, by the marker meta; on multisite network-wide.
	 *
	 * @since 1.3.0
	 *
	 * @return list<WP_User>
	 */
	function jpkcom_harden_trim_authors_placeholder_users(): array {
		$args = array(
			'meta_key'   => 'jpkcom_harden_trim_placeholder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		);

		if ( is_multisite() ) {
			$args['blog_id'] = 0;
		}

		return array_values( array: array_filter( array: get_users( $args ), callback: static fn( mixed $user ): bool => $user instanceof WP_User ) );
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

		$placeholders = jpkcom_harden_trim_authors_placeholder_users();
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

			echo '<tr class="jht-user-row">';
			echo '<td><span title="' . esc_attr( (string) $user->user_login ) . '">' . esc_html( (string) $user->display_name ) . '</span></td>';
			echo '<td><label class="screen-reader-text" for="' . esc_attr( $name_for ) . '-archive">' . esc_html__( 'Author archive', 'jpkcom-harden-trim' ) . '</label>';
			echo '<select id="' . esc_attr( $name_for ) . '-archive" name="jht_users[' . $id . '][archive]">';

			foreach ( $archive_choices as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"' . ( $archive === $value ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
			}

			echo '</select></td>';

			if ( $byline_on ) {
				echo '<td><label class="screen-reader-text" for="' . esc_attr( $name_for ) . '-byline">' . esc_html__( 'Appears as', 'jpkcom-harden-trim' ) . '</label>';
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
	 * rejected and counted; nothing is written while the section is paused.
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

		if ( jpkcom_harden_trim_authors_paused() ) {
			jpkcom_harden_trim_redirect_with_notice( 'authors_paused' );
		}

		$input    = isset( $_POST['jht_users'] ) && is_array( $_POST['jht_users'] ) ? wp_unslash( $_POST['jht_users'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is compared with a fixed list or an ID.
		$byline   = true === ( jpkcom_harden_trim_settings()['byline_placeholders'] ?? false );
		$blog_id  = get_current_blog_id();
		$rejected = array();
		$changed  = array();

		foreach ( $input as $raw_id => $row ) {
			$id = absint( $raw_id );

			if ( $id <= 0 || ! is_array( $row ) || jpkcom_harden_trim_is_placeholder( $id ) || ! is_user_member_of_blog( $id, $blog_id ) ) {
				$rejected[] = 'user:' . $id;
				continue;
			}

			if ( isset( $row['archive'] ) ) {
				$value = is_string( $row['archive'] ) ? $row['archive'] : '';

				if ( in_array( needle: $value, haystack: array( 'role', 'public', 'hidden' ), strict: true ) ) {
					jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_author_archive', 'role' === $value ? '' : $value );
					$changed[] = 'user:' . $id;
				} else {
					$rejected[] = 'user:' . $id;
				}
			}

			if ( $byline && isset( $row['byline'] ) ) {
				$value = is_string( $row['byline'] ) ? $row['byline'] : '';

				if ( 'self' === $value ) {
					jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_byline', '' );
					$changed[] = 'user:' . $id;
				} elseif ( 1 === preg_match( '/^[1-9][0-9]{0,9}$/', $value ) && jpkcom_harden_trim_is_placeholder( (int) $value ) && false !== get_userdata( (int) $value ) ) {
					$placeholder_id = (int) $value;

					// An empty dummy archive needs membership of this site (class-wp.php:1045).
					if ( is_multisite() && ! is_user_member_of_blog( $placeholder_id, $blog_id ) ) {
						add_user_to_blog( $blog_id, $placeholder_id, '' );
					}

					jpkcom_harden_trim_set_user_flag( $id, 'jpkcom_harden_trim_byline', (string) $placeholder_id );
					$changed[] = 'user:' . $id;
				} elseif ( 1 === preg_match( '/^[1-9][0-9]{0,9}$/', $value ) && jpkcom_harden_trim_get_user_flag( $id, 'jpkcom_harden_trim_byline' ) === $value ) {
					// The row's own stale mapping posted back unchanged (see the table): keep it, write nothing.
					continue;
				} else {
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

if ( ! function_exists( function: 'jpkcom_harden_trim_revealing_slug_ids' ) ) {

	/**
	 * The users whose author URL reveals their login.
	 *
	 * One query over every user of the network (`blog_id` 0; on a single
	 * site every user), limited to the three columns the test needs, so no
	 * user meta is primed. Placeholders are skipped (a meta lookup, only for
	 * the few users that reveal).
	 *
	 * @since 1.3.0
	 *
	 * @return int[]
	 */
	function jpkcom_harden_trim_revealing_slug_ids(): array {
		$rows = get_users(
			array(
				'blog_id' => 0,
				'fields'  => array( 'ID', 'user_login', 'user_nicename' ),
			)
		);
		$ids  = array();

		foreach ( $rows as $row ) {
			$id = (int) ( $row->ID ?? 0 );

			if ( $id > 0 && jpkcom_harden_trim_slug_reveals_login_text( (string) ( $row->user_nicename ?? '' ), (string) ( $row->user_login ?? '' ) ) ) {
				$ids[] = $id;
			}
		}

		if ( array() === $ids ) {
			return array();
		}

		// One meta query for every placeholder of the network, not one read per revealing user.
		$placeholders = array_map(
			'intval',
			get_users(
				array(
					'blog_id'    => 0,
					'fields'     => 'ids',
					'meta_key'   => 'jpkcom_harden_trim_placeholder',
					'meta_value' => '1',
				)
			)
		);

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
	 * count of changed users and the IDs that could not be changed.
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

		$done   = 0;
		$failed = array();

		foreach ( jpkcom_harden_trim_revealing_slug_ids() as $id ) {
			$slug = jpkcom_harden_trim_random_slug();

			if ( null !== $slug && ! is_wp_error( wp_update_user( array( 'ID' => $id, 'user_nicename' => $slug ) ) ) ) {
				++$done;
			} else {
				$failed[] = 'user:' . $id;
			}
		}

		jpkcom_harden_trim_redirect_with_notice( 'slugs_protected', array( 'protected' => array( (string) $done ), 'rejected' => $failed ) );
	}

}

add_action( 'admin_post_jpkcom_harden_trim_protect_slugs', 'jpkcom_harden_trim_handle_protect_slugs' );
