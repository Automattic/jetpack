<?php
/**
 * Tests for the Flow abilities.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Abilities;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Flow abilities.
 *
 * @covers \Automattic\Jetpack\Flow\Abilities\Flow_Abilities
 */
#[CoversClass( Flow_Abilities::class )]
class Flow_Abilities_Test extends TestCase {

	/**
	 * Only deleting and sending cannot be undone, and only the getters and trying out a decision are read-only.
	 */
	public function test_annotations_match_what_each_ability_does() {
		$abilities = Flow_Abilities::get_abilities();

		foreach ( $abilities as $slug => $ability ) {
			$annotations = $ability['meta']['annotations'];
			$this->assertSame( (bool) preg_match( '~/(get-|decide$)~', $slug ), $annotations['readonly'], $slug );
			$this->assertSame( (bool) preg_match( '~/(delete-|run-action$)~', $slug ), $annotations['destructive'], $slug );
			$this->assertTrue( $ability['meta']['mcp']['public'], $slug );
			if ( empty( $ability['input_schema']['required'] ) && $annotations['readonly'] ) {
				// Without a default, WordPress rejects a call that sends no input.
				$this->assertSame( array(), $ability['input_schema']['default'] ?? null, $slug );
			}
		}
	}

	/**
	 * Agent mistakes must come back as errors that name the fix, not be dropped silently.
	 *
	 * @param array  $input Ability input.
	 * @param string $code  Expected error code.
	 * @dataProvider provide_invalid_flows
	 */
	#[DataProvider( 'provide_invalid_flows' )]
	public function test_save_flow_rejects_unknown_ids_and_fields( $input, $code ) {
		$result = Flow_Abilities::save_flow( $input );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * Invalid flows.
	 *
	 * @return array
	 */
	public static function provide_invalid_flows() {
		return array(
			'no trigger'      => array( array( 'name' => 'Empty' ), 'jetpack_flow_missing_triggers' ),
			'unknown trigger' => array( array( 'triggers' => array( 'nope' ) ), 'jetpack_flow_invalid_trigger' ),
			'unknown action'  => array(
				array(
					'triggers' => array( 'post_published' ),
					'steps'    => array( array( 'type' => 'rm_rf' ) ),
				),
				'jetpack_flow_invalid_action',
			),
			'AI recipient'    => array(
				array(
					'triggers' => array( 'post_published' ),
					'steps'    => array(
						array(
							'type'   => 'email_user',
							'config' => array( 'email' => '{{ai_text}}' ),
						),
					),
				),
				'ai_target',
			),
			'unknown field'   => array(
				array(
					'triggers' => array( 'post_published' ),
					'steps'    => array(
						array(
							'type'   => 'webhook',
							'config' => array( 'bogus' => 'x' ),
						),
					),
				),
				'jetpack_flow_invalid_config',
			),
		);
	}

	/**
	 * The catalog filters must narrow each list independently.
	 */
	public function test_catalog_filters_by_kind_and_search() {
		$triggers = Flow_Abilities::get_flow_catalog( array( 'kind' => 'triggers' ) );
		$this->assertNotEmpty( $triggers['triggers'] );
		$this->assertSame( array(), $triggers['actions'] );

		$found = Flow_Abilities::get_flow_catalog( array( 'search' => 'webhook' ) );
		$this->assertContains( 'webhook', array_column( $found['actions'], 'id' ) );
		$this->assertNotContains( 'post_published', array_column( $found['triggers'], 'id' ) );
	}

	/**
	 * AI apps see Flow without any setup, and a site can still turn it off.
	 */
	public function test_abilities_are_on_unless_a_site_turns_them_off() {
		add_filter( 'jetpack_wp_abilities_enabled', '__return_false' );
		remove_action( 'wp_abilities_api_init', array( Flow_Abilities::class, 'register_abilities' ) );
		Flow_Abilities::init();

		$this->assertFalse( has_action( 'wp_abilities_api_init', array( Flow_Abilities::class, 'register_abilities' ) ) );

		remove_filter( 'jetpack_wp_abilities_enabled', '__return_false' );
		Flow_Abilities::init();

		$this->assertNotFalse( has_action( 'wp_abilities_api_init', array( Flow_Abilities::class, 'register_abilities' ) ) );
	}

	/**
	 * PHPUnit's WP_Error assertion, since the base TestCase has none.
	 *
	 * @param mixed $actual Value to check.
	 */
	private function assertWPError( $actual ) {
		$this->assertInstanceOf( \WP_Error::class, $actual );
	}
}
