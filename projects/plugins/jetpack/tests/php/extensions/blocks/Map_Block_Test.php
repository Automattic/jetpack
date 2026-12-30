<?php
/**
 * Map Block tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\Map;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . '/extensions/blocks/map/map.php';

/**
 * Map block tests.
 *
 * @covers ::Automattic\Jetpack\Extensions\Map\rebuild_map_block_div
 * @covers ::Automattic\Jetpack\Extensions\Map\get_map_provider
 * @covers ::Automattic\Jetpack\Extensions\Map\can_render_single_block_page
 */
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Map\\rebuild_map_block_div' )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Map\\can_render_single_block_page' )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Map\\get_map_provider' )]
class Map_Block_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Start without a provider filter: wpcomsh hooks one that returns mapkit.
	 */
	public function set_up() {
		parent::set_up();
		remove_all_filters( 'wpcom_map_block_map_provider' );
	}

	/**
	 * Post types a test registered.
	 *
	 * @var string[]
	 */
	private $registered_post_types = array();

	/**
	 * Clear the cookie and test post types between tests.
	 */
	public function tear_down() {
		unset( $_COOKIE['map_provider'] );
		foreach ( $this->registered_post_types as $post_type ) {
			unregister_post_type( $post_type );
		}
		$this->registered_post_types = array();
		parent::tear_down();
	}

	/**
	 * Register a post type unless a module already did.
	 *
	 * @param string $post_type Post type.
	 * @param array  $args      Registration arguments.
	 */
	private function register_test_post_type( $post_type, $args ) {
		if ( ! post_type_exists( $post_type ) ) {
			register_post_type( $post_type, $args );
			$this->registered_post_types[] = $post_type;
		}
	}

	/**
	 * Regex back-references in attribute values must render literally, not re-insert the saved tag.
	 *
	 * @dataProvider provide_back_references
	 *
	 * @param array  $attr      Block attributes.
	 * @param string $map_style Saved data-map-style value.
	 * @param string $expected  Substring the rebuilt tag must contain.
	 */
	#[DataProvider( 'provide_back_references' )]
	public function test_rebuild_map_block_div_ignores_back_references( $attr, $map_style, $expected ) {
		$content = '<div class="wp-block-jetpack-map x onfocus=alert(1) autofocus y" data-map-style="' . $map_style . '"><div class="wp-block-jetpack-map__map"></div></div>';

		$result = Map\rebuild_map_block_div( $attr, $content, 'mapbox', array( 'key' => 'k' ) );

		$this->assertStringContainsString( $expected, $result );
		$this->assertStringNotContainsString( 'onfocus', $result, 'The saved tag must not be re-inserted.' );
		$this->assertStringStartsWith( '<div class="wp-block-jetpack-map', $result );
		$this->assertStringEndsWith( '<div class="wp-block-jetpack-map__map"></div></div>', $result );
	}

	/**
	 * Attribute values containing back-references.
	 */
	public static function provide_back_references() {
		return array(
			'className $0' => array( array( 'className' => '$0' ), 'default', 'class="wp-block-jetpack-map $0"' ),
			'className \1' => array( array( 'className' => '\\1' ), 'default', 'class="wp-block-jetpack-map \\1"' ),
			'align ${0}'   => array( array( 'align' => '${0}' ), 'default', 'class="wp-block-jetpack-map align${0}"' ),
			'map style $0' => array( array(), '$0', 'data-map-style="$0"' ),
		);
	}

	/**
	 * Only known providers come back from the cookie or the filter.
	 *
	 * @dataProvider provide_map_provider_sources
	 *
	 * @param string|null $cookie   Value of the map_provider cookie, or null for none.
	 * @param string|null $filtered Value the filter returns, or null for no filter.
	 * @param string      $expected Expected provider.
	 */
	#[DataProvider( 'provide_map_provider_sources' )]
	public function test_get_map_provider_allows_only_known_providers( $cookie, $filtered, $expected ) {
		if ( null !== $cookie ) {
			$_COOKIE['map_provider'] = $cookie;
		}
		if ( null !== $filtered ) {
			add_filter(
				'wpcom_map_block_map_provider',
				function () use ( $filtered ) {
					return $filtered;
				}
			);
		}

		$this->assertSame( $expected, Map\get_map_provider( '<div class="wp-block-jetpack-map"></div>' ) );
	}

	/**
	 * Data provider for test_get_map_provider_allows_only_known_providers.
	 *
	 * @return array
	 */
	public static function provide_map_provider_sources() {
		return array(
			'cookie mapkit'                   => array( 'mapkit', null, 'mapkit' ),
			'cookie shortcode'                => array( '[gallery ids="1,2,3"]', null, 'mapbox' ),
			'cookie shortcode, filter mapkit' => array( '[gallery]', 'mapkit', 'mapkit' ),
			'filter mapkit'                   => array( null, 'mapkit', 'mapkit' ),
			'filter shortcode'                => array( null, '[gallery]', 'mapbox' ),
		);
	}

	/**
	 * The single-block page renders only public posts with a map, whoever asks.
	 *
	 * @dataProvider provide_single_block_page_posts
	 *
	 * @param array $postarr  Post fields.
	 * @param bool  $expected Whether the page may render.
	 */
	#[DataProvider( 'provide_single_block_page_posts' )]
	public function test_can_render_single_block_page( $postarr, $expected ) {
		$this->register_test_post_type( 'feedback', array( 'capability_type' => 'page' ) );
		$this->register_test_post_type( 'jetpack-portfolio', array( 'public' => true ) );
		if ( 'revision' === ( $postarr['post_type'] ?? '' ) ) {
			$postarr['post_parent'] = self::factory()->post->create();
		}
		$post = get_post( self::factory()->post->create( $postarr ) );

		wp_set_current_user( 0 );
		$this->assertSame( $expected, Map\can_render_single_block_page( $post ), 'Logged out' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( $expected, Map\can_render_single_block_page( $post ), 'Administrator' );
	}

	/**
	 * Data provider for test_can_render_single_block_page.
	 *
	 * @return array
	 */
	public static function provide_single_block_page_posts() {
		$map = '<!-- wp:jetpack/map {"points":[{"title":"Marker"}]} --><div class="wp-block-jetpack-map"></div><!-- /wp:jetpack/map -->';
		return array(
			'published post'          => array( array( 'post_content' => $map ), true ),
			'published page'          => array(
				array(
					'post_content' => $map,
					'post_type'    => 'page',
				),
				true,
			),
			'public custom post type' => array(
				array(
					'post_content' => $map,
					'post_type'    => 'jetpack-portfolio',
				),
				true,
			),
			'subscribers only'        => array(
				array(
					'post_content' => $map,
					'meta_input'   => array( '_jetpack_newsletter_access' => 'subscribers' ),
				),
				false,
			),
			'paywall block'           => array( array( 'post_content' => $map . '<!-- wp:jetpack/paywall /-->' ), false ),
			'no map block'            => array( array( 'post_content' => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ), false ),
			'draft'                   => array(
				array(
					'post_content' => $map,
					'post_status'  => 'draft',
				),
				false,
			),
			'private'                 => array(
				array(
					'post_content' => $map,
					'post_status'  => 'private',
				),
				false,
			),
			'scheduled'               => array(
				array(
					'post_content' => $map,
					'post_status'  => 'future',
					'post_date'    => '2099-01-01 00:00:00',
				),
				false,
			),
			'private page'            => array(
				array(
					'post_content' => $map,
					'post_type'    => 'page',
					'post_status'  => 'private',
				),
				false,
			),
			'password'                => array(
				array(
					'post_content'  => $map,
					'post_password' => 'pass',
				),
				false,
			),
			'form response'           => array(
				array(
					'post_content' => $map,
					'post_type'    => 'feedback',
				),
				false,
			),
			'autosave'                => array(
				array(
					'post_content' => $map,
					'post_type'    => 'revision',
					'post_status'  => 'inherit',
					'post_name'    => '1-autosave-v1',
				),
				false,
			),
		);
	}

	/**
	 * A missing post never renders.
	 */
	public function test_can_render_single_block_page_without_post() {
		$this->assertFalse( Map\can_render_single_block_page( null ) );
	}
}
