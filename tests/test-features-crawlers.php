<?php
/**
 * Tests for includes/features-crawlers.php: the AI agent table, the robots.txt
 * rules and when they cannot act, refusing agents by User-Agent, and the short
 * 404 for scanner paths.
 *
 * Real response headers come from fixture-short-response.php under the
 * built-in web server; the web root cases need their own ABSPATH and run in
 * fixture-robots-state.php.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.4.0
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/stubs-crawlers.php';

foreach ( array( 'settings-schema', 'settings-store', 'features', 'features-security', 'features-crawlers' ) as $cr_module ) {
	require_once dirname( path: __DIR__ ) . '/includes/' . $cr_module . '.php';
}

// A PHP warning or notice in the plugin's code must not go unnoticed; `@` masks the level.
$GLOBALS['cr_php_errors'] = array();
set_error_handler( callback: static function ( int $level, string $message, string $file, int $line ): bool {
	if ( 0 !== ( error_reporting() & $level ) ) {
		$GLOBALS['cr_php_errors'][] = basename( path: $file ) . ":{$line} {$message}";
	}
	return true;
} );

/**
 * Reset the stubs and store settings.
 *
 * @param array<string, mixed> $settings Overrides of the defaults.
 * @return void
 */
function cr_store( array $settings = array() ): void {
	jht_reset_wp();
	$_GET    = array();
	$_SERVER = array_diff_key( $_SERVER, array( 'REQUEST_URI' => 1, 'HTTP_USER_AGENT' => 1 ) );

	if ( isset( $GLOBALS['cr_prefix'] ) ) {
		add_filter( 'rest_url_prefix', static fn(): mixed => $GLOBALS['cr_prefix'][0] );
	}

	$GLOBALS['jht_options']['home']                = 'https://example.test';
	$GLOBALS['jht_options']['siteurl']             = 'https://example.test';
	$GLOBALS['jht_options']['permalink_structure'] = '/%postname%/';
	$GLOBALS['jht_options'][ jpkcom_harden_trim_option_name() ] = array(
		'schema'   => 1,
		'updated'  => '',
		'settings' => array_merge( jpkcom_harden_trim_defaults(), $settings ),
	);
	jpkcom_harden_trim_settings_reset_cache();
}

/**
 * The hooks the registrar adds for some settings, as `hook@priority:callback/args`.
 *
 * @param array<string, mixed> $settings Overrides of the defaults.
 * @return list<string>
 */
function cr_hooks( array $settings ): array {
	cr_store( $settings );
	jpkcom_harden_trim_register_crawlers_features( jpkcom_harden_trim_settings() );
	$found = array();
	foreach ( $GLOBALS['jht_hooks'] as $hook => $priorities ) {
		foreach ( $priorities as $priority => $list ) {
			foreach ( $list as $i => $callback ) {
				$found[] = $hook . '@' . ( PHP_INT_MAX === $priority ? 'MAX' : $priority ) . ':' . str_replace( search: 'jpkcom_harden_trim_', replace: '', subject: (string) $callback ) . '/' . $GLOBALS['jht_hook_argc'][ $hook ][ $priority ][ $i ];
			}
		}
	}
	return $found;
}

$cr_max = static fn( string $hook, string $callback, int $args ): string => "{$hook}@MAX:{$callback}/{$args}";

// Registration.
chk( 'defaults: no hook', array() === cr_hooks( array() ) );
chk( 'training: only the robots.txt filter, at PHP_INT_MAX with 2 arguments', array( $cr_max( 'robots_txt', 'filter_robots_txt', 2 ) ) === cr_hooks( array( 'block_ai_training' => true ) ) );
chk( 'search: only the robots.txt filter', array( $cr_max( 'robots_txt', 'filter_robots_txt', 2 ) ) === cr_hooks( array( 'block_ai_search' => true ) ) );
chk( 'refuse without a group: no hook', array() === cr_hooks( array( 'refuse_ai_agents' => true ) ) );
chk( 'refuse with a group: init 0 as well', array( $cr_max( 'robots_txt', 'filter_robots_txt', 2 ), 'init@0:refuse_ai_agents/1' ) === cr_hooks( array( 'block_ai_search' => true, 'refuse_ai_agents' => true ) ) );
chk( 'scanner: early at init 0, late at template_redirect PHP_INT_MAX', array( 'init@0:scanner_early/1', $cr_max( 'template_redirect', 'scanner_late', 1 ) ) === cr_hooks( array( 'scanner_404' => true ) ) );
$cr_all = cr_hooks( array( 'block_ai_training' => true, 'block_ai_search' => true, 'refuse_ai_agents' => true, 'scanner_404' => true ) );
chk( 'all on: the agent refusal runs before the scanner answer', array( 'init@0:refuse_ai_agents/1', 'init@0:scanner_early/1' ) === array_values( array_filter( $cr_all, static fn( string $h ): bool => str_starts_with( haystack: $h, needle: 'init' ) ) ) );

