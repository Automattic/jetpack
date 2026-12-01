<?php
/**
 * Tests for Jetpack_Tracks_Client.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Jetpack_Tracks_Client;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

/**
 * Jetpack_Tracks_Client test suite.
 *
 * @covers \Jetpack_Tracks_Client
 */
#[CoversClass( Jetpack_Tracks_Client::class )]
class Jetpack_Tracks_Client_Test extends BaseTestCase {

	/**
	 * Clean up the cookie.
	 */
	public function tear_down() {
		unset( $_COOKIE['tk_ai'] );
		parent::tear_down();
	}

	/**
	 * A valid `tk_ai` cookie is reused, and anything else is replaced by a new `jetpack:` id.
	 *
	 * Runs in a separate process because `get_anon_id()` memoizes in a function-static.
	 *
	 * @dataProvider provide_tk_ai_cookies
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $cookie   The `tk_ai` cookie the browser sends.
	 * @param bool   $is_kept Whether the cookie should be returned as the anon id.
	 */
	#[DataProvider( 'provide_tk_ai_cookies' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_get_anon_id( $cookie, $is_kept ) {
		$_COOKIE['tk_ai'] = $cookie;

		$anon_id = Jetpack_Tracks_Client::get_anon_id();

		if ( $is_kept ) {
			$this->assertSame( $cookie, $anon_id );
		} else {
			$this->assertNotSame( $cookie, $anon_id );
			$this->assertMatchesRegularExpression( '#^jetpack:[A-Za-z0-9+/=]{24}$#', $anon_id );
		}
	}

	/**
	 * Data provider for test_get_anon_id.
	 *
	 * @return array
	 */
	public static function provide_tk_ai_cookies() {
		return array(
			'unprefixed (Tracks JS, WooCommerce Analytics)' => array( 'Ab+/0123456789abcdefWXYZ', true ),
			'jetpack prefix'           => array( 'jetpack:Ab+/0123456789abcdefWXYZ', true ),
			'woo prefix'               => array( 'woo:Ab+/0123456789abcdefWXYZ', true ),
			'expired marker'           => array( 'expired', false ),
			'unprefixed, too short'    => array( 'Ab+/0123456789abcdefWXY', false ),
			'unprefixed, bad charset'  => array( 'Ab+/0123456789abcdefWX<>', false ),
			'uppercase prefix'         => array( 'WOO:Ab+/0123456789abcdefWXYZ', false ),
			'prefix without separator' => array( 'wooAb+/0123456789abcdefWXYZ', false ),
		);
	}
}
