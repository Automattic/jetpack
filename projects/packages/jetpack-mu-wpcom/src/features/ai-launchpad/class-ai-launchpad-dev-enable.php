<?php
/**
 * AI Launchpad no-CLI test-enable handler.
 *
 * Lets a tester turn the AI Launchpad on (and reset its state) for a site straight from the browser.
 *
 * Recognized query args (on any admin page, for a `manage_options` user):
 *   ?enable-ai-launchpad=1  Set wpcom_ai_launchpad_enabled to 1 (and clear both no-guidance sources: the option and dismissed).
 *   ?enable-ai-launchpad=0  Delete wpcom_ai_launchpad_enabled (turn back off).
 *   ?reset-ai-launchpad=1   Clear the wizard / AI-output / dismissed / skipped / task-status options so the wizard runs fresh.
 *
 * Hooked on `admin_menu`, not `admin_init`: when the feature is OFF its page is unregistered and
 * `user_can_access_admin_page()` dies before `admin_init`; `admin_menu` fires before that check, so the page's own
 * URL can self-enable instead of dying first.
 *
 * Gate: current_user_can( 'manage_options' ) plus a nonce. A URL without a valid nonce shows a confirmation screen
 * that links to the nonced one, so it stays bookmarkable.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Handles the AI Launchpad test-enable / reset query params.
 */
class AI_Launchpad_Dev_Enable {

	/**
	 * The per-site enablement option, mirrored from AI_Launchpad::is_enabled_for_site().
	 */
	const OPTION_ENABLED = 'wpcom_ai_launchpad_enabled';

	/**
	 * Options cleared by a reset.
	 *
	 * The first three reference the REST controller's constants so a rename there can't leave a stale option name here.
	 */
	const RESET_OPTIONS = array(
		AI_Launchpad_REST::OPTION_WIZARD,
		AI_Launchpad_REST::OPTION_AI_OUTPUT,
		AI_Launchpad_REST::OPTION_DISMISSED,
		AI_Launchpad_REST::OPTION_SKIPPED,
		AI_Launchpad_REST::OPTION_COMPLETED,
		'launchpad_checklist_tasks_statuses', // Shared completion option; no dedicated constant.
	);

	/**
	 * Nonce action for a confirmed request.
	 */
	const NONCE_ACTION = 'wpcom_ai_launchpad_dev_enable';

	/**
	 * Redirect targets returned by handle(), kept as abstract tokens (not URLs) so handle() can be unit-tested.
	 */
	const REDIRECT_NONE      = '';
	const REDIRECT_PAGE      = 'page';
	const REDIRECT_DASHBOARD = 'dashboard';

	/**
	 * Returned by handle() when the request has to be confirmed first.
	 */
	const CONFIRM = 'confirm';

