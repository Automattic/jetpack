<?php
/**
 * Tests for the VideoPress transcript index.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack;

use Automattic\Jetpack\VideoPress\Caption_Tracks;
use Automattic\Jetpack\VideoPress\Channel;
use Automattic\Jetpack\VideoPress\Channel_Data;
use Automattic\Jetpack\VideoPress\Transcript_Index;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Error;

/**
 * Test suite for Transcript_Index.
 */
class Transcript_Index_Test extends BaseTestCase {

	/**
	 * VTT bodies served for track URLs, or WP_Error to fail.
	 *
	 * @var array<string, string|WP_Error>
	 */
	private $served = array();

	/**
	 * Caption track posts the faked track query answers with.
	 *
	 * @var int[]
	 */
	private $tracks = array();

	/**
	 * Enable the index for English with no remote tracks by default.
	 */
	protected function set_up() {
		// Transcript access asks the player's access check, which needs the GUID helpers.
		require_once __DIR__ . '/../../src/utility-functions.php';
		Caption_Tracks::register_post_type();
		kses_remove_filters();
		// WorDBless has no SQL, so the caption track query is answered from the posts made here.
		add_filter(
			'posts_pre_query',
			function ( $posts, $query ) {
				if ( Caption_Tracks::POST_TYPE !== $query->get( 'post_type' ) ) {
					return $posts;
				}
				return array_values(
					array_filter(
						array_map( 'get_post', $this->tracks ),
						function ( $post ) use ( $query ) {
							return 'publish' === $post->post_status && get_post_meta( $post->ID, Caption_Tracks::META_GUID, true ) === $query->get( 'meta_value' );
						}
					)
				);
			},
			10,
			2
		);
		add_filter( 'videopress_transcript_index_enabled', '__return_true' );
		add_filter(
			'videopress_transcript_languages',
			function () {
				return array( 'en' );
			}
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( ! isset( $this->served[ $url ] ) ) {
					return $pre;
				}
				return is_wp_error( $this->served[ $url ] ) ? $this->served[ $url ] : array(
					'response' => array( 'code' => 200 ),
					'body'     => $this->served[ $url ],
				);
			},
			10,
			3
		);
	}

	/**
	 * Remove the filters.
	 */
	protected function tear_down() {
		remove_all_filters( 'videopress_transcript_index_enabled' );
		remove_all_filters( 'videopress_transcript_languages' );
		remove_all_filters( 'videopress_transcript_video_details' );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'posts_pre_query' );
		remove_all_filters( 'videopress_channel_videos' );
		remove_all_filters( 'videopress_is_current_user_authed_for_video' );
		remove_action( 'rest_api_init', array( Transcript_Index::class, 'register_rest_routes' ) );
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( 0 );
		Channel_Data::reset();
		\WorDBless\Posts::init()->clear_all_posts();
		\WorDBless\Options::init()->clear_options();
	}

	/**
	 * A public and a private video that both say "acquisition", and a subscriber.
	 *
	 * @return int[] Public ID, private ID and subscriber user ID.
	 */
	private function public_and_private_transcripts() {
		$ids = array( $this->video( 'public01' ), $this->video( 'private1' ) );
		wp_update_attachment_metadata( $ids[1], array( 'videopress' => array( 'privacy_setting' => 1 ) ) );
		foreach ( $ids as $id ) {
			update_post_meta( $id, Transcript_Index::META_TEXT, 'The acquisition price is 42 million.' );
			update_post_meta(
				$id,
				Transcript_Index::META_CUES,
				array(
					array(
						'start' => 1000,
						'end'   => 2000,
						'text'  => 'The acquisition price is 42 million.',
					),
				)
			);
		}
		add_filter(
			'posts_pre_query',
			function ( $posts, $query ) use ( $ids ) {
				return Transcript_Index::META_TEXT === $query->get( 'meta_key' ) ? $ids : $posts;
			},
			10,
			2
		);
		$ids[] = $this->user( 'subscriber' );
		return $ids;
	}

	/**
	 * A user with a role.
	 *
	 * @param string $role Role, also the login.
	 * @return int User ID.
	 */
	private function user( $role ) {
		$user = get_user_by( 'login', $role );
		return $user ? $user->ID : wp_insert_user(
			array(
				'user_login' => $role,
				'user_pass'  => 'pass',
				'role'       => $role,
			)
		);
	}

	/**
	 * A VideoPress attachment.
	 *
	 * @param string $guid VideoPress GUID.
	 * @return int Attachment ID.
	 */
	private function video( $guid = 'abcd1234' ) {
		$id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => Channel::MIME_TYPE,
			)
		);
		update_post_meta( $id, 'videopress_guid', $guid );
		// WorDBless has no meta queries, so seed the GUID lookup the player's access check uses.
		set_transient( 'videopress_get_post_id_by_guid_' . $guid, $id, HOUR_IN_SECONDS );
		wp_cache_delete( 'get_post_by_guid_' . $guid, 'videopress' );
		return $id;
	}

	/**
	 * Serve VideoPress tracks for the video.
	 *
	 * @param array $subtitles Track key => VTT body or WP_Error.
	 */
	private function remote_tracks( array $subtitles ) {
		$tracks = array();
		foreach ( $subtitles as $key => $body ) {
			$tracks[ $key ] = array( 'src' => "video_{$key}.vtt" );
			$this->served[ 'https://videos.files.wordpress.com/abcd1234/' . rawurlencode( "video_{$key}.vtt" ) ] = $body;
		}
		add_filter(
			'videopress_transcript_video_details',
			function () use ( $tracks ) {
				return (object) array(
					'file_url_base' => array( 'https' => 'https://videos.files.wordpress.com/abcd1234/' ),
					'tracks'        => array( 'subtitles' => $tracks ),
				);
			}
		);
	}

	/**
	 * A published edited caption track.
	 *
	 * @param string $language Language tag.
	 * @param string $text     The one cue's text.
	 * @return int Track post ID.
	 */
	private function edited_track( $language, $text ) {
		$id = wp_insert_post(
			array(
				'post_type'    => Caption_Tracks::POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => serialize_blocks(
					array(
						array(
							'blockName'    => Caption_Tracks::CUE_BLOCK_NAME,
							'attrs'        => array(
								'startTime' => '00:01:02.500',
								'endTime'   => '00:01:04.000',
								'text'      => $text,
							),
							'innerBlocks'  => array(),
							'innerHTML'    => '',
							'innerContent' => array(),
						),
					)
				),
			)
		);
		update_post_meta( $id, Caption_Tracks::META_GUID, 'abcd1234' );
		update_post_meta( $id, Caption_Tracks::META_SRC_LANG, $language );
		update_post_meta( $id, Caption_Tracks::META_KIND, 'subtitles' );
		$this->tracks[] = $id;
		return $id;
	}

	/**
	 * WebVTT inputs and the cues they hold.
	 *
	 * @return array[]
	 */
	public static function vtt_documents() {
		return array(
			'header, note, style and cue ids'    => array(
				"\xEF\xBB\xBFWEBVTT - title\n\nNOTE a comment\n\nSTYLE\n::cue { color: red }\n\n1\n00:00:01.000 --> 00:00:02.500 align:start\nHello\n\nintro\n00:02.500 --> 00:04.000\nworld",
				array(
					array(
						'start' => 1000,
						'end'   => 2500,
						'text'  => 'Hello',
					),
					array(
						'start' => 2500,
						'end'   => 4000,
						'text'  => 'world',
					),
				),
			),
			'tags, entities and line breaks'     => array(
				"WEBVTT\r\n\r\n01:00:00.000 --> 01:00:01.000\r\n<v Ana>Search &amp; <c.loud>find</c>\r\n<00:00:00.500>it",
				array(
					array(
						'start' => 3600000,
						'end'   => 3601000,
						'text'  => 'Search & find it',
					),
				),
			),
			'empty cues and garbage are skipped' => array( "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\n\nnot a cue\n", array() ),
		);
	}

	/**
	 * WebVTT parsing.
	 *
	 * @param string  $vtt  Document.
	 * @param array[] $cues Expected cues.
	 * @dataProvider vtt_documents
	 */
	#[DataProvider( 'vtt_documents' )]
	public function test_parse_vtt( $vtt, $cues ) {
		$this->assertSame( $cues, Transcript_Index::parse_vtt( $vtt ) );
	}

	public function test_prefers_edited_then_uploaded_then_generated_track() {
		$this->remote_tracks(
			array(
				'auto_en' => "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\ngenerated words",
				'en'      => "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nuploaded words",
			)
		);
		$source = Transcript_Index::select_source( 'abcd1234' );
		$this->assertIsArray( $source );
		$this->assertSame( 'subtitles:en', $source['key'] );

		$this->edited_track( 'en-US', 'corrected words' );
		$source = Transcript_Index::select_source( 'abcd1234' );
		$this->assertIsArray( $source );
		$this->assertSame( 'edited', $source['source'] );
		$this->assertSame( 62500, $source['cues'][0]['start'] );
	}

	public function test_other_languages_are_not_an_implicit_fallback() {
		$this->remote_tracks( array( 'auto_fr' => "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nbonjour" ) );
		$id = $this->video();
		update_post_meta( $id, Transcript_Index::META_TEXT, 'stale text' );

		$this->assertNull( Transcript_Index::select_source( 'abcd1234' ) );
		$this->assertSame( 'none', Transcript_Index::index_attachment( $id )['status'] );
		$this->assertSame( '', get_post_meta( $id, Transcript_Index::META_TEXT, true ), 'A removed track does not stay searchable.' );
	}

	public function test_indexes_and_keeps_text_when_a_refetch_fails() {
		$this->remote_tracks( array( 'auto_en' => "WEBVTT\n\n00:00:03.000 --> 00:00:05.000\nonly spoken here" ) );
		$id    = $this->video();
		$state = Transcript_Index::index_attachment( $id );

		$this->assertSame( 'indexed', $state['status'] );
		$this->assertSame( 'generated', $state['source'] );
		$this->assertSame( 'only spoken here', get_post_meta( $id, Transcript_Index::META_TEXT, true ) );
		$this->assertSame( 3000, Transcript_Index::cues( $id )[0]['start'] );

		$this->served = array_fill_keys( array_keys( $this->served ), new WP_Error( 'http_request_failed', 'timeout' ) );
		$this->assertSame( 'http_request_failed', Transcript_Index::index_attachment( $id )['error'] );
		$this->assertSame( 'only spoken here', get_post_meta( $id, Transcript_Index::META_TEXT, true ) );
	}

	public function test_search_sql_matches_each_term_literally_in_transcripts_too() {
		$query = new \WP_Query();
		$query->set( 'search_terms', array( '100%', 'a_b' ) );
		$this->assertSame( ' AND (core) ', Transcript_Index::search_sql( ' AND (core) ', $query ), 'Other queries keep core search.' );

		$query->set( 'videopress_transcript_search', true );
		$sql = $GLOBALS['wpdb']->remove_placeholder_escape( Transcript_Index::search_sql( ' AND (core) ', $query ) );

		$this->assertStringContainsString( Transcript_Index::META_TEXT, $sql );
		$this->assertStringContainsString( '100\\%', $sql );
		$this->assertStringContainsString( 'a\\_b', $sql );
		$this->assertSame( 2, substr_count( $sql, 'EXISTS' ), 'Every term must match somewhere.' );
		$this->assertStringContainsString( ') AND (', $sql );
	}

	public function test_search_sql_matches_private_transcripts_only_for_uploaders() {
		list( , $private, $subscriber ) = $this->public_and_private_transcripts();
		$query                          = new \WP_Query();
		$query->set( 'search_terms', array( 'acquisition' ) );
		$query->set( 'videopress_transcript_search', true );

		$this->assertStringContainsString( "vpt.post_id NOT IN ({$private})", Transcript_Index::search_sql( ' AND (core) ', $query ) );

		wp_set_current_user( $subscriber );
		$this->assertStringContainsString( "vpt.post_id NOT IN ({$private})", Transcript_Index::search_sql( ' AND (core) ', $query ), 'A subscriber may not watch the private video.' );

		wp_set_current_user( $this->user( 'author' ) );
		$this->assertStringNotContainsString( 'NOT IN', Transcript_Index::search_sql( ' AND (core) ', $query ) );
	}

	public function test_browse_quotes_private_transcripts_only_for_uploaders() {
		list( $public, $private, $subscriber ) = $this->public_and_private_transcripts();
		add_filter(
			'videopress_channel_videos',
			function () use ( $public, $private ) {
				return array(
					array(
						'id'          => $public,
						'guid'        => 'public01',
						'durationMs'  => 60000,
						'height'      => 720,
						'publishedAt' => 1700000000,
					),
					array(
						'id'          => $private,
						'guid'        => 'private1',
						'durationMs'  => 60000,
						'height'      => 720,
						'publishedAt' => 1690000000,
					),
				);
			}
		);
		$snippets = function () {
			Channel_Data::reset();
			return array_column( Channel_Data::browse( array( 'search' => 'acquisition' ), 10 )['entries'], 'snippet', 'guid' );
		};

		$this->assertSame( array( 'public01' ), array_keys( $snippets() ), 'Visitors see no passage from a private video.' );
		wp_set_current_user( $subscriber );
		$this->assertSame( array( 'public01' ), array_keys( $snippets() ), 'Subscribers see no passage from a private video.' );
		wp_set_current_user( $this->user( 'author' ) );
		$this->assertSame( array( 'public01', 'private1' ), array_keys( $snippets() ) );
	}

	/**
	 * Who may GET a video's transcript.
	 *
	 * @return array[]
	 */
	public static function transcript_readers() {
		return array(
			'visitor, public video'                        => array( 'public', '', array(), true ),
			'visitor, private video'                       => array( 'private', '', array(), false ),
			'subscriber, private video'                    => array( 'private', 'subscriber', array(), false ),
			'author, private video'                        => array( 'private', 'author', array(), true ),
			'subscriber, site default on a private-video site' => array( 'default', 'subscriber', array( 'videopress_private_enabled_for_site' => true ), false ),
			'visitor, site default on a public-video site' => array( 'default', '', array(), true ),
			'visitor, public video on a private site'      => array( 'public', '', array( 'blog_public' => '-1' ), false ),
			'subscriber, public video on a private site'   => array( 'public', 'subscriber', array( 'blog_public' => '-1' ), true ),
			'visitor, public video a site filter refuses'  => array( 'public', '', array( 'filter' => false ), false ),
			'subscriber, private video a site filter allows' => array( 'private', 'subscriber', array( 'filter' => true ), true ),
		);
	}

	/**
	 * The transcript route lets in whoever the player lets watch the video.
	 *
	 * @param string $privacy  public, private or default.
	 * @param string $role     Role of the current user, or '' for a visitor.
	 * @param array  $site     Options to set, and 'filter' for the player's access filter.
	 * @param bool   $expected Whether the transcript is readable.
	 * @dataProvider transcript_readers
	 */
	#[DataProvider( 'transcript_readers' )]
	public function test_transcript_route_follows_the_players_access_check( $privacy, $role, $site, $expected ) {
		$settings = array(
			'public'  => 0,
			'private' => 1,
			'default' => 2,
		);
		$id       = $this->video( 'gUiD1234' );
		wp_update_attachment_metadata( $id, array( 'videopress' => array( 'privacy_setting' => $settings[ $privacy ] ) ) );
		if ( array_key_exists( 'filter', $site ) ) {
			$filter = $site['filter'] ? '__return_true' : '__return_false';
			add_filter( 'videopress_is_current_user_authed_for_video', $filter );
			unset( $site['filter'] );
		}
		foreach ( $site as $option => $value ) {
			update_option( $option, $value );
		}
		if ( $role ) {
			wp_set_current_user( $this->user( $role ) );
		}

		$request = new \WP_REST_Request( 'GET', '/jetpack/v4/videopress/videos/gUiD1234/transcript' );
		$request->set_url_params( array( 'guid' => 'gUiD1234' ) );
		$this->assertSame( $expected, Transcript_Index::rest_can_read_transcript( $request ) );

		if ( '-1' !== ( $site['blog_public'] ?? '' ) ) {
			$this->assertSame(
				\Automattic\Jetpack\VideoPress\Access_Control::instance()->is_current_user_authed_for_video( 'gUiD1234', 0 ),
				Transcript_Index::can_read_transcript( $id ),
				'Transcript access matches playback access.'
			);
		}
	}

	public function test_transcript_route_refuses_a_subscriber_and_serves_an_uploader() {
		list( , $private, $subscriber ) = $this->public_and_private_transcripts();
		$GLOBALS['wp_rest_server']      = new \WP_REST_Server();
		add_action( 'rest_api_init', array( Transcript_Index::class, 'register_rest_routes' ) );
		do_action( 'rest_api_init' );
		$get = function () {
			return rest_do_request( new \WP_REST_Request( 'GET', '/' . \Automattic\Jetpack\VideoPress\Rest_Controller::REST_NAMESPACE . '/videos/private1/transcript' ) );
		};

		wp_set_current_user( $subscriber );
		$this->assertSame( 403, $get()->get_status() );

		wp_set_current_user( $this->user( 'author' ) );
		$response = $get();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'The acquisition price is 42 million.', $response->get_data()['cues'][0]['text'] );
		$this->assertSame( $private, Channel::attachment_id( 'private1' ) );
	}

	public function test_match_prefers_the_spoken_phrase() {
		$id = $this->video();
		update_post_meta(
			$id,
			Transcript_Index::META_CUES,
			array(
				array(
					'start' => 1000,
					'end'   => 2000,
					'text'  => 'Sharding notes.',
				),
				array(
					'start' => 5000,
					'end'   => 6000,
					'text'  => 'We moved to database sharding.',
				),
			)
		);

		$this->assertSame( 5000, Transcript_Index::match( $id, '"Database Sharding"' )['start'] );
		$this->assertSame( 1000, Transcript_Index::match( $id, 'sharding later' )['start'] );
		$this->assertNull( Transcript_Index::match( $id, 'kubernetes' ) );
	}
}
