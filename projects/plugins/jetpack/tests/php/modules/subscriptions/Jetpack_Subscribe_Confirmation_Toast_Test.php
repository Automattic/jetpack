<?php
/**
 * Tests for Jetpack_Subscribe_Confirmation_Toast.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Jetpack_Subscribe_Confirmation_Toast
 */
#[CoversClass( Jetpack_Subscribe_Confirmation_Toast::class )]
class Jetpack_Subscribe_Confirmation_Toast_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Request URI before each test.
	 *
	 * @var string|null
	 */
	private $request_uri;

	public function set_up() {
		parent::set_up();
		$this->request_uri = $_SERVER['REQUEST_URI'] ?? null;
	}

	public function tear_down() {
		if ( null === $this->request_uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->request_uri;
		}
		wp_dequeue_style( 'jetpack-subscribe-confirmation-toast' );
		wp_dequeue_script( 'jetpack-subscribe-confirmation-toast' );
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_site_names
	 *
	 * @param string $blogname         Site name option value.
	 * @param string $expected_escaped Expected escaped button text.
	 */
	#[DataProvider( 'provide_site_names' )]
	public function test_renders_accessible_toast_with_site_name( $blogname, $expected_escaped ) {
		update_option( 'blogname', $blogname );
		$_GET['blogsub'] = 'confirmed';

		ob_start();
		Jetpack_Subscribe_Confirmation_Toast::init()->render_toast();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<span class="jetpack-subscribe-confirmation-toast__live-region" role="status" aria-live="polite" aria-atomic="true"></span>', $output );
		$this->assertStringContainsString( 'aria-label="' . $expected_escaped . '. Dismiss notification"', $output );
		$this->assertStringContainsString( '>' . $expected_escaped . '</button>', $output );
		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertTrue( wp_style_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
	}

	/**
	 * @return array
	 */
	public static function provide_site_names() {
		return array(
			'plain site title'        => array(
				'Test Site',
				'You&#039;re now subscribed to Test Site',
			),
			'entities and html chars' => array(
				'Test&#039;s &amp; &lt;script&gt;Site',
				'You&#039;re now subscribed to Test&#039;s &amp; &lt;script&gt;Site',
			),
			'raw script tag escaped'  => array(
				'Test <script>alert(1)</script> Site',
				'You&#039;re now subscribed to Test &lt;script&gt;alert(1)&lt;/script&gt; Site',
			),
			'empty site title'        => array(
				'   ',
				'You&#039;re now subscribed',
			),
		);
	}

	/**
	 * @dataProvider provide_suppressed_requests
	 *
	 * @param array $get_params Query parameters for the request.
	 * @param bool  $is_admin   Whether to simulate an admin screen.
	 */
	#[DataProvider( 'provide_suppressed_requests' )]
	public function test_skips_render_and_assets_when_not_eligible( $get_params, $is_admin ) {
		$_GET = $get_params;
		if ( $is_admin ) {
			set_current_screen( 'edit-post' );
		}

		$toast = Jetpack_Subscribe_Confirmation_Toast::init();
		$toast->enqueue_assets();

		ob_start();
		$toast->render_toast();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
		$this->assertFalse( wp_style_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
	}

	/**
	 * @return array
	 */
	public static function provide_suppressed_requests() {
		return array(
			'missing blogsub'         => array( array(), false ),
			'different blogsub value' => array( array( 'blogsub' => 'confirming' ), false ),
			'extra characters'        => array( array( 'blogsub' => 'confirmed!' ), false ),
			'array blogsub value'     => array( array( 'blogsub' => array( 'confirmed' ) ), false ),
			'post preview'            => array(
				array(
					'blogsub' => 'confirmed',
					'preview' => 'true',
				),
				false,
			),
			'hide_banners flag'       => array(
				array(
					'blogsub'      => 'confirmed',
					'hide_banners' => '1',
				),
				false,
			),
			'wp-admin screen'         => array( array( 'blogsub' => 'confirmed' ), true ),
		);
	}

	public function test_pagination_links_drop_blogsub() {
		$_GET['blogsub']        = 'confirmed';
		$_GET['utm_source']     = 'email';
		$_SERVER['REQUEST_URI'] = '/?utm_source=email&blogsub=confirmed&q=a%20b';

		Jetpack_Subscribe_Confirmation_Toast::init()->strip_blogsub_from_request_uri();
		$next_page = get_pagenum_link( 2 );

		$this->assertSame( '/?utm_source=email&q=a%20b', $_SERVER['REQUEST_URI'] );
		$this->assertStringNotContainsString( 'blogsub', $next_page );
		$this->assertStringContainsString( 'utm_source=email', $next_page );
		$this->assertSame( 'confirmed', $_GET['blogsub'] );
	}

	public function test_request_uri_untouched_when_toast_not_shown() {
		$_GET['blogsub']        = 'confirming';
		$_SERVER['REQUEST_URI'] = '/?blogsub=confirming';

		Jetpack_Subscribe_Confirmation_Toast::init()->strip_blogsub_from_request_uri();

		$this->assertSame( '/?blogsub=confirming', $_SERVER['REQUEST_URI'] );
	}

	/**
	 * @dataProvider provide_uris
	 *
	 * @param string $uri      Request URI.
	 * @param string $expected URI without blogsub.
	 */
	#[DataProvider( 'provide_uris' )]
	public function test_remove_blogsub_query_arg( $uri, $expected ) {
		$this->assertSame( $expected, Jetpack_Subscribe_Confirmation_Toast::remove_blogsub_query_arg( $uri ) );
	}

	/**
	 * @return array
	 */
	public static function provide_uris() {
		return array(
			'only blogsub'             => array( '/post/?blogsub=confirmed', '/post/' ),
			'keeps other params as-is' => array( '/?a&blogsub=confirming&tags[]=x%20y&blogsub=confirmed', '/?a&tags[]=x%20y' ),
			'no query string'          => array( '/post/', '/post/' ),
		);
	}

	public function test_enqueues_assets_when_blogsub_confirmed() {
		$_GET['blogsub'] = 'CONFIRMED';

		Jetpack_Subscribe_Confirmation_Toast::init()->enqueue_assets();

		$this->assertTrue( wp_style_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
	}
}