// The table.
cr_store();
$cr_agents   = jpkcom_harden_trim_ai_agents();
$cr_of       = static fn( string $group ): array => array_keys( array_filter( $cr_agents, static fn( array $a ): bool => $group === $a['group'] ) );
$cr_training = array( '__usage_ai-training', 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'meta-externalagent', 'Amazonbot', 'CCBot', 'Bytespider', 'MistralAI-Training', 'AI2Bot', 'KimiBot' );
$cr_search   = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'meta-webindexer', 'meta-externalfetcher', 'Amzn-SearchBot', 'Amzn-User', 'MistralAI-Index', 'MistralAI-User', 'DuckAssistBot', 'YouBot', 'Kimi-SearchBot', 'Kimi-User', 'ExaSearchBot', 'ExaSearchBot-Images', 'ExaUser', 'ShapBot', 'Shap-User', 'Google-GeminiNotebook' );
chk( 'table: training agents', $cr_training === $cr_of( 'training' ) );
chk( 'table: search and assistant agents', $cr_search === $cr_of( 'search' ) );
chk( 'table: only the robots.txt tokens are not matched by User-Agent', array( '__usage_ai-training', 'Google-Extended', 'Applebot-Extended' ) === array_keys( array_filter( $cr_agents, static fn( array $a ): bool => ! $a['ua'] ) ) );
chk( 'table: every entry has a source and a check date, except Bytespider without an operator page', array( 'Bytespider' ) === array_keys( array_filter( $cr_agents, static fn( array $a ): bool => ! str_starts_with( haystack: $a['source'], needle: 'https://' ) ) ) && array() === array_filter( $cr_agents, static fn( array $a ): bool => 1 !== preg_match( '/\A\d{4}-\d\d-\d\d\z/', $a['checked'] ) ) );
$cr_never = array( 'googlebot', 'bingbot', 'applebot', 'facebookexternalhit', 'meta-externalads', 'googleother', 'google-cloudvertexbot', 'oai-adsbot', 'kagibot', 'diffbot', 'claude-agent', 'google-agent', 'anthropic-ai', 'claude-web', 'facebookbot', 'cohere-ai', 'grokbot', 'xai-bot' );
chk( 'table: never-listed names are absent', array() === array_intersect( $cr_never, array_map( 'strtolower', array_keys( $cr_agents ) ) ) );

// robots.txt.
$cr_core  = "User-agent: *\nDisallow: /wp-admin/\n";
$cr_lines = static fn( array $tokens ): string => 'User-agent: ' . implode( separator: "\nUser-agent: ", array: $tokens ) . "\nDisallow: /\n\n";
cr_store( array( 'block_ai_training' => true ) );
chk( 'robots: one group in front of the existing text', $cr_lines( $cr_training ) . $cr_core === jpkcom_harden_trim_filter_robots_txt( $cr_core, true ) );
chk( 'robots: an int $public, a hidden site and empty output work', $cr_lines( $cr_training ) === jpkcom_harden_trim_filter_robots_txt( '', 0 ) );
chk( 'robots: output that is no string comes back unchanged', null === jpkcom_harden_trim_filter_robots_txt( null ) && array( 1 ) === jpkcom_harden_trim_filter_robots_txt( array( 1 ), true ) );
cr_store( array( 'block_ai_training' => true, 'block_ai_search' => true ) );
chk( 'robots: two groups, training first', $cr_lines( $cr_training ) . $cr_lines( $cr_search ) === jpkcom_harden_trim_robots_rules( jpkcom_harden_trim_settings() ) );
jpkcom_harden_trim_register_crawlers_features( jpkcom_harden_trim_settings() );
add_filter( 'robots_txt', static fn( $output ): string => "User-agent: *\nDisallow:\n", 10, 2 );
add_filter( 'robots_txt', static fn( $output ): string => $output . "Disallow:\n", 10000, 2 );
chk( 'robots: survives a plugin that replaces the text and one that appends', $cr_lines( $cr_training ) . $cr_lines( $cr_search ) . "User-agent: *\nDisallow:\nDisallow:\n" === apply_filters( 'robots_txt', $cr_core, true ) );
cr_store();
chk( 'robots: nothing without a group switch', '' === jpkcom_harden_trim_robots_rules( jpkcom_harden_trim_settings() ) && $cr_core === jpkcom_harden_trim_filter_robots_txt( $cr_core, true ) );

// The table's filter.
$cr_filtered = static function ( mixed $result ): array {
	cr_store( array( 'block_ai_training' => true, 'block_ai_search' => true, 'refuse_ai_agents' => true ) );
	add_filter( 'jpkcom_harden_trim_ai_agents', static fn(): mixed => $result );
	return jpkcom_harden_trim_ai_agents();
};
chk( 'table filter: a result that is no array is ignored', $cr_agents === $cr_filtered( 'nope' ) && $cr_agents === $cr_filtered( null ) );
$cr_own = $cr_filtered( array(
	'MyBot'          => array( 'group' => 'training', 'ua' => true ),
	"Evil\nAllow: /" => array( 'group' => 'training', 'ua' => true ),
	'a.b'            => array( 'group' => 'training', 'ua' => true ),
	''               => array( 'group' => 'training', 'ua' => true ),
	'NoGroup'        => array( 'ua' => true ),
	'OddGroup'       => array( 'group' => 'other', 'ua' => true ),
	'OddUa'          => array( 'group' => 'search', 'ua' => 'yes' ),
	'Text'           => 'training',
	7                => array( 'group' => 'search', 'ua' => true ),
) );
chk( 'table filter: entries with a bad token or shape are dropped', array( 'MyBot', 7 ) === array_keys( $cr_own ) );
chk( 'table filter: the rest is used', "User-agent: MyBot\nDisallow: /\n\nUser-agent: 7\nDisallow: /\n\n" === jpkcom_harden_trim_robots_rules( jpkcom_harden_trim_settings() ) );
$cr_filtered( array() );
chk( 'table filter: an empty table writes no rules', '' === jpkcom_harden_trim_robots_rules( jpkcom_harden_trim_settings() ) );

