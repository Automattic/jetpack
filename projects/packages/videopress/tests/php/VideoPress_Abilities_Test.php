<?php
/**
 * Tests for the VideoPress_Abilities registrar.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use Automattic\Jetpack\VideoPress\Abilities\VideoPress_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WorDBless\Users as WorDBless_Users;
use WP_Error;
use WP_REST_Server;

/**
 * @covers \Automattic\Jetpack\VideoPress\Abilities\VideoPress_Abilities
 */
#[CoversClass( VideoPress_Abilities::class )]
class VideoPress_Abilities_Test extends BaseTestCase {

	private const GUID = 'abcd1234';

	/**
	 * Requests sent to WordPress.com, as array( 'url' => string, 'body' => array ).
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Replies by URL fragment: the decoded body, or a WP_Error.
	 *
	 * @var array
	 */
	private $replies = array();

	/**
	 * Attachment queries the media endpoint ran.
	 *
	 * @var \WP_Query[]
	 */
	private $queries = array();

	/**
	 * Attachments the site has.
	 *
	 * @var int[]
	 */
	private $attachments = array();

	/**
	 * Posts the site has, which can embed videos.
	 *
	 * @var int[]
	 */
	private $posts = array();

	/**
	 * Content searches the abilities ran.
	 *
	 * @var string[]
	 */
	private $content_searches = array();

	/**
	 * Seconds the abilities waited between poster checks.
	 *
	 * @var int[]
	 */
	private $waits = array();

	public function setUp(): void {
		parent::setUp();

		require_once __DIR__ . '/../../src/utility-functions.php';
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		add_filter( 'pre_http_request', array( $this, 'reply' ), 10, 3 );
		add_filter( 'posts_pre_query', array( $this, 'find_attachments' ), 10, 2 );
		add_filter( 'wordbless_wpdb_query_results', array( $this, 'find_embeds' ), 10, 2 );
		add_filter( 'pre_delete_attachment', array( Attachment_Handler::class, 'delete_video_wpcom' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( Attachment_Handler::class, 'explain_rest_delete_failure' ) );
		add_filter( 'user_has_cap', array( Attachment_Handler::class, 'disable_delete_if_disconnected' ), 10, 3 );

		global $wp_rest_server, $wp_rest_additional_fields;
		$wp_rest_additional_fields = array();
		$wp_rest_server            = new WP_REST_Server();
		new WPCOM_REST_API_V2_Endpoint_VideoPress();
		new WPCOM_REST_API_V2_Attachment_VideoPress_Data();
		do_action( 'rest_api_init' );

		$this->connect( $this->login_as( 'administrator' ) );

		$this->waits = array();
		$this->set_wait(
			function ( $seconds ) {
				$this->waits[] = $seconds;
			}
		);
	}

	/**
	 * Replace how the abilities wait between poster checks.
	 *
	 * @param callable $wait Wait function.
	 */
	private function set_wait( callable $wait ): void {
		$property = new \ReflectionProperty( VideoPress_Abilities::class, 'wait' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, $wait );
	}

	public function tearDown(): void {
		$this->set_wait( 'sleep' );
		foreach ( array_keys( VideoPress_Abilities::get_abilities() ) as $slug ) {
			if ( wp_has_ability( $slug ) ) {
				wp_unregister_ability( $slug );
			}
		}
		if ( wp_has_ability_category( 'jetpack-videopress' ) ) {
			wp_unregister_ability_category( 'jetpack-videopress' );
		}

		global $wp_rest_server, $wp_rest_additional_fields;
		$wp_rest_server            = null;
		$wp_rest_additional_fields = array();

		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		foreach ( array( 'blog_token', 'id', 'master_user', 'user_tokens' ) as $option ) {
			\Jetpack_Options::delete_option( $option );
		}
		Constants::clear_constants();
		Status_Cache::clear();
		( new Connection_Manager() )->reset_connection_status();
		parent::tearDown();
	}

	/**
	 * Stand in for WordPress.com.
	 *
	 * @param mixed  $response Short-circuit value.
	 * @param array  $args     Request arguments.
	 * @param string $url      Request URL.
	 * @return array|WP_Error
	 */
	public function reply( $response, $args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'body' => is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : null,
		);
		foreach ( $this->replies as $fragment => $reply ) {
			if ( false === strpos( $url, $fragment ) ) {
				continue;
			}
			if ( is_wp_error( $reply ) ) {
				return $reply;
			}
			$status                = is_array( $reply ) && isset( $reply['http_status'] ) ? $reply['http_status'] : 200;
			$requests              = new \WpOrg\Requests\Response();
			$requests->body        = (string) wp_json_encode( $reply, JSON_UNESCAPED_SLASHES );
			$requests->status_code = $status;
			return array(
				'headers'       => array(),
				'body'          => $requests->body,
				'response'      => array(
					'code'    => $status,
					'message' => '',
				),
				'cookies'       => array(),
				'http_response' => new \WP_HTTP_Requests_Response( $requests ),
			);
		}
		return new WP_Error( 'http_request_failed', 'Unexpected request to ' . $url );
	}

