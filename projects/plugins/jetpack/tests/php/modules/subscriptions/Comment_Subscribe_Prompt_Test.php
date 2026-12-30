<?php

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use PHPUnit\Framework\Attributes\DataProvider;

class Comment_Subscribe_Prompt_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function set_up() {
		parent::set_up();
		\Automattic\Jetpack\Status\Cache::clear();
	}

	public function tear_down() {
		Constants::clear_constants();
		delete_option( 'jetpack_verbum_subscription_modal' );
		Jetpack_Options::delete_option( 'id' );
		remove_all_filters( 'jetpack_is_connection_ready' );
		remove_all_filters( 'earn_premium_content_subscription_service' );
		\Automattic\Jetpack\Status\Cache::clear();
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_prompt_cases
	 *
	 * @param bool   $expect_config Whether the prompt config is expected.
	 * @param array  $post_args     Post arguments.
	 * @param bool   $connected     Whether the site is connected.
	 * @param mixed  $option        Stored option value, null for never saved.
	 * @param bool   $atomic        Whether the site is Atomic.
	 * @param string $access        Newsletter access meta.
	 */
	#[DataProvider( 'provide_prompt_cases' )]
	public function test_config( $expect_config, $post_args, $connected, $option, $atomic, $access ) {
		if ( $connected ) {
			add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
			Jetpack_Options::update_option( 'id', 12345 );
		}
		if ( null !== $option ) {
			update_option( 'jetpack_verbum_subscription_modal', $option );
		}
		if ( $atomic ) {
			Constants::set_constant( 'ATOMIC_CLIENT_ID', '1' );
			Constants::set_constant( 'ATOMIC_SITE_ID', '1' );
			Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', 'wpcomsh.php' );
			\Automattic\Jetpack\Status\Cache::clear();
		}
		$post_id = self::factory()->post->create( $post_args );
		if ( $access ) {
			update_post_meta( $post_id, '_jetpack_newsletter_access', $access );
		}

		$config = apply_filters( 'jetpack_comments_subscribe_prompt', 'untouched', get_post( $post_id ) );

		if ( ! $expect_config ) {
			$this->assertSame( 'untouched', $config );
			return;
		}
		$this->assertSame( '1', $config['knock']['fields']['jetpack_subscriptions_widget'] );
		$this->assertSame( 'jetpack-comments-modal', $config['knock']['fields']['sub-type'] );
		$this->assertNotEmpty( $config['knock']['fields']['_wpnonce'] );
		$this->assertSame( 'subscribe', $config['result_param'] );
		$this->assertSame(
			array(
				'success' => 'check_inbox',
				'pending' => 'check_inbox',
				'already' => 'subscribed',
			),
			$config['results']
		);
	}

	public static function provide_prompt_cases() {
		$post = array( 'post_status' => 'publish' );
		return array(
			'all conditions met'         => array( true, $post, true, 1, false, '' ),
			'atomic, option never saved' => array( true, $post, true, null, true, '' ),
			'page'                       => array( false, array_merge( $post, array( 'post_type' => 'page' ) ), true, 1, false, '' ),
			'draft'                      => array( false, array( 'post_status' => 'draft' ), true, 1, false, '' ),
			'password protected'         => array( false, array_merge( $post, array( 'post_password' => 'secret' ) ), true, 1, false, '' ),
			'disconnected'               => array( false, $post, false, 1, false, '' ),
			'option stored as 0'         => array( false, $post, true, 0, false, '' ),
			'self-hosted, never saved'   => array( false, $post, true, null, false, '' ),
			'atomic, option stored as 0' => array( false, $post, true, 0, true, '' ),
			'subscribers only'           => array( false, $post, true, 1, false, 'subscribers' ),
		);
	}

	/**
	 * @dataProvider provide_subscriber_states
	 *
	 * @param string|null $blog_sub Token blog_sub status, null for a stranger.
	 * @param bool        $expected Expected answer.
	 */
	#[DataProvider( 'provide_subscriber_states' )]
	public function test_is_subscribed( $blog_sub, $expected ) {
		$service          = new class() extends Jetpack_Token_Subscription_Service {
			public $payload = array();

			public function get_token_payload() {
				return $this->payload;
			}
		};
		$service->payload = null === $blog_sub ? array() : array( 'blog_sub' => $blog_sub );
		add_filter(
			'earn_premium_content_subscription_service',
			static function () use ( $service ) {
				return $service;
			},
			PHP_INT_MAX
		);

		$this->assertSame( $expected, apply_filters( 'jetpack_comments_commenter_is_subscribed', false ) );
	}

	public static function provide_subscriber_states() {
		return array(
			'active subscriber'  => array( 'active', true ),
			'pending subscriber' => array( 'pending', true ),
			'stranger'           => array( null, false ),
		);
	}
}
