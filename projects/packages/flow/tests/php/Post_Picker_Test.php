<?php
/**
 * Tests for picking a post.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Jetpack_Events;
use Automattic\Jetpack\Publicize\Abilities\Social_Abilities;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/stubs/class-social-abilities.php';

/**
 * Which posts are picked, and what a run does with them.
 *
 * @covers \Automattic\Jetpack\Flow\Post_Picker
 */
#[CoversClass( Post_Picker::class )]
class Post_Picker_Test extends BaseTestCase {

	/**
	 * Category that only the posts of one test have.
	 *
	 * @var string
	 */
	private $category;

	/**
	 * Start without flows, runs and shares.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_site() {
		Flow_Post_Type::register();
		Run_Store::register();
		foreach ( Run_Store::query() as $run ) {
			wp_delete_post( $run['id'], true );
		}
		foreach ( Flow_Store::all() as $flow ) {
			Flow_Store::delete( $flow['id'] );
		}
		$this->category = uniqid( 'Best ' );
		wp_insert_term( $this->category, 'category' );
		wp_set_current_user( 1 );
		Social_Abilities::$shares      = array();
		Social_Abilities::$connections = array( 'connections' => array( array( 'connection_id' => 22 ) ) );
	}

	/**
	 * Add a post to the category.
	 *
	 * @param int   $age  Days since it was published.
	 * @param array $post Other fields.
	 * @return int
	 */
	private function post( $age, $post = array() ) {
		$id = wp_insert_post(
			$post + array(
				'post_title'   => "Post of $age days",
				'post_content' => 'Text',
				'post_status'  => 'publish',
				'post_date'    => gmdate( 'Y-m-d H:i:s', time() - $age * DAY_IN_SECONDS ),
			)
		);
		wp_set_object_terms( $id, $this->category, 'category' );
		return $id;
	}

	/**
	 * Save the result of a share.
	 *
	 * @param int    $post   Post ID.
	 * @param int    $days   Days since.
	 * @param string $status success or failure.
	 */
	private function share( $post, $days, $status = 'success' ) {
		add_post_meta(
			$post,
			Jetpack_Events::SHARES_META,
			array(
				array(
					'connection_id' => 22,
					'status'        => $status,
					'timestamp'     => time() - $days * DAY_IN_SECONDS,
				),
			)
		);
	}

	/**
	 * A step that picks from the category.
	 *
	 * @param array $config Other settings.
	 * @return array
	 */
	private function step( $config = array() ) {
		return array(
			'type'   => Post_Picker::ACTION,
			'config' => $config + array(
				'category' => $this->category,
				'order'    => 'least_shared',
			),
		);
	}

