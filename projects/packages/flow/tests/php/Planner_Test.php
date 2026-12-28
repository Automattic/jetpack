<?php
/**
 * Tests for building and changing flows from a description.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Connections\Connection_Store;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * What the planner makes of picks and of the current flow.
 *
 * @covers \Automattic\Jetpack\Flow\Planner
 */
#[CoversClass( Planner::class )]
class Planner_Test extends BaseTestCase {

	const SECRET_URL = 'https://hooks.example.com/secret';

	/**
	 * A flow with a secret address.
	 *
	 * @return array
	 */
	private static function current() {
		return array(
			'name'     => 'Mine',
			'triggers' => array( 'form_submitted' ),
			'steps'    => array(
				array(
					'id'     => 'step-1',
					'type'   => 'webhook',
					'config' => array( 'url' => self::SECRET_URL ),
				),
			),
		);
	}

	/**
	 * Let a function answer as AI.
	 *
	 * @param callable $answer Gets the prompt, returns the steps of the flow.
	 */
	private static function fake_ai( $answer ) {
		add_filter(
			'jetpack_flow_pre_ai_text',
			static fn( $reply, $prompt ) => wp_json_encode(
				array(
					'flows' => array(
						array(
							'name'     => 'x',
							'triggers' => array( 'form_submitted' ),
							'steps'    => $answer( $prompt ),
						),
					),
				),
				JSON_UNESCAPED_SLASHES
			),
			10,
			2
		);
	}

	/**
	 * Without AI, picks make the flow in whatever order they were typed.
	 *
	 * @return array
	 */
	public static function provide_picks() {
		return array(
			'action before trigger'        => array( '"Email a user" when "New comment"', array( 'comment_posted' ), array( 'email_user' ), array( 'comment_posted' ) ),
			'several triggers'             => array( '"New comment" or "Form submitted" "Email a user"', array( 'comment_posted', 'form_submitted' ), array( 'email_user' ), array( 'comment_posted', 'form_submitted' ) ),
			'action name is not a trigger' => array( '"Create a podcast episode" on every new comment', array(), array( 'podcast_create_episode' ), array( 'comment_posted' ) ),
			'only a trigger'               => array( 'Every week', array(), array(), array( 'schedule_weekly' ) ),
			'only an action'               => array( 'Email me', array(), array(), array(), array( 'email_user' ) ),
			'unknown IDs are ignored'      => array( 'Email me about each comment', array( 'nope' ), array( 'nope' ), array( 'comment_posted' ), array( 'email_user' ) ),
		);
	}

	/**
	 * Picks decide the flow when AI is unavailable.
	 *
	 * @dataProvider provide_picks
	 * @param string        $prompt   Request.
	 * @param string[]      $triggers Picked triggers.
	 * @param string[]      $actions  Picked actions.
	 * @param string[]      $expected Triggers of the flow.
	 * @param string[]|null $steps    Steps of the flow, when not the picked ones.
	 */
	#[DataProvider( 'provide_picks' )]
	public function test_picks_without_ai( $prompt, $triggers, $actions, $expected, $steps = null ) {
		$plan = Planner::plan( $prompt, compact( 'triggers', 'actions' ) );

		$this->assertSame( 'keywords', $plan['source'] );
		$this->assertSame( $expected, $plan['flows'][0]['triggers'] );
		$this->assertSame( $steps ?? $actions, array_column( $plan['flows'][0]['steps'], 'type' ) );
	}

	/**
	 * A new step reads the name on its own, and one that was there keeps its empty field.
	 */
	public function test_empty_names_of_new_steps_are_filled() {
		$empty = array(
			'type'   => 'crm_add_contact',
			'config' => array(
				'email'      => '{{email}}',
				'first_name' => '',
			),
		);
		self::fake_ai( static fn() => array( array( 'id' => 'old' ) + $empty, $empty ) );

		$current = array( 'steps' => array( array( 'id' => 'old' ) + $empty ) ) + self::current();
		$steps   = Planner::plan( 'Add another contact', array(), $current )['flows'][0]['steps'];

		$this->assertSame( array( '', '{{first_name}}' ), array_column( array_column( $steps, 'config' ), 'first_name' ) );
		$this->assertSame( '{{last_name}}', $steps[1]['config']['last_name'] );
	}

