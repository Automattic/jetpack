<?php
/**
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers Jetpack_Notifications
 */
#[CoversClass( Jetpack_Notifications::class )]
class Jetpack_Notifications_Test extends WP_UnitTestCase {

	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * @dataProvider provide_screens
	 * @param string $screen Screen ID.
	 * @param bool   $queue_early_click Whether the early-click handler should run in the head.
	 */
	#[DataProvider( 'provide_screens' )]
	public function test_early_click_handler_is_ready_before_admin_bar_markup( $screen, $queue_early_click ) {
		global $wp_scripts, $wp_styles, $current_screen;

		$original_scripts = $wp_scripts;
		$original_styles  = $wp_styles;
		$original_screen  = $current_screen;
		$wp_scripts       = new WP_Scripts();
		$wp_styles        = new WP_Styles();
		set_current_screen( $screen );
		require_once JETPACK__PLUGIN_DIR . 'modules/notes.php';

		try {
			ob_start();
			wp_print_head_scripts();
			ob_end_clean();

			ob_start();
			Jetpack_Notifications::init()->styles_and_scripts();
			$head = ob_get_clean();

			ob_start();
			$wp_scripts->do_footer_items();
			$footer = ob_get_clean();

			$common_script = 'id="wpcom-notes-common-js"';
			$config        = '"queueEarlyClick":' . ( $queue_early_click ? 'true' : 'false' );
			$output        = $queue_early_click ? $head : $footer;
			$this->assertStringContainsString( $config, $output );
			$this->assertStringContainsString( $common_script, $output );
			$this->assertLessThan( strpos( $output, $common_script ), strpos( $output, $config ) );
			$this->assertStringNotContainsString( $common_script, $queue_early_click ? $footer : $head );
			$this->assertStringNotContainsString( 'id="wpcom-notes-admin-bar-js"', $head );
			$this->assertStringContainsString( 'id="wpcom-notes-admin-bar-js"', $footer );
		} finally {
			$wp_scripts     = $original_scripts;
			$wp_styles      = $original_styles;
			$current_screen = $original_screen;
		}
	}

	/**
	 * @return array Screens and their early-click behavior.
	 */
	public static function provide_screens() {
		return array(
			'wp-admin'  => array( 'dashboard', true ),
			'front end' => array( 'front', false ),
		);
	}
}
