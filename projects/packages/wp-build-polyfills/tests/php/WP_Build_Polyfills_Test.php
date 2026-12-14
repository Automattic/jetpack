<?php
namespace Automattic\Jetpack\WP_Build_Polyfills\Tests;

use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Admin_Frame;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

/**
 * Tests for the WP_Build_Polyfills class.
 */
class WP_Build_Polyfills_Test extends BaseTestCase {

	/**
	 * Registered pages retain the upstream preload first and add the 7.1 path once.
	 */
	public function test_registered_pages_preload_site_data_once() {
		$pages      = array(
			array(
				'prefix' => 'example-plugin',
				'slug'   => 'first-dashboard',
			),
			array( 'slug' => 'default-dashboard' ),
			array(
				'prefix' => '',
				'slug'   => 'empty-prefix-dashboard',
			),
		);
		$paths      = array(
			'/?_fields=description,generate_animated_image_subsizes,gmt_offset,home,image_max_bit_depth,image_sizes,image_size_threshold,image_strip_meta,name,site_icon,site_icon_url,site_logo,timezone_string,url,page_for_posts,page_on_front,show_on_front',
			array( '/wp/v2/settings', 'OPTIONS' ),
		);
		$expected   = $paths;
		$expected[] = '/?_fields=description,gmt_offset,home,image_max_bit_depth,image_sizes,image_size_threshold,image_strip_meta,name,site_icon,site_icon_url,site_logo,timezone_string,url,page_for_posts,page_on_front,show_on_front';

		WP_Build_Polyfills::register( 'first-consumer', array(), null, $pages );
		WP_Build_Polyfills::register(
			'second-consumer',
			array(),
			null,
			array(
				array(
					'prefix' => 'other_plugin',
					'slug'   => 'later-dashboard',
				),
			)
		);
		WP_Build_Polyfills::register( 'first-consumer', array(), null, $pages );

		foreach ( array( 'example_plugin_first_dashboard', 'gutenberg_default_dashboard', 'gutenberg_empty_prefix_dashboard', 'other_plugin_later_dashboard' ) as $page ) {
			$filter = $page . '_wp_admin_preload_paths';
			$actual = apply_filters( $filter, $paths );
			$this->assertSame( $expected, $actual, $filter );
			$this->assertSame( $expected, apply_filters( $filter, $actual ), $filter );
			$this->assertCount( 1, $GLOBALS['wp_filter'][ $filter ]->callbacks[10], $filter );
		}
	}

	/**
	 * A consumer without page configuration does not add a page preload hook.
	 */
	public function test_register_without_pages_adds_no_preload_hook() {
		$before = preg_grep( '/_wp_admin_preload_paths$/', array_keys( $GLOBALS['wp_filter'] ) );
		WP_Build_Polyfills::register( 'other-plugin', array() );
		$after = preg_grep( '/_wp_admin_preload_paths$/', array_keys( $GLOBALS['wp_filter'] ) );
		$this->assertSame( $before, $after );
	}

	/**
	 * Malformed page entries do not add preload hooks.
	 *
	 * @dataProvider malformed_pages
	 * @param mixed $page Page entry.
	 */
	#[DataProvider( 'malformed_pages' )]
	public function test_register_skips_malformed_pages( $page ) {
		$before = preg_grep( '/_wp_admin_preload_paths$/', array_keys( $GLOBALS['wp_filter'] ) );
		WP_Build_Polyfills::register( 'example-plugin', array(), null, array( $page ) );
		$after = preg_grep( '/_wp_admin_preload_paths$/', array_keys( $GLOBALS['wp_filter'] ) );
		$this->assertSame( $before, $after );
	}

	/**
	 * Malformed page entries.
	 *
	 * @return array Test cases.
	 */
	public static function malformed_pages() {
		return array(
			'string entry'    => array( 'example-dashboard' ),
			'missing slug'    => array( array( 'prefix' => 'example_plugin' ) ),
			'empty slug'      => array( array( 'slug' => '' ) ),
			'non-string slug' => array( array( 'slug' => 123 ) ),
		);
	}

	/**
	 * Temporary build directory for fake asset files.
	 *
	 * @var ?string
	 */
	private $build_dir;

