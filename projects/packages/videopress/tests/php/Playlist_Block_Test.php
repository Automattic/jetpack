<?php
/**
 * Tests for the Video Playlist block registration and render callback.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack;

use Automattic\Jetpack\VideoPress\Initializer as VideoPress_Initializer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use WorDBless\BaseTestCase;

/**
 * Test suite for Initializer::register_videopress_playlist_block and
 * Initializer::render_videopress_playlist_block.
 *
 * Runs in separate processes because rendering loads Jwt_Token_Bridge, which
 * other suites (Uploader_Test) replace with a Mockery alias mock that requires
 * the real class to not be loaded yet.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Playlist_Block_Test extends BaseTestCase {

	/**
	 * Directory holding the block.json fixture written for registration tests.
	 *
	 * @var string|null
	 */
	private $fixture_dir = null;

	/**
	 * Give render calls a block context, as do_blocks() would.
	 */
	protected function set_up() {
		\WP_Block_Supports::$block_to_render = array(
			'blockName' => 'videopress/playlist',
			'attrs'     => array(),
		);
	}

	/**
	 * Clean up any block registration and fixture the test created.
	 */
	protected function tear_down() {
		\WP_Block_Supports::$block_to_render = null;
		delete_option( 'videopress_player_preload_disabled' );

		$registry = \WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'videopress/playlist' ) ) {
			unregister_block_type( 'videopress/playlist' );
		}

		if ( $this->fixture_dir && file_exists( $this->fixture_dir . '/block.json' ) ) {
			wp_delete_file( $this->fixture_dir . '/block.json' );
			rmdir( $this->fixture_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			$this->fixture_dir = null;
		}
	}

	/**
	 * Build block attributes with the given overrides applied.
	 *
	 * @param array $overrides Attribute overrides.
	 *
	 * @return array Attributes.
	 */
	private function attributes( $overrides = array() ) {
		return array_merge(
			array(
				'videos' => array(
					array(
						'guid'       => 'abcDEF12',
						'durationMs' => 724000,
						'height'     => 1080,
					),
					array(
						'guid'       => 'ghiJKL34',
						'durationMs' => 401000,
						'height'     => 2160,
					),
				),
			),
			$overrides
		);
	}

	/**
	 * Rendering without playable entries returns an empty string.
	 */
	public function test_render_returns_empty_without_videos() {
		$this->assertSame( '', VideoPress_Initializer::render_videopress_playlist_block( array() ) );
		$this->assertSame(
			'',
			VideoPress_Initializer::render_videopress_playlist_block( array( 'videos' => array() ) )
		);
		$this->assertSame(
			'',
			VideoPress_Initializer::render_videopress_playlist_block( array( 'videos' => 'nope' ) )
		);
	}

	/**
	 * A playlist the URL picks is not recorded as embedded in the post it renders on.
	 *
	 * @dataProvider provider_recorded_sources
	 *
	 * @param string $source   The block's `source` attribute.
	 * @param bool   $recorded Whether the rendered GUIDs join the post's cached list.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provider_recorded_sources' )]
	public function test_render_records_guids_unless_the_url_picked_the_playlist( $source, $recorded ) {
		$post_id                                = wp_insert_post(
			array(
				'post_title'  => 'Page',
				'post_status' => 'publish',
			)
		);
		$GLOBALS['post']                        = get_post( $post_id );
		$GLOBALS['wp_query']->is_singular       = true;
		$GLOBALS['wp_query']->queried_object    = $GLOBALS['post'];
		$GLOBALS['wp_query']->queried_object_id = $post_id;

		VideoPress_Initializer::render_videopress_playlist_block( $this->attributes( array( 'source' => $source ) ) );

		$this->assertSame( $recorded, in_array( 'abcDEF12', (array) get_transient( 'videopress_guids_v2_' . $post_id ), true ) );
	}

	/**
	 * Playlist sources and whether their rendered GUIDs are recorded.
	 *
	 * @return array
	 */
	public static function provider_recorded_sources() {
		return array(
			'own'     => array( 'own', true ),
			'queried' => array( 'queried', false ),
		);
	}

	/**
	 * Entries without a valid 8-character alphanumeric GUID are dropped.
	 */
	public function test_render_drops_invalid_guids() {
		$attributes = array(
			'videos' => array(
				array( 'guid' => 'has spaces' ),
				array( 'guid' => '"><script>' ),
				array( 'guid' => 'short' ),
				array( 'title' => 'No GUID at all' ),
			),
		);

		$this->assertSame( '', VideoPress_Initializer::render_videopress_playlist_block( $attributes ) );

		$attributes['videos'][] = array( 'guid' => 'abcDEF12' );
		$markup                 = VideoPress_Initializer::render_videopress_playlist_block( $attributes );

		$this->assertStringContainsString( 'data-guid="abcDEF12"', $markup );
		$this->assertSame( 1, substr_count( $markup, 'data-guid=' ) );
		$this->assertStringContainsString( '1 video<', $markup );
	}

	/**
	 * The happy path renders the player, the entry list and the metadata.
	 */
	public function test_render_outputs_player_and_entries() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );

		// Player: first entry loaded without autoplay.
		$this->assertStringContainsString( 'videopress.com/embed/abcDEF12', $markup );
		$this->assertStringContainsString( 'autoPlay=0', $markup );

		// Entries carry the data the view script needs.
		$this->assertStringContainsString( 'data-guid="abcDEF12"', $markup );
		$this->assertStringContainsString( 'data-guid="ghiJKL34"', $markup );
		$this->assertStringContainsString( 'autoPlay=1', $markup );
		$this->assertStringContainsString( 'data-position="2 of 2"', $markup );

		// First entry is marked current.
		$this->assertStringContainsString( 'videopress-playlist__select is-current', $markup );
		$this->assertStringContainsString( 'aria-current="true"', $markup );
		$this->assertStringNotContainsString( 'hide-player', $markup );
		$this->assertStringContainsString( '>Up next<', $markup );

		// The count · runtime meta line lives in the list header, next to "Up next".
		$this->assertStringContainsString(
			'<span class="videopress-playlist__list-meta"><span class="videopress-playlist__count">2 videos</span><span class="videopress-playlist__runtime">19 min</span></span>',
			$markup
		);
		$this->assertStringNotContainsString( 'videopress-playlist__header', $markup );
		$this->assertStringContainsString( '1080p', $markup );
		$this->assertStringContainsString( '4K', $markup );
		$this->assertStringContainsString( '12:04', $markup );

		// Titles are positional fallbacks; the view script hydrates live data.
		$this->assertStringContainsString( 'data-title="Video 1"', $markup );
		$this->assertStringContainsString( '>Video 2<', $markup );
		$this->assertStringNotContainsString( '<img', $markup );

		// Every thumb carries the hidden lock placeholder the view script shows
		// when a private video's thumbnail can't be authorized for the viewer.
		$this->assertSame( 2, substr_count( $markup, 'videopress-playlist__entry-lock"' ) );
		$this->assertStringContainsString(
			'<span class="videopress-playlist__entry-lock-label">Private video</span>',
			$markup
		);
	}

	/**
	 * Display metadata is live-only: stored title/poster values (including
	 * hostile ones) never reach the markup.
	 */
	public function test_render_ignores_stored_display_metadata() {
		$attributes = array(
			'videos' => array(
				array(
					'guid'   => 'abcDEF12',
					'title'  => '<script>alert(1)</script>',
					// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
					'poster' => '"><script src="https://evil.example/x.js"></script>',
				),
			),
		);

		$markup = VideoPress_Initializer::render_videopress_playlist_block( $attributes );

		$this->assertStringNotContainsString( '<script', $markup );
		$this->assertStringNotContainsString( 'alert(1)', $markup );
		$this->assertStringNotContainsString( 'evil.example', $markup );
		$this->assertStringNotContainsString( '<img', $markup );
		$this->assertStringContainsString( '>Video 1<', $markup );
	}

	/**
	 * The title heading inner block renders above the playlist body.
	 */
	public function test_render_title_heading() {
		$heading = '<h2 class="wp-block-heading">Summer trip</h2>';
		$markup  = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'playlistTitle' => 'Summer trip' ) ),
			"\n" . $heading . "\n"
		);

		$this->assertStringContainsString(
			'><div class="videopress-playlist__heading">' . $heading . '</div><div class="videopress-playlist__body">',
			$markup
		);
	}

	/**
	 * No heading renders when the toggle is off, the title is empty, or no
	 * heading was saved with the post.
	 */
	public function test_render_title_heading_omitted() {
		$heading = '<h2 class="wp-block-heading">Summer trip</h2>';

		$toggled_off = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'playlistTitle'     => 'Summer trip',
					'showPlaylistTitle' => false,
				)
			),
			$heading
		);
		$empty_title = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'playlistTitle' => ' ' ) ),
			'<h2 class="wp-block-heading"></h2>'
		);
		$not_saved   = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'playlistTitle' => 'Summer trip' ) )
		);

		foreach ( array( $toggled_off, $empty_title, $not_saved ) as $markup ) {
			$this->assertStringNotContainsString( 'videopress-playlist__heading', $markup );
			$this->assertStringNotContainsString( '<h2', $markup );
		}
	}

	/**
	 * Layout and dark-surface options map to wrapper classes.
	 */
	public function test_render_layout_and_dark_classes() {
		$default = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );
		$this->assertStringContainsString( 'is-layout-side-rail', $default );
		$this->assertStringNotContainsString( 'is-dark', $default );

		$grid_dark = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'layout'     => 'grid',
					'darkPlayer' => true,
				)
			)
		);
		$this->assertStringContainsString( 'is-layout-grid', $grid_dark );
		$this->assertStringContainsString( 'is-dark', $grid_dark );

		$bogus = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'layout' => 'sideways' ) )
		);
		$this->assertStringContainsString( 'is-layout-side-rail', $bogus );
	}

	/**
	 * Display toggles map to hide-* classes and the position-number markup.
	 */
	public function test_render_display_toggles() {
		$defaults = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );
		$this->assertStringNotContainsString( 'hide-thumbnails', $defaults );
		$this->assertStringNotContainsString( 'videopress-playlist__entry-number', $defaults );

		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'showThumbnail'      => false,
					'showTitle'          => false,
					'showResolution'     => false,
					'showDuration'       => false,
					'showTotalRuntime'   => false,
					'showPositionNumber' => true,
				)
			)
		);

		$this->assertStringContainsString( 'hide-thumbnails', $markup );
		$this->assertStringContainsString( 'hide-titles', $markup );
		$this->assertStringContainsString( 'hide-resolutions', $markup );
		$this->assertStringContainsString( 'hide-durations', $markup );
		$this->assertStringContainsString( 'hide-runtime', $markup );
		$this->assertStringContainsString( '<span class="videopress-playlist__entry-number">01</span>', $markup );
	}

	/**
	 * Without the player the entries link to their VideoPress pages in a new tab.
	 */
	public function test_render_without_player_links_entries_to_videopress() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'showPlayer' => false ) )
		);

		$this->assertStringContainsString( 'hide-player', $markup );
		$this->assertStringNotContainsString( 'videopress-playlist__stage', $markup );
		$this->assertStringNotContainsString( 'videopress-playlist__iframe', $markup );
		$this->assertStringNotContainsString( 'videopress.com/embed/', $markup );
		$this->assertStringNotContainsString( 'data-embed-url', $markup );

		$this->assertStringContainsString(
			'<a class="videopress-playlist__select" href="https://videopress.com/v/abcDEF12" target="_blank" rel="noopener noreferrer" data-guid="abcDEF12"',
			$markup
		);
		$this->assertStringContainsString( 'href="https://videopress.com/v/ghiJKL34"', $markup );
		$this->assertStringNotContainsString( '<button', $markup );
		$this->assertSame( 2, substr_count( $markup, '</a></li>' ) );

		// Nothing is playing: no current entry, no progress counter, and the rail
		// header no longer announces what is "up next".
		$this->assertStringNotContainsString( 'is-current', $markup );
		$this->assertStringNotContainsString( 'aria-current', $markup );
		$this->assertStringNotContainsString( 'videopress-playlist__list-progress', $markup );
		$this->assertStringContainsString( '>Playlist<', $markup );
		$this->assertStringNotContainsString( '>Up next<', $markup );

		// The list header keeps the count · runtime line, and the grid layout its runtime row.
		$this->assertStringContainsString( '<span class="videopress-playlist__count">2 videos</span>', $markup );
		$this->assertStringContainsString(
			'<div class="videopress-playlist__now"><span class="videopress-playlist__now-runtime">2 videos · 19 min</span></div>',
			$markup
		);
	}

	/**
	 * Entries mapped to a page on this site open in the same tab, keep the
	 * playlist context and mark the video being viewed; videopress.com keeps a new tab.
	 */
	public function test_render_without_player_keeps_site_links_in_the_tab() {
		add_filter(
			'videopress_playlist_entry_url',
			function ( $url, $guid ) {
				return 'abcDEF12' === $guid ? home_url( '/videopress/?v=' . $guid ) : $url;
			},
			10,
			2
		);
		add_filter( 'videopress_channel_enabled', '__return_true' );
		set_query_var( \Automattic\Jetpack\VideoPress\Channel::QUERY_VAR, 1 );
		$GLOBALS['post'] = get_post( $this->video_attachment( 'abcDEF12' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'showPlayer'        => false,
					'videopressListKey' => 'mc',
				)
			)
		);

		$this->assertStringContainsString(
			'<a class="videopress-playlist__select is-current" href="' . esc_url( home_url( '/videopress/?v=abcDEF12&list=mc' ) ) . '" aria-current="true" data-guid="abcDEF12"',
			$markup
		);
		$this->assertStringContainsString( '<li class="videopress-playlist__entry is-current">', $markup );
		$this->assertStringContainsString(
			'<a class="videopress-playlist__select" href="https://videopress.com/v/ghiJKL34" target="_blank" rel="noopener noreferrer" data-guid="ghiJKL34"',
			$markup
		);
		$this->assertSame( 1, substr_count( $markup, 'target="_blank"' ) );
	}

	/**
	 * Entries carrying views and an upload time get the meta line; stored entries do not.
	 */
	public function test_render_entry_stats() {
		$videos                   = $this->attributes()['videos'];
		$videos[0]['views']       = 12345;
		$videos[0]['publishedAt'] = time() - 3 * DAY_IN_SECONDS;

		$markup = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes( array( 'videos' => $videos ) ) );

		$this->assertStringContainsString( '<span class="videopress-playlist__entry-stats">12K views · 3 days ago</span>', $markup );
		$this->assertSame( 1, substr_count( $markup, 'videopress-playlist__entry-stats' ) );
	}

	/**
	 * A VideoPress attachment whose GUID lookup is pre-cached.
	 *
	 * @param string $guid VideoPress GUID.
	 * @return int Attachment ID.
	 */
	private function video_attachment( $guid ) {
		$id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'video/videopress',
				'post_title'     => 'Video ' . $guid,
			)
		);
		update_post_meta( $id, 'videopress_guid', $guid );
		return $id;
	}

	/**
	 * A hidden player set to show on click renders click-to-play entries and an
	 * empty, hidden stage for the view script to reveal.
	 */
	public function test_render_hidden_player_revealed_on_click() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'showPlayer'       => false,
					'entryClickAction' => 'show-player',
				)
			)
		);

		$this->assertStringContainsString( 'hide-player', $markup );
		$this->assertStringContainsString( '<div class="videopress-playlist__stage" hidden>', $markup );
		$this->assertStringContainsString(
			'<iframe class="videopress-playlist__iframe" title="Video 1" allowfullscreen',
			$markup
		);

		// Entries play in the block's player, but none is playing yet.
		$this->assertSame( 2, substr_count( $markup, 'data-embed-url="https://videopress.com/embed/' ) );
		$this->assertStringNotContainsString( 'href=', $markup );
		$this->assertStringNotContainsString( 'is-current', $markup );
		$this->assertStringNotContainsString( 'aria-current', $markup );

		// The progress counter is there for once the player shows; CSS hides it until then.
		$this->assertStringContainsString( 'videopress-playlist__list-progress', $markup );
		$this->assertStringContainsString( '>Playlist<', $markup );
	}

	/**
	 * An unknown click action falls back to opening entries in a new tab.
	 */
	public function test_render_hidden_player_ignores_unknown_click_action() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'showPlayer'       => false,
					'entryClickAction' => 'popup',
				)
			)
		);

		$this->assertStringNotContainsString( 'videopress-playlist__stage', $markup );
		$this->assertSame( 2, substr_count( $markup, 'target="_blank"' ) );
	}

	/**
	 * Title font presets render as CSS custom properties; anything that isn't
	 * a plain preset slug is dropped.
	 */
	public function test_render_title_font_presets() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'entryTitleFontFamily' => 'grotesk' ) )
		);

		// No trailing semicolon: get_block_wrapper_attributes() re-serialises the
		// declarations, and WP 7.0 drops the separator after the last one.
		$this->assertStringContainsString(
			'--vpp-entry-title-font:var(--wp--preset--font-family--grotesk)',
			$markup
		);

		// No selection, no style attribute payload.
		$default_markup = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );
		$this->assertStringNotContainsString( '--vpp-entry-title-font', $default_markup );

		// Hostile "slugs" never reach the style attribute.
		$hostile_markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes( array( 'entryTitleFontFamily' => 'x);}body{display:none' ) )
		);
		$this->assertStringNotContainsString( '--vpp-entry-title-font', $hostile_markup );
		$this->assertStringNotContainsString( 'display:none', $hostile_markup );
	}

	/**
	 * The playback flags are exposed to the view script and embed URLs.
	 */
	public function test_render_playback_options() {
		$defaults = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );
		$this->assertStringContainsString( 'data-autoplay-next="0"', $defaults );
		$this->assertStringContainsString( 'data-loop="0"', $defaults );
		$this->assertStringNotContainsString( 'muted=1', $defaults );

		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'autoplayNext'  => true,
					'loopPlaylist'  => true,
					'muteByDefault' => true,
				)
			)
		);
		$this->assertStringContainsString( 'data-autoplay-next="1"', $markup );
		$this->assertStringContainsString( 'data-loop="1"', $markup );

		// Muted playback rides on every embed URL: the player and the entries.
		$this->assertSame( 3, substr_count( $markup, 'muted=1' ) );

		// Looping implies auto-advancing even with autoplay-next toggled off.
		$loop_only = VideoPress_Initializer::render_videopress_playlist_block(
			$this->attributes(
				array(
					'autoplayNext' => false,
					'loopPlaylist' => true,
				)
			)
		);
		$this->assertStringContainsString( 'data-autoplay-next="1"', $loop_only );
		$this->assertStringContainsString( 'data-loop="1"', $loop_only );
	}

	/**
	 * The site-wide preload opt-out rides on every embed URL: the player and the entries.
	 */
	public function test_render_honors_site_preload_opt_out() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );
		$this->assertSame( 3, substr_count( $markup, 'preloadContent=metadata' ) );
		$this->assertStringNotContainsString( 'preloadContent=none', $markup );

		update_option( 'videopress_player_preload_disabled', true );

		$markup = VideoPress_Initializer::render_videopress_playlist_block( $this->attributes() );
		$this->assertSame( 3, substr_count( $markup, 'preloadContent=none' ) );
		$this->assertStringNotContainsString( 'preloadContent=metadata', $markup );
	}

	/**
	 * Registration reads the metadata file and registers the block once.
	 */
	public function test_register_videopress_playlist_block() {
		// register_block_type() only accepts metadata files named block.json.
		$this->fixture_dir = get_temp_dir() . 'playlist-block-' . wp_generate_password( 8, false );
		mkdir( $this->fixture_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->fixture_dir . '/block.json',
			wp_json_encode(
				array(
					'apiVersion' => 3,
					'name'       => 'videopress/playlist',
					'title'      => 'Video Playlist',
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);

		VideoPress_Initializer::register_videopress_playlist_block( $this->fixture_dir . '/block.json' );

		$registry = \WP_Block_Type_Registry::get_instance();
		$this->assertTrue( $registry->is_registered( 'videopress/playlist' ) );

		$block_type = $registry->get_registered( 'videopress/playlist' );
		$this->assertSame(
			array( VideoPress_Initializer::class, 'render_videopress_playlist_block' ),
			$block_type->render_callback
		);
		$this->assertSame(
			array( VideoPress\Playlist_Block_Email_Renderer::class, 'render' ),
			$block_type->render_email_callback
		);

		// A second call must not fatal on the already-registered block.
		VideoPress_Initializer::register_videopress_playlist_block( $this->fixture_dir . '/block.json' );
		$this->assertTrue( $registry->is_registered( 'videopress/playlist' ) );
	}

	/**
	 * Registration bails quietly when the metadata file is missing.
	 */
	public function test_register_without_metadata_file_is_a_noop() {
		VideoPress_Initializer::register_videopress_playlist_block( '/nonexistent/block.json' );

		$this->assertFalse(
			\WP_Block_Type_Registry::get_instance()->is_registered( 'videopress/playlist' )
		);
	}

	/**
	 * Hour-long playlists format both timecodes and the long runtime with hours.
	 */
	public function test_render_formats_hour_long_durations() {
		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			array(
				'videos' => array(
					array(
						'guid'       => 'abcDEF12',
						'durationMs' => 4384000, // 1:13:04.
					),
				),
			)
		);

		$this->assertStringContainsString( '1:13:04', $markup );
		$this->assertStringContainsString( '1 hr 13 min', $markup );

		$markup = VideoPress_Initializer::render_videopress_playlist_block(
			array(
				'videos' => array(
					array(
						'guid'       => 'abcDEF12',
						'durationMs' => 7200000, // 2:00:00.
					),
				),
			)
		);

		$this->assertStringContainsString( '2:00:00', $markup );
		$this->assertStringContainsString( '2 hr', $markup );
	}

	/**
	 * Without an argument, registration reads the package build output.
	 */
	public function test_register_defaults_to_build_metadata() {
		VideoPress_Initializer::register_videopress_playlist_block();

		$initializer_dir = dirname( ( new \ReflectionClass( VideoPress_Initializer::class ) )->getFileName() );
		$build_metadata  = $initializer_dir . '/../build/block-editor/blocks/playlist/block.json';

		// Registered exactly when the package build output exists.
		$this->assertSame(
			file_exists( $build_metadata ),
			\WP_Block_Type_Registry::get_instance()->is_registered( 'videopress/playlist' )
		);
	}

	/**
	 * Metadata without a block name is not registered.
	 */
	public function test_register_skips_metadata_without_name() {
		$this->fixture_dir = get_temp_dir() . 'playlist-block-' . wp_generate_password( 8, false );
		mkdir( $this->fixture_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->fixture_dir . '/block.json',
			'{}'
		);

		VideoPress_Initializer::register_videopress_playlist_block( $this->fixture_dir . '/block.json' );

		$this->assertFalse(
			\WP_Block_Type_Registry::get_instance()->is_registered( 'videopress/playlist' )
		);
	}

	/**
	 * With the Jetpack plugin active but the VideoPress module off (and no
	 * standalone plugin), the block is not registered at all.
	 *
	 * Runs in this test's separate process, so the fake Jetpack class doesn't leak.
	 */
	public function test_register_skips_when_videopress_module_is_inactive() {
		// An anonymous class stands in for the plugin: class_alias() (and Phan)
		// require a user-defined class, and internal ones only work on PHP 8.3+.
		class_alias( get_class( new class() {} ), 'Jetpack' );

		$this->fixture_dir = get_temp_dir() . 'playlist-block-' . wp_generate_password( 8, false );
		mkdir( $this->fixture_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->fixture_dir . '/block.json',
			wp_json_encode(
				array(
					'apiVersion' => 3,
					'name'       => 'videopress/playlist',
					'title'      => 'Video Playlist',
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);

		VideoPress_Initializer::register_videopress_playlist_block( $this->fixture_dir . '/block.json' );

		$this->assertFalse(
			\WP_Block_Type_Registry::get_instance()->is_registered( 'videopress/playlist' )
		);
	}
}
