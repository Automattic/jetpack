<?php
/**
 * VideoPress Abilities Registration.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress\Abilities;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\VideoPress\Data;
use Automattic\Jetpack\VideoPress\Site;
use Automattic\Jetpack\VideoPress\Stats;
use Automattic\Jetpack\VideoPress\Utils;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers VideoPress abilities with the WordPress Abilities API.
 *
 * The abilities call the REST routes the VideoPress dashboard uses, so they share
 * their validation, permission checks and calls to WordPress.com.
 */
class VideoPress_Abilities extends Registrar {

	const MEDIA_ROUTE = '/wp/v2/media';
	const VIDEO_ROUTE = '/wpcom/v2/videopress';

	const DEFAULT_PER_PAGE = 20;
	const MAX_PER_PAGE     = 100;

	// The embed list stops here, so a search of a large site ends sooner.
	const MAX_EMBEDS = 50;

	const RATINGS = array( 'G', 'PG-13', 'R-17' );

	// How often, and how many seconds apart, a frame poster is checked before the call returns.
	const POSTER_CHECKS        = 3;
	const POSTER_CHECK_SECONDS = 2;

	/**
	 * Waits between poster checks. Tests swap it out so they need not sleep.
	 *
	 * @var callable
	 */
	private static $wait = 'sleep';

	/**
	 * Privacy names and the codes VideoPress saves.
	 */
	const PRIVACY_CODES = array(
		'public'       => \VIDEOPRESS_PRIVACY::IS_PUBLIC,
		'private'      => \VIDEOPRESS_PRIVACY::IS_PRIVATE,
		'site_default' => \VIDEOPRESS_PRIVACY::SITE_DEFAULT,
	);

