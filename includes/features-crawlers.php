<?php
/**
 * Crawler and scanner features
 *
 * Four switches, all off by default and in no preset. Two ask AI crawlers
 * through robots.txt to stay away (training data, and search and assistants),
 * one additionally answers 403 to their User-Agents, and one answers requests
 * for paths such as /.env or /backup.sql with a short 404 instead of a theme
 * page. Nothing is counted, stored or logged. All of them are global: the
 * requests are anonymous. Core line references are WordPress 7.2.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.4.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_register_crawlers_features' ) ) {

	/**
	 * Register the hooks of the active crawler and scanner features.
	 *
	 * @since 1.4.0
	 *
	 * @param array<string, mixed> $settings Effective settings.
	 * @return void
	 */
	function jpkcom_harden_trim_register_crawlers_features( array $settings ): void {

		if ( array() !== jpkcom_harden_trim_ai_groups( $settings ) ) {
			// PHP_INT_MAX is required: The SEO Framework and Rank Math replace the whole
			// text at 10, All in One SEO rewrites it at 10000 and can drop groups.
			add_filter( 'robots_txt', 'jpkcom_harden_trim_filter_robots_txt', PHP_INT_MAX, 2 );

			if ( true === ( $settings['refuse_ai_agents'] ?? false ) ) {
				// Added before the scanner answer: if both match, the 403 goes first.
				add_action( 'init', 'jpkcom_harden_trim_refuse_ai_agents', 0 );
			}
		}

		if ( true === ( $settings['scanner_404'] ?? false ) ) {
			add_action( 'init', 'jpkcom_harden_trim_scanner_early', 0 );

			// After every redirect and 404 counter: Redirection, Rank Math, core's
			// redirect_canonical() (10), Defender (10) and Wordfence (1001).
			add_action( 'template_redirect', 'jpkcom_harden_trim_scanner_late', PHP_INT_MAX );
		}
	}

}

// The AI agents.

