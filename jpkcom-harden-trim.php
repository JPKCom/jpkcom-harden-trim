<?php
/*
Plugin Name: JPKCom Harden & Trim
Plugin URI: https://github.com/JPKCom/jpkcom-harden-trim
Description: Secure, private & lean WordPress: hardening, privacy and performance tweaks with safe defaults.
Version: 1.4.2
Author: Jean Pierre Kolb <jpk@jpkc.com>
Author URI: https://www.jpkc.com
Contributors: JPKCom
Tags: Security, Privacy, Performance, Hardening, Cleanup
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.4.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: jpkcom-harden-trim
Domain Path: /languages
Update URI: https://github.com/JPKCom/jpkcom-harden-trim
*/

declare(strict_types=1);

if ( ! defined( constant_name: 'WPINC' ) ) {
	die;
}


/**
 * Plugin constants.
 *
 * @since 1.0.0
 */
if ( ! defined( 'JPKCOM_HARDEN_TRIM_VERSION' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_VERSION', '1.4.2' );
}

if ( ! defined( 'JPKCOM_HARDEN_TRIM_FILE' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_FILE', __FILE__ );
}

if ( ! defined( 'JPKCOM_HARDEN_TRIM_PATH' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_PATH', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'JPKCOM_HARDEN_TRIM_URL' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * Snapshot of the core constants that are already defined while this file is
 * read (wp-config.php, mu-plugins, earlier plugins).
 *
 * Taken before any module can define them itself, so the settings page can tell
 * a constant set by the site from one set by this plugin.
 *
 * @since 1.0.0
 */
if ( ! defined( 'JPKCOM_HARDEN_TRIM_CORE_CONSTANTS_AT_LOAD' ) ) {
	$jpkcom_harden_trim_at_load = array();

	foreach ( array( 'WP_POST_REVISIONS', 'AUTOSAVE_INTERVAL', 'DISALLOW_FILE_EDIT', 'WP_AI_SUPPORT' ) as $jpkcom_harden_trim_constant ) {
		if ( defined( $jpkcom_harden_trim_constant ) ) {
			$jpkcom_harden_trim_at_load[ $jpkcom_harden_trim_constant ] = constant( $jpkcom_harden_trim_constant );
		}
	}

	define( 'JPKCOM_HARDEN_TRIM_CORE_CONSTANTS_AT_LOAD', $jpkcom_harden_trim_at_load );
	unset( $jpkcom_harden_trim_at_load, $jpkcom_harden_trim_constant );
}


/**
 * Placeholder login guards, registered at plugin file load.
 *
 * pluggable.php loads before plugins_loaded and the first wp_get_current_user()
 * caches the user, so a guard added on plugins_loaded would come too late for
 * a placeholder session read earlier. Only pure function definitions are loaded
 * here (authors.php, authors-placeholders.php) and nothing but the guards is
 * hooked. They decide by the global marker alone and sit outside the kill switch.
 *
 * @since 1.3.0
 */
foreach ( array( 'includes/authors.php', 'includes/authors-placeholders.php' ) as $jpkcom_harden_trim_early ) {
	if ( file_exists( JPKCOM_HARDEN_TRIM_PATH . $jpkcom_harden_trim_early ) ) {
		require_once JPKCOM_HARDEN_TRIM_PATH . $jpkcom_harden_trim_early;
	}
}
unset( $jpkcom_harden_trim_early );

if ( function_exists( 'jpkcom_harden_trim_register_placeholder_guards' ) ) {
	jpkcom_harden_trim_register_placeholder_guards();
}


/**
 * Load the plugin's translations.
 *
 * @since 1.0.0
 *
 * @return void
 */
add_action( 'init', static function (): void {
	load_plugin_textdomain( 'jpkcom-harden-trim', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}, 1 );


/**
 * Initialize Plugin Updater.
 *
 * Loads and initializes the GitHub-based plugin updater with SHA256 checksum verification.
 *
 * @since 1.0.0
 *
 * @return void
 */
add_action( 'init', static function (): void {
	$updater_file = plugin_dir_path( __FILE__ ) . 'includes/class-plugin-updater.php';

	if ( file_exists( $updater_file ) ) {
		require_once $updater_file;

		if ( class_exists( 'JPKComHardenTrimGitUpdate\\JPKComGitPluginUpdater' ) ) {
			new \JPKComHardenTrimGitUpdate\JPKComGitPluginUpdater(
				plugin_file: __FILE__,
				current_version: JPKCOM_HARDEN_TRIM_VERSION,
				manifest_url: 'https://jpkcom.github.io/jpkcom-harden-trim/plugin_jpkcom-harden-trim.json'
			);
		}
	}
}, 5 );


/**
 * Load the plugin modules and register the features.
 *
 * Loaded on plugins_loaded so the settings store exists before anything reads
 * it. Every module and every call into a module is guarded, so the plugin
 * stays loadable while modules are missing.
 *
 * @since 1.0.0
 *
 * @return void
 */
add_action( 'plugins_loaded', static function (): void {

	// features.php holds the helpers the feature modules share, so it comes
	// first; glob() alone would sort "features-*.php" before it ('-' < '.').
	// authors.php and authors-placeholders.php are already required at file load (see above);
	// authors-slugs.php (slug rules and policy) follows features.php on every request.
	$modules = array(
		'includes/settings-schema.php',
		'includes/settings-store.php',
		'includes/status.php',
		'includes/abilities.php',
		'includes/features.php',
		'includes/authors-slugs.php',
	);

	$feature_files = glob( JPKCOM_HARDEN_TRIM_PATH . 'includes/features-*.php' ) ?: array();
	sort( $feature_files );

	foreach ( $feature_files as $feature_file ) {
		$modules[] = 'includes/' . basename( $feature_file );
	}

	if ( is_admin() ) {
		$modules[] = 'includes/admin-page.php';
		$modules[] = 'includes/admin-authors.php';
		$modules[] = 'includes/admin-profile.php';
		$modules[] = 'includes/import-export.php';
	}

	// WP-CLI shares the import / export functions with the settings page.
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		$modules[] = 'includes/import-export.php';
		$modules[] = 'includes/cli.php';
		$modules[] = 'includes/cli-authors.php';
	}

	foreach ( $modules as $module ) {
		$file = JPKCOM_HARDEN_TRIM_PATH . $module;

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}

	// Kill switch, parsed like every boolean constant ('false' / 'off' do not kill).
	if ( function_exists( 'jpkcom_harden_trim_kill_switch' ) && jpkcom_harden_trim_kill_switch() ) {
		return;
	}

	if ( function_exists( 'jpkcom_harden_trim_register_features' ) && function_exists( 'jpkcom_harden_trim_settings' ) ) {
		jpkcom_harden_trim_register_features( jpkcom_harden_trim_settings() );
	}

}, 5 );


/**
 * Keep the ActivityPub detection of the authors feature current.
 *
 * Activating ActivityPub anywhere on a network pauses the Authors section at
 * once, deactivating it makes the next request rescan; other plugins change
 * nothing. Added at file load, so it also runs while every Authors switch is
 * off and under the kill switch. The functions live in authors.php.
 *
 * @since 1.3.0
 */
add_action( 'activated_plugin', static function ( mixed $plugin, mixed $network_wide = false ): void {
	if ( function_exists( 'jpkcom_harden_trim_activitypub_plugin_activated' ) ) {
		jpkcom_harden_trim_activitypub_plugin_activated( $plugin, $network_wide );
	}
}, 10, 2 );

add_action( 'deactivated_plugin', static function ( mixed $plugin, mixed $network_wide = false ): void {
	if ( function_exists( 'jpkcom_harden_trim_activitypub_plugin_deactivated' ) ) {
		jpkcom_harden_trim_activitypub_plugin_deactivated( $plugin, $network_wide );
	}
}, 10, 2 );


/**
 * Keep the rewrite rules in step with the random content switch.
 *
 * Added at file load, outside the plugins_loaded loader, so it also runs with
 * the kill switch on: then the filter is gone and the random rules have to
 * come back. The function lives in features-security.php.
 *
 * @since 1.3.0
 *
 * @return void
 */
add_action( 'wp_loaded', static function (): void {
	if ( function_exists( 'jpkcom_harden_trim_sync_random_rules' ) ) {
		jpkcom_harden_trim_sync_random_rules();
	}
} );


/**
 * Deactivation: hand rules generated without the random rules back to core.
 *
 * Settings stay (deactivation keeps the option); see
 * jpkcom_harden_trim_random_rules_deactivate().
 *
 * @since 1.3.0
 */
register_deactivation_hook( __FILE__, static function ( mixed $network_wide = false ): void {
	$file = JPKCOM_HARDEN_TRIM_PATH . 'includes/features-security.php';

	if ( file_exists( $file ) ) {
		require_once $file;
	}

	if ( function_exists( 'jpkcom_harden_trim_random_rules_deactivate' ) ) {
		jpkcom_harden_trim_random_rules_deactivate( true === $network_wide );
	}
} );


/**
 * Activation: store the defaults if the option does not exist yet.
 *
 * The store files are required inside the hook because plugins_loaded has not
 * run yet during activation.
 *
 * @since 1.0.0
 */
register_activation_hook( __FILE__, static function (): void {
	foreach ( array( 'includes/settings-schema.php', 'includes/settings-store.php' ) as $module ) {
		$file = JPKCOM_HARDEN_TRIM_PATH . $module;

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}

	if ( function_exists( 'jpkcom_harden_trim_activate' ) ) {
		jpkcom_harden_trim_activate();
	}
} );
