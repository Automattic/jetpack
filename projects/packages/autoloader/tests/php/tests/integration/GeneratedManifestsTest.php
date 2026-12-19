<?php
/**
 * Integration test suite for the manifests Composer generates for the test plugin.
 *
 * @package automattic/jetpack-autoloader
 */

use Automattic\Jetpack\Autoloader\AutoloadGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test suite class for the generated manifests.
 */
class GeneratedManifestsTest extends TestCase {

	/**
	 * Tests that a generated manifest builds no path at run time, so opcache can keep it as an immutable array.
	 *
	 * @param string $manifest The manifest file name.
	 *
	 * @dataProvider manifest_provider
	 */
	#[DataProvider( 'manifest_provider' )]
	public function test_manifest_entries_use_no_variables( $manifest ) {
		$code   = file_get_contents( TEST_PLUGIN_DIR . '/vendor/composer/' . $manifest );
		$tokens = token_get_all( '<?php ' . substr( $code, strpos( $code, 'return array(' ) ) );

		$variables = array();
		foreach ( $tokens as $token ) {
			if ( is_array( $token ) && T_VARIABLE === $token[0] ) {
				$variables[] = $token[1];
			}
		}
		$this->assertSame( array(), $variables );
	}

	/**
	 * Data provider for the manifest tests.
	 *
	 * @return array
	 */
	public static function manifest_provider() {
		return array(
			'classmap' => array( 'jetpack_autoload_classmap.php' ),
			'psr-4'    => array( 'jetpack_autoload_psr4.php' ),
			'files'    => array( 'jetpack_autoload_filemap.php' ),
		);
	}

	/**
	 * Tests that the generated manifests evaluate to the same normalized paths as the variable-based form did.
	 */
	public function test_manifest_paths_are_normalized() {
		$classmap = require TEST_PLUGIN_DIR . '/vendor/composer/jetpack_autoload_classmap.php';
		$psr4     = require TEST_PLUGIN_DIR . '/vendor/composer/jetpack_autoload_psr4.php';
		$filemap  = require TEST_PLUGIN_DIR . '/vendor/composer/jetpack_autoload_filemap.php';

		$this->assertSame( TEST_PLUGIN_DIR . '/includes/class-classmap-test-class.php', $classmap[ Classmap_Test_Class::class ]['path'] );
		$this->assertSame( TEST_PLUGIN_DIR . '/vendor/automattic/jetpack-autoloader/src/AutoloadGenerator.php', $classmap[ AutoloadGenerator::class ]['path'] );
		$this->assertSame( array( TEST_PLUGIN_DIR . '/src' ), $psr4[ Test_Plugin_Factory::TESTING_NAMESPACE ]['path'] );
		$this->assertSame( array( TEST_PLUGIN_DIR . '/functions.php' ), array_column( $filemap, 'path' ) );
	}
}
