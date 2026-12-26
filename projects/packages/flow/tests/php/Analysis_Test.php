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
	 * Answer post queries and AI requests.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_site() {
		register_post_type( 'other_form_entry' );
		add_filter(
			'posts_pre_query',
			function ( $posts, $query ) {
				$this->query        = $query->query_vars;
				$query->found_posts = count( $this->posts );
				return $this->posts;
			},
			10,
			2
		);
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
	 * Run a step on the entries.
	 *
	 * @param string $type   Action ID.
	 * @param array  $config More config.
	 * @return array|\WP_Error
	 */
	private function run_step( $type, $config = array() ) {
		return Engine::run_step(
			array(
				'type'   => $type,
				'config' => $config + array(
					'source'    => 'custom',
					'post_type' => 'other_form_entry',
					'days'      => '7',
				),
			),
			array(),
			0
		);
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

		$result = $this->run_step( 'ai_summarize', array( 'meta_fields' => 'phone, api_key' ) );

		$this->assertSame(
			array(
				'ai_text' => 'A summary',
				'count'   => 1,
			),
			$result
		);
		$this->assertSame( "Entry\nHello\nphone: 555", $this->sent[0]['items'][0]['text'] );
		$after = strtotime( $this->query['date_query'][0]['after'] . ' UTC' );
		$this->assertEqualsWithDelta( time() - 7 * DAY_IN_SECONDS, $after, 5 );
	}

	/**
	 * A quiet week is not a failure, and costs no AI request.
	 */
	public function test_empty_period_does_not_fail() {
		$summary   = $this->run_step( 'ai_summarize' );
		$sentiment = $this->run_step( 'ai_sentiment' );

		$this->assertSame( 0, $summary['count'] );
		$this->assertNotSame( '', $summary['ai_text'] );
		$this->assertSame( 'none', $sentiment['sentiment'] );
		$this->assertSame( array(), $this->sent );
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
				'count'          => 3,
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
		$result = $this->run_step( 'count_items', array( 'post_type' => Connections\Connection_Store::POST_TYPE ) );

		$this->assertSame( 'no_post_type', $result->get_error_code() );
	}
}
