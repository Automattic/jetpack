<?php
/**
 * Tests for what the chat asks a person to do next.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Connections\Connection_Store;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Next steps of incomplete flows.
 *
 * @covers \Automattic\Jetpack\Flow\Setup_Guide
 */
#[CoversClass( Setup_Guide::class )]
class Setup_Guide_Test extends BaseTestCase {

	/**
	 * Start without connections.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_site() {
		wp_set_current_user( 1 );
		Connection_Store::register();
		foreach ( Connection_Store::all() as $connection ) {
			Connection_Store::delete( $connection['id'] );
		}
	}

	/**
	 * What is left to do for a flow with one step, `s`.
	 *
	 * @param string   $type     Action ID.
	 * @param array    $config   Config.
	 * @param string[] $triggers Trigger IDs.
	 * @return array[]
	 */
	private static function todo( $type, $config, $triggers = array( 'post_published' ) ) {
		$steps = array(
			array(
				'id' => 's',
			) + compact( 'type', 'config' ),
		);
		return Setup_Guide::steps( compact( 'triggers', 'steps' ) );
	}

	/**
	 * Steps, and what to do about each as kind and field.
	 *
	 * @return array
	 */
	public static function provide_steps() {
		$chat = array( 'chat_id' => '1' );
		return array(
			'complete'               => array( 'create_draft', array( 'title' => 'x' ), array() ),
			'account comes first'    => array( 'telegram_send_message', array( 'message' => 'x' ), array( 'connect:', 'question:chat_id' ) ),
			'every empty field'      => array( 'telegram_send_message', $chat, array( 'connect:', 'question:message' ) ),
			'plugin is left out'     => array( 'mailpoet_subscribe', array(), array() ),
			'not a plain answer'     => array( 'continue_if', array(), array( 'note:' ) ),
			'needs a step before it' => array( 'ai_summarize', array( 'content' => '{{collected_items}}' ), array( 'note:' ) ),
		);
	}

	/**
	 * Accounts are connected, plain values asked for, and the rest explained.
	 *
	 * @dataProvider provide_steps
	 * @param string   $type     Action ID.
	 * @param array    $config   Config.
	 * @param string[] $expected Kinds and fields.
	 */
	#[DataProvider( 'provide_steps' )]
	public function test_what_is_left( $type, $config, $expected ) {
		$todo = self::todo( $type, $config );

		$this->assertSame( $expected, array_map( static fn( $item ) => $item['kind'] . ':' . ( $item['field'] ?? '' ), $todo ) );
		$this->assertSame( array_fill( 0, count( $expected ), 's' ), array_column( $todo, 'step_id' ) );
	}

	/**
	 * A wrong value is asked for again, with what is wrong; an empty one needs no reason.
	 */
	public function test_says_what_is_wrong_with_a_value() {
		$mail = array(
			'subject' => 'x',
			'message' => 'x',
		);

		$this->assertSame( '', self::todo( 'email_user', $mail )[0]['message'] );
		$this->assertStringContainsString( 'does not exist', self::todo( 'email_user', array( 'user_id' => '99999' ) + $mail )[0]['message'] );
	}

	/**
	 * A plugin to collect from is offered when the chat can turn it on, and only explained when it cannot be found.
	 */
	public function test_offers_the_plugin_to_collect_from() {
		$this->assertSame( array( 'plugin', 'missing' ), array( self::todo( 'collect_items', array( 'source' => 'orders' ) )[0]['kind'], self::todo( 'collect_items', array( 'source' => 'orders' ) )[0]['plugin']['status'] ) );

		$own = array(
			'source' => 'custom',
			'plugin' => 'not-on-wordpress-org/x.php',
		);
		$this->assertSame( 'note', self::todo( 'collect_items', $own )[0]['kind'] );
	}

	/**
	 * An active Jetpack is connected, or its module turned on, from the chat.
	 */
	public function test_sets_up_jetpack() {
		$lacks  = array();
		$filter = static function ( $actions ) use ( &$lacks ) {
			$actions['shorten_urls'] = array_diff_key( $actions['shorten_urls'], array_flip( array( 'requires', 'hidden' ) ) );
			$actions['shorten_urls'] = $lacks + $actions['shorten_urls'];
			return $actions;
		};
		add_filter( 'jetpack_flow_actions', $filter );

		$lacks = array(
			'needs' => 'x',
			'setup' => 'connection',
		);
		$todo  = self::todo( 'shorten_urls', array() );
		$this->assertSame( array( array( 'jetpack', 'connection', '' ) ), array_map( static fn( $item ) => array( $item['kind'], $item['setup'], $item['module'] ), $todo ) );

		$lacks = array(
			'needs'  => 'x',
			'setup'  => 'module',
			'module' => 'shortlinks',
		);
		$todo  = self::todo( 'shorten_urls', array() );
		$this->assertSame( array( array( 'jetpack', 'module', 'shortlinks' ) ), array_map( static fn( $item ) => array( $item['kind'], $item['setup'], $item['module'] ), $todo ) );

		$lacks = array( 'available' => true );
		$this->assertSame( 'question', self::todo( 'shorten_urls', array() )[0]['kind'] );
		remove_filter( 'jetpack_flow_actions', $filter );
	}

	/**
	 * Without triggers or steps there is nothing to set up yet.
	 */
	public function test_unfinished_flow() {
		$this->assertSame( array(), Setup_Guide::steps( null ) );
		$this->assertSame( array(), Setup_Guide::steps( array( 'triggers' => array( 'post_published' ) ) ) );
	}
}
