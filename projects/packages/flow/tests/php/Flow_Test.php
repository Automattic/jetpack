<?php
/**
 * Tests for flow storage and the token renderer.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Flow storage and token rendering.
 *
 * @covers \Automattic\Jetpack\Flow\Flow_Store
 * @covers \Automattic\Jetpack\Flow\Engine
 * @covers \Automattic\Jetpack\Flow\Flow
 */
#[CoversClass( Engine::class )]
#[CoversClass( Flow::class )]
#[CoversClass( Flow_Store::class )]
class Flow_Test extends BaseTestCase {

	/**
	 * AI output is untrusted, so unknown triggers and actions must never be stored.
	 */
	public function test_sanitize_drops_unknown_triggers_and_actions() {
		$this->assertNull( Flow_Store::sanitize_one( array( 'triggers' => array( 'does_not_exist' ) ) ) );

		$flow = Flow_Store::sanitize_one(
			array(
				'name'     => 'Valid',
				'triggers' => array( 'post_published', 'page_published' ),
				'steps'    => array(
					array( 'type' => 'rm_rf' ),
					array(
						'type'   => 'webhook',
						'config' => array(
							'url'   => 'https://example.com/hook',
							'extra' => 'dropped',
						),
					),
				),
			)
		);

		$this->assertCount( 1, $flow['steps'] );
		$this->assertSame( 'webhook', $flow['steps'][0]['type'] );
		$this->assertArrayNotHasKey( 'extra', $flow['steps'][0]['config'] );
	}

	/**
	 * Unknown tokens must render empty rather than leaking the placeholder.
	 */
	public function test_render_replaces_known_tokens_and_blanks_unknown() {
		$this->assertSame(
			'Hi Ann, ',
			Engine::render( 'Hi {{ name }}, {{missing}}', array( 'name' => 'Ann' ) )
		);
	}

	/**
	 * A fallback is only for empty values, and may have an apostrophe. Saving keeps it, without any HTML in it.
	 */
	public function test_fallback_replaces_empty_values() {
		$flow = Flow_Store::sanitize_one(
			array(
				'triggers' => array( 'user_registered' ),
				'steps'    => array(
					array(
						'type'   => 'email_user',
						'config' => array( 'message' => "{{none | fallback: 'you're <b>in</b>'}} {{blank|fallback:'b'}} {{zero | fallback: 'c'}} {{name | fallback: 'd'}}" ),
					),
				),
			)
		);
		$this->assertSame(
			"you're in b 0 Ann",
			Engine::render(
				$flow['steps'][0]['config']['message'],
				array(
					'blank' => ' ',
					'zero'  => 0,
					'name'  => 'Ann',
				)
			)
		);
	}

