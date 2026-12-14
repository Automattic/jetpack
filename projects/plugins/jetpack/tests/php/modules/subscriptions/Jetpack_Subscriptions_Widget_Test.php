<?php
/**
 * Tests for Jetpack_Subscriptions_Widget::is_current_user_subscribed() on WordPress.com.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'tests/php/extensions/blocks/premium-content/mocks/class-blog-subscriber.php';
require_once JETPACK__PLUGIN_DIR . 'tests/php/extensions/blocks/premium-content/mocks/class-blog-subscription.php';
require_once JETPACK__PLUGIN_DIR . 'tests/php/extensions/blocks/premium-content/mocks/wpcom-subs-is-subscribed.php';

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers \Jetpack_Subscriptions_Widget
 */
#[CoversClass( Jetpack_Subscriptions_Widget::class )]
class Jetpack_Subscriptions_Widget_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const SUBSCRIBER_EMAIL = 'reader@example.org';

	public static function set_up_before_class() {
		parent::set_up_before_class();

		$file = WP_CONTENT_DIR . '/mu-plugins/email-subscriptions/subscriptions.php';
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true );
		}
		if ( ! file_exists( $file ) ) {
			file_put_contents( $file, "<?php\n" );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider provide_wpcom_subscription_states
	 *
	 * @param bool $following Whether the reader follows the site in the Reader.
	 * @param bool $logged_in Whether the reader is logged in.
	 * @param bool $expected  Whether the widget should treat the reader as subscribed.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'provide_wpcom_subscription_states' )]
	public function test_wpcom_subscribed_check_counts_reader_follows( $following, $logged_in, $expected ) {
		define( 'IS_WPCOM', true );

		if ( $logged_in ) {
			wp_set_current_user( self::factory()->user->create( array( 'user_email' => self::SUBSCRIBER_EMAIL ) ) );
		}
		$GLOBALS['wpcom_subs_is_subscribed_mock_return'] = $following;
		// On WordPress.com the check ignores ?subscribe=success, so seeding it must not flip the result.
		$_GET['subscribe'] = 'success';

		$subscribed = Jetpack_Subscriptions_Widget::is_current_user_subscribed();

		$this->assertSame( $expected, $subscribed );
	}

	/**
	 * Data provider for test_wpcom_subscribed_check_counts_reader_follows.
	 *
	 * @return array
	 */
	public static function provide_wpcom_subscription_states() {
		return array(
			'Reader follower with no email subscription' => array( true, true, true ),
			'logged-in reader who does not follow'       => array( false, true, false ),
			'logged out, even after ?subscribe=success'  => array( true, false, false ),
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider provide_wpcom_status_messages
	 *
	 * @param string $blogsub          Value for $_GET['blogsub'].
	 * @param bool   $expected_status  Expected return value of wpcom_has_status_message().
	 * @param string $expected_snippet Expected substring in rendered output, or empty string when nothing renders.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'provide_wpcom_status_messages' )]
	public function test_wpcom_inline_notice_omits_confirmed_but_keeps_other_statuses( $blogsub, $expected_status, $expected_snippet ) {
		if ( ! defined( 'IS_WPCOM' ) ) {
			define( 'IS_WPCOM', true );
		}

		$_GET['blogsub'] = $blogsub;

		$this->assertSame( $expected_status, Jetpack_Subscriptions_Widget::wpcom_has_status_message() );

		ob_start();
		Jetpack_Subscriptions_Widget::render_widget_status_messages( array() );
		$output = ob_get_clean();

		if ( '' === $expected_snippet ) {
			$this->assertSame( '', $output );
		} else {
			$this->assertStringContainsString( $expected_snippet, $output );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider provide_wpcom_form_visibility
	 *
	 * @param string|null $blogsub       Value for $_GET['blogsub'], or null to leave it unset.
	 * @param bool        $expects_form  Whether the subscribe form should render.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'provide_wpcom_form_visibility' )]
	public function test_wpcom_widget_hides_form_after_confirmation( $blogsub, $expects_form ) {
		define( 'IS_WPCOM', true );
		require_once __DIR__ . '/mocks/wpcom-reach-total-for-blog.php';
		$GLOBALS['current_blog']                         = (object) array( 'blog_id' => get_current_blog_id() );
		$GLOBALS['wpcom_subs_is_subscribed_mock_return'] = false;
		if ( null !== $blogsub ) {
			$_GET['blogsub'] = $blogsub;
		}

		ob_start();
		( new Jetpack_Subscriptions_Widget() )->widget( array(), array() );
		$output = ob_get_clean();

		if ( $expects_form ) {
			$this->assertStringContainsString( '<form', $output );
		} else {
			$this->assertStringNotContainsString( '<form', $output );
		}
	}

	/**
	 * Data provider for test_wpcom_widget_hides_form_after_confirmation.
	 *
	 * @return array
	 */
	public static function provide_wpcom_form_visibility() {
		return array(
			'no status shows the form'  => array( null, true ),
			'confirmed hides the form'  => array( 'confirmed', false ),
			'confirming hides the form' => array( 'confirming', false ),
		);
	}

	/**
	 * Data provider for test_wpcom_inline_notice_omits_confirmed_but_keeps_other_statuses.
	 *
	 * @return array
	 */
	public static function provide_wpcom_status_messages() {
		return array(
			'confirmed handled by toast'     => array( 'confirmed', false, '' ),
			'confirming keeps inline notice' => array( 'confirming', true, 'check your email to confirm your subscription' ),
		);
	}
}