	/**
	 * Original wp_script_modules global.
	 *
	 * @var mixed
	 */
	private $original_wp_script_modules;

	/**
	 * Original wp_scripts global.
	 *
	 * @var mixed
	 */
	private $original_wp_scripts;

	/**
	 * Build directories created by make_widget_primitives_build(), removed on tear down.
	 *
	 * @var string[]
	 */
	private $extra_build_dirs = array();

	/**
	 * Set up test fixtures.
	 *
	 * @before
	 * @throws \RuntimeException If a temporary directory cannot be created.
	 */
	#[Before]
	public function set_up() {
		parent::set_up();

		$this->build_dir = null;
		$base            = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wp-build-polyfills-test-';
		for ( $i = 0; $i < 1000; $i++ ) {
			$tmpdir = $base . uniqid();
			// Atomic mkdir prevents symlink race (TOCTOU).
			if ( @mkdir( $tmpdir, 0700 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$this->build_dir = $tmpdir;
				break;
			}
		}
		if ( null === $this->build_dir ) {
			throw new \RuntimeException( 'Failed to create temporary directory' );
		}

		mkdir( $this->build_dir . '/modules/widget-primitives', 0755, true );

		$this->original_wp_script_modules = $GLOBALS['wp_script_modules'] ?? null;
		$this->original_wp_scripts        = $GLOBALS['wp_scripts'] ?? null;
	}

	/**
	 * Tear down test fixtures.
	 *
	 * @after
	 */
	#[After]
	public function tear_down() {
		if ( null === $this->original_wp_script_modules ) {
			unset( $GLOBALS['wp_script_modules'] );
		} else {
			$GLOBALS['wp_script_modules'] = $this->original_wp_script_modules;      }
		$GLOBALS['wp_scripts'] = $this->original_wp_scripts;

		// Reset static state.
		$requested = new \ReflectionProperty( WP_Build_Polyfills::class, 'requested' );
		if ( PHP_VERSION_ID < 80100 ) {
			$requested->setAccessible( true );
		}
		$requested->setValue( null, array() );

		$hooked = new \ReflectionProperty( WP_Build_Polyfills::class, 'hooked' );
		if ( PHP_VERSION_ID < 80100 ) {
			$hooked->setAccessible( true );
		}
		$hooked->setValue( null, false );

		$build_dir = new \ReflectionProperty( WP_Build_Polyfills::class, 'build_dir_override' );
		if ( PHP_VERSION_ID < 80100 ) {
			$build_dir->setAccessible( true );
		}
		$build_dir->setValue( null, null );

		remove_action( 'admin_head', array( WP_Build_Admin_Frame::class, 'print_styles' ) );
		remove_action( 'in_admin_header', array( WP_Build_Admin_Frame::class, 'print_script' ) );
		unset( $GLOBALS[ WP_Build_Polyfills::MODULE_VERSIONS_GLOBAL ] );

		$this->recursive_rmdir( $this->build_dir );
		foreach ( $this->extra_build_dirs as $dir ) {
			$this->recursive_rmdir( $dir );
		}

		parent::tear_down();
	}

	/**
	 * Create a fake asset file.
	 *
	 * @param string $path    Relative path within the build dir (e.g. "modules/widget-primitives/index.asset.php").
	 * @param array  $deps    Dependencies array.
	 * @param string $version Version string.
	 * @param array  $extra   Extra keys to merge into the asset array.
	 */
	private function create_asset_file( $path, $deps = array(), $version = '1.0.0', $extra = array() ) {
		$data     = array_merge(
			array(
				'dependencies' => $deps,
				'version'      => $version,
			),
			$extra
		);
		$contents = '<?php return ' . var_export( $data, true ) . ";\n";
		file_put_contents( $this->build_dir . '/' . $path, $contents ); }

	/**
	 * Request all available polyfills for a test consumer.
	 *
	 * Populates the static $requested property via reflection so
	 * register_modules will process all handles, without triggering
	 * the wp_default_scripts hook.
	 *
	 * @param string[] $polyfills Optional specific polyfills to request. Defaults to all.
	 */
	private function request_polyfills( $polyfills = null ) {
		if ( null === $polyfills ) {
			$polyfills = WP_Build_Polyfills::MODULE_IDS;
		}

		// Directly set the $requested static property via reflection.
		$requested = new \ReflectionProperty( WP_Build_Polyfills::class, 'requested' );
		if ( PHP_VERSION_ID < 80100 ) {
			$requested->setAccessible( true );
		}
		$current = $requested->getValue();
		foreach ( $polyfills as $handle ) {
			if ( ! isset( $current[ $handle ] ) ) {
				$current[ $handle ] = array();
			}
			$current[ $handle ][] = 'test';
		}
		$requested->setValue( null, $current );
	}

	/**
	 * Invoke the private register_modules method.
	 *
	 * @param string|null $build_dir Build directory to register from; the test build by default.
	 */
	private function invoke_register_modules( $build_dir = null ) {
		$this->request_polyfills( WP_Build_Polyfills::MODULE_IDS );

		$method = new \ReflectionMethod( WP_Build_Polyfills::class, 'register_modules' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( null, $build_dir ?? $this->build_dir, __FILE__ );
	}

	/**
	 * Assert which widget-primitives registration won, by its asset version.
	 *
	 * @param string $expected Asset version of the build that should be registered.
	 */
	private function assert_widget_primitives_from( $expected ) {
		$module = $this->get_module_data( '@wordpress/widget-primitives' );
		$this->assertNotNull( $module );
		$this->assertSame( $expected, $module['version'] );
	}

	/**
	 * Create a separate build holding only widget-primitives, as another plugin's copy would.
	 *
	 * @param string|null $package_version Bundled package version, or null for a build without `package_version`.
	 * @param string      $asset_version   Asset hash, to tell the registrations apart.
	 * @return string The build directory.
	 */
	private function make_widget_primitives_build( $package_version, $asset_version ) {
		$dir = $this->build_dir . '-' . $asset_version;
		mkdir( $dir . '/modules/widget-primitives', 0755, true );
		$this->extra_build_dirs[] = $dir;
		$package_version_php      = null === $package_version ? '' : ", 'package_version' => '$package_version'";
		file_put_contents(
			$dir . '/modules/widget-primitives/index.asset.php',
			"<?php return array('dependencies' => array(), 'version' => '$asset_version', 'module_dependencies' => array()$package_version_php);"
		);
		return $dir;
	}

	/**
	 * Point register() at the fake build.
	 */
	private function use_fake_build() {
		$build_dir = new \ReflectionProperty( WP_Build_Polyfills::class, 'build_dir_override' );
		if ( PHP_VERSION_ID < 80100 ) {
			$build_dir->setAccessible( true );
		}
		$build_dir->setValue( null, $this->build_dir );
	}

	/**
	 * Check if a script module is registered.
	 *
	 * @param string $id Module ID.
	 * @return bool
	 */
	private function is_module_registered( $id ) {
		$registered = $this->get_registered_modules();
		return isset( $registered[ $id ] );
	}

	/**
	 * Get data for a registered module.
	 *
	 * @param string $id Module ID.
	 * @return array|null
	 */
	private function get_module_data( $id ) {
		$registered = $this->get_registered_modules();
		return $registered[ $id ] ?? null;
	}

	/**
	 * Get the private $registered property from WP_Script_Modules.
	 *
	 * @return array
	 */
	private function get_registered_modules() {
		$instance = wp_script_modules();
		$prop     = new \ReflectionProperty( $instance, 'registered' );
		if ( PHP_VERSION_ID < 80100 ) {
			$prop->setAccessible( true );
		}
		return $prop->getValue( $instance );
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir Directory path.
	 */
	private function recursive_rmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getRealPath() );          } else {
				unlink( $item->getRealPath() );         }
		}
		rmdir( $dir );  }

	/**
	 * Test that the module is registered when its asset file exists.
	 */
	public function test_register_modules_registers_when_asset_file_exists() {
		// Reset the script modules global so we start fresh.
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		$this->create_asset_file(
			'modules/widget-primitives/index.asset.php',
			array(),
			'1.0.0',
			array( 'module_dependencies' => array() )
		);

		$this->invoke_register_modules();

		$this->assertTrue( $this->is_module_registered( '@wordpress/widget-primitives' ) );
	}

	/**
	 * Test that no module is registered when its asset file is missing.
	 */
	public function test_register_modules_skips_when_asset_files_missing() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		$this->invoke_register_modules();

		$this->assertFalse( $this->is_module_registered( '@wordpress/widget-primitives' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_modules_force_replaces_widget_primitives_with_old_gutenberg() {
		define( 'GUTENBERG_VERSION', '24.3.1' );

		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', 'https://example.com/old-gutenberg-widget-primitives.js', array(), '1.0.0-gutenberg' );

		$this->create_asset_file(
			'modules/widget-primitives/index.asset.php',
			array(),
			'9.9.9',
			array( 'module_dependencies' => array() )
		);

		$this->invoke_register_modules();

		$module = $this->get_module_data( '@wordpress/widget-primitives' );
		$this->assertNotNull( $module );
		$this->assertSame( '9.9.9', $module['version'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_modules_does_not_replace_widget_primitives_with_supported_gutenberg() {
		define( 'GUTENBERG_VERSION', '24.4.0' );

		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', 'https://example.com/gutenberg-widget-primitives.js', array(), '1.0.0-gutenberg' );

		$this->create_asset_file(
			'modules/widget-primitives/index.asset.php',
			array(),
			'9.9.9',
			array( 'module_dependencies' => array() )
		);

		$this->invoke_register_modules();

		$module = $this->get_module_data( '@wordpress/widget-primitives' );
		$this->assertNotNull( $module );
		$this->assertSame( '1.0.0-gutenberg', $module['version'] );
	}

	/**
	 * Core registers widget-primitives from WP 7.2, from a Gutenberg branch older than the bundled
	 * copy, so with no Gutenberg active the bundled copy has to displace it (STATS-620).
	 */
	public function test_register_modules_replaces_core_widget_primitives_without_gutenberg() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', includes_url( 'js/dist/script-modules/widget-primitives/index.js' ), array(), '1.0.0-core' );

		$this->invoke_register_modules( $this->make_widget_primitives_build( '0.11.0', 'bundled' ) );

		$this->assert_widget_primitives_from( 'bundled' );
	}

	/**
	 * A copy released before the Core check records its version even where Core won the ID, so
	 * the recorded version says the module is served when Core's copy is what the page gets.
	 */
	public function test_register_modules_replaces_core_widget_primitives_despite_a_recorded_version() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', includes_url( 'js/dist/script-modules/widget-primitives/index.js' ), array(), '1.0.0-core' );
		$GLOBALS[ WP_Build_Polyfills::MODULE_VERSIONS_GLOBAL ] = array( '@wordpress/widget-primitives' => '0.11.0' );

		$this->invoke_register_modules( $this->make_widget_primitives_build( '0.11.0', 'bundled' ) );

		$this->assert_widget_primitives_from( 'bundled' );
	}

	/**
	 * Nothing exposes the package version behind a registration, so a copy from outside
	 * wp-includes could be newer than the bundled one and keeps first-wins.
	 */
	public function test_register_modules_keeps_third_party_widget_primitives_without_gutenberg() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', 'https://example.com/other-plugin-widget-primitives.js', array(), '1.0.0-third-party' );

		$this->invoke_register_modules( $this->make_widget_primitives_build( '0.11.0', 'bundled' ) );

		$this->assert_widget_primitives_from( '1.0.0-third-party' );
	}

	/**
	 * A newer bundled widget-primitives replaces the copy another plugin registered first.
	 */
	public function test_register_modules_newer_copy_replaces_older_copy() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		$older                        = $this->make_widget_primitives_build( '0.7.0', 'older' );
		$newer                        = $this->make_widget_primitives_build( '0.9.0', 'newer' );

		$this->invoke_register_modules( $older );
		$this->invoke_register_modules( $newer );

		$this->assert_widget_primitives_from( 'newer' );
	}

	/**
	 * An older bundled copy registered later leaves the newer registration alone.
	 */
	public function test_register_modules_older_copy_keeps_newer_registration() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		$older                        = $this->make_widget_primitives_build( '0.7.0', 'older' );
		$newer                        = $this->make_widget_primitives_build( '0.9.0', 'newer' );

		$this->invoke_register_modules( $newer );
		$this->invoke_register_modules( $older );

		$this->assert_widget_primitives_from( 'newer' );
	}

	/**
	 * A build without `package_version` predates it and counts as older, whichever order it loads in.
	 */
	public function test_register_modules_copy_without_version_counts_as_older() {
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		$legacy                       = $this->make_widget_primitives_build( null, 'legacy' );
		$newer                        = $this->make_widget_primitives_build( '0.9.0', 'newer' );

		$this->invoke_register_modules( $legacy );
		$this->invoke_register_modules( $newer );
		$this->assert_widget_primitives_from( 'newer' );

		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		unset( $GLOBALS[ WP_Build_Polyfills::MODULE_VERSIONS_GLOBAL ] );
		$this->invoke_register_modules( $newer );
		$this->invoke_register_modules( $legacy );
		$this->assert_widget_primitives_from( 'newer' );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_modules_newer_copy_leaves_supported_gutenberg_copy() {
		define( 'GUTENBERG_VERSION', '24.4.0' );

		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', 'https://example.com/gutenberg-widget-primitives.js', array(), '1.0.0-gutenberg' );
		$newer = $this->make_widget_primitives_build( '0.9.0', 'newer' );

		$this->invoke_register_modules( $newer );

		$this->assert_widget_primitives_from( '1.0.0-gutenberg' );
	}

	/**
	 * Test that register() hooks into wp_default_scripts at priority 20.
	 */
	public function test_register_hooks_into_wp_default_scripts() {
		// Remove any existing hooks so we can verify the exact priority.
		remove_all_filters( 'wp_default_scripts' );

		WP_Build_Polyfills::register( 'test-plugin', WP_Build_Polyfills::MODULE_IDS );

		global $wp_filter;
		$this->assertArrayHasKey( 'wp_default_scripts', $wp_filter );
		$this->assertArrayHasKey( 20, $wp_filter['wp_default_scripts']->callbacks );
	}

	/**
	 * Test that register arms the admin frame backdrop for the request.
	 */
	public function test_register_arms_the_admin_frame() {
		WP_Build_Polyfills::register( 'test-plugin', array() );

		$this->assertSame( 10, has_action( 'admin_head', array( WP_Build_Admin_Frame::class, 'print_styles' ) ) );
		$this->assertSame( 10, has_action( 'in_admin_header', array( WP_Build_Admin_Frame::class, 'print_script' ) ) );
	}

	/**
	 * Test that get_consumers returns the correct consumer map.
	 *
	 * Plugins bundling an older copy of a consumer still request handles this version no longer polyfills.
	 */
	public function test_get_consumers_tracks_polyfill_consumers() {
		WP_Build_Polyfills::register( 'plugin-a', array( 'wp-private-apis', '@wordpress/widget-primitives' ) );
		WP_Build_Polyfills::register( 'plugin-b', array( 'wp-notices', '@wordpress/boot', '@wordpress/widget-primitives' ) );

		$this->assertSame(
			array(
				'@wordpress/widget-primitives' => array( 'plugin-a', 'plugin-b' ),
			),
			WP_Build_Polyfills::get_consumers()
		);
	}

	/**
	 * Test that polyfills first requested after synchronous registration are still registered.
	 */
	public function test_register_applies_polyfills_requested_after_synchronous_registration() {
		$this->create_asset_file( 'modules/widget-primitives/index.asset.php', array(), '6.6.6', array( 'module_dependencies' => array() ) );
		$this->use_fake_build();
		$GLOBALS['wp_scripts']        = new \WP_Scripts();
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();

		WP_Build_Polyfills::register( 'first', array() );
		WP_Build_Polyfills::register( 'second', array( '@wordpress/widget-primitives' ) );

		$this->assertSame( '6.6.6', $this->get_module_data( '@wordpress/widget-primitives' )['version'] ?? null );
	}

	/**
	 * Test that polyfills first requested after the deferred registration has run are still registered.
	 */
	public function test_register_applies_polyfills_requested_after_deferred_registration() {
		$this->create_asset_file( 'modules/widget-primitives/index.asset.php', array(), '6.6.6', array( 'module_dependencies' => array() ) );
		$this->use_fake_build();

		WP_Build_Polyfills::register( 'first', array() );
		$GLOBALS['wp_scripts']        = new \WP_Scripts();
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		WP_Build_Polyfills::register( 'second', array( '@wordpress/widget-primitives' ) );

		$this->assertSame( '6.6.6', $this->get_module_data( '@wordpress/widget-primitives' )['version'] ?? null );
	}

	/**
	 * Test that registering again leaves an already replaced module enqueued.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_register_keeps_an_already_replaced_module_enqueued() {
		define( 'GUTENBERG_VERSION', '23.8.0' );
		$this->create_asset_file( 'modules/widget-primitives/index.asset.php', array(), '9.9.9', array( 'module_dependencies' => array() ) );
		$this->use_fake_build();
		$GLOBALS['wp_scripts']        = new \WP_Scripts();
		$GLOBALS['wp_script_modules'] = new \WP_Script_Modules();
		wp_register_script_module( '@wordpress/widget-primitives', 'https://example.com/old-gutenberg-widget-primitives.js', array(), '1.0.0-gutenberg' );

		WP_Build_Polyfills::register( 'first', array( '@wordpress/widget-primitives' ) );
		wp_enqueue_script_module( '@wordpress/widget-primitives' );
		WP_Build_Polyfills::register( 'second', array( '@wordpress/widget-primitives' ) );

		$queue = new \ReflectionProperty( \WP_Script_Modules::class, 'queue' );
		if ( PHP_VERSION_ID < 80100 ) {
			$queue->setAccessible( true );
		}
		$this->assertContains( '@wordpress/widget-primitives', $queue->getValue( wp_script_modules() ) );
	}

	/**
	 * Test that the built boot module asset file only contains script handles
	 * that are registered by WordPress Core.
	 *
	 * This prevents silent runtime failures where WordPress skips printing
	 * the entire prerequisites script because a dependency handle is missing.
	 */
	public function test_boot_asset_has_no_unregistered_handles() {
		$asset_file = dirname( __DIR__, 2 ) . '/build/modules/boot/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			$this->markTestSkipped( 'Boot asset file not found — run `pnpm run build` first.' );
		}

		$asset = require $asset_file;
		$this->assertIsArray( $asset, 'Asset file should return an array.' );
		$this->assertArrayHasKey( 'dependencies', $asset, 'Asset file should have a dependencies key.' );

		// Script handles registered by WordPress Core (wp_default_scripts).
		$core_handles = array(
			'react',
			'react-dom',
			'react-jsx-runtime',
			'wp-a11y',
			'wp-api-fetch',
			'wp-blob',
			'wp-block-directory',
			'wp-block-editor',
			'wp-block-library',
			'wp-block-serialization-default-parser',
			'wp-blocks',
			'wp-commands',
			'wp-components',
			'wp-compose',
			'wp-core-data',
			'wp-customize-widgets',
			'wp-data',
			'wp-data-controls',
			'wp-date',
			'wp-deprecated',
			'wp-dom',
			'wp-dom-ready',
			'wp-edit-post',
			'wp-edit-site',
			'wp-edit-widgets',
			'wp-editor',
			'wp-element',
			'wp-escape-html',
			'wp-format-library',
			'wp-hooks',
			'wp-html-entities',
			'wp-i18n',
			'wp-is-shallow-equal',
			'wp-keyboard-shortcuts',
			'wp-keycodes',
			'wp-list-reusable-blocks',
			'wp-media-utils',
			'wp-notices',
			'wp-nux',
			'wp-plugins',
			'wp-preferences',
			'wp-preferences-persistence',
			'wp-primitives',
			'wp-priority-queue',
			'wp-private-apis',
			'wp-redux-routine',
			'wp-reusable-blocks',
			'wp-rich-text',
			'wp-server-side-render',
			'wp-shortcode',
			'wp-style-engine',
			'wp-theme',
			'wp-token-list',
			'wp-url',
			'wp-viewport',
			'wp-warning',
			'wp-widgets',
			'wp-wordcount',
		);

		$unknown = array_diff( $asset['dependencies'], $core_handles );
		if ( ! empty( $unknown ) ) {
			$this->fail(
				sprintf(
					"Boot module asset file contains unregistered script handle(s): %s.\n" .
					"This will cause a silent failure at runtime (blank page, no errors).\n" .
					'Add the corresponding @wordpress/* package to devDependencies in ' .
					'projects/packages/wp-build-polyfills/package.json so webpack bundles it.',
					implode( ', ', $unknown )
				)
			);
		}
	}
}
