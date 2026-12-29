<?php
/**
 * Tests for the flows to start from.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Examples match the catalog.
 *
 * @covers \Automattic\Jetpack\Flow\Examples
 */
#[CoversClass( Examples::class )]
class Examples_Test extends BaseTestCase {

	/**
	 * Saving drops a trigger, action or setting that the catalog does not know, so nothing in an example may be lost.
	 */
	public function test_nothing_is_dropped_when_saved() {
		$categories = array_column( Examples::categories(), 'value' );
		foreach ( Examples::all() as $example ) {
			$saved = Flow_Store::sanitize_one( $example );
			$this->assertContains( $example['category'], $categories, $example['id'] );

			$this->assertSame( $example['triggers'], $saved['triggers'], $example['id'] );
			$this->assertSame( array_column( $example['steps'], 'type' ), array_column( $saved['steps'], 'type' ), $example['id'] );
			foreach ( $example['trigger_config'] as $id => $config ) {
				$this->assertSame( $config, array_intersect_key( $saved['trigger_config'][ $id ], $config ), $example['id'] );
			}
			foreach ( $example['steps'] as $i => $step ) {
				$this->assertSame( array(), array_diff_assoc( $step['config'], $saved['steps'][ $i ]['config'] ), $example['id'] );
				$this->assertSame( $step['only_if'], $saved['steps'][ $i ]['only_if'], $example['id'] );
			}
		}
	}

	/**
	 * A token that neither the trigger nor an earlier step gives would be empty in what is sent.
	 */
	public function test_tokens_have_a_value() {
		$actions = Catalog::actions();
		foreach ( Examples::all() as $example ) {
			// Engine::queue_flow() adds the last two.
			$given = array_merge( Catalog::trigger_tokens( $example['triggers'] ), array( 'site_name', 'site_url' ) );
			foreach ( Flow_Store::sanitize_one( $example )['steps'] as $step ) {
				preg_match_all( Engine::TOKEN, implode( ' ', $step['config'] ), $used );
				$needed = array_merge( $used[1], array_column( $step['only_if'], 'value' ) );
				$this->assertSame( array(), array_values( array_diff( $needed, $given ) ), $example['id'] . ': ' . $step['type'] );
				$given = array_merge( $given, $actions[ $step['type'] ]['outputs'] ?? array() );
			}
		}
	}

	/**
	 * The chat can only ask for accounts and recipients in a natural way; anything else must be filled in.
	 */
	public function test_only_accounts_and_recipients_are_left_out() {
		wp_set_current_user( 1 );
		foreach ( Examples::all() as $example ) {
			$asked = array_filter( Setup_Guide::steps( $example ), static fn( $item ) => 'question' === $item['kind'] );
			$this->assertSame( array(), array_diff( array_column( $asked, 'field' ), array( 'channel', 'chat_id', 'list_id', 'to' ) ), $example['id'] );
		}
	}
}