	/**
	 * IDs of the posts that a step picks until none is left.
	 *
	 * @param array $config Settings.
	 * @return int[]
	 */
	private function pick_all( $config ) {
		$ids = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$picked = Post_Picker::pick( $this->step( $config )['config'] );
			if ( is_wp_error( $picked ) ) {
				$ids[] = $picked->get_error_code();
				break;
			}
			$ids[] = $picked['post_id'];
		}
		return $ids;
	}

	/**
	 * Only posts that anyone can read and that rested long enough are shared, each once.
	 */
	public function test_picks_each_rested_post_once() {
		$recent = $this->post( 2 );
		$shared = $this->post( 50 );
		$failed = $this->post( 40 );
		$never  = $this->post( 60 );
		$today  = $this->post( 70 );
		$this->post( 80, array( 'post_status' => 'draft' ) );
		$this->post( 80, array( 'post_password' => 'secret' ) );
		wp_set_object_terms( $this->post( 80 ), array(), 'category' );
		$this->share( $shared, 20 );
		$this->share( $failed, 1, 'failure' );
		$this->share( $today, 0 );

		$older = array(
			'age'      => 'older',
			'age_days' => '30',
		);
		$this->assertSame( array( $never, $failed, $shared, Post_Picker::NOTHING ), $this->pick_all( $older ) );
		$this->assertSame( array( $recent, Post_Picker::NOTHING ), $this->pick_all( array( 'age' => 'newer' ) + $older ) );
	}

	/**
	 * Random picks rest as well.
	 */
	public function test_random_picks_do_not_repeat() {
		$posts  = array( $this->post( 1 ), $this->post( 2 ), $this->post( 3 ) );
		$picked = $this->pick_all( array( 'order' => 'random' ) );
		$this->assertSame( Post_Picker::NOTHING, array_pop( $picked ) );
		$this->assertEqualsCanonicalizing( $posts, $picked );
	}

	/**
	 * Sharing any post when the chosen category is gone would share what nobody chose.
	 */
	public function test_missing_category_picks_nothing() {
		$this->post( 1 );
		$picked = Post_Picker::pick( array( 'category' => 'Deleted' ) );
		$this->assertInstanceOf( \WP_Error::class, $picked );
		$this->assertSame( 'missing_term', $picked->get_error_code() );
	}

	/**
	 * A schedule shares a picked post, and ends quietly when none is left.
	 */
	public function test_schedule_shares_until_no_post_is_left() {
		$post  = $this->post( 1 );
		$share = array( 'type' => 'social_share' );
		$flow  = array(
			'enabled'  => true,
			'triggers' => array( 'schedule_daily' ),
			'steps'    => array( $share ),
		);
		$this->assertStringContainsString( 'Pick a post', implode( ' ', array_column( Flow_Check::missing( Flow_Store::sanitize_one( $flow ) ), 'message' ) ) );

		$named         = array( 'config' => array( 'post_id' => '{{pick.post_id}}' ) );
		$flow['steps'] = array( array( 'name' => 'pick' ) + $this->step(), $share, $share + $named );
		$this->assertSame( array(), Flow_Check::missing( Flow_Store::sanitize_one( $flow ) ) );
		$flow = Flow_Store::save( $flow );
		$this->assertIsArray( $flow );

		$logs = array();
		foreach ( array( 1, 2 ) as $time ) {
			$id = Engine::queue_flow( $flow, 'schedule_daily', array() );
			$id = is_int( $id ) ? $id : Run_Store::query()[0]['id'];
			Runner::run( $id );
			$run = Run_Store::get( $id );
			$this->assertSame( Run_Store::SUCCEEDED, $run['status'], "Run $time" );
			$logs[] = array_column( $run['data']['log'], 'status' );
		}
		$this->assertSame( array( array( 'succeeded', 'succeeded', 'succeeded' ), array( 'stopped' ) ), $logs );
		$this->assertSame( array( $post, $post ), array_map( 'intval', array_column( Social_Abilities::$shares, 'post_id' ) ) );
	}

	/**
	 * A run reads its comment again before each retry, which must not bring back the post of the comment.
	 */
	public function test_picked_post_stays_after_a_retry() {
		$picked  = $this->post( 5 );
		$other   = wp_insert_post(
			array(
				'post_title'  => 'Commented',
				'post_status' => 'publish',
			)
		);
		$comment = wp_insert_comment(
			array(
				'comment_post_ID'  => $other,
				'comment_content'  => 'Hi',
				'comment_approved' => 1,
			)
		);
		$seen    = array();
		add_filter(
			'jetpack_flow_actions',
			static fn( $actions ) => $actions + array(
				'flaky' => array(
					'label'  => 'Flaky',
					'fields' => array(),
				),
			)
		);
		add_filter(
			'jetpack_flow_run_action_flaky',
			static function ( $result, $config, $payload ) use ( &$seen ) {
				$seen[] = array( $payload['post_id'], $payload['post_title'], $payload['message'] );
				return 1 === count( $seen ) ? new \WP_Error( 'http_request_failed', 'Timeout' ) : true;
			},
			10,
			3
		);
		$flow = Flow_Store::save(
			array(
				'enabled'  => true,
				'triggers' => array( 'comment_posted' ),
				'steps'    => array( $this->step(), array( 'type' => 'flaky' ) ),
			)
		);
		Engine::queue_flow( $flow, 'comment_posted', array( 'comment_id' => $comment ) );
		$run = Run_Store::query()[0]['id'];
		Runner::run( $run );
		Runner::run( $run );
		remove_all_filters( 'jetpack_flow_run_action_flaky' );

		$expected = array( $picked, 'Post of 5 days', 'Hi' );
		$this->assertSame( array( $expected, $expected ), $seen );
	}

	/**
	 * A preview shows the picked post, not the one that started the flow, and leaves it to be picked.
	 */
	public function test_preview_does_not_count_as_a_pick() {
		$picked = $this->post( 5 );
		wp_insert_post(
			array(
				'post_title'  => 'Just published',
				'post_status' => 'publish',
			)
		);
		$flow = array(
			'triggers' => array( 'post_published' ),
			'steps'    => array(
				$this->step(),
				array(
					'type'   => 'create_draft',
					'config' => array( 'title' => '{{post_title}}' ),
				),
			),
		);
		$this->assertSame( 'Post of 5 days', Preview::run( $flow )['examples'][0]['steps'][1]['fields'][0]['value'] );
		$this->assertSame( $picked, Post_Picker::pick( $this->step()['config'] )['post_id'] );
		$this->assertSame( 'stops', Preview::run( $flow )['examples'][0]['steps'][0]['status'] );
	}
}
