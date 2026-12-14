<?php
/**
 * Rank Math headless stub: the public route `rankmath/v1/getHead` and the
 * part of core's WP::main() it runs (read in Rank Math 1.0.284 and WordPress 7.2).
 *
 * Rank Math (includes/rest/class-headless.php): the route is registered only
 * with `general.headless_support` (:47), public (`permission_callback`
 * `__return_true`, :57). get_head() (:77-92) answers 200 with
 * `{ success: true, head: <html> }`; get_html_head() (:101-108) runs
 * setup_post_head() and then `do_action( 'wp' )` and
 * `do_action( 'rank_math/head' )` into an output buffer; setup_post_head()
 * (:117-135) sets `$_SERVER['REQUEST_URI']` from the URL, removes every `wp`
 * and `parse_request` action, calls wp(), marks the home page and builds a
 * new Frontend, which hooks `wp` (class-frontend.php:76) to build the Paper
 * (:94) and the Head. generate_request_uri() (:143-159) strips home_url()
 * and the trailing slash.
 *
 * Core (class-wp.php): main() (:1076-1098) parses the request, runs the main
 * query, handle_404() (:981-1063, `pre_handle_404` at :995, the bail on an
 * issued 404 at :1000), register_globals() and the `wp` action.
 * parse_request() takes the path of REQUEST_URI for the rewrite rules and the
 * query variables from `$_GET` (:331), never from the query string of
 * REQUEST_URI. The router below knows `/author/<slug>/` (and `page/N`) and
 * the variables `author` and `author_name`; every existing user has posts.
 *
 * The head printed by the stub names the queried author as Rank Math's
 * Author paper does ("<name>, Author at <site>" and the canonical archive
 * URL), "Page Not Found" for the Error_404 paper, the site title otherwise.
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

namespace {

	if ( ! function_exists( function: 'remove_all_actions' ) ) {
		function remove_all_actions( string $hook_name, $priority = false ): bool {
			unset( $GLOBALS['jht_hooks'][ $hook_name ] );
			return true;
		}
	}

	if ( ! function_exists( function: 'do_action_ref_array' ) ) {
		function do_action_ref_array( string $hook_name, array $args ): void {
			do_action( $hook_name, ...$args );
		}
	}

	if ( ! class_exists( class: 'WP' ) ) {
		/** Core's WP environment, reduced to main(). */
		class WP {
			/** @var array<string, mixed> */
			public array $query_vars = array();

			/** @var int The `author` the main query resolved (WP_Query::get_posts() writes it back). */
			public int $resolved_author = 0;

			public function main(): void {
				$this->parse_request();
				$this->query_posts();
				$this->handle_404();
				$this->register_globals();
				do_action_ref_array( 'wp', array( &$this ) );
			}

			private function parse_request(): void {
				$this->query_vars = array();
				$path             = explode( '?', (string) ( $_SERVER['REQUEST_URI'] ?? '' ) )[0];

				if ( 1 === preg_match( '#^/author/([^/]+)(?:/page/([0-9]+))?/?$#', $path, $m ) ) {
					$this->query_vars['author_name'] = $m[1];
					if ( isset( $m[2] ) && '' !== $m[2] ) {
						$this->query_vars['paged'] = $m[2];
					}
				}

				foreach ( array( 'author', 'author_name' ) as $var ) {
					if ( isset( $_GET[ $var ] ) ) {
						$this->query_vars[ $var ] = $_GET[ $var ];
					}
				}
			}

			private function query_posts(): void {
				$query = new WP_Query();
				$user  = false;

				if ( isset( $this->query_vars['author_name'] ) ) {
					$user = get_user_by( 'slug', (string) $this->query_vars['author_name'] );
				} elseif ( isset( $this->query_vars['author'] ) && is_numeric( $this->query_vars['author'] ) ) {
					$user = get_userdata( (int) $this->query_vars['author'] );
				}

				$this->resolved_author = $user instanceof WP_User ? (int) $user->ID : 0;

				if ( isset( $this->query_vars['author_name'] ) || isset( $this->query_vars['author'] ) ) {
					$query->is_author  = true;
					$query->is_archive = true;
				} else {
					$query->is_home = true;
				}

				if ( $user instanceof WP_User ) {
					$post                     = new WP_Post( 70 + (int) $user->ID, 'post' );
					$query->posts             = array( $post );
					$query->post              = $post;
					$query->post_count        = 1;
					$query->found_posts       = 1;
					$query->max_num_pages     = 1;
					$query->queried_object    = $user;
					$query->queried_object_id = (int) $user->ID;
				} elseif ( $query->is_home ) {
					$post         = new WP_Post( 1, 'post' );
					$query->posts = array( $post );
					$query->post  = $post;
				} else {
					$query->posts = array();
				}

				$GLOBALS['wp_query'] = $query;
			}

			private function handle_404(): void {
				$wp_query = $GLOBALS['wp_query'];

				if ( false !== apply_filters( 'pre_handle_404', false, $wp_query ) ) {
					return;
				}

				if ( $wp_query->is_404 ) {
					return;
				}

				if ( array() !== (array) $wp_query->posts ) {
					status_header( 200 );
					return;
				}

				if ( $wp_query->is_author && $this->resolved_author > 0 ) {
					status_header( 200 );
					return;
				}

				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
			}

			private function register_globals(): void {
				$wp_query        = $GLOBALS['wp_query'];
				$GLOBALS['post'] = $wp_query->post;

				if ( $wp_query->is_author ) {
					$GLOBALS['authordata'] = $wp_query->get_queried_object();
				}
			}
		}
	}

	if ( ! function_exists( function: 'wp' ) ) {
		function wp( $query_vars = '' ): void {
			if ( ! ( $GLOBALS['wp'] ?? null ) instanceof WP ) {
				$GLOBALS['wp'] = new WP();
			}
			$GLOBALS['wp']->main();
		}
	}
}

