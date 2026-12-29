<?php
/**
 * Tests for summarizing, judging and counting items.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Tests for Analysis and Items.
 *
 * @covers \Automattic\Jetpack\Flow\Analysis
 * @covers \Automattic\Jetpack\Flow\Items
 */
#[CoversClass( Analysis::class )]
#[CoversClass( Items::class )]
class Analysis_Test extends BaseTestCase {

	/**
	 * Posts the site has.
	 *
	 * @var \WP_Post[]
	 */
	private $posts = array();

	/**
	 * Arguments of the last post query.
	 *
	 * @var array
	 */
	private $query = array();

	/**
	 * Data sent to AI, decoded.
	 *
	 * @var array[]
	 */
	private $sent = array();

	/**
	 * What AI replies.
	 *
	 * @var string
	 */
	private $reply = 'A summary';

	/**
	 * Administrator the steps run for.
	 *
	 * @var int
	 */
	private $owner;

	/**
	 * Answer post queries and AI requests.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_site() {
		register_post_type( 'other_form_entry' );
		$this->owner = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);
		add_filter(
			'posts_pre_query',
			function ( $posts, $query ) {
				if ( 'other_form_entry' !== $query->get( 'post_type' ) ) {
					return $posts;
				}
				$this->query = $query->query_vars;
				return 'ids' === $query->get( 'fields' ) ? wp_list_pluck( $this->posts, 'ID' ) : $this->posts;
			},
			10,
			2
		);
		add_filter( 'found_posts', fn() => count( $this->posts ) );
		add_filter(
			'jetpack_flow_pre_ai_text',
			function ( $text, $prompt ) {
				$this->sent[] = json_decode( $prompt, true );
				return $this->reply;
			},
			10,
			2
		);
	}

	/**
	 * Remove what the tests registered.
	 *
	 * @after
	 */
	#[After]
	public function tear_down_site() {
		unregister_post_type( 'other_form_entry' );
		remove_all_filters( 'posts_pre_query' );
		remove_all_filters( 'found_posts' );
		remove_all_filters( 'jetpack_flow_pre_ai_text' );
	}