	/**
	 * Answer attachment queries, which WorDBless has no database for.
	 *
	 * @param array|null $posts Short-circuit value.
	 * @param \WP_Query  $query The query.
	 * @return array|null
	 */
	public function find_attachments( $posts, $query ) {
		if ( 'attachment' !== $query->get( 'post_type' ) ) {
			return $posts;
		}
		$this->queries[] = $query;
		$ids             = $query->get( 'post__in' ) ? array_intersect( $this->attachments, $query->get( 'post__in' ) ) : $this->attachments;
		$mime            = (array) $query->get( 'post_mime_type' );
		$found           = array_values(
			array_filter(
				array_map( 'get_post', $ids ),
				static function ( $post ) use ( $mime ) {
					return ! array_filter( $mime ) || in_array( $post->post_mime_type, $mime, true );
				}
			)
		);

		$query->found_posts   = count( $found );
		$query->max_num_pages = 1;
		return 'ids' === $query->get( 'fields' ) ? array_column( $found, 'ID' ) : $found;
	}

	/**
	 * Answer content searches, which WorDBless has no database for.
	 *
	 * @param array  $results Rows to return.
	 * @param string $sql     The SQL query.
	 * @return array
	 */
	public function find_embeds( $results, $sql ) {
		global $wpdb;

		$sql = $wpdb->remove_placeholder_escape( $sql );
		if ( ! preg_match( '/post_type IN \( (.+?) \)\s+AND post_status IN \( (.+?) \).+LIMIT (\d+)/s', $sql, $query )
			|| ! preg_match_all( "/(post_content|post_excerpt) LIKE '%([^']*)%'/", $sql, $likes, PREG_SET_ORDER ) ) {
			return $results;
		}
		$this->content_searches[] = $sql;

		$types    = explode( "', '", trim( $query[1], "'" ) );
		$statuses = explode( "', '", trim( $query[2], "'" ) );
		$found    = array_filter(
			$this->posts,
			static function ( $id ) use ( $likes, $types, $statuses ) {
				$post = get_post( $id );
				return in_array( $post->post_type, $types, true )
					&& in_array( $post->post_status, $statuses, true )
					&& array_filter( $likes, static fn( $like ) => false !== strpos( $post->{$like[1]}, $like[2] ) );
			}
		);

		// The database returns every value as a string.
		return array_map( static fn( $id ) => (object) array( 'ID' => (string) $id ), array_slice( $found, 0, (int) $query[3] ) );
	}

