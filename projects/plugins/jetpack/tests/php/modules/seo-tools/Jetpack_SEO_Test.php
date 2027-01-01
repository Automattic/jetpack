<?php
/**
 * Class Jetpack_SEO_Test.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\SEO\Initializer;
use Automattic\Jetpack\SEO\Llms_Txt;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo-posts.php';
require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo-titles.php';
require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo-utils.php';
require_once JETPACK__PLUGIN_DIR . 'modules/seo-tools/class-jetpack-seo.php';
require_once __DIR__ . '/woocommerce-stubs.php';

/**
 * Tests Jetpack's SEO output and post metadata registration.
 */
class Jetpack_SEO_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Instance under test.
	 *
	 * @var Jetpack_SEO
	 */
	private $seo;

	/**
	 * Whether the current test registered the product post type and category.
	 *
	 * @var bool
	 */
	private $registered_product = false;

	/**
	 * Set up the test instance.
	 */
	public function set_up() {
		parent::set_up();
		$this->seo = new Jetpack_SEO();
	}

	/**
	 * Tear down options set during tests.
	 */
	public function tear_down() {
		update_option( 'show_on_front', 'posts' );
		delete_option( 'page_on_front' );
		delete_option( 'page_for_posts' );
		delete_option( Jetpack_SEO_Utils::FRONT_PAGE_META_OPTION );
		delete_option( Jetpack_SEO_Titles::TITLE_FORMATS_OPTION );
		delete_option( 'woocommerce_shop_page_id' );
		if ( $this->registered_product ) {
			unregister_taxonomy( 'product_cat' );
			unregister_post_type( 'product' );
			$this->registered_product = false;
		}
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_rest_post_types
	 * @param string $post_type Post type slug.
	 */
	#[DataProvider( 'provide_rest_post_types' )]
	public function test_rest_unhide_and_include_preserves_llms_txt_inclusion( $post_type ) {
		register_post_type(
			'seo_book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'rest_base'    => 'seo-books',
				'supports'     => array( 'title', 'editor', 'custom-fields' ),
			)
		);
		$post_id         = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$user_id         = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$registered_meta = $GLOBALS['wp_meta_keys'];
		wp_set_current_user( $user_id );

		try {
			$GLOBALS['wp_rest_server'] = null;
			unregister_meta_key( 'post', Jetpack_SEO_Posts::NOINDEX_META_KEY );
			unregister_meta_key( 'post', Llms_Txt::META_ALWAYS_INCLUDE );
			Initializer::register_write_hooks();
			$this->seo->init();

			$route   = '/wp/v2/' . get_post_type_object( $post_type )->rest_base . '/' . $post_id;
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_body_params( array( 'meta' => array( Jetpack_SEO_Posts::NOINDEX_META_KEY => true ) ) );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$this->assertTrue( $response->get_data()['meta'][ Jetpack_SEO_Posts::NOINDEX_META_KEY ] );

			$request = new WP_REST_Request( 'POST', $route );
			$request->set_body_params(
				array(
					'meta' => array(
						Jetpack_SEO_Posts::NOINDEX_META_KEY => false,
						Llms_Txt::META_ALWAYS_INCLUDE => true,
					),
				)
			);
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$this->assertFalse( $response->get_data()['meta'][ Jetpack_SEO_Posts::NOINDEX_META_KEY ] );
			$this->assertTrue( $response->get_data()['meta'][ Llms_Txt::META_ALWAYS_INCLUDE ] );

			$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
			$this->assertSame( 200, $response->get_status() );
			$this->assertTrue( $response->get_data()['meta'][ Llms_Txt::META_ALWAYS_INCLUDE ] );
		} finally {
			$GLOBALS['wp_meta_keys']   = $registered_meta;
			$GLOBALS['wp_rest_server'] = null;
			unregister_post_type( 'seo_book' );
			wp_set_current_user( 0 );
		}
	}

	/**
	 * @return array
	 */
	public static function provide_rest_post_types() {
		return array(
			'Post'        => array( 'post' ),
			'Page'        => array( 'page' ),
			'Custom type' => array( 'seo_book' ),
		);
	}

	/**
	 * On a latest-posts homepage with the front-page meta description blank, the newest
	 * post's custom SEO description must NOT leak into og:description.
	 */
	public function test_latest_posts_homepage_does_not_use_post_custom_description() {
		update_option( 'show_on_front', 'posts' );
		delete_option( Jetpack_SEO_Utils::FRONT_PAGE_META_OPTION );

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, Jetpack_SEO_Posts::DESCRIPTION_META_KEY, 'This is the post custom SEO description.' );

		$this->go_to( home_url( '/' ) );

		$tags = $this->seo->set_custom_og_tags( array() );

		$this->assertArrayNotHasKey( 'og:description', $tags, 'og:description should not be set on a latest-posts homepage when front-page meta is blank.' );
	}

	/**
	 * On a category archive, the first post's custom SEO description must NOT be used
	 * as the page's og:description.
	 */
	public function test_category_archive_does_not_use_post_custom_description() {
		$cat_id  = self::factory()->category->create();
		$post_id = self::factory()->post->create( array( 'post_category' => array( $cat_id ) ) );
		update_post_meta( $post_id, Jetpack_SEO_Posts::DESCRIPTION_META_KEY, 'Post description on an archive.' );

		$this->go_to( get_category_link( $cat_id ) );

		$tags = $this->seo->set_custom_og_tags( array() );

		$this->assertArrayNotHasKey( 'og:description', $tags, 'og:description should not be set from a post on a category archive.' );
	}

	/**
	 * On a single post view, the post's custom SEO description is used as og:description, unless the post is behind its password.
	 *
	 * @dataProvider provide_single_post_descriptions
	 *
	 * @param array  $post_args Post fields.
	 * @param string $expected  og:description, or empty for none.
	 */
	#[DataProvider( 'provide_single_post_descriptions' )]
	public function test_single_post_custom_description( $post_args, $expected ) {
		$post_id = self::factory()->post->create( $post_args );
		update_post_meta( $post_id, Jetpack_SEO_Posts::DESCRIPTION_META_KEY, 'The single post description.' );

		$this->go_to( get_permalink( $post_id ) );

		$tags = $this->seo->set_custom_og_tags( array() );

		$this->assertSame( $expected, $tags['og:description'] ?? '' );
	}

	/**
	 * Data provider for test_single_post_custom_description.
	 *
	 * @return array
	 */
	public static function provide_single_post_descriptions() {
		return array(
			'public post'        => array( array(), 'The single post description.' ),
			'password-protected' => array( array( 'post_password' => 'secret' ), '' ),
		);
	}

	/**
	 * On a static front page with a custom SEO description and no site-wide front-page
	 * meta, the page's per-post custom description is still used.
	 */
	public function test_static_front_page_uses_custom_description_when_front_page_meta_blank() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $page_id, Jetpack_SEO_Posts::DESCRIPTION_META_KEY, 'Static front page description.' );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );
		delete_option( Jetpack_SEO_Utils::FRONT_PAGE_META_OPTION );

		$this->go_to( home_url( '/' ) );

		$tags = $this->seo->set_custom_og_tags( array() );

		$this->assertSame( 'Static front page description.', $tags['og:description'] ?? '', 'og:description should use the static front page\'s custom description when front-page meta is blank.' );
	}

	/**
	 * The posts page shows its own description, or the homepage's when it has none to show.
	 *
	 * @dataProvider provide_posts_page_descriptions
	 *
	 * @param array  $page_args            Post fields for the posts page.
	 * @param string $seo_description      SEO description saved on the posts page.
	 * @param string $expected_description The posts page's description in its tags, or empty for none.
	 * @param string $expected_title       The og:title set for the posts page, or empty for none.
	 */
	#[DataProvider( 'provide_posts_page_descriptions' )]
	public function test_posts_page_description( $page_args, $seo_description, $expected_description, $expected_title ) {
		$this->go_to_posts_page( $page_args, $seo_description );

		ob_start();
		$this->seo->meta_tags();
		$output = ob_get_clean();
		$tags   = $this->seo->set_custom_og_tags( array() );

		$this->assertStringContainsString( '<meta name="description" content="' . ( $expected_description ? $expected_description : 'Front page description.' ) . '" />', $output );
		$this->assertSame( $expected_description, $tags['og:description'] ?? '' );
		$this->assertSame( $expected_title, $tags['og:title'] ?? '' );
	}

	/**
	 * Data provider for test_posts_page_description.
	 *
	 * @return array
	 */
	public static function provide_posts_page_descriptions() {
		$excerpt = array( 'post_excerpt' => 'Blog excerpt.' );

		return array(
			'SEO description wins over excerpt' => array( $excerpt, 'Blog SEO description.', 'Blog SEO description.', 'Our Blog' ),
			'excerpt when no SEO description'   => array( $excerpt, '', 'Blog excerpt.', 'Our Blog' ),
			'neither set'                       => array( array( 'post_excerpt' => '' ), '', '', 'Our Blog' ),
			'password-protected'                => array( $excerpt + array( 'post_password' => 'secret' ), 'Blog SEO description.', '', 'Our Blog' ),
			'private page'                      => array( $excerpt + array( 'post_status' => 'private' ), 'Blog SEO description.', '', '' ),
		);
	}

	/**
	 * The posts page's title comes from its own SEO title, then the Pages title format, never from a listed post.
	 *
	 * @dataProvider provide_posts_page_titles
	 *
	 * @param array  $page_args      Post fields for the posts page.
	 * @param string $seo_title      SEO title saved on the posts page.
	 * @param bool   $pages_format   Whether a Pages title format is set.
	 * @param string $expected_title Expected document title.
	 * @param string $expected_og    Expected og:title, or empty for none.
	 */
	#[DataProvider( 'provide_posts_page_titles' )]
	public function test_posts_page_title( $page_args, $seo_title, $pages_format, $expected_title, $expected_og ) {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Latest Post' ) );
		update_post_meta( $post_id, Jetpack_SEO_Posts::HTML_TITLE_META_KEY, 'Post SEO Title' );

		if ( $pages_format ) {
			update_option(
				Jetpack_SEO_Titles::TITLE_FORMATS_OPTION,
				array(
					'pages' => array(
						array(
							'type'  => 'token',
							'value' => 'page_title',
						),
						array(
							'type'  => 'string',
							'value' => ' | Pages format',
						),
					),
				)
			);
		}

		$this->go_to_posts_page( $page_args, '' );
		update_post_meta( get_queried_object_id(), Jetpack_SEO_Posts::HTML_TITLE_META_KEY, $seo_title );

		$this->assertSame( $expected_title, Jetpack_SEO_Titles::get_custom_title( 'Default Title' ) );
		$this->assertSame( $expected_og, $this->seo->set_custom_og_tags( array() )['og:title'] ?? '' );
	}

	/**
	 * Data provider for test_posts_page_title.
	 *
	 * @return array
	 */
	public static function provide_posts_page_titles() {
		return array(
			'SEO title'          => array( array(), 'Blog SEO Title', false, 'Blog SEO Title', 'Blog SEO Title' ),
			'pages title format' => array( array(), '', true, 'Our Blog | Pages format', 'Our Blog | Pages format' ),
			'neither set'        => array( array(), '', false, 'Default Title', 'Our Blog' ),
			'private page'       => array( array( 'post_status' => 'private' ), 'Blog SEO Title', true, 'Default Title', '' ),
		);
	}

	/**
	 * A site that hands SEO to another plugin keeps its Open Graph tags on the posts page.
	 */
	public function test_posts_page_og_tags_unchanged_when_seo_tools_disabled() {
		$this->go_to_posts_page( array( 'post_excerpt' => 'Blog excerpt.' ), '' );

		add_filter( 'jetpack_disable_seo_tools', '__return_true' );

		$this->assertSame( array(), $this->seo->set_custom_og_tags( array() ) );
	}

	/**
	 * Creates a posts page on a site with a static front page, and views it.
	 *
	 * @param array  $page_args       Post fields for the posts page.
	 * @param string $seo_description SEO description saved on the posts page.
	 */
	private function go_to_posts_page( $page_args, $seo_description ) {
		$front_page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$posts_page_id = self::factory()->post->create(
			$page_args + array(
				'post_type'  => 'page',
				'post_title' => 'Our Blog',
			)
		);
		update_post_meta( $posts_page_id, Jetpack_SEO_Posts::DESCRIPTION_META_KEY, $seo_description );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front_page_id );
		update_option( 'page_for_posts', $posts_page_id );
		update_option( Jetpack_SEO_Utils::FRONT_PAGE_META_OPTION, 'Front page description.' );

		$this->go_to( get_permalink( $posts_page_id ) );
	}

	/**
	 * The shop's title comes from the Shop page's own SEO title, then the Archives title format.
	 *
	 * @dataProvider provide_shop_page_titles
	 *
	 * @param array  $page_args       Post fields for the Shop page.
	 * @param string $seo_title       SEO title saved on the Shop page.
	 * @param bool   $archives_format Whether an Archives title format is set.
	 * @param array  $query_args      Query arguments added to the shop's URL.
	 * @param string $expected_title  Expected document title.
	 * @param string $expected_og     Expected og:title, or empty for none.
	 */
	#[DataProvider( 'provide_shop_page_titles' )]
	public function test_shop_page_title( $page_args, $seo_title, $archives_format, $query_args, $expected_title, $expected_og ) {
		if ( $archives_format ) {
			update_option(
				Jetpack_SEO_Titles::TITLE_FORMATS_OPTION,
				array(
					'archives' => array(
						array(
							'type'  => 'token',
							'value' => 'archive_title',
						),
						array(
							'type'  => 'string',
							'value' => ' | Archives format',
						),
					),
				)
			);
		}

		$this->go_to_shop( $page_args, array( Jetpack_SEO_Posts::HTML_TITLE_META_KEY => $seo_title ), $query_args );

		$this->assertSame( $expected_title, Jetpack_SEO_Titles::get_custom_title( 'Default Title' ) );
		$this->assertSame( $expected_og, $this->seo->set_custom_og_tags( array() )['og:title'] ?? '' );
	}

	/**
	 * Data provider for test_shop_page_title.
	 *
	 * @return array
	 */
	public static function provide_shop_page_titles() {
		return array(
			'SEO title wins over Archives format' => array( array(), 'Shop SEO Title', true, array(), 'Shop SEO Title', 'Shop SEO Title' ),
			'Archives format when no SEO title'   => array( array(), '', true, array(), 'Products | Archives format', 'Products | Archives format' ),
			'neither set'                         => array( array(), '', false, array(), 'Default Title', '' ),
			'private page'                        => array( array( 'post_status' => 'private' ), 'Shop SEO Title', false, array(), 'Default Title', '' ),
			'product search'                      => array( array(), 'Shop SEO Title', false, array( 's' => 'Hoodie' ), 'Default Title', '' ),
			'filtered by category'                => array( array(), 'Shop SEO Title', false, array( 'product_cat' => 'hoodies' ), 'Default Title', '' ),
		);
	}

	/**
	 * The shop shows the Shop page's own SEO description, or the homepage's when it has none to show.
	 *
	 * @dataProvider provide_shop_page_descriptions
	 *
	 * @param array  $page_args       Post fields for the Shop page.
	 * @param string $seo_description SEO description saved on the Shop page.
	 * @param array  $query_args      Query arguments added to the shop's URL.
	 * @param string $expected        The Shop page's description in its tags, or empty for none.
	 */
	#[DataProvider( 'provide_shop_page_descriptions' )]
	public function test_shop_page_description( $page_args, $seo_description, $query_args, $expected ) {
		$this->go_to_shop( $page_args, array( Jetpack_SEO_Posts::DESCRIPTION_META_KEY => $seo_description ), $query_args );

		ob_start();
		$this->seo->meta_tags();
		$output = ob_get_clean();
		$tags   = $this->seo->set_custom_og_tags( array() );

		$this->assertStringContainsString( '<meta name="description" content="' . ( $expected ? $expected : 'Front page description.' ) . '" />', $output );
		$this->assertSame( $expected, $tags['og:description'] ?? '' );
	}

	/**
	 * Data provider for test_shop_page_description.
	 *
	 * @return array
	 */
	public static function provide_shop_page_descriptions() {
		return array(
			'SEO description'    => array( array(), 'Shop SEO description.', array(), 'Shop SEO description.' ),
			'none set'           => array( array(), '', array(), '' ),
			'password-protected' => array( array( 'post_password' => 'secret' ), 'Shop SEO description.', array(), '' ),
			'private page'       => array( array( 'post_status' => 'private' ), 'Shop SEO description.', array(), '' ),
			'product search'     => array( array(), 'Shop SEO description.', array( 's' => 'Hoodie' ), '' ),
		);
	}

	/**
	 * The shop filtered by a product category describes that category, not the Shop page.
	 */
	public function test_shop_filtered_by_category_keeps_term_description() {
		$this->go_to_shop( array(), array( Jetpack_SEO_Posts::DESCRIPTION_META_KEY => 'Shop SEO description.' ), array( 'product_cat' => 'hoodies' ) );
		$this->assertTrue( is_shop() && is_tax( 'product_cat' ) );

		ob_start();
		$this->seo->meta_tags();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<meta name="description" content="All our hoodies." />', $output );
		$this->assertArrayNotHasKey( 'og:description', $this->seo->set_custom_og_tags( array() ) );
	}

	/**
	 * When the Shop page is the static homepage, the site-wide homepage description still wins.
	 */
	public function test_shop_as_homepage_keeps_site_wide_description() {
		$shop_page_id = $this->go_to_shop( array(), array( Jetpack_SEO_Posts::DESCRIPTION_META_KEY => 'Shop SEO description.' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $shop_page_id );
		$this->go_to( home_url( '/' ) );

		// Copy WooCommerce's rewrite of the homepage query; the queried object is cached first, as is_front_page() needs it.
		global $wp_query;
		get_queried_object();
		$wp_query->is_singular          = false;
		$wp_query->is_archive           = true;
		$wp_query->is_post_type_archive = true;
		$wp_query->set( 'post_type', 'product' );
		$this->assertTrue( is_front_page() && is_shop() );

		ob_start();
		$this->seo->meta_tags();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<meta name="description" content="Front page description." />', $output );
	}

	/**
	 * Creates a WooCommerce Shop page and a product, and views the shop's product archive.
	 *
	 * @param array $page_args  Post fields for the Shop page.
	 * @param array $meta       Post meta saved on the Shop page.
	 * @param array $query_args Query arguments added to the shop's URL.
	 * @return int The Shop page's ID.
	 */
	private function go_to_shop( $page_args, $meta, $query_args = array() ) {
		if ( ! post_type_exists( 'product' ) ) {
			register_post_type(
				'product',
				array(
					'public'      => true,
					'has_archive' => true,
					'label'       => 'Products',
				)
			);
			register_taxonomy( 'product_cat', 'product' );
			$this->registered_product = true;
		}

		$product_id = self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => 'Hoodie',
			)
		);
		update_post_meta( $product_id, Jetpack_SEO_Posts::HTML_TITLE_META_KEY, 'Hoodie SEO Title' );
		$term_id = self::factory()->term->create(
			array(
				'taxonomy'    => 'product_cat',
				'name'        => 'Hoodies',
				'slug'        => 'hoodies',
				'description' => 'All our hoodies.',
			)
		);
		wp_set_object_terms( $product_id, $term_id, 'product_cat' );

		$shop_page_id = self::factory()->post->create(
			$page_args + array(
				'post_type'  => 'page',
				'post_title' => 'Shop',
			)
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $shop_page_id, $key, $value );
		}

		update_option( 'woocommerce_shop_page_id', $shop_page_id );
		update_option( Jetpack_SEO_Utils::FRONT_PAGE_META_OPTION, 'Front page description.' );

		$this->go_to( add_query_arg( $query_args, get_post_type_archive_link( 'product' ) ) );

		return $shop_page_id;
	}

	/**
	 * A post's noindex setting applies to that post's own page, not to archives listing it.
	 *
	 * @dataProvider provide_noindex_views
	 *
	 * @param string $view           Which page to load: 'single', 'home', 'category', or 'front'.
	 * @param bool   $expect_noindex Whether the page should get a robots noindex tag.
	 */
	#[DataProvider( 'provide_noindex_views' )]
	public function test_noindex_only_applies_to_the_post_being_viewed( $view, $expect_noindex ) {
		$cat_id  = self::factory()->category->create();
		$post_id = self::factory()->post->create( array( 'post_category' => array( $cat_id ) ) );
		update_post_meta( $post_id, Jetpack_SEO_Posts::NOINDEX_META_KEY, true );

		if ( 'front' === $view ) {
			$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
			update_post_meta( $page_id, Jetpack_SEO_Posts::NOINDEX_META_KEY, true );
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $page_id );
		}

		$urls = array(
			'single'   => get_permalink( $post_id ),
			'home'     => home_url( '/' ),
			'category' => get_category_link( $cat_id ),
			'front'    => home_url( '/' ),
		);
		$this->go_to( $urls[ $view ] );

		ob_start();
		$this->seo->meta_tags();
		$output = ob_get_clean();

		$this->assertSame( $expect_noindex, str_contains( $output, '<meta name="robots" content="noindex" />' ), $output );
	}

	/**
	 * Data provider for test_noindex_only_applies_to_the_post_being_viewed.
	 *
	 * @return array
	 */
	public static function provide_noindex_views() {
		return array(
			'single post'           => array( 'single', true ),
			'static front page'     => array( 'front', true ),
			'latest-posts homepage' => array( 'home', false ),
			'category archive'      => array( 'category', false ),
		);
	}
}
