<?php
/**
 * Tests for running flows in the background.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Queueing, running, retrying and maintaining runs.
 *
 * @covers \Automattic\Jetpack\Flow\Runner
 * @covers \Automattic\Jetpack\Flow\Run_Store
 * @covers \Automattic\Jetpack\Flow\Engine
 */
#[CoversClass( Runner::class )]
#[CoversClass( Run_Store::class )]
#[CoversClass( Engine::class )]
class Runner_Test extends BaseTestCase {

	/**
	 * Administrator who saves the flows.
	 *
	 * @var int
	 */
	private $owner;

	/**
	 * What the `probe` action saw on each call.
	 *
	 * @var array[]
	 */
	private $calls = array();

	/**
	 * Results the `probe` action returns, in order; true once empty.
	 *
	 * @var array
	 */
	private $results = array();

	/**
	 * Register a probe action and start from an empty queue.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_flow() {
		Flow_Post_Type::register();
		Run_Store::register();
		foreach ( Run_Store::query() as $run ) {
			wp_delete_post( $run['id'], true );
		}
		foreach ( Flow_Store::all() as $flow ) {
			Flow_Store::delete( $flow['id'] );
		}
		wp_unschedule_hook( Runner::HOOK_RUN );

		$this->owner = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);

		add_filter(
			'jetpack_flow_actions',
			static function ( $actions ) {
				$actions['probe'] = array(
					'label'  => 'Probe',
					'fields' => array(),
				);
				return $actions;
			}
		);
		add_filter(
			'jetpack_flow_run_action_probe',
			function ( $result, $config, $payload ) {
				$this->calls[] = array(
					'user'    => get_current_user_id(),
					'payload' => $payload,
				);
				return array_shift( $this->results ) ?? true;
			},
			10,
			3
		);
	}

	/**
	 * Save an enabled flow as the owner, then act as a visitor.
	 *
	 * @param array  $steps   Steps.
	 * @param string $trigger Trigger ID.
	 * @return array
	 */
	private function flow( $steps, $trigger = 'schedule_daily' ) {
		wp_set_current_user( $this->owner );
		$flow = Flow_Store::save(
			array(
				'name'     => 'Test',
				'enabled'  => true,
				'triggers' => array( $trigger ),
				'steps'    => $steps,
			)
		);
		wp_set_current_user( 0 );
		return $flow;
	}

	/**
	 * The visitor's request must only queue; the work happens later, without anyone's permissions.
	 */
	public function test_fire_queues_and_cron_runs_as_no_user() {
		$this->flow( array( array( 'type' => 'probe' ) ) );

		Engine::fire( 'schedule_daily', array( 'name' => 'Ann \\ "x"' ) );

		$this->assertSame( array(), $this->calls );
		$run = Run_Store::query()[0];
		$this->assertSame( Run_Store::QUEUED, $run['status'] );
		$this->assertNotFalse( wp_next_scheduled( Runner::HOOK_RUN, array( $run['id'] ) ) );

		Runner::run( $run['id'] );
		Runner::run( $run['id'] );

		$this->assertCount( 1, $this->calls, 'A run must not execute twice.' );
		$this->assertSame( 0, $this->calls[0]['user'] );
		$this->assertSame( 'Ann \\ "x"', $this->calls[0]['payload']['name'] );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( Run_Store::SUCCEEDED, Run_Store::get( $run['id'] )['status'] );
	}

