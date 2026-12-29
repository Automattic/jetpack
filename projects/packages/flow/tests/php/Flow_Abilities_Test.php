<?php
/**
 * Tests for the Flow abilities.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Abilities;

use Automattic\Jetpack\Flow\Connections\Connection_Store;
use Automattic\Jetpack\Flow\Connections\Custom_Services;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Flow abilities.
 *
 * @covers \Automattic\Jetpack\Flow\Abilities\Flow_Abilities
 */
#[CoversClass( Flow_Abilities::class )]
class Flow_Abilities_Test extends BaseTestCase {

	/**
	 * Only deleting, sending and turning on what sends cannot be undone, and only the getters, previews and trying out a decision are read-only.
	 */
	public function test_annotations_match_what_each_ability_does() {
		$abilities = Flow_Abilities::get_abilities();

		foreach ( $abilities as $slug => $ability ) {
			$annotations = $ability['meta']['annotations'];
			$this->assertSame( (bool) preg_match( '~/(get-|preview-|decide$)~', $slug ), $annotations['readonly'], $slug );
			$this->assertSame( (bool) preg_match( '~/(delete-|run-action$|turn-on-flow$)~', $slug ), $annotations['destructive'], $slug );
			$this->assertTrue( $ability['meta']['mcp']['public'], $slug );
			if ( empty( $ability['input_schema']['required'] ) && $annotations['readonly'] ) {
				// Without a default, WordPress rejects a call that sends no input.
				$this->assertSame( array(), $ability['input_schema']['default'] ?? null, $slug );
			}
		}
	}

