<?php
/**
 * Custom CSS Tests
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/custom-css/custom-css/preprocessors.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/custom-css/custom-css.php';

/**
 * Tests for the linked Custom CSS stylesheet.
 */
class Custom_CSS_Test extends \WorDBless\BaseTestCase {

	/**
	 * Request the linked stylesheet. Reading the CSS throws, because serving it exits.
	 */
	public function set_up() {
		parent::set_up();
		$_GET['custom-css'] = 'abc123';
		add_filter(
			'wp_get_custom_css',
			/** @return never */
			function () {
				throw new RuntimeException( 'stylesheet served' );
			}
		);
	}

	/**
	 * Clean up the request.
	 */
	public function tear_down() {
		unset( $_GET['custom-css'] );
		parent::tear_down();
	}

	/**
	 * Run the hooks a front-end request runs, in order.
	 */
	private function load_front_end() {
		Jetpack_Custom_CSS_Enhancements::init();
		do_action_ref_array( 'parse_request', array( new WP() ) );
	}

	/**
	 * Access checks on `parse_request`, like the private site one, run before the stylesheet is served.
	 */
	public function test_access_check_runs_before_the_stylesheet() {
		add_action(
			'parse_request',
			/** @return never */
			function () {
				throw new RuntimeException( 'access denied' );
			},
			100
		);

		$this->expectExceptionMessage( 'access denied' );
		$this->load_front_end();
	}

	public function test_stylesheet_is_served_when_nothing_blocks_the_request() {
		$this->expectExceptionMessage( 'stylesheet served' );
		$this->load_front_end();
	}
}