	/**
	 * Deleting the plugin only stops its tasks, unless the settings say to delete everything. Then no keys or visitors' data are left, and nothing else is touched.
	 */
	public function test_uninstall_deletes_everything_only_when_chosen() {
		global $wpdb;
		wp_set_current_user( 1 );
		Flow_Post_Type::register();
		Run_Store::register();
		Connections\Connection_Store::register();

		add_filter( 'pre_http_request', array( __CLASS__, 'telegram' ) );
		Connections\Connection_Store::create( 'telegram', array( 'bot_token' => '123:abc' ) );
		remove_filter( 'pre_http_request', array( __CLASS__, 'telegram' ) );
		$flow = Flow_Store::save(
			array(
				'name'     => 'Daily',
				'enabled'  => true,
				'triggers' => array( 'schedule_daily' ),
				'steps'    => array(
					array(
						'type'   => 'create_draft',
						'config' => array( 'title' => 'x' ),
					),
				),
			)
		);
		Runner::queue( $flow, 'schedule_daily', array( 'email' => 'ann@example.com' ) );
		update_post_meta( 999999, Flow_Post_Type::META_COLLECTED, array( 'x' => 1 ) ); // Its flow is gone.
		update_option( Triggers\Jetpack_Payments::OPTION, array( 'ann@example.com' ), false );
		set_transient( 'jetpack_flow_hooks_x', array( 'a' ), HOUR_IN_SECONDS );
		Scheduler::once( time() + 60, Triggers\Jetpack_Checks::HOOK );

		$post = wp_insert_post(
			array(
				'post_title' => 'Made by a flow',
				'meta_input' => array( 'kept' => '1' ),
			)
		);
		update_option( 'jetpack_flowers', 'kept' );
		set_transient( 'other', 'kept', HOUR_IN_SECONDS );
		as_schedule_single_action( time() + 60, 'other_task', array(), 'other-plugin' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$count = static fn() => array(
			(int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type LIKE 'jetpack_flow%'" ),
			(int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key LIKE '%jetpack_flow%'" ),
			(int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE '%jetpack_flow%' AND option_name <> 'jetpack_flowers'" ),
			count(
				as_get_scheduled_actions(
					array(
						'group'    => Scheduler::GROUP,
						'status'   => 'pending',
						'per_page' => -1,
					),
					'ids'
				)
			),
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		Settings::save( array( 'log_days' => 60 ) );
		$before = $count();
		foreach ( $before as $number ) {
			$this->assertGreaterThan( 0, $number );
		}

		Flow::uninstall();
		$this->assertSame( array( $before[0], $before[1], $before[2], 0 ), $count() );

		$this->assertSame(
			array(
				'log_days'            => 60,
				'delete_on_uninstall' => true,
			),
			Settings::save( array( 'delete_on_uninstall' => true ) )
		);
		Flow::uninstall();

		$this->assertSame( array( 0, 0, 0, 0 ), $count() );
		$this->assertNull( get_post( $flow['id'] ) );
		$this->assertSame( array(), get_option( Triggers\Jetpack_Payments::OPTION, array() ) );
		$this->assertSame( '1', get_post_meta( $post, 'kept', true ) );
		$this->assertSame( 'kept', get_option( 'jetpack_flowers' ) );
		$this->assertSame( 'kept', get_transient( 'other' ) );
		$this->assertNotFalse( as_next_scheduled_action( 'other_task' ) );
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
	 * A flow without a trigger is kept as a draft, and cannot be turned on.
	 */
	public function test_flow_without_trigger_stays_a_draft() {
		wp_set_current_user( 1 );
		$flow = Flow_Store::save(
			array(
				'enabled' => true,
				'steps'   => array(
					array(
						'type'   => 'create_draft',
						'config' => array( 'title' => 'Hi' ),
					),
				),
			)
		);
		$this->assertFalse( $flow['enabled'] );
		$this->assertSame( array( 'triggers' ), array_column( $flow['missing'], 'field' ) );
		$this->assertNotSame( '', $flow['name'] );
		$this->assertSame( '', $flow['problem'] );
		$this->assertSame( array( 'create_draft' ), array_column( Flow_Store::get( $flow['id'] )['steps'], 'type' ) );
		$this->assertInstanceOf( \WP_Error::class, Flow_Store::set_enabled( $flow['id'], true ) );
		Flow_Store::delete( $flow['id'] );
	}

	/**
	 * Changes to a flow that is on wait aside until they are saved, and it goes on as before.
	 */
	public function test_draft_does_not_change_a_flow_that_is_on() {
		wp_set_current_user( 1 );
		$input = array(
			'name'     => 'Live',
			'enabled'  => true,
			'triggers' => array( 'comment_posted' ),
			'steps'    => array(
				array(
					'type'   => 'create_draft',
					'config' => array( 'title' => 'Before' ),
				),
			),
		);
		$id    = Flow_Store::save( $input )['id'];

		$input['steps'][0]['config']['title'] = 'After';
		// An editor that does not know the flow is on must not turn it off either.
		$flow = Flow_Store::save_draft( array( 'enabled' => false ) + $input, $id );
		$this->assertTrue( $flow['enabled'] );
		$this->assertSame( 'Before', $flow['steps'][0]['config']['title'] );
		$this->assertSame( 'After', $flow['draft']['steps'][0]['config']['title'] );

		$flow = Flow_Store::save( $input, $id );
		$this->assertSame( 'After', $flow['steps'][0]['config']['title'] );
		$this->assertNull( $flow['draft'] );
		Flow_Store::delete( $id );
	}
}
