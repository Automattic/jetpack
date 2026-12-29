<?php
/**
 * Tests that only flows that can run are switched on.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Connections\Connection_Store;
use Automattic\Jetpack\Flow\Triggers\Normalizer;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Complete and incomplete flows.
 *
 * @covers \Automattic\Jetpack\Flow\Flow_Check
 * @covers \Automattic\Jetpack\Flow\Flow_Store
 */
#[CoversClass( Flow_Check::class )]
#[CoversClass( Flow_Store::class )]
class Flow_Check_Test extends BaseTestCase {

	/**
	 * Start without connections.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_site() {
		wp_set_current_user( 1 );
		Flow_Post_Type::register();
		Run_Store::register();
		foreach ( Connection_Store::all() as $connection ) {
			Connection_Store::delete( $connection['id'] );
		}
	}

	/**
	 * A flow with one step.
	 *
	 * @param string $type   Action ID.
	 * @param array  $config Config.
	 * @return array
	 */
	private static function flow( $type, $config ) {
		return array(
			'name'     => 'Test',
			'enabled'  => true,
			'triggers' => array( 'post_published' ),
			'steps'    => array(
				array(
					'type'   => $type,
					'config' => $config,
				),
			),
		);
	}

	/**
	 * Steps, and the fields each one lacks.
	 *
	 * @return array
	 */
	public static function provide_steps() {
		$email = array(
			'subject' => 'x',
			'message' => 'x',
		);
		return array(
			'complete'            => array( 'create_draft', array( 'title' => '{{post_title}}' ), array() ),
			'nothing connected'   => array( 'telegram_send_message', array( 'message' => 'x' ), array( 'connection_id', 'chat_id' ) ),
			'deleted connection'  => array(
				'telegram_send_message',
				array(
					'connection_id' => '999',
					'chat_id'       => '1',
					'message'       => 'x',
				),
				array( 'connection_id' ),
			),
			'user not chosen'     => array( 'email_user', $email, array( 'user_id' ) ),
			'only what is shown'  => array(
				'email_user',
				$email + array(
					'recipient_type' => 'email',
					'email'          => 'ann@example.com',
				),
				array(),
			),
			'not an address'      => array(
				'email_user',
				$email + array(
					'recipient_type' => 'email',
					'email'          => 'ann',
				),
				array( 'email' ),
			),
			'wait as it comes'    => array( 'wait', array(), array() ),
			'wait too long'       => array( 'wait', array( 'amount' => '366' ), array( 'amount' ) ),
			'wait not a number'   => array( 'wait', array( 'amount' => '1.5' ), array( 'amount' ) ),
			'recipient from form' => array( 'email_user', $email + array( 'recipient_type' => 'trigger_email' ), array() ),
		);
	}

	/**
	 * A new flow is always saved, but it is only on when nothing is missing.
	 *
	 * @dataProvider provide_steps
	 * @param string   $type    Action ID.
	 * @param array    $config  Config.
	 * @param string[] $missing Fields that need attention.
	 */
	#[DataProvider( 'provide_steps' )]
	public function test_new_flow_is_on_only_when_complete( $type, $config, $missing ) {
		$saved = Flow_Store::save( self::flow( $type, $config ) );

		$this->assertSame( $missing, array_column( $saved['missing'], 'field' ) );
		$this->assertSame( ! $missing, $saved['enabled'] );
	}

	/**
	 * A mistake while editing must not stop a flow that works, and the switch must not go around the check.
	 */
	public function test_switch_and_edit_refuse_incomplete_flows() {
		$incomplete = self::flow( 'create_draft', array() );
		$off        = Flow_Store::save( $incomplete );
		$result     = Flow_Store::set_enabled( $off['id'], true );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'incomplete_flow', $result->get_error_code() );
		$this->assertStringContainsString( 'Title is missing.', $result->get_error_message() );

		$on     = Flow_Store::save( self::flow( 'create_draft', array( 'title' => 'Good' ) ) );
		$result = Flow_Store::save( $incomplete, $on['id'] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$kept = (array) Flow_Store::get( $on['id'] );
		$this->assertTrue( $kept['enabled'] );
		$this->assertSame( 'Good', $kept['steps'][0]['config']['title'] );
	}

	/**
	 * Every trigger offers all its values at once, also ones other plugins add.
	 */
	public function test_every_trigger_lists_all_fields() {
		add_filter( 'jetpack_flow_triggers', static fn( $triggers ) => $triggers + array( 'acme' => array( 'label' => 'Acme' ) ) );
		foreach ( Catalog::triggers() as $id => $trigger ) {
			$this->assertContains( 'all_fields', $trigger['tokens'], $id );
		}
	}

	/**
	 * A flow must be able to tell a comment that waits for approval from a published one, and a reply from a new thread.
	 */
	public function test_comment_details() {
		$post  = wp_insert_post(
			array(
				'post_title'  => 'Hello',
				'post_status' => 'publish',
			)
		);
		$first = wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_author'  => 'Bob',
				'comment_content' => 'First!',
			)
		);
		$reply = wp_insert_comment(
			array(
				'comment_post_ID'    => $post,
				'comment_author'     => 'Ann',
				'comment_author_url' => 'https://ann.example.com',
				'comment_content'    => 'Agreed',
				'comment_parent'     => $first,
			)
		);

		wp_set_comment_status( $reply, 'hold' );
		$published = (array) Triggers\Subjects::read( 'comment', $first );
		$waiting   = (array) Triggers\Subjects::read( 'comment', $reply );

		$this->assertSame( array( 'approved', '' ), array( $published['comment_status'], $published['reply_to'] ) );
		$this->assertSame( array( 'pending', 'Bob: First!', 'https://ann.example.com' ), array( $waiting['comment_status'], $waiting['reply_to'], $waiting['website'] ) );
		$this->assertNull( Engine::payload( 'comment_posted', array( $reply, 'trash' ) ) );
	}

	/**
	 * A form without a "Message" question still has something to summarize, with its own questions.
	 */
	public function test_all_answers_of_a_form() {
		$answers = Engine::form_answers(
			array(
				array(
					'label' => 'Palvelu:',
					'value' => 'Keittiöremontti',
				),
				array(
					'label' => 'Budget',
					'value' => '0',
				),
				array(
					'label' => 'Notes',
					'value' => '',
				),
			)
		);
		$this->assertSame( "Palvelu: Keittiöremontti\nBudget: 0", $answers );

		$payload = Normalizer::normalize(
			'form_submitted',
			array(
				'all_fields' => $answers,
				'g12-budget' => '0',
			),
			array( '{{all_fields}} {{content}}' )
		);
		$this->assertSame( $answers, $payload['all_fields'] );
	}
}
