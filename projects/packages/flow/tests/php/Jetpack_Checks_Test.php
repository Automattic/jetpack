<?php
/**
 * Tests for the triggers about the site's security, backups, uptime, traffic, shares and logins.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Run_Store;
use Automattic\Jetpack\Flow\Runner;
use Automattic\Jetpack\Publicize\Abilities\Social_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/stubs/class-social-abilities.php';

/**
 * What runs a flow, and what must not run it again.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\Jetpack_Checks
 * @covers \Automattic\Jetpack\Flow\Triggers\Jetpack_Events
 */
#[CoversClass( Jetpack_Checks::class )]
#[CoversClass( Jetpack_Events::class )]
class Jetpack_Checks_Test extends BaseTestCase {

	/**
	 * Start with no flows and nothing seen.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_flows() {
		Flow_Post_Type::register();
		Run_Store::register();
		delete_option( Jetpack_Checks::OPTION );
		delete_option( Jetpack_Events::BLOCKED_OPTION );
		foreach ( Flow_Store::all() as $flow ) {
			Flow_Store::delete( $flow['id'] );
		}
	}

	/**
	 * Save an enabled flow.
	 *
	 * @param string  $trigger Trigger ID.
	 * @param array[] $steps   Steps.
	 * @return int Flow ID.
	 */
	private function flow( $trigger, $steps = array() ) {
		$definition = array(
			'triggers' => array( $trigger ),
			'steps'    => $steps,
		);
		$id         = wp_insert_post(
			array(
				'post_type'   => Flow_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $trigger,
			)
		);
		update_post_meta( $id, Flow_Post_Type::META_DEFINITION, wp_json_encode( $definition, JSON_UNESCAPED_SLASHES ) );
		add_post_meta( $id, Flow_Post_Type::META_TRIGGER, $trigger );
		return $id;
	}

