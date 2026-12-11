<?php
/**
 * Tests for Jetpack_Subscribe_Confirmation_Toast and the removed Simple-site inline confirmed notice.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers \Jetpack_Subscribe_Confirmation_Toast
 */
#[CoversClass( Jetpack_Subscribe_Confirmation_Toast::class )]
class Jetpack_Subscribe_Confirmation_Toast_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Original $_GET values to restore in tear_down().
	 *
	 * @var array
	 */
	private $original_get;

	/**
	 * Original blogname option to restore in tear_down().
	 *
	 * @var string
	 */
	private $original_blogname;

	public function set_up() {
		parent::set_up();
		$this->original_get      = $_GET;
		$this->original_blogname = get_option( 'blogname' );
		$_GET                    = array();
		set_current_screen( 'front' );
		wp_dequeue_style( 'jetpack-subscribe-confirmation-toast' );
		wp_dequeue_script( 'jetpack-subscribe-confirmation-toast' );
	}

	public function tear_down() {
		$_GET = $this->original_get;
		update_option( 'blogname', $this->original_blogname );
		set_current_screen( 'front' );
		wp_dequeue_style( 'jetpack-subscribe-confirmation-toast' );
		wp_dequeue_script( 'jetpack-subscribe-confirmation-toast' );
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_site_names
	 *
	 * @param string $blogname          Site name option value.
	 * @param string $expected_escaped  Expected escaped text inside the rendered button.
	 */
	#[DataProvider( 'provide_site_names' )]
	public function test_renders_accessible_toast_with_site_name( $blogname, $expected_escaped ) {
		update_option( 'blogname', $blogname );
		$_GET['blogsub'] = 'confirmed';

		ob_start();
		Jetpack_Subscribe_Confirmation_Toast::init()->render_toast();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'class="jetpack-subscribe-confirmation-toast"', $output );
		$this->assertStringContainsString( 'role="status"', $output );
		$this->assertStringContainsString( 'aria-live="polite"', $output );
		$this->assertStringContainsString( 'aria-atomic="true"', $output );
		$this->assertStringContainsString( '<button type="button" class="jetpack-subscribe-confirmation-toast__button">', $output );
		$this->assertStringContainsString( $expected_escaped, $output );
		$this->assertStringNotContainsString( '<script>', $output );
	}

	/**
	 * @return array
	 */
	public static function provide_site_names() {
		return array(
			'plain site title'        => array(
				'Miguel Rojas',
				'You&#039;re now subscribed to Miguel Rojas',
			),
			'entities and html chars' => array(
				'Rob&#039;s &amp; &lt;script&gt;Blog',
				'You&#039;re now subscribed to Rob&#039;s &amp; &lt;script&gt;Blog',
			),
			'raw script tag escaped'  => array(
				'Test <script>alert(1)</script> Site',
				'Test &lt;script&gt;alert(1)&lt;/script&gt; Site',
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
		$_GET['blogsub'] = 'confirmed';

		Jetpack_Subscribe_Confirmation_Toast::init()->enqueue_assets();

		$this->assertTrue( wp_style_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'jetpack-subscribe-confirmation-toast', 'enqueued' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_wpcom_inline_notice_omits_confirmed_but_keeps_other_statuses() {
		if ( ! defined( 'IS_WPCOM' ) ) {
			define( 'IS_WPCOM', true );
		}

		$_GET['blogsub'] = 'confirmed';
		$this->assertFalse( Jetpack_Subscriptions_Widget::wpcom_has_status_message() );

		ob_start();
		Jetpack_Subscriptions_Widget::render_widget_status_messages( array() );
		$this->assertSame( '', ob_get_clean() );

		$_GET['blogsub'] = 'confirming';
		$this->assertTrue( Jetpack_Subscriptions_Widget::wpcom_has_status_message() );

		ob_start();
		Jetpack_Subscriptions_Widget::render_widget_status_messages( array() );
		$this->assertStringContainsString( 'jetpack-sub-notification', ob_get_clean() );
	}
}