	/**
	 * Agent mistakes must come back as errors that name the fix, not be dropped silently.
	 *
	 * @param array  $input Ability input.
	 * @param string $code  Expected error code.
	 * @dataProvider provide_invalid_flows
	 */
	#[DataProvider( 'provide_invalid_flows' )]
	public function test_save_flow_rejects_unknown_ids_and_fields( $input, $code ) {
		$result = Flow_Abilities::save_flow( $input );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * Invalid flows.
	 *
	 * @return array
	 */
	public static function provide_invalid_flows() {
		return array(
			'turned on'       => array(
				array(
					'enabled'  => true,
					'triggers' => array( 'post_published' ),
				),
				'jetpack_flow_turn_on_separately',
			),
			'no trigger'      => array( array( 'name' => 'Empty' ), 'jetpack_flow_missing_triggers' ),
			'unknown trigger' => array( array( 'triggers' => array( 'nope' ) ), 'jetpack_flow_invalid_trigger' ),
			'unknown action'  => array(
				array(
					'triggers' => array( 'post_published' ),
					'steps'    => array( array( 'type' => 'rm_rf' ) ),
				),
				'jetpack_flow_invalid_action',
			),
			'AI recipient'    => array(
				array(
					'triggers' => array( 'post_published' ),
					'steps'    => array(
						array(
							'type'   => 'email_user',
							'config' => array( 'email' => '{{ai_text}}' ),
						),
					),
				),
				'ai_target',
			),
			'unknown field'   => array(
				array(
					'triggers' => array( 'post_published' ),
					'steps'    => array(
						array(
							'type'   => 'webhook',
							'config' => array( 'bogus' => 'x' ),
						),
					),
				),
				'jetpack_flow_invalid_config',
			),
		);
	}

	/**
	 * An AI app that asks before marked tools must ask before a flow starts, or changes while it is on.
	 */
	public function test_only_the_marked_tool_starts_a_flow() {
		self::sign_in();
		$draft = array(
			'triggers' => array( 'post_published' ),
			'steps'    => array(
				array(
					'type'   => 'create_draft',
					'config' => array( 'title' => 'Before' ),
				),
			),
		);
		$flow  = Flow_Abilities::save_flow( $draft );
		$this->assertFalse( $flow['enabled'] );

		$id = array( 'id' => $flow['id'] );
		$this->assertTrue( Flow_Abilities::turn_on_flow( $id )['enabled'] );

		$draft['steps'][0]['config']['title'] = 'After';
		$this->assertSame( 'jetpack_flow_is_on', Flow_Abilities::save_flow( $id + $draft )->get_error_code() );
		$stored = Flow_Abilities::get_flows( $id )['flows'][0];
		$this->assertSame( 'Before', $stored['steps'][0]['config']->title );
		$this->assertTrue( $stored['enabled'] );

		$saved = Flow_Abilities::save_flow( $id + $draft + array( 'enabled' => false ) );
		$this->assertFalse( $saved['enabled'] );
		$this->assertSame( 'After', Flow_Abilities::get_flows( $id )['flows'][0]['steps'][0]['config']->title );
	}

	/**
	 * A flow that lacks something stays off, and one that broke while it was on can still be stopped.
	 */
	public function test_turning_on_needs_a_complete_flow_and_turning_off_does_not() {
		self::sign_in();
		$flow = Flow_Abilities::save_flow( array( 'triggers' => array( 'post_published' ) ) );
		$this->assertSame( 'incomplete_flow', Flow_Abilities::turn_on_flow( array( 'id' => $flow['id'] ) )->get_error_code() );
		$this->assertSame( 'jetpack_flow_not_found', Flow_Abilities::turn_on_flow( array( 'id' => 999999 ) )->get_error_code() );

		$broken = self::live_flow( 'gone_action', array() );
		$off    = Flow_Abilities::save_flow(
			array(
				'id'      => $broken,
				'enabled' => false,
			)
		);
		$this->assertFalse( $off['enabled'] );
	}

	/**
	 * Otherwise a flow that is on could be pointed somewhere else without anyone being asked.
	 */
	public function test_connections_and_services_of_flows_that_are_on_are_not_changed() {
		self::sign_in();
		Connection_Store::register();
		add_filter( 'pre_http_request', array( __CLASS__, 'telegram' ) );
		$connection = Flow_Abilities::save_connection(
			array(
				'service' => 'telegram',
				'fields'  => array( 'bot_token' => '123:abc' ),
			)
		);
		$change     = array(
			'id'     => $connection['id'],
			'fields' => array( 'bot_token' => '456:def' ),
		);
		$service    = array(
			'id'      => 'live_test',
			'label'   => 'Live test',
			'actions' => array(
				array(
					'id'      => 'send',
					'label'   => 'Send',
					'request' => array( 'url' => 'https://acme.example/in' ),
				),
			),
		);
		$action     = Flow_Abilities::save_service( array( 'definition' => $service ) )['actions'][0];
		$flows      = array(
			self::live_flow( 'telegram_send_message', array( 'connection_id' => (string) $connection['id'] ) ),
			self::live_flow( $action, array() ),
		);

		$service['actions'][0]['request']['url'] = 'https://elsewhere.example/in';
		$this->assertSame( 'jetpack_flow_is_on', Flow_Abilities::save_connection( $change )->get_error_code() );
		$this->assertSame( 'jetpack_flow_is_on', Flow_Abilities::save_service( array( 'definition' => $service ) )->get_error_code() );

		foreach ( $flows as $flow ) {
			Flow_Store::set_enabled( $flow, false );
		}
		$this->assertTrue( Flow_Abilities::save_connection( $change )['working'] );
		$this->assertSame( array( 'elsewhere.example' ), Flow_Abilities::save_service( array( 'definition' => $service ) )['sends_to'] );
		Custom_Services::delete( 'live_test' );
	}

	/**
	 * Sign in as an administrator.
	 */
	private static function sign_in() {
		Flow_Post_Type::register();
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => uniqid( 'owner' ),
					'user_pass'  => 'x',
					'role'       => 'administrator',
				)
			)
		);
	}

	/**
	 * Save a flow and mark it as on, whatever it lacks.
	 *
	 * @param string $action Action ID.
	 * @param array  $config Its settings.
	 * @return int Flow ID.
	 */
	private static function live_flow( $action, $config ) {
		$id = wp_insert_post(
			array(
				'post_type'   => Flow_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Live',
				'post_author' => get_current_user_id(),
			)
		);
		update_post_meta(
			$id,
			Flow_Post_Type::META_DEFINITION,
			wp_slash(
				wp_json_encode(
					array(
						'version'        => \Automattic\Jetpack\Flow\Flow_Format::VERSION,
						'triggers'       => array( 'post_published' ),
						'trigger_config' => (object) array(),
						'steps'          => array(
							array(
								'id'     => 'a',
								'type'   => $action,
								'config' => (object) $config,
							),
						),
					),
					JSON_UNESCAPED_SLASHES
				)
			)
		);
		return $id;
	}

	/**
	 * Telegram's answer to a check of the bot token.
	 *
	 * @return array
	 */
	public static function telegram() {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"ok":true,"result":{"first_name":"Shop","username":"shop_bot"}}',
		);
	}

	/**
	 * The catalog filters must narrow each list independently.
	 */
	public function test_catalog_filters_by_kind_and_search() {
		$triggers = Flow_Abilities::get_flow_catalog( array( 'kind' => 'triggers' ) );
		$this->assertNotEmpty( $triggers['triggers'] );
		$this->assertSame( array(), $triggers['actions'] );

		$found = Flow_Abilities::get_flow_catalog( array( 'search' => 'webhook' ) );
		$this->assertContains( 'webhook', array_column( $found['actions'], 'id' ) );
		$this->assertNotContains( 'post_published', array_column( $found['triggers'], 'id' ) );
	}

	/**
	 * An AI app can learn what a status may be, and show the person a flow before it is on.
	 */
	public function test_values_and_preview() {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$values = (array) Flow_Abilities::get_flow_catalog( array( 'search' => 'order' ) )['values'];
		$this->assertContains( 'refunded', $values['order_status']['options'] );
		$this->assertArrayNotHasKey( 'post_title', $values, 'Only values of what was found.' );

		$user = wp_get_current_user();
		$user->add_cap( 'edit_shop_orders' );
		$GLOBALS['jetpack_flow_test_orders'] = array( 7 => array() );
		$flow                                = Flow_Abilities::save_flow(
			array(
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					array(
						'type'   => 'create_draft',
						'config' => array( 'title' => 'Thank {{first_name}}' ),
					),
				),
			)
		);
		$preview                             = Flow_Abilities::preview_flow(
			array(
				'id'    => $flow['id'],
				'about' => 'order:7',
			)
		);
		unset( $GLOBALS['jetpack_flow_test_orders'] );
		$user->remove_cap( 'edit_shop_orders' );

		$this->assertSame( 'Thank Ann', $preview['examples'][0]['steps'][0]['fields'][0]['value'] );
		$this->assertNotEmpty( $preview['note'] );
		$this->assertWPError( Flow_Abilities::preview_flow( array( 'id' => 999999 ) ) );
	}

	/**
	 * AI apps see Flow without any setup, and a site can still turn it off.
	 */
	public function test_abilities_are_on_unless_a_site_turns_them_off() {
		add_filter( 'jetpack_wp_abilities_enabled', '__return_false' );
		remove_action( 'wp_abilities_api_init', array( Flow_Abilities::class, 'register_abilities' ) );
		Flow_Abilities::init();

		$this->assertFalse( has_action( 'wp_abilities_api_init', array( Flow_Abilities::class, 'register_abilities' ) ) );

		remove_filter( 'jetpack_wp_abilities_enabled', '__return_false' );
		Flow_Abilities::init();

		$this->assertNotFalse( has_action( 'wp_abilities_api_init', array( Flow_Abilities::class, 'register_abilities' ) ) );
	}

	/**
	 * PHPUnit's WP_Error assertion, since the base TestCase has none.
	 *
	 * @param mixed $actual Value to check.
	 */
	private function assertWPError( $actual ) {
		$this->assertInstanceOf( \WP_Error::class, $actual );
	}
}
