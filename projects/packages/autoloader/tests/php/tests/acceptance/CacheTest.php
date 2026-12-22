<?php
/**
 * Acceptance test suite for the current autoloader.
 *
 * @package automattic/jetpack-autoloader
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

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
	 * An older version of the autoloader, for tests that need a second plugin that is not an mu-plugin.
	 */
	private const OLDER_VERSION = '2.6.0.0';

	/**
	 * The current plugin as an option's value: the site option has plugins as values, the network option as keys.
	 */
	private const ACTIVE_CURRENT = array(
		Test_Plugin_Factory::CURRENT . '/' . Test_Plugin_Factory::CURRENT . '.php' => Test_Plugin_Factory::CURRENT . '/' . Test_Plugin_Factory::CURRENT . '.php',
	);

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
	 * Tests that a plugin is not cached when its activation in wp-admin failed after it was loaded.
	 */
	public function test_autoloader_does_not_cache_plugin_that_failed_to_activate() {
		$_REQUEST['_wpnonce'] = '123abc';
		$_REQUEST['action']   = 'activate';
		$_REQUEST['plugin']   = Test_Plugin_Factory::CURRENT . '/' . Test_Plugin_Factory::CURRENT . '.php';

		$this->execute_autoloader_chain( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ), true );

		$this->assertAutoloaderNotFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderCacheEquals( self::CURRENT_MU );
	}

	/**
	 * Tests that a plugin the options hold is never saved to the cache.
	 *
	 * @dataProvider provide_active_states
	 *
	 * @param bool $cached   Whether the plugin is in the cache when the request starts.
	 * @param bool $sitewide Whether the plugin is active for the whole network.
	 */
	#[DataProvider( 'provide_active_states' )]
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
	public static function provide_active_states() {
		return array(
			'cached by an older version'                 => array( true, false ),
			'network active, no cache yet'               => array( false, true ),
			'network active, cached by an older version' => array( true, true ),
		);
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
	 *
	 * @testWith [false]
	 *           [true]
	 *
	 * @param bool $sitewide Whether the plugin is activated for the whole network.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function test_autoloader_does_not_cache_plugin_activated_by_code( $sitewide ) {
		set_test_is_multisite( $sitewide );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Tests that a plugin loaded by code is cached when only a filter marks it active, as the filter may be
	 * added after the first autoloader has read the options.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_caches_plugin_added_to_the_options_by_a_filter( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );
		$this->load_plugin_autoloader( self::CURRENT_MU );

		add_filter( $filter, fn() => self::ACTIVE_CURRENT );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderNotFoundUnknown( Test_Plugin_Factory::CURRENT );
		$this->assertAutoloaderCacheEquals( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ) );
	}

	/**
	 * Tests that a plugin loaded by code is cached when the filter that marked it active is gone at shutdown.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_caches_plugin_when_its_filter_is_removed( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );

		$callback = fn() => self::ACTIVE_CURRENT;
		add_filter( $filter, $callback );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		remove_filter( $filter, $callback );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( Test_Plugin_Factory::CURRENT );
	}

	/**
	 * Tests that a plugin loaded by code is cached when its filter is gone by the time the options are read again.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_caches_plugin_when_its_filter_runs_once( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );

		$callback = function () use ( $filter, &$callback ) {
			remove_filter( $filter, $callback );
			return self::ACTIVE_CURRENT;
		};
		add_filter( $filter, $callback );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( Test_Plugin_Factory::CURRENT );
	}

	/**
	 * Tests that a plugin loaded by code is cached when its filter is removed and another plugin has the latest autoloader.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_caches_later_plugin_when_its_filter_is_removed( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );
		$this->load_plugin_autoloader( self::CURRENT_MU );

		$callback = fn() => self::ACTIVE_CURRENT;
		add_filter( $filter, $callback );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		remove_filter( $filter, $callback );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( array( self::CURRENT_MU, Test_Plugin_Factory::CURRENT ) );
	}

	/**
	 * Tests that a plugin with an older autoloader is cached when only a filter marks it active.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_caches_older_plugin_added_to_the_options_by_a_filter( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );
		$this->install_autoloaders( self::OLDER_VERSION );
		$this->load_plugin_autoloader( self::CURRENT_MU );

		$slug = basename( $this->get_autoloader_path( self::OLDER_VERSION ) );
		add_filter( $filter, fn() => array( "$slug/$slug.php" => "$slug/$slug.php" ) );
		$this->load_plugin_autoloader( self::OLDER_VERSION );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderNotFoundUnknown( self::OLDER_VERSION );
		$this->assertAutoloaderCacheEquals( array( self::CURRENT_MU, self::OLDER_VERSION ) );
	}

	/**
	 * Tests that a deactivated plugin is not cached when a filter adds another plugin to the options.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_does_not_cache_deactivated_plugin_when_a_filter_adds_another( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		add_filter( $filter, fn( $plugins ) => array_merge( (array) $plugins, array( 'other/other.php' => 'other/other.php' ) ) );

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		add_test_option( 'active_plugins', array() );
		add_test_site_option( 'active_sitewide_plugins', array() );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Tests that a plugin loaded by code is cached when the filter of all options marks it active.
	 */
	public function test_autoloader_caches_plugin_added_to_all_options_by_a_filter() {
		add_filter( 'alloptions', fn( $options ) => array( 'active_plugins' => serialize( array_values( self::ACTIVE_CURRENT ) ) ) + $options ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The filter receives serialized values.

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( Test_Plugin_Factory::CURRENT );
	}

	/**
	 * Tests that a plugin is not cached when another request deactivates it right after an option is read.
	 *
	 * @dataProvider provide_deactivations_during_reads
	 *
	 * @param bool   $sitewide        Whether the plugin is active for the whole network.
	 * @param string $filter          The filter that runs when the option is read.
	 * @param bool   $before_loading  Whether the deactivation can happen as soon as the plugin loads.
	 */
	#[DataProvider( 'provide_deactivations_during_reads' )]
	public function test_autoloader_does_not_cache_plugin_deactivated_during_a_read( $sitewide, $filter, $before_loading ) {
		set_test_is_multisite( $sitewide );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		$deactivate = function ( $value ) use ( $sitewide ) {
			$sitewide ? add_test_site_option( 'active_sitewide_plugins', array() ) : add_test_option( 'active_plugins', array() );
			return $value;
		};

		if ( $before_loading ) {
			add_filter( $filter, $deactivate );
		}
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		add_filter( $filter, $deactivate );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Provides the filters of the options, with the times at which a deactivation can happen.
	 *
	 * @return array[]
	 */
	public static function provide_deactivations_during_reads() {
		$cases = array();
		foreach ( self::provide_option_filters() as $option => $arguments ) {
			$cases[ "$option while loading" ]  = array( ...$arguments, true );
			$cases[ "$option while stopping" ] = array( ...$arguments, false );
		}
		return $cases;
	}

	/**
	 * Tests that a plugin is not cached when it is deactivated after WordPress listed it but before it loads.
	 *
	 * @testWith [false]
	 *           [true]
	 *
	 * @param bool $sitewide Whether the plugin is active for the whole network.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function test_autoloader_does_not_cache_plugin_deactivated_before_it_loads( $sitewide ) {
		set_test_is_multisite( $sitewide );
		$this->install_autoloaders( self::OLDER_VERSION );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		$this->activate_autoloader( self::OLDER_VERSION, $sitewide );
		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );

		add_test_option( 'active_plugins', array() );
		add_test_site_option( 'active_sitewide_plugins', array() );
		$this->load_plugin_autoloader( self::OLDER_VERSION );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderFoundUnknown( self::OLDER_VERSION );
		$this->assertAutoloaderCacheEmpty();
	}

	/**
	 * Tests that a plugin loaded by code is cached when a filter hides it from the options.
	 *
	 * @dataProvider provide_option_filters
	 *
	 * @param bool   $sitewide Whether the filter is on the network option.
	 * @param string $filter   The filter to use.
	 */
	#[DataProvider( 'provide_option_filters' )]
	public function test_autoloader_caches_loaded_plugin_hidden_from_the_options( $sitewide, $filter ) {
		set_test_is_multisite( $sitewide );
		$this->activate_autoloader( Test_Plugin_Factory::CURRENT, $sitewide );
		add_filter( $filter, fn() => array() );

		$this->load_plugin_autoloader( Test_Plugin_Factory::CURRENT );
		$this->trigger_shutdown( true );

		$this->assertAutoloaderCacheEquals( Test_Plugin_Factory::CURRENT );
	}

	/**
	 * Provides the filters of the options that hold active plugins.
	 *
	 * @return array[]
	 */
	public static function provide_option_filters() {
		return array(
			'active_plugins'          => array( false, 'option_active_plugins' ),
			'active_sitewide_plugins' => array( true, 'site_option_active_sitewide_plugins' ),
		);
	}
}
