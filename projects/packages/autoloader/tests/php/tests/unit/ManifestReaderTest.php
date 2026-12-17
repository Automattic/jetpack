<?php
/**
 * File loader test suite.
 *
 * @package automattic/jetpack-autoloader
 */

// We live in the namespace of the test autoloader to avoid many use statements.
namespace Automattic\Jetpack\Autoloader\jpCurrent;

use Automattic\Jetpack\Autoloader\ManifestGenerator;
use Classmap_Test_Class;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Test_Plugin_Factory;

/**
 * Test suite class for the Autoloader part that handles file loading.
 */
class ManifestReaderTest extends TestCase {

	/**
	 * The older version of the autoloader that we want to use. Note that
	 * the version should support PSR-4 since this one does.
	 */
	const OLDER_VERSION = '2.6.0.0';

	/**
	 * The directory of a plugin using the autoloader.
	 *
	 * @var string
	 */
	private static $older_plugin_dir;

	/**
	 * The manifest reader we're testing.
	 *
	 * @var Manifest_Reader
	 */
	private $reader;

	/**
	 * Setup before class runs before the class.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::$older_plugin_dir = Test_Plugin_Factory::create_test_plugin( false, self::OLDER_VERSION )->make();
	}

	/**
	 * Setup runs before each test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->reader = new Manifest_Reader( new Version_Selector() );
	}

	/**
	 * Tests that nothing is read without any plugins.
	 */
	public function test_reads_nothing_without_plugins() {
		$input_array = array();

		$this->reader->read_manifests(
			array(),
			'vendor/composer/jetpack_autoload_classmap.php',
			$input_array
		);

		$this->assertEmpty( $input_array );
	}

	/**
	 * Tests that nothing is read for plugins that have no manifest.
	 */
	public function test_reads_nothing_for_plugins_without_manifests() {
		$input_array = array();

		$this->reader->read_manifests(
			array( TEST_PACKAGE_DIR ),
			'vendor/composer/jetpack_autoload_classmap.php',
			$input_array
		);

		$this->assertEmpty( $input_array );
	}

	/**
	 * Tests that a single plugin manifest can be read successfully.
	 */
	public function test_reads_single_plugin_manifest() {
		$input_array = array();

		$this->reader->read_manifests(
			array( TEST_PLUGIN_DIR ),
			'vendor/composer/jetpack_autoload_classmap.php',
			$input_array
		);

		$this->assertArrayHasKey( Classmap_Test_Class::class, $input_array );
		$this->assertEquals( Test_Plugin_Factory::VERSION_CURRENT, $input_array[ Classmap_Test_Class::class ]['version'] );
		$this->assertEquals( TEST_PLUGIN_DIR . '/includes/class-classmap-test-class.php', $input_array[ Classmap_Test_Class::class ]['path'] );
	}

	/**
	 * Tests that the reader only keeps the latest version when processing multiple manifests.
	 */
	public function test_read_overwrites_older_version_in_manifest() {
		$input_array = array();

		$this->reader->read_manifests(
			array( self::$older_plugin_dir, TEST_PLUGIN_DIR ),
			'vendor/composer/jetpack_autoload_classmap.php',
			$input_array
		);

		$this->assertArrayHasKey( Classmap_Test_Class::class, $input_array );
		$this->assertEquals( Test_Plugin_Factory::VERSION_CURRENT, $input_array[ Classmap_Test_Class::class ]['version'] );
		$this->assertEquals( TEST_PLUGIN_DIR . '/includes/class-classmap-test-class.php', $input_array[ Classmap_Test_Class::class ]['path'] );
	}

	/**
	 * Tests that the reader ignores older versions when a newer version is already set.
	 */
	public function test_read_ignores_older_version_when_newer_already_loaded() {
		$input_array = array();

		$this->reader->read_manifests(
			array( TEST_PLUGIN_DIR, self::$older_plugin_dir ),
			'vendor/composer/jetpack_autoload_classmap.php',
			$input_array
		);

		$this->assertArrayHasKey( Classmap_Test_Class::class, $input_array );
		$this->assertEquals( Test_Plugin_Factory::VERSION_CURRENT, $input_array[ Classmap_Test_Class::class ]['version'] );
		$this->assertEquals( TEST_PLUGIN_DIR . '/includes/class-classmap-test-class.php', $input_array[ Classmap_Test_Class::class ]['path'] );
	}

	/**
	 * Tests that merging gives the same map, in the same order, as registering every entry one by one.
	 *
	 * @param array $manifests Manifest contents per plugin: path-code entries, or a raw PHP return value.
	 *
	 * @dataProvider merge_provider
	 */
	#[DataProvider( 'merge_provider' )]
	public function test_merge_matches_entry_by_entry_merge( $manifests ) {
		$this->assert_merge_matches_entry_by_entry_merge( $manifests );
	}

