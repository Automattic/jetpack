<?php
/**
 * Tests for Subscribe_Prompt.
 *
 * @package automattic/jetpack-comments
 */

namespace Automattic\Jetpack\Comments;

use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/Passport_Test.php';

/**
 * @covers \Automattic\Jetpack\Comments\Subscribe_Prompt
 */
#[CoversClass( Subscribe_Prompt::class )]
class Subscribe_Prompt_Test extends BaseTestCase {

	const CONFIG = array(
		'knock'        => array(
			'fields' => array(
				'_wpnonce' => 'abc',
				'sub-type' => 'comment-subscribe',
			),
		),
		'result_param' => 'subscribe',
		'results'      => array( 'success' => 'check_inbox' ),
	);

	public function set_up() {
		parent::set_up();
		Jetpack_Options::update_option( 'id', Passport_Test::BLOG_ID );
	}

	public function tear_down() {
		$_COOKIE = array();
		remove_all_filters( 'jetpack_comments_subscribe_prompt' );
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_decide
	 */
	#[DataProvider( 'provide_decide' )]
	public function test_decide( $status, $config, $is_team, $opted_in, $is_subscribed, $note, $outcome, $write ) {
		$this->assertSame(
			array(
				'outcome' => $outcome,
				'write'   => $write,
			),
			Subscribe_Prompt::decide( $status, $config, $is_team, $opted_in, $is_subscribed, $note )
		);
	}

	public static function provide_decide() {
		$config = self::CONFIG;

		return array(
			'spam'                       => array( 'spam', $config, false, false, false, '', 'spam', '' ),
			'trash'                      => array( 'trash', $config, false, false, false, '', 'spam', '' ),
			'no prompt on this post'     => array( '1', null, false, false, false, '', 'off', '' ),
			'can edit the post'          => array( '1', $config, true, true, false, '', 'team', '' ),
			'opted in through the form'  => array( '1', $config, false, true, false, '42', 'opted_in', 'subscribed' ),
			'already subscribed by hook' => array( '1', $config, false, false, true, '42', 'already_subscribed', 'subscribed' ),
			'note says subscribed'       => array( '1', $config, false, false, false, 'subscribed', 'already_subscribed', '' ),
			'asked recently'             => array( '1', $config, false, false, false, '42', 'asked_recently', '' ),
			'queued'                     => array( '1', $config, false, false, false, '', 'queued', 'id' ),
			'held for moderation'        => array( '0', $config, false, false, false, '', 'queued', 'id' ),
		);
	}

	public function test_settings_is_null_when_unanswered() {
		$this->assertNull( Subscribe_Prompt::settings( null ) );
	}

	public function test_settings_prints_camel_case_keys_and_leaves_fields_alone() {
		add_filter(
			'jetpack_comments_subscribe_prompt',
			function () {
				return self::CONFIG;
			}
		);

		$settings = Subscribe_Prompt::settings( null );

		$this->assertSame( array( 'knock', 'resultParam', 'results' ), array_keys( $settings ) );
		$this->assertSame( 'subscribe', $settings['resultParam'] );
		$this->assertSame( self::CONFIG['knock']['fields'], (array) $settings['knock']['fields'] );
		$this->assertSame( self::CONFIG['results'], (array) $settings['results'] );
	}

	/**
	 * @dataProvider provide_passport_email
	 */
	#[DataProvider( 'provide_passport_email' )]
	public function test_passport_email( $has_passport, $expected ) {
		if ( $has_passport ) {
			$_COOKIE[ Passport::COOKIE ] = Passport_Test::cookie( array( 'email' => 'reader@example.com' ) );
		}
		Subscribe_Prompt::init();

		$this->assertSame( $expected, apply_filters( 'jetpack_subscriptions_comments_modal_email', '' ) );
	}

	public static function provide_passport_email() {
		return array(
			'valid passport' => array( true, 'reader@example.com' ),
			'no passport'    => array( false, '' ),
		);
	}
}