if ( ! function_exists( function: 'jpkcom_harden_trim_ai_agents' ) ) {

	/**
	 * The AI agents both mechanisms use: the one table everything reads.
	 *
	 * Deliberately absent: search engines and link previews (Googlebot, bingbot,
	 * Applebot, facebookexternalhit), ads and general-purpose crawlers
	 * (meta-externalads, OAI-AdsBot, GoogleOther, Google-CloudVertexBot), and
	 * browsers an AI operates for a visitor (Claude-Agent, Google-Agent). Check
	 * the operators' pages before a release that touches this table.
	 *
	 * @since 1.4.0
	 *
	 * @return array<string, array{group: string, ua: bool, source: string, checked: string}>
	 *         Token => group `training` or `search`, whether the token is sent in the
	 *         User-Agent (false: robots.txt only), the operator's page, last check.
	 */
	function jpkcom_harden_trim_ai_agents(): array {
		static $builtin = null;

		if ( null === $builtin ) {
			$checked   = '2026-12-16';
			$openai    = 'https://developers.openai.com/api/docs/bots';
			$anthropic = 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler';
			$meta      = 'https://developers.facebook.com/documentation/sharing/webmasters/web-crawlers';
			$amazon    = 'https://developer.amazon.com/amazonbot';
			$mistral   = 'https://docs.mistral.ai/robots';
			$kimi      = 'https://www.kimi.ai/policies/kimi-crawlers';
			$exa       = 'https://crawler.exa.ai/';
			$parallel  = 'https://parallel.ai/parallel-web-systems-bots';
			$pplx      = 'https://docs.perplexity.ai/docs/resources/perplexity-crawlers';

			$training = array(
				// Shared signal, an Internet-Draft. The only robots.txt training opt-out Bing offers.
				'__usage_ai-training' => array( false, 'https://datatracker.ietf.org/doc/draft-kelley-aipref-training-preference-signal/' ),
				'GPTBot'              => array( true, $openai ),
				'ClaudeBot'           => array( true, $anthropic ),
				'Google-Extended'     => array( false, 'https://developers.google.com/crawling/docs/google-extended' ),
				'Applebot-Extended'   => array( false, 'https://support.apple.com/en-us/119829' ),
				'meta-externalagent'  => array( true, $meta ),
				'Amazonbot'           => array( true, $amazon ),
				'CCBot'               => array( true, 'https://commoncrawl.org/ccbot' ),
				// ByteDance has no readable operator page.
				'Bytespider'          => array( true, '' ),
				'MistralAI-Training'  => array( true, $mistral ),
				// Its page documents only filtering by User-Agent, so only the 403 is reliable.
				'AI2Bot'              => array( true, 'https://allenai.org/crawler' ),
				'KimiBot'             => array( true, $kimi ),
			);

			$search = array(
				'OAI-SearchBot'         => array( true, $openai ),
				'ChatGPT-User'          => array( true, $openai ),
				'Claude-SearchBot'      => array( true, $anthropic ),
				'Claude-User'           => array( true, $anthropic ),
				'PerplexityBot'         => array( true, $pplx ),
				'Perplexity-User'       => array( true, $pplx ),
				'meta-webindexer'       => array( true, $meta ),
				'meta-externalfetcher'  => array( true, $meta ),
				'Amzn-SearchBot'        => array( true, $amazon ),
				'Amzn-User'             => array( true, $amazon ),
				'MistralAI-Index'       => array( true, $mistral ),
				'MistralAI-User'        => array( true, $mistral ),
				'DuckAssistBot'         => array( true, 'https://duckduckgo.com/duckduckgo-help-pages/results/duckassistbot' ),
				'YouBot'                => array( true, 'https://docs.you.com/youbot' ),
				'Kimi-SearchBot'        => array( true, $kimi ),
				'Kimi-User'             => array( true, $kimi ),
				'ExaSearchBot'          => array( true, $exa ),
				'ExaSearchBot-Images'   => array( true, $exa ),
				'ExaUser'               => array( true, $exa ),
				'ShapBot'               => array( true, $parallel ),
				// Not documented to follow robots.txt; only the 403 is sure to act.
				'Shap-User'             => array( true, $parallel ),
				// Ignores robots.txt; only the 403 acts.
				'Google-GeminiNotebook' => array( true, 'https://developers.google.com/crawling/docs/crawlers-fetchers/google-gemininotebook' ),
			);

			$builtin = array();

			foreach ( array( 'training' => $training, 'search' => $search ) as $group => $agents ) {
				foreach ( $agents as $token => list( $ua, $source ) ) {
					$builtin[ $token ] = array(
						'group'   => $group,
						'ua'      => $ua,
						'source'  => $source,
						'checked' => $checked,
					);
				}
			}
		}

		/**
		 * Filters the AI agents.
		 *
		 * Entries with a token outside A-Z, a-z, 0-9, `_` and `-`, an unknown
		 * group or a `ua` that is no bool are dropped; a result that is not an
		 * array is ignored.
		 *
		 * @since 1.4.0
		 *
		 * @param array<string, array{group: string, ua: bool, source: string, checked: string}> $agents Token => entry.
		 */
		$agents = apply_filters( 'jpkcom_harden_trim_ai_agents', $builtin );

		if ( ! is_array( $agents ) ) {
			return $builtin;
		}

		return array_filter(
			array: $agents,
			callback: static fn( mixed $agent, int|string $token ): bool => is_array( $agent )
				&& in_array( needle: $agent['group'] ?? null, haystack: array( 'training', 'search' ), strict: true )
				&& is_bool( $agent['ua'] ?? null )
				&& 1 === preg_match( pattern: '/\A[A-Za-z0-9_-]+\z/', subject: (string) $token ),
			mode: ARRAY_FILTER_USE_BOTH
		);
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_ai_groups' ) ) {

	/**
	 * The agent groups that are switched on.
	 *
	 * @since 1.4.0
	 *
	 * @param array<string, mixed> $settings Effective settings.
	 * @return list<string> `training`, `search`, both or none, in this order.
	 */
	function jpkcom_harden_trim_ai_groups( array $settings ): array {
		$groups = array();

		foreach ( array( 'training', 'search' ) as $group ) {
			if ( true === ( $settings[ 'block_ai_' . $group ] ?? false ) ) {
				$groups[] = $group;
			}
		}

		return $groups;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_ai_tokens' ) ) {

	/**
	 * The tokens of one agent group.
	 *
	 * @since 1.4.0
	 *
	 * @param string $group   `training` or `search`.
	 * @param bool   $ua_only Only tokens that are sent in the User-Agent.
	 * @return list<string>
	 */
	function jpkcom_harden_trim_ai_tokens( string $group, bool $ua_only = false ): array {
		$tokens = array();

		foreach ( jpkcom_harden_trim_ai_agents() as $token => $agent ) {
			if ( $group === $agent['group'] && ( $agent['ua'] || ! $ua_only ) ) {
				$tokens[] = (string) $token;
			}
		}

		return $tokens;
	}

}

// robots.txt.

if ( ! function_exists( function: 'jpkcom_harden_trim_robots_rules' ) ) {

	/**
	 * The robots.txt rules of the active groups, each followed by a blank line.
	 *
	 * No comment and no plugin name: either would identify the plugin.
	 *
	 * @since 1.4.0
	 *
	 * @param array<string, mixed> $settings Effective settings.
	 * @return string Rules, '' when there is nothing to add.
	 */
	function jpkcom_harden_trim_robots_rules( array $settings ): string {
		$rules = '';

		foreach ( jpkcom_harden_trim_ai_groups( $settings ) as $group ) {
			$tokens = jpkcom_harden_trim_ai_tokens( $group );

			if ( array() !== $tokens ) {
				$rules .= 'User-agent: ' . implode( separator: "\nUser-agent: ", array: $tokens ) . "\nDisallow: /\n\n";
			}
		}

		return $rules;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_filter_robots_txt' ) ) {

	/**
	 * `robots_txt` callback: put the rules in front of the existing text.
	 *
	 * In front, so that a bare `Disallow:` line another callback appends still
	 * belongs to the `*` group. Pure (no header, no exit, no is_robots()):
	 * Rank Math and Defender apply the filter outside a robots.txt request.
	 * `$public` is ignored, the rules are useful on a hidden site as well.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $output The robots.txt text so far.
	 * @param mixed $public Whether the site is public (unused; not always a bool).
	 * @return mixed The text with the rules, or the unchanged value when it is no string.
	 */
	function jpkcom_harden_trim_filter_robots_txt( mixed $output, mixed $public = null ): mixed {
		return is_string( $output ) ? jpkcom_harden_trim_robots_rules( jpkcom_harden_trim_settings() ) . $output : $output;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_robots_root' ) ) {

	/**
	 * The directory the web server serves as the top of the host.
	 *
	 * Only meaningful while the home address has no path. Not get_home_path(),
	 * which reads SCRIPT_FILENAME and fails over REST and WP-CLI when core sits
	 * in its own directory: what the path of the `siteurl` option has beyond
	 * that of `home` is then removed from the end of ABSPATH. On a network both
	 * come from the main site, because core creates the `siteurl` of a sub-site
	 * without its own directory.
	 *
	 * @since 1.4.0
	 * @since 1.4.1 Reads the options of the main site on a network.
	 *
	 * @return string|null Path with a trailing slash, null when it cannot be told.
	 */
	function jpkcom_harden_trim_robots_root(): ?string {
		$root = rtrim( string: str_replace( search: '\\', replace: '/', subject: ABSPATH ), characters: '/' ) . '/';
		$main = is_multisite() ? get_main_site_id() : null;
		$path = static fn( string $option ): string => trim( string: (string) wp_parse_url( (string) ( null === $main ? get_option( $option ) : get_blog_option( $main, $option ) ), PHP_URL_PATH ), characters: '/' );
		$home = $path( 'home' );
		$core = $path( 'siteurl' );

		if ( '' !== $home && str_starts_with( haystack: $core . '/', needle: $home . '/' ) ) {
			$core = ltrim( string: substr( string: $core, offset: strlen( string: $home ) ), characters: '/' );
		}

		if ( '' === $core ) {
			return $root;
		}

		return str_ends_with( haystack: $root, needle: '/' . $core . '/' ) ? substr( string: $root, offset: 0, length: -strlen( string: $core . '/' ) ) : null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_robots_state' ) ) {

	/**
	 * Why the robots.txt rules cannot act on this site.
	 *
	 * - `home_path`: the home address has a path. Crawlers read only the file at
	 *   the top of the host, and core adds no rewrite rule for one further down.
	 *   From the option, not home_url(): multilingual plugins add the language
	 *   of the current request to that.
	 * - `static_robots`: a physical file exists, which the web server sends
	 *   without asking WordPress.
	 * - `plain_permalinks`: core has no robots.txt rewrite rule.
	 *
	 * For the settings page, the status, the ability and WP-CLI only, never on a
	 * front-end request. Null means WordPress adds the rules; it does not prove
	 * that the server delivers them.
	 *
	 * @since 1.4.0
	 *
	 * @return string|null The first reason that applies, or null.
	 */
	function jpkcom_harden_trim_robots_state(): ?string {
		if ( '' !== trim( string: (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), characters: '/' ) ) {
			return 'home_path';
		}

		$root = jpkcom_harden_trim_robots_root();

		// Silenced: open_basedir may exclude the web root.
		if ( null !== $root && @is_file( filename: $root . 'robots.txt' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return 'static_robots';
		}

		return '' === (string) get_option( 'permalink_structure' ) ? 'plain_permalinks' : null;
	}

}

// The request.

if ( ! function_exists( function: 'jpkcom_harden_trim_is_front_controller' ) ) {

	/**
	 * Whether index.php serves this request.
	 *
	 * Leaves out wp-admin, admin-ajax.php, wp-login.php, xmlrpc.php and
	 * wp-cron.php without listing paths.
	 *
	 * @since 1.4.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_is_front_controller(): bool {
		return defined( constant_name: 'WP_USE_THEMES' ) && true === constant( name: 'WP_USE_THEMES' )
			&& ! ( defined( constant_name: 'WP_CLI' ) && constant( name: 'WP_CLI' ) )
			&& ! wp_doing_cron();
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_normalize_path' ) ) {

	/**
	 * The path of a request below the home address, decoded once.
	 *
	 * @since 1.4.0
	 *
	 * @param string $uri       Request URI.
	 * @param string $home_path Path of the home address, '' at the top of the host.
	 * @return string|null Path with a leading and without a trailing slash; null when it is
	 *                     empty or holds a NUL byte, invalid UTF-8 or a `.`/`..` segment.
	 */
	function jpkcom_harden_trim_normalize_path( string $uri, string $home_path ): ?string {
		$path = rawurldecode( string: explode( separator: '?', string: $uri, limit: 2 )[0] );

		if ( str_contains( haystack: $path, needle: "\0" ) || 1 !== preg_match( pattern: '//u', subject: $path ) ) {
			return null;
		}

		$path = '/' . trim( string: (string) preg_replace( pattern: '~/{2,}~', replacement: '/', subject: $path ), characters: '/' );

		if ( 1 === preg_match( pattern: '~/\.\.?(?:/|$)~D', subject: $path ) ) {
			return null;
		}

		$home = '/' . trim( string: rawurldecode( string: $home_path ), characters: '/' );

		if ( '/' !== $home && 0 === stripos( haystack: $path . '/', needle: $home . '/' ) ) {
			$path = substr( string: $path, offset: strlen( string: $home ) );
		}

		return '' === $path || '/' === $path ? null : $path;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_request_path' ) ) {

	/**
	 * The normalised path of the current request.
	 *
	 * @since 1.4.0
	 * @see   jpkcom_harden_trim_normalize_path()
	 *
	 * @return string|null
	 */
	function jpkcom_harden_trim_request_path(): ?string {
		$uri = $_SERVER['REQUEST_URI'] ?? null;

		if ( ! is_string( $uri ) ) {
			return null;
		}

		return jpkcom_harden_trim_normalize_path( wp_unslash( $uri ), (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ) );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_rest_prefix' ) ) {

	/**
	 * The REST URL prefix of the site.
	 *
	 * Core only joins the filtered value to a string, so a site may return false
	 * from `rest_url_prefix` without noticing.
	 *
	 * @since 1.4.0
	 *
	 * @return string Without slashes around it, '' when the filter returns no string.
	 */
	function jpkcom_harden_trim_rest_prefix(): string {
		$prefix = rest_get_url_prefix();

		return is_string( $prefix ) ? trim( string: $prefix, characters: '/' ) : '';
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_send_short_response' ) ) {

	/**
	 * Send one line of plain text with a status. The callers exit.
	 *
	 * @since 1.4.0
	 *
	 * @param int    $status HTTP status, 403 or 404.
	 * @param string $body   English literal: at `init` 0 no text domain is loaded.
	 * @return void
	 */
	function jpkcom_harden_trim_send_short_response( int $status, string $body ): void {
		// A stored 403 would reach visitors. WP Super Cache ignores Cache-Control when it decides
		// what to store, and LiteSpeed lets its own header win. A 404 is the same for everyone.
		if ( 403 === $status && ! defined( constant_name: 'DONOTCACHEPAGE' ) ) {
			define( constant_name: 'DONOTCACHEPAGE', value: true );
		}

		nocache_headers();
		// Not http_response_code(): LiteSpeed Cache reads WordPress's status_header filter.
		status_header( $status );

		if ( ! headers_sent() ) {
			if ( 403 === $status ) {
				header( header: 'X-Accel-Expires: 0' );
			}

			header( header: 'Content-Type: text/plain; charset=utf-8' );
			header( header: 'X-Robots-Tag: noindex, nofollow' );

			$settings = jpkcom_harden_trim_settings();

			// At `init` the send_headers hook, where these are normally handled, has not fired yet;
			// at template_redirect it has, and neither step repeats anything.
			if ( true === ( $settings['fingerprint_headers'] ?? false ) ) {
				header_remove( name: 'X-Powered-By' );
			}

			foreach ( jpkcom_harden_trim_security_headers( $settings, headers_list(), is_ssl(), false ) as $name => $value ) {
				header( header: $name . ': ' . $value );
			}
		}

		if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			echo $body . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed literals, text/plain.
		}
	}

}

// Refusing AI agents.

if ( ! function_exists( function: 'jpkcom_harden_trim_match_ai_agent' ) ) {

	/**
	 * The token of one agent group a User-Agent names.
	 *
	 * Whole tokens only: `WordPress/7.2; https://claudebot.example.com`, a
	 * WordPress site calling another, must not match.
	 *
	 * @since 1.4.0
	 *
	 * @param string $user_agent User-Agent header.
	 * @param string $group      `training` or `search`.
	 * @return string|null The token as the table spells it, or null.
	 */
	function jpkcom_harden_trim_match_ai_agent( string $user_agent, string $group ): ?string {
		$tokens = jpkcom_harden_trim_ai_tokens( $group, true );

		// An empty alternation would match almost every browser.
		if ( array() === $tokens ) {
			return null;
		}

		// Tokens hold only letters, digits, `_` and `-` (jpkcom_harden_trim_ai_agents()).
		if ( 1 !== preg_match( pattern: '~(?:^|[\s;(,])(' . implode( separator: '|', array: $tokens ) . ')(?=$|[\s;),/])~iD', subject: $user_agent, matches: $match ) ) {
			return null;
		}

		foreach ( $tokens as $token ) {
			if ( 0 === strcasecmp( string1: $token, string2: $match[1] ) ) {
				return $token;
			}
		}

		return null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_refused_ai_agent' ) ) {

	/**
	 * The AI agent to refuse on this request.
	 *
	 * Never for robots.txt (crawlers read a 4xx there as "no rules", RFC 9309
	 * 2.3.1.3) and /.well-known. Search and assistant agents may use the REST
	 * API: an MCP connection the site owner set up arrives as `Claude-User`.
	 * Training crawlers may not, /wp-json/wp/v2/posts carries the full content.
	 *
	 * @since 1.4.0
	 *
	 * @return string|null The token, or null to let the request through.
	 */
	function jpkcom_harden_trim_refused_ai_agent(): ?string {
		$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

		if ( ! is_string( $user_agent ) || '' === $user_agent || ! jpkcom_harden_trim_is_front_controller() ) {
			return null;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing checks.
		$path = strtolower( string: (string) jpkcom_harden_trim_request_path() );

		if ( ! empty( $_GET['robots'] ) || str_ends_with( haystack: $path, needle: '/robots.txt' ) || str_contains( haystack: $path . '/', needle: '/.well-known/' ) ) {
			return null;
		}

		$prefix  = strtolower( string: rawurldecode( string: jpkcom_harden_trim_rest_prefix() ) );
		$route   = $_GET['rest_route'] ?? '';
		$is_rest = ( is_string( $route ) && '' !== $route ) || ( '' !== $prefix && str_contains( haystack: $path . '/', needle: '/' . $prefix . '/' ) );
		// phpcs:enable

		foreach ( jpkcom_harden_trim_ai_groups( jpkcom_harden_trim_settings() ) as $group ) {
			if ( 'search' === $group && $is_rest ) {
				continue;
			}

			$token = jpkcom_harden_trim_match_ai_agent( wp_unslash( $user_agent ), $group );

			/**
			 * Filters whether an AI agent is refused with a 403.
			 *
			 * @since 1.4.0
			 *
			 * @param bool   $refuse True; anything else lets the request through.
			 * @param string $token  Token from jpkcom_harden_trim_ai_agents().
			 * @param string $group  `training` or `search`.
			 */
			if ( null !== $token && true === apply_filters( 'jpkcom_harden_trim_refuse_ai_agent', true, $token, $group ) ) {
				return $token;
			}
		}

		return null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_refuse_ai_agents' ) ) {

	/**
	 * `init` priority 0 callback: answer 403 to the selected AI agents.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_refuse_ai_agents(): void {
		if ( null !== jpkcom_harden_trim_refused_ai_agent() ) {
			jpkcom_harden_trim_send_short_response( 403, 'Forbidden.' );
			exit;
		}
	}

}

// Scanner paths.

if ( ! function_exists( function: 'jpkcom_harden_trim_scanner_stage' ) ) {

	/**
	 * When a path gets the short 404: at once, or after WordPress found nothing.
	 *
	 * `early` holds names that cannot be content: WordPress turns every dot in
	 * a slug into a hyphen. `.sql` is `late`, because such a name may be a
	 * download or have a redirect. Valid page addresses (/phpmyadmin/, /backup/)
	 * and plain archives (/backup.zip) are left out on purpose.
	 *
	 * @since 1.4.0
	 *
	 * @param string               $path          Path from jpkcom_harden_trim_normalize_path().
	 * @param string               $rest_prefix   REST prefix, '' exempts nothing.
	 * @param string               $search_base   Search base, '' exempts nothing.
	 * @param array<mixed, mixed>  $rewrite_rules Stored rules (pattern => query): what a search rule
	 *                                            matches is exempt. Sites rename the search base in
	 *                                            their own `init` callback, after the early stage.
	 * @return string|null `early`, `late` or null.
	 */
	function jpkcom_harden_trim_scanner_stage( string $path, string $rest_prefix, string $search_base, array $rewrite_rules ): ?string {
		$lower = strtolower( string: $path );

		if ( str_contains( haystack: $lower . '/', needle: '/.well-known/' ) ) {
			return null;
		}

		foreach ( array( $rest_prefix, $search_base ) as $base ) {
			$base = strtolower( string: trim( string: rawurldecode( string: $base ), characters: '/' ) );

			if ( '' !== $base && str_contains( haystack: $lower, needle: '/' . $base . '/' ) ) {
				return null;
			}
		}

		$early = array(
			'\.(?:git|svn|hg|bzr|aws|ssh|vscode|idea)(?:/.*)?',
			'\.env(?:[._-][^/]*)?',
			'\.(?:htaccess|htpasswd|ds_store|npmrc|git-credentials|gitconfig|gitignore|gitmodules)',
			'wp-config\.(?:php\~|php\.[^/]*|bak|backup|old|orig|save|swp|txt)',
			'\.wp-config\.php\.sw[^/]',
			'phpunit/(?:.*/)?eval-stdin\.php',
		);

		$stage = null;

		if ( 1 === preg_match( pattern: '~/(?:' . implode( separator: '|', array: $early ) . ')$~Ds', subject: $lower ) ) {
			$stage = 'early';
		} elseif ( 1 === preg_match( pattern: '~\.sql(?:\.(?:gz|bz2|xz|zip|7z|rar|tar|tgz|tar\.gz|tar\.bz2|tar\.xz))?$~D', subject: $lower ) ) {
			$stage = 'late';
		}

		if ( null === $stage ) {
			return null;
		}

		foreach ( $rewrite_rules as $pattern => $query ) {
			if ( ! is_string( $query ) || 1 !== preg_match( pattern: '~[?&]s=\$matches\[~', subject: $query ) ) {
				continue;
			}

			// Core tries the path as sent and decoded (class-wp.php). Only the decoded one is at
			// hand, so what a pattern holds percent-encoded is decoded instead, as literal text.
			$decoded = (string) preg_replace_callback(
				pattern: '~(?:%[0-9a-f]{2})+~i',
				callback: static fn( array $m ): string => preg_quote( str: rawurldecode( string: $m[0] ), delimiter: '#' ),
				subject: (string) $pattern
			);
			$rest    = ltrim( string: $path, characters: '/' );

			while ( '' !== $rest ) {
				foreach ( array_unique( array: array( (string) $pattern, $decoded ) ) as $regex ) {
					// Silenced: a stored pattern may be broken.
					if ( 1 === @preg_match( pattern: '#^' . $regex . '#s', subject: $rest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						return null;
					}
				}

				$rest = explode( separator: '/', string: $rest, limit: 2 )[1] ?? '';
			}
		}

		return $stage;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_scanner_match' ) ) {

	/**
	 * The scanner stage of the current request.
	 *
	 * The stored rewrite rules are read only after a first match, so a normal
	 * page never pays for them.
	 *
	 * @since 1.4.0
	 *
	 * @return string|null `early`, `late` or null.
	 */
	function jpkcom_harden_trim_scanner_match(): ?string {
		$path = jpkcom_harden_trim_is_front_controller() ? jpkcom_harden_trim_request_path() : null;

		if ( null === $path ) {
			return null;
		}

		$rest   = jpkcom_harden_trim_rest_prefix();
		$search = (string) ( $GLOBALS['wp_rewrite']->search_base ?? 'search' );

		if ( null === jpkcom_harden_trim_scanner_stage( $path, $rest, $search, array() ) ) {
			return null;
		}

		$rules = get_option( 'rewrite_rules' );
		$stage = jpkcom_harden_trim_scanner_stage( $path, $rest, $search, is_array( $rules ) ? $rules : array() );

		if ( null === $stage ) {
			return null;
		}

		/**
		 * Filters whether a scanner path gets the short 404.
		 *
		 * @since 1.4.0
		 *
		 * @param bool   $answer True; anything else lets WordPress answer.
		 * @param string $path   Decoded path below the home address.
		 * @param string $stage  `early` or `late`.
		 */
		return true === apply_filters( 'jpkcom_harden_trim_scanner_path', true, $path, $stage ) ? $stage : null;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_scanner_early' ) ) {

	/**
	 * `init` priority 0 callback: short 404 for names that cannot be content.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_scanner_early(): void {
		if ( 'early' === jpkcom_harden_trim_scanner_match() ) {
			jpkcom_harden_trim_send_short_response( 404, 'Not found.' );
			exit;
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_scanner_late' ) ) {

	/**
	 * `template_redirect` callback: short 404 for `.sql` once WordPress found nothing.
	 *
	 * A configured 410 or 451 stays.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	function jpkcom_harden_trim_scanner_late(): void {
		if ( is_404() && 404 === http_response_code() && 'late' === jpkcom_harden_trim_scanner_match() ) {
			jpkcom_harden_trim_send_short_response( 404, 'Not found.' );
			exit;
		}
	}

}
