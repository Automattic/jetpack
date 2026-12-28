<?php
/**
 * Tests for service connections and WhatsApp.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Abilities\Flow_Abilities;
use Automattic\Jetpack\Flow\Engine;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Connections.
 *
 * @covers \Automattic\Jetpack\Flow\Connections\Connection_Store
 * @covers \Automattic\Jetpack\Flow\Connections\Connection_Link
 * @covers \Automattic\Jetpack\Flow\Connections\Encryption
 * @covers \Automattic\Jetpack\Flow\Connections\Integrations
 * @covers \Automattic\Jetpack\Flow\Connections\WhatsApp
 * @covers \Automattic\Jetpack\Flow\Connections\Messenger
 * @covers \Automattic\Jetpack\Flow\Connections\Meta_Integration
 * @covers \Automattic\Jetpack\Flow\Connections\Telegram
 */
#[CoversClass( Connection_Store::class )]
#[CoversClass( Connection_Link::class )]
#[CoversClass( Encryption::class )]
#[CoversClass( Integrations::class )]
#[CoversClass( WhatsApp::class )]
#[CoversClass( Messenger::class )]
#[CoversClass( Meta_Integration::class )]
#[CoversClass( Telegram::class )]
class Connections_Test extends BaseTestCase {

	const TOKEN = 'EAAG%20secret<token>';

	/**
	 * Requests the code under test tried to send.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * Saving a connection asks the service for its name, which must never reach the network here.
	 *
	 * @before
	 */
	#[Before]
	public function block_http() {
		add_filter( 'pre_http_request', static fn( $pre ) => false === $pre ? new \WP_Error( 'blocked', 'Blocked.' ) : $pre, 99 );
	}

	/**
	 * Save a WhatsApp connection.
	 *
	 * @return array
	 */
	private function connect() {
		return Connection_Store::create(
			'whatsapp',
			array(
				'phone_number_id' => '123',
				'access_token'    => self::TOKEN,
			)
		);
	}