	/**
	 * Without AI, the reply to what is missing fills only that half.
	 */
	public function test_fills_the_missing_half_without_ai() {
		$flow = array( 'triggers' => array() ) + self::current();
		$flow = Planner::plan( 'every week', array(), $flow )['flows'][0];
		$this->assertSame( array( 'schedule_weekly' ), $flow['triggers'] );
		$this->assertSame( array( 'webhook' ), array_column( $flow['steps'], 'type' ) );

		$flow = Planner::plan( 'email me', array(), array( 'steps' => array() ) + self::current() )['flows'][0];
		$this->assertSame( array( 'form_submitted' ), $flow['triggers'] );
		$this->assertSame( array( 'email_user' ), array_column( $flow['steps'], 'type' ) );
	}

	/**
	 * A request to save leaves the flow as it is, also when AI does not repeat it, and a question is no request to build.
	 */
	public function test_ai_tells_what_else_is_wanted() {
		$intent = 'save';
		add_filter(
			'jetpack_flow_pre_ai_text',
			static function () use ( &$intent ) {
				return wp_json_encode(
					array(
						'flows'  => array(),
						'intent' => $intent,
					),
					JSON_UNESCAPED_SLASHES
				);
			}
		);
		$plan = Planner::plan( 'ship it', array(), self::current() );
		$this->assertSame( 'save', $plan['intent'] );
		$this->assertSame( self::SECRET_URL, $plan['flows'][0]['steps'][0]['config']['url'] );

		$intent = 'help';
		$plan   = Planner::plan( 'what else is there, email?' );
		$this->assertSame( array( array(), 'help' ), array( $plan['flows'], $plan['intent'] ) );
	}

	/**
	 * Without AI, a flow is added to and never replaced by a guess.
	 */
	public function test_changes_without_ai() {
		$this->assertSame( array(), Planner::plan( 'new comment', array(), self::current() )['flows'] );

		$flow = Planner::plan( '"Email a user"', array( 'actions' => array( 'email_user' ) ), self::current() )['flows'][0];
		$this->assertSame( array( 'form_submitted' ), $flow['triggers'] );
		$this->assertSame( array( 'webhook', 'email_user' ), array_column( $flow['steps'], 'type' ) );
		$this->assertSame( self::SECRET_URL, $flow['steps'][0]['config']['url'] );
	}

	/**
	 * AI changes a flow without seeing its addresses, which are kept only for the same step.
	 */
	public function test_ai_does_not_see_addresses() {
		$asked = '';
		self::fake_ai(
			static function ( $prompt ) use ( &$asked ) {
				$asked = $prompt;
				$step  = array(
					'type'   => 'webhook',
					'config' => array( 'url' => Planner::UNCHANGED ),
				);
				return array( array( 'id' => 'step-1' ) + $step, array( 'id' => 'step-2' ) + $step );
			}
		);

		$flow = Planner::plan( 'Send it twice', array(), self::current() )['flows'][0];

		$this->assertStringContainsString( '"current_flow"', $asked );
		$this->assertStringNotContainsString( 'secret', $asked );
		$this->assertSame( array( self::SECRET_URL, '' ), array_column( array_column( $flow['steps'], 'config' ), 'url' ) );
	}

	/**
	 * A focus, the steps AI replies with, and the IDs and types the flow ends up with.
	 *
	 * @return array
	 */
	public static function provide_focus() {
		$a    = array(
			'id'   => 'a',
			'type' => 'webhook',
		);
		$b    = array(
			'id'   => 'b',
			'type' => 'ai_summarize',
		);
		$c    = array(
			'id'   => 'c',
			'type' => 'webhook',
		);
		$mail = array(
			'id'   => 'new',
			'type' => 'email_user',
		);
		$step = array(
			'kind' => 'step',
			'id'   => 'b',
		);
		$slot = array(
			'kind' => 'new_step',
			'id'   => 'a',
		);
		return array(
			'other steps stay'             => array( $step, array( $mail ), array( 'a', 'new', 'c' ) ),
			'a step before the changed'    => array( $step, array( $a, $mail, $b, $c ), array( 'a', 'new', 'b', 'c' ) ),
			'step is removed'              => array( $step, array( $a, $c ), array( 'a', 'c' ) ),
			'new step goes to its place'   => array( $slot, array( $a, $b, $c, $mail ), array( 'a', 'new', 'b', 'c' ) ),
			'new step before all others'   => array( array( 'id' => '' ) + $slot, array( $a, $b, $c, $mail ), array( 'new', 'a', 'b', 'c' ) ),
			'a forgotten ID is not a step' => array( $slot, array( $a, $mail, $b, array( 'type' => 'webhook' ) ), array( 'a', 'new', 'b', 'c' ) ),
		);
	}

