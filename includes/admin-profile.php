<?php
/**
 * Author protection part 2: the "Author URL" field on the profile screen
 *
 * Shown on the user's own profile and on the edit screen of other users while
 * the slug mode is `protected`. The save validates BEFORE it calls
 * wp_update_user(): the `wp_pre_insert_user_data` backstop would silently put
 * the stored slug back, so the person would never learn why nothing changed.
 *
 * @package JPKCom_Harden_Trim
 * @since   1.3.0
 */

declare(strict_types=1);

if ( ! defined( constant_name: 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( function: 'jpkcom_harden_trim_can_edit_slug' ) ) {

	/**
	 * Whether the current user may change this user's author URL.
	 *
	 * The same authority rule as the REST guard
	 * (jpkcom_harden_trim_rest_slug_guard()). Multisite: super admins only
	 * (the slug is network-wide, self-service is not offered). Single site:
	 * the own slug needs self-service or `manage_options`, another user's slug
	 * needs `manage_options`; both need `edit_user` on the target.
	 *
	 * @since 1.3.0
	 *
	 * @param WP_User $user The profile's user.
	 * @return bool
	 */
	function jpkcom_harden_trim_can_edit_slug( WP_User $user ): bool {
		$current = (int) get_current_user_id();

		if ( $current <= 0 || (int) $user->ID <= 0 ) {
			return false;
		}

		if ( is_multisite() ) {
			return is_super_admin( $current );
		}

		if ( ! current_user_can( 'edit_user', (int) $user->ID ) ) {
			return false;
		}

		if ( (int) $user->ID === $current ) {
			return true === jpkcom_harden_trim_author_slug_policy()['self_service'] || current_user_can( 'manage_options' );
		}

		return current_user_can( 'manage_options' );
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_field_active' ) ) {

	/**
	 * Whether the slug field acts at all on this request.
	 *
	 * The mode comes from the policy resolver (on multisite the main site
	 * decides). The single-site policy ignores the kill switch, so it is
	 * checked here; a paused section (ActivityPub) never acts.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	function jpkcom_harden_trim_slug_field_active(): bool {
		if ( jpkcom_harden_trim_kill_switch() || jpkcom_harden_trim_authors_paused() ) {
			return false;
		}

		return 'protected' === jpkcom_harden_trim_author_slug_policy()['mode'];
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_render_slug_field' ) ) {

	/**
	 * Print the "Author URL" row on the profile screen.
	 *
	 * Nothing in `core` mode and for a placeholder. Editable (radios keep /
	 * random / name / custom plus a text input, and a nonce) only while the
	 * mode is `protected`, the section is not paused, the kill switch is off
	 * and jpkcom_harden_trim_can_edit_slug() is true; otherwise a read-only
	 * line with the current URL.
	 *
	 * @since 1.3.0
	 *
	 * @param WP_User $user The profile's user.
	 * @return void
	 */
	function jpkcom_harden_trim_render_slug_field( WP_User $user ): void {
		if ( 'protected' !== jpkcom_harden_trim_author_slug_policy()['mode'] || jpkcom_harden_trim_is_placeholder( (int) $user->ID ) ) {
			return;
		}

		$id      = (int) $user->ID;
		$current = (string) get_author_posts_url( $id, (string) $user->user_nicename );
		$editable = jpkcom_harden_trim_slug_field_active() && jpkcom_harden_trim_can_edit_slug( $user );

		echo '<table class="form-table jht-slug-field" role="presentation"><tbody><tr>';
		echo '<th scope="row">' . esc_html__( 'Author URL', 'jpkcom-harden-trim' ) . '</th><td>';

		if ( ! $editable ) {
			echo '<code>' . esc_html( $current ) . '</code>';
			echo '</td></tr></tbody></table>';
			return;
		}

		wp_nonce_field( 'jpkcom_harden_trim_slug_' . $id, 'jpkcom_harden_trim_slug_nonce' );
		echo '<p><code>' . esc_html( $current ) . '</code></p>';

		$login = strtolower( string: (string) $user->user_login );

		if ( '' !== $login && ( strtolower( string: (string) $user->display_name ) === $login || strtolower( string: (string) $user->nickname ) === $login ) ) {
			echo '<p class="description jht-warning">' . esc_html__( 'The display name or the nickname is the login name. Posts and the author archive still show it; change it as well.', 'jpkcom-harden-trim' ) . '</p>';
		}

		$choices = array(
			'keep'   => __( 'Keep the current URL', 'jpkcom-harden-trim' ),
			'random' => __( 'Generate a new random URL', 'jpkcom-harden-trim' ),
			'name'   => __( 'Build it from the first and last name', 'jpkcom-harden-trim' ),
			'custom' => __( 'Custom:', 'jpkcom-harden-trim' ),
		);

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Author URL', 'jpkcom-harden-trim' ) . '</legend>';

		foreach ( $choices as $value => $label ) {
			echo '<label><input type="radio" name="jpkcom_harden_trim_slug_action" value="' . esc_attr( $value ) . '"' . ( 'keep' === $value ? ' checked="checked"' : '' ) . ' /> ' . esc_html( $label ) . '</label><br />';
		}

		echo '<label class="screen-reader-text" for="jht-slug-custom">' . esc_html__( 'Custom author URL', 'jpkcom-harden-trim' ) . '</label>';
		echo '<input type="text" id="jht-slug-custom" name="jpkcom_harden_trim_slug_custom" value="" class="regular-text" autocomplete="off" />';
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'The address of the author archive. It must not be, or contain, a login name.', 'jpkcom-harden-trim' ) . '</p>';
		echo '</td></tr></tbody></table>';
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_slug_profile_errors' ) ) {

	/**
	 * The per-request stash of slug errors, added on `user_profile_update_errors`.
	 *
	 * @since 1.3.0
	 *
	 * @param string $action  `add`, `take` or `reset`.
	 * @param string $message Message for `add`.
	 * @return string[] The stashed messages (for `take`, which also empties it).
	 */
	function jpkcom_harden_trim_slug_profile_errors( string $action = 'take', string $message = '' ): array {
		static $stash = array();

		if ( 'add' === $action && '' !== $message ) {
			$stash[] = $message;
		}

		$out = $stash;

		if ( 'take' === $action || 'reset' === $action ) {
			$stash = array();
		}

		return 'reset' === $action ? array() : $out;
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_save_slug_field' ) ) {

	/**
	 * Save the "Author URL" choice (`personal_options_update` / `edit_user_profile_update`).
	 *
	 * Returns without writing when the section does not act (core mode,
	 * paused, kill switch), when the caller may not change this slug (core's
	 * own screen already died for others) or when the field was not posted
	 * (it was not shown). A posted choice needs the nonce. The rules are
	 * checked BEFORE wp_update_user(); a refusal is stashed and added to the
	 * profile errors with the caller-appropriate message, nothing is written.
	 *
	 * @since 1.3.0
	 *
	 * @param int $user_id The edited user.
	 * @return void
	 */
	function jpkcom_harden_trim_save_slug_field( int $user_id ): void {
		if ( ! jpkcom_harden_trim_slug_field_active() || jpkcom_harden_trim_is_placeholder( $user_id ) ) {
			return;
		}

		$user = get_userdata( $user_id );

		if ( ! $user || ! jpkcom_harden_trim_can_edit_slug( $user ) ) {
			return;
		}

		if ( ! isset( $_POST['jpkcom_harden_trim_slug_action'] ) || ! is_string( $_POST['jpkcom_harden_trim_slug_action'] ) ) {
			return;
		}

		check_admin_referer( 'jpkcom_harden_trim_slug_' . $user_id, 'jpkcom_harden_trim_slug_nonce' );

		$action = sanitize_key( wp_unslash( $_POST['jpkcom_harden_trim_slug_action'] ) );
		$stored = (string) $user->user_nicename;
		$slug   = null;
		$code   = null;

		if ( 'random' === $action ) {
			$slug = jpkcom_harden_trim_random_slug();
			$code = null === $slug ? 'unavailable' : null;
		} elseif ( 'name' === $action ) {
			$slug = jpkcom_harden_trim_slug_from_name( $user );
			$code = null === $slug ? 'name' : null;
		} elseif ( 'custom' === $action ) {
			$raw  = isset( $_POST['jpkcom_harden_trim_slug_custom'] ) && is_string( $_POST['jpkcom_harden_trim_slug_custom'] ) ? trim( string: (string) wp_unslash( $_POST['jpkcom_harden_trim_slug_custom'] ) ) : '';
			$slug = $raw;
			$code = jpkcom_harden_trim_slug_violation( $raw, $user );
		} else {
			return;
		}

		if ( null !== $code ) {
			$message = 'name' === $code
				? __( 'No author URL could be built from the first and last name: it is empty or breaks a rule.', 'jpkcom-harden-trim' )
				: ( 'unavailable' === $code
					? __( 'No free random author URL could be drawn. Try again.', 'jpkcom-harden-trim' )
					: jpkcom_harden_trim_slug_rule_message_for( $code, (int) get_current_user_id() ) );

			jpkcom_harden_trim_slug_profile_errors( 'add', $message );
			return;
		}

		if ( null === $slug || $slug === $stored ) {
			return;
		}

		$result = wp_update_user( array( 'ID' => $user_id, 'user_nicename' => $slug ) );

		if ( is_wp_error( $result ) ) {
			jpkcom_harden_trim_slug_profile_errors( 'add', jpkcom_harden_trim_slug_rule_message_for( 'default', (int) get_current_user_id() ) );
		}
	}

}

if ( ! function_exists( function: 'jpkcom_harden_trim_add_slug_profile_errors' ) ) {

	/**
	 * `user_profile_update_errors` callback: show the stashed slug errors.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $errors The WP_Error of the profile update.
	 * @return void
	 */
	function jpkcom_harden_trim_add_slug_profile_errors( mixed $errors = null ): void {
		foreach ( jpkcom_harden_trim_slug_profile_errors( 'take' ) as $message ) {
			if ( $errors instanceof WP_Error ) {
				$errors->add( 'jpkcom_harden_trim_slug', $message );
			}
		}
	}

}

add_action( 'show_user_profile', 'jpkcom_harden_trim_render_slug_field' );
add_action( 'edit_user_profile', 'jpkcom_harden_trim_render_slug_field' );
add_action( 'personal_options_update', 'jpkcom_harden_trim_save_slug_field' );
add_action( 'edit_user_profile_update', 'jpkcom_harden_trim_save_slug_field' );
add_action( 'user_profile_update_errors', 'jpkcom_harden_trim_add_slug_profile_errors' );
