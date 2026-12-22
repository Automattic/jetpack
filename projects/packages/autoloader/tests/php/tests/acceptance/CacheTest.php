<?php
/**
 * Acceptance test suite for the current autoloader.
 *
 * @package automattic/jetpack-autoloader
 */

use Automattic\Jetpack\Autoloader\jpCurrent\Plugins_Handler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test suite class for verifying the functionality of the current autoloader's cache mechanism.
 *
 * @runTestsInSeparateProcesses Ensure each test has a fresh process as if it was a real request.
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class CacheTest extends Acceptance_TestCase {

	/**
	 * Tests that the autoloader erases the cache if the shutdown action happens before plugins are finished loading.
	 */
	public function test_autoloader_does_not_save_cache_on_early_shutdown() {
		// Cache the plugin so we can detect if it was erased.
		$this->cache_plugin( Test_Plugin_Factory::CURRENT );

		// Load and prematurely shutdown the autoloader.
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( false );

		// Make sure the autoloader worked as expected.
		$this->assertAutoloaderVersion( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderResetCount( 0 );
		$this->assertAutoloaderFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderCacheEmpty();
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Current\UniqueTestClass::class );
	}

	/**
	 * Tests that the autoloader does not write the cache when the active plugins have not changed.
	 */
	public function test_autoloader_does_not_write_unchanged_cache() {
		// Cache the plugin so that the cache is unchanged.
		$this->cache_plugin( Test_Plugin_Factory::CURRENT );

		// Load the autoloader.
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );

		// We're going to erase the cache before we shut the autoloader down.
		// Since the cache is only loaded when the autoloader is, we can
		// do this to detect whether or not the cache is updated.
		$this->erase_cache();

		// Trigger the shutdown now and it should NOT update the cache.
		$this->trigger_shutdown( true );

		// Make sure the autoloader worked as expected.
		$this->assertAutoloaderVersion( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderResetCount( 0 );
		$this->assertAutoloaderFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderCacheEmpty();
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Current\UniqueTestClass::class );
	}

	/**
	 * Tests that the autoloader does not reset when it encounters unknown plugins that are in the cache already.
	 */
	public function test_autoloader_does_not_reset_when_unknown_plugins_are_cached() {
		// Cache the plugins so that they will not be unknown.
		$this->cache_plugin( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ) );

		// Load and shutdown the autoloaders safely.
		$this->execute_autoloader_chain(
			array(
				self::CURRENT_MU,
				Test_Plugin_Factory::CURRENT,
			),
			true
		);

		// Make sure the autoloader worked as expected.
		$this->assertAutoloaderVersion( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderResetCount( 0 );
		$this->assertAutoloaderFoundUnknown( self::CURRENT_MU );
		$this->assertAutoloaderCacheEquals( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ) );
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\SharedTestClass::class );

		$this->markTestIncomplete( 'The autoloader does not currently support PSR-4 loading from multiple directories.' );
		// @phan-suppress-next-line PhanPluginUnreachableCode
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Current\UniqueTestClass::class );
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Currentmu\UniqueTestClass::class );
	}

	/**
	 * Tests that the autoloader is able to add new plugins to the cache.
	 */
	public function test_autoloader_adds_new_plugins_to_cache() {
		// Cache only one of the plugins so that it won't be unknown.
		$this->cache_plugin( array( Test_Plugin_Factory::CURRENT ) );

		// Load and shutdown the autoloaders safely.
		$this->execute_autoloader_chain(
			array(
				self::CURRENT_MU,
				Test_Plugin_Factory::CURRENT,
			),
			true
		);

		// Make sure the autoloader worked as expected.
		$this->assertAutoloaderVersion( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderResetCount( 0 );
		$this->assertAutoloaderFoundUnknown( self::CURRENT_MU );
		$this->assertAutoloaderCacheEquals( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ) );
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\SharedTestClass::class );

		$this->markTestIncomplete( 'The autoloader does not currently support PSR-4 loading from multiple directories.' );
		// @phan-suppress-next-line PhanPluginUnreachableCode
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Current\UniqueTestClass::class );
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Currentmu\UniqueTestClass::class );
	}

	/**
	 * Tests that the autoloader resolves symlinks to plugins pulled from cache so that those environments can be handled correctly.
	 */
	public function test_autoloader_resolves_cached_symlinks() {
		$symlink_key = 'current_symlink';

		// Install the autoloader as a symlink so that we can execute it.
		$this->install_autoloader_symlink( Test_Plugin_Factory::CURRENT, false, $symlink_key );

		// Store the symlink in the cache so that we can make sure it is resolved correctly.
		$this->cache_plugin( $symlink_key );

		// Load and shutdown the autoloader safely.
		$this->load_plugin_autoloader( $symlink_key );
		$this->trigger_shutdown( true );

		// Make sure the autoloader worked as expected.
		$this->assertAutoloaderVersion( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderResetCount( 0 );
		$this->assertAutoloaderNotFoundUnknown( $symlink_key );
		// The cache shouldn't get updated since nothing has technically changed.
		$this->assertAutoloaderCacheEquals( $symlink_key );
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Current\UniqueTestClass::class );
	}

	/**
	 * Tests that the autoloader does not cache plugins that are about to deactivate.
	 */
	public function test_autoloader_does_not_cache_deactivating_plugins() {
		// Store the plugin in the cache so that we can watch for removal.
		$this->cache_plugin( Test_Plugin_Factory::CURRENT );

		// Make sure that we're deactivating the plugin in the request.
		$_REQUEST['_wpnonce'] = '123abc';
		$_REQUEST['action']   = 'deactivate';
		$_REQUEST['plugin']   = Test_Plugin_Factory::CURRENT . '/' . Test_Plugin_Factory::CURRENT . '.php';

		// Load and shutdown the autoloader safely.
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		// Make sure the autoloader worked as expected.
		$this->assertAutoloaderVersion( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderResetCount( 0 );
		// Even though not active the plugin should be seen becasue of the request parameters.
		$this->assertAutoloaderNotFoundUnknown( Test_Plugin_Factory::CURRENT );
		// The cache should be empty since the deactivating plugin was removed.
		$this->assertAutoloaderCacheEmpty();
		$this->assertAutoloaderProvidesClass( \Automattic\Jetpack\AutoloaderTesting\Current\UniqueTestClass::class );
	}

	/**
	 * Tests that a plugin the options hold is never saved to the cache, where it would outlive its deactivation.
	 *
	 * @dataProvider provide_cached_before
	 *
	 * @param bool $cached   Whether the plugin is in the cache when the request starts.
	 * @param bool $sitewide Whether the plugin is active for the whole network.
	 */
	#[DataProvider( 'provide_cached_before' )]
	public function test_autoloader_does_not_cache_plugins_in_the_options( $cached, $sitewide ) {
		set_test_is_multisite( $sitewide );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		if ( $cached ) {
			$this->cache_plugin( Test_Plugin_Factory::CURRENT );
		}

		$this->execute_autoloader_chain( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ), true );

		// The mu-plugin is in no option, so it still needs its entry.
		$this->assertAutoloaderCacheEquals( self::CURRENT_MU );
	}

	/**
	 * Provides the states a request can start from.
	 *
	 * @return array[]
	 */
	public static function provide_cached_before() {
		return array(
			'no cache yet'                       => array( false, false ),
			'cached by an older version'         => array( true, false ),
			'network active, no cache yet'       => array( false, true ),
			'network active, cached by an older' => array( true, true ),
		);
	}

	/**
	 * Tests that an empty list is saved, since WordPress queries the database for a missing transient on every request.
	 */
	public function test_autoloader_saves_empty_cache() {
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT );

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertSame( array(), get_transient( Plugins_Handler::TRANSIENT_KEY ) );
	}

	/**
	 * Tests that a plugin deactivated by code is not cached by the request that deactivated it.
	 */
	public function test_autoloader_does_not_cache_plugin_deactivated_by_code() {
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT );

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		add_test_option( 'active_plugins', array() );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Tests that a plugin activated by code is not cached, since the next request finds it in the options.
	 */
	public function test_autoloader_does_not_cache_plugin_activated_by_code() {
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Tests that a plugin loaded by code is cached when only a filter marks it active, as the filter may be
	 * added after the first autoloader has read the options.
	 *
	 * @dataProvider provide_options
	 *
	 * @param bool $sitewide Whether the filter is on the network option.
	 */
	#[DataProvider( 'provide_options' )]
	public function test_autoloader_caches_plugin_added_to_the_options_by_a_filter( $sitewide ) {
		set_test_is_multisite( $sitewide );
		$this->load_plugin_autoloader( self::CURRENT_MU );

		$slug = Test_Plugin_Factory::CURRENT . '/' . Test_Plugin_Factory::CURRENT . '.php';
		add_filter(
			$sitewide ? 'site_option_active_sitewide_plugins' : 'option_active_plugins',
			function ( $plugins ) use ( $slug, $sitewide ) {
				return array_merge( (array) $plugins, $sitewide ? array( $slug => 1 ) : array( $slug ) );
			}
		);
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderNotFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderCacheEquals( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ) );
	}

	/**
	 * Tests that a plugin loaded by code is cached when the filter that marked it active is gone at shutdown.
	 *
	 * @dataProvider provide_options
	 *
	 * @param bool $sitewide Whether the filter is on the network option.
	 */
	#[DataProvider( 'provide_options' )]
	public function test_autoloader_caches_plugin_when_its_filter_is_removed( $sitewide ) {
		global $test_filters;
		set_test_is_multisite( $sitewide );

		$slug   = Test_Plugin_Factory::CURRENT . '/' . Test_Plugin_Factory::CURRENT . '.php';
		$filter = $sitewide ? 'site_option_active_sitewide_plugins' : 'option_active_plugins';
		add_filter( $filter, fn() => $sitewide ? array( $slug => 1 ) : array( $slug ) );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		unset( $test_filters[ $filter ] );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( Test_Plugin_Factory::CURRENT );
	}

	/**
	 * Tests that a network active plugin is not cached when the object cache was flushed during the request.
	 */
	public function test_autoloader_does_not_cache_network_plugin_after_flush() {
		set_test_is_multisite( true );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, true );

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		wp_cache_flush();
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Tests that a plugin loaded by code is cached when a filter hides it from the options.
	 *
	 * @dataProvider provide_options
	 *
	 * @param bool $sitewide Whether the filter is on the network option.
	 */
	#[DataProvider( 'provide_options' )]
	public function test_autoloader_caches_loaded_plugin_hidden_from_the_options( $sitewide ) {
		set_test_is_multisite( $sitewide );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		add_filter( $sitewide ? 'site_option_active_sitewide_plugins' : 'option_active_plugins', fn() => array() );

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( Test_Plugin_Factory::CURRENT );
	}

	/**
	 * Provides the options that hold active plugins.
	 *
	 * @return array[]
	 */
	public static function provide_options() {
		return array(
			'site option'    => array( false ),
			'network option' => array( true ),
		);
	}
}