	/**
	 * Add a post with the given content.
	 *
	 * @param string $content Post content.
	 * @param string $status  Post status.
	 * @param string $type    Post type.
	 * @return int
	 */
	private function add_post( string $content, string $status = 'publish', string $type = 'post' ): int {
		$id            = wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => $status,
				'post_author'  => get_current_user_id(),
				'post_title'   => "$type $status",
				'post_content' => $content,
			)
		);
		$this->posts[] = $id;
		return $id;
	}

	/**
	 * Create a user with the given role and make them the current user.
	 *
	 * @param string $role Role slug.
	 * @return int
	 */
	private function login_as( string $role ): int {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'abilities_' . $role,
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Connect the site and a user to WordPress.com.
	 *
	 * @param int $user_id User ID.
	 */
	private function connect( int $user_id ): void {
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		\Jetpack_Options::update_option( 'id', 1234 );
		\Jetpack_Options::update_option( 'master_user', $user_id );
		( new Tokens() )->update_user_token( $user_id, sprintf( 'key.private.%d', $user_id ), false );
		( new Connection_Manager() )->reset_connection_status();
	}

	/**
	 * Add a VideoPress video to the site.
	 *
	 * @param array $videopress Overrides for its VideoPress metadata.
	 * @return int
	 */
	private function add_video( array $videopress = array() ): int {
		$id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'video/videopress',
				'post_author'    => get_current_user_id(),
				'post_title'     => 'Launch',
				'post_content'   => 'Our launch video',
				'post_date_gmt'  => '2026-12-01 10:00:00',
				'post_date'      => '2026-12-01 10:00:00',
			)
		);
		update_post_meta( $id, 'videopress_guid', self::GUID );
		wp_update_attachment_metadata(
			$id,
			array(
				'videopress' => array_merge(
					array(
						'guid'            => self::GUID,
						'rating'          => 'G',
						'privacy_setting' => 2,
						'duration'        => 90500,
						'finished'        => true,
						'poster'          => 'https://videos.files.wordpress.com/abcd1234/old.jpg',
					),
					$videopress
				),
			)
		);
		$this->attachments[] = $id;
		return $id;
	}

	/**
	 * Add an image to the media library.
	 *
	 * @param string $mime Mime type.
	 * @return int
	 */
	private function add_image( string $mime = 'image/jpeg' ): int {
		$id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => $mime,
				'post_author'    => get_current_user_id(),
				'post_title'     => 'Cover',
			)
		);
		update_post_meta( $id, '_wp_attached_file', 'cover.jpg' );
		return $id;
	}

	/**
	 * Register the category and abilities the way the Abilities API lifecycle does.
	 */
	private static function register(): void {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		VideoPress_Abilities::register_category();
		array_pop( $wp_current_filter );
		$wp_current_filter[] = 'wp_abilities_api_init';
		VideoPress_Abilities::register_abilities();
		array_pop( $wp_current_filter );
	}

	/**
	 * Run an ability through the registry, so its schemas and permission check apply.
	 *
	 * @param string $name  Ability name, without the prefix.
	 * @param mixed  $input Ability input.
	 * @return mixed
	 */
	private static function run_ability( string $name, $input = null ) {
		if ( ! wp_has_ability( "jetpack-videopress/$name" ) ) {
			self::register();
		}
		return wp_get_ability( "jetpack-videopress/$name" )->execute( $input );
	}

	/**
	 * Assert an error's code and HTTP status.
	 *
	 * @param string $code   Error code.
	 * @param int    $status HTTP status.
	 * @param mixed  $result Ability result.
	 */
	private function assert_error( string $code, int $status, $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}

	/**
	 * Bodies of the requests sent to a WordPress.com path.
	 *
	 * @param string $fragment URL fragment.
	 * @return array
	 */
	private function sent_to( string $fragment ): array {
		$bodies = array();
		foreach ( $this->requests as $request ) {
			if ( null !== $request['body'] && false !== strpos( $request['url'], $fragment ) ) {
				$bodies[] = $request['body'];
			}
		}
		return $bodies;
	}

	public function test_abilities_register_only_on_connected_sites(): void {
		$slugs = array_keys( VideoPress_Abilities::get_abilities() );

		\Jetpack_Options::delete_option( 'blog_token' );
		( new Connection_Manager() )->reset_connection_status();
		self::register();
		$this->assertSame( array(), array_filter( $slugs, 'wp_has_ability' ) );

		$this->connect( get_current_user_id() );
		self::register();
		$this->assertSame( $slugs, array_values( array_filter( $slugs, 'wp_has_ability' ) ) );
	}

	public static function provide_roles(): array {
		return array(
			'administrator' => array( 'administrator', true, true ),
			'editor'        => array( 'editor', false, true ),
			'author'        => array( 'author', false, true ),
			'contributor'   => array( 'contributor', false, false ),
			'logged out'    => array( '', false, false ),
		);
	}

	/**
	 * @dataProvider provide_roles
	 *
	 * @param string $role     Role slug, or empty when logged out.
	 * @param bool   $settings Whether the role may use the site-wide abilities.
	 * @param bool   $videos   Whether the role may use the video abilities.
	 */
	#[DataProvider( 'provide_roles' )]
	public function test_permissions_by_role( string $role, bool $settings, bool $videos ): void {
		self::register();
		if ( $role && 'administrator' !== $role ) {
			$this->login_as( $role );
		} elseif ( ! $role ) {
			wp_set_current_user( 0 );
		}

		$inputs = array(
			'get-overview'     => array( $settings, array() ),
			'update-settings'  => array( $settings, array( 'share_menu' => true ) ),
			'get-videos'       => array( $videos, array() ),
			'update-video'     => array(
				$videos,
				array(
					'id'    => 1,
					'title' => 'New',
				),
			),
			'set-video-poster' => array( $videos, array( 'id' => 1 ) ),
			'delete-video'     => array( $videos, array( 'id' => 1 ) ),
		);
		foreach ( $inputs as $name => list( $expected, $input ) ) {
			$this->assertSame( $expected, wp_get_ability( "jetpack-videopress/$name" )->check_permissions( $input ), $name );
		}
	}

	public function test_get_overview_reports_usage_and_settings_and_remembers_the_remote_figures(): void {
		$this->add_video();
		update_option( 'videopress_share_menu_disabled', true );
		$this->replies = array(
			'/stats/video-plays' => array( 'days' => array( '2026-12-15' => array( 'total_plays' => 12 ) ) ),
			'/sites/1234?'       => array( 'options' => array( 'videopress_storage_used' => 250.5 ) ),
		);

		$overview = self::run_ability( 'get-overview' );
		$sent     = count( $this->requests );

		$this->assertSame( 250.5, $overview['storage_used_mb'] );
		$this->assertSame( 1, $overview['video_count'] );
		$this->assertSame( 12, $overview['plays_today'] );
		$this->assertSame(
			array(
				'private_by_default'            => false,
				'auto_subtitles'                => true,
				'preload'                       => true,
				'inline_player'                 => false,
				'share_menu'                    => false,
				'downloads'                     => true,
				'can_change_private_by_default' => true,
			),
			$overview['settings']
		);

		$this->assertSame( $overview, self::run_ability( 'get-overview' ) );
		$this->assertCount( $sent, $this->requests );
	}

	public function test_get_overview_reports_unknown_figures_as_null_and_asks_again_next_time(): void {
		$overview = self::run_ability( 'get-overview' );

		$this->assertNull( $overview['storage_used_mb'] );
		$this->assertNull( $overview['plays_today'] );
		$this->assertSame( 0, $overview['video_count'] );

		$this->replies = array( '/sites/1234?' => array( 'options' => array( 'videopress_storage_used' => 0 ) ) );
		$this->assertSame( 0.0, self::run_ability( 'get-overview' )['storage_used_mb'] );
	}

	public function test_get_videos_describes_each_video(): void {
		$id = $this->add_video();
		$this->add_image();

		$this->assertSame(
			array(
				'videos' => array(
					array(
						'id'               => $id,
						'guid'             => self::GUID,
						'title'            => 'Launch',
						'description'      => 'Our launch video',
						'rating'           => 'G',
						'privacy'          => 'site_default',
						'is_private'       => false,
						'status'           => 'ready',
						'duration_seconds' => 90.5,
						'poster'           => 'https://videos.files.wordpress.com/abcd1234/old.jpg',
						'uploaded_at'      => '2026-12-01T10:00:00+00:00',
					),
				),
				'total'  => 1,
			),
			self::run_ability( 'get-videos' )
		);
	}

	public static function provide_statuses(): array {
		return array(
			'no poster yet'     => array( array( 'poster' => '' ), array(), 'processing' ),
			'not finished'      => array( array( 'finished' => false ), array(), 'processing' ),
			'conversion failed' => array( array( 'poster' => '' ), array( 'mp4' => 'ERROR' ), 'failed' ),
		);
	}

	/**
	 * @dataProvider provide_statuses
	 *
	 * @param array  $videopress VideoPress metadata.
	 * @param array  $files      File statuses.
	 * @param string $expected   Expected status.
	 */
	#[DataProvider( 'provide_statuses' )]
	public function test_get_videos_reports_processing( array $videopress, array $files, string $expected ): void {
		$id                    = $this->add_video( $videopress );
		$meta                  = wp_get_attachment_metadata( $id );
		$meta['file_statuses'] = $files;
		wp_update_attachment_metadata( $id, $meta );

		$this->assertSame( $expected, self::run_ability( 'get-videos' )['videos'][0]['status'] );
	}

	public function test_get_videos_passes_its_filters_to_the_query(): void {
		self::run_ability(
			'get-videos',
			array(
				'search'   => 'launch',
				'privacy'  => 'private',
				'rating'   => 'PG-13',
				'page'     => 1,
				'per_page' => 5,
			)
		);

		$query = $this->queries[0];
		$this->assertSame( 'launch', $query->get( 's' ) );
		$this->assertSame( 5, $query->get( 'posts_per_page' ) );
		$this->assertSame( array( 'video/videopress' ), (array) $query->get( 'post_mime_type' ) );
		$this->assertSame( array( 'videopress_privacy_setting', 'videopress_rating' ), array_column( $query->get( 'meta_query' ), 'key' ) );
		$this->assertSame( array( array( '1' ), array( 'PG-13' ) ), array_column( $query->get( 'meta_query' ), 'value' ) );
	}

	public static function provide_unknown_id_inputs(): array {
		return array(
			'video only'  => array( array( 'id' => 99999 ) ),
			'with embeds' => array(
				array(
					'id'             => 99999,
					'include_embeds' => true,
				),
			),
		);
	}

	/**
	 * @dataProvider provide_unknown_id_inputs
	 *
	 * @param array $input Ability input.
	 */
	#[DataProvider( 'provide_unknown_id_inputs' )]
	public function test_get_videos_returns_an_empty_list_for_an_unknown_id( array $input ): void {
		$this->add_video();

		$this->assertSame(
			array(
				'videos' => array(),
				'total'  => 0,
			),
			self::run_ability( 'get-videos', $input )
		);
	}

	public function test_get_videos_returns_an_empty_list_past_the_last_page(): void {
		$this->add_video();

		$this->assertSame(
			array(
				'videos' => array(),
				'total'  => 1,
			),
			self::run_ability( 'get-videos', array( 'page' => 2 ) )
		);
	}

	/**
	 * Get one video and the posts that embed it.
	 *
	 * @param int $id Video ID.
	 * @return array
	 */
	private static function get_video_with_embeds( int $id ): array {
		return self::run_ability(
			'get-videos',
			array(
				'id'             => $id,
				'include_embeds' => true,
			)
		)['videos'][0];
	}

	public function test_get_videos_lists_the_posts_that_embed_a_video(): void {
		$id     = $this->add_video();
		$embeds = array(
			$this->add_post( '<!-- wp:videopress/video {"guid":"' . self::GUID . '"} /-->' ),
			$this->add_post( '[videopress ' . self::GUID . ']', 'draft' ),
			$this->add_post( '<!-- wp:videopress/video {"guid":"' . self::GUID . '"} /-->', 'publish', 'wp_block' ),
			$this->add_post( '<!-- wp:videopress/video {"guid":"' . self::GUID . '"} /-->', 'publish', 'wp_template_part' ),
		);
		$this->add_post( 'https://videopress.com/v/' . self::GUID, 'trash' );
		$this->add_post( '[videopress zzzz9999]' );

		$result = self::get_video_with_embeds( $id );

		$this->assertSame( 'Launch', $result['title'] );
		$this->assertEqualsCanonicalizing( $embeds, $result['embeds'] );
		$this->assertFalse( $result['more_embeds'] );
	}

	public function test_get_videos_lists_embeds_in_excerpts(): void {
		$id   = $this->add_video();
		$post = $this->add_post( 'No video here.' );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_excerpt' => '[videopress ' . self::GUID . ']',
			)
		);

		$this->assertSame( array( $post ), self::get_video_with_embeds( $id )['embeds'] );
	}

	public function test_get_videos_lists_page_embeds_when_the_site_limits_queries_to_posts(): void {
		$id          = $this->add_video();
		$page        = $this->add_post( '[videopress ' . self::GUID . ']', 'publish', 'page' );
		$limit_types = static function ( $query ) {
			if ( 'attachment' !== $query->get( 'post_type' ) ) {
				$query->set( 'post_type', 'post' );
			}
		};

		add_action( 'pre_get_posts', $limit_types );
		$result = self::get_video_with_embeds( $id );

		$this->assertSame( array( $page ), $result['embeds'] );
	}

	public function test_get_videos_lists_no_embeds_for_a_video_without_a_guid(): void {
		$id = $this->add_video();
		update_post_meta( $id, 'videopress_guid', '' );
		$this->add_post( 'Any post at all.' );

		$result = self::get_video_with_embeds( $id );

		$this->assertSame( array(), $result['embeds'] );
		$this->assertFalse( $result['more_embeds'] );
	}

	public function test_get_videos_lists_only_embeds_the_user_can_read(): void {
		$this->add_post( '[videopress ' . self::GUID . ']', 'private' );
		$this->add_post( '[videopress ' . self::GUID . ']', 'draft' );
		$public = $this->add_post( '[videopress ' . self::GUID . ']' );
		$this->connect( $this->login_as( 'author' ) );
		$id  = $this->add_video();
		$own = $this->add_post( '[videopress ' . self::GUID . ']', 'draft' );

		$result = self::get_video_with_embeds( $id );

		$this->assertSame( array( $public, $own ), $result['embeds'] );
	}

	public function test_get_videos_lists_other_users_embeds_with_a_custom_public_status(): void {
		register_post_status( 'vp_archived', array( 'public' => true ) );
		$archived = $this->add_post( '[videopress ' . self::GUID . ']', 'vp_archived' );
		$this->connect( $this->login_as( 'author' ) );
		$id = $this->add_video();

		$result = self::get_video_with_embeds( $id );
		unset( $GLOBALS['wp_post_statuses']['vp_archived'] );

		$this->assertSame( array( $archived ), $result['embeds'] );
	}

	public function test_get_videos_lists_other_users_private_embeds_for_an_admin(): void {
		$admin = get_current_user_id();
		$id    = $this->add_video();
		$this->login_as( 'author' );
		$private = $this->add_post( '[videopress ' . self::GUID . ']', 'private' );
		wp_set_current_user( $admin );

		$result = self::get_video_with_embeds( $id );

		$this->assertSame( array( $private ), $result['embeds'] );
	}

	public function test_get_videos_says_when_more_posts_embed_it_than_it_lists(): void {
		$id = $this->add_video();
		for ( $i = 0; $i <= VideoPress_Abilities::MAX_EMBEDS; $i++ ) {
			$this->add_post( '[videopress ' . self::GUID . ']' );
		}

		$result = self::get_video_with_embeds( $id );

		$this->assertCount( 50, $result['embeds'] );
		$this->assertTrue( $result['more_embeds'] );
	}

	public function test_get_videos_says_there_may_be_more_when_unreadable_posts_fill_the_search(): void {
		for ( $i = 0; $i <= VideoPress_Abilities::MAX_EMBEDS; $i++ ) {
			$this->add_post( '[videopress ' . self::GUID . ']', 'draft' );
		}
		$this->connect( $this->login_as( 'author' ) );
		$id = $this->add_video();

		$result = self::get_video_with_embeds( $id );

		$this->assertSame( array(), $result['embeds'] );
		$this->assertTrue( $result['more_embeds'] );
	}

	public function test_get_videos_searches_every_post_type_that_is_searchable_or_people_can_edit(): void {
		$types = array(
			'vp_hidden_editor' => array(
				'public'       => false,
				'show_in_rest' => true,
			),
			'vp_public_plain'  => array(
				'public'   => true,
				'supports' => array( 'title' ),
			),
			'vp_hidden_plain'  => array(
				'public'   => false,
				'supports' => array( 'title' ),
			),
		);
		$id    = $this->add_video();
		$posts = array();
		foreach ( $types as $type => $args ) {
			register_post_type( $type, $args );
			$posts[ $type ] = $this->add_post( '[videopress ' . self::GUID . ']', 'publish', $type );
		}

		$this->add_post( 'https://videopress.com/v/' . self::GUID, 'publish', 'oembed_cache' );

		$result = self::get_video_with_embeds( $id );
		foreach ( array_keys( $types ) as $type ) {
			unregister_post_type( $type );
		}

		$this->assertEqualsCanonicalizing( array( $posts['vp_hidden_editor'], $posts['vp_public_plain'] ), $result['embeds'] );
	}

	public function test_get_videos_skips_the_embed_search_unless_asked(): void {
		$id = $this->add_video();
		$this->add_post( '[videopress ' . self::GUID . ']' );

		$result = self::run_ability( 'get-videos', array( 'id' => $id ) )['videos'][0];

		$this->assertArrayNotHasKey( 'embeds', $result );
		$this->assertArrayNotHasKey( 'more_embeds', $result );
		$this->assertSame( array(), $this->content_searches );
	}

	public function test_get_videos_says_when_the_embed_search_fails(): void {
		global $wpdb;
		$id   = $this->add_video();
		$fail = static function ( $results, $sql ) use ( $wpdb ) {
			if ( false !== strpos( $sql, 'post_excerpt LIKE' ) ) {
				$wpdb->last_error = 'Query execution was interrupted';
			}
			return $results;
		};

		add_filter( 'wordbless_wpdb_query_results', $fail, 10, 2 );
		$result           = self::run_ability(
			'get-videos',
			array(
				'id'             => $id,
				'include_embeds' => true,
			)
		);
		$wpdb->last_error = '';

		$this->assert_error( 'jetpack_videopress_embed_search_failed', 500, $result );
	}

	public function test_get_videos_needs_an_id_to_list_embeds(): void {
		$this->assert_error( 'jetpack_videopress_missing_id', 400, self::run_ability( 'get-videos', array( 'include_embeds' => true ) ) );
	}

	public function test_update_video_changes_only_what_was_sent(): void {
		$id            = $this->add_video();
		$this->replies = array( '/videos' => true );

		$result = self::run_ability(
			'update-video',
			array(
				'id'      => $id,
				'title'   => 'New title',
				'rating'  => 'G',
				'privacy' => 'private',
			)
		);

		$this->assertSame(
			array(
				array(
					'guid'            => self::GUID,
					'title'           => 'New title',
					'rating'          => 'G',
					'privacy_setting' => 1,
				),
			),
			$this->sent_to( '/videos' )
		);
		$this->assertSame( array( 'title', 'privacy' ), $result['changed'] );
		$this->assertSame( 'New title', $result['video']['title'] );
		$this->assertSame( 'Our launch video', $result['video']['description'] );
		$this->assertTrue( $result['video']['is_private'] );
	}

	public static function provide_unusable_updates(): array {
		return array(
			'nothing to change'  => array( array(), 'ability_invalid_input' ),
			'unknown privacy'    => array( array( 'privacy' => 'secret' ), 'ability_invalid_input' ),
			'unknown rating'     => array( array( 'rating' => 'X' ), 'ability_invalid_input' ),
			'title of only tags' => array( array( 'title' => '<b></b>' ), 'jetpack_videopress_invalid_title' ),
		);
	}

	/**
	 * @dataProvider provide_unusable_updates
	 *
	 * @param array  $fields Fields to change.
	 * @param string $code   Expected error code.
	 */
	#[DataProvider( 'provide_unusable_updates' )]
	public function test_update_video_rejects_unusable_input( array $fields, string $code ): void {
		$result = self::run_ability( 'update-video', array( 'id' => $this->add_video() ) + $fields );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( array(), $this->requests );
	}

	public static function provide_writes(): array {
		return array(
			'update-video'     => array( 'update-video', array( 'privacy' => 'public' ) ),
			'set-video-poster' => array( 'set-video-poster', array( 'at_seconds' => 1 ) ),
		);
	}

	/**
	 * @dataProvider provide_writes
	 *
	 * @param string $name  Ability name.
	 * @param array  $input Input besides the id.
	 */
	#[DataProvider( 'provide_writes' )]
	public function test_writes_refuse_videos_the_user_cannot_change( string $name, array $input ): void {
		$owner = get_current_user_id();
		$id    = $this->add_video();

		$this->assert_error( 'jetpack_videopress_video_not_found', 404, self::run_ability( $name, array( 'id' => $this->add_image() ) + $input ) );

		$this->login_as( 'author' );
		$this->assert_error( 'jetpack_videopress_not_connected', 403, self::run_ability( $name, array( 'id' => $id ) + $input ) );

		$this->connect( get_current_user_id() );
		$this->assert_error( 'jetpack_videopress_cannot_edit_video', 403, self::run_ability( $name, array( 'id' => $id ) + $input ) );

		wp_set_current_user( $owner );
		$this->connect( $owner );
		update_post_meta( $id, 'videopress_guid', '' );
		$this->assert_error( 'jetpack_videopress_video_not_ready', 409, self::run_ability( $name, array( 'id' => $id ) + $input ) );

		$this->assertSame( array(), $this->requests );
	}

	public function test_update_video_passes_on_a_refusal_from_wordpress_com(): void {
		$id            = $this->add_video();
		$this->replies = array(
			'/videos' => array(
				'code'    => 'unauthorized',
				'message' => 'No.',
				'data'    => 403,
			),
		);

		$result = self::run_ability(
			'update-video',
			array(
				'id'    => $id,
				'title' => 'New title',
			)
		);

		$this->assert_error( 'jetpack_videopress_unauthorized', 403, $result );
		$this->assertSame( 'Launch', get_post( $id )->post_title );
	}

	public function test_set_video_poster_from_a_frame_saves_the_poster_once_it_is_made(): void {
		$id            = $this->add_video();
		$poster        = 'https://videos.files.wordpress.com/abcd1234/frame.jpg';
		$this->replies = array(
			'/media/token'            => array( 'upload_token' => 'token' ),
			'videopress-playback-jwt' => array( 'metadata_token' => 'jwt' ),
			'/poster?metadata_token'  => array(
				'generating' => false,
				'poster'     => $poster,
			),
			'/poster'                 => array(
				'status'     => 'complete',
				'generating' => true,
				'poster'     => 'https://videos.files.wordpress.com/abcd1234/old.jpg',
			),
			'/videos'                 => true,
		);

		$result = self::run_ability(
			'set-video-poster',
			array(
				'id'         => $id,
				'at_seconds' => 90.4,
			)
		);

		$this->assertSame(
			array(
				array(
					'at_time'     => 90400,
					'is_millisec' => true,
				),
			),
			$this->sent_to( '/poster' )
		);
		$this->assertSame(
			array(
				'id'         => $id,
				'generating' => false,
				'poster'     => $poster,
			),
			$result
		);
		$this->assertSame( $poster, self::run_ability( 'get-videos' )['videos'][0]['poster'] );
		$this->assertSame( array( 2 ), $this->waits );
	}

	public function test_set_video_poster_from_a_frame_waits_past_the_old_poster(): void {
		$id            = $this->add_video();
		$old           = 'https://videos.files.wordpress.com/abcd1234/old.jpg';
		$this->replies = array(
			'/media/token'            => array( 'upload_token' => 'token' ),
			'videopress-playback-jwt' => array( 'metadata_token' => 'jwt' ),
			'/poster?metadata_token'  => array(
				'generating' => false,
				'poster'     => $old,
			),
			'/poster'                 => array(
				'generating' => true,
				'poster'     => $old,
			),
		);

		$result = self::run_ability(
			'set-video-poster',
			array(
				'id'         => $id,
				'at_seconds' => 1,
			)
		);

		$this->assertTrue( $result['generating'] );
		$this->assertNull( $result['poster'] );
		$this->assertCount( 3, $this->waits );
	}

	public function test_set_video_poster_with_only_an_id_saves_a_poster_made_since(): void {
		$id            = $this->add_video();
		$poster        = 'https://videos.files.wordpress.com/abcd1234/frame.jpg';
		$this->replies = array(
			'/media/token'            => array( 'upload_token' => 'token' ),
			'videopress-playback-jwt' => array( 'metadata_token' => 'jwt' ),
			'/poster?metadata_token'  => array(
				'generating' => false,
				'poster'     => $poster,
			),
			'/videos'                 => true,
		);

		$result = self::run_ability( 'set-video-poster', array( 'id' => $id ) );

		$this->assertSame( array(), $this->sent_to( '/poster' ) );
		$this->assertSame( $poster, $result['poster'] );
		$this->assertSame( $poster, self::run_ability( 'get-videos' )['videos'][0]['poster'] );
	}

	public function test_set_video_poster_with_only_an_id_reports_a_poster_still_being_made(): void {
		$id            = $this->add_video();
		$this->replies = array(
			'/media/token'            => array( 'upload_token' => 'token' ),
			'videopress-playback-jwt' => array( 'metadata_token' => 'jwt' ),
			'/poster?metadata_token'  => array(
				'generating' => true,
				'poster'     => 'https://videos.files.wordpress.com/abcd1234/old.jpg',
			),
		);

		$result = self::run_ability( 'set-video-poster', array( 'id' => $id ) );

		$this->assertSame(
			array(
				'id'         => $id,
				'generating' => true,
				'poster'     => null,
			),
			$result
		);
	}

	public function test_set_video_poster_with_only_an_id_reports_when_no_new_poster_was_made(): void {
		$id            = $this->add_video();
		$old           = 'https://videos.files.wordpress.com/abcd1234/old.jpg';
		$this->replies = array(
			'/media/token'            => array( 'upload_token' => 'token' ),
			'videopress-playback-jwt' => array( 'metadata_token' => 'jwt' ),
			'/poster?metadata_token'  => array(
				'generating' => false,
				'poster'     => $old,
			),
		);

		$result = self::run_ability( 'set-video-poster', array( 'id' => $id ) );

		$this->assert_error( 'jetpack_videopress_no_new_poster', 400, $result );
		$this->assertSame( $old, self::run_ability( 'get-videos' )['videos'][0]['poster'] );
	}

	public function test_set_video_poster_from_an_image_saves_the_new_poster(): void {
		$id            = $this->add_video();
		$image_id      = $this->add_image();
		$poster        = 'https://videos.files.wordpress.com/abcd1234/new.jpg';
		$this->replies = array(
			'/media/token' => array( 'upload_token' => 'token' ),
			'/poster'      => array(
				'status'     => 'complete',
				'generating' => false,
				'poster'     => $poster,
			),
			'/videos'      => true,
		);

		$result = self::run_ability(
			'set-video-poster',
			array(
				'id'       => $id,
				'image_id' => $image_id,
			)
		);

		$this->assertSame( array( array( 'poster_attachment_id' => $image_id ) ), $this->sent_to( '/poster' ) );
		$this->assertSame( $poster, $result['poster'] );
		$this->assertFalse( $result['generating'] );
		$this->assertSame( $poster, self::run_ability( 'get-videos' )['videos'][0]['poster'] );
	}

	public function test_set_video_poster_rejects_unusable_input(): void {
		$id    = $this->add_video();
		$cases = array(
			array(
				array(
					'at_seconds' => 1,
					'image_id'   => $this->add_image(),
				),
				'jetpack_videopress_invalid_poster_source',
				400,
			),
			array( array( 'at_seconds' => 90.5 ), 'jetpack_videopress_invalid_at_seconds', 400 ),
			array( array( 'image_id' => $this->add_image( 'application/pdf' ) ), 'jetpack_videopress_image_not_found', 404 ),
		);

		foreach ( $cases as list( $input, $code, $status ) ) {
			$this->assert_error( $code, $status, self::run_ability( 'set-video-poster', array( 'id' => $id ) + $input ) );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_set_video_poster_refuses_an_image_the_user_cannot_see(): void {
		$draft    = wp_insert_post(
			array(
				'post_title'  => 'Secret',
				'post_status' => 'private',
				'post_author' => get_current_user_id(),
			)
		);
		$image_id = $this->add_image();
		wp_update_post(
			array(
				'ID'          => $image_id,
				'post_parent' => $draft,
			)
		);
		$this->connect( $this->login_as( 'author' ) );

		$result = self::run_ability(
			'set-video-poster',
			array(
				'id'       => $this->add_video(),
				'image_id' => $image_id,
			)
		);

		$this->assert_error( 'jetpack_videopress_image_not_found', 404, $result );
		$this->assertSame( array(), $this->requests );
	}

	public function test_set_video_poster_says_the_poster_changed_when_the_site_copy_fails(): void {
		$this->replies = array(
			'/media/token' => array( 'upload_token' => 'token' ),
			'/poster'      => array(
				'status'     => 'complete',
				'generating' => false,
				'poster'     => 'https://videos.files.wordpress.com/abcd1234/new.jpg',
			),
			'/videos'      => new WP_Error( 'http_request_failed', 'Timed out.' ),
		);

		$result = self::run_ability(
			'set-video-poster',
			array(
				'id'       => $this->add_video(),
				'image_id' => $this->add_image(),
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_videopress_poster_not_saved', $result->get_error_code() );
	}

	public function test_set_video_poster_passes_on_a_failure_from_wordpress_com(): void {
		$id            = $this->add_video();
		$this->replies = array(
			'/media/token' => array( 'upload_token' => 'token' ),
			'/poster'      => array(
				'http_status' => 404,
				'error'       => 'not_found',
				'message'     => 'Not found.',
			),
		);

		$result = self::run_ability(
			'set-video-poster',
			array(
				'id'         => $id,
				'at_seconds' => 1,
			)
		);

		$this->assert_error( 'jetpack_videopress_request_failed', 404, $result );
		$this->assertSame( 'Not found.', $result->get_error_message() );
	}

	public function test_update_settings_saves_and_lists_only_real_changes(): void {
		// Call the callback directly: before WordPress 7.2 the registry passes input to it unsanitized.
		$result = VideoPress_Abilities::update_settings(
			array(
				'share_menu'     => 'false',
				'inline_player'  => 'true',
				'auto_subtitles' => true,
			)
		);

		$this->assertSame( array( 'inline_player', 'share_menu' ), $result['changed'] );
		$this->assertFalse( $result['settings']['share_menu'] );
		$this->assertTrue( $result['settings']['inline_player'] );
		$this->assertTrue( (bool) get_option( 'videopress_share_menu_disabled' ) );
		$this->assertTrue( (bool) get_option( 'videopress_inline_player_enabled' ) );
	}

	public static function provide_locked_private_by_default(): array {
		return array(
			'a change is refused' => array( false, false ),
			'the current value'   => array( true, true ),
		);
	}

	/**
	 * @dataProvider provide_locked_private_by_default
	 *
	 * @param bool $private_by_default Value sent.
	 * @param bool $saves              Whether the call saves the other settings.
	 */
	#[DataProvider( 'provide_locked_private_by_default' )]
	public function test_update_settings_when_the_site_controls_private_by_default( bool $private_by_default, bool $saves ): void {
		Status_Cache::clear();
		Constants::set_constant( 'ATOMIC_CLIENT_ID', true );
		Constants::set_constant( 'ATOMIC_SITE_ID', true );
		Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', true );
		update_option( 'blog_public', '-1' );

		$result = self::run_ability(
			'update-settings',
			array(
				'private_by_default' => $private_by_default,
				'share_menu'         => false,
			)
		);

		if ( ! $saves ) {
			$this->assert_error( 'jetpack_videopress_private_by_default_locked', 400, $result );
		}
		$this->assertSame( $saves, (bool) get_option( 'videopress_share_menu_disabled' ) );
		$this->assertFalse( (bool) get_option( 'videopress_private_enabled_for_site' ) );
	}

	public function test_update_settings_needs_a_connected_user(): void {
		\Jetpack_Options::delete_option( 'user_tokens' );
		( new Connection_Manager() )->reset_connection_status();

		$this->assert_error( 'jetpack_videopress_not_connected', 403, self::run_ability( 'update-settings', array( 'share_menu' => false ) ) );
	}

	public function test_delete_video_deletes_it_on_wordpress_com_and_the_site(): void {
		$id            = $this->add_video();
		$this->replies = array( '/videos/' . self::GUID . '/delete' => array( 'deleted' => true ) );

		$result = self::run_ability( 'delete-video', array( 'id' => $id ) );

		$this->assertTrue( $result['deleted'] );
		$this->assertTrue( $result['deleted_on_wordpress_com'] );
		$this->assertSame( 'Launch', $result['video']['title'] );
		$this->assertNull( get_post( $id ) );
		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( '/videos/' . self::GUID . '/delete', $this->requests[0]['url'] );
	}

	public static function provide_unlinked_guids(): array {
		return array(
			'no guid yet'                     => array( '' ),
			'guid that differs from metadata' => array( 'zzzz9999' ),
		);
	}

	/**
	 * @dataProvider provide_unlinked_guids
	 *
	 * @param string $guid Stored GUID.
	 */
	#[DataProvider( 'provide_unlinked_guids' )]
	public function test_delete_video_says_when_only_the_library_item_was_removed( string $guid ): void {
		$id = $this->add_video();
		update_post_meta( $id, 'videopress_guid', $guid );

		$result = self::run_ability( 'delete-video', array( 'id' => $id ) );

		$this->assertTrue( $result['deleted'] );
		$this->assertFalse( $result['deleted_on_wordpress_com'] );
		$this->assertNull( get_post( $id ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_delete_video_keeps_the_video_when_wordpress_com_fails(): void {
		$id            = $this->add_video();
		$this->replies = array( '/videos/' . self::GUID . '/delete' => array( 'http_status' => 500 ) );

		$result = self::run_ability( 'delete-video', array( 'id' => $id ) );

		$this->assert_error( 'jetpack_videopress_delete_failed', 502, $result );
		$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
	}

	public function test_delete_video_refuses_videos_the_user_cannot_delete(): void {
		$id    = $this->add_video();
		$input = array( 'id' => $id );

		$this->assert_error( 'jetpack_videopress_video_not_found', 404, self::run_ability( 'delete-video', array( 'id' => $this->add_image() ) ) );

		$this->login_as( 'author' );
		$this->assert_error( 'jetpack_videopress_not_connected', 403, self::run_ability( 'delete-video', $input ) );

		$this->connect( get_current_user_id() );
		$this->assert_error( 'jetpack_videopress_cannot_delete_video', 403, self::run_ability( 'delete-video', $input ) );

		$this->assertSame( array(), $this->requests );
		$this->assertInstanceOf( \WP_Post::class, get_post( $id ) );
	}

	public function test_delete_video_is_marked_destructive(): void {
		self::register();
		$annotations = wp_get_ability( 'jetpack-videopress/delete-video' )->get_meta()['annotations'];

		$this->assertTrue( $annotations['destructive'] );
	}
}
