<?php
/**
 * Podcast Episode Block render tests.
 *
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast\Tests;

use Automattic\Jetpack\Podcast\Podcast_Episode_Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Block;
use WP_Block_Supports;

// Stand in for the optional WooCommerce Email Editor helpers the email
// renderer leans on, so render_email() can run in the package test env.
require_once __DIR__ . '/../mocks/class-mock-podcast-table-wrapper-helper.php';
require_once __DIR__ . '/../mocks/class-mock-podcast-styles-helper.php';

/**
 * Render-path coverage for Podcast_Episode_Block.
 *
 * @covers \Automattic\Jetpack\Podcast\Podcast_Episode_Block
 */
#[CoversClass( Podcast_Episode_Block::class )]
class Podcast_Episode_Block_Test extends BaseTestCase {

	private $default_attrs = array( 'mediaUrl' => 'https://example.com/episode.mp3' );

	/**
	 * Prime WP_Block_Supports so direct render_block calls don't warn from
	 * get_block_wrapper_attributes().
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'date_format', 'F j, Y' );
		WP_Block_Supports::$block_to_render = array(
			'blockName' => 'jetpack/podcast-episode',
			'attrs'     => array(),
		);
	}

	/**
	 * Tear down filters/options/block-supports state set in set_up.
	 */
	public function tear_down() {
		delete_option( 'podcasting_image' );
		delete_option( 'podcasting_image_id' );
		delete_option( 'date_format' );
		WP_Block_Supports::$block_to_render = null;
		parent::tear_down();
	}

