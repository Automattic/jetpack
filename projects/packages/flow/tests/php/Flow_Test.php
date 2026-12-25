<?php
/**
 * Tests for flow storage and the token renderer.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Flow storage and token rendering.
 *
 * @covers \Automattic\Jetpack\Flow\Flow_Store
 * @covers \Automattic\Jetpack\Flow\Engine
 */
#[CoversClass( Engine::class )]
#[CoversClass( Flow_Store::class )]
class Flow_Test extends BaseTestCase {

	/**
	 * AI output is untrusted, so unknown triggers and actions must never be stored.
	 */
	public function test_sanitize_drops_unknown_triggers_and_actions() {
		$this->assertNull( Flow_Store::sanitize_one( array( 'triggers' => array( 'does_not_exist' ) ) ) );

		$flow = Flow_Store::sanitize_one(
			array(
				'name'     => 'Valid',
				'triggers' => array( 'post_published', 'page_published' ),
				'steps'    => array(
					array( 'type' => 'rm_rf' ),
					array(
						'type'   => 'webhook',
						'config' => array(
							'url'   => 'https://example.com/hook',
							'extra' => 'dropped',
						),
					),
				),
			)
		);

		$this->assertCount( 1, $flow['steps'] );
		$this->assertSame( 'webhook', $flow['steps'][0]['type'] );
		$this->assertArrayNotHasKey( 'extra', $flow['steps'][0]['config'] );
	}

	/**
	 * Unknown tokens must render empty rather than leaking the placeholder.
	 */
	public function test_render_replaces_known_tokens_and_blanks_unknown() {
		$this->assertSame(
			'Hi Ann, ',
			Engine::render( 'Hi {{ name }}, {{missing}}', array( 'name' => 'Ann' ) )
		);
	}

	/**
	 * Runs act as an administrator, so a visitor's text must stay a value and never become JSON.
	 */
	public function test_json_input_keeps_token_values_inside_their_string() {
		$payload = array( 'name' => 'Ann","role":"administrator' );

		$this->assertSame( array( 'user' => array( 'name' => $payload['name'] ) ), Engine::json_input( '{"user":{"name":"{{name}}"}}', $payload ) );
		$this->assertInstanceOf( \WP_Error::class, Engine::json_input( '{"id":{{name}}}', $payload ) );
	}
}
