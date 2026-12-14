<?php
/**
 * Fixture for test-uninstall.php: loads uninstall.php in its own process.
 *
 * WP_UNINSTALL_PLUGIN cannot be undefined again, and uninstall.php exits when
 * it is missing, so every scenario runs here and a shutdown function prints
 * what was deleted as JSON. JHT_MODE selects it:
 * - direct:    WP_UNINSTALL_PLUGIN is not defined (file requested directly).
 * - single:    single site uninstall.
 * - multisite: three sites.
 *
 * Not named test-*.php on purpose: CI runs tests/test-*.php and this is not a
 * suite, it is the subject of one.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.0.0
 */

declare(strict_types=1);

function delete_option( string $option ): bool {
	$GLOBALS['jht_log'][] = array( 'delete_option', $GLOBALS['jht_ms']['blog'], $option );
	return true;
}

function delete_transient( string $transient ): bool {
	$GLOBALS['jht_log'][] = array( 'delete_transient', $GLOBALS['jht_ms']['blog'], $transient );
	return true;
}

function delete_site_transient( string $transient ): bool {
	$GLOBALS['jht_log'][] = array( 'delete_site_transient', $GLOBALS['jht_ms']['blog'], $transient );
	return true;
}


function delete_metadata( string $meta_type, int $object_id, string $meta_key, mixed $meta_value = '', bool $delete_all = false ): bool {
	$GLOBALS['jht_log'][] = array( 'delete_metadata', $GLOBALS['jht_ms']['blog'], $meta_type, $object_id, $meta_key, $meta_value, $delete_all );
	return true;
}

function wp_delete_user( int $id, ?int $reassign = null ): bool {
	$GLOBALS['jht_log'][] = array( 'wp_delete_user', $GLOBALS['jht_ms']['blog'], $id, $reassign );
	return true;
}

function wpmu_delete_user( int $id ): bool {
	$GLOBALS['jht_log'][] = array( 'wpmu_delete_user', $GLOBALS['jht_ms']['blog'], $id );
	return true;
}

function get_sites( $args = array() ): array {
	$GLOBALS['jht_log'][] = array( 'get_sites', $args );
	return array( 1, '2', 3 );
}

function switch_to_blog( $new_blog_id, $deprecated = null ): bool {
	$GLOBALS['jht_ms']['stack'][] = $GLOBALS['jht_ms']['blog'];
	$GLOBALS['jht_ms']['blog']    = $new_blog_id;
	$GLOBALS['jht_log'][]         = array( 'switch_to_blog', $new_blog_id );
	return true;
}

function restore_current_blog(): bool {
	$GLOBALS['jht_ms']['blog'] = array_pop( array: $GLOBALS['jht_ms']['stack'] ) ?? 1;
	$GLOBALS['jht_log'][]      = array( 'restore_current_blog' );
	return true;
}

/**
 * Minimal $wpdb: records the query, answers with one leftover notice transient per site.
 */
class JhtWpdb {
	public string $options = 'wp_options';
	public string $usermeta = 'wp_usermeta';

	public function get_blog_prefix( ?int $blog_id = null ): string {
		$blog = (int) ( $blog_id ?? $GLOBALS['jht_ms']['blog'] );
		return 1 === $blog ? 'wp_' : 'wp_' . $blog . '_';
	}

	public function __get( string $name ): string {
		// $wpdb->posts: the current site's posts table.
		return 'posts' === $name ? $this->get_blog_prefix() . 'posts' : '';
	}

	public function get_var( string $query ): string {
		// Placeholders' post counts: JHT_POSTS = "user:blog,user:blog".
		preg_match( '/post_author = (\d+)/', $query, $m );
		$user = (int) ( $m[1] ?? 0 );
		$GLOBALS['jht_log'][] = array( 'count_posts', $GLOBALS['jht_ms']['blog'], $user, $query );
		$n = 0;
		foreach ( array_filter( explode( ',', (string) getenv( 'JHT_POSTS' ) ) ) as $pair ) {
			[ $u, $b ] = array_map( 'intval', explode( ':', $pair ) );
			if ( $u === $user && $b === (int) $GLOBALS['jht_ms']['blog'] ) {
				++$n;
			}
		}
		return (string) $n;
	}

	public function esc_like( string $text ): string {
		return addcslashes( string: $text, characters: '_%\\' );
	}

	public function prepare( string $query, ...$args ): string {
		return vsprintf( str_replace( search: '%s', replace: "'%s'", subject: $query ), $args );
	}

	public function get_col( string $query ): array {
		if ( str_contains( haystack: $query, needle: 'usermeta' ) ) {
			$GLOBALS['jht_log'][] = array( 'placeholder_query', $GLOBALS['jht_ms']['blog'], $query );
			return array_map( 'strval', array_filter( explode( ',', (string) getenv( 'JHT_PLACEHOLDERS' ) ) ) );
		}
		$GLOBALS['jht_log'][] = array( 'get_col', $GLOBALS['jht_ms']['blog'], $query );
		return array( '_transient_jpkcom_harden_trim_notice_' . $GLOBALS['jht_ms']['blog'] );
	}
}

$GLOBALS['wpdb'] = new JhtWpdb();

// A scratch ABSPATH whose wp-admin includes only record that they were loaded.
$jht_abspath = sys_get_temp_dir() . '/jht-abspath-' . getmypid() . '/';
mkdir( $jht_abspath . 'wp-admin/includes', 0777, true );
foreach ( array( 'user', 'ms' ) as $jht_inc ) {
	file_put_contents( $jht_abspath . 'wp-admin/includes/' . $jht_inc . '.php', "<?php\n\$GLOBALS['jht_log'][] = array( 'require', '" . $jht_inc . ".php' );\n" );
}
define( 'ABSPATH', $jht_abspath );
register_shutdown_function(
	static function () use ( $jht_abspath ): void {
		foreach ( array( 'user', 'ms' ) as $inc ) {
			@unlink( $jht_abspath . 'wp-admin/includes/' . $inc . '.php' );
		}
		@rmdir( $jht_abspath . 'wp-admin/includes' );
		@rmdir( $jht_abspath . 'wp-admin' );
		@rmdir( $jht_abspath );
	}
);

require_once __DIR__ . '/bootstrap.php';

// is_multisite() comes from bootstrap.php and reads this state.
$GLOBALS['jht_state']['multisite'] = 'multisite' === getenv( 'JHT_MODE' );

// After the bootstrap: its reset clears every jht_* global.
$GLOBALS['jht_log'] = array();
$GLOBALS['jht_ms']  = array( 'blog' => 1, 'stack' => array() );

$jht_mode = (string) getenv( 'JHT_MODE' );

if ( 'direct' !== $jht_mode ) {
	define( 'WP_UNINSTALL_PLUGIN', 'jpkcom-harden-trim/jpkcom-harden-trim.php' );
}

register_shutdown_function(
	static function (): void {
		echo json_encode( $GLOBALS['jht_log'] );
	}
);

// Core includes uninstall.php from inside a function, so its top-level variables are not globals.
( static function (): void {
	include dirname( path: __DIR__ ) . '/uninstall.php';
} )();