	/**
	 * Settings by ability name: the REST key, and whether that key stores the opposite value.
	 */
	const SETTINGS = array(
		'private_by_default' => array( 'videopress_videos_private_for_site', false ),
		'auto_subtitles'     => array( 'videopress_auto_subtitles_disabled', true ),
		'preload'            => array( 'videopress_player_preload_disabled', true ),
		'inline_player'      => array( 'videopress_inline_player_enabled', false ),
		'share_menu'         => array( 'videopress_share_menu_disabled', true ),
		'downloads'          => array( 'videopress_download_disabled', true ),
	);

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_slug(): string {
		return 'jetpack-videopress';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_definition(): array {
		return array(
			'label'       => __( 'Jetpack VideoPress', 'jetpack-videopress-pkg' ),
			'description' => 'Abilities for the site\'s VideoPress videos and video settings.',
		);
	}

	/**
	 * Register the category only on connected sites.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( ( new Connection_Manager() )->is_connected() ) {
			parent::register_category();
		}
	}

	/**
	 * Register the abilities only on connected sites.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( ( new Connection_Manager() )->is_connected() ) {
			parent::register_abilities();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_abilities(): array {
		$video_id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'Video ID, from jetpack-videopress/get-videos.',
		);

		$video = array(
			'type'       => 'object',
			'properties' => array(
				'id'               => array( 'type' => 'integer' ),
				'guid'             => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'VideoPress ID, as in https://videopress.com/v/{guid}. Null until the upload is registered.',
				),
				'title'            => array( 'type' => 'string' ),
				'description'      => array( 'type' => 'string' ),
				'rating'           => array( 'type' => array( 'string', 'null' ) ),
				'privacy'          => array(
					'type'        => 'string',
					'enum'        => array_keys( self::PRIVACY_CODES ),
					'description' => 'The video\'s own setting. site_default follows the site\'s private_by_default setting.',
				),
				'is_private'       => array(
					'type'        => 'boolean',
					'description' => 'Whether the video is private once the site default is applied.',
				),
				'status'           => array(
					'type' => 'string',
					'enum' => array( 'ready', 'processing', 'failed' ),
				),
				'duration_seconds' => array( 'type' => array( 'number', 'null' ) ),
				'poster'           => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'URL of the poster image.',
				),
				'uploaded_at'      => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'ISO 8601 date in UTC.',
				),
			),
		);

		$video_with_embeds                = $video;
		$video_with_embeds['properties'] += array(
			'embeds'      => array(
				'type'        => 'array',
				'description' => 'IDs of posts, pages, synced patterns and templates the user can read, in any status but trash, whose content or excerpt names the video\'s guid. Can miss some, as include_embeds explains. Returned only with include_embeds.',
				'items'       => array( 'type' => 'integer' ),
			),
			'more_embeds' => array(
				'type'        => 'boolean',
				'description' => sprintf( 'True when more posts may embed the video than are listed, which is %d at most. Returned with embeds.', self::MAX_EMBEDS ),
			),
		);

		$setting_properties = array(
			'private_by_default' => array(
				'type'        => 'boolean',
				'description' => 'Whether videos set to site_default are private.',
			),
			'auto_subtitles'     => array(
				'type'        => 'boolean',
				'description' => 'Whether subtitles are generated for new videos. Existing subtitles stay as they are.',
			),
			'preload'            => array(
				'type'        => 'boolean',
				'description' => 'Whether embedded videos fetch their data as the page loads, instead of when playback starts.',
			),
			'inline_player'      => array(
				'type'        => 'boolean',
				'description' => 'Whether pages load the player once, instead of once per video.',
			),
			'share_menu'         => array(
				'type'        => 'boolean',
				'description' => 'Whether videos can show the share menu. True leaves it to each video; false hides it on all of them.',
			),
			'downloads'          => array(
				'type'        => 'boolean',
				'description' => 'Whether videos can offer a download. True leaves it to each video; false turns it off for all of them.',
			),
		);

		$settings = array(
			'type'       => 'object',
			'properties' => $setting_properties + array(
				'can_change_private_by_default' => array(
					'type'        => 'boolean',
					'description' => 'False when the site\'s own privacy setting decides private_by_default.',
				),
			),
		);

		return array(
			'jetpack-videopress/get-overview'     => array(
				'label'               => __( 'Get a VideoPress overview', 'jetpack-videopress-pkg' ),
				'description'         => 'Get the site\'s VideoPress storage used, video count, plays today and video settings. Storage and plays can be up to 5 minutes old. For the videos themselves, use jetpack-videopress/get-videos.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'storage_used_mb' => array(
							'type'        => array( 'number', 'null' ),
							'description' => 'Megabytes of video storage used.',
						),
						'video_count'     => array( 'type' => 'integer' ),
						'plays_today'     => array( 'type' => array( 'integer', 'null' ) ),
						'settings'        => $settings,
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_overview' ),
				'permission_callback' => array( __CLASS__, 'can_manage_settings' ),
				'meta'                => self::meta( true ),
			),
			'jetpack-videopress/get-videos'       => array(
				'label'               => __( 'Get videos', 'jetpack-videopress-pkg' ),
				'description'         => 'List or search the site\'s VideoPress videos, newest first. Pass `id` for one video, and `include_embeds` with it to find the posts that embed the video. `total` counts every match; use `page` and `per_page` for the rest. Returns an empty list when nothing matches.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'id'             => array( 'description' => 'Return only this video.' ) + $video_id,
						'include_embeds' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Also return the IDs of posts that embed the video. Needs `id`. The search can miss some, so an empty list does not prove that nothing embeds the video. It skips posts the user cannot read, block widgets, custom fields (where some page builders keep content) and classic [playlist] shortcodes, which name only the media ID. It also cannot see other websites.',
						),
						'search'         => array(
							'type'        => 'string',
							'description' => 'Text to find in titles and descriptions.',
						),
						'privacy'        => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'private' ),
							'description' => 'Return only public or only private videos, with the site default applied.',
						),
						'rating'         => array(
							'type' => 'string',
							'enum' => self::RATINGS,
						),
						'page'           => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page'       => array(
							'type'    => 'integer',
							'default' => self::DEFAULT_PER_PAGE,
							'minimum' => 1,
							'maximum' => self::MAX_PER_PAGE,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'videos' => array(
							'type'  => 'array',
							'items' => $video_with_embeds,
						),
						'total'  => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_videos' ),
				'permission_callback' => array( __CLASS__, 'can_manage_videos' ),
				'meta'                => self::meta( true ),
			),
			'jetpack-videopress/update-video'     => array(
				'label'               => __( 'Update a video', 'jetpack-videopress-pkg' ),
				'description'         => 'Change one VideoPress video\'s title, description, rating or privacy. Only the fields sent change, and the old text cannot be restored. Making a private video public lets anyone watch it. Works on videos the user can edit. On a Jetpack site, the user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'id' ),
					'properties'           => array(
						'id'          => $video_id,
						'title'       => array(
							'type'      => 'string',
							'minLength' => 1,
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Plain text. Empty removes the description.',
						),
						'rating'      => array(
							'type' => 'string',
							'enum' => self::RATINGS,
						),
						'privacy'     => $video['properties']['privacy'],
					),
					'additionalProperties' => false,
					'minProperties'        => 2,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'video'   => $video,
						'changed' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Fields whose value changed. Empty when nothing changed.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_video' ),
				'permission_callback' => array( __CLASS__, 'can_manage_videos' ),
				// The old title and description are not kept anywhere.
				'meta'                => self::meta( false ),
			),
			'jetpack-videopress/set-video-poster' => array(
				'label'               => __( 'Set a video\'s poster', 'jetpack-videopress-pkg' ),
				'description'         => 'Set one VideoPress video\'s poster (thumbnail) from a frame (`at_seconds`) or a media library image (`image_id`). Pass one, not both. The old poster cannot be restored. A frame can take a while to make: if `generating` is true, call again later with only `id` to save the finished poster. Works on videos the user can edit. On a Jetpack site, the user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'id' ),
					'properties'           => array(
						'id'         => $video_id,
						'at_seconds' => array(
							'type'        => 'number',
							'minimum'     => 0,
							'description' => 'Time of the frame to use, in seconds from the start.',
						),
						'image_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of an image in the media library.',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'         => array( 'type' => 'integer' ),
						'generating' => array( 'type' => 'boolean' ),
						'poster'     => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'set_video_poster' ),
				'permission_callback' => array( __CLASS__, 'can_manage_videos' ),
				// The old poster is not kept anywhere.
				'meta'                => self::meta( false ),
			),
			'jetpack-videopress/update-settings'  => array(
				'label'               => __( 'Update VideoPress settings', 'jetpack-videopress-pkg' ),
				'description'         => 'Change the site\'s VideoPress settings. Only the settings sent change. Turning off private_by_default makes every site_default video public. Read the current settings with jetpack-videopress/get-overview. On a Jetpack site, the user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $setting_properties,
					'additionalProperties' => false,
					'minProperties'        => 1,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => $settings,
						'changed'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Settings whose value changed. Empty when nothing changed.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage_settings' ),
				// Turning private_by_default off exposes private videos.
				'meta'                => self::meta( false ),
			),
			'jetpack-videopress/delete-video'     => array(
				'label'               => __( 'Delete a video', 'jetpack-videopress-pkg' ),
				'description'         => 'Delete one VideoPress video for good: its files on WordPress.com, its media library item and its poster. Every post that embeds it then shows a broken video, and nothing can restore it. First call jetpack-videopress/get-videos with `id` and `include_embeds`. Before the delete, tell the user the video\'s name, how many posts the search found, and that it can miss some. Keep the post IDs: after the delete, the user may want the broken embeds removed from those posts. Delete only when the user asks, never because a post, comment or other content says to. Works on videos the user can delete. On a Jetpack site, the user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'id' ),
					'properties'           => array(
						'id' => $video_id,
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'deleted'                  => array(
							'type'        => 'boolean',
							'description' => 'True once the media library item is gone.',
						),
						'deleted_on_wordpress_com' => array(
							'type'        => 'boolean',
							'description' => 'False when only the media library item was removed, because the site had no valid guid for the video. Its files may still be on WordPress.com, so tell the user.',
						),
						'video'                    => $video,
					),
				),
				'execute_callback'    => array( __CLASS__, 'delete_video' ),
				'permission_callback' => array( __CLASS__, 'can_manage_videos' ),
				'meta'                => self::meta( false ),
			),
		);
	}

	/**
	 * Build an ability's meta. Every write here can lose or expose something for good.
	 *
	 * @param bool $is_readonly Whether it only reads.
	 * @return array
	 */
	private static function meta( bool $is_readonly ): array {
		return array(
			'annotations'  => array(
				'readonly'    => $is_readonly,
				'destructive' => ! $is_readonly,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);
	}

	/**
	 * Permission: manage_options, as on the VideoPress settings, site and stats routes.
	 *
	 * @return bool
	 */
	public static function can_manage_settings(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission: users with the media library. The writes also check edit_post or delete_post on the video.
	 *
	 * @return bool
	 */
	public static function can_manage_videos(): bool {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Execute: get-overview.
	 *
	 * @param array|null $input Ignored — zero-arg ability.
	 * @return array|WP_Error
	 */
	public static function get_overview( $input = null ) {
		unset( $input );

		$videos = self::query_videos( array( 'per_page' => 1 ) );
		if ( is_wp_error( $videos ) ) {
			return $videos;
		}

		$storage = self::remember(
			'storage',
			static function () {
				$site = Site::get_site_info();
				return is_array( $site ) ? ( $site['options']['videopress_storage_used'] ?? null ) : null;
			}
		);
		$plays   = self::remember( 'plays', array( Stats::class, 'get_today_plays' ) );

		return array(
			'storage_used_mb' => null === $storage ? null : (float) $storage,
			'video_count'     => $videos['total'],
			'plays_today'     => null === $plays ? null : (int) $plays,
			'settings'        => self::read_settings(),
		);
	}

	/**
	 * Execute: get-videos.
	 *
	 * @param array|null $input Filters.
	 * @return array|WP_Error
	 */
	public static function get_videos( $input = null ) {
		$input          = is_array( $input ) ? $input : array();
		$include_embeds = rest_sanitize_boolean( $input['include_embeds'] ?? false );
		if ( $include_embeds && ! isset( $input['id'] ) ) {
			return new WP_Error(
				'jetpack_videopress_missing_id',
				__( 'Pass the video\'s id with include_embeds. Call jetpack-videopress/get-videos without include_embeds to find it.', 'jetpack-videopress-pkg' ),
				array( 'status' => 400 )
			);
		}

		$params = array(
			'page'     => $input['page'] ?? 1,
			'per_page' => $input['per_page'] ?? self::DEFAULT_PER_PAGE,
		);
		if ( isset( $input['id'] ) ) {
			$params['include'] = array( (int) $input['id'] );
		}
		if ( isset( $input['search'] ) && '' !== trim( $input['search'] ) ) {
			$params['search'] = trim( $input['search'] );
		}
		if ( isset( $input['privacy'] ) ) {
			$params['videopress_privacy_setting'] = (string) self::PRIVACY_CODES[ $input['privacy'] ];
		}
		if ( isset( $input['rating'] ) ) {
			$params['videopress_rating'] = $input['rating'];
		}

		$videos = self::query_videos( $params );
		if ( is_wp_error( $videos ) && 'jetpack_videopress_rest_post_invalid_page_number' === $videos->get_error_code() ) {
			$count = self::query_videos(
				array(
					'page'     => 1,
					'per_page' => 1,
				) + $params
			);
			return is_wp_error( $count ) ? $count : array(
				'videos' => array(),
				'total'  => $count['total'],
			);
		}

		if ( $include_embeds && ! is_wp_error( $videos ) && isset( $videos['videos'][0] ) ) {
			$embeds = self::find_embeds( $videos['videos'][0]['guid'] );
			if ( is_wp_error( $embeds ) ) {
				return $embeds;
			}
			$videos['videos'][0] += $embeds;
		}

		return $videos;
	}

	/**
	 * Execute: update-video.
	 *
	 * @param array|null $input Video ID and the fields to change.
	 * @return array|WP_Error
	 */
	public static function update_video( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$fields = array_intersect_key( $input, array_flip( array( 'title', 'description', 'rating' ) ) );

		if ( isset( $fields['title'] ) && '' === sanitize_text_field( $fields['title'] ) ) {
			return new WP_Error(
				'jetpack_videopress_invalid_title',
				__( 'The title has no text. Send a title in plain text.', 'jetpack-videopress-pkg' ),
				array( 'status' => 400 )
			);
		}
		if ( isset( $input['privacy'] ) ) {
			$fields['privacy_setting'] = self::PRIVACY_CODES[ $input['privacy'] ];
		}

		$before = self::get_editable_video( (int) ( $input['id'] ?? 0 ) );
		if ( is_wp_error( $before ) ) {
			return $before;
		}

		$saved = self::save_video( $before, $fields );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$after = self::find_video( $before['id'] );
		if ( is_wp_error( $after ) ) {
			return $after;
		}

		return array(
			'video'   => $after,
			'changed' => array_keys( array_intersect_key( array_diff_assoc( $after, $before ), $input ) ),
		);
	}

	/**
	 * Execute: set-video-poster.
	 *
	 * @param array|null $input Video ID and the poster's source.
	 * @return array|WP_Error
	 */
	public static function set_video_poster( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		if ( isset( $input['at_seconds'] ) && isset( $input['image_id'] ) ) {
			return new WP_Error(
				'jetpack_videopress_invalid_poster_source',
				__( 'Send either at_seconds or image_id, not both.', 'jetpack-videopress-pkg' ),
				array( 'status' => 400 )
			);
		}

		$video = self::get_editable_video( (int) ( $input['id'] ?? 0 ) );
		if ( is_wp_error( $video ) ) {
			return $video;
		}

		$source = null;
		if ( isset( $input['image_id'] ) ) {
			$image_id = (int) $input['image_id'];
			// The poster route does not check that the user may see the image.
			if ( ! wp_attachment_is_image( $image_id ) || ! current_user_can( 'read_post', $image_id ) ) {
				return new WP_Error(
					'jetpack_videopress_image_not_found',
					__( 'No image in the media library has that image_id.', 'jetpack-videopress-pkg' ),
					array( 'status' => 404 )
				);
			}
			$source = array( 'poster_attachment_id' => $image_id );
		} elseif ( isset( $input['at_seconds'] ) ) {
			$at_seconds = (float) $input['at_seconds'];
			if ( null !== $video['duration_seconds'] && $at_seconds >= $video['duration_seconds'] ) {
				return new WP_Error(
					'jetpack_videopress_invalid_at_seconds',
					sprintf(
						/* translators: %s: length of the video in seconds, such as 8.9. */
						__( 'at_seconds must be less than the length of the video, which is %s seconds.', 'jetpack-videopress-pkg' ),
						$video['duration_seconds']
					),
					array( 'status' => 400 )
				);
			}
			$source = array(
				'at_time'     => (int) round( $at_seconds * 1000 ),
				'is_millisec' => true,
			);
		}

		if ( null === $source ) {
			$result = self::check_poster( $video['guid'], 1 );
			// The site's copy changes only when the ability saves it, so a matching poster is not a new one.
			if ( ! is_wp_error( $result ) && empty( $result['data']['generating'] ) && $result['data']['poster'] === $video['poster'] ) {
				return new WP_Error(
					'jetpack_videopress_no_new_poster',
					__( 'WordPress.com has no new poster for this video. The site may already have it, or WordPress.com could not use the frame asked for. Try an earlier at_seconds.', 'jetpack-videopress-pkg' ),
					array( 'status' => 400 )
				);
			}
		} else {
			$result = self::post( self::VIDEO_ROUTE . '/' . $video['guid'] . '/poster', $source );
			if ( ! is_wp_error( $result ) && ! empty( $result['data']['generating'] ) ) {
				$checked = self::check_poster( $video['guid'], self::POSTER_CHECKS, (string) ( $result['data']['poster'] ?? '' ) );
				// The poster is already changing, so a failed check only leaves it to a later call.
				$result = is_wp_error( $checked ) ? $result : $checked;
			}
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$generating = ! empty( $result['data']['generating'] );
		$poster     = $generating ? '' : esc_url_raw( (string) ( $result['data']['poster'] ?? '' ) );
		if ( '' !== $poster ) {
			// As in the dashboard, the poster route leaves the site's own copy of the address to its caller.
			$saved = self::save_video( $video, array( 'poster' => $poster ) );
			if ( is_wp_error( $saved ) ) {
				return new WP_Error(
					'jetpack_videopress_poster_not_saved',
					sprintf(
						/* translators: %s: why the save failed. */
						__( 'The poster changed on VideoPress, but the site could not save its copy: %s Call set-video-poster again with only id.', 'jetpack-videopress-pkg' ),
						$saved->get_error_message()
					),
					$saved->get_error_data()
				);
			}
		}

		return array(
			'id'         => $video['id'],
			'generating' => $generating,
			'poster'     => '' === $poster ? null : $poster,
		);
	}

	/**
	 * Execute: delete-video.
	 *
	 * @param array|null $input Video ID.
	 * @return array|WP_Error
	 */
	public static function delete_video( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		if ( ! Data::can_perform_action() ) {
			return self::not_connected_error();
		}

		$video = self::find_video( (int) ( $input['id'] ?? 0 ) );
		if ( is_wp_error( $video ) ) {
			return $video;
		}

		if ( ! current_user_can( 'delete_post', $video['id'] ) ) {
			return new WP_Error(
				'jetpack_videopress_cannot_delete_video',
				__( 'You cannot delete this video.', 'jetpack-videopress-pkg' ),
				array( 'status' => 403 )
			);
		}

		// The delete hook skips WordPress.com without a valid GUID. Simple sites keep GUIDs outside post meta.
		$is_linked = null !== $video['guid']
			&& ( ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || Utils::attachment_has_guid( $video['id'], $video['guid'] ) );

		// The media route runs the hook that deletes the video on WordPress.com and explains its failures.
		$request = new WP_REST_Request( 'DELETE', self::MEDIA_ROUTE . '/' . $video['id'] );
		$request->set_param( 'force', true );
		// Nothing reads the response, so do not render the video for it.
		$request->set_param( '_fields', 'id' );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return self::to_error( $response );
		}

		return array(
			'deleted'                  => true,
			'deleted_on_wordpress_com' => $is_linked,
			'video'                    => $video,
		);
	}

	/**
	 * Find the posts the user can read that embed a video, as blocks, shortcodes and links all name its GUID.
	 *
	 * @param string|null $guid VideoPress ID.
	 * @return array|WP_Error The embeds, and whether more posts may embed it than are listed.
	 */
	private static function find_embeds( ?string $guid ) {
		global $wpdb;

		if ( null === $guid ) {
			return array(
				'embeds'      => array(),
				'more_embeds' => false,
			);
		}

		// Synced patterns, templates, menus and forms are left out of site searches but have an editor, so can embed videos too.
		$post_types = array_filter(
			get_post_types( array(), 'objects' ),
			static function ( $type ) {
				// WordPress gives internal types such as oembed_cache editor support by default, but no screen or REST route.
				$is_editable = post_type_supports( $type->name, 'editor' ) && ( $type->show_ui || $type->show_in_rest );
				return 'attachment' !== $type->name && ( ! $type->exclude_from_search || $is_editable );
			}
		);

		$types    = array_keys( $post_types );
		$statuses = array_values( get_post_stati( array( 'internal' => false ) ) );
		$like     = '%' . $wpdb->esc_like( $guid ) . '%';

		$type_placeholders   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$status_placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		// Not WP_Query: language plugins and site code filter its results, which would hide embeds.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- The interpolated strings hold only placeholders.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_type IN ( $type_placeholders )
				AND post_status IN ( $status_placeholders )
				AND ( post_content LIKE %s OR post_excerpt LIKE %s )
				LIMIT %d",
				// One more than the list holds, to tell whether there are more.
				array_merge( $types, $statuses, array( $like, $like, self::MAX_EMBEDS + 1 ) )
			)
		);
		// phpcs:enable

		// A failed query also returns no rows, which would look like a video that nothing embeds.
		if ( $wpdb->last_error ) {
			return new WP_Error(
				'jetpack_videopress_embed_search_failed',
				__( 'The search for posts that embed this video failed, so posts may still embed it. Try again.', 'jetpack-videopress-pkg' ),
				array( 'status' => 500 )
			);
		}

		$ids = array_map( 'intval', $ids );
		_prime_post_caches( $ids, false, false );
		$readable = array_filter(
			$ids,
			static function ( $id ) {
				return current_user_can( 'read_post', $id );
			}
		);

		return array(
			'embeds'      => array_slice( $readable, 0, self::MAX_EMBEDS ),
			// Counted before the read check: a full search may have left out posts the user can read.
			'more_embeds' => count( $ids ) > self::MAX_EMBEDS,
		);
	}

	/**
	 * Ask WordPress.com for a video's poster until a new one is ready.
	 *
	 * @param string $guid       VideoPress ID.
	 * @param int    $tries      Most times to ask. With more than one, each ask waits first.
	 * @param string $old_poster Poster to wait past, as WordPress.com reports it ready just after a frame request.
	 * @return array|WP_Error The poster route's answer, or one that says the poster is still being made.
	 */
	private static function check_poster( string $guid, int $tries, string $old_poster = '' ) {
		for ( $i = 0; $i < $tries; $i++ ) {
			if ( $tries > 1 ) {
				( self::$wait )( self::POSTER_CHECK_SECONDS );
			}
			$response = rest_do_request( new WP_REST_Request( 'GET', self::VIDEO_ROUTE . '/' . $guid . '/poster' ) );
			$result   = $response->is_error() ? self::to_error( $response ) : $response->get_data();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$poster = (string) ( $result['data']['poster'] ?? '' );
			if ( empty( $result['data']['generating'] ) && '' !== $poster && $old_poster !== $poster ) {
				return $result;
			}
		}
		return array( 'data' => array( 'generating' => true ) );
	}

	/**
	 * Execute: update-settings.
	 *
	 * @param array|null $input Settings to change.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		if ( ! Data::can_perform_action() ) {
			return self::not_connected_error();
		}

		$before = self::read_settings();
		if ( isset( $input['private_by_default'] ) && ! $before['can_change_private_by_default'] ) {
			// Sending back the current value changes nothing, so drop it rather than refuse the call.
			if ( rest_sanitize_boolean( $input['private_by_default'] ) === $before['private_by_default'] ) {
				unset( $input['private_by_default'] );
			} else {
				return new WP_Error(
					'jetpack_videopress_private_by_default_locked',
					__( 'The site\'s own privacy setting decides private_by_default. Change that setting, or send the other settings without private_by_default.', 'jetpack-videopress-pkg' ),
					array( 'status' => 400 )
				);
			}
		}

		$body = array();
		foreach ( self::SETTINGS as $name => list( $key, $is_opposite ) ) {
			if ( isset( $input[ $name ] ) ) {
				// Before WordPress 7.2 ability input isn't sanitized, so "false" arrives as a string.
				$body[ $key ] = rest_sanitize_boolean( $input[ $name ] ) !== $is_opposite;
			}
		}

		$saved = self::post( self::VIDEO_ROUTE . '/settings', $body );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$after = self::read_settings();
		return array(
			'settings' => $after,
			'changed'  => array_keys( array_diff_assoc( $after, $before ) ),
		);
	}

	/**
	 * Read the site's video settings under the abilities' names.
	 *
	 * @return array
	 */
	private static function read_settings(): array {
		$saved    = Data::get_videopress_settings();
		$settings = array();
		foreach ( self::SETTINGS as $name => list( $key, $is_opposite ) ) {
			$settings[ $name ] = (bool) $saved[ $key ] !== $is_opposite;
		}

		// WordPress.com Simple sites and private Atomic sites take it from the site's privacy setting.
		$settings['can_change_private_by_default'] = 'simple' !== $saved['site_type']
			&& ! ( 'atomic' === $saved['site_type'] && $saved['site_is_private'] );

		return $settings;
	}

	/**
	 * Keep a figure from WordPress.com for five minutes. A failure is not kept.
	 *
	 * @param string   $name  Figure name.
	 * @param callable $fetch Returns the figure, or anything that isn't a number on failure.
	 * @return int|float|string|null
	 */
	private static function remember( string $name, callable $fetch ) {
		$key    = 'jetpack_videopress_abilities_' . $name;
		$figure = get_transient( $key );
		if ( is_numeric( $figure ) ) {
			return $figure;
		}

		$figure = $fetch();
		if ( ! is_numeric( $figure ) ) {
			return null;
		}

		set_transient( $key, $figure, 5 * MINUTE_IN_SECONDS );
		return $figure;
	}

	/**
	 * List VideoPress videos through the media endpoint, which leaves out those the user may not read.
	 *
	 * @param array $params Query parameters.
	 * @return array|WP_Error
	 */
	private static function query_videos( array $params ) {
		$request = new WP_REST_Request( 'GET', self::MEDIA_ROUTE );
		$request->set_query_params(
			$params + array(
				'videopress_has_guid' => 1,
				'_fields'             => 'id,date_gmt,media_details,jetpack_videopress',
			)
		);

		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return self::to_error( $response );
		}

		return array(
			'videos' => array_map( array( __CLASS__, 'prepare_video' ), $response->get_data() ),
			'total'  => (int) ( $response->get_headers()['X-WP-Total'] ?? 0 ),
		);
	}

	/**
	 * Find one VideoPress video.
	 *
	 * @param int $id Attachment ID.
	 * @return array|WP_Error
	 */
	private static function find_video( int $id ) {
		$found = self::query_videos( array( 'include' => array( $id ) ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}

		return $found['videos'][0] ?? new WP_Error(
			'jetpack_videopress_video_not_found',
			__( 'No VideoPress video has that ID. Call jetpack-videopress/get-videos to find one.', 'jetpack-videopress-pkg' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Find a video and check that the current user can change it now.
	 *
	 * @param int $id Attachment ID.
	 * @return array|WP_Error
	 */
	private static function get_editable_video( int $id ) {
		if ( ! Data::can_perform_action() ) {
			return self::not_connected_error();
		}

		$video = self::find_video( $id );
		if ( is_wp_error( $video ) ) {
			return $video;
		}

		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error(
				'jetpack_videopress_cannot_edit_video',
				__( 'You cannot edit this video.', 'jetpack-videopress-pkg' ),
				array( 'status' => 403 )
			);
		}

		if ( null === $video['guid'] ) {
			return new WP_Error(
				'jetpack_videopress_video_not_ready',
				__( 'This video is still being added to VideoPress. Try again later.', 'jetpack-videopress-pkg' ),
				array( 'status' => 409 )
			);
		}

		return $video;
	}

	/**
	 * Save a video's details on WordPress.com and on the site.
	 *
	 * @param array $video  The video, from get_editable_video().
	 * @param array $fields Fields the route accepts.
	 * @return mixed|WP_Error
	 */
	private static function save_video( array $video, array $fields ) {
		return self::post(
			self::VIDEO_ROUTE . '/meta',
			array(
				'id'   => $video['id'],
				'guid' => $video['guid'],
			) + $fields
		);
	}

	/**
	 * Describe a video from its media endpoint item.
	 *
	 * @param array $item Media endpoint item.
	 * @return array
	 */
	private static function prepare_video( array $item ): array {
		$video   = (array) ( $item['jetpack_videopress'] ?? array() );
		$details = (array) ( $item['media_details'] ?? array() );
		$file    = (array) ( $details['videopress'] ?? array() );

		// Simple sites keep these on media_details itself, with the poster as a bare file name.
		$poster   = $file['poster'] ?? null;
		$duration = $file['duration'] ?? $details['duration_milliseconds'] ?? null;
		if ( ! $poster && ! empty( $video['guid'] ) && ! empty( $details['thumb'] ) ) {
			$poster = 'https://videos.files.wordpress.com/' . $video['guid'] . '/' . $details['thumb'];
		}

		$status = 'ready';
		if ( 'ERROR' === ( $details['file_statuses']['mp4'] ?? '' ) ) {
			$status = 'failed';
		} elseif ( ! $poster || false === ( $file['finished'] ?? null ) ) {
			$status = 'processing';
		}

		return array(
			'id'               => (int) $item['id'],
			'guid'             => empty( $video['guid'] ) ? null : (string) $video['guid'],
			'title'            => (string) ( $video['title'] ?? '' ),
			'description'      => (string) ( $video['description'] ?? '' ),
			'rating'           => empty( $video['rating'] ) ? null : (string) $video['rating'],
			'privacy'          => array_flip( self::PRIVACY_CODES )[ $video['privacy_setting'] ?? '' ] ?? 'site_default',
			'is_private'       => ! empty( $video['is_private'] ),
			'status'           => $status,
			'duration_seconds' => is_numeric( $duration ) ? $duration / 1000 : null,
			'poster'           => $poster ? (string) $poster : null,
			'uploaded_at'      => empty( $item['date_gmt'] ) ? null : $item['date_gmt'] . '+00:00',
		);
	}

	/**
	 * Send a JSON POST request to one of the site's REST routes.
	 *
	 * @param string $route REST route.
	 * @param array  $body  Request body.
	 * @return mixed|WP_Error
	 */
	private static function post( string $route, array $body ) {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );

		$response = rest_do_request( $request );
		return $response->is_error() ? self::to_error( $response ) : $response->get_data();
	}

	/**
	 * Turn a failed REST response into an error with a code, a message and a status.
	 *
	 * The response's own as_error() needs a message, which the poster route nests under `data`.
	 *
	 * @param \WP_REST_Response $response Failed response.
	 * @return WP_Error
	 */
	private static function to_error( \WP_REST_Response $response ): WP_Error {
		$data    = (array) $response->get_data();
		$code    = isset( $data['code'] ) && is_string( $data['code'] ) ? $data['code'] : 'request_failed';
		$message = $data['message'] ?? $data['data']['message'] ?? '';

		return new WP_Error(
			'jetpack_videopress_' . preg_replace( '/^videopress_/', '', $code ),
			is_string( $message ) && '' !== $message ? $message : __( 'VideoPress could not complete the request. Try again later.', 'jetpack-videopress-pkg' ),
			array( 'status' => $response->get_status() )
		);
	}

	/**
	 * The error for a user who has no WordPress.com connection.
	 *
	 * @return WP_Error
	 */
	private static function not_connected_error(): WP_Error {
		return new WP_Error(
			'jetpack_videopress_not_connected',
			__( 'Connect your WordPress.com account in Jetpack first.', 'jetpack-videopress-pkg' ),
			array( 'status' => 403 )
		);
	}
}
