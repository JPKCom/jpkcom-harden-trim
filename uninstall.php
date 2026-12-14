<?php
/**
 * Uninstall: remove everything this plugin stored.
 *
 * Runs only when WordPress deletes the plugin (WP_UNINSTALL_PLUGIN), never on
 * deactivation. Removes the settings option, the random content rules record
 * and leftover notice transients, on multisite on every site, because the
 * settings are per site, and the bundled updater's cache, which is one set of
 * site transients per network.
 *
 * The authors feature (1.3.0) leaves per-user options (blog-prefixed, one set
 * per site), a global placeholder marker, placeholder accounts and the
 * ActivityPub detection cache. All go, except rewritten author slugs
 * (user_nicename), which stay: the change is irreversible. A placeholder is
 * deleted only when it owns no post on any site; one that does is kept and
 * nothing is reassigned. The plugin is not loaded here, so none of its own
 * placeholder guards can block the deletion.
 *
 * Notice transients live 60 seconds. They are found by name in the options
 * table; with a persistent object cache they are not stored there and simply
 * expire.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.0.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_uninstall_site' ) ) {

	/**
	 * Remove the plugin's data from the current site.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_uninstall_site(): void {
		global $wpdb;

		delete_option( 'jpkcom_harden_trim_settings' );

		// Record of the rewrite rules' random content state (features-security.php,
		// jpkcom_harden_trim_random_rules_option()). Deactivation already removed it;
		// this covers a deactivation that did not run its hook.
		delete_option( 'jpkcom_harden_trim_random_rules' );

		$prefix = '_transient_';
		$names  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $prefix . 'jpkcom_harden_trim_notice_' ) . '%'
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off lookup on uninstall, nothing to cache.

		foreach ( (array) $names as $name ) {
			if ( is_string( $name ) && str_starts_with( haystack: $name, needle: $prefix ) ) {
				// delete_transient() removes the value and its timeout row.
				delete_transient( substr( string: $name, offset: strlen( string: $prefix ) ) );
			}
		}

		// Authors feature: the blog-prefixed user options of this site, for every user.
		foreach ( array( 'jpkcom_harden_trim_author_archive', 'jpkcom_harden_trim_byline', 'jpkcom_harden_trim_placeholder_page' ) as $option ) {
			delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . $option, '', true );
		}

		// Per-site copies of the updater cache, written by 1.0.0 before the
		// updater moved to site transients; they would otherwise expire on their own.
		foreach ( array( '', '_fail', '_lock' ) as $suffix ) {
			delete_transient( jpkcom_harden_trim_uninstall_updater_key() . $suffix );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_uninstall_updater_key' ) ) {

	/**
	 * The family updater's cache key (class-plugin-updater.php:
	 * 'jpk_git_update_' . md5( plugin directory )).
	 *
	 * @since 1.0.1
	 *
	 * @return string The key; `_fail` and `_lock` are appended for the
	 *                negative cache and the fetch lock.
	 */
	function jpkcom_harden_trim_uninstall_updater_key(): string {
		return 'jpk_git_update_' . md5( string: basename( path: __DIR__ ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_uninstall_placeholders' ) ) {

	/**
	 * Delete the placeholder accounts that own no post on any site, then the
	 * global marker meta of every user.
	 *
	 * Posts are counted with a direct COUNT over every post type and status
	 * (drafts, trash, revisions, auto-drafts included): the conservative choice,
	 * because a placeholder never owns posts by design and one that does must
	 * not lose them. Without a user.php to load the placeholders are left.
	 *
	 * @since 1.3.0
	 *
	 * @param list<int> $sites Site IDs; one entry on a single site.
	 * @return void
	 */
	function jpkcom_harden_trim_uninstall_placeholders( array $sites ): void {
		global $wpdb;

		$multisite = is_multisite();

		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( $multisite ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
				'jpkcom_harden_trim_placeholder',
				'1'
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off lookup on uninstall, nothing to cache.

		// Count first, on every site, for every placeholder; delete afterwards.
		$deletable = array();
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			if ( $id <= 0 ) {
				continue;
			}

			$posts = 0;
			foreach ( $sites as $site ) {
				if ( $multisite ) {
					switch_to_blog( $site );
				}
				$posts += (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d", $id )
				); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off count on uninstall, nothing to cache.
				if ( $multisite ) {
					restore_current_blog();
				}
			}

			if ( 0 === $posts ) {
				$deletable[] = $id; // Otherwise kept, without a log line.
			}
		}

		foreach ( $deletable as $id ) {
			if ( $multisite ) {
				wpmu_delete_user( $id );
			} else {
				wp_delete_user( $id );
			}
		}

		delete_metadata( 'user', 0, 'jpkcom_harden_trim_placeholder', '', true );
	}

}

$jpkcom_harden_trim_site_ids = array( 1 );

if ( is_multisite() ) {
	$jpkcom_harden_trim_site_ids = array_map( 'intval', get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) );
	foreach ( $jpkcom_harden_trim_site_ids as $jpkcom_harden_trim_site_id ) {
		switch_to_blog( (int) $jpkcom_harden_trim_site_id );
		jpkcom_harden_trim_uninstall_site();
		restore_current_blog();
	}
} else {
	jpkcom_harden_trim_uninstall_site();
}

// Authors feature, once: placeholder accounts, then the marker meta.
jpkcom_harden_trim_uninstall_placeholders( $jpkcom_harden_trim_site_ids );

// The ActivityPub detection cache and its scan lock (authors.php): site transients.
delete_site_transient( 'jpkcom_harden_trim_activitypub' );
delete_site_transient( 'jpkcom_harden_trim_activitypub_lock' );

// The updater's manifest cache, negative cache and fetch lock: site transients,
// so one set per network, deleted once.
foreach ( array( '', '_fail', '_lock' ) as $jpkcom_harden_trim_suffix ) {
	delete_site_transient( jpkcom_harden_trim_uninstall_updater_key() . $jpkcom_harden_trim_suffix );
}
