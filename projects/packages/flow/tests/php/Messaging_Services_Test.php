<?php
/**
 * Tests for Slack, Twilio and Instagram.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Engine;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * What each service is sent, and what its errors become.
 *
 * @covers \Automattic\Jetpack\Flow\Connections\Slack
 * @covers \Automattic\Jetpack\Flow\Connections\Twilio
 * @covers \Automattic\Jetpack\Flow\Connections\Instagram
 * @covers \Automattic\Jetpack\Flow\Connections\Connection_Store
 */
#[CoversClass( Slack::class )]
#[CoversClass( Twilio::class )]
#[CoversClass( Instagram::class )]
#[CoversClass( Connection_Store::class )]
class Messaging_Services_Test extends BaseTestCase {

	/**
	 * Requests the code under test tried to send.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * Answers by a part of the URL: status, body and headers.
	 *
	 * @var array<string,array>
	 */
	private $answers = array();

	/**
	 * Answer requests here instead of on the network.
	 *
	 * @before
	 */
	#[Before]
	public function mock_http() {
		Connection_Store::register();
		foreach ( Connection_Store::all() as $connection ) {
			Connection_Store::delete( $connection['id'] );
		}
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array( $url, $args );
				foreach ( $this->answers as $part => $answer ) {
					if ( false !== strpos( $url, $part ) ) {
						return array(
							'response' => array( 'code' => $answer[0] ),
							'headers'  => $answer[2] ?? array(),
							'body'     => (string) wp_json_encode( $answer[1], JSON_UNESCAPED_SLASHES ),
						);
					}
				}
				return new \WP_Error( 'blocked', 'Blocked.' );
			},
			10,
			3
		);
	}

	/**
	 * Values that connect each service.
	 *
	 * @param string $service Service ID.
	 * @return array
	 */
	private static function fields( $service ) {
		return array(
			'slack'     => array( 'bot_token' => 'xoxb-1-2-abc' ),
			'instagram' => array( 'access_token' => 'IGAA1' ),
			'twilio'    => array(
				'account_sid' => 'AC' . str_repeat( 'a', 32 ),
				'auth_token'  => 'secret',
				'from'        => '+1 (555) 010-0000',
			),
		)[ $service ];
	}

	/**
	 * Connect a service and run its action.
	 *
	 * @param string $service Service ID.
	 * @param string $action  Action ID.
	 * @param array  $config  Step config.
	 * @param array  $payload Token values.
	 * @return true|\WP_Error|null
	 */
	private function send( $service, $action, $config, $payload = array() ) {
		$connection = Connection_Store::create( $service, self::fields( $service ) );
		return Engine::run_action( $action, array( 'connection_id' => (string) $connection['id'] ) + $config, $payload );
	}

	/**
	 * A visitor must not be able to notify a whole channel or disguise a link.
	 */
	public function test_slack_message_is_plain() {
		$this->answers['chat.postMessage'] = array( 200, array( 'ok' => true ) );

		$this->assertTrue(
			$this->send(
				'slack',
				'slack_send_message',
				array(
					'channel' => 'general',
					'message' => 'New: {{message}}',
				),
				array( 'message' => '<!channel> <https://evil.example|Tom & Ann>' )
			)
		);
		$body = (array) json_decode( end( $this->requests )[1]['body'], true );
		$this->assertSame( '#general', $body['channel'] );
		$this->assertSame( 'New: &lt;!channel&gt; &lt;https://evil.example|Tom &amp; Ann&gt;', $body['text'] );
		$this->assertFalse( $body['mrkdwn'] );
	}

	/**
	 * Slack answers 200 to everything, so its code must decide what the person reads and whether to retry.
	 */
	public function test_slack_errors() {
		$config = array(
			'channel' => 'C0123456789',
			'message' => 'Hi',
		);

		$this->answers['chat.postMessage'] = array(
			200,
			array(
				'ok'    => false,
				'error' => 'channel_not_found',
			),
		);
		$this->assertStringContainsString( 'add the app to it', $this->send( 'slack', 'slack_send_message', $config )->get_error_message() );

		$this->answers['chat.postMessage'][1]['error'] = 'ratelimited';
		$this->assertSame( 429, $this->send( 'slack', 'slack_send_message', $config )->get_error_data()['remote_status'] );
	}

	/**
	 * A token that cannot post would only fail once a flow runs.
	 */
	public function test_slack_token_must_be_able_to_post() {
		$this->answers['auth.test'] = array( 200, array( 'ok' => true ), array( 'x-oauth-scopes' => 'channels:read' ) );
		$this->assertInstanceOf( \WP_Error::class, Connection_Store::check( 'slack', 0, self::fields( 'slack' ) ) );

		$this->answers['auth.test'][2] = array( 'x-oauth-scopes' => 'channels:read,chat:write' );
		$this->assertTrue( Connection_Store::check( 'slack', 0, self::fields( 'slack' ) ) );
	}

	/**
	 * Channels come in pages, and the ones the bot is in matter most.
	 */
	public function test_slack_channels() {
		$channel = static fn( $id, $member ) => array(
			'id'        => $id,
			'name'      => strtolower( $id ),
			'is_member' => $member,
		);

		$this->answers['cursor=next'] = array(
			200,
			array(
				'ok'       => true,
				'channels' => array( $channel( 'C2', true ) ),
			),
		);

		$this->answers['conversations.list'] = array(
			200,
			array(
				'ok'                => true,
				'channels'          => array( $channel( 'C1', false ) ),
				'response_metadata' => array( 'next_cursor' => 'next' ),
			),
		);

		$connection = Connection_Store::create( 'slack', self::fields( 'slack' ) );
		$this->assertSame( array( '#c2', '#c1' ), array_column( (array) Connection_Store::recipients( $connection['id'] ), 'label' ) );
	}

	/**
	 * Numbers as people type them, and what Twilio should get. Null means refused before sending.
	 *
	 * @return array
	 */
	public static function provide_numbers() {
		return array(
			'spaces and brackets' => array( '+358 (40) 123-4567', '+358401234567' ),
			'leading zeros'       => array( '00358401234567', '+358401234567' ),
			'no country code'     => array( '040 123 4567', null ),
			'other channel'       => array( 'whatsapp:+358401234567', null ),
		);
	}

	/**
	 * Without a country code Twilio may text a stranger in another country.
	 *
	 * @dataProvider provide_numbers
	 * @param string      $typed    Number as typed.
	 * @param string|null $expected Number sent.
	 */
	#[DataProvider( 'provide_numbers' )]
	public function test_twilio_numbers( $typed, $expected ) {
		$this->answers['Messages.json'] = array( 201, array() );

		$result = $this->send(
			'twilio',
			'twilio_send_sms',
			array(
				'to'      => $typed,
				'message' => 'Hi',
			)
		);
		if ( null === $expected ) {
			$this->assertSame( 'invalid_phone', $result->get_error_code() );
			return;
		}
		$this->assertTrue( $result );
		$this->assertSame(
			array(
				'To'   => $expected,
				'Body' => 'Hi',
				'From' => '+15550100000',
			),
			end( $this->requests )[1]['body']
		);
	}

	/**
	 * Twilio needs a Messaging Service to shorten links, and only shortens when asked to.
	 */
	public function test_twilio_shortens_links() {
		$this->answers['Messages.json'] = array( 201, array() );

		$twilio  = Integrations::get( 'twilio' );
		$service = 'MG' . str_repeat( 'a', 32 );
		$send    = static fn( $from, $shorten ) => $twilio->run(
			'twilio_send_sms',
			array(
				'to'            => '+358401234567',
				'message'       => 'https://shop.example/a-long-address',
				'shorten_links' => $shorten,
			),
			array( 'from' => $from ) + self::fields( 'twilio' )
		);

		$this->assertTrue( $send( $service, 'yes' ) );
		$this->assertSame( 'true', end( $this->requests )[1]['body']['ShortenUrls'] );
		$this->assertTrue( $send( $service, 'no' ) );
		$this->assertArrayNotHasKey( 'ShortenUrls', end( $this->requests )[1]['body'] );
		$this->assertSame( 'no_messaging_service', $send( '+15550100000', 'yes' )->get_error_code() );
	}

	/**
	 * The keys can be right and the sender still unusable.
	 */
	public function test_twilio_checks_the_sender() {
		$this->answers['IncomingPhoneNumbers'] = array( 200, array( 'incoming_phone_numbers' => array() ) );
		$this->answers['Accounts/']            = array( 200, array( 'friendly_name' => 'Shop' ) );
		$this->assertSame( 'unknown_sender', Connection_Store::check( 'twilio', 0, self::fields( 'twilio' ) )->get_error_code() );

		$number = array(
			'phone_number' => '+15550100000',
			'capabilities' => array( 'sms' => false ),
		);

		$this->answers['IncomingPhoneNumbers'][1]['incoming_phone_numbers'] = array( $number );
		$this->assertSame( 'no_sms', Connection_Store::check( 'twilio', 0, self::fields( 'twilio' ) )->get_error_code() );

		$this->answers['IncomingPhoneNumbers'][1]['incoming_phone_numbers'][0]['capabilities']['sms'] = true;
		$this->assertTrue( Connection_Store::check( 'twilio', 0, self::fields( 'twilio' ) ) );
		$this->assertSame( 'Shop (+15550100000)', Connection_Store::create( 'twilio', self::fields( 'twilio' ) )['label'] );
	}

	/**
	 * Instagram's limit is in bytes, and a cut letter would make the request invalid.
	 */
	public function test_instagram_message_fits() {
		$this->answers['me/messages'] = array( 200, array() );

		$this->assertTrue(
			$this->send(
				'instagram',
				'instagram_send_message',
				array(
					'to'      => '7001',
					'message' => 'x' . str_repeat( 'ä', 900 ),
				)
			)
		);
		list( $url, $args ) = end( $this->requests );
		$text               = ( (array) json_decode( $args['body'], true ) )['message']['text'];
		$this->assertStringStartsWith( Instagram::API_URL, $url );
		$this->assertLessThanOrEqual( 1000, strlen( $text ) );
		$this->assertStringEndsWith( 'ä…', $text );
	}

	/**
	 * The account itself is part of every conversation.
	 */
	public function test_instagram_lists_other_people() {
		$this->answers['me/conversations'] = array(
			200,
			array(
				'data' => array(
					array(
						'participants' => array(
							'data' => array(
								array(
									'id'       => '1',
									'username' => 'shop',
								),
								array(
									'id'       => '7001',
									'username' => 'ann',
								),
							),
						),
					),
				),
			),
		);
		$this->answers['me?']              = array(
			200,
			array(
				'data' => array(
					array(
						'user_id'  => '99',
						'username' => 'shop',
					),
				),
			),
		);

		$connection = Connection_Store::create( 'instagram', self::fields( 'instagram' ) );
		$this->assertSame( '@shop', $connection['label'] );
		$this->assertSame(
			array(
				array(
					'value' => '7001',
					'label' => '@ann',
				),
			),
			Connection_Store::recipients( $connection['id'] )
		);
	}

	/**
	 * A failed renewal must keep the old token and be tried again well before it expires.
	 */
	public function test_expiring_token_is_renewed() {
		$id    = Connection_Store::create( 'instagram', self::fields( 'instagram' ) )['id'];
		$token = static fn() => Connection_Store::credentials( $id )['access_token'];
		$age   = static fn( $days ) => update_post_meta( $id, Connection_Store::META_REFRESHED, time() - $days * DAY_IN_SECONDS );

		$this->answers['refresh_access_token'] = array( 200, array( 'access_token' => 'IGAA2' ) );
		Connection_Store::refresh();
		$this->assertSame( 'IGAA1', $token(), 'Not due yet.' );

		$age( 8 );
		$this->answers['refresh_access_token'][0] = 500;
		$this->answers['refresh_access_token'][1] = array();
		Connection_Store::refresh();
		$this->assertSame( 'IGAA1', $token() );
		$this->assertEqualsWithDelta( time() - 6 * DAY_IN_SECONDS, (int) get_post_meta( $id, Connection_Store::META_REFRESHED, true ), 5 );

		$age( 8 );
		$this->answers['refresh_access_token'] = array( 200, array( 'access_token' => 'IGAA2' ) );
		Connection_Store::refresh();
		$this->assertSame( 'IGAA2', $token() );
	}
}