// Paths.
$cr_paths = array(
	array( '/', '', null ),
	array( '', '', null ),
	array( '/?x=/.env', '', null ),
	array( '/a/b/', '', '/a/b' ),
	array( '//a///b', '', '/a/b' ),
	array( '/%2eenv', '', '/.env' ),
	array( '/%252eenv', '', '/%2eenv' ),
	array( "/a\0b", '', null ),
	array( '/%ff/x', '', null ),
	array( '/a/../b', '', null ),
	array( '/%2e%2e/b', '', null ),
	array( '/./b', '', null ),
	array( '/blog/a', '/blog', '/a' ),
	array( '/blog/', '/blog', null ),
	array( '/blogger/a', '/blog', '/blogger/a' ),
	array( '/x/blog/a', '/blog', '/x/blog/a' ),
);
foreach ( $cr_paths as list( $cr_uri, $cr_home, $cr_want ) ) {
	chk( 'path: ' . json_encode( $cr_uri ) . ( '' === $cr_home ? '' : " below {$cr_home}" ), $cr_want === jpkcom_harden_trim_normalize_path( $cr_uri, $cr_home ) );
}

// The gate: only requests that index.php serves.
cr_store();
chk( 'gate: closed without WP_USE_THEMES', false === jpkcom_harden_trim_is_front_controller() );
chk( 'gate: where index.php does not serve, nobody is refused and no path gets the short 404', null === cr_refused( 'GPTBot/1.4' ) && null === cr_match( '/.env' ) );
define( 'WP_USE_THEMES', true );
chk( 'gate: open for index.php', true === jpkcom_harden_trim_is_front_controller() );
$GLOBALS['jht_cron'] = true;
chk( 'gate: closed for cron', false === jpkcom_harden_trim_is_front_controller() );
unset( $GLOBALS['jht_cron'] );

// User-Agents.
$cr_uas = array(
	'training' => array(
		'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.4; +https://openai.com/gptbot)',
		'Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)',
		'CCBot/2.0 (https://commoncrawl.org/faq/)',
		'meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)',
		'Mozilla/5.0 (compatible) AI2Bot (+https://www.allenai.org/crawler)',
		'Mozilla/5.0 (compatible; Bytespider; spider-feedback@bytedance.com)',
		'gptbot',
	),
	'search'   => array(
		'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36; compatible; OAI-SearchBot/1.4; robots.txt; +https://openai.com/searchbot',
		'Mozilla/5.0 (compatible; Claude-User/1.0; +Claude-User@anthropic.com)',
		'Mozilla/5.0 (compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
		'DuckAssistBot/1.2; (+http://duckduckgo.com/duckassistbot.html)',
		'ExaSearchBot-Images/1.0',
	),
	''         => array(
		'',
		'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0',
		'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
		'WordPress/7.2; https://claudebot.example.com',
		'WordPress/7.2; https://example.com/gptbot',
		'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
		'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
		'Mozilla/5.0 (Macintosh) Version/17.4 Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)',
		'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
		'meta-externalads/1.1',
		'Mozilla/5.0 (X11; Linux) Chrome/140 Safari/537.36; Claude-Agent/1.0',
		'Mozilla/5.0 (compatible; OAI-AdsBot/1.0; +https://openai.com/adsbot)',
		'Google-Extended',
		'MyGPTBot/1.0',
		'GPTBot-Checker/1.0',
	),
);
foreach ( $cr_uas as $cr_group => $cr_list ) {
	foreach ( $cr_list as $cr_ua ) {
		cr_store();
		$cr_hit = null !== jpkcom_harden_trim_match_ai_agent( $cr_ua, 'training' ) ? 'training' : ( null !== jpkcom_harden_trim_match_ai_agent( $cr_ua, 'search' ) ? 'search' : '' );
		chk( "agent [{$cr_group}]: " . substr( string: $cr_ua, offset: 0, length: 90 ), $cr_group === $cr_hit );
	}
}
chk( 'agent: the token comes back as the table spells it', 'GPTBot' === jpkcom_harden_trim_match_ai_agent( 'gptbot/1', 'training' ) );

/**
 * The token refused for one request.
 *
 * @param mixed                $ua       User-Agent, null for none.
 * @param string               $uri      Request URI.
 * @param array<string, mixed> $settings Settings; both groups and the refusal by default.
 * @param array<string, mixed> $get      Query arguments.
 * @return string|null
 */
function cr_refused( mixed $ua, string $uri = '/hello/', array $settings = array(), array $get = array() ): ?string {
	cr_store( $settings + array( 'block_ai_training' => true, 'block_ai_search' => true, 'refuse_ai_agents' => true ) );
	$_SERVER['REQUEST_URI'] = $uri;
	$_GET                   = $get;
	if ( null !== $ua ) {
		$_SERVER['HTTP_USER_AGENT'] = $ua;
	}
	return jpkcom_harden_trim_refused_ai_agent();
}

