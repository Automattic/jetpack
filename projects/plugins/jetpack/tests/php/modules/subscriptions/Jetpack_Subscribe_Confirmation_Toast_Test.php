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

	public function tear_down() {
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

	public function test_enqueues_assets_when_blogsub_confirmed() {
		$_GET['blogsub'] = 'CONFIRMED';

		Jetpack_Subscribe_Confirmation_Toast::init()->enqueue_assets();

		$this->assertTrue( wp_style_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
	}
}