	/**
	 * Tests the same merges with JETPACK_AUTOLOAD_DEV, which makes dev versions win.
	 *
	 * @param array $manifests Manifest contents per plugin: path-code entries, or a raw PHP return value.
	 *
	 * @dataProvider merge_provider
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[DataProvider( 'merge_provider' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_merge_matches_entry_by_entry_merge_with_dev_constant( $manifests ) {
		define( 'JETPACK_AUTOLOAD_DEV', true );
		$this->assert_merge_matches_entry_by_entry_merge( $manifests );
	}

	/**
	 * Data provider for the merge tests.
	 *
	 * @return array
	 */
	public static function merge_provider() {
		$entry = function ( $version, $path_code ) {
			return array(
				'version' => $version,
				'path'    => $path_code,
			);
		};

		return array(
			'disjoint'                    => array(
				array(
					array(
						'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/A.php\'' ),
						'B' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/B.php\'' ),
					),
					array( 'C' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/b/C.php\'' ) ),
				),
			),
			'newer read second'           => array(
				array(
					array(
						'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/A.php\'' ),
						'B' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/B.php\'' ),
					),
					array(
						'C' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/b/C.php\'' ),
						'A' => $entry( '2.0.0.0', 'dirname(__DIR__) . \'/b/A.php\'' ),
					),
				),
			),
			'newer read first'            => array(
				array(
					array( 'A' => $entry( '2.0.0.0', 'dirname(__DIR__) . \'/a/A.php\'' ) ),
					array(
						'B' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/b/B.php\'' ),
						'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/b/A.php\'' ),
					),
				),
			),
			'tie keeps first read'        => array(
				array(
					array( 'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/A.php\'' ) ),
					array( 'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/b/A.php\'' ) ),
				),
			),
			'dev version against release' => array(
				array(
					array( 'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/A.php\'' ) ),
					array( 'A' => $entry( 'dev-trunk', 'dirname(__DIR__) . \'/b/A.php\'' ) ),
					array( 'A' => $entry( '9999999-dev', 'dirname(__DIR__) . \'/c/A.php\'' ) ),
					array( 'A' => $entry( '2.0.0.0', 'dirname(__DIR__) . \'/d/A.php\'' ) ),
				),
			),
			'old-format path codes'       => array(
				array(
					array( 'A' => $entry( '1.0.0.0', '$vendorDir . \'/a/A.php\'' ) ),
					array(
						'A' => $entry( '2.0.0.0', 'dirname(__DIR__) . \'/b/A.php\'' ),
						'B' => $entry( '1.0.0.0', '$baseDir . \'/b/B.php\'' ),
					),
				),
			),
			'empty first manifest'        => array(
				array(
					'array()',
					array( 'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/b/A.php\'' ) ),
					array( 'A' => $entry( '2.0.0.0', 'dirname(__DIR__) . \'/c/A.php\'' ) ),
				),
			),
			'manifest not an array'       => array(
				array(
					array( 'A' => $entry( '1.0.0.0', 'dirname(__DIR__) . \'/a/A.php\'' ) ),
					'1',
					array( 'A' => $entry( '2.0.0.0', 'dirname(__DIR__) . \'/c/A.php\'' ) ),
				),
			),
		);
	}

	/**
	 * Writes each manifest into its own plugin folder, then compares the reader with a per-entry reference merge.
	 *
	 * @param array $manifests Manifest contents per plugin: path-code entries, or a raw PHP return value.
	 */
	private function assert_merge_matches_entry_by_entry_merge( $manifests ) {
		$manifest_path = 'vendor/composer/jetpack_autoload_classmap.php';
		$plugin_dirs   = array();
		foreach ( $manifests as $index => $content ) {
			$plugin_dir = TEST_TEMP_DIR . '/manifest-reader/' . md5( serialize( $manifests ) ) . '/' . $index;
			if ( ! is_dir( $plugin_dir . '/vendor/composer' ) ) {
				mkdir( $plugin_dir . '/vendor/composer', 0777, true );
			}
			$code = is_array( $content )
				? ManifestGenerator::buildManifest( 'classmap', 'jetpack_autoload_classmap.php', $content )
				: "<?php\nreturn $content;\n";
			file_put_contents( $plugin_dir . '/' . $manifest_path, $code );
			$plugin_dirs[] = $plugin_dir;
		}

		$expected = array();
		$selector = new Version_Selector();
		foreach ( $plugin_dirs as $plugin_dir ) {
			$manifest = require $plugin_dir . '/' . $manifest_path;
			foreach ( is_array( $manifest ) ? $manifest : array() as $key => $data ) {
				if ( $selector->is_version_update_required( $expected[ $key ]['version'] ?? null, $data['version'] ) ) {
					$expected[ $key ] = array(
						'version' => $data['version'],
						'path'    => $data['path'],
					);
				}
			}
		}

		$actual = array();
		$this->reader->read_manifests( $plugin_dirs, $manifest_path, $actual );

		$this->assertNotEmpty( $expected );
		$this->assertSame( $expected, $actual );
	}
}