chk( 'refuse: a training crawler', 'GPTBot' === cr_refused( 'GPTBot/1.4' ) );
chk( 'refuse: on the front page too', 'GPTBot' === cr_refused( 'GPTBot/1.4', '/' ) );
chk( 'refuse: an assistant', 'Claude-User' === cr_refused( 'Claude-User/1.0' ) );
chk( 'refuse: only the group that is on', null === cr_refused( 'Claude-User/1.0', '/hello/', array( 'block_ai_search' => false ) ) && null === cr_refused( 'GPTBot/1.4', '/hello/', array( 'block_ai_training' => false ) ) );
chk( 'refuse: no header, an empty one or an array refuses nobody', null === cr_refused( null ) && null === cr_refused( '' ) && null === cr_refused( array( 'GPTBot' ) ) );
foreach ( array( '/robots.txt', '/robots.txt/', '/robots%2Etxt', '//robots.txt', '/robots.txt?x=1', '/de/robots.txt', '/.well-known/security.txt', '/.well-known', '/blog/.well-known/x' ) as $cr_uri ) {
	chk( "refuse: never for {$cr_uri}", null === cr_refused( 'GPTBot/1.4', $cr_uri ) );
}
chk( 'refuse: never for ?robots=1', null === cr_refused( 'GPTBot/1.4', '/?robots=1', array(), array( 'robots' => '1' ) ) );
foreach ( array( '/wp-json/wp/v2/posts', '/wp-json', '/index.php/wp-json/wp/v2/posts', '/de/wp-json/mcp' ) as $cr_uri ) {
	chk( "refuse: {$cr_uri} is open for assistants, not for training crawlers", null === cr_refused( 'Claude-User/1.0', $cr_uri ) && 'GPTBot' === cr_refused( 'GPTBot/1.4', $cr_uri ) );
}
chk( 'refuse: ?rest_route=/ is open for assistants, not for training crawlers', null === cr_refused( 'Claude-User/1.0', '/?rest_route=/', array(), array( 'rest_route' => '/' ) ) && 'GPTBot' === cr_refused( 'GPTBot/1.4', '/?rest_route=/', array(), array( 'rest_route' => '/' ) ) );
chk( 'refuse: an empty or array rest_route is no REST request', 'Claude-User' === cr_refused( 'Claude-User/1.0', '/', array(), array( 'rest_route' => '' ) ) && 'Claude-User' === cr_refused( 'Claude-User/1.0', '/', array(), array( 'rest_route' => array( '/' ) ) ) );
chk( 'refuse: a path WordPress cannot read exempts nothing', 'GPTBot' === cr_refused( 'GPTBot/1.4', "/%00/robots.txt" ) );

// An empty pattern would match every browser.
$cr_chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';
foreach ( array( 'empty table' => array(), 'no array' => false, 'robots-only entries' => array( 'Google-Extended' => array( 'group' => 'training', 'ua' => false ) ) ) as $cr_name => $cr_table ) {
	$cr_filtered( $cr_table );
	$_SERVER['REQUEST_URI'] = '/';
	$cr_ok                  = true;
	foreach ( array( $cr_chrome, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '(x)' ) as $cr_ua ) {
		$_SERVER['HTTP_USER_AGENT'] = $cr_ua;
		$cr_ok                      = $cr_ok && null === jpkcom_harden_trim_refused_ai_agent();
	}
	chk( "refuse: {$cr_name} refuses neither Chrome nor Googlebot", $cr_ok );
}

$cr_seen = array();
$cr_let  = static function ( mixed $answer ) use ( &$cr_seen ): ?string {
	cr_store( array( 'block_ai_training' => true, 'refuse_ai_agents' => true ) );
	add_filter( 'jpkcom_harden_trim_refuse_ai_agent', static function ( $refuse, $token, $group ) use ( &$cr_seen, $answer ): mixed {
		$cr_seen = array( $refuse, $token, $group );
		return $answer;
	}, 10, 3 );
	$_SERVER['REQUEST_URI']     = '/';
	$_SERVER['HTTP_USER_AGENT'] = 'GPTBot/1.4';
	return jpkcom_harden_trim_refused_ai_agent();
};
chk( 'refuse filter: gets true, the token and the group; only true refuses', null === $cr_let( false ) && array( true, 'GPTBot', 'training' ) === $cr_seen && null === $cr_let( 1 ) && 'GPTBot' === $cr_let( true ) );

