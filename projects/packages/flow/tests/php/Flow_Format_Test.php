<?php
/**
 * Tests for the versions of saved flows.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Tests for Flow_Format.
 *
 * @covers \Automattic\Jetpack\Flow\Flow_Format
 */
#[CoversClass( Flow_Format::class )]
class Flow_Format_Test extends BaseTestCase {

	/**
	 * Save a flow as some version of the plugin would have.
	 *
	 * @param array $definition Definition.
	 * @return int
	 */
	private static function store( $definition ) {
		$id = wp_insert_post(
			array(
				'post_type'   => Flow_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Old flow',
			)
		);
		update_post_meta( $id, Flow_Post_Type::META_DEFINITION, wp_slash( wp_json_encode( $definition, JSON_UNESCAPED_SLASHES ) ) );
		return $id;
	}

	/**
	 * A flow with one trigger is upgraded once and saved.
	 */
	public function test_old_flow_is_upgraded_and_saved() {
		$id = self::store(
			array(
				'trigger' => array( 'type' => 'post_published' ),
				'steps'   => array(),
			)
		);

		$flow = Flow_Store::get( $id );

		$this->assertSame( array( 'post_published' ), $flow['triggers'] );
		$this->assertTrue( $flow['enabled'] );
		$saved = json_decode( get_post_meta( $id, Flow_Post_Type::META_DEFINITION, true ), true );
		$this->assertSame( Flow_Format::VERSION, $saved['version'] );
	}

	/**
	 * After a downgrade, a newer flow is off and keeps its definition.
	 */
	public function test_newer_flow_is_kept_and_not_run() {
		$id     = self::store(
			array(
				'version'  => Flow_Format::VERSION + 1,
				'triggers' => array( 'post_published' ),
			)
		);
		$before = get_post_meta( $id, Flow_Post_Type::META_DEFINITION, true );

		$this->assertFalse( Flow_Store::get( $id )['enabled'] );
		$result = Flow_Store::save( array( 'triggers' => array( 'post_published' ) ), $id );
		$this->assertSame( 'flow_unreadable', $result->get_error_code() );
		$this->assertSame( $before, get_post_meta( $id, Flow_Post_Type::META_DEFINITION, true ) );
	}
}