	/**
	 * A request about one place changes nothing else, whatever AI replies.
	 *
	 * @dataProvider provide_focus
	 * @param array    $focus    Focus.
	 * @param array[]  $reply    Steps from AI.
	 * @param string[] $expected Step IDs.
	 */
	#[DataProvider( 'provide_focus' )]
	public function test_changes_only_the_focus( $focus, $reply, $expected ) {
		self::fake_ai( static fn() => $reply );

		$flow = Planner::plan( 'Change this', array(), self::three_steps(), $focus )['flows'][0];

		$this->assertSame( $expected, array_column( $flow['steps'], 'id' ) );
		$this->assertSame( self::SECRET_URL, $flow['steps'][ array_search( 'a', $expected, true ) ]['config']['url'] );
		$this->assertSame( array( 'comment_posted', 'user_registered' ), $flow['triggers'] );
		$this->assertSame( 'Mine', $flow['name'] );
	}

	/**
	 * A flow with two triggers and steps a, b and c.
	 *
	 * @return array
	 */
	private static function three_steps() {
		$webhook = self::current()['steps'][0];
		return array(
			'triggers' => array( 'comment_posted', 'user_registered' ),
			'steps'    => array(
				array( 'id' => 'a' ) + $webhook,
				array(
					'id'   => 'b',
					'type' => 'ai_summarize',
				),
				array( 'id' => 'c' ) + $webhook,
			),
		) + self::current();
	}

	/**
	 * A trigger is replaced in its place, or added to the others, and the steps stay.
	 */
	public function test_changes_only_the_trigger_in_focus() {
		self::fake_ai( static fn() => array() );
		$triggers = static fn( $kind, $id ) => Planner::plan( 'When a form is sent', array(), self::three_steps(), compact( 'kind', 'id' ) )['flows'][0];

		$this->assertSame( array( 'form_submitted', 'user_registered' ), $triggers( 'trigger', 'comment_posted' )['triggers'] );
		$this->assertSame( array( 'comment_posted', 'user_registered', 'form_submitted' ), $triggers( 'new_trigger', '' )['triggers'] );
		$this->assertCount( 3, $triggers( 'new_trigger', '' )['steps'] );
	}

	/**
	 * Without AI, picks go to the place in focus, and a recipient replaces the one of a step.
	 */
	public function test_focus_without_ai() {
		$focus = array(
			'kind' => 'new_step',
			'id'   => 'a',
		);
		$flow  = Planner::plan( '"Email a user"', array( 'actions' => array( 'email_user' ) ), self::three_steps(), $focus )['flows'][0];
		$this->assertSame( array( 'webhook', 'email_user', 'ai_summarize', 'webhook' ), array_column( $flow['steps'], 'type' ) );

		$recipients          = self::recipients( 'Mikael' );
		$current             = self::three_steps();
		$current['steps'][1] = array(
			'id'     => 'b',
			'type'   => 'telegram_send_message',
			'config' => array( 'chat_id' => '99' ),
		);
		$flow                = Planner::plan( 'to (recipient 1)', compact( 'recipients' ), $current, array( 'kind' => 'step' ) + array( 'id' => 'b' ) )['flows'][0];
		$this->assertSame( array( 'a', 'b', 'c' ), array_column( $flow['steps'], 'id' ) );
		$this->assertSame( '1', $flow['steps'][1]['config']['chat_id'] );
	}