// Scanner paths.
$cr_stage = static function ( string $uri, array $rules = array(), string $home = '', string $base = 'search', string $rest = 'wp-json' ): ?string {
	$path = jpkcom_harden_trim_normalize_path( $uri, $home );
	return null === $path ? null : jpkcom_harden_trim_scanner_stage( $path, $rest, $base, $rules );
};
$cr_scan = array(
	'early' => array( '/.env', '/.env/', '//.env', '/%2eenv', '/.ENV?x=1', '/.env.production', '/.env-bak', '/.env_old', '/app/.env', '/index.php/.env', '/.git/config', '/.git', '/.git/', '/old/.svn/entries', '/.hg/store', '/.git/a%0Ab', '/research/.env', '/xwp-json/.env', '/.bzr/README', '/.aws/credentials', '/.ssh/id_rsa', '/.vscode/sftp.json', '/.idea/workspace.xml', '/.DS_Store', '/.htaccess', '/.htpasswd', '/.npmrc', '/.git-credentials', '/.gitconfig', '/.gitignore', '/.gitmodules', '/wp-config.php.bak', '/wp-config.php.bak/', '/wp-config.php~', '/wp-config.php.swp', '/.wp-config.php.swp', '/.wp-config.php.swo', '/wp-config.bak', '/wp-config.old', '/wp-config.txt', '/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php', '/phpunit/eval-stdin.php' ),
	'late'  => array( '/backup.sql', '/backup.sql/', '/dump.SQL.gz', '/dump.sql.tar.gz', '/a/b/db.sql.zip', '/b%61ckup.sql', '/wp-content/uploads/dump.sql.7z', '/intro.sql' ),
	''      => array( '/', '/?f=.env', '/?s=.git/config', '/search/.env', '/search/.env/', '/index.php/search/.env', '/de/search/wp-config.php.bak', '/search/.git/config', '/wp-json/x/.git/y', '/wp-json/x.sql', '/.well-known/security.txt', '/.well-known/acme-challenge/.env', '/.WELL-KNOWN/x.sql', '/.well-known', '/environment/', '/env/', '/.environment', '/git/', '/gitignore/', '/.net/', '/asp.net/', '/.github/x', '/wp-config-bak', '/wp-config-php-bak/', '/wp-config.php', '/wp-config-sample.php', '/wp-config.html', '/wp-config', '/backup/', '/backup-sql/', '/mysql/', '/sql', '/backup.sql.html', '/backup.sql/feed/', '/backup.zip', '/phpmyadmin/', '/administrator/', '/vendor/', '/phpunit/', '/eval-stdin.php', '/.env/x', '/wp-sitemap.xml', '/robots.txt', '/feed/', '/..%2f.env', '/%2e%2e/.git/config', '/.env%00', '/%ff/.env', '/hallo.sql-kurs/' ),
);
foreach ( $cr_scan as $cr_want => $cr_list ) {
	foreach ( $cr_list as $cr_uri ) {
		chk( 'scanner [' . ( '' === $cr_want ? 'WordPress' : $cr_want ) . "]: {$cr_uri}", $cr_want === (string) $cr_stage( $cr_uri ) );
	}
}
$cr_rule = array( 'suche/(.+)/?$' => 'index.php?s=$matches[1]' );
chk( 'scanner: a stored rule of a renamed search base exempts, with a language prefix too', null === $cr_stage( '/suche/.env', $cr_rule ) && null === $cr_stage( '/de/suche/.env', $cr_rule ) && null === $cr_stage( '/suche/x.sql', array( 'suche/(.+)/page/?([0-9]{1,})/?$' => 'index.php?s=$matches[1]&paged=$matches[2]', 'suche/(.+)/?$' => 'index.php?lang=de&s=$matches[1]' ) ) );
chk( 'scanner: a rule or a search base stored percent-encoded exempts, as core matches it', null === $cr_stage( '/b%C3%BAsqueda/.env', array( 'b%C3%BAsqueda/(.+)/?$' => 'index.php?s=$matches[1]' ) ) && null === $cr_stage( '/b%C3%BAsqueda/.env', array(), '', 'b%C3%BAsqueda' ) && null === $cr_stage( '/b%C3%BAsqueda/.env', array( 'búsqueda/(.+)/?$' => 'index.php?s=$matches[1]' ) ) );
chk( 'scanner: a search term with a line break is still a search', null === $cr_stage( '/suche/.git/a%0Ab', $cr_rule ) && null === $cr_stage( '/suche/phpunit/x%0Ay/eval-stdin.php', $cr_rule ) && 'early' === $cr_stage( '/x%0Asuche/.env', $cr_rule ) );
chk( 'scanner: what a stored rule holds percent-encoded is text, not pattern', null === $cr_stage( '/c%2B%2B/.env', array( 'c%2B%2B/(.+)/?$' => 'index.php?s=$matches[1]' ) ) && null === $cr_stage( '/suche%28x%29/.env', array( 'suche%28x%29/(.+)/?$' => 'index.php?s=$matches[1]' ) ) && 'early' === $cr_stage( '/app/.env', array( 'a%7Cb/(.+)/?$' => 'index.php?s=$matches[1]' ) ) );
chk( 'scanner: without a stored rule the renamed base is unknown', 'early' === $cr_stage( '/suche/.env' ) );
chk( 'scanner: the rule must start at a segment', 'early' === $cr_stage( '/besuche/.env', $cr_rule ) );
chk( 'scanner: a rule for another argument does not exempt', 'early' === $cr_stage( '/docs/.env', array( 'docs/(.+)/?$' => 'index.php?docs=$matches[1]', '(.+)' => 'index.php?pagename=$matches[1]' ) ) );
chk( 'scanner: broken stored rules count as no match, without a warning', 'early' === $cr_stage( '/.env', array( '(((' => 'index.php?s=$matches[1]', 'x' => array( 's=$matches[1]' ), 5 => 'index.php?s=$matches[1]' ) ) );
chk( 'scanner: a home path called /search is not the search', 'early' === $cr_stage( '/search/.env', array(), '/search' ) );
chk( 'scanner: an empty search base or REST prefix exempts nothing', 'early' === $cr_stage( '/x/.env', array(), '', '', '' ) );
chk( 'scanner: a REST prefix with a slash', null === $cr_stage( '/api/v1/a.sql', array(), '', 'search', 'api/v1' ) && 'late' === $cr_stage( '/api/a.sql', array(), '', 'search', 'api/v1' ) );

/**
 * The stage of one request with the site's own values.
 *
 * @param string $uri     Request URI.
 * @param mixed  $rules   The stored rewrite_rules option.
 * @param mixed  $answer  What the path filter returns; null adds no filter.
 * @return string|null
 */
