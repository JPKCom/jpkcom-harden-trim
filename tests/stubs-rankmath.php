<?php
/**
 * Rank Math stub: the cached Paper (read in Rank Math 1.0.284,
 * includes/frontend/paper/class-paper.php:84-93 get(), :553-556 reset()).
 *
 * Rank Math builds the Paper on `wp` (includes/frontend/class-frontend.php:94),
 * before template_redirect, and keeps it in a static instance. reset() drops
 * the instance and builds a new one from the query flags at that moment; the
 * stub records those flags in $GLOBALS['jht_rm_paper_resets'].
 *
 * @package JPKCom_Harden_Trim
 * @since 1.3.0
 */

declare(strict_types=1);

namespace RankMath\Paper;

if ( ! class_exists( class: Paper::class, autoload: false ) ) {
	/** The cached head data of the request. */
	class Paper {
		/** @var Paper|null */
		private static $instance = null;

		/** @var array<string, mixed> The query flags the Paper was built from. */
		public array $built_from = array();

		/**
		 * The cached instance, built on first use.
		 *
		 * @return Paper
		 */
		public static function get(): Paper {
			if ( null !== self::$instance ) {
				return self::$instance;
			}

			$query                          = $GLOBALS['wp_query'] ?? null;
			self::$instance                 = new Paper();
			self::$instance->built_from     = array(
				'is_404'    => is_object( $query ) ? (bool) $query->is_404 : null,
				'is_author' => is_object( $query ) ? (bool) $query->is_author : null,
				'queried'   => is_object( $query ) ? $query->queried_object : null,
			);

			return self::$instance;
		}

		/**
		 * Clear and rebuild the instance.
		 *
		 * @return Paper
		 */
		public static function reset(): Paper {
			self::$instance = null;
			$paper          = self::get();

			$GLOBALS['jht_rm_paper_resets'][] = $paper->built_from;

			return $paper;
		}
	}
}
