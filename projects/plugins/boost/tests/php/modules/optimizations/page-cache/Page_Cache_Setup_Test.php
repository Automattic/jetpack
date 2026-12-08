<?php

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Page_Cache;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Page_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Page_Cache_Setup;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

class Page_Cache_Setup_Test extends BaseTestCase {
	private $config_file;
	private $umask;

	public function set_up() {
		parent::set_up();
		$this->config_file = ABSPATH . 'wp-config.php';
		if ( file_exists( $this->config_file ) ) {
			$this->markTestSkipped( 'The test WordPress install already has a wp-config.php.' );
		}
		// New files would get 0644, so a rewrite that replaces the file shows up as a mode change.
		$this->umask = umask( 022 );
	}

	public function tear_down() {
		if ( null !== $this->umask ) {
			umask( $this->umask );
			foreach ( glob( $this->config_file . '*' ) as $file ) {
				unlink( $file );
			}
		}
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_deactivation_rewrites
	 * @param string $method The Page_Cache_Setup method that rewrites wp-config.php.
	 */
	#[DataProvider( 'provide_deactivation_rewrites' )]
	public function test_deactivation_rewrite_edits_wp_config_in_place( $method ) {
		file_put_contents( $this->config_file, "<?php\ndefine( 'WP_CACHE', true ); // " . Page_Cache::ADVANCED_CACHE_SIGNATURE . "\n" );
		chmod( $this->config_file, 0600 );

		call_user_func( array( Page_Cache_Setup::class, $method ) );

		clearstatcache();
		$this->assertStringNotContainsString( Page_Cache::ADVANCED_CACHE_SIGNATURE, file_get_contents( $this->config_file ) );
		$this->assertSame( 0600, fileperms( $this->config_file ) & 0777 );
		$this->assertSame( array( $this->config_file ), glob( $this->config_file . '*' ) );
	}

	public static function provide_deactivation_rewrites() {
		return array(
			'WP_CACHE line removed'    => array( 'delete_wp_cache_constant' ),
			'WP_CACHE comment removed' => array( 'cleanup_wp_cache_constant' ),
		);
	}
}
