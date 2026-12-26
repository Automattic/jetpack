<?php
/**
 * Tests for Jetpack_Subscriptions_Widget and the subscription forms it renders.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';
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
	 * Pages that show a subscription form.
	 *
	 * @return array
	 */
	public static function provide_form_pages() {
		return array(
			'single post' => array( '/?p=%d&foo=bar', true ),
			'archive'     => array( '/?cat=1&foo=bar', false ),
		);
	}

	/**
	 * The block and the widget print the same `source`, and a nonce without its referer.
	 *
	 * @dataProvider provide_form_pages
	 *
	 * @param string $request_uri Request URI of the page that shows the form, %d being a post ID.
	 * @param bool   $is_single   Whether that URI queries the post.
	 */
	#[DataProvider( 'provide_form_pages' )]
	public function test_subscribe_forms_hidden_inputs( $request_uri, $is_single ) {
		$post_id = self::factory()->post->create();
		$this->go_to( sprintf( $request_uri, $post_id ) );
		add_filter( 'jetpack_active_modules', array( $this, 'add_subscriptions_module' ) );

		$output = \Automattic\Jetpack\Extensions\Subscriptions\render_block( array() );
		ob_start();
		Jetpack_Subscriptions_Widget::render_widget_subscription_form(
			array(),
			array_merge(
				Jetpack_Subscriptions_Widget::defaults(),
				array(
					'show_subscribers_total'     => false,
					'show_only_email_and_button' => true,
				)
			),
			''
		);
		$output .= ob_get_clean();

		$inputs = array(
			'source'           => array(),
			'_wpnonce'         => array(),
			'_wp_http_referer' => array(),
		);
		$tags   = new WP_HTML_Tag_Processor( $output );
		while ( $tags->next_tag( 'input' ) ) {
			$inputs[ $tags->get_attribute( 'name' ) ][] = $tags->get_attribute( 'value' );
		}
		$expected = $is_single ? 'http://example.org/?p=' . $post_id : 'http://example.org/';
		$this->assertSame( array( $expected, $expected ), $inputs['source'] );
		$this->assertCount( 2, $inputs['_wpnonce'] );
		$this->assertSame( array(), $inputs['_wp_http_referer'] );
	}

	/**
	 * Marks the Subscriptions module active.
	 *
	 * @param array $modules Active modules.
	 * @return array
	 */
	public function add_subscriptions_module( $modules ) {
		$modules[] = 'subscriptions';
		return $modules;
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider provide_wpcom_blogsub_states
	 *
	 * @param string|null $blogsub        Value for $_GET['blogsub'], or null to leave it unset.
	 * @param bool        $expects_form   Whether the subscribe form should render.
	 * @param bool        $expects_notice Whether the inline status notice should render.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'provide_wpcom_blogsub_states' )]
	public function test_wpcom_widget_form_and_notice_by_blogsub( $blogsub, $expects_form, $expects_notice ) {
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

		$this->assertSame( $expects_form, str_contains( $output, '<form' ) );
		$this->assertSame( $expects_notice, str_contains( $output, 'class="jetpack-sub-notification"' ) );
	}

	/**
	 * Data provider for test_wpcom_widget_form_and_notice_by_blogsub.
	 *
	 * @return array
	 */
	public static function provide_wpcom_blogsub_states() {
		return array(
			'no blogsub: form, no notice'        => array( null, true, false ),
			'confirmed: no form, no notice'      => array( 'confirmed', false, false ),
			'confirming: inline notice, no form' => array( 'confirming', false, true ),
			'resumed: inline notice, no form'    => array( 'resumed', false, true ),
		);
	}
}