	/**
	 * Abilities check permissions, so they run as the owner, who must not be left signed in for the next step.
	 *
	 * @param array $annotations What the ability says about itself.
	 * @param array $users       Users the ability and the step after it ran as; null for the owner.
	 * @dataProvider provide_abilities
	 */
	#[DataProvider( 'provide_abilities' )]
	public function test_only_safe_abilities_run_as_owner( $annotations, $users ) {
		$name = 'test/' . strtolower( wp_generate_password( 8, false ) );
		\WP_Ability_Categories_Registry::get_instance()->register(
			str_replace( '/', '-', $name ),
			array(
				'label'       => 'Test',
				'description' => 'Test',
			)
		);
		\WP_Abilities_Registry::get_instance()->register(
			$name,
			array(
				'label'               => 'Test',
				'description'         => 'Test',
				'category'            => str_replace( '/', '-', $name ),
				'execute_callback'    => function () {
					$this->calls[] = array( 'user' => get_current_user_id() );
					return true;
				},
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
		$flow = $this->flow(
			array(
				array(
					'type'   => 'run_ability',
					'config' => array( 'ability' => $name ),
				),
				array( 'type' => 'probe' ),
			)
		);

		Runner::run( Runner::queue( $flow, 'schedule_daily', array() ) );

		$this->assertSame( array_map( fn( $user ) => $user ?? $this->owner, $users ), array_column( $this->calls, 'user' ) );
	}

	/**
	 * Abilities by what they say about themselves.
	 *
	 * @return array
	 */
	public static function provide_abilities() {
		return array(
			'not destructive' => array( array( 'destructive' => false ), array( null, 0 ) ),
			'destructive'     => array( array( 'destructive' => true ), array() ),
			'does not say'    => array( array(), array() ),
		);
	}

	/**
	 * Later steps often depend on earlier ones, so a failure must stop the run and be recorded.
	 */
	public function test_permanent_failure_stops_the_run_and_is_logged() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ), array( 'type' => 'probe' ) ) );
		$this->results = array( new \WP_Error( 'bad_config', 'Broken' ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );

		Runner::run( $run_id );

		$run = Run_Store::get( $run_id );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( Run_Store::FAILED, $run['status'] );
		$this->assertSame( 'Broken', $run['data']['log'][0]['message'] );
	}

	/**
	 * A retry must resume at the failed step, not repeat steps that already sent something.
	 */
	public function test_temporary_failure_resumes_at_the_failed_step() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ), array( 'type' => 'probe' ) ) );
		$this->results = array( true, new \WP_Error( 'http_error', 'Busy', array( 'remote_status' => 503 ) ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );
		wp_unschedule_hook( Runner::HOOK_RUN );

		Runner::run( $run_id );
		$this->assertSame( Run_Store::QUEUED, Run_Store::get( $run_id )['status'] );
		$this->assertGreaterThan( time() + 30, wp_next_scheduled( Runner::HOOK_RUN, array( $run_id ) ) );

		Runner::run( $run_id );
		$this->assertCount( 3, $this->calls );
		$this->assertSame( Run_Store::SUCCEEDED, Run_Store::get( $run_id )['status'] );
	}

	/**
	 * Retries must end.
	 */
	public function test_retries_are_limited() {
		$flow          = $this->flow( array( array( 'type' => 'probe' ) ) );
		$this->results = array_fill( 0, 10, new \WP_Error( 'http_request_failed', 'Timeout' ) );
		$run_id        = Runner::queue( $flow, 'schedule_daily', array() );

		for ( $i = 0; $i < 10; $i++ ) {
			Runner::run( $run_id );
		}

		$this->assertCount( 1 + count( Runner::RETRY_DELAYS ), $this->calls );
		$this->assertSame( Run_Store::FAILED, Run_Store::get( $run_id )['status'] );
	}

	/**
	 * Two flows that trigger each other must each run once.
	 */
	public function test_flows_cannot_loop() {
		$this->flow( array( array( 'type' => 'probe' ) ), 'schedule_daily' );
		$this->flow( array( array( 'type' => 'probe' ) ), 'inbound_event' );
		add_filter(
			'jetpack_flow_run_action_probe',
			static function ( $result ) {
				Engine::fire( 'schedule_daily' );
				Engine::fire( 'inbound_event' );
				return $result;
			},
			20
		);

		Engine::fire( 'schedule_daily' );
		for ( $i = 0; $i < 5; $i++ ) {
			foreach ( Run_Store::query( array( 'post_status' => Run_Store::QUEUED ) ) as $run ) {
				Runner::run( $run['id'] );
			}
		}

		$this->assertCount( 2, $this->calls );
		$this->assertCount( 2, Run_Store::query() );
	}

	/**
	 * A flow that calls this site must carry its chain, and must not leak it to other sites.
	 */
	public function test_chain_header_is_only_sent_to_this_site() {
		$flow = $this->flow( array( array( 'type' => 'probe' ) ) );
		$seen = array();
		add_filter(
			'jetpack_flow_run_action_probe',
			static function ( $result ) use ( &$seen ) {
				$seen['own']   = apply_filters( 'http_request_args', array(), home_url( '/wp-json/x' ) );
				$seen['other'] = apply_filters( 'http_request_args', array(), 'https://other.example/' );
				return $result;
			},
			20
		);

		Runner::run( Runner::queue( $flow, 'schedule_daily', array() ) );

		$request = new \WP_REST_Request();
		$request->set_header( Runner::CHAIN_HEADER, $seen['own']['headers'][ Runner::CHAIN_HEADER ] );
		$this->assertSame( array( $flow['id'] ), Runner::chain_from_request( $request ) );
		$this->assertArrayNotHasKey( 'headers', $seen['other'] );
		$this->assertNull( Runner::queue( $flow, 'inbound_event', array(), Runner::chain_from_request( $request ) ) );
	}

	/**
	 * The owner may post any HTML, but the visitor whose text is in the payload may not.
	 */
	public function test_visitor_html_is_filtered() {
		$flow = $this->flow(
			array(
				array(
					'type'   => 'create_draft',
					'config' => array(
						'title'   => 'Lead',
						'content' => '{{message}}',
					),
				),
			)
		);

		Runner::run( Runner::queue( $flow, 'form_submitted', array( 'message' => 'Hi<script>alert(1)</script>' ) ) );

		$draft = get_posts(
			array(
				'post_status' => 'draft',
				'title'       => 'Lead',
			)
		)[0];
		$this->assertStringNotContainsString( '<script', $draft->post_content );
		$this->assertSame( $this->owner, (int) $draft->post_author );
	}

	/**
	 * Losing access must stop a person's flows; turning a flow off must cancel what is queued.
	 *
	 * @param callable $change Receives the flow and the owner's ID.
	 * @param string   $status Expected run status.
	 * @dataProvider provide_changes_that_stop_a_run
	 */
	#[DataProvider( 'provide_changes_that_stop_a_run' )]
	public function test_run_stops_when_no_longer_allowed( $change, $status ) {
		$flow   = $this->flow( array( array( 'type' => 'probe' ) ) );
		$run_id = Runner::queue( $flow, 'schedule_daily', array() );
		$change( $flow, $this->owner );

		Runner::run( $run_id );

		$this->assertSame( array(), $this->calls );
		$this->assertSame( $status, Run_Store::get( $run_id )['status'] );
	}

	/**
	 * Changes that stop a run.
	 *
	 * @return array
	 */
	public static function provide_changes_that_stop_a_run() {
		return array(
			'owner demoted' => array( static fn( $flow, $owner ) => ( new \WP_User( $owner ) )->set_role( 'subscriber' ), Run_Store::FAILED ),
			'flow disabled' => array( static fn( $flow ) => Flow_Store::set_enabled( $flow['id'], false ), Run_Store::CANCELLED ),
			'flow deleted'  => array( static fn( $flow ) => Flow_Store::delete( $flow['id'] ), Run_Store::CANCELLED ),
		);
	}

	/**
	 * Maintenance must close dead runs, rescue lost ones, prune old ones and leave fresh ones alone.
	 */
	public function test_maintenance() {
		global $wpdb;
		$flow = $this->flow( array( array( 'type' => 'probe' ) ) );
		$ids  = array();
		foreach ( array( 'dead', 'lost', 'old', 'active' ) as $name ) {
			$ids[ $name ] = Runner::queue( $flow, 'schedule_daily', array() );
		}
		wp_unschedule_hook( Runner::HOOK_RUN );
		$age = static function ( $id, $status, $seconds ) use ( $wpdb ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->posts,
				array(
					'post_status'       => $status,
					'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() - $seconds ),
				),
				array( 'ID' => $id )
			);
			clean_post_cache( $id );
		};
		$age( $ids['dead'], Run_Store::RUNNING, HOUR_IN_SECONDS );
		$age( $ids['lost'], Run_Store::QUEUED, HOUR_IN_SECONDS );
		$age( $ids['old'], Run_Store::SUCCEEDED, 31 * DAY_IN_SECONDS );
		$age( $ids['active'], Run_Store::RUNNING, MINUTE_IN_SECONDS );

		Runner::maintain();

		$this->assertSame( Run_Store::FAILED, Run_Store::get( $ids['dead'] )['status'] );
		$this->assertNotFalse( wp_next_scheduled( Runner::HOOK_RUN, array( $ids['lost'] ) ) );
		$this->assertNull( Run_Store::get( $ids['old'] ) );
		$this->assertSame( Run_Store::RUNNING, Run_Store::get( $ids['active'] )['status'] );
	}
}