	private function create_episode_post( $title = 'Test Episode' ) {
		return wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
			)
		);
	}

	private function block_ctx( $post_id ): WP_Block {
		// Construct a real WP_Block (matches render_block's @param) and
		// assign context post-hoc since the block isn't registered in this
		// test, so WP_Block::__construct skips its uses_context loop.
		$block          = new WP_Block(
			array(
				'blockName' => 'jetpack/podcast-episode',
				'attrs'     => array(),
			)
		);
		$block->context = array( 'postId' => $post_id );
		return $block;
	}

	/**
	 * Render with default_attrs merged with $extra and post context. Cleans up the post.
	 *
	 * @param array $extra Attributes to merge over default_attrs.
	 * @return string
	 */
	private function render( $extra ) {
		$post_id = $this->create_episode_post();
		$result  = Podcast_Episode_Block::render_block(
			array_merge( $this->default_attrs, $extra ),
			'',
			$this->block_ctx( $post_id )
		);
		wp_delete_post( $post_id, true );
		return $result;
	}

	public function test_renders_player_ignoring_saved_fallback_content() {
		$post_id = $this->create_episode_post();
		$result  = Podcast_Episode_Block::render_block(
			$this->default_attrs,
			'<a class="jetpack-podcast-episode__direct-link" href="x">x</a>',
			$this->block_ctx( $post_id )
		);
		wp_delete_post( $post_id, true );

		$this->assertStringContainsString( 'jetpack-podcast-episode__player', $result );
		$this->assertStringNotContainsString( '__direct-link', $result );
	}

	public function test_empty_media_url_returns_empty_string() {
		$this->assertSame( '', Podcast_Episode_Block::render_block( array( 'mediaUrl' => '' ), 'fallback' ) );
	}

	public function test_invalid_media_url_returns_empty_string() {
		$this->assertSame( '', $this->render( array( 'mediaUrl' => 'not-a-valid-url' ) ) );
	}

	public function test_no_post_context_returns_empty_string() {
		$original        = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = null;
		$result          = Podcast_Episode_Block::render_block( $this->default_attrs, 'fallback' );
		$GLOBALS['post'] = $original;

		$this->assertSame( '', $result );
	}

	public function test_episode_cover_art_takes_precedence_over_show_cover() {
		update_option( 'podcasting_image', 'https://example.com/show-cover.jpg' );

		$result = $this->render(
			array(
				'coverArt' => array(
					'id'  => 42,
					'url' => 'https://example.com/episode-cover.jpg',
				),
			)
		);

		$this->assertStringContainsString( 'https://example.com/episode-cover.jpg', $result );
		$this->assertStringNotContainsString( 'https://example.com/show-cover.jpg', $result );
	}

	public function test_show_cover_used_when_no_episode_cover_art() {
		update_option( 'podcasting_image', 'https://example.com/show-cover.jpg' );
		$this->assertStringContainsString( 'https://example.com/show-cover.jpg', $this->render( array() ) );
	}

	public function test_malformed_cover_art_attribute_falls_back_to_show_cover() {
		update_option( 'podcasting_image', 'https://example.com/show-cover.jpg' );
		$this->assertStringContainsString(
			'https://example.com/show-cover.jpg',
			$this->render( array( 'coverArt' => 'malformed-string-value' ) )
		);
	}

	private function create_cover_attachment( string $slug, string $directory = '2026/06/' ): int {
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => $slug,
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			),
			$directory . $slug . '.jpg'
		);
		$this->assertGreaterThan( 0, $attachment_id );

		$updated = wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'  => 3000,
				'height' => 3000,
				'file'   => $directory . $slug . '.jpg',
				'sizes'  => array(
					'medium'       => array(
						'file'      => $slug . '-300x300.jpg',
						'width'     => 300,
						'height'    => 300,
						'mime-type' => 'image/jpeg',
					),
					'medium_large' => array(
						'file'      => $slug . '-768x768.jpg',
						'width'     => 768,
						'height'    => 768,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);
		$this->assertNotFalse( $updated );

		return $attachment_id;
	}

	/**
	 * @param string $source Which cover art source should win.
	 * @dataProvider provide_cover_art_attachment_sources
	 */
	#[DataProvider( 'provide_cover_art_attachment_sources' )]
	public function test_renders_sized_poster_with_responsive_attributes_for_local_attachments( string $source ) {
		update_option( 'home', 'https://127.0.0.1' );

		$post_id        = $this->create_episode_post();
		$attachment_ids = array();
		$extra_attrs    = array( 'mediaUrl' => home_url( '/episode.mp3' ) );

		$show_id          = $this->create_cover_attachment( 'show-cover' );
		$attachment_ids[] = $show_id;
		$show_url         = wp_get_attachment_image_url( $show_id, 'full' );
		$this->assertIsString( $show_url );
		update_option( 'podcasting_image', $show_url );
		update_option( 'podcasting_image_id', $show_id );

		if ( 'featured' === $source || 'override' === $source ) {
			$featured_id      = $this->create_cover_attachment( 'featured-cover' );
			$attachment_ids[] = $featured_id;
			$this->assertNotFalse( set_post_thumbnail( $post_id, $featured_id ) );
		}

		if ( 'override' === $source ) {
			$override_id      = $this->create_cover_attachment( 'override-cover' );
			$attachment_ids[] = $override_id;
			$override_url     = wp_get_attachment_image_url( $override_id, 'full' );
			$this->assertIsString( $override_url );
			$extra_attrs['coverArt'] = array(
				'id'  => $override_id,
				'url' => $override_url,
			);
		} elseif ( 'mismatched_override' === $source ) {
			$unrelated_id            = $this->create_cover_attachment( 'unrelated-cover' );
			$attachment_ids[]        = $unrelated_id;
			$extra_attrs['coverArt'] = array(
				'id'  => $unrelated_id,
				'url' => 'https://example.com/wp-content/uploads/2026/06/imported-cover.jpg',
			);
		} elseif ( 'video' === $source ) {
			$extra_attrs['mediaUrl']  = home_url( '/episode.mp4' );
			$extra_attrs['mediaType'] = 'video';
		} elseif ( 'external' === $source ) {
			$extra_attrs['coverArt'] = array(
				'id'  => 0,
				'url' => 'https://example.com/external-cover.jpg',
			);
		}

		$result = Podcast_Episode_Block::render_block(
			array_merge( $this->default_attrs, $extra_attrs ),
			'',
			$this->block_ctx( $post_id )
		);

		wp_delete_post( $post_id, true );
		foreach ( $attachment_ids as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}

		$this->assertSame(
			1,
			preg_match( '#<figure class="jetpack-podcast-episode__poster">\s*(.*?)\s*</figure>#s', $result, $matches )
		);
		$poster = $matches[1];

		if ( 'external' === $source || 'mismatched_override' === $source ) {
			$expected_url = 'external' === $source
				? 'https://example.com/external-cover.jpg'
				: 'https://example.com/wp-content/uploads/2026/06/imported-cover.jpg';
			$this->assertStringContainsString( 'src="' . $expected_url . '"', $poster );
			$this->assertStringNotContainsString( 'srcset=', $poster );
			$this->assertStringNotContainsString( 'show-cover', $poster );
			$this->assertStringNotContainsString( 'unrelated-cover', $poster );
			return;
		}

		$expected_slug = array(
			'show'     => 'show-cover',
			'video'    => 'show-cover',
			'featured' => 'featured-cover',
			'override' => 'override-cover',
		)[ $source ];

		$image = new \WP_HTML_Tag_Processor( $poster );
		$this->assertTrue( $image->next_tag( 'IMG' ) );
		$this->assertStringEndsWith( '/' . $expected_slug . '-768x768.jpg', $image->get_attribute( 'src' ) );
		$this->assertStringContainsString( 'srcset="', $poster );
		$this->assertStringContainsString( 'sizes="', $poster );
		$this->assertStringContainsString( '(max-width: 600px) 100vw, 160px', $poster );
		$this->assertStringContainsString( 'width="768"', $poster );
		$this->assertStringContainsString( 'height="768"', $poster );
		$this->assertStringContainsString( 'alt=""', $poster );
		$this->assertStringContainsString( 'itemprop="image"', $poster );
		$this->assertStringContainsString( 'loading="lazy"', $poster );

		if ( 'video' === $source ) {
			$this->assertSame( 1, preg_match( '/<video\b[^>]*\bposter="([^"]+)"/', $result, $video_matches ) );
			$this->assertStringContainsString( 'show-cover-768x768.jpg', $video_matches[1] );
			$this->assertStringNotContainsString( 'show-cover.jpg', $video_matches[1] );
		}

		if ( 'show' !== $source && 'video' !== $source ) {
			$this->assertStringNotContainsString( 'show-cover', $poster );
		}
		if ( 'override' === $source ) {
			$this->assertStringNotContainsString( 'featured-cover', $poster );
		}
	}

	public static function provide_cover_art_attachment_sources(): array {
		return array(
			'show cover attachment'             => array( 'show' ),
			'featured image attachment'         => array( 'featured' ),
			'episode coverArt override'         => array( 'override' ),
			'video episode local cover'         => array( 'video' ),
			'mismatched override attachment ID' => array( 'mismatched_override' ),
			'external URL fallback'             => array( 'external' ),
		);
	}

	/**
	 * @param string $cover_url        Saved cover URL.
	 * @param bool   $uses_attachment Whether the saved URL belongs to the attachment.
	 * @param string $directory       Attachment's upload-relative directory.
	 * @param bool   $mapped_domain   Whether the WordPress.com front-end URL rewrite is active.
	 * @dataProvider provide_cover_art_locations
	 */
	#[DataProvider( 'provide_cover_art_locations' )]
	public function test_only_sizes_cover_urls_that_belong_to_the_attachment( string $cover_url, bool $uses_attachment, string $directory = '2026/06/', bool $mapped_domain = false ) {
		update_option( 'home', 'https://127.0.0.1' );

		$attachment_id                               = $this->create_cover_attachment( 'episode-cover-scaled', $directory );
		$image_meta                                  = wp_get_attachment_metadata( $attachment_id );
		$image_meta['file']                          = $directory . 'episode-猫-cover-scaled.jpg';
		$image_meta['original_image']                = 'episode-猫-cover.jpg';
		$image_meta['sizes']['medium']['file']       = 'episode-猫-cover-scaled-300x300.jpg';
		$image_meta['sizes']['medium_large']['file'] = 'episode-猫-cover-scaled-768x768.jpg';
		wp_update_attachment_metadata( $attachment_id, $image_meta );

		$attachment_url = static function ( $url, $id ) use ( $attachment_id, $directory ) {
			return $id === $attachment_id ? 'https://127.0.0.1/site-a/' . $directory . 'episode-猫-cover-scaled.jpg' : $url;
		};
		$cdn_downsize   = static function ( $image, $id, $size ) use ( $attachment_id ) {
			if ( $id === $attachment_id && 'full' === $size ) {
				return array( 'https://cdn.example.org/site-a/2026/06/episode-%E7%8C%AB-cover-scaled.jpg?ssl=1', 3000, 3000, false );
			}
			return $image;
		};
		$original_url   = static function ( $url, $id ) use ( $attachment_id ) {
			return $id === $attachment_id ? 'https://originals.example.org/site-a/2026/06/episode-猫-cover.jpg' : $url;
		};
		add_filter( 'wp_get_attachment_url', $attachment_url, 10, 2 );
		add_filter( 'image_downsize', $cdn_downsize, 10, 3 );
		add_filter( 'wp_get_original_image_url', $original_url, 10, 2 );
		if ( $mapped_domain ) {
			add_filter( 'wp_get_attachment_url', 'force_same_origin_files', 999999 );
		}
		$result = $this->render(
			array(
				'mediaUrl'  => home_url( '/episode.mp4' ),
				'mediaType' => 'video',
				'coverArt'  => array(
					'id'  => $attachment_id,
					'url' => $cover_url,
				),
			)
		);

		$expected_url = $uses_attachment ? esc_url_raw( 'https://127.0.0.1/site-a/' . $directory . 'episode-猫-cover-scaled-768x768.jpg' ) : $cover_url;
		$tags         = new \WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $tags->next_tag( 'IMG' ) );
		$this->assertSame( $expected_url, esc_url_raw( $tags->get_attribute( 'src' ) ?? '' ) );
		$this->assertSame( $uses_attachment, null !== $tags->get_attribute( 'srcset' ) );
		$this->assertTrue( $tags->next_tag( 'VIDEO' ) );
		$this->assertSame( $expected_url, $tags->get_attribute( 'poster' ) );
	}

	public static function provide_cover_art_locations(): array {
		return array(
			'original upload'                     => array( 'https://127.0.0.1/site-a/2026/06/episode-猫-cover.jpg', true ),
			'filtered original upload'            => array( 'https://originals.example.org/site-a/2026/06/episode-猫-cover.jpg', true ),
			'original-only alias, other filename' => array( 'https://originals.example.org/site-a/2026/06/episode-猫-cover-scaled.jpg', false ),
			'CDN with encoded filename'           => array( 'https://cdn.example.org/site-a/2026/06/episode-%E7%8C%AB-cover-scaled.jpg?ssl=1', true ),
			'attachment intermediate size'        => array( 'https://127.0.0.1/site-a/2026/06/episode-猫-cover-scaled-300x300.jpg', true ),
			'same path, other host'               => array( 'https://old.example.org/site-a/2026/06/episode-猫-cover-scaled.jpg', false ),
			'same path, other port'               => array( 'https://127.0.0.1:8443/site-a/2026/06/episode-猫-cover-scaled.jpg', false ),
			'saved HTTP URL after HTTPS upgrade'  => array( 'http://127.0.0.1/site-a/2026/06/episode-猫-cover-scaled.jpg', true ),
			'same path, default port'             => array( 'https://127.0.0.1:443/site-a/2026/06/episode-猫-cover-scaled.jpg', true ),
			'root-relative attachment'            => array( '/site-a/2026/06/episode-猫-cover-scaled.jpg', true ),
			'scheme-relative attachment'          => array( '//127.0.0.1/site-a/2026/06/episode-猫-cover-scaled.jpg', true ),
			'scheme-relative other host'          => array( '//old.example.org/site-a/2026/06/episode-猫-cover-scaled.jpg', false ),
			'same path, with userinfo'            => array( 'https://user@127.0.0.1/site-a/2026/06/episode-猫-cover-scaled.jpg', false ),
			'CDN, other site directory'           => array( 'https://cdn.example.org/site-b/2026/06/episode-%E7%8C%AB-cover-scaled.jpg?ssl=1', false ),
			'CDN, repeated path separator'        => array( 'https://cdn.example.org/site-a/2026/06//episode-%E7%8C%AB-cover-scaled.jpg', false ),
			'CDN, trailing path separator'        => array( 'https://cdn.example.org/site-a/2026/06/episode-%E7%8C%AB-cover-scaled.jpg/', false ),
			'encoded upload directory'            => array( 'https://127.0.0.1/site-a/2026/cover%20art/episode-猫-cover-scaled.jpg', true, '2026/cover art/' ),
			'WordPress.com editor URL'            => array( 'https://podcast-cover-test.wordpress.com/site-a/2026/06/episode-猫-cover-scaled.jpg', true, '2026/06/', true ),
			'WordPress.com URL from another site' => array( 'https://other-podcast.wordpress.com/site-a/2026/06/episode-猫-cover-scaled.jpg', false, '2026/06/', true ),
			'similar filename in flat uploads'    => array( 'https://127.0.0.1/site-a/other-episode-猫-cover-scaled.jpg', false, '' ),
		);
	}

	/**
	 * @param array $attrs       Attributes merged over the defaults.
	 * @param bool  $show_author Whether the author should render.
	 * @dataProvider provide_author_visibility
	 */
	#[DataProvider( 'provide_author_visibility' )]
	public function test_renders_post_title_author_and_date( array $attrs, bool $show_author ) {
		$user_id = wp_insert_user(
			array(
				'user_login'   => 'episode_author',
				'user_pass'    => 'pass',
				'user_email'   => 'author@example.com',
				'display_name' => 'Jane Host',
			)
		);
		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Episode 7: The Renderer',
				'post_status' => 'publish',
				'post_author' => $user_id,
				'post_date'   => '2026-04-15 10:00:00',
			)
		);

		$result    = Podcast_Episode_Block::render_block( array_merge( $this->default_attrs, $attrs ), '', $this->block_ctx( $post_id ) );
		$permalink = get_permalink( $post_id );

		wp_delete_post( $post_id, true );
		wp_delete_user( $user_id );

		$this->assertStringContainsString( '<a href="' . esc_url( $permalink ) . '">Episode 7: The Renderer</a>', $result );
		$this->assertStringContainsString( 'datetime="2026-04-15', $result );
		$this->assertSame( $show_author, str_contains( $result, 'Jane Host' ) );
		$this->assertSame( $show_author, str_contains( $result, 'itemprop="author" itemscope itemtype="https://schema.org/Person"' ) );
	}

	public static function provide_author_visibility(): array {
		return array(
			'default'          => array( array(), true ),
			'showAuthor false' => array( array( 'showAuthor' => false ), false ),
		);
	}

	public function test_video_media_type_renders_video_element() {
		$result = $this->render(
			array(
				'mediaUrl'  => 'https://example.com/episode.mp4',
				'mediaType' => 'video',
			)
		);

		$this->assertStringContainsString( '<video', $result );
		$this->assertStringContainsString( 'https://example.com/episode.mp4', $result );
		$this->assertStringContainsString( 'Watch the episode</a></video>', $result );
		$this->assertStringNotContainsString( '<audio', $result );
	}

	public function test_audio_media_type_renders_audio_element() {
		$result = $this->render( array() );
		$this->assertStringContainsString( '<audio', $result );
		$this->assertStringContainsString( 'Listen to the episode</a></audio>', $result );
		$this->assertStringNotContainsString( '<video', $result );
	}

	public function test_renders_trailer_bonus_and_explicit_badges() {
		$this->assertStringContainsString( '__badge--trailer', $this->render( array( 'episodeType' => 'trailer' ) ) );
		$this->assertStringContainsString( '__badge--bonus', $this->render( array( 'episodeType' => 'bonus' ) ) );
		$this->assertStringContainsString( '__badge--explicit', $this->render( array( 'explicit' => true ) ) );
	}

	public function test_renders_people_and_skips_nameless_entries() {
		$result = $this->render(
			array(
				'people' => array(
					array(
						'name' => 'Alex',
						'role' => 'host',
						'href' => 'https://example.com/alex',
					),
					array( 'role' => 'guest' ),
					array(
						'name' => 'Sam',
						'role' => 'producer',
					),
				),
			)
		);

		$this->assertStringContainsString( 'Alex', $result );
		$this->assertStringContainsString( 'Sam', $result );
		$this->assertStringContainsString( 'host', $result );
		$this->assertStringContainsString( 'producer', $result );
		$this->assertSame( 2, substr_count( $result, 'jetpack-podcast-episode__person"' ) );
	}

	public function test_renders_transcript_location_and_license_links() {
		$result = $this->render(
			array(
				'transcriptUrl' => 'https://example.com/transcript.vtt',
				'locationName'  => 'Brooklyn, NY',
				'license'       => 'CC-BY-4.0',
				'licenseUrl'    => 'https://creativecommons.org/licenses/by/4.0/',
			)
		);

		$this->assertStringContainsString( 'https://example.com/transcript.vtt', $result );
		$this->assertStringContainsString( 'Brooklyn, NY', $result );
		$this->assertStringContainsString( 'CC-BY-4.0', $result );
		$this->assertStringContainsString( 'https://creativecommons.org/licenses/by/4.0/', $result );
	}

	public function test_renders_soundbites_with_timestamp_and_title() {
		$result = $this->render(
			array(
				'soundbites' => array(
					array(
						'startTime' => 73,
						'title'     => 'Best moment',
					),
					array(
						'startTime' => 3661.5,
						'title'     => 'Hour-long mark',
					),
					array( 'title' => 'No timestamp, skipped' ),
				),
			)
		);

		$this->assertStringContainsString( '<time class="jetpack-podcast-episode__soundbite-time">1:13</time>', $result );
		$this->assertStringContainsString( 'Best moment', $result );
		$this->assertStringContainsString( '<time class="jetpack-podcast-episode__soundbite-time">1:01:01</time>', $result );
		$this->assertStringContainsString( 'Hour-long mark', $result );
		$this->assertStringNotContainsString( 'No timestamp, skipped', $result );
	}

	public function test_renders_alternate_enclosures_with_details() {
		$result = $this->render(
			array(
				'alternateEnclosures' => array(
					array(
						'url'     => 'https://example.com/episode-es.mp3',
						'type'    => 'audio/mpeg',
						'bitrate' => 128000,
						'lang'    => 'es',
						'title'   => 'Spanish dub',
					),
					array(
						'url'  => 'not-a-url',
						'type' => 'audio/mpeg',
					),
				),
			)
		);

		$this->assertStringContainsString( 'https://example.com/episode-es.mp3', $result );
		$this->assertStringContainsString( 'Spanish dub (es, 128 kbps, audio/mpeg)', $result );
		$this->assertStringContainsString( 'hreflang="es"', $result );
		$this->assertStringNotContainsString( 'not-a-url', $result );
	}

	public function test_filter_editor_script_src_rewrites_scheme_for_editor_handle() {
		$result = Podcast_Episode_Block::filter_editor_script_src(
			'http://mapped-domain.test/wp-content/plugins/foo/editor.js',
			Podcast_Episode_Block::EDITOR_HANDLE
		);

		$admin_scheme = wp_parse_url( admin_url(), PHP_URL_SCHEME );
		$this->assertSame(
			$admin_scheme . '://mapped-domain.test/wp-content/plugins/foo/editor.js',
			$result
		);
	}

	public function test_filter_editor_script_src_leaves_other_handles_unchanged() {
		$src = 'http://example.com/some-other-script.js';
		$this->assertSame( $src, Podcast_Episode_Block::filter_editor_script_src( $src, 'some-other-handle' ) );
	}

	/**
	 * Minimal email rendering context exposing the layout-width method
	 * render_email() probes via method_exists().
	 */
	private function email_context() {
		return new class() {
			public function get_layout_width_without_padding() {
				return '600px';
			}
		};
	}

	/**
	 * Render the email card for a freshly created episode post. Sets the global
	 * post because render_email() resolves the episode via get_post().
	 *
	 * @param array  $attrs Attributes to merge over default_attrs.
	 * @param string $title Episode post title.
	 * @return string
	 */
	private function render_email( array $attrs, $title = 'Test Episode' ) {
		$post_id         = $this->create_episode_post( $title );
		$GLOBALS['post'] = get_post( $post_id );

		$result = Podcast_Episode_Block::render_email(
			'',
			array( 'attrs' => array_merge( $this->default_attrs, $attrs ) ),
			$this->email_context()
		);

		$GLOBALS['post'] = null;
		wp_delete_post( $post_id, true );
		return $result;
	}

	public function test_render_email_builds_card_with_episode_details() {
		$result = $this->render_email(
			array(
				'seasonNumber'  => 1,
				'episodeNumber' => 9,
			),
			'Episode 9: Email Edition'
		);

		$this->assertStringContainsString( 'Episode 9: Email Edition', $result );
		$this->assertStringContainsString( 'Season 1', $result );
		$this->assertStringContainsString( 'Listen to the episode', $result );
		// Body content sits inside a (mocked) nested table, not loose in the cell.
		$this->assertStringContainsString( '<table', $result );
	}

	public function test_render_email_uses_watch_label_for_video() {
		$result = $this->render_email(
			array(
				'mediaUrl'  => 'https://example.com/episode.mp4',
				'mediaType' => 'video',
			)
		);

		$this->assertStringContainsString( 'Watch the episode', $result );
		$this->assertStringNotContainsString( 'Listen to the episode', $result );
	}

	public function test_render_email_returns_empty_for_invalid_media_url() {
		$this->assertSame( '', $this->render_email( array( 'mediaUrl' => 'not-a-url' ) ) );
	}
}