	/**
	 * Payloads of a flow's runs, oldest first.
	 *
	 * @param int $flow Flow ID.
	 * @return array[]
	 */
	private function payloads( $flow ) {
		$runs = Run_Store::query(
			array(
				'post_parent'    => $flow,
				'posts_per_page' => 100,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		return array_column( array_column( $runs, 'data' ), 'payload' );
	}

	/**
	 * Only new threats count, and a scan in progress says nothing about the old ones.
	 */
	public function test_new_threats_run_once_together() {
		$flow   = $this->flow( Jetpack_Checks::THREATS );
		$status = static function ( $ids, $state = 'idle' ) {
			return (object) array(
				'error'        => false,
				'status'       => $state,
				'last_checked' => 'unavailable' === $state ? '' : '2026-12-01 10:00:00',
				'threats'      => array_map(
					static fn( $id ) => (object) array(
						'id'       => $id,
						'title'    => "Threat $id",
						'severity' => $id,
						'status'   => 9 === $id ? 'ignored' : 'current',
					),
					$ids
				),
			);
		};
		Jetpack_Checks::compare_threats( $status( array(), 'unavailable' ) );
		Jetpack_Checks::compare_threats( $status( array( 1 ), 'in_progress' ) );
		Jetpack_Checks::compare_threats( $status( array(), 'scanning' ) );
		Jetpack_Checks::compare_threats( $status( array( 1, 9 ) ) );
		$this->assertSame( array(), $this->payloads( $flow ) );

		Jetpack_Checks::compare_threats( $status( array( 1, 2, 3 ), 'in_progress' ) );
		Jetpack_Checks::compare_threats( $status( array( 1, 2, 3 ) ) );
		$payloads = $this->payloads( $flow );
		$this->assertCount( 1, $payloads );
		$this->assertSame( "Threat 2\nThreat 3", $payloads[0]['threats'] );
		$this->assertSame( array( 2, 3 ), array( $payloads[0]['threat_count'], $payloads[0]['severity'] ) );
	}

	/**
	 * A failing streak runs once. Scans, running attempts and attempts that will be retried are not failures.
	 */
	public function test_failed_backup_runs_once_per_streak() {
		$flow  = $this->flow( Jetpack_Checks::BACKUP );
		$check = function ( ...$statuses ) use ( $flow ) {
			$rows = array(
				array(
					'is_backup' => '0',
					'status'    => 'error',
				),
			);
			foreach ( $statuses as $status ) {
				$rows[] = array(
					'is_backup' => '1',
					'status'    => $status,
				);
			}
			Jetpack_Checks::compare_backups( $rows );
			return count( $this->payloads( $flow ) );
		};
		$this->assertSame( 0, $check( 'started', 'error-will-retry', 'finished' ) );
		$this->assertSame( 1, $check( 'not-accessible', 'finished' ) );
		$this->assertSame( 1, $check( 'credential-error', 'not-accessible', 'finished' ) );
		$this->assertSame( 1, $check( 'finished', 'credential-error' ) );
		$this->assertSame( 2, $check( 'error', 'finished' ) );
	}

	/**
	 * Downtime from before the flow was on, or already reported, does not run it.
	 */
	public function test_new_downtime_runs_once() {
		$flow = $this->flow( Jetpack_Checks::DOWNTIME );
		foreach ( array( '', '2026-12-01 10:00:00', '2026-12-01 10:00:00', '', '2026-12-02 10:00:00' ) as $last ) {
			Jetpack_Checks::compare_downtime( $last );
		}
		$this->assertSame( array( '2026-12-01 10:00:00', '2026-12-02 10:00:00' ), array_column( $this->payloads( $flow ), 'went_down_at' ) );
	}

	/**
	 * What counts as a spike.
	 *
	 * @param int[]    $week  Views in each hour before the last two.
	 * @param int[]    $now   Views in the last two hours.
	 * @param int|null $views Views of the spike, or null for none.
	 * @param int|null $usual Usual views.
	 * @dataProvider provide_traffic
	 */
	#[DataProvider( 'provide_traffic' )]
	public function test_spike( $week, $now, $views, $usual ) {
		$hours = array_map( static fn( $count ) => array( '2026-12-01 00:00:00', $count ), array_merge( $week, $now ) );
		$spike = Jetpack_Checks::find_spike( $hours );
		$this->assertSame( array( $views, $usual ), array( $spike['views'] ?? null, $spike['usual_views'] ?? null ) );
	}

	/**
	 * Data for test_spike().
	 *
	 * @return array
	 */
	public static function provide_traffic() {
		$steady = array_fill( 0, 167, 20 );
		// The hour before the last two is hour 166, so the last complete one is hour 23 of each day here.
		$rush = array();
		for ( $hour = 0; $hour < 167; $hour++ ) {
			$rush[] = 23 === $hour % 24 ? 200 : 5;
		}
		return array(
			'usual traffic'         => array( $steady, array( 25, 3 ), null, null ),
			'last complete hour'    => array( $steady, array( 90, 3 ), 90, 20 ),
			'hour still running'    => array( $steady, array( 25, 100 ), 100, 20 ),
			'quiet site'            => array( array_fill( 0, 167, 0 ), array( 12, 0 ), null, null ),
			'daily rush hour'       => array( $rush, array( 210, 5 ), null, null ),
			'too little to compare' => array( array( 1, 1 ), array( 500, 500 ), null, null ),
		);
	}

	/**
	 * Every result of a post arrives each time, so only the new ones may run flows.
	 */
	public function test_each_share_runs_once() {
		Jetpack_Events::init();
		$shared = $this->flow( Jetpack_Events::SHARED );
		$failed = $this->flow( Jetpack_Events::SHARE_FAILED );
		$post   = wp_insert_post(
			array(
				'post_title'  => 'Tom & Jerry',
				'post_status' => 'publish',
			)
		);
		$share  = static fn( $id, $status, $message, $age = 0 ) => array(
			'connection_id' => $id,
			'status'        => $status,
			'message'       => $message,
			'timestamp'     => time() - $age,
			'service'       => 'tumblr',
			'external_name' => 'My blog',
		);
		$first  = array( $share( 1, 'success', 'https://example.com/1' ), $share( 2, 'success', 'old', WEEK_IN_SECONDS ) );
		update_post_meta( $post, Jetpack_Events::SHARES_META, $first );
		update_post_meta( $post, Jetpack_Events::SHARES_META, array_merge( $first, array( $share( 3, 'failure', 'Token expired' ) ) ) );

		$this->assertSame( array( 'https://example.com/1' ), array_column( $this->payloads( $shared ), 'share_url' ) );
		$this->assertSame( array( 'Token expired' ), array_column( $this->payloads( $failed ), 'error' ) );
		$this->assertSame( 'Tom & Jerry', $this->payloads( $failed )[0]['post_title'] );
	}

	/**
	 * Save the result of a share, as WordPress.com sends it some time after the share.
	 *
	 * @param int    $post       Post ID.
	 * @param int    $connection Account.
	 * @param string $status     success or failure.
	 */
	private function add_result( $post, $connection, $status = 'success' ) {
		static $time = 0;
		$shares      = (array) get_post_meta( $post, Jetpack_Events::SHARES_META, true );
		$shares[]    = array(
			'connection_id' => $connection,
			'status'        => $status,
			'message'       => 'https://example.com/',
			'timestamp'     => time() + ++$time,
		);
		update_post_meta( $post, Jetpack_Events::SHARES_META, array_filter( $shares ) );
	}

	/**
	 * Run the newest run of a flow as an administrator's.
	 *
	 * @param int $flow Flow ID.
	 */
	private function run_newest( $flow ) {
		$run = Run_Store::query( array( 'post_parent' => $flow ) )[0];
		Runner::run( $run['id'] );
		$this->assertSame( Run_Store::SUCCEEDED, get_post_status( $run['id'] ) );
	}

	/**
	 * Results of a flow's own share arrive in a later request, and must not make it share again and again.
	 *
	 * @dataProvider provide_results
	 * @param string $trigger Trigger ID.
	 * @param string $status  Result that starts it.
	 */
	#[DataProvider( 'provide_results' )]
	public function test_own_share_does_not_start_the_flow_again( $trigger, $status ) {
		Jetpack_Events::init();
		wp_set_current_user( 1 );
		Social_Abilities::$connections = array( 'connections' => array( array( 'connection_id' => 11 ), array( 'connection_id' => 22 ) ) );

		$share = static fn( $account ) => array(
			array(
				'type'   => 'social_share',
				'config' => array(
					'post_id'       => '{{post_id}}',
					'connection_id' => $account,
				),
			),
		);
		$flow  = $this->flow( $trigger, $share( '22' ) );
		$other = $this->flow( $trigger, $share( '' ) );
		$post  = wp_insert_post(
			array(
				'post_title'  => 'Hello',
				'post_status' => 'publish',
			)
		);

		$this->add_result( $post, 11, $status );
		$this->run_newest( $flow );
		$this->add_result( $post, 22, $status );
		$this->assertCount( 1, $this->payloads( $flow ), 'Its own share' );
		$this->assertCount( 2, $this->payloads( $other ), 'Another flow may follow it' );

		$this->run_newest( $other );
		$this->add_result( $post, 22, $status );
		$this->assertCount( 1, $this->payloads( $flow ), 'Through another flow' );
		$this->assertCount( 2, $this->payloads( $other ) );
	}

	/**
	 * Triggers about the results of shares.
	 *
	 * @return array<string,array>
	 */
	public static function provide_results() {
		return array(
			'shared' => array( Jetpack_Events::SHARED, 'success' ),
			'failed' => array( Jetpack_Events::SHARE_FAILED, 'failure' ),
		);
	}

	/**
	 * A share that someone makes later, or to another account, is not the flow's.
	 */
	public function test_shares_by_people_still_start_the_flow() {
		Jetpack_Events::init();
		$flow = $this->flow( Jetpack_Events::SHARED );
		$post = wp_insert_post( array( 'post_title' => 'Hello' ) );
		$note = static fn( $time ) => array(
			'chain'      => array( $flow ),
			'connection' => 22,
			'time'       => $time,
		);

		add_post_meta( $post, Jetpack_Events::CHAIN_META, $note( time() ) );
		$this->add_result( $post, 11 );
		$this->assertCount( 1, $this->payloads( $flow ) );
		$this->add_result( $post, 22 );
		$this->assertCount( 1, $this->payloads( $flow ) );

		update_post_meta( $post, Jetpack_Events::CHAIN_META, $note( time() - DAY_IN_SECONDS - 1 ) );
		$this->add_result( $post, 22 );
		$this->assertCount( 2, $this->payloads( $flow ) );
	}

	/**
	 * Jetpack Social shares what a flow publishes, to any account.
	 */
	public function test_publishing_does_not_start_the_flow_again() {
		Jetpack_Events::init();
		wp_set_current_user( 1 );
		add_post_type_support( 'post', 'publicize' );
		$made = 0;
		add_filter(
			'jetpack_flow_actions',
			static fn( $actions ) => $actions + array(
				'publish_probe' => array(
					'label'  => 'Publish',
					'fields' => array(),
				),
			)
		);
		add_filter(
			'jetpack_flow_run_action_publish_probe',
			static function () use ( &$made ) {
				$made = wp_insert_post(
					array(
						'post_title'  => 'Episode',
						'post_status' => 'publish',
					)
				);
				return true;
			}
		);
		$flow = $this->flow(
			Jetpack_Events::SHARED,
			array(
				array(
					'type'   => 'publish_probe',
					'config' => array(),
				),
			)
		);
		$post = wp_insert_post( array( 'post_title' => 'Hello' ) );

		$this->add_result( $post, 11 );
		$this->run_newest( $flow );
		$this->add_result( $made, 11 );

		$this->assertGreaterThan( 0, $made );
		$this->assertCount( 1, $this->payloads( $flow ) );
	}

	/**
	 * An attack blocks thousands of logins, which must not start thousands of runs.
	 */
	public function test_blocked_logins_run_hourly_with_a_count() {
		$flow = $this->flow( Jetpack_Events::BLOCKED );
		Jetpack_Events::login_blocked( '192.0.2.1' );
		Jetpack_Events::login_blocked( '192.0.2.2' );
		Jetpack_Events::login_blocked( '192.0.2.2' );
		$this->assertCount( 1, $this->payloads( $flow ) );

		update_option( Jetpack_Events::BLOCKED_OPTION, array( 'fired' => time() - HOUR_IN_SECONDS ) + get_option( Jetpack_Events::BLOCKED_OPTION ) );
		Jetpack_Events::login_blocked( '192.0.2.3' );
		$this->assertSame( array( 1, 3 ), array_column( $this->payloads( $flow ), 'blocked_count' ) );
	}
}
