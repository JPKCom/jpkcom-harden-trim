<?php
/**
 * Settings page: the "Authors" section
 *
 * The note and the warnings that go with the five author-protection fields.
 * The fields themselves are rendered by admin-page.php like every other key.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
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