function cr_match( string $uri, mixed $rules = '', mixed $answer = null ): ?string {
	cr_store( array( 'scanner_404' => true ) );
	$GLOBALS['jht_options']['rewrite_rules'] = $rules;
	$GLOBALS['cr_filter']                    = array();
	add_filter( 'jpkcom_harden_trim_scanner_path', static function ( $answer_so_far, $path, $stage ) use ( $answer ): mixed {
		$GLOBALS['cr_filter'][] = array( $answer_so_far, $path, $stage );
		return $answer ?? $answer_so_far;
	}, 10, 3 );
	$_SERVER['REQUEST_URI'] = $uri;
	return jpkcom_harden_trim_scanner_match();
}
chk( 'scanner match: reads the request, filter gets true, path and stage', 'early' === cr_match( '/a/.env?x' ) && array( array( true, '/a/.env', 'early' ) ) === $GLOBALS['cr_filter'] );
chk( 'scanner match: the filter is not asked for a normal page', null === cr_match( '/hello/' ) && array() === $GLOBALS['cr_filter'] );
chk( 'scanner match: only true answers', null === cr_match( '/.env', '', false ) && null === cr_match( '/.env', '', 1 ) );
chk( 'scanner match: uses the stored rules', null === cr_match( '/suche/.env', $cr_rule ) && 'late' === cr_match( '/x.sql', $cr_rule ) );
$GLOBALS['wp_rewrite']->search_base = 'buscar';
chk( 'scanner match: the search base of the site', null === cr_match( '/buscar/.env' ) && 'early' === cr_match( '/search/.env' ) );
$GLOBALS['wp_rewrite']->search_base = 'search';

// The site's own values: REST prefix and home path.
$cr_prefixed = static function ( mixed $prefix, callable $run ): mixed {
	$GLOBALS['cr_prefix'] = array( $prefix );
	try {
		return $run();
	} finally {
		unset( $GLOBALS['cr_prefix'] );
	}
};
foreach ( array( 'false' => false, 'null' => null, 'an int' => 0, 'an array' => array( 'wp-json' ), 'an empty string' => '' ) as $cr_name => $cr_prefix ) {
	chk( "REST prefix filtered to {$cr_name}: exempts nothing and breaks nothing", true === $cr_prefixed( $cr_prefix, static fn(): bool => null === cr_refused( $cr_chrome ) && 'Claude-User' === cr_refused( 'Claude-User/1.0', '/wp-json/x' ) && null === cr_match( '/hello/' ) && 'early' === cr_match( '/wp-json/.env' ) ) );
}
chk( 'REST prefix: slashes around it and percent-encoding do not matter', true === $cr_prefixed( '/api/', static fn(): bool => null === cr_refused( 'Claude-User/1.0', '/api/x' ) && null === cr_match( '/api/x.sql' ) ) && true === $cr_prefixed( 'b%C3%BA', static fn(): bool => null === cr_refused( 'Claude-User/1.0', '/b%C3%BA/mcp' ) && null === cr_match( '/b%C3%BA/.env' ) ) );
chk( 'REST prefix: a renamed one counts for the refusal and the scanner', true === $cr_prefixed( 'api', static fn(): bool => null === cr_refused( 'Claude-User/1.0', '/api/wp/v2/posts' ) && 'Claude-User' === cr_refused( 'Claude-User/1.0', '/wp-json/wp/v2/posts' ) && null === cr_match( '/api/x.sql' ) && 'early' === cr_match( '/wp-json/.env' ) ) );
cr_store();
$GLOBALS['jht_options']['home'] = 'https://example.test/search';
$_SERVER['REQUEST_URI']         = '/search/.env';
chk( 'scanner match: the path of the home address is not part of the request', '/.env' === jpkcom_harden_trim_request_path() && 'early' === jpkcom_harden_trim_scanner_match() );
cr_store();
$_SERVER['REQUEST_URI'] = array( '/.env' );
chk( 'scanner match: a missing or odd REQUEST_URI is no match', null === jpkcom_harden_trim_scanner_match() );