	/**
	 * Add an entry of another form plugin.
	 *
	 * @param string $text Text.
	 * @param array  $meta Meta.
	 */
	private function add_entry( $text, $meta = array() ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'other_form_entry',
				'post_status'  => 'publish',
				'post_title'   => 'Entry',
				'post_content' => $text,
			)
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		$this->posts[] = get_post( $id );
	}

	/**
	 * Collect the entries of the past 7 days, then run a step on them.
	 *
	 * @param string $type   Action ID.
	 * @param array  $config Its config.
	 * @param array  $more   More config of the collecting step.
	 * @return array|\WP_Error
	 */
	private function run_step( $type, $config = array(), $more = array() ) {
		$collect = array(
			'type'   => 'collect_items',
			'config' => $more + array(
				'source'    => 'custom',
				'post_type' => 'other_form_entry',
				'period'    => 'days',
				'days'      => '7',
			),
		);
		$found   = Engine::run_step( $collect, array(), $this->owner );
		$step    = array(
			'type'   => $type,
			'config' => $config + array( 'content' => '{{collected_items}}' ),
		);
		return is_wp_error( $found ) ? $found : Engine::run_step( $step, $found, $this->owner );
	}

	/**
	 * Any post type can be read with the chosen meta fields, but not its secrets.
	 */
	public function test_summarizes_chosen_meta_fields_without_secrets() {
		$this->add_entry(
			'Hello',
			array(
				'phone'   => '555',
				'api_key' => 'hidden',
				'other'   => 'not chosen',
			)
		);

		$result = $this->run_step( 'ai_summarize', array(), array( 'meta_fields' => 'phone, api_key' ) );

		$this->assertSame( array( 'ai_text' => 'A summary' ), $result );
		$this->assertSame( "Entry\nHello\nphone: 555", $this->sent[0]['items'][0]['text'] );
		$after = strtotime( $this->query['date_query'][1]['after'] . ' UTC' );
		$this->assertEqualsWithDelta( time() - 7 * DAY_IN_SECONDS, $after, 5 );
	}

	/**
	 * A quiet week is not a failure, and costs no AI request.
	 */
	public function test_empty_period_does_not_fail() {
		$summary   = $this->run_step( 'ai_summarize' );
		$sentiment = $this->run_step( 'ai_sentiment' );

		$this->assertSame( array( 'ai_text' => Items::nothing( 0 ) ), $summary );
		$this->assertSame( 'none', $sentiment['sentiment'] );
		$this->assertSame( 'none', $this->run_step( 'ai_urgency' )['urgency'] );
		$this->assertSame( array(), $this->sent );
	}

	/**
	 * One urgent item counts for more than several that can wait.
	 */
	public function test_urgency_is_that_of_the_most_urgent() {
		$this->add_entry( 'Thanks' );
		$this->add_entry( 'Nice site' );
		$this->add_entry( 'Checkout is broken' );
		$this->reply = '{"answers":[{"n":1,"urgency":"low"},{"n":2,"urgency":"low"},{"n":3,"urgency":"high"}]}';

		$this->assertSame(
			array(
				'urgency'      => 'high',
				'urgent_count' => 1,
			),
			$this->run_step( 'ai_urgency' )
		);
	}

	/**
	 * The totals come from one answer per item.
	 */
	public function test_sentiment_is_tallied() {
		$this->add_entry( 'Great' );
		$this->add_entry( 'Lovely' );
		$this->add_entry( 'Awful' );
		$this->reply = '{"answers":[{"n":1,"sentiment":"positive"},{"n":2,"sentiment":"positive"},{"n":3,"sentiment":"negative"}]}';

		$this->assertSame(
			array(
				'sentiment'      => 'positive',
				'positive_count' => 2,
				'neutral_count'  => 0,
				'negative_count' => 1,
				'mixed_count'    => 0,
			),
			$this->run_step( 'ai_sentiment' )
		);

		$this->reply = '{"answers":[{"n":1,"sentiment":"positive"}]}';
		$this->assertSame( 'ai_incomplete', $this->run_step( 'ai_sentiment' )->get_error_code() );
	}

	/**
	 * Flow's own records, which hold keys of services, cannot be read by naming their post type.
	 */
	public function test_connections_cannot_be_read() {
		$result = $this->run_step( 'count', array(), array( 'post_type' => Connections\Connection_Store::POST_TYPE ) );

		$this->assertSame( 'no_post_type', $result->get_error_code() );
	}

	/**
	 * What count can count, in a collection and in a text.
	 *
	 * @return array
	 */
	public static function provide_counts() {
		return array(
			'items'             => array( array(), 3 ),
			'items that match'  => array( array( 'mention' => 'REFUND' ), 2 ),
			'words of matches'  => array(
				array(
					'unit'    => 'words',
					'mention' => 'refund',
				),
				7,
			),
			'words of one text' => array(
				array(
					'unit'    => 'words',
					'content' => 'One  two three',
				),
				3,
			),
		);
	}

	/**
	 * Counting works on a collection and on a text.
	 *
	 * @dataProvider provide_counts
	 * @param array $config   Step config.
	 * @param int   $expected Count.
	 */
	#[DataProvider( 'provide_counts' )]
	public function test_counts( $config, $expected ) {
		$this->add_entry( 'Refund please' );
		$this->add_entry( 'Thanks' );
		$this->add_entry( 'A refund now' );

		$this->assertSame( array( 'counted' => $expected ), $this->run_step( 'count', $config ) );
	}

	/**
	 * Steps that send text get the items as a list.
	 */
	public function test_other_steps_get_a_list() {
		$this->add_entry( 'Hello' );
		$found = Engine::run_step(
			array(
				'type'   => 'collect_items',
				'config' => array(
					'source'    => 'custom',
					'post_type' => 'other_form_entry',
				),
			),
			array(),
			$this->owner
		);

		$this->assertSame( 'New: - ' . gmdate( 'Y-m-d' ) . ": Entry\nHello", Engine::render( 'New: {{collected_items}}', $found ) );
	}

	/**
	 * A step stops, and says why, while the plugin whose data it collects is off.
	 */
	public function test_stops_while_the_plugin_is_off() {
		$this->add_entry( 'Hello' );
		$plugin = array(
			'plugin'      => 'acme/acme.php',
			'plugin_name' => 'Acme Forms',
		);

		$result = $this->run_step( 'count', array(), $plugin );
		$this->assertSame( 'plugin_inactive', $result->get_error_code() );
		$this->assertStringContainsString( 'Acme Forms', $result->get_error_message() );

		update_option( 'active_plugins', array( 'acme/acme.php' ) );
		$this->assertSame( array( 'counted' => 1 ), $this->run_step( 'count', array(), $plugin ) );
		delete_option( 'active_plugins' );
	}

	/**
	 * A shortcut chooses a source that exists here, or else the step says which plugin it needs.
	 */
	public function test_shortcuts_choose_a_known_source() {
		$sources = Items::sources();
		foreach ( Catalog::shortcuts() as $id => $shortcut ) {
			$this->assertArrayHasKey( $shortcut['action'], Catalog::actions(), $id );
			$this->assertSame( $shortcut['available'], isset( $sources[ $shortcut['config']['source'] ] ), $id );
			$this->assertSame( $shortcut['available'], '' === Items::problem( $shortcut['config'] ), $id );
		}
	}
}
