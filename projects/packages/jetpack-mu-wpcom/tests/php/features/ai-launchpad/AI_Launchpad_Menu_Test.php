<?php
/**
 * Tests for the Site Setup menu item.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\AI_Launchpad::register_menu
 */
#[CoversMethod( AI_Launchpad::class, 'register_menu' )]
class AI_Launchpad_Menu_Test extends \WorDBless\BaseTestCase {
	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/ai-launchpad/ai-launchpad.php';
	}

	/**
	 * A site that launched before Site Setup was ever started loses the menu item; a started one keeps it.
	 *
	 * @dataProvider provide_menu_inputs
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param ?string $launch_status The `launch-status` option, or null when the site never had one.
	 * @param ?string $started       'wizard' or 'list' when Site Setup was started, or null.
	 * @param bool    $expected      Whether the menu item is registered.
	 */
	#[DataProvider( 'provide_menu_inputs' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_menu( $launch_status, $started, $expected ) {
		$GLOBALS['menu']              = array();
		$GLOBALS['admin_page_hooks']  = array();
		$GLOBALS['_registered_pages'] = array();
		$GLOBALS['_parent_pages']     = array();

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'site-setup-menu-user',
					'user_pass'  => 'pass',
					'role'       => 'administrator',
				)
			)
		);
		update_option( 'wpcom_ai_launchpad_enabled', '1' );
		if ( null !== $launch_status ) {
			update_option( 'launch-status', $launch_status );
		}
		if ( 'wizard' === $started ) {
			update_option( \AI_Launchpad_REST::OPTION_WIZARD, array( 'goal' => 'build' ) );
		} elseif ( 'list' === $started ) {
			update_option( \AI_Launchpad_REST::OPTION_AI_OUTPUT, array( 'payload' => array( 'tasks' => array() ) ) );
		}

		AI_Launchpad::register_menu();

		$slugs = array_column( $GLOBALS['menu'], 2 );
		$this->assertSame( $expected, in_array( AI_Launchpad::MENU_SLUG, $slugs, true ) );
	}

	/**
	 * Data provider for test_register_menu.
	 *
	 * @return array
	 */
	public static function provide_menu_inputs() {
		return array(
			'public since creation'              => array( null, null, true ),
			'launched before Site Setup started' => array( 'launched', null, false ),
			'launched with a list in progress'   => array( 'launched', 'list', true ),
		);
	}
}
