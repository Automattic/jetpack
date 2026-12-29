<?php
/**
 * Tests for Mailchimp, ActiveCampaign, Campaign Monitor and Mesh.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Run_Store;
use Automattic\Jetpack\Flow\Setup_Guide;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * What each service is sent, and how its events start flows.
 *
 * @covers \Automattic\Jetpack\Flow\Connections\Contact_Service
 * @covers \Automattic\Jetpack\Flow\Connections\Mailing_Service
 * @covers \Automattic\Jetpack\Flow\Connections\Mesh
 * @covers \Automattic\Jetpack\Flow\Connections\Mailchimp
 * @covers \Automattic\Jetpack\Flow\Connections\ActiveCampaign
 * @covers \Automattic\Jetpack\Flow\Connections\Campaign_Monitor
 * @covers \Automattic\Jetpack\Flow\Connections\Service_Events
 */
#[CoversClass( Contact_Service::class )]
#[CoversClass( Mailing_Service::class )]
#[CoversClass( Mesh::class )]
#[CoversClass( Mailchimp::class )]
#[CoversClass( ActiveCampaign::class )]
#[CoversClass( Campaign_Monitor::class )]
#[CoversClass( Service_Events::class )]
class Contact_Services_Test extends BaseTestCase {

	const EMAIL = 'Ada@example.com';

	/**
	 * Requests the code under test tried to send: method, URL and decoded body.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * Answers by method and a part of the URL: status and body. The first match counts.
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
		delete_option( Service_Events::OPTION );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array( $args['method'], $url, json_decode( (string) ( $args['body'] ?? '' ), true ), $args['headers'] );
				foreach ( $this->answers as $request => $answer ) {
					list( $method, $part ) = explode( ' ', $request, 2 );
					if ( $method === $args['method'] && false !== strpos( $url, $part ) ) {
						return array(
							'response' => array( 'code' => $answer[0] ),
							'headers'  => array(),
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
	 * Connect a service, then forget the requests that took.
	 *
	 * @param string $service Service ID.
	 * @return string Connection ID.
	 */
	private function connect( $service ) {
		$fields     = array(
			'mailchimp'        => array( 'api_key' => 'abc123-us21' ),
			'activecampaign'   => array(
				'api_url' => 'https://shop.api-us1.com/',
				'api_key' => 'key',
			),
			'mesh'             => array( 'api_key' => 'key' ),
			'campaign_monitor' => array(
				'client_id' => 'c1',
				'api_key'   => 'key',
			),
		);
		$connection = Connection_Store::create( $service, $fields[ $service ] );
		$this->assertIsArray( $connection );
		$this->requests = array();
		return (string) $connection['id'];
	}

	/**
	 * Run one action.
	 *
	 * @param string $type   Action ID.
	 * @param array  $config Config.
	 * @return true|\WP_Error
	 */
	private function run_action( $type, $config ) {
		$action   = Catalog::actions()[ $type ];
		$defaults = array_column( $action['fields'], 'default', 'name' );
		return Engine::run_action(
			$type,
			$config + array( 'connection_id' => $this->connect( $action['service'] ) ) + $defaults,
			array(
				'email'      => self::EMAIL,
				'first_name' => 'Ada',
				'last_name'  => 'Lovelace',
				'name'       => 'Ada Lovelace',
			)
		);
	}