// When the rules cannot act. ABSPATH differs per case, so each runs in its own process.
$cr_web = sys_get_temp_dir() . '/jht-robots-' . getmypid();
mkdir( directory: $cr_web . '/wp', recursive: true );
mkdir( directory: $cr_web . '/clean/wp', recursive: true );
file_put_contents( filename: $cr_web . '/robots.txt', data: "User-agent: *\n" );
$cr_state = static function ( string $abspath, array $options = array(), array $main = array() ): string {
	$env = array( 'JHT_ABSPATH' => $abspath, 'JHT_OPTIONS' => (string) json_encode( $options ) );
	$run = jht_run_fixture( __DIR__ . '/fixture-robots-state.php', array() === $main ? $env : $env + array( 'JHT_MAIN_OPTIONS' => (string) json_encode( $main ) ) );
	return trim( string: $run['out'] );
};
chk( 'state: nothing stands in the way', 'null' === $cr_state( "{$cr_web}/clean/" ) );
chk( 'state: a physical robots.txt in the web root', 'static_robots' === $cr_state( "{$cr_web}/" ) );
chk( 'state: core in /wp, the file one level up', 'static_robots' === $cr_state( "{$cr_web}/wp/", array( 'siteurl' => 'https://example.test/wp' ) ) );
chk( 'state: core in /wp without a file', 'null' === $cr_state( "{$cr_web}/clean/wp/", array( 'siteurl' => 'https://example.test/wp' ) ) );
chk( 'state: the web root cannot be told, so the file is not reported', 'null' === $cr_state( "{$cr_web}/", array( 'siteurl' => 'https://example.test/cms' ) ) );
chk( 'state: home with a path comes first', 'home_path' === $cr_state( "{$cr_web}/", array( 'home' => 'https://example.test/blog', 'permalink_structure' => '' ) ) );
chk( 'state: home with a trailing slash has no path', 'null' === $cr_state( "{$cr_web}/clean/", array( 'home' => 'https://example.test/' ) ) );
chk( 'state: a physical file comes before plain permalinks', 'static_robots' === $cr_state( "{$cr_web}/", array( 'permalink_structure' => '' ) ) );
chk( 'state: plain permalinks', 'plain_permalinks' === $cr_state( "{$cr_web}/clean/", array( 'permalink_structure' => '' ) ) );
// Core creates the siteurl of a sub-site without its own directory, so only the main site knows it.
$cr_sub   = array( 'home' => 'https://shop.example', 'siteurl' => 'https://shop.example' );
$cr_main  = array( 'home' => 'https://example.test', 'siteurl' => 'https://example.test' );
$cr_in_wp = array( 'siteurl' => 'https://example.test/wp' ) + $cr_main;
$cr_blog  = array( 'home' => 'https://example.test/blog/', 'siteurl' => 'https://example.test/blog/' );
chk( 'state: a sub-site with core in /wp finds the file one level up', 'static_robots' === $cr_state( "{$cr_web}/wp/", $cr_sub, $cr_in_wp ) );
chk( 'state: a sub-site with core in /wp without a file', 'null' === $cr_state( "{$cr_web}/clean/wp/", $cr_sub, $cr_in_wp ) );
chk( 'state: a sub-site of a network in the web root', 'static_robots' === $cr_state( "{$cr_web}/", $cr_sub, $cr_main ) && 'null' === $cr_state( "{$cr_web}/clean/", $cr_sub, $cr_main ) );
chk( 'state: a sub-site with its own domain, in a network below a path, is served from the directory of core', 'static_robots' === $cr_state( "{$cr_web}/", $cr_sub, $cr_blog ) );
chk( 'state: the same network with core in its own directory there', 'static_robots' === $cr_state( "{$cr_web}/wp/", $cr_sub, array( 'siteurl' => 'https://example.test/blog/wp' ) + $cr_blog ) );
$cr_shut = jht_run_fixture( __DIR__ . '/fixture-robots-state.php', array( 'JHT_ABSPATH' => "{$cr_web}/", 'JHT_OPTIONS' => '[]', 'JHT_BASEDIR' => dirname( path: __DIR__ ) ) );
chk( 'state: a web root open_basedir excludes gives no warning', 'null' === trim( string: $cr_shut['out'] ) );
unlink( filename: $cr_web . '/robots.txt' );
foreach ( array( '/clean/wp', '/clean', '/wp', '' ) as $cr_dir ) {
	rmdir( directory: $cr_web . $cr_dir );
}

/**
 * Fetch requests from fixture-short-response.php under the built-in web server.
 *
 * @param array<string, array{0: string, 1?: array<string, string>, 2?: string}> $requests Name => URI, headers, method.
 * @return array<string, array{status: int, headers: array<string, list<string>>, body: string}>
 */
function cr_serve( array $requests ): array {
	$probe = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );
	if ( false === $probe ) {
		return array();
	}
	$port = (int) substr( string: (string) strrchr( haystack: (string) stream_socket_get_name( socket: $probe, remote: false ), needle: ':' ), offset: 1 );
	fclose( stream: $probe );

	$cmd  = array( PHP_BINARY, '-d', 'expose_php=1', '-d', 'error_reporting=-1', '-d', 'display_errors=1', '-d', 'output_buffering=0', '-S', '127.0.0.1:' . $port, __DIR__ . '/fixture-short-response.php' );
	$proc = proc_open( command: $cmd, descriptor_spec: array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ), pipes: $pipes, cwd: dirname( path: __DIR__ ) );
	if ( ! is_resource( $proc ) ) {
		return array();
	}

	$out = array();
	try {
		$deadline = microtime( as_float: true ) + 10.0;
		while ( microtime( as_float: true ) < $deadline ) {
			$conn = @fsockopen( hostname: '127.0.0.1', port: $port, timeout: 0.2 );
			if ( false !== $conn ) {
				fclose( stream: $conn );
				break;
			}
			usleep( microseconds: 50000 );
		}
		foreach ( $requests as $name => $request ) {
			// A raw socket: file_get_contents() would normalise the path and hide a body after HEAD.
			$conn = fsockopen( hostname: '127.0.0.1', port: $port, timeout: 5 );
			$head = ( $request[2] ?? 'GET' ) . ' ' . $request[0] . " HTTP/1.0\r\nHost: example.test\r\n";
			foreach ( $request[1] ?? array() as $header => $value ) {
				$head .= "{$header}: {$value}\r\n";
			}
			fwrite( stream: $conn, data: $head . "\r\n" );
			$raw = (string) stream_get_contents( stream: $conn );
			fclose( stream: $conn );
			list( $top, $body ) = array_pad( array: explode( separator: "\r\n\r\n", string: $raw, limit: 2 ), length: 2, value: '' );
			$lines   = explode( separator: "\r\n", string: $top );
			$headers = array();
			foreach ( array_slice( array: $lines, offset: 1 ) as $line ) {
				list( $key, $value )                        = array_pad( array: explode( separator: ':', string: $line, limit: 2 ), length: 2, value: '' );
				$headers[ strtolower( string: $key ) ][] = trim( string: $value );
			}
			$out[ $name ] = array( 'status' => (int) ( explode( separator: ' ', string: $lines[0] )[1] ?? 0 ), 'headers' => $headers, 'body' => $body );
		}
	} finally {
		proc_terminate( process: $proc );
		proc_close( process: $proc );
	}
	return $out;
}