namespace RankMath\Frontend {

	if ( ! class_exists( class: Frontend::class, autoload: false ) ) {
		/** Hooks `wp` to build the Paper and the Head (class-frontend.php:76, :94). */
		class Frontend {
			public function __construct() {
				add_action( 'wp', array( $this, 'integrations' ) );
			}

			public function integrations(): void {
				$paper = \RankMath\Paper\Paper::get();
				add_action(
					'rank_math/head',
					static function () use ( $paper ): void {
						$from = $paper->built_from;
						$site = 'Example Site';

						if ( ( $from['queried'] ?? null ) instanceof \WP_User ) {
							echo '<title>' . $from['queried']->display_name . ', Author at ' . $site . '</title>';
							echo '<link rel="canonical" href="https://example.test/author/' . $from['queried']->user_nicename . '/" />';
						} elseif ( true === ( $from['is_404'] ?? null ) ) {
							echo '<title>Page Not Found - ' . $site . '</title>';
						} else {
							echo '<title>' . $site . '</title>';
						}
					}
				);
			}
		}
	}
}

namespace RankMath\Rest {

	if ( ! class_exists( class: Headless::class, autoload: false ) ) {
		/** The headless controller (class-headless.php). */
		class Headless {
			public bool $is_home = false;

			public function get_head( \WP_REST_Request $request ): \WP_REST_Response {
				$resp = new \WP_REST_Response();
				$url  = $request->get_param( 'url' );
				$html = $this->get_html_head( (string) $url );

				$resp->set_status( 200 );
				$resp->set_data(
					array(
						'success' => true,
						'head'    => $html,
					)
				);
				return $resp;
			}

			private function get_html_head( string $url ): string {
				$this->setup_post_head( $url );

				ob_start();
				do_action( 'wp' );
				do_action( 'rank_math/head' );
				return (string) ob_get_clean();
			}

			private function setup_post_head( string $url ): void {
				$_SERVER['REQUEST_URI'] = $this->generate_request_uri( $url );
				remove_all_actions( 'wp' );
				remove_all_actions( 'parse_request' );
				wp();

				if ( $this->is_home ) {
					$GLOBALS['wp_query']->is_home = true;
				}

				// rank_math()->variables->setup() and ->manager->load_modules() are left out.
				new \RankMath\Frontend\Frontend();
			}

			public function generate_request_uri( string $url ): string {
				$quoted      = preg_quote( rtrim( home_url(), '/' ), '/' );
				$request_uri = preg_replace( sprintf( '/^%s/i', $quoted ), '', rtrim( $url, '/' ) );
				if ( empty( $request_uri ) ) {
					$request_uri   = '/';
					$this->is_home = true;
				}

				return $request_uri;
			}
		}
	}
}
