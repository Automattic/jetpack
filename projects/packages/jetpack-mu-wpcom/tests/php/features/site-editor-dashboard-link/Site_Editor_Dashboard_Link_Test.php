<?php
/**
 * Site Editor Dashboard Link Tests
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

class Site_Editor_Dashboard_Link_Test extends \WorDBless\BaseTestCase {
	public function set_up() {
		parent::set_up();
		// The callback is a closure, so leave it as the only one on the hook.
		remove_all_filters( 'block_editor_settings_all' );
		require Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/site-editor-dashboard-link/site-editor-dashboard-link.php';
	}

	public function tear_down() {
		unset( $_GET['wpcom_dashboard_link'] );
		parent::tear_down();
	}

	/**
	 * The query arg sets the link only when it is a path on the Calypso origin.
	 *
	 * @param string|array $value    The query arg.
	 * @param string|null  $expected The expected link, or null for the default one.
	 * @dataProvider provide_dashboard_links
	 */
	#[DataProvider( 'provide_dashboard_links' )]
	public function test_dashboard_link( $value, ?string $expected ): void {
		$_GET['wpcom_dashboard_link'] = wp_slash( $value );

		$settings = apply_filters( 'block_editor_settings_all', array(), null );

		$this->assertSame(
			$expected ?? 'https://wordpress.com/home/' . wpcom_get_site_slug(),
			$settings['__experimentalDashboardLink']
		);
	}

	/**
	 * Data provider for test_dashboard_link.
	 *
	 * @return array
	 */
	public static function provide_dashboard_links(): array {
		return array(
			'path'                               => array( '/themes/example.com', 'https://wordpress.com/themes/example.com' ),
			'path with a query string'           => array( '/theme/a/example.com?tab=b&c=d', 'https://wordpress.com/theme/a/example.com?tab=b&c=d' ),
			'subfolder site'                     => array( '/home/example.com::blog', 'https://wordpress.com/home/example.com::blog' ),
			'subfolder site with a query string' => array( '/home/example.com::blog?tab=b&c=d', 'https://wordpress.com/home/example.com::blog?tab=b&c=d' ),
			'WordPress.com subdomain site'       => array( '/home/example.wordpress.com', 'https://wordpress.com/home/example.wordpress.com' ),
			'numeric site ID'                    => array( '/home/123456789', 'https://wordpress.com/home/123456789' ),
			'punycode domain'                    => array( '/home/xn--bcher-kva.example', 'https://wordpress.com/home/xn--bcher-kva.example' ),
			'no leading slash'                   => array( 'x.php@evil.example/', null ),
			'backslash'                          => array( '/\\evil.example', 'https://wordpress.com/evil.example' ),
			'protocol-relative'                  => array( '//evil.example', null ),
			'control character'                  => array( "/\t/evil.example", null ),
			'absolute URL'                       => array( 'https://evil.example', null ),
			'array'                              => array( array( 'x' ), null ),
		);
	}
}
