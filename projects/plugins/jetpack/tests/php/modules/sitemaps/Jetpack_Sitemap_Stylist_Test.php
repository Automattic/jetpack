<?php
/**
 * Tests for the Jetpack_Sitemap_Stylist class.
 *
 * @package automattic/jetpack
 * @since 4.7.0
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-stylist.php';

/**
 * Test class for Jetpack_Sitemap_Stylist.
 *
 * @since 4.7.0
 * @covers \Jetpack_Sitemap_Stylist
 */
#[CoversClass( Jetpack_Sitemap_Stylist::class )]
class Jetpack_Sitemap_Stylist_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Check that the sitemap XSL is valid XML.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_sitemap_xsl_is_valid() {
		// The sitemap xsl.
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::sitemap_xsl() );

		$this->assertNotFalse( $result );
	}

	/**
	 * Check that the sitemap XSL has root element 'stylesheet'
	 * in the 'xsl' namespace.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_sitemap_xsl_is_xsl_stylesheet() {
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::sitemap_xsl() );

		// Assume that simplexml_load_string succeeded.
		$this->assertEquals( 'stylesheet', $result->getName() );

		$namespaces = array_keys( $result->getNamespaces() );
		$this->assertEquals( array( 'xsl' ), $namespaces );
	}

	/**
	 * Check that the sitemap index XSL is valid XML.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_sitemap_index_xsl_is_valid() {
		// The sitemap index xsl.
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::sitemap_index_xsl() );

		$this->assertNotFalse( $result );
	}

	/**
	 * Check that the sitemap index XSL has root element 'stylesheet'
	 * in the 'xsl' namespace.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_sitemap_index_xsl_is_xsl_stylesheet() {
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::sitemap_index_xsl() );

		// Assume that simplexml_load_string succeeded.
		$this->assertEquals( 'stylesheet', $result->getName() );

		$namespaces = array_keys( $result->getNamespaces() );
		$this->assertEquals( array( 'xsl' ), $namespaces );
	}

	/**
	 * Check that the image sitemap XSL is valid XML.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_image_sitemap_xsl_is_valid() {
		// The image sitemap xsl.
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::image_sitemap_xsl() );

		$this->assertNotFalse( $result );
	}

	/**
	 * Check that the image sitemap XSL has root element 'stylesheet'
	 * in the 'xsl' namespace.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_image_sitemap_xsl_is_xsl_stylesheet() {
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::image_sitemap_xsl() );

		// Assume that simplexml_load_string succeeded.
		$this->assertEquals( 'stylesheet', $result->getName() );

		$namespaces = array_keys( $result->getNamespaces() );
		$this->assertEquals( array( 'xsl' ), $namespaces );
	}

	/**
	 * Check that the news sitemap XSL is valid XML.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_news_sitemap_xsl_is_valid() {
		// The news sitemap xsl.
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::news_sitemap_xsl() );

		$this->assertNotFalse( $result );
	}

	/**
	 * Check that the news_sitemap XSL has root element 'stylesheet'
	 * in the 'xsl' namespace.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_stylist_news_sitemap_xsl_is_xsl_stylesheet() {
		$result = simplexml_load_string( Jetpack_Sitemap_Stylist::news_sitemap_xsl() );

		// Assume that simplexml_load_string succeeded.
		$this->assertEquals( 'stylesheet', $result->getName() );

		$namespaces = array_keys( $result->getNamespaces() );
		$this->assertEquals( array( 'xsl' ), $namespaces );
	}

	public function test_stylesheet_filter_controls_the_xml_instructions() {
		$filter = static fn () => array(
			'https://assets.example.test/sitemap.css?v=one&lang=en',
			'https://example.test/blog/?jetpack-sitemap=sitemap-labels.css',
		);
		add_filter( 'jetpack_sitemap_stylesheet_urls', $filter );
		try {
			$this->assertSame(
				'<?xml-stylesheet type="text/css" href="//assets.example.test/sitemap.css?v=one&amp;lang=en"?>' . "\n"
				. '<?xml-stylesheet type="text/css" href="//example.test/blog/?jetpack-sitemap=sitemap-labels.css"?>' . "\n",
				Jetpack_Sitemap_Stylist::sitemap_stylesheet_xml()
			);
		} finally {
			remove_filter( 'jetpack_sitemap_stylesheet_urls', $filter );
		}
	}

	/** @dataProvider plugin_url_cases */
	#[DataProvider( 'plugin_url_cases' )]
	public function test_stylesheet_urls_preserve_plugin_asset_paths( $home, $plugin_url, $layout ) {
		$home_filter   = static fn () => $home;
		$plugin_filter = static fn () => $plugin_url;
		add_filter( 'home_url', $home_filter );
		add_filter( 'plugins_url', $plugin_filter );
		try {
			$this->assertSame(
				array(
					str_replace( 'VERSION', md5_file( JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap.css' ), $layout ),
					preg_replace( '/^https?:/', '', $home ) . '?jetpack-sitemap=sitemap-labels.css',
				),
				Jetpack_Sitemap_Stylist::sitemap_stylesheet_urls()
			);
		} finally {
			remove_filter( 'home_url', $home_filter );
			remove_filter( 'plugins_url', $plugin_filter );
		}
	}

	public static function plugin_url_cases() {
		return array(
			'Root plugin'                 => array( 'https://example.org/', 'https://example.org/wp-content/plugins/jetpack/sitemap.css', '//example.org/wp-content/plugins/jetpack/sitemap.css?ver=VERSION' ),
			'Subdirectory plugin'         => array( 'https://example.org/blog/', 'https://example.org/blog/wp-content/plugins/jetpack/sitemap.css', '//example.org/blog/wp-content/plugins/jetpack/sitemap.css?ver=VERSION' ),
			'External CDN with site path' => array( 'https://example.org/blog/', 'https://cdn.example.org/blog/wp-content/mu-plugins/jetpack/sitemap.css', '//cdn.example.org/blog/wp-content/mu-plugins/jetpack/sitemap.css?ver=VERSION' ),
			'Custom query and fragment'   => array( 'http://example.org/', 'http://assets.example.org:8080/custom.css?build=one#section', '//assets.example.org:8080/custom.css?build=one&ver=VERSION#section' ),
		);
	}

	public function test_css_escapes_translated_quotes_backslashes_and_line_breaks() {
		$translate = static function ( $translation, $text, $domain ) {
			return 'jetpack' === $domain && 'XML Sitemap' === $text ? "A \"quoted\" \\ title\nnext line" : $translation;
		};
		add_filter( 'gettext', $translate, 10, 3 );
		try {
			$this->assertStringContainsString( '--jetpack-sitemap-title: "A \"quoted\" \\\\ title next line";', Jetpack_Sitemap_Stylist::sitemap_css() );
		} finally {
			remove_filter( 'gettext', $translate );
		}
	}
}
