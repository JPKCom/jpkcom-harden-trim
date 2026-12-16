<?php
/**
 * Fixture for the kill-switch test in test-settings-store.php.
 *
 * Loads the real main file, fires its recorded plugins_loaded callbacks and
 * prints whether jpkcom_harden_trim_register_features() was called and how many
 * hook callbacks the loader added. JHT_KILL=1 defines
 * JPKCOM_HARDEN_TRIM_DISABLE_ALL as true; JHT_KILL=0 is the baseline that
 * proves the probe sees a call at all (otherwise the kill-switch case would
 * pass while proving nothing). JHT_KILL_JSON defines the constant with any
 * JSON-decoded value instead.
 *
 * The stub of jpkcom_harden_trim_register_features() is defined before the
 * main file is read; the real one in features.php is function_exists-guarded
 * and therefore yields to it. JHT_REAL=1 skips the stub, so the real
 * registrar and every feature module run; the output then says whether the
 * XML-RPC and comment hooks were registered. JHT_COMMENTS=1 defines
 * JPKCOM_HARDEN_TRIM_COMMENTS as true (the switch is off by default).
 * JHT_CRAWLERS=1 does the same for the four crawler switches.
 * JHT_WP72=1 defines core's wp_is_random_content_redirect_enabled() (the
 * WordPress 7.2 shape), so the random content switch can register its filter.
 *
 * Not named test-*.php on purpose: CI runs tests/test-*.php and this is not a
 * suite, it is the subject of one.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.0.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if ( '1' === getenv( 'JHT_KILL' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );
} elseif ( false !== getenv( 'JHT_KILL_JSON' ) ) {
	// Any value a wp-config.php could hold, as JSON: "false", "off", 0, true, ...
	define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', json_decode( (string) getenv( 'JHT_KILL_JSON' ), true ) );
}

if ( '1' === getenv( 'JHT_COMMENTS' ) ) {
	define( 'JPKCOM_HARDEN_TRIM_COMMENTS', true );
}

if ( '1' === getenv( 'JHT_CRAWLERS' ) ) {
	foreach ( array( 'BLOCK_AI_TRAINING', 'BLOCK_AI_SEARCH', 'REFUSE_AI_AGENTS', 'SCANNER_404' ) as $jht_name ) {
		define( 'JPKCOM_HARDEN_TRIM_' . $jht_name, true );
	}
}

if ( '1' === getenv( 'JHT_WP72' ) ) {
	function wp_is_random_content_redirect_enabled(): bool {
		return (bool) apply_filters( 'wp_enable_random_content_redirect', true );
	}
}

$GLOBALS['jht_register_called'] = false;

if ( '1' !== getenv( 'JHT_REAL' ) ) {
	function jpkcom_harden_trim_register_features( array $settings ): void {
		$GLOBALS['jht_register_called'] = true;
		add_action( 'wp_head', 'jht_probe_feature_hook' );
	}
}

function plugin_dir_path( string $file ): string {
	return rtrim( string: dirname( path: $file ), characters: '/\\' ) . '/';
}

function plugin_dir_url( string $file ): string {
	return 'https://example.test/wp-content/plugins/jpkcom-harden-trim/';
}

function plugin_basename( string $file ): string {
	return 'jpkcom-harden-trim/' . basename( path: $file );
}

function register_activation_hook( string $file, $callback ): void {
}

function register_deactivation_hook( string $file, $callback ): void {
}

/**
 * Count every recorded feature hook callback.
 *
 * The two Abilities API registration hooks are left out: abilities.php adds
 * them on purpose whatever the kill switch says, because the ability is how
 * to see that the kill switch is on. They are reported as `abilities`.
 * The placeholder login guards (authors-placeholders.php) are left out the
 * same way: they act whatever the kill switch says and are reported as
 * `guards` (see jht_is_guard_callback()).
 *
 * @return int
 */
function jht_count_hooks(): int {
	$count = 0;
	foreach ( $GLOBALS['jht_hooks'] as $hook => $priorities ) {
		if ( in_array( needle: $hook, haystack: array( 'wp_abilities_api_categories_init', 'wp_abilities_api_init' ), strict: true ) ) {
			continue;
		}
		foreach ( $priorities as $list ) {
			foreach ( $list as $callback ) {
				if ( ! jht_is_guard_callback( $callback ) ) {
					++$count;
				}
			}
		}
	}
	return $count;
}

/**
 * Whether a recorded callback is one of the placeholder login guards.
 *
 * @param mixed $callback Recorded callback.
 * @return bool
 */
function jht_is_guard_callback( mixed $callback ): bool {
	return is_string( $callback ) && ( str_starts_with( haystack: $callback, needle: 'jpkcom_harden_trim_guard_' ) || 'jpkcom_harden_trim_cleanup_mappings' === $callback );
}

/**
 * The placeholder guard callbacks that are registered, by hook.
 *
 * @return list<string> `hook:callback` pairs.
 */
function jht_guard_hooks(): array {
	$found = array();
	foreach ( $GLOBALS['jht_hooks'] as $hook => $priorities ) {
		foreach ( $priorities as $list ) {
			foreach ( $list as $callback ) {
				if ( jht_is_guard_callback( $callback ) ) {
					$found[] = $hook . ':' . $callback;
				}
			}
		}
	}
	sort( array: $found );
	return $found;
}

require_once dirname( path: __DIR__ ) . '/jpkcom-harden-trim.php';

$jht_loader = $GLOBALS['jht_hooks']['plugins_loaded'] ?? array();
$jht_before = jht_count_hooks();

ksort( array: $jht_loader );
foreach ( $jht_loader as $jht_list ) {
	foreach ( $jht_list as $jht_callback ) {
		$jht_callback();
	}
}

echo json_encode(
	array(
		'called'       => $GLOBALS['jht_register_called'],
		'new_hooks'    => jht_count_hooks() - $jht_before,
		'store_loaded' => function_exists( 'jpkcom_harden_trim_settings' ),
		'guards'       => jht_guard_hooks(),
		'abilities'    => array() !== ( $GLOBALS['jht_hooks']['wp_abilities_api_init'] ?? array() ) && array() !== ( $GLOBALS['jht_hooks']['wp_abilities_api_categories_init'] ?? array() ),
		'invalid'      => function_exists( 'jpkcom_harden_trim_invalid_constants' ) ? jpkcom_harden_trim_invalid_constants() : null,
		'xmlrpc'       => array() !== ( $GLOBALS['jht_hooks']['xmlrpc_enabled'] ?? array() ) || array() !== ( $GLOBALS['jht_hooks']['wp_xmlrpc_server_class'] ?? array() ),
		'comments'     => array() !== ( $GLOBALS['jht_hooks']['comments_open'] ?? array() ) || array() !== ( $GLOBALS['jht_hooks']['get_comments_number'] ?? array() ),
		'crawlers'     => array() !== ( $GLOBALS['jht_hooks']['robots_txt'] ?? array() ) || false !== has_action( 'init', 'jpkcom_harden_trim_refuse_ai_agents' ) || false !== has_action( 'init', 'jpkcom_harden_trim_scanner_early' ) || false !== has_action( 'template_redirect', 'jpkcom_harden_trim_scanner_late' ),
		'random'       => array() !== ( $GLOBALS['jht_hooks']['wp_enable_random_content_redirect'] ?? array() ),
	)
);
exit( 0 );
