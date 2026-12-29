<?php
/**
 * Tests for the descriptions of values.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Subjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * What values mean, and what conditions can compare them with.
 *
 * @covers \Automattic\Jetpack\Flow\Values
 * @covers \Automattic\Jetpack\Flow\Flow_Check
 * @covers \Automattic\Jetpack\Flow\Triggers\Subjects
 */
#[CoversClass( Values::class )]
#[CoversClass( Flow_Check::class )]
#[CoversClass( Subjects::class )]
class Values_Test extends BaseTestCase {

	/**
	 * A new value without a description would leave AI apps and people guessing.
	 */
	public function test_every_value_is_described() {
		$names = array();
		foreach ( Catalog::triggers() as $trigger ) {
			$names = array_merge( $names, empty( $trigger['described'] ) ? array() : $trigger['tokens'] );
		}
		$names = array_filter( array_unique( $names ), static fn( $name ) => ! preg_match( '/_id$/', $name ) );
		$this->assertSame( array(), array_values( array_diff( $names, array_keys( Values::all() ) ) ) );
	}

	/**
	 * Conditions on orders, and part of the message when they can never hold.
	 *
	 * @return array[]
	 */
	public static function provide_conditions() {
		return array(
			'status'                     => array( 'woo_new_order', 'order_status', 'is', 'completed', '' ),
			'misspelled status'          => array( 'woo_new_order', 'order_status', 'is', 'complete', 'completed, refunded' ),
			'one of several is wrong'    => array( 'woo_new_order', 'order_status', 'one_of', 'completed, paid', '"paid" is not an option' ),
			'part of a status'           => array( 'woo_new_order', 'order_status', 'contains', 'complete', '' ),
			'number'                     => array( 'woo_new_order', 'customer_orders', 'at_least', '2', '' ),
			'text as a number'           => array( 'woo_new_order', 'products', 'at_least', '2', 'not a number' ),
			'time of an order'           => array( 'woo_new_order', 'current_time', 'between', '18:00, 09:00', '' ),
			'range of numbers'           => array( 'woo_new_order', 'order_total', 'between', '50, 100', '' ),
			'range the wrong way'        => array( 'woo_new_order', 'order_total', 'between', '100, 50', 'the lower one first' ),
			'range of text'              => array( 'woo_new_order', 'products', 'between', '1, 2', 'not a number' ),
			'unknown value'              => array( 'woo_new_order', 'order_state', 'is', 'completed', 'nothing gives "order_state"' ),
			'field of a webhook'         => array( 'inbound_event', 'order_status', 'is', 'complete', '' ),
			'answer in a form'           => array( 'form_submitted', 'favourite_colour', 'is', 'red', '' ),
			'not both triggers are ours' => array( 'theirs', 'order_status', 'is', 'complete', '' ),
		);
	}

	/**
	 * A condition that can never hold must not be switched on, but values that others name may hold anything.
	 *
	 * @dataProvider provide_conditions
	 *
	 * @param string $trigger Trigger ID.
	 * @param string $value   Name of the value.
	 * @param string $is      Operator.
	 * @param string $to      What to compare with.
	 * @param string $problem Part of the message, or empty.
	 */
	#[DataProvider( 'provide_conditions' )]
	public function test_conditions_are_checked( $trigger, $value, $is, $to, $problem ) {
		require_once __DIR__ . '/stubs/wc-get-order.php';
		$theirs  = static fn( $triggers ) => $triggers + array(
			'theirs' => array(
				'label'  => 'Theirs',
				'tokens' => array( 'order_status' ),
			),
		);
		add_filter( 'jetpack_flow_triggers', $theirs );
		$missing = Flow_Check::missing(
			array(
				'triggers' => 'theirs' === $trigger ? array( 'woo_new_order', 'theirs' ) : array( $trigger ),
				'steps'    => array(
					array(
						'type'    => 'continue_if',
						'config'  => array(),
						'only_if' => array( compact( 'value', 'is', 'to' ) ),
					),
				),
			)
		);
		remove_filter( 'jetpack_flow_triggers', $theirs );

		$found = implode( ' ', array_column( array_filter( $missing, static fn( $item ) => 'only_if' === $item['field'] ), 'message' ) );
		if ( '' === $problem ) {
			$this->assertSame( '', $found );
		} else {
			$this->assertStringContainsString( $problem, $found );
		}
	}

	/**
	 * A run drops the values in Subjects::VALUES when it is saved, so each must be there again when it is read.
	 */
	public function test_subjects_give_what_runs_leave_out() {
		$user    = wp_insert_user(
			array(
				'user_login' => uniqid( 'ann' ),
				'user_pass'  => 'x',
			)
		);
		$post    = wp_insert_post( array( 'post_title' => 'Mug' ) );
		$comment = wp_insert_comment( array( 'comment_post_ID' => $post ) );
		$review  = wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_type'    => 'review',
			)
		);

		$this->assertEqualsCanonicalizing( Subjects::VALUES['user'], array_keys( Subjects::read( 'user', $user ) ) );
		$this->assertEqualsCanonicalizing( Subjects::VALUES['post'], array_keys( Subjects::read( 'post', $post ) ) );
		$this->assertEqualsCanonicalizing( Subjects::VALUES['comment'], array_keys( (array) Subjects::read( 'comment', $comment ) + (array) Subjects::read( 'comment', $review ) ) );

		wp_trash_comment( $comment );
		wp_trash_post( $post );
		$this->assertNull( Subjects::read( 'comment', $comment ) );
		$this->assertNull( Subjects::read( 'post', $post ) );
	}
}
