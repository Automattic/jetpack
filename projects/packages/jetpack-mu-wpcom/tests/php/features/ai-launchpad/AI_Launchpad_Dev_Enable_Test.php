<?php
/**
 * Tests for the AI Launchpad no-CLI test-enable handler.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/common/launchpad-no-guidance.php';

/**
 * Test class for AI_Launchpad_Dev_Enable.
 *
 * @covers \AI_Launchpad_Dev_Enable
 */
#[CoversClass( AI_Launchpad_Dev_Enable::class )]
class AI_Launchpad_Dev_Enable_Test extends \WorDBless\BaseTestCase {
	/**
	 * Tear down.
	 */
	public function tear_down() {
		unset( $_GET['enable-ai-launchpad'], $_GET['reset-ai-launchpad'], $_GET['_wpnonce'], $GLOBALS['pagenow'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Sets the current user to one with or without `manage_options`.
	 *
	 * @param string $role A role granting manage_options ('administrator') or not ('subscriber').
	 */
	private function login_as( $role ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'test_user_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'test_' . wp_rand() . '@example.com',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
	}

	/**
	 * Adds the nonce the confirmation modal's link carries.
	 */
	private function confirm_request() {
		$_GET['_wpnonce'] = wp_create_nonce( AI_Launchpad_Dev_Enable::NONCE_ACTION );
	}

	/**
	 * The enablement param sets or deletes the per-site option and routes accordingly — but only
	 * for a `manage_options` user, and only when the param is actually present. Disabling lands on
	 * the dashboard rather than the now-inaccessible launchpad page.
	 *
	 * @dataProvider provide_enable_requests
	 *
	 * @param string      $role             The role of the requesting user.
	 * @param string|null $param            The `enable-ai-launchpad` value, or null to omit the param.
	 * @param bool        $already_enabled  Whether the option is already set going in.
	 * @param string      $expected_target  The expected REDIRECT_* token.
	 * @param mixed       $expected_enabled The expected option value afterwards.
	 * @param bool        $confirmed        Whether the request carries a valid nonce.
	 */
	#[DataProvider( 'provide_enable_requests' )]
	public function test_handle_enablement( $role, $param, $already_enabled, $expected_target, $expected_enabled, $confirmed = true ) {
		$this->login_as( $role );
		if ( $already_enabled ) {
			update_option( 'wpcom_ai_launchpad_enabled', 1 );
		}
		if ( null !== $param ) {
			$_GET['enable-ai-launchpad'] = $param;
		}
		if ( $confirmed ) {
			$this->confirm_request();
		}

		$this->assertSame( $expected_target, AI_Launchpad_Dev_Enable::handle() );
		$this->assertSame( $expected_enabled, get_option( 'wpcom_ai_launchpad_enabled' ) );
	}

	/**
	 * Data provider for test_handle_enablement.
	 *
	 * @return array
	 */
	public static function provide_enable_requests() {
		return array(
			'no params is a noop'                 => array( 'administrator', null, false, AI_Launchpad_Dev_Enable::REDIRECT_NONE, false ),
			'a non-admin cannot enable'           => array( 'subscriber', '1', false, AI_Launchpad_Dev_Enable::REDIRECT_NONE, false ),
			'a non-admin is not asked to confirm' => array( 'subscriber', '1', false, AI_Launchpad_Dev_Enable::REDIRECT_NONE, false, false ),
			'enable=1 sets the option'            => array( 'administrator', '1', false, AI_Launchpad_Dev_Enable::REDIRECT_PAGE, 1 ),
			'enable=0 deletes it and lands home'  => array( 'administrator', '0', true, AI_Launchpad_Dev_Enable::REDIRECT_DASHBOARD, false ),
		);
	}

	/**
	 * `?reset-ai-launchpad=1` clears the wizard / AI-output / dismissed / status
	 * options while leaving the enablement option untouched.
	 */
	public function test_reset_clears_state_options() {
		$this->login_as( 'administrator' );
		update_option( 'wpcom_ai_launchpad_enabled', 1 );
		update_option( 'wpcom_ai_launchpad_wizard', array( 'foo' => 'bar' ) );
		update_option( 'wpcom_ai_launchpad_ai_output', array( 'source' => 'ai' ) );
		update_option( 'wpcom_ai_launchpad_dismissed', 1 );
		update_option( 'launchpad_checklist_tasks_statuses', array( 'x' => true ) );
		$_GET['reset-ai-launchpad'] = '1';
		$this->confirm_request();

		$this->assertSame( AI_Launchpad_Dev_Enable::REDIRECT_PAGE, AI_Launchpad_Dev_Enable::handle() );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_wizard' ) );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_ai_output' ) );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_dismissed' ) );
		$this->assertFalse( get_option( 'launchpad_checklist_tasks_statuses' ) );
		// Reset leaves enablement alone.
		$this->assertSame( 1, get_option( 'wpcom_ai_launchpad_enabled' ) );
	}

	/**
	 * Enabling clears both no-guidance sources, so neither overrides the flag just set.
	 */
	public function test_enable_clears_no_guidance_and_dismissed() {
		$this->login_as( 'administrator' );
		update_option( 'wpcom_ai_launchpad_no_guidance', 1 );
		update_option( 'wpcom_ai_launchpad_dismissed', 1 );
		$_GET['enable-ai-launchpad'] = '1';
		$this->confirm_request();

		$this->assertSame( AI_Launchpad_Dev_Enable::REDIRECT_PAGE, AI_Launchpad_Dev_Enable::handle() );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_no_guidance' ) );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_dismissed' ) );
		$this->assertFalse( wpcom_launchpad_is_no_guidance() );
	}

	/**
	 * Without a valid nonce the request changes nothing and asks for confirmation.
	 *
	 * @dataProvider provide_unconfirmed_requests
	 *
	 * @param string      $enable The `enable-ai-launchpad` value.
	 * @param string|null $nonce  The `_wpnonce` value, or null to omit it.
	 */
	#[DataProvider( 'provide_unconfirmed_requests' )]
	public function test_unconfirmed_request_changes_nothing( $enable, $nonce ) {
		$this->login_as( 'administrator' );
		$options = array_fill_keys( AI_Launchpad_Dev_Enable::RESET_OPTIONS, array( 'kept' => true ) );

		$options['wpcom_ai_launchpad_enabled']     = 'kept';
		$options['wpcom_ai_launchpad_no_guidance'] = 'kept';
		foreach ( $options as $name => $value ) {
			update_option( $name, $value );
		}

		$_GET['enable-ai-launchpad'] = $enable;
		$_GET['reset-ai-launchpad']  = '1';
		if ( null !== $nonce ) {
			$_GET['_wpnonce'] = $nonce;
		}

		$this->assertSame( AI_Launchpad_Dev_Enable::CONFIRM, AI_Launchpad_Dev_Enable::handle() );
		foreach ( $options as $name => $value ) {
			$this->assertSame( $value, get_option( $name ), $name );
		}
	}

	/**
	 * Data provider for test_unconfirmed_request_changes_nothing.
	 *
	 * @return array
	 */
	public static function provide_unconfirmed_requests() {
		return array(
			'enable without a nonce'       => array( '1', null ),
			'disable without a nonce'      => array( '0', null ),
			'enable with an invalid nonce' => array( '1', 'invalid' ),
		);
	}

	/**
	 * An unconfirmed request outside the Dashboard goes there with only its own params, normalized.
	 */
	public function test_unconfirmed_request_redirects_to_the_dashboard() {
		$this->login_as( 'administrator' );
		$GLOBALS['pagenow']          = 'admin.php';
		$_GET['enable-ai-launchpad'] = 'yes';
		$_GET['reset-ai-launchpad']  = 'yes';
		$_GET['_wpnonce']            = 'invalid';

		/**
		 * Throwing from the filter skips the exit that follows the redirect.
		 *
		 * @param string $location The redirect URL.
		 * @return never
		 */
		$stop = function ( $location ) {
			throw new \RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			AI_Launchpad_Dev_Enable::maybe_handle_request();
			$location = null;
		} catch ( \RuntimeException $e ) {
			$location = $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}

		$this->assertSame( admin_url( 'index.php?enable-ai-launchpad=1&reset-ai-launchpad=1' ), $location );
	}

	/**
	 * The modal describes what confirming does, and marks it destructive only when it deletes progress.
	 *
	 * @dataProvider provide_confirmation_modals
	 *
	 * @param array  $params      The request's params.
	 * @param string $title       The expected modal title.
	 * @param bool   $destructive Whether the confirm button is marked destructive.
	 */
	#[DataProvider( 'provide_confirmation_modals' )]
	public function test_confirmation_modal_describes_the_request( $params, $title, $destructive ) {
		$this->login_as( 'administrator' );
		foreach ( $params as $name => $value ) {
			$_GET[ $name ] = $value;
		}

		AI_Launchpad_Dev_Enable::enqueue_confirmation_modal();
		$script = implode( '', (array) wp_scripts()->get_data( 'wpcom-ai-launchpad-confirm', 'after' ) );
		wp_deregister_script( 'wpcom-ai-launchpad-confirm' );

		$this->assertStringContainsString( '"title":"' . $title . '"', $script );
		$this->assertStringContainsString( '"destructive":' . ( $destructive ? 'true' : 'false' ), $script );
		$this->assertSame( $destructive, str_contains( $script, 'This deletes your setup answers' ) );
	}

	/**
	 * Data provider for test_confirmation_modal_describes_the_request.
	 *
	 * @return array
	 */
	public static function provide_confirmation_modals() {
		return array(
			'enable'            => array( array( 'enable-ai-launchpad' => '1' ), 'Turn on Site Setup?', false ),
			'disable'           => array( array( 'enable-ai-launchpad' => '0' ), 'Turn off Site Setup?', false ),
			'reset'             => array( array( 'reset-ai-launchpad' => '1' ), 'Reset Site Setup?', true ),
			'enable and reset'  => array(
				array(
					'enable-ai-launchpad' => '1',
					'reset-ai-launchpad'  => '1',
				),
				'Turn on and reset Site Setup?',
				true,
			),
			'disable and reset' => array(
				array(
					'enable-ai-launchpad' => '0',
					'reset-ai-launchpad'  => '1',
				),
				'Turn off and reset Site Setup?',
				true,
			),
		);
	}

	/**
	 * The confirmation modal's link carries out the same request.
	 */
	public function test_confirmed_url_carries_out_the_request() {
		$this->login_as( 'administrator' );
		update_option( 'wpcom_ai_launchpad_enabled', 1 );
		update_option( 'wpcom_ai_launchpad_wizard', array( 'foo' => 'bar' ) );
		$_GET['enable-ai-launchpad'] = '0';
		$_GET['reset-ai-launchpad']  = '1';

		wp_parse_str( (string) wp_parse_url( AI_Launchpad_Dev_Enable::get_confirmed_url(), PHP_URL_QUERY ), $args );
		unset( $_GET['enable-ai-launchpad'], $_GET['reset-ai-launchpad'] );
		foreach ( $args as $name => $value ) {
			$_GET[ $name ] = $value;
		}

		$this->assertSame( AI_Launchpad_Dev_Enable::REDIRECT_DASHBOARD, AI_Launchpad_Dev_Enable::handle() );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_enabled' ) );
		$this->assertFalse( get_option( 'wpcom_ai_launchpad_wizard' ) );
	}
}