	/**
	 * Answer every HTTP request.
	 *
	 * @param int   $status Status code.
	 * @param array $body   Response body.
	 */
	private function mock_http( $status, $body = array() ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $status, $body ) {
				$this->requests[] = array(
					'url'  => $url,
					'auth' => $args['headers']['Authorization'] ?? '',
					'body' => json_decode( (string) $args['body'], true ),
				);
				return array(
					'response' => array( 'code' => $status ),
					'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);
	}

	/**
	 * Secrets must be unreadable in the database and absent from the shape the API returns.
	 */
	public function test_secret_is_encrypted_and_only_returned_by_credentials() {
		$connection = $this->connect();

		$this->assertStringNotContainsString( 'EAAG', (string) wp_json_encode( $connection, JSON_UNESCAPED_SLASHES ) );
		$this->assertStringNotContainsString( 'EAAG', (string) wp_json_encode( get_post_meta( $connection['id'] ), JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( self::TOKEN, Connection_Store::credentials( $connection['id'] )['access_token'] );
	}

	/**
	 * A client never receives the secret, so it cannot send it back when changing something else.
	 */
	public function test_update_without_the_secret_keeps_it() {
		$id = $this->connect()['id'];

		Connection_Store::update( $id, array( 'phone_number_id' => '456' ) );

		$this->assertSame( '456', Connection_Store::credentials( $id )['phone_number_id'] );
		$this->assertSame( self::TOKEN, Connection_Store::credentials( $id )['access_token'] );
	}

	/**
	 * After AUTH_KEY changes the owner must be told to reconnect, not have garbage sent to the service.
	 */
	public function test_unreadable_secret_is_an_error() {
		$id = $this->connect()['id'];
		update_post_meta( $id, Connection_Store::META_SECRETS, base64_encode( str_repeat( 'x', 80 ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		$this->assertSame( 'credentials_unreadable', Connection_Store::credentials( $id )->get_error_code() );
	}

	/**
	 * A missing token must be rejected on save rather than fail in the background later.
	 */
	public function test_create_requires_every_required_field() {
		$result = Connection_Store::create( 'whatsapp', array( 'phone_number_id' => '123' ) );
		$this->assertSame( 'missing_field', $result->get_error_code() );
	}

	/**
	 * A line break in a token's value must not shift the values after it.
	 */
	public function test_template_parameters_stay_aligned_when_a_token_has_line_breaks() {
		$this->mock_http( 200 );

		$result = Engine::run_action(
			'whatsapp_send_template',
			array(
				'connection_id' => (string) $this->connect()['id'],
				'to'            => '{{phone}}',
				'template'      => 'new_lead',
				'language'      => 'en_US',
				'parameters'    => "{{message}}\n{{name}}",
			),
			array(
				'phone'   => '+358 40 123',
				'message' => "Hello\nthere",
				'name'    => 'Ann',
			)
		);

		$this->assertTrue( $result );
		$request = end( $this->requests );
		$this->assertSame( WhatsApp::API_URL . '123/messages', $request['url'] );
		$this->assertSame( 'Bearer ' . self::TOKEN, $request['auth'] );
		$this->assertSame( '35840123', $request['body']['to'] );
		$this->assertSame(
			array( 'Hello there', 'Ann' ),
			array_column( $request['body']['template']['components'][0]['parameters'], 'text' )
		);
	}

	/**
	 * The service's own explanation and status must survive, since the run log and retries depend on them.
	 */
	public function test_service_error_keeps_message_and_status() {
		$this->mock_http( 429, array( 'error' => array( 'message' => 'Rate limit hit' ) ) );

		$result = Connection_Store::test( $this->connect()['id'] );

		$this->assertSame( 'Rate limit hit', $result->get_error_message() );
		$this->assertSame( 429, $result->get_error_data()['remote_status'] );
	}

	/**
	 * A step whose connection was deleted must fail without calling anything.
	 */
	public function test_step_without_a_connection_fails() {
		$this->mock_http( 200 );
		$result = Engine::run_action( 'whatsapp_send_message', array( 'to' => '1' ), array() );

		$this->assertSame( 'connection_missing', $result->get_error_code() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Telegram gets plain text within its limit, and its reason for refusing is kept.
	 */
	public function test_telegram_message() {
		$this->mock_http(
			400,
			array(
				'ok'          => false,
				'description' => 'Bad Request: chat not found',
			)
		);
		$connection = Connection_Store::create( 'telegram', array( 'bot_token' => '123:abc-DEF_4' ) );

		$result = Engine::run_action(
			'telegram_send_message',
			array(
				'connection_id' => (string) $connection['id'],
				'chat_id'       => '-10042',
				'message'       => '{{content}}',
			),
			array( 'content' => '<b>Hi</b> ' . str_repeat( 'ä', 5000 ) )
		);

		$this->assertSame( 'Bad Request: chat not found', $result->get_error_message() );
		$request = end( $this->requests );
		$this->assertSame( 'https://api.telegram.org/bot123:abc-DEF_4/sendMessage', $request['url'] );
		$this->assertSame( array( 'chat_id', 'text' ), array_keys( $request['body'] ) );
		$this->assertStringStartsWith( '<b>Hi</b> ä', $request['body']['text'] );
		$this->assertLessThanOrEqual( 4096, mb_strlen( $request['body']['text'] ) );
	}

	/**
	 * The bot token is part of the URL, so a network error could carry it into the run log.
	 */
	public function test_telegram_token_stays_out_of_errors() {
		add_filter( 'pre_http_request', static fn( $pre, $args, $url ) => new \WP_Error( 'http_request_failed', "Could not reach $url" ), 10, 3 );
		$connection = Connection_Store::create( 'telegram', array( 'bot_token' => '123:abc-DEF_4' ) );

		$result = Connection_Store::test( $connection['id'] );

		$this->assertSame( 'http_request_failed', $result->get_error_code() );
		$this->assertStringNotContainsString( 'abc-DEF_4', $result->get_error_message() );
	}

	/**
	 * An AI app connects a service, finds the chat and sees what broke, without ever getting the key back.
	 */
	public function test_connecting_through_abilities_never_returns_the_key() {
		$this->mock_http(
			200,
			array(
				'ok'     => true,
				'result' => array(
					array(
						'message' => array(
							'chat' => array(
								'id'         => 42,
								'first_name' => 'Ann',
							),
						),
					),
				),
			)
		);

		$saved = Flow_Abilities::save_connection(
			array(
				'service' => 'telegram',
				'fields'  => array( 'bot_token' => '123:abc-DEF_4' ),
			)
		);
		$one   = Flow_Abilities::get_connections( array( 'id' => $saved['id'] ) );

		$this->assertTrue( $saved['working'] );
		$this->assertSame(
			array(
				array(
					'value' => '42',
					'label' => 'Ann',
				),
			),
			$one['connections'][0]['recipients']
		);
		$this->assertStringContainsString( 'press Start', $one['services'][ array_search( 'telegram', array_column( $one['services'], 'id' ), true ) ]['instructions'][0]['text'] );
		$this->assertStringNotContainsString( 'abc-DEF_4', (string) wp_json_encode( array( $saved, $one, Flow_Abilities::get_connections() ), JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Sign in as an administrator and make a Telegram link.
	 *
	 * @return array{0:string,1:int} The link's token and the user.
	 */
	private function make_link() {
		$user = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		$link = Flow_Abilities::create_connection_link( array( 'service' => 'telegram' ) );
		parse_str( (string) wp_parse_url( $link['url'], PHP_URL_QUERY ), $query );
		return array( $query[ Connection_Link::QUERY_ARG ], $user );
	}

	/**
	 * A mistyped key must not be saved or use up the link, and a used link must not work again.
	 */
	public function test_link_connects_once_with_a_working_key() {
		list( $token ) = $this->make_link();
		$fields        = array( 'bot_token' => ' 123:abc-DEF_4 ' );
		$before        = count( Connection_Store::all() );

		$this->mock_http( 401 );
		$this->assertSame( 'telegram_error', Connection_Link::submit( $token, $fields )->get_error_code() );
		$this->assertSame( 'missing_field', Connection_Link::submit( $token, array( 'bot_token' => '' ) )->get_error_code() );
		$this->assertCount( $before, Connection_Store::all() );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( 200, array( 'ok' => true ) );
		$saved = Connection_Link::submit( $token, $fields );
		$this->assertSame( '123:abc-DEF_4', Connection_Store::credentials( $saved['id'] )['bot_token'] );

		$this->assertSame( 'link_expired', Connection_Link::submit( $token, $fields )->get_error_code() );
	}

	/**
	 * Holding the link is not enough: only an administrator may use it, and not one made by someone who lost access.
	 */
	public function test_link_is_only_for_administrators() {
		list( $token, $user ) = $this->make_link();
		$this->mock_http( 200, array( 'ok' => true ) );
		$submit = static fn() => Connection_Link::submit( $token, array( 'bot_token' => '123:abc' ) )->get_error_code();

		wp_set_current_user( 0 );
		$this->assertSame( 'link_forbidden', $submit() );

		$this->make_link();
		get_userdata( $user )->set_role( 'subscriber' );
		$this->assertSame( 'link_expired', $submit() );

		wp_set_current_user( $user );
		$this->assertSame( 'link_forbidden', $submit() );
	}

	/**
	 * Several bots must be tellable apart, and an unreachable service must not cost one its name.
	 */
	public function test_connections_are_named_after_their_accounts() {
		foreach ( Connection_Store::all() as $connection ) {
			Connection_Store::delete( $connection['id'] );
		}
		$this->mock_http(
			200,
			array(
				'ok'     => true,
				'result' => array(
					'first_name' => 'Shop',
					'username'   => 'shop_bot',
				),
			)
		);
		$fields = array( 'bot_token' => '123:abc' );

		$this->assertSame( 'Shop (@shop_bot)', Connection_Store::create( 'telegram', $fields )['label'] );
		$second = Connection_Store::create( 'telegram', $fields );
		$this->assertSame( 'Shop (@shop_bot) 2', $second['label'] );
		$this->assertSame( 'Shop (@shop_bot) 2', Connection_Store::update( $second['id'], array() )['label'] );
		$this->assertSame( 'https://t.me/shop_bot', array_column( Connections_Controller::list_connections()->get_data(), 'url', 'id' )[ $second['id'] ] );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( 500 );
		$this->assertSame( 'Shop (@shop_bot) 2', Connection_Store::update( $second['id'], array() )['label'] );
	}

	/**
	 * Telegram forgets chats after a day, and lists one that blocked the bot as if it could still be written to.
	 */
	public function test_telegram_chats_are_remembered_until_they_leave() {
		$chat   = static fn( $id, $name ) => array(
			'id'         => $id,
			'first_name' => $name,
		);
		$answer = function ( $updates ) {
			remove_all_filters( 'pre_http_request' );
			$this->mock_http(
				200,
				array(
					'ok'     => true,
					'result' => $updates,
				)
			);
		};
		$answer( array() );
		$id    = Connection_Store::create( 'telegram', array( 'bot_token' => '123:abc' ) )['id'];
		$names = static fn() => array_column( Connection_Store::recipients( $id ), 'label' );

		$answer( array( array( 'message' => array( 'chat' => $chat( 1, 'Ann' ) ) ), array( 'message' => array( 'chat' => $chat( 2, 'Bo' ) ) ) ) );
		Connection_Store::refresh();
		$answer( array() );
		$this->assertSame( array( 'Ann', 'Bo' ), $names() );

		$answer(
			array(
				array(
					'my_chat_member' => array(
						'chat'            => $chat( 1, 'Ann' ),
						'new_chat_member' => array( 'status' => 'kicked' ),
					),
				),
			)
		);
		$this->assertSame( array( 'Bo' ), $names() );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( 500 );
		$this->assertSame( array( 'Bo' ), $names() );
	}

	/**
	 * People are found through the Page's conversations, which also list the Page itself.
	 */
	public function test_messenger_lists_people_and_messages_them() {
		$page = array(
			'id'   => '42',
			'name' => 'Shop',
			'data' => array(
				array(
					'participants' => array(
						'data' => array(
							array(
								'id'   => '7001',
								'name' => 'Ann',
							),
							array(
								'id'   => '42',
								'name' => 'Shop',
							),
						),
					),
				),
			),
		);
		$this->mock_http( 200, $page );
		$connection = Connection_Store::create( 'messenger', array( 'page_token' => self::TOKEN ) );

		$this->assertSame( 'Shop', $connection['label'] );
		$this->assertSame(
			array(
				array(
					'value' => '7001',
					'label' => 'Ann',
				),
			),
			Connection_Store::recipients( $connection['id'] )
		);

		$sent = Engine::run_action(
			'messenger_send_message',
			array(
				'connection_id' => (string) $connection['id'],
				'to'            => '7001',
				'message'       => '{{content}}',
			),
			array( 'content' => str_repeat( 'ä', 3000 ) )
		);

		$request = end( $this->requests );
		$this->assertTrue( $sent );
		$this->assertSame( Messenger::API_URL . 'me/messages', $request['url'] );
		$this->assertSame( array( 'id' => '7001' ), $request['body']['recipient'] );
		$this->assertLessThanOrEqual( 2000, mb_strlen( $request['body']['message']['text'] ) );
	}

	/**
	 * A person's own token passes most checks but cannot send, so it must be refused when connecting.
	 */
	public function test_messenger_refuses_a_token_without_a_page() {
		$this->mock_http( 400, array( 'error' => array( 'code' => 100 ) ) );

		$this->assertSame( 'not_a_page', Connection_Store::check( 'messenger', 0, array( 'page_token' => self::TOKEN ) )->get_error_code() );
	}
}
