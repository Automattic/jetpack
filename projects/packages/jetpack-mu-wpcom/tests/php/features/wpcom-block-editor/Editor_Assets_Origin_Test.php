<?php
/**
 * Tests for serving the block editor assets' stylesheets from the site's own domain.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../../../src/features/wpcom-block-editor/editor-assets-origin.php';

/**
 * Class Editor_Assets_Origin_Test.
 *
 * @covers ::wpcom_serve_block_editor_assets_styles_from_site_domain
 */
#[CoversFunction( 'wpcom_serve_block_editor_assets_styles_from_site_domain' )]
class Editor_Assets_Origin_Test extends \WorDBless\BaseTestCase {
	/**
	 * Test which stylesheet URLs in the assets response move to the editor's domain.
	 *
	 * @dataProvider provide_style_srcs
	 * @param string $route    Route of the request.
	 * @param string $src      Registered stylesheet URL.
	 * @param string $expected Expected path after the origin, or the unchanged URL.
	 */
	#[DataProvider( 'provide_style_srcs' )]
	public function test_serves_styles_from_site_domain( $route, $src, $expected ) {
		$response = new WP_REST_Response( array( 'styles' => array( 'handle' => array( 'src' => $src ) ) ) );
		$request  = new WP_REST_Request( 'GET', $route );

		$data = wpcom_serve_block_editor_assets_styles_from_site_domain( $response, array(), $request )->get_data();

		$origin = wp_parse_url( admin_url(), PHP_URL_SCHEME ) . '://' . wp_parse_url( admin_url(), PHP_URL_HOST );
		$this->assertSame( str_starts_with( $expected, '/' ) ? $origin . $expected : $expected, $data['styles']['handle']['src'] );
	}

	/**
	 * Data provider for test_serves_styles_from_site_domain.
	 *
	 * @return array[]
	 */
	public static function provide_style_srcs() {
		return array(
			'static CDN'               => array( '/wp-block-editor/v1/assets', 'https://s0.wp.com/wp-content/plugins/a/editor.css?m=1i', '/wp-content/plugins/a/editor.css?m=1i' ),
			'protocol-relative CDN'    => array( '/wp-block-editor/v1/assets', '//s2.wp.com/wp-content/a.css', '/wp-content/a.css' ),
			'other paths on the CDN'   => array( '/wp-block-editor/v1/assets', 'https://s0.wp.com/i/a.css', 'https://s0.wp.com/i/a.css' ),
			'other hosts'              => array( '/wp-block-editor/v1/assets', 'https://widgets.wp.com/wp-content/a.css', 'https://widgets.wp.com/wp-content/a.css' ),
			'other block editor route' => array( '/wp-block-editor/v1/settings', 'https://s0.wp.com/wp-content/a.css', 'https://s0.wp.com/wp-content/a.css' ),
		);
	}
}
