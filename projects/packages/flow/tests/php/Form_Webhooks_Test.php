<?php
/**
 * Tests for the addresses that steps may send to or download from.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Integrations;

use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Store;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Addresses outside the site.
 *
 * @covers \Automattic\Jetpack\Flow\Integrations\Form_Webhooks
 * @covers \Automattic\Jetpack\Flow\Engine
 */
#[CoversClass( Form_Webhooks::class )]
#[CoversClass( Engine::class )]
class Form_Webhooks_Test extends BaseTestCase {

	/**
	 * Addresses requested.
	 *
	 * @var string[]
	 */
	public $requested = array();

	/**
	 * Where the first address redirects to, if anywhere.
	 *
	 * @var string
	 */
	public $redirect = '';

	/**
	 * Answer requests below the code that follows redirects, so nothing leaves the computer.
	 *
	 * @before
	 */
	#[Before]
	public function replace_network() {
		wp_set_current_user( 1 );
		add_action( 'requests-requests.before_request', array( $this, 'use_fake_transport' ), 10, 5 );
	}

	/**
	 * Put the network back.
	 *
	 * @after
	 */
	#[After]
	public function restore_network() {
		remove_action( 'requests-requests.before_request', array( $this, 'use_fake_transport' ) );
	}

	/**
	 * Replace the transport of a request.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Headers.
	 * @param mixed  $data    Body.
	 * @param string $type    Method.
	 * @param array  $options Options.
	 */
	public function use_fake_transport( $url, $headers, $data, $type, &$options ) {
		$options['transport'] = new class( $this ) implements \WpOrg\Requests\Transport {
			/**
			 * Test.
			 *
			 * @var Form_Webhooks_Test
			 */
			private $test;

			/**
			 * Remember the test.
			 *
			 * @param Form_Webhooks_Test $test Test.
			 */
			public function __construct( $test ) {
				$this->test = $test;
			}

			/**
			 * Answer with a redirect, or an empty page.
			 *
			 * @param string $url     URL.
			 * @param array  $headers Headers.
			 * @param mixed  $data    Body.
			 * @param array  $options Options.
			 * @return string
			 */
			public function request( $url, $headers = array(), $data = array(), $options = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$this->test->requested[] = $url;
				$response                = '' !== $this->test->redirect && 1 === count( $this->test->requested )
					? "HTTP/1.1 302 Found\r\nLocation: {$this->test->redirect}"
					: "HTTP/1.1 200 OK\r\nContent-Length: 0";
				// A download gets its body in a file.
				return empty( $options['filename'] ) ? $response . "\r\n\r\n" : $response;
			}

			/**
			 * Not used.
			 *
			 * @param array $requests Requests.
			 * @param array $options  Options.
			 * @return array
			 */
			public function request_multiple( $requests, $options ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return array();
			}

			/**
			 * Always works.
			 *
			 * @param array $capabilities Capabilities.
			 * @return bool
			 */
			public static function test( $capabilities = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return true;
			}
		};
	}

	/**
	 * Steps, addresses, and whether they may be used.
	 *
	 * @return array
	 */
	public static function provide_addresses() {
		$cases = array();
		foreach ( array( 'webhook', 'post_to_url', 'add_media' ) as $type ) {
			$cases[ "$type, public" ]         = array( $type, 'https://1.0.0.1/a.png', true );
			$cases[ "$type, cloud metadata" ] = array( $type, 'https://169.254.169.254/a.png', false );
			$cases[ "$type, Azure" ]          = array( $type, 'https://168.63.129.16/a.png', false );
			$cases[ "$type, this computer" ]  = array( $type, 'https://127.0.0.1/a.png', false );
			// What visitors sent must not travel in the open; a file to download may.
			$cases[ "$type, unencrypted" ] = array( $type, 'http://1.0.0.1/a.png', 'add_media' === $type );
		}
		return $cases;
	}

	/**
	 * No step may reach addresses inside the network of the site.
	 *
	 * @dataProvider provide_addresses
	 * @param string $type    Action ID.
	 * @param string $url     URL.
	 * @param bool   $allowed Whether it may be requested.
	 */
	#[DataProvider( 'provide_addresses' )]
	public function test_refuses_unsafe_addresses( $type, $url, $allowed ) {
		$this->run_step( $type, $url );
		$this->assertSame( $allowed ? array( $url ) : array(), $this->requested );
	}

	/**
	 * An address that is safe must not lead to one that is not.
	 *
	 * @dataProvider provide_addresses
	 * @param string $type    Action ID.
	 * @param string $url     URL.
	 * @param bool   $allowed Whether it may be requested.
	 */
	#[DataProvider( 'provide_addresses' )]
	public function test_refuses_redirects_to_unsafe_addresses( $type, $url, $allowed ) {
		$this->redirect = $url;
		$result         = $this->run_step( $type, 'https://1.1.1.1/a.png' );
		$this->assertSame( $allowed ? array( 'https://1.1.1.1/a.png', $url ) : array( 'https://1.1.1.1/a.png' ), $this->requested );
		if ( ! $allowed ) {
			$this->assertInstanceOf( \WP_Error::class, $result );
		}
	}

	/**
	 * An unencrypted address is pointed out while editing, not when the first run fails.
	 */
	public function test_unencrypted_addresses_keep_a_flow_off() {
		foreach ( array( 'webhook', 'post_to_url' ) as $type ) {
			foreach ( array( 'http', 'https' ) as $scheme ) {
				$flow = Flow_Store::save(
					array(
						'name'     => 'Send',
						'enabled'  => true,
						'triggers' => array( 'inbound_event' ),
						'steps'    => array(
							array(
								'type'   => $type,
								'config' => array( 'url' => "$scheme://example.com/" ),
							),
						),
					)
				);
				$this->assertSame( 'https' === $scheme, $flow['enabled'], "$type, $scheme" );
			}
		}
	}

	/**
	 * Run a step with an address.
	 *
	 * @param string $type Action ID.
	 * @param string $url  URL.
	 * @return array|\WP_Error
	 */
	private function run_step( $type, $url ) {
		return Engine::run_step(
			array(
				'type'   => $type,
				'config' => array( 'url' => $url ),
			),
			array( 'email' => 'ann@example.com' ),
			get_current_user_id()
		);
	}
}