	/**
	 * Fail with the message of an error, if there is one.
	 *
	 * @param mixed $result Result.
	 */
	private function assert_works( $result ) {
		$this->assertSame( '', is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Save a flow that starts with a trigger and is on.
	 *
	 * @param string $trigger Trigger ID.
	 * @return array
	 */
	private function flow( $trigger ) {
		wp_set_current_user( 1 );
		$flow = Flow_Store::save(
			array(
				'name'     => 'Test',
				'enabled'  => true,
				'triggers' => array( $trigger ),
				'steps'    => array(
					array(
						'type'   => 'create_draft',
						'config' => array(
							'title'   => '{{email}}',
							'content' => '{{list_name}}',
						),
					),
				),
			)
		);
		$this->assertIsArray( $flow );
		$this->assertTrue( $flow['enabled'] );
		return $flow;
	}

	/**
	 * Requests as "METHOD path".
	 *
	 * @return string[]
	 */
	private function sent() {
		return array_map( static fn( $request ) => $request[0] . ' ' . preg_replace( '~^https://[^/]+/(3\.0|api/3|api/v3\.3)~', '', $request[1] ), $this->requests );
	}

	/**
	 * A key names its data center, and a person who left must not be subscribed again.
	 */
	public function test_mailchimp_adds_without_resubscribing() {
		$this->answers = array(
			'PUT /members/' => array( 200, array( 'status' => 'pending' ) ),
			'POST /tags'    => array( 204, null ),
		);
		$result        = $this->run_action(
			'mailchimp_subscribe',
			array(
				'list_id' => 'a1',
				'tags'    => 'VIP, , Shop',
				'confirm' => 'yes',
			)
		);
		$this->assert_works( $result );
		$hash = md5( 'ada@example.com' );
		$this->assertSame( "https://us21.api.mailchimp.com/3.0/lists/a1/members/$hash?skip_merge_validation=true", $this->requests[0][1] );
		$this->assertSame(
			array(
				'email_address' => self::EMAIL,
				'status_if_new' => 'pending',
				'merge_fields'  => array(
					'FNAME' => 'Ada',
					'LNAME' => 'Lovelace',
				),
			),
			$this->requests[0][2]
		);
		$this->assertSame( array( 'VIP', 'Shop' ), array_column( $this->requests[1][2]['tags'], 'name' ) );
	}

	/**
	 * The data center becomes part of the host, so a key must not be able to choose another one.
	 */
	public function test_mailchimp_key_cannot_change_the_host() {
		$result = ( new Mailchimp() )->test( array( 'api_key' => 'abc-evil.example/us1' ) );
		$this->assertSame( 'invalid_key', $result->get_error_code() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Groups are chosen by name.
	 */
	public function test_mailchimp_finds_a_group() {
		$this->answers = array(
			'GET /interests?'          => array(
				200,
				array(
					'interests' => array(
						array(
							'id'   => 'g1',
							'name' => 'News',
						),
					),
				),
			),
			'GET /interest-categories' => array( 200, array( 'categories' => array( array( 'id' => 'c1' ) ) ) ),
			'PATCH /members/'          => array( 200, array() ),
		);
		$config        = array(
			'list_id' => 'a1',
			'change'  => 'remove',
		);
		$this->assert_works( $this->run_action( 'mailchimp_update_group', $config + array( 'group' => 'news' ) ) );
		$this->assertSame( array( 'interests' => array( 'g1' => false ) ), end( $this->requests )[2] );
		$this->assertSame( 'unknown_group', $this->run_action( 'mailchimp_update_group', $config + array( 'group' => 'Other' ) )->get_error_code() );
	}

	/**
	 * Someone who is not in the audience has a status too, so a flow can go on.
	 */
	public function test_mailchimp_looks_up_a_stranger() {
		$this->answers = array( 'GET /members/' => array( 404, array( 'detail' => 'Not found.' ) ) );
		$step          = array(
			'type'   => 'mailchimp_check_contact',
			'config' => array(
				'connection_id' => $this->connect( 'mailchimp' ),
				'list_id'       => 'a1',
				'email'         => self::EMAIL,
			),
		);
		$this->assertSame( array( 'mailchimp_status' => 'none' ), Engine::run_step( $step, array(), 1 ) );
	}

	/**
	 * Unsubscribing someone who was never there is done already, and other changes need a contact.
	 *
	 * @dataProvider provide_strangers
	 *
	 * @param string $action   Action ID.
	 * @param array  $config   Config.
	 * @param array  $answers  Answers.
	 * @param string $expected Error code, or empty.
	 */
	#[DataProvider( 'provide_strangers' )]
	public function test_people_the_service_does_not_know( $action, $config, $answers, $expected ) {
		$this->answers = $answers;
		$result        = $this->run_action( $action, $config + array( 'list_id' => '7' ) );
		$this->assertSame( $expected, is_wp_error( $result ) ? $result->get_error_code() : '' );
	}

	/**
	 * Actions for people a service does not know.
	 *
	 * @return array
	 */
	public static function provide_strangers() {
		$mailchimp = array(
			'PATCH /members/' => array( 404, array() ),
			'POST /tags'      => array( 404, array() ),
		);
		$active    = array( 'GET contacts?email=' => array( 200, array( 'contacts' => array() ) ) );
		$monitor   = array(
			'POST /unsubscribe.json' => array( 400, array( 'Code' => 203 ) ),
			'GET /subscribers/'      => array( 400, array( 'Code' => 203 ) ),
		);
		$field     = array(
			'field' => 'Size',
			'value' => 'L',
		);
		return array(
			'Mailchimp unsubscribe'        => array( 'mailchimp_unsubscribe', array(), $mailchimp, '' ),
			'Mailchimp tag'                => array( 'mailchimp_update_tags', array( 'add' => 'VIP' ), $mailchimp, 'not_a_contact' ),
			'Mailchimp field'              => array( 'mailchimp_update_field', $field, $mailchimp, 'not_a_contact' ),
			'ActiveCampaign unsubscribe'   => array( 'activecampaign_unsubscribe', array(), $active, '' ),
			'ActiveCampaign tag'           => array( 'activecampaign_update_tags', array( 'add' => 'VIP' ), $active, 'not_a_contact' ),
			'Campaign Monitor unsubscribe' => array( 'campaign_monitor_unsubscribe', array(), $monitor, '' ),
			'Mesh note'                    => array( 'mesh_add_note', array( 'note' => 'Hi' ), array( 'GET /lookup' => array( 200, array( 'contacts' => array() ) ) ), 'not_a_contact' ),
			'Campaign Monitor field'       => array( 'campaign_monitor_update_field', $field, $monitor, 'not_a_contact' ),
		);
	}

	/**
	 * A contact is saved, listed unless they left the list, and tagged with tags that may not exist yet.
	 *
	 * @dataProvider provide_list_statuses
	 *
	 * @param array[] $lists     Lists the contact is on.
	 * @param bool    $is_listed Whether they are added to the list.
	 */
	#[DataProvider( 'provide_list_statuses' )]
	public function test_activecampaign_adds_a_contact( $lists, $is_listed ) {
		$this->answers = array(
			'POST contact/sync' => array( 200, array( 'contact' => array( 'id' => '5' ) ) ),
			'GET /contactLists' => array( 200, array( 'contactLists' => $lists ) ),
			'POST contactLists' => array( 200, array() ),
			// A search also finds longer names.
			'GET tags?'         => array(
				200,
				array(
					'tags' => array(
						array(
							'id'  => '1',
							'tag' => 'VIP customer',
						),
					),
				),
			),
			'POST contactTags'  => array( 201, array() ),
			'POST tags'         => array( 201, array( 'tag' => array( 'id' => '9' ) ) ),
		);
		$this->assert_works(
			$this->run_action(
				'activecampaign_add_contact',
				array(
					'list_id' => '3',
					'tags'    => 'VIP',
				)
			)
		);
		$this->assertStringStartsWith( 'https://shop.api-us1.com/api/3/contact/sync', $this->requests[0][1] );
		$this->assertSame( 'key', $this->requests[0][3]['Api-Token'] );
		$this->assertSame(
			array(
				'email'     => self::EMAIL,
				'firstName' => 'Ada',
				'lastName'  => 'Lovelace',
			),
			$this->requests[0][2]['contact']
		);
		$this->assertSame( $is_listed, in_array( 'POST /contactLists', $this->sent(), true ) );
		$this->assertSame(
			array(
				'contact' => '5',
				'tag'     => '9',
			),
			end( $this->requests )[2]['contactTag']
		);
	}

	/**
	 * Lists of a contact, and whether the action adds them to list 3.
	 *
	 * @return array
	 */
	public static function provide_list_statuses() {
		return array(
			'new'          => array( array(), true ),
			'unsubscribed' => array(
				array(
					array(
						'list'   => '3',
						'status' => '2',
					),
				),
				false,
			),
		);
	}

	/**
	 * Only the link between the contact and the tag goes away.
	 */
	public function test_activecampaign_removes_a_tag() {
		$this->answers = array(
			'GET contacts?email=' => array( 200, array( 'contacts' => array( array( 'id' => '5' ) ) ) ),
			'GET /contactTags'    => array(
				200,
				array(
					'contactTags' => array(
						array(
							'id'  => '77',
							'tag' => '9',
						),
					),
				),
			),
			'GET tags?'           => array(
				200,
				array(
					'tags' => array(
						array(
							'id'  => '9',
							'tag' => 'vip',
						),
					),
				),
			),
			'DELETE contactTags/' => array( 200, array() ),
		);
		$this->assert_works( $this->run_action( 'activecampaign_update_tags', array( 'remove' => 'VIP' ) ) );
		$this->assertContains( 'DELETE /contactTags/77', $this->sent() );
	}

	/**
	 * Updating one field must not clear the name.
	 */
	public function test_campaign_monitor_keeps_the_name() {
		$this->answers = array(
			'GET /subscribers/' => array( 200, array( 'Name' => 'Ada L.' ) ),
			'PUT /subscribers/' => array( 200, '' ),
		);
		$config        = array(
			'list_id' => 'l1',
			'field'   => '[Size]',
			'value'   => 'L',
		);
		$this->assert_works( $this->run_action( 'campaign_monitor_update_field', $config ) );
		$body = end( $this->requests )[2];
		$this->assertSame( 'Ada L.', $body['Name'] );
		$this->assertSame( 'Size', $body['CustomFields'][0]['Key'] );
	}

	/**
	 * Someone new is created, and someone known is not, before the group and note.
	 *
	 * @dataProvider provide_mesh_contacts
	 *
	 * @param array    $found    Contacts with the address.
	 * @param string[] $expected Requests after the lookup.
	 */
	#[DataProvider( 'provide_mesh_contacts' )]
	public function test_mesh_adds_a_person_once( $found, $expected ) {
		$this->answers = array(
			'GET /lookup'    => array( 200, array( 'contacts' => $found ) ),
			'POST /contacts' => array( 201, array( 'contactId' => 'new' ) ),
			'PATCH /groups/' => array( 200, array() ),
		);
		$config        = array(
			'list_id' => 'g1',
			'note'    => 'Hello',
		);
		$this->assert_works( $this->run_action( 'mesh_add_contact', $config ) );
		$paths = array_map( static fn( $request ) => $request[0] . ' ' . wp_parse_url( $request[1], PHP_URL_PATH ), $this->requests );
		$this->assertSame( array_merge( array( 'GET /api/v1/contacts/lookup' ), $expected ), $paths );
		$this->assertStringEndsWith( '?email=Ada%40example.com', $this->requests[0][1] );
	}

	/**
	 * What a lookup finds, and what follows.
	 *
	 * @return array
	 */
	public static function provide_mesh_contacts() {
		return array(
			'known' => array( array( array( 'contactId' => 'c7' ) ), array( 'PATCH /api/v1/groups/g1', 'POST /api/v1/contacts/c7/notes' ) ),
			'new'   => array( array(), array( 'POST /api/v1/contacts', 'PATCH /api/v1/groups/g1', 'POST /api/v1/contacts/new/notes' ) ),
		);
	}

	/**
	 * Old and new keys need different schemes, and a key that can only read would fail in every action.
	 *
	 * @dataProvider provide_mesh_keys
	 *
	 * @param string     $key    API key.
	 * @param array|null $scopes What Mesh says the key may do.
	 * @param string     $header Expected header.
	 * @param bool       $works  Whether the test passes.
	 */
	#[DataProvider( 'provide_mesh_keys' )]
	public function test_mesh_keys( $key, $scopes, $header, $works ) {
		$this->answers = array( 'GET /me' => array( 200, array( 'scopes' => $scopes ) ) );
		$result        = Integrations::get( 'mesh' )->test( array( 'api_key' => $key ) );
		$this->assertSame( $works, true === $result );
		$this->assertSame( $header, $this->requests[0][3]['Authorization'] );
	}

	/**
	 * Keys.
	 *
	 * @return array
	 */
	public static function provide_mesh_keys() {
		return array(
			'old'        => array( 'old', null, 'ApiKey old', true ),
			'read/write' => array( 'mesh_sk_1', array( 'contacts:read', 'contacts:write' ), 'Bearer mesh_sk_1', true ),
			'read-only'  => array( 'mesh_sk_1', array( 'contacts:read' ), 'Bearer mesh_sk_1', false ),
		);
	}

	/**
	 * Triggers are listed before a service is connected, and the chat then offers to connect it.
	 */
	public function test_triggers_need_a_connection() {
		$this->assertFalse( Catalog::triggers()['mailchimp_subscribed']['available'] );
		$todo = Setup_Guide::steps(
			array(
				'triggers' => array( 'mailchimp_subscribed' ),
				'steps'    => array( array( 'type' => 'create_draft' ) ),
			)
		);
		$this->assertSame( array( 'connect', 'mailchimp', '' ), array( $todo[0]['kind'], $todo[0]['service'], $todo[0]['step_id'] ) );

		$this->connect( 'mailchimp' );
		$this->assertTrue( Catalog::triggers()['mailchimp_subscribed']['available'] );
		$this->assertFalse( Catalog::triggers()['campaign_monitor_subscribed']['available'] );
	}

	/**
	 * Webhooks exist only while a flow needs them, once per list, and never report what flows change.
	 */
	public function test_webhooks_follow_the_flows() {
		$id            = (int) $this->connect( 'mailchimp' );
		$this->answers = array(
			'GET /lists?'      => array(
				200,
				array(
					'lists' => array(
						array(
							'id'   => 'a1',
							'name' => 'News',
						),
						array(
							'id'   => 'a2',
							'name' => 'Shop',
						),
					),
				),
			),
			'POST /webhooks'   => array( 200, array( 'id' => 'w1' ) ),
			'DELETE /webhooks' => array( 204, null ),
		);
		Service_Events::sync();
		$this->assertSame( array(), $this->requests );

		$flow = $this->flow( 'mailchimp_subscribed' );
		Service_Events::sync();
		Service_Events::sync();
		$this->assertCount( 1, preg_grep( '~^POST /lists/a1/webhooks~', $this->sent() ) );
		$this->assertCount( 1, preg_grep( '~^POST /lists/a2/webhooks~', $this->sent() ) );
		$this->assertFalse( $this->requests[1][2]['sources']['api'] );

		Flow_Store::delete( $flow['id'] );
		$this->requests = array();
		Service_Events::sync();
		$this->assertSame( array( 'DELETE /lists/a1/webhooks/w1', 'DELETE /lists/a2/webhooks/w1' ), $this->sent() );
		$this->assertSame( '', Service_Events::problem( $id ) );
	}

	/**
	 * A service that refuses the webhook, for example of a private site, must not fail in silence.
	 */
	public function test_a_refused_webhook_is_a_problem() {
		$id            = (int) $this->connect( 'mailchimp' );
		$flow          = $this->flow( 'mailchimp_subscribed' );
		$this->answers = array(
			'GET /lists?'    => array(
				200,
				array(
					'lists' => array(
						array(
							'id'   => 'a1',
							'name' => 'News',
						),
					),
				),
			),
			'POST /webhooks' => array( 400, array( 'detail' => 'We could not reach that URL.' ) ),
		);
		Service_Events::sync();
		$this->assertSame( 'We could not reach that URL.', Service_Events::problem( $id ) );
		Flow_Store::delete( $flow['id'] );
	}

	/**
	 * Disconnecting removes the webhooks while the keys are still there.
	 */
	public function test_disconnecting_removes_webhooks() {
		$id            = (int) $this->connect( 'activecampaign' );
		$flow          = $this->flow( 'activecampaign_tag_added' );
		$this->answers = array(
			'GET lists?'       => array( 200, array( 'lists' => array() ) ),
			'POST webhooks'    => array( 201, array( 'webhook' => array( 'id' => '4' ) ) ),
			'DELETE webhooks/' => array( 200, array() ),
		);
		Service_Events::sync();
		$this->requests = array();
		Connection_Store::delete( $id );
		$this->assertSame( array( 'DELETE /webhooks/4' ), $this->sent() );
		$this->assertSame( array(), get_option( Service_Events::OPTION ) );
		Flow_Store::delete( $flow['id'] );
	}

	/**
	 * Send an event to a connection's address.
	 *
	 * @param int    $id     Connection ID.
	 * @param array  $data   Data.
	 * @param string $method HTTP method.
	 * @return mixed
	 */
	private function receive( $id, $data, $method = 'POST' ) {
		$request = new \WP_REST_Request( $method );
		$request->set_param( 'token', get_option( Service_Events::OPTION )[ $id ]['token'] ?? str_repeat( '0', 64 ) );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
		return Service_Events::receive( $request );
	}

	/**
	 * Every service's own format gives the same values.
	 *
	 * @dataProvider provide_events
	 *
	 * @param string $trigger  Trigger ID.
	 * @param array  $data     What the service sends.
	 * @param array  $expected Some of the values.
	 */
	#[DataProvider( 'provide_events' )]
	public function test_events_start_flows( $trigger, $data, $expected ) {
		$id   = (int) $this->connect( Catalog::triggers()[ $trigger ]['service'] );
		$flow = $this->flow( $trigger );
		$this->receive( $id, $data, 'GET' );
		$this->assertCount( 0, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );

		$this->assert_works( $this->receive( $id, $data ) );
		$runs = Run_Store::query( array( 'post_parent' => $flow['id'] ) );
		$this->assertCount( 1, $runs );
		$this->assertEquals( $expected, array_intersect_key( $runs[0]['data']['payload'], $expected ) );
		Flow_Store::delete( $flow['id'] );
	}

	/**
	 * Events in the format of each service.
	 *
	 * @return array
	 */
	public static function provide_events() {
		$contact = array(
			'email'      => self::EMAIL,
			'first_name' => 'Ada',
			'last_name'  => 'Lovelace',
			'tags'       => 'VIP, Shop',
		);
		return array(
			'Mailchimp'                   => array(
				'mailchimp_unsubscribed',
				array(
					'type' => 'unsubscribe',
					'data' => array(
						'list_id' => 'a1',
						'email'   => self::EMAIL,
						'merges'  => array(
							'FNAME' => 'Ada',
							'LNAME' => 'Lovelace',
						),
					),
				),
				array(
					'email'   => self::EMAIL,
					'list_id' => 'a1',
					'name'    => 'Ada Lovelace',
				),
			),
			'ActiveCampaign tag'          => array(
				'activecampaign_tag_added',
				array(
					'type'    => 'contact_tag_added',
					'tag'     => 'VIP',
					'contact' => $contact,
				),
				array(
					'email' => self::EMAIL,
					'tag'   => 'VIP',
					'name'  => 'Ada Lovelace',
				),
			),
			'Campaign Monitor in a batch' => array(
				'campaign_monitor_unsubscribed',
				array(
					'ListID' => 'l1',
					'Events' => array(
						array(
							'Type'         => 'Deactivate',
							'State'        => 'Bounced',
							'EmailAddress' => 'gone@example.com',
						),
						array(
							'Type'         => 'Deactivate',
							'State'        => 'Unsubscribed',
							'EmailAddress' => self::EMAIL,
							'Name'         => 'Ada Lovelace',
						),
					),
				),
				array(
					'email'   => self::EMAIL,
					'list_id' => 'l1',
					'name'    => 'Ada Lovelace',
				),
			),
		);
	}

	/**
	 * The secret in the address is the only thing that lets a request in.
	 */
	public function test_unknown_address_is_refused() {
		$this->connect( 'mailchimp' );
		$this->assertSame( 'not_found', $this->receive( 0, array( 'type' => 'subscribe' ) )->get_error_code() );
	}

	/**
	 * Campaign Monitor reports what a flow did, which could start the flow again.
	 */
	public function test_campaign_monitor_skips_own_changes() {
		$this->answers = array( 'POST /subscribers/' => array( 201, self::EMAIL ) );
		$this->assert_works( $this->run_action( 'campaign_monitor_subscribe', array( 'list_id' => 'l1' ) ) );
		$event = static fn( $email ) => array(
			'ListID' => 'l1',
			'Events' => array(
				array(
					'Type'         => 'Subscribe',
					'EmailAddress' => $email,
				),
			),
		);
		$this->assertSame( array(), ( new Campaign_Monitor() )->read_events( $event( self::EMAIL ) ) );
		$this->assertCount( 1, ( new Campaign_Monitor() )->read_events( $event( 'other@example.com' ) ) );
	}
}