	/**
	 * AI is told which triggers and actions were picked.
	 */
	public function test_ai_gets_picks() {
		$asked = '';
		self::fake_ai(
			static function ( $prompt ) use ( &$asked ) {
				$asked = $prompt;
				return array( array( 'type' => 'email_user' ) );
			}
		);

		Planner::plan(
			'"Email a user" on "Form submitted"',
			array(
				'triggers' => array( 'form_submitted' ),
				'actions'  => array( 'email_user', 'nope' ),
			)
		);

		$this->assertStringContainsString( '{"picked":{"triggers":["form_submitted"],"actions":["email_user"]}}', $asked );
	}

	/**
	 * AI learns what the chat just asked, but only for a field that the flow has.
	 */
	public function test_ai_gets_the_question() {
		$asked = '';
		self::fake_ai(
			static function ( $prompt ) use ( &$asked ) {
				$asked = $prompt;
				return array( array( 'type' => 'webhook' ) );
			}
		);
		$ask = static fn( $field ) => Planner::plan(
			'example.com',
			array(),
			self::current(),
			null,
			array(
				'step'  => 'step-1',
				'field' => $field,
			)
		);

		$ask( 'url' );
		$this->assertStringContainsString( '"question":{"step":"step-1","field":"url","text":"To which web address', $asked );
		$ask( 'nope' );
		$this->assertStringNotContainsString( '"question"', $asked );
	}

	/**
	 * Keep the connection from other tests.
	 *
	 * @after
	 */
	#[After]
	public function delete_connections() {
		foreach ( Connection_Store::all() as $connection ) {
			Connection_Store::delete( $connection['id'] );
		}
	}

	/**
	 * Recipients picked for one connection.
	 *
	 * @param string ...$names Names, whose IDs are 1, 2 and so on.
	 * @return array[]
	 */
	private static function recipients( ...$names ) {
		Connection_Store::register();
		$id = wp_insert_post(
			array(
				'post_type'   => Connection_Store::POST_TYPE,
				'post_status' => 'private',
				'post_title'  => 'Bot',
			)
		);
		update_post_meta( $id, Connection_Store::META_INTEGRATION, 'telegram' );
		return array_map(
			static fn( $name, $i ) => array(
				'action'     => 'telegram_send_message',
				'connection' => (string) $id,
				'value'      => (string) ( $i + 1 ),
				'label'      => $name,
			),
			$names,
			array_keys( $names )
		);
	}

	/**
	 * AI places the recipients without learning who they are.
	 */
	public function test_ai_places_recipients() {
		$asked = '';
		self::fake_ai(
			static function ( $prompt ) use ( &$asked ) {
				$asked = $prompt;
				$step  = static fn( $who ) => array(
					'type'   => 'telegram_send_message',
					'config' => array(
						'chat_id' => $who,
						'message' => 'Hi ' . $who,
					),
				);
				return array( $step( '(recipient 2)' ), $step( '(recipient 1)' ) );
			}
		);

		$recipients = self::recipients( 'Mikael', 'Ana' );
		$steps      = Planner::plan( 'Tell (recipient 1) and (recipient 2)', compact( 'recipients' ) )['flows'][0]['steps'];

		$this->assertStringContainsString( '"(recipient 1)":"telegram_send_message"', $asked );
		$this->assertStringNotContainsString( 'Mikael', $asked );
		$this->assertSame( array( '2', '1' ), array_column( array_column( $steps, 'config' ), 'chat_id' ) );
		$this->assertSame( array( 'Hi Ana', 'Hi Mikael' ), array_column( array_column( $steps, 'config' ), 'message' ) );
		$this->assertSame( $recipients[0]['connection'], $steps[0]['config']['connection_id'] );
	}

	/**
	 * Without AI, each recipient gets a step, but not through a connection that does not exist.
	 */
	public function test_recipients_without_ai() {
		$recipients                  = self::recipients( 'Mikael', 'Ana', 'Eve' );
		$actions                     = array( 'telegram_send_message' );
		$triggers                    = array( 'form_submitted' );
		$recipients[2]['connection'] = '999999';

		$steps = Planner::plan( 'Tell (recipient 1), (recipient 2) and (recipient 3)', compact( 'triggers', 'actions', 'recipients' ) )['flows'][0]['steps'];

		$this->assertSame( array( '1', '2' ), array_column( array_column( $steps, 'config' ), 'chat_id' ) );
	}
}
