<?php
/**
 * Unit tests for the Authorize_Redirect webhook handler.
 *
 * @package automattic/jetpack-connection
 * @see \Automattic\Jetpack\Connection\Webhooks\Authorize_Redirect
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Connection\Webhooks\Authorize_Redirect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Unit tests for the Authorize_Redirect webhook handler.
 *
 * @covers \Automattic\Jetpack\Connection\Webhooks\Authorize_Redirect
 */
#[CoversClass( Authorize_Redirect::class )]
class Authorize_Redirect_Test extends TestCase {

	/**
	 * Add the redirect hosts the handler allows, as `handle()` does.
	 */
	public function setUp(): void {
		parent::setUp();
		add_filter( 'allowed_redirect_hosts', array( Authorize_Redirect::class, 'add_allowed_redirect_hosts' ) );
	}

	/**
	 * Remove the redirect hosts again.
	 */
	public function tearDown(): void {
		remove_filter( 'allowed_redirect_hosts', array( Authorize_Redirect::class, 'add_allowed_redirect_hosts' ) );
		parent::tearDown();
	}

	/**
	 * Data provider for test_is_allowed_dest_url.
	 *
	 * @return array
	 */
	public static function provide_dest_urls() {
		return array(
			'WordPress.com checkout' => array( 'https://wordpress.com/checkout/jetpack/jetpack_backup_t1_yearly', true ),
			'jetpack.com'            => array( 'https://jetpack.com/redirect/?source=bh', true ),
			'Calypso dev env'        => array( 'http://calypso.localhost:3000/checkout/jetpack/x', true ),
			'Calypso staging env'    => array( 'https://wpcalypso.wordpress.com/checkout/jetpack/x', true ),
			'Calypso horizon env'    => array( 'https://horizon.wordpress.com/checkout/jetpack/x', true ),
			'the site itself'        => array( 'SITE', true ),
			'another host'           => array( 'https://not-allowed.example/x', false ),
			'lookalike host'         => array( 'https://wordpress.com.not-allowed.example/x', false ),
			'missing'                => array( null, false ),
			'empty'                  => array( '', false ),
		);
	}

	/**
	 * Test which destination URLs the handler accepts: the site and the hosts it allows, nothing else.
	 *
	 * @dataProvider provide_dest_urls
	 *
	 * @param string|null $dest_url The destination URL, or 'SITE' for a URL on the site itself.
	 * @param bool        $expected Whether the handler should accept it.
	 */
	#[DataProvider( 'provide_dest_urls' )]
	public function test_is_allowed_dest_url( $dest_url, $expected ) {
		if ( 'SITE' === $dest_url ) {
			$dest_url = admin_url( 'edit.php' );
		}

		$method = new ReflectionMethod( Authorize_Redirect::class, 'is_allowed_dest_url' );
		$method->setAccessible( true );

		$this->assertSame( $expected, $method->invoke( new Authorize_Redirect( new Manager() ), $dest_url ) );
	}
}
