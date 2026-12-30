<?php
/**
 * Tests for the custom-css import route.
 *
 * @package automattic/jetpack-import
 */

namespace Automattic\Jetpack\Import\Endpoints;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * @covers \Automattic\Jetpack\Import\Endpoints\Custom_CSS
 */
#[CoversClass( Custom_CSS::class )]
class Custom_CSS_Test extends BaseTestCase {

	const ROUTE = '/jetpack/v4/import/custom-css';

	/**
	 * Serve the route as the administrator, on a site whose active theme is twentytwentyfour.
	 */
	public function set_up() {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		add_action(
			'rest_api_init',
			static function () {
				( new Custom_CSS() )->register_routes();
			}
		);
		do_action( 'rest_api_init', $wp_rest_server );

		update_option( 'template', 'twentytwentyfour' );
		update_option( 'stylesheet', 'twentytwentyfour' );

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'an_admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
	}

	/**
	 * Drop the server and log out; WorDBless restores hooks, options and users.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Import CSS through the route.
	 *
	 * @param string $title Stylesheet the CSS is for.
	 * @return WP_REST_Response
	 */
	private function import_css( $title ) {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_body_params(
			array(
				'title'               => $title,
				'content'             => 'body{background:red}',
				'unified_importer_id' => 1,
			)
		);

		return rest_do_request( $request );
	}

	/**
	 * Deny edit_css, as core does under DISALLOW_UNFILTERED_HTML and to sub-site admins on multisite.
	 *
	 * @param string[] $caps Primitive capabilities.
	 * @param string   $cap  Capability being checked.
	 * @return string[]
	 */
	public function deny_edit_css( $caps, $cap ) {
		return 'edit_css' === $cap ? array( 'do_not_allow' ) : $caps;
	}

	public function test_imports_css_for_the_active_theme() {
		$response = $this->import_css( 'twentytwentyfour' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'body{background:red}', wp_get_custom_css( 'twentytwentyfour' ) );
	}

	public function test_refuses_an_importer_who_cannot_edit_css() {
		add_filter( 'map_meta_cap', array( $this, 'deny_edit_css' ), 10, 2 );
		$this->assertTrue( current_user_can( 'import' ) );

		$response = $this->import_css( 'twentytwentyfour' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( '', wp_get_custom_css( 'twentytwentyfour' ) );
	}
}
