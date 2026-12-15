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
 * Gate: current_user_can( 'manage_options' ) plus a nonce. A URL without a valid nonce opens a confirmation modal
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
	 * Asks to confirm the test-enable / reset query params; once confirmed, redirects so a refresh does not re-fire them.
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
			self::request_confirmation();
			return;
		}

		$url = self::REDIRECT_DASHBOARD === $target
			? admin_url()
			: admin_url( 'admin.php?page=' . \Automattic\Jetpack\Jetpack_Mu_Wpcom\AI_Launchpad::MENU_SLUG );

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Applies the requested option changes if confirmed, and returns what to do next: redirect or ask to confirm.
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
	 * The current request's params, with their values normalized.
	 *
	 * @return array
	 */
	private static function get_request_args() {
		$args = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only copies the params; handle() verifies the nonce before any write.
		if ( isset( $_GET['enable-ai-launchpad'] ) ) {
			$args['enable-ai-launchpad'] = self::is_disable_request() ? '0' : '1';
		}
		if ( isset( $_GET['reset-ai-launchpad'] ) ) {
			$args['reset-ai-launchpad'] = '1';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $args;
	}

	/**
	 * The nonced URL that carries out the current request.
	 *
	 * @return string Unescaped URL.
	 */
	public static function get_confirmed_url() {
		$args = array( '_wpnonce' => wp_create_nonce( self::NONCE_ACTION ) ) + self::get_request_args();

		return add_query_arg( $args, admin_url( 'index.php' ) );
	}

	/**
	 * Opens a confirmation modal on the Dashboard.
	 *
	 * @return void
	 */
	private static function request_confirmation() {
		// Elsewhere the page may be unregistered (Site Setup), or a modal of its own may close ours (the editor).
		if ( 'index.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			wp_safe_redirect( add_query_arg( self::get_request_args(), admin_url( 'index.php' ) ) );
			exit;
		}

		// An AI-built site's first Dashboard visit would otherwise leave for Site Setup without asking.
		remove_action( 'load-index.php', array( \Automattic\Jetpack\Jetpack_Mu_Wpcom\AI_Launchpad::class, 'maybe_redirect_dashboard_to_site_setup' ) );

		// The modal's confirm button must not be clickjackable, whatever the host does with core's own header.
		send_frame_options_header();

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_confirmation_modal' ) );
	}

	/**
	 * The confirmation modal's text for the current request.
	 *
	 * @return array Title, paragraphs and confirm button label.
	 */
	private static function get_confirmation_text() {
		$args     = self::get_request_args();
		$reset    = isset( $args['reset-ai-launchpad'] );
		$enable   = $args['enable-ai-launchpad'] ?? null;
		$expected = __( 'If you didn’t expect this, click Cancel.', 'jetpack-mu-wpcom' );
		$deletes  = __( 'This deletes your setup answers, task list and progress. Your posts, pages and settings won’t change.', 'jetpack-mu-wpcom' );

		if ( '1' === $enable && $reset ) {
			return array(
				'title'      => __( 'Turn on and reset Site Setup?', 'jetpack-mu-wpcom' ),
				'paragraphs' => array( __( 'You opened a link that turns on and resets Site Setup, the checklist that helps you get your site ready to launch.', 'jetpack-mu-wpcom' ), $deletes, $expected ),
				'confirm'    => __( 'Turn on and reset', 'jetpack-mu-wpcom' ),
			);
		}

		if ( '0' === $enable && $reset ) {
			return array(
				'title'      => __( 'Turn off and reset Site Setup?', 'jetpack-mu-wpcom' ),
				'paragraphs' => array( __( 'You opened a link that turns off and resets Site Setup, the checklist that helps you get your site ready to launch.', 'jetpack-mu-wpcom' ), $deletes, $expected ),
				'confirm'    => __( 'Turn off and reset', 'jetpack-mu-wpcom' ),
			);
		}

		if ( '1' === $enable ) {
			return array(
				'title'      => __( 'Turn on Site Setup?', 'jetpack-mu-wpcom' ),
				'paragraphs' => array( __( 'You opened a link that turns on Site Setup, the checklist that helps you get your site ready to launch.', 'jetpack-mu-wpcom' ), $expected ),
				'confirm'    => __( 'Turn on Site Setup', 'jetpack-mu-wpcom' ),
			);
		}

		if ( '0' === $enable ) {
			return array(
				'title'      => __( 'Turn off Site Setup?', 'jetpack-mu-wpcom' ),
				'paragraphs' => array( __( 'You opened a link that turns off Site Setup, the checklist that helps you get your site ready to launch.', 'jetpack-mu-wpcom' ), $expected ),
				'confirm'    => __( 'Turn off Site Setup', 'jetpack-mu-wpcom' ),
			);
		}

		return array(
			'title'      => __( 'Reset Site Setup?', 'jetpack-mu-wpcom' ),
			'paragraphs' => array( __( 'You opened a link that resets Site Setup, the checklist that helps you get your site ready to launch.', 'jetpack-mu-wpcom' ), $deletes, $expected ),
			'confirm'    => __( 'Reset Site Setup', 'jetpack-mu-wpcom' ),
		);
	}

	/**
	 * Prints the confirmation modal, built from core's components so it needs no build step.
	 *
	 * @return void
	 */
	public static function enqueue_confirmation_modal() {
		$handle = 'wpcom-ai-launchpad-confirm';
		$data   = self::get_confirmation_text() + array(
			'cancel'      => __( 'Cancel', 'jetpack-mu-wpcom' ),
			'url'         => self::get_confirmed_url(),
			'destructive' => isset( self::get_request_args()['reset-ai-launchpad'] ),
		);

		$script = <<<'JS'
( function ( { components, element }, data ) {
	const { Button, Flex, Modal } = components;
	const el = element.createElement;
	const root = element.createRoot( document.body.appendChild( document.createElement( 'div' ) ) );
	const close = () => root.unmount();

	root.render(
		el(
			Modal,
			{ title: data.title, size: 'medium', onRequestClose: close },
			...data.paragraphs.map( text => el( 'p', null, text ) ),
			el(
				Flex,
				{ justify: 'flex-end' },
				el( Button, { variant: 'tertiary', onClick: close }, data.cancel ),
				el(
					Button,
					{ variant: 'primary', isDestructive: data.destructive, href: data.url },
					data.confirm
				)
			)
		)
	);
} )
JS;

		wp_enqueue_style( 'wp-components' );
		wp_register_script( $handle, false, array( 'wp-components', 'wp-element' ), '1', true );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, $script . '( window.wp, ' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ' );' );
	}
}

AI_Launchpad_Dev_Enable::register();
