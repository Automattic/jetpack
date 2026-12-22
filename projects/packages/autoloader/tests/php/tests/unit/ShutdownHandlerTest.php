<?php
/**
 * Shutdown handler test suite.
 *
 * @package automattic/jetpack-autoloader
 */

// We live in the namespace of the test autoloader to avoid many use statements.
namespace Automattic\Jetpack\Autoloader\jpCurrent;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Test suite class for the Shutdown_Handler.
 */
class ShutdownHandlerTest extends TestCase {

	/**
	 * The mock Plugins_Handler instance.
	 *
	 * @var Plugins_Handler|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $plugins_handler;

	/**
	 * Setup runs before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plugins_handler = $this->getMockBuilder( Plugins_Handler::class )
			->disableOriginalConstructor()
			->getMock();
	}

	/**
	 * Tests that the shutdown handler caches the plugins that need it.
	 */
	public function test_shutdown_caches_plugins() {
		$this->plugins_handler->expects( $this->once() )
			->method( 'get_plugins_to_cache' )
			->with( true )
			->willReturn( array( TEST_PLUGIN_DIR ) );
		$this->plugins_handler->expects( $this->once() )
			->method( 'cache_plugins' )
			->with( array( TEST_PLUGIN_DIR ) );

		// Mark that the plugins have been loaded so that we can perform a safe shutdown.
		do_action( 'plugins_loaded' );

		$handler = new Shutdown_Handler( $this->plugins_handler, array(), true );
		$handler();
	}

	/**
	 * Tests that the shutdown handler does not save an unchanged list again after something else deleted the cache.
	 */
	public function test_shutdown_does_not_save_unchanged_cache() {
		$this->plugins_handler->method( 'has_cache' )->willReturn( false );
		$this->plugins_handler->expects( $this->once() )
			->method( 'get_plugins_to_cache' )
			->with( true )
			->willReturn( array( TEST_PLUGIN_DIR ) );
		$this->plugins_handler->expects( $this->never() )
			->method( 'cache_plugins' );

		// Mark that the plugins have been loaded so that we can perform a safe shutdown.
		do_action( 'plugins_loaded' );

		$handler = new Shutdown_Handler( $this->plugins_handler, array( TEST_PLUGIN_DIR ), true );
		$handler();
	}

	/**
	 * Tests that the shutdown handler saves an empty list only when there is no cache.
	 *
	 * @testWith [true, 0]
	 *           [false, 1]
	 *
	 * @param bool $has_cache Whether there is a cache.
	 * @param int  $saves     How many times the cache should be saved.
	 */
	#[TestWith( array( true, 0 ) )]
	#[TestWith( array( false, 1 ) )]
	public function test_shutdown_saves_empty_list_only_without_cache( $has_cache, $saves ) {
		$this->plugins_handler->method( 'has_cache' )->willReturn( $has_cache );
		$this->plugins_handler->method( 'get_plugins_to_cache' )->willReturn( array() );
		$this->plugins_handler->expects( $this->exactly( $saves ) )
			->method( 'cache_plugins' )
			->with( array() );

		// Mark that the plugins have been loaded so that we can perform a safe shutdown.
		do_action( 'plugins_loaded' );

		$handler = new Shutdown_Handler( $this->plugins_handler, array(), true );
		$handler();
	}

	/**
	 * Tests that shutting down early empties the cache.
	 */
	public function test_shutdown_early_empties_cache() {
		$this->plugins_handler->expects( $this->once() )
			->method( 'cache_plugins' )
			->with( array() );

		// Do NOT run plugins_loaded so that the shutdown can be considered early.

		$handler = new Shutdown_Handler( $this->plugins_handler, array( TEST_PLUGIN_DIR ), true );
		$handler();
	}

	/**
	 * Tests that expected exceptions thrown during shutdown aren't propogated.
	 */
	public function test_shutdown_handles_exceptions() {
		$this->plugins_handler->expects( $this->once() )
			->method( 'get_plugins_to_cache' )
			->with( true )
			->willThrowException( new \RuntimeException() );
		$this->plugins_handler->expects( $this->once() )
			->method( 'cache_plugins' )
			->with( array() );

		// Mark that the plugins have been loaded so that we can perform a safe shutdown.
		do_action( 'plugins_loaded' );

		$handler = new Shutdown_Handler( $this->plugins_handler, array( TEST_PLUGIN_DIR ), true );
		$handler();
	}
}