$cr_on     = array( 'X-Jht-On' => 'block_ai_training,refuse_ai_agents,scanner_404' );
$cr_bot    = $cr_on + array( 'User-Agent' => 'GPTBot/1.4' );
$cr_got    = cr_serve( array(
	'page'       => array( '/hello/', $cr_on ),
	'403'        => array( '/hello/', $cr_bot ),
	'403 head'   => array( '/hello/', $cr_bot, 'HEAD' ),
	'403 robots' => array( '/robots.txt', $cr_bot ),
	'403 early'  => array( '/.env', $cr_bot ),
	'404 early'  => array( '/.env', $cr_on ),
	'404 late'   => array( '/backup.sql', $cr_on + array( 'X-Jht-Code' => '404' ) ),
	'late 200'   => array( '/backup.sql', $cr_on + array( 'X-Jht-Code' => '200' ) ),
	'late found' => array( '/backup.sql', $cr_on + array( 'X-Jht-Code' => '404', 'X-Jht-Found' => '1' ) ),
	'late 410'   => array( '/backup.sql', $cr_on + array( 'X-Jht-Code' => '410' ) ),
	'late early' => array( '/nope/', $cr_on + array( 'X-Jht-Code' => '404' ) ),
	'off'        => array( '/.env', array( 'X-Jht-Code' => '404', 'User-Agent' => 'GPTBot/1.4' ) ),
	'nosniff'    => array( '/.env', $cr_on + array( 'X-Jht-Nosniff' => '1' ) ),
	'printed'    => array( '/.env', $cr_on + array( 'X-Jht-Printed' => '1' ) ),
	'no finger'  => array( '/.env', array( 'X-Jht-On' => 'scanner_404', 'X-Jht-Off' => 'fingerprint_headers,header_nosniff' ) ),
) );
chk( 'server: answered every request', 15 === count( $cr_got ) && array() === array_filter( $cr_got, static fn( array $r ): bool => 0 === $r['status'] ) );
$cr_is = static function ( string $name, int $status, string $body ) use ( $cr_got ): bool {
	$r = $cr_got[ $name ] ?? null;
	return null !== $r && $status === $r['status'] && $body === $r['body'];
};
$cr_head = static fn( string $name, string $header ): array => $cr_got[ $name ]['headers'][ $header ] ?? array();
chk( 'response: a normal page is untouched', $cr_is( 'page', 200, 'THEME' ) );
chk( 'response: 403 with one line', $cr_is( '403', 403, "Forbidden.\n" ) );
chk( 'response: HEAD gets no body', $cr_is( '403 head', 403, '' ) );
chk( 'response: robots.txt is never refused', $cr_is( '403 robots', 200, 'THEME' ) );
chk( 'response: the refusal goes before the scanner answer', $cr_is( '403 early', 403, "Forbidden.\n" ) );
chk( 'response: early 404', $cr_is( '404 early', 404, "Not found.\n" ) );
chk( 'response: late 404 after WordPress decided on 404', $cr_is( '404 late', 404, "Not found.\n" ) );
chk( 'response: late leaves a page that exists alone', $cr_is( 'late 200', 200, 'THEME' ) );
chk( 'response: late leaves a page alone that another plugin sends with a 404 status', $cr_is( 'late found', 404, 'THEME' ) );
chk( 'response: late leaves a configured 410 alone', $cr_is( 'late 410', 410, 'THEME' ) );
chk( 'response: any other 404 keeps the theme page', $cr_is( 'late early', 404, 'THEME' ) );
chk( 'response: nothing happens while the switches are off', $cr_is( 'off', 404, 'THEME' ) );
foreach ( array( '403', '404 early', '404 late' ) as $cr_name ) {
	chk( "headers {$cr_name}: plain text, noindex, not cacheable", array( 'text/plain; charset=utf-8' ) === $cr_head( $cr_name, 'content-type' ) && array( 'noindex, nofollow' ) === $cr_head( $cr_name, 'x-robots-tag' ) && str_contains( haystack: $cr_head( $cr_name, 'cache-control' )[0] ?? '', needle: 'no-store' ) );
	chk( "headers {$cr_name}: the security headers of the settings, once, and no X-Powered-By", array( 'nosniff' ) === $cr_head( $cr_name, 'x-content-type-options' ) && array() === $cr_head( $cr_name, 'x-powered-by' ) );
}
chk( 'headers 403: page caches are told not to store it', array( '0' ) === $cr_head( '403', 'x-accel-expires' ) && array( '1' ) === $cr_head( '403', 'x-jht-donotcachepage' ) );
chk( 'headers 404: no such request to page caches', array() === $cr_head( '404 early', 'x-accel-expires' ) && array( '0' ) === $cr_head( '404 early', 'x-jht-donotcachepage' ) );
chk( 'headers: nosniff another plugin already sent is not doubled', array( 'nosniff' ) === $cr_head( 'nosniff', 'x-content-type-options' ) );
chk( 'headers: both switches off leave X-Powered-By and send no nosniff', 1 === count( $cr_head( 'no finger', 'x-powered-by' ) ) && array() === $cr_head( 'no finger', 'x-content-type-options' ) );
chk( 'headers already sent: body follows, no warning', "printed\nNot found.\n" === ( $cr_got['printed']['body'] ?? '' ) );

define( 'WP_CLI', true );
chk( 'gate: closed under WP-CLI', false === jpkcom_harden_trim_is_front_controller() );
chk( 'no PHP warning or notice in the whole run' . ( array() === $GLOBALS['cr_php_errors'] ? '' : ': ' . $GLOBALS['cr_php_errors'][0] ), array() === $GLOBALS['cr_php_errors'] );

summary();