	/**
	 * Register the admin-request handler.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'maybe_handle_request' ) );
	}

	/**
	 * Acts on the confirmed test-enable / reset query params, then redirects so a refresh does not re-fire the action.
	 *
	 * Disabling lands on the dashboard (the gated page is gone); everything else lands on the AI Launchpad page.
	 *
	 * @return void
	 */
	public static function maybe_handle_request() {
		$target = self::handle();

		if ( self::REDIRECT_NONE === $target ) {
			return;
		}

		if ( self::CONFIRM === $target ) {
			self::render_confirmation();
		}

		$url = self::REDIRECT_DASHBOARD === $target
			? admin_url()
			: admin_url( 'admin.php?page=' . \Automattic\Jetpack\Jetpack_Mu_Wpcom\AI_Launchpad::MENU_SLUG );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Applies the requested option changes and returns where to send the user, as one of the REDIRECT_* tokens.
	 *
	 * Split from the redirect/exit so it can be unit-tested in isolation.
	 *
	 * @return string One of the REDIRECT_* constants (REDIRECT_NONE when there is
	 *                nothing to do: no recognized param, or no capability), or CONFIRM
	 *                when the nonce is missing or invalid.
	 */
	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only detects the params; the nonce is verified before any write.
		$enable = isset( $_GET['enable-ai-launchpad'] );
		$reset  = isset( $_GET['reset-ai-launchpad'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $enable && ! $reset ) {
			return self::REDIRECT_NONE;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return self::REDIRECT_NONE;
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( $_GET['_wpnonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return self::CONFIRM;
		}

		$disabling = false;

		if ( $enable ) {
			if ( self::is_disable_request() ) {
				delete_option( self::OPTION_ENABLED );
				$disabling = true;
			} else {
				update_option( self::OPTION_ENABLED, 1 );
				// Either no-guidance source would otherwise win over the flag just set.
				delete_option( 'wpcom_ai_launchpad_no_guidance' );
				delete_option( AI_Launchpad_REST::OPTION_DISMISSED );
			}
		}

		if ( $reset ) {
			foreach ( self::RESET_OPTIONS as $option ) {
				delete_option( $option );
			}
		}

		// Disabling removes the gated launchpad page, so land on the dashboard rather than the now-inaccessible page.
		return $disabling ? self::REDIRECT_DASHBOARD : self::REDIRECT_PAGE;
	}

	/**
	 * Whether the request turns the AI Launchpad off; any `enable-ai-launchpad` value but 0 turns it on.
	 *
	 * @return bool
	 */
	private static function is_disable_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads the value; handle() verifies the nonce before any write.
		return isset( $_GET['enable-ai-launchpad'] ) && '0' === sanitize_text_field( wp_unslash( $_GET['enable-ai-launchpad'] ) );
	}

	/**
	 * The nonced URL that carries out the current request.
	 *
	 * @return string Unescaped URL.
	 */
	public static function get_confirmed_url() {
		$args = array( '_wpnonce' => wp_create_nonce( self::NONCE_ACTION ) );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only copies the params to the URL being confirmed.
		if ( isset( $_GET['enable-ai-launchpad'] ) ) {
			$args['enable-ai-launchpad'] = self::is_disable_request() ? '0' : '1';
		}
		if ( isset( $_GET['reset-ai-launchpad'] ) ) {
			$args['reset-ai-launchpad'] = '1';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return add_query_arg( $args, admin_url( 'index.php' ) );
	}

	/**
	 * Shows the confirmation screen for a request without a valid nonce.
	 *
	 * @return never
	 */
	private static function render_confirmation() {
		$changes = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks the text to show.
		if ( isset( $_GET['enable-ai-launchpad'] ) ) {
			$changes[] = self::is_disable_request()
				? __( 'Turn off Site Setup for this site.', 'jetpack-mu-wpcom' )
				: __( 'Turn on Site Setup for this site.', 'jetpack-mu-wpcom' );
		}
		if ( isset( $_GET['reset-ai-launchpad'] ) ) {
			$changes[] = __( 'Delete this site’s Site Setup answers, task list and progress.', 'jetpack-mu-wpcom' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$message = '<p>' . esc_html__( 'Confirm that you want to:', 'jetpack-mu-wpcom' ) . '</p><ul>';
		foreach ( $changes as $change ) {
			$message .= '<li>' . esc_html( $change ) . '</li>';
		}
		$message .= sprintf(
			'</ul><p><a class="button" href="%1$s">%2$s</a> <a class="button" href="%3$s">%4$s</a></p>',
			esc_url( self::get_confirmed_url() ),
			esc_html__( 'Confirm', 'jetpack-mu-wpcom' ),
			esc_url( admin_url( 'index.php' ) ),
			esc_html__( 'Cancel', 'jetpack-mu-wpcom' )
		);

		// Core only sends this on admin_init, which runs after admin_menu.
		send_frame_options_header();

		wp_die(
			$message, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			esc_html__( 'Site Setup', 'jetpack-mu-wpcom' ),
			array( 'response' => 200 )
		);
	}
}

AI_Launchpad_Dev_Enable::register();
