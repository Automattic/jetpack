<?php
/**
 * Autoload generator test suite.
 *
 * @package automattic/jetpack-autoloader
 */

use Automattic\Jetpack\Autoloader\AutoloadGenerator;
use Composer\IO\NullIO;
use Composer\Util\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test suite class for the autoload generator.
 */
class AutoloadGeneratorTest extends TestCase {

	/**
	 * Tests that path codes are constant expressions relative to the manifest's own directory.
	 *
	 * @param string $path     The path to generate code for.
	 * @param string $expected The expected path code.
	 *
	 * @dataProvider path_code_provider
	 */
	#[DataProvider( 'path_code_provider' )]
	public function test_path_code( $path, $expected ) {
		$generator = new class( new NullIO() ) extends AutoloadGenerator {
			/**
			 * Exposes getPathCode() for testing.
			 *
			 * @param string $path The path.
			 * @return string
			 */
			public function path_code( $path ) {
				return $this->getPathCode( new Filesystem(), '/plugin', '/plugin/vendor', $path );
			}
		};

		$this->assertSame( $expected, $generator->path_code( $path ) );
	}

	/**
	 * Data provider for test_path_code().
	 *
	 * @return array
	 */
	public static function path_code_provider() {
		return array(
			'vendor file'           => array( '/plugin/vendor/automattic/pkg/src/x.php', "dirname(__DIR__) . '/automattic/pkg/src/x.php'" ),
			'base file, relative'   => array( 'src/x.php', "dirname(dirname(__DIR__)) . '/src/x.php'" ),
			'base file, absolute'   => array( '/plugin/includes/x.php', "dirname(dirname(__DIR__)) . '/includes/x.php'" ),
			'outside the base path' => array( '/elsewhere/x.php', "dirname(dirname(__DIR__)) . '/../elsewhere/x.php'" ),
			'phar in vendor'        => array( '/plugin/vendor/pkg/lib.phar/src/x.php', "'phar://' . dirname(__DIR__) . '/pkg/lib.phar/src/x.php'" ),
		);
	}
}
