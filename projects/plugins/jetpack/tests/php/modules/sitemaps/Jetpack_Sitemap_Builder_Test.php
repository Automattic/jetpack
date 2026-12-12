<?php
/**
 * Tests for the Jetpack_Sitemap_Builder class.
 *
 * @package automattic/jetpack
 * @since 13.4
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-builder.php';
require_once __DIR__ . '/class-jetpack-sitemap-builder-test-stub.php';

/**
 * Test class for Jetpack_Sitemap_Builder.
 *
 * @since 13.4
 * @covers \Jetpack_Sitemap_Builder
 */
#[CoversClass( Jetpack_Sitemap_Builder::class )]
class Jetpack_Sitemap_Builder_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * @var Jetpack_Sitemap_Builder
	 */
	private $builder;

	/**
	 * Set up before each test
	 */
	public function set_up() {
		parent::set_up();
		$this->builder = new Jetpack_Sitemap_Builder();

		// Reset the sitemap state
		Jetpack_Sitemap_State::reset( JP_PAGE_SITEMAP_TYPE );
	}

	/**
	 * Clean up after each test
	 */
	public function tear_down() {
		// Clean up any registered post types
		if ( post_type_exists( 'test_cpt' ) ) {
			unregister_post_type( 'test_cpt' );
		}

		// Reset permalink structure
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '' );
		$wp_rewrite->flush_rules( true );

		// Clean up sitemap state and options
		Jetpack_Sitemap_State::delete();
		delete_option( 'jetpack_sitemap_post_types' );

		parent::tear_down();
	}

	/**
	 * Test constructor sets up default post types
	 */
	public function test_constructor_sets_default_post_types() {
		$post_types = get_option( 'jetpack_sitemap_post_types' );
		$this->assertEquals( array( 'post', 'page' ), $post_types );
	}

	/**
	 * Posts that overflow one page sitemap continue in the next, each listed exactly once.
	 */
	public function test_page_sitemaps_split_posts_by_id() {
		global $wpdb;

		// One multi-row INSERT: the post factory takes ~20 s for this many posts.
		$rows = array();
		for ( $i = 0; $i <= JP_SITEMAP_MAX_ITEMS; $i++ ) {
			$rows[] = $wpdb->prepare( "(1, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '', %s, '', 'publish', 'post', %s, '', '', '', '2024-01-01 00:00:00', '2024-01-01 00:00:00')", "Post $i", "post-$i" );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Each row is prepared above.
		$wpdb->query( "INSERT INTO $wpdb->posts (post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, post_type, post_name, to_ping, pinged, post_content_filtered, post_modified, post_modified_gmt) VALUES " . implode( ',', $rows ) );
		$expected = array_map( 'get_permalink', $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_type = 'post' ORDER BY ID" ) );

		$this->builder->update_sitemap();

		$librarian = new Jetpack_Sitemap_Librarian();
		$listed    = array();
		foreach ( array( 'sitemap-1.xml', 'sitemap-2.xml' ) as $name ) {
			preg_match_all( '#<loc>([^<]+)</loc>#', (string) $librarian->get_sitemap_text( $name, JP_PAGE_SITEMAP_TYPE ), $matches );
			$listed = array_merge( $listed, $matches[1] );
		}
		$listed = array_values( array_diff( $listed, array( home_url( '/' ) ) ) );

		$this->assertCount( JP_SITEMAP_MAX_ITEMS + 1, $expected );
		$this->assertSame( $expected, $listed );
	}

	/**
	 * Test sitemap generation with custom post types
	 */
	public function test_sitemap_with_custom_post_types() {
		// Reset the sitemap state to ensure clean test
		Jetpack_Sitemap_State::reset( JP_PAGE_SITEMAP_TYPE );

		// Register a custom post type with minimal configuration
		register_post_type(
			'test_cpt',
			array(
				'public'       => true,
				'has_archive'  => true,
				'show_in_rest' => false,
				'rewrite'      => array(
					'slug'       => 'test_cpt',
					'with_front' => true,
					'pages'      => true,
					'feeds'      => true,
					'ep_mask'    => 1,
				),
				'supports'     => array(),
			)
		);

		// Ensure rewrite rules are flushed
		global $wp_rewrite;
		$wp_rewrite->init();
		$wp_rewrite->flush_rules( true );

		// Update sitemap post types option directly
		update_option(
			'jetpack_sitemap_post_types',
			array( 'post', 'page', 'test_cpt' )
		);

		// Create some custom post type content
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'test_cpt',
				'post_status' => 'publish',
				'post_title'  => 'Test CPT Post',
				'post_name'   => 'test-cpt-post',
			)
		);

		// Force permalink structure to ensure consistent URLs
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		$wp_rewrite->flush_rules( true );

		// Generate sitemap
		$this->builder->update_sitemap();

		// Check that custom post type URLs are included
		$librarian = new Jetpack_Sitemap_Librarian();
		$sitemap   = $librarian->get_sitemap_text( 'sitemap-1.xml', JP_PAGE_SITEMAP_TYPE );

		$post_url = get_permalink( $post_id );
		$this->assertStringContainsString( $post_url, $sitemap );

		// Clean up
		unregister_post_type( 'test_cpt' );
		$wp_rewrite->set_permalink_structure( '' );
		$wp_rewrite->flush_rules( true );
		Jetpack_Sitemap_State::delete();
		delete_option( 'jetpack_sitemap_post_types' );
	}

	/**
	 * "lastmod" date from other URLs filter is considered when building a sitemap.
	 *
	 * @group jetpack-sitemap
	 * @since 13.4
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_build_one_page_sitemap_considers_lastmod_from_other_urls() {
		$other_urls = array(
			array(
				'loc'     => 'https://example.com/1',
				'lastmod' => '2019-01-01T00:00:00Z',
			),
			array(
				'loc'     => 'https://example.com/2',
				'lastmod' => '2024-03-08T01:02:03Z',
			),
			array(
				'loc'     => 'https://example.com/3',
				'lastmod' => '2022-02-02T00:00:00Z',
			),
		);

		$callback = function () use ( $other_urls ) {
			return $other_urls;
		};

		add_filter( 'jetpack_page_sitemap_other_urls', $callback );

		$builder = new Jetpack_Sitemap_Builder();
		$result  = $builder->build_one_page_sitemap( 1, 1 );

		remove_filter( 'jetpack_page_sitemap_other_urls', $callback );
		remove_filter( 'jetpack_sitemap_flat_master_index', '__return_true' );

		$this->assertSame( '2024-03-08T01:02:03Z', $result['last_modified'], 'Last modified date is not the one from the other_urls filter.' );
	}

	/**
	 * Bytes XML can't hold in an attachment's file name are percent-encoded, so the image URL still resolves.
	 *
	 * @dataProvider provide_attached_files_with_invalid_xml_bytes
	 * @group jetpack-sitemap
	 *
	 * @param string $file     The attachment's file name.
	 * @param string $expected The end of the expected image:loc.
	 */
	#[DataProvider( 'provide_attached_files_with_invalid_xml_bytes' )]
	#[Group( 'jetpack-sitemap' )]
	public function test_image_loc_percent_encodes_invalid_xml_bytes( $file, $expected ) {
		$parent_id     = self::factory()->post->create();
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => '2019/07/test.jpg',
				'post_parent'    => $parent_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		// Filtered, not stored: the utf8mb4 test database rejects the invalid bytes some rows need.
		add_filter(
			'wp_get_attachment_url',
			static function () use ( $file ) {
				return 'https://example.com/wp-content/uploads/' . $file;
			}
		);

		$method = new ReflectionMethod( Jetpack_Sitemap_Builder::class, 'image_post_to_sitemap_item' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$item = $method->invoke( $this->builder, get_post( $attachment_id ) );

		$this->assertStringEndsWith( $expected, $item['xml']['url']['image:image']['image:loc'] );
	}

	/**
	 * Data provider for test_image_loc_percent_encodes_invalid_xml_bytes().
	 *
	 * @return array
	 */
	public static function provide_attached_files_with_invalid_xml_bytes() {
		return array(
			'control character' => array( "2019/07/te\x01st.jpg", '/2019/07/te%01st.jpg' ),
			'non-UTF-8 byte'    => array( "2019/07/caf\xE9.jpg", '/2019/07/caf%E9.jpg' ),
			'noncharacter'      => array( "2019/07/a\u{FFFE}b.jpg", '/2019/07/a%EF%BF%BEb.jpg' ),
			'valid UTF-8 kept'  => array( "2019/07/caf\u{00E9}.jpg", "/2019/07/caf\u{00E9}.jpg" ),
		);
	}

	/**
	 * Video content and thumbnail URLs get the same encoding as image:loc, before esc_url() can strip anything.
	 *
	 * @group jetpack-sitemap
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_video_locs_percent_encode_invalid_xml_bytes() {
		$parent_id     = self::factory()->post->create();
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => '2019/07/test.mp4',
				'post_parent'    => $parent_id,
				'post_mime_type' => 'video/mp4',
			)
		);
		add_filter(
			'wp_get_attachment_url',
			static function () {
				return "https://example.com/wp-content/uploads/2019/07/caf\xE9.mp4";
			}
		);
		add_filter(
			'jetpack_video_sitemap_default_thumbnail',
			static function () {
				return "https://example.com/wp-content/uploads/2019/07/th\x01umb.jpg";
			}
		);

		$method = new ReflectionMethod( Jetpack_Sitemap_Builder::class, 'video_post_to_sitemap_item' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$video = $method->invoke( $this->builder, get_post( $attachment_id ) )['xml']['url']['video:video'];

		$this->assertStringEndsWith( '/2019/07/caf%E9.mp4', $video['video:content_loc'] );
		$this->assertStringEndsWith( '/2019/07/th%01umb.jpg', $video['video:thumbnail_loc'] );
	}

	/**
	 * Media attached to a post whose body is withheld from visitors stays out of the image and video sitemaps.
	 *
	 * @dataProvider provide_media_parents
	 * @group jetpack-sitemap
	 *
	 * @param string $method   Builder method for the media type.
	 * @param string $mime     Attachment MIME type.
	 * @param array  $parent   Parent post args.
	 * @param string $access   Parent's Newsletter access level.
	 * @param bool   $expected Whether the item is listed.
	 */
	#[DataProvider( 'provide_media_parents' )]
	#[Group( 'jetpack-sitemap' )]
	public function test_media_of_gated_posts_is_left_out( $method, $mime, $parent, $access, $expected ) {
		$parent_id = self::factory()->post->create( $parent );
		update_post_meta( $parent_id, '_jetpack_newsletter_access', $access );
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => '2019/07/media',
				'post_parent'    => $parent_id,
				'post_mime_type' => $mime,
			)
		);

		$method = new ReflectionMethod( Jetpack_Sitemap_Builder::class, $method );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$item = $method->invoke( $this->builder, get_post( $attachment_id ) );

		$this->assertSame( $expected, null !== $item['xml'] );
	}

	/**
	 * Data provider for test_media_of_gated_posts_is_left_out().
	 *
	 * @return array
	 */
	public static function provide_media_parents() {
		$rows = array();
		foreach ( array(
			'image' => array( 'image_post_to_sitemap_item', 'image/jpeg' ),
			'video' => array( 'video_post_to_sitemap_item', 'video/mp4' ),
		) as $type => $media ) {
			$rows[ "$type, public parent" ]      = array_merge( $media, array( array(), 'everybody', true ) );
			$rows[ "$type, subscribers parent" ] = array_merge( $media, array( array(), 'subscribers', false ) );
			$rows[ "$type, paywalled parent" ]   = array_merge( $media, array( array( 'post_content' => 'Teaser<!-- wp:jetpack/paywall /-->Body' ), 'everybody', false ) );
			$rows[ "$type, password parent" ]    = array_merge( $media, array( array( 'post_password' => 'secret' ), 'everybody', false ) );
		}
		return $rows;
	}

	/**
	 * Every URL from the other URLs filter is listed, across batches and sitemap files.
	 *
	 * @group jetpack-sitemap
	 * @since 16.4
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_other_urls_are_not_skipped_between_batches() {
		$callback = $this->add_split_page_sitemap_fixture();

		$this->builder->update_sitemap();

		remove_filter( 'jetpack_page_sitemap_other_urls', $callback );

		$librarian = new Jetpack_Sitemap_Librarian();
		$listed    = array();
		foreach ( array( 'sitemap-1.xml', 'sitemap-2.xml', 'sitemap-3.xml' ) as $name ) {
			preg_match_all( '#<loc>([^<]+)</loc>#', (string) $librarian->get_sitemap_text( $name, JP_PAGE_SITEMAP_TYPE ), $matches );
			$listed = array_merge( $listed, $matches[1] );
		}

		$this->assertSame( array(), array_values( array_diff( call_user_func( $callback ), $listed ) ), 'URLs missing from the page sitemaps.' );
	}

	/**
	 * Enough URLs to spill over JP_SITEMAP_MAX_ITEMS into a second page sitemap.
	 *
	 * @return callable The filter callback, so the caller can remove it again.
	 */
	private function add_split_page_sitemap_fixture() {
		$callback = function () {
			$urls = array();
			for ( $i = 0; $i < JP_SITEMAP_MAX_ITEMS * 2; $i++ ) {
				$urls[] = 'https://example.com/' . $i;
			}
			return $urls;
		};

		add_filter( 'jetpack_page_sitemap_other_urls', $callback );

		return $callback;
	}

	/**
	 * Turn on the flat master sitemap layout, which ships off by default.
	 */
	private function enable_flat_master_index() {
		add_filter( 'jetpack_sitemap_flat_master_index', '__return_true' );
	}

	/**
	 * The master sitemap links leaf sitemaps directly when they fit in its buffer.
	 *
	 * A sitemap index file may not list other sitemap index files. When the leaf
	 * files do not fit, the master deliberately keeps the nested layout instead
	 * of dropping URLs — see the overflow test below.
	 *
	 * @link https://www.sitemaps.org/protocol.html#index
	 *
	 * @group jetpack-sitemap
	 * @since 16.2
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_master_sitemap_lists_leaf_sitemaps_when_they_fit() {
		$callback = $this->add_split_page_sitemap_fixture();
		$this->enable_flat_master_index();

		/*
		 * One pass covers this fixture: update_sitemap() builds up to
		 * JP_SITEMAP_UPDATE_SIZE files per call and this needs four. Calling it
		 * again would start a fresh cycle rather than continue this one.
		 */
		$this->builder->update_sitemap();

		remove_filter( 'jetpack_page_sitemap_other_urls', $callback );
		remove_filter( 'jetpack_sitemap_flat_master_index', '__return_true' );

		$librarian = new Jetpack_Sitemap_Librarian();

		// Sanity check: the content really did split across two sitemaps.
		$this->assertNotEmpty(
			$librarian->get_sitemap_text( 'sitemap-2.xml', JP_PAGE_SITEMAP_TYPE ),
			'Expected the URLs to split across more than one page sitemap.'
		);

		$master = $librarian->get_sitemap_text( 'sitemap.xml', JP_MASTER_SITEMAP_TYPE );

		$this->assertStringContainsString( 'sitemap-1.xml', $master );
		$this->assertStringContainsString( 'sitemap-2.xml', $master );
		$this->assertStringNotContainsString( 'sitemap-index-', $master );
	}

	/**
	 * Too many leaf sitemaps to list falls back to the nested index, intact.
	 *
	 * Filling the real buffer would take a million-plus URLs, so this shrinks it
	 * to one entry through the builder's buffer seam. The master must then link
	 * the per-type index rather than list some leaves and drop the rest, and the
	 * index it links must still reach every leaf.
	 *
	 * @group jetpack-sitemap
	 * @since 16.2
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_master_sitemap_falls_back_to_nested_index_when_leaves_do_not_fit() {
		$callback = $this->add_split_page_sitemap_fixture();
		$this->enable_flat_master_index();

		Jetpack_Sitemap_Builder_Test_Stub::$master_item_limit = 1;
		$builder = new Jetpack_Sitemap_Builder_Test_Stub();
		$builder->update_sitemap();

		remove_filter( 'jetpack_page_sitemap_other_urls', $callback );
		remove_filter( 'jetpack_sitemap_flat_master_index', '__return_true' );
		Jetpack_Sitemap_Builder_Test_Stub::reset();

		$librarian = new Jetpack_Sitemap_Librarian();
		$master    = $librarian->get_sitemap_text( 'sitemap.xml', JP_MASTER_SITEMAP_TYPE );

		$this->assertStringContainsString( 'sitemap-index-1.xml', $master );
		$this->assertStringNotContainsString( 'sitemap-1.xml', $master );

		// The fallback is only acceptable because the index still reaches everything.
		$index = $librarian->get_sitemap_text( 'sitemap-index-1.xml', JP_PAGE_SITEMAP_INDEX_TYPE );

		$this->assertStringContainsString( 'sitemap-1.xml', $index );
		$this->assertStringContainsString( 'sitemap-2.xml', $index );
	}

	/**
	 * A master sitemap is not replaced by one that cannot reach every file.
	 *
	 * This guard is not behind the flat-layout filter, so it applies to every
	 * site. Losing a sitemap file the state still expects has to leave the
	 * previously stored master alone rather than publish one that no longer
	 * reaches those URLs.
	 *
	 * @group jetpack-sitemap
	 * @since 16.2
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_master_sitemap_is_kept_when_a_sitemap_file_is_missing() {
		$callback = $this->add_split_page_sitemap_fixture();
		$this->enable_flat_master_index();

		$this->builder->update_sitemap();

		$librarian = new Jetpack_Sitemap_Librarian();
		$before    = $librarian->get_sitemap_text( 'sitemap.xml', JP_MASTER_SITEMAP_TYPE );

		$this->assertStringContainsString( 'sitemap-2.xml', $before );

		// Lose a file the state still expects, then run the master step again.
		$librarian->delete_sitemap_data( 'sitemap-2.xml', JP_PAGE_SITEMAP_TYPE );
		update_option(
			'jetpack-sitemap-state',
			array(
				'sitemap-type'  => JP_MASTER_SITEMAP_TYPE,
				'last-added'    => 0,
				'number'        => 0,
				'last-modified' => '1970-01-01 00:00:00',
				'max'           => array(
					JP_PAGE_SITEMAP_TYPE => array(
						'number'  => 2,
						'lastmod' => '1970-01-01 00:00:00',
					),
				),
			)
		);

		$this->builder->update_sitemap();

		remove_filter( 'jetpack_page_sitemap_other_urls', $callback );
		remove_filter( 'jetpack_sitemap_flat_master_index', '__return_true' );

		$this->assertSame(
			$before,
			$librarian->get_sitemap_text( 'sitemap.xml', JP_MASTER_SITEMAP_TYPE ),
			'The master sitemap should be left alone when a file it lists is gone.'
		);
	}

	/**
	 * The flat layout is opt-in: without the filter the master still nests.
	 *
	 * The default is expected to flip once the flat layout has been verified in
	 * production, at which point this test goes with it.
	 *
	 * @group jetpack-sitemap
	 * @since 16.2
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_master_sitemap_nests_by_default() {
		$callback = $this->add_split_page_sitemap_fixture();

		$this->builder->update_sitemap();

		remove_filter( 'jetpack_page_sitemap_other_urls', $callback );

		$librarian = new Jetpack_Sitemap_Librarian();
		$master    = $librarian->get_sitemap_text( 'sitemap.xml', JP_MASTER_SITEMAP_TYPE );

		$this->assertStringContainsString( 'sitemap-index-1.xml', $master );
		$this->assertStringNotContainsString( 'sitemap-1.xml', $master );

		$index = $librarian->get_sitemap_text( 'sitemap-index-1.xml', JP_PAGE_SITEMAP_INDEX_TYPE );

		$this->assertStringContainsString( '<sitemapindex', $index );
		$this->assertStringContainsString( 'sitemap-1.xml', $index );
		$this->assertStringContainsString( 'sitemap-2.xml', $index );
	}

	/**
	 * Test that cache suspension state is restored after sitemap update
	 *
	 * @group jetpack-sitemap
	 * @since 15.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_cache_suspension_state_restored() {
		// Create test content
		self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		$initial_state = wp_suspend_cache_addition();

		add_filter( 'jetpack_sitemap_suspend_cache_addition', '__return_true' );

		$this->builder->update_sitemap();

		$final_state = wp_suspend_cache_addition();
		$this->assertEquals( $initial_state, $final_state );

		remove_filter( 'jetpack_sitemap_suspend_cache_addition', '__return_true' );
	}

	/**
	 * Test that build_one_image_sitemap returns false when image sitemaps are disabled via filter.
	 *
	 * @group jetpack-sitemap
	 * @since 16.5
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_build_one_image_sitemap_returns_false_when_disabled() {
		add_filter( 'jetpack_sitemap_disable_image_sitemap', '__return_true' );

		$result = $this->builder->build_one_image_sitemap( 1, 0 );

		remove_filter( 'jetpack_sitemap_disable_image_sitemap', '__return_true' );

		$this->assertFalse( $result, 'Expected build_one_image_sitemap to return false when disabled.' );
	}

	/**
	 * Test that master sitemap excludes image sitemaps when image sitemaps are disabled via filter.
	 *
	 * @group jetpack-sitemap
	 * @since 16.5
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_master_sitemap_excludes_image_sitemap_when_disabled() {
		// Create a published post so page sitemap has content.
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		add_filter( 'jetpack_sitemap_disable_image_sitemap', '__return_true' );

		$this->builder->update_sitemap();

		remove_filter( 'jetpack_sitemap_disable_image_sitemap', '__return_true' );

		$librarian = new Jetpack_Sitemap_Librarian();
		$master    = $librarian->get_sitemap_text( 'sitemap.xml', JP_MASTER_SITEMAP_TYPE );

		$this->assertNotEmpty( $master, 'Master sitemap should exist.' );
		$this->assertStringNotContainsString( 'image-sitemap', $master, 'Master sitemap must not contain image sitemaps when disabled.' );
		$this->assertStringContainsString( 'sitemap-', $master, 'Master sitemap should still contain standard sitemaps.' );

		wp_delete_post( $post_id, true );
	}
}
