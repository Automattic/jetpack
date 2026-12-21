<?php
/**
 * VideoPress Settings Endpoint
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Rest API class for fetching and setting site settings related to VideoPress.
 */
class VideoPress_Rest_Api_V1_Settings {
	/**
	 * User meta key recording that this user dismissed the first-run onboarding modal.
	 * Per user, so the dismissal holds in every browser (VIDP-424).
	 */
	const ONBOARDING_SEEN_META_KEY = 'videopress_onboarding_seen';

	/**
	 * Initializes the endpoints
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( static::class, 'register_rest_endpoints' ) );
	}

	/**
	 * Register the REST API routes.
	 *
	 * @return void
	 */
	public static function register_rest_endpoints() {
		register_rest_route(
			'videopress/v1',
			'settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( static::class, 'get_settings' ),
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( static::class, 'update_settings' ),
					'permission_callback' => function () {
						return Data::can_perform_action() && current_user_can( 'manage_options' );
					},
					'args'                => array(
						'videopress_videos_private_for_site' => array(
							'description' => __( 'If the VideoPress videos should be private by default', 'jetpack-videopress-pkg' ),
							'type'        => 'boolean',
						),
						'videopress_auto_subtitles_disabled' => array(
							'description' => __( 'If auto-generated subtitles should be skipped for new videos', 'jetpack-videopress-pkg' ),
							'type'        => 'boolean',
						),
						'videopress_player_preload_disabled' => array(
							'description' => __( 'If embedded players should wait for playback before preloading video data', 'jetpack-videopress-pkg' ),
							'type'        => 'boolean',
						),
						'videopress_inline_player_enabled' => array(
							'description' => __( 'If videos should render an inline player from one shared script instead of one frame per video', 'jetpack-videopress-pkg' ),
							'type'        => 'boolean',
						),
						'videopress_download_disabled'     => array(
							'description' => __( 'If downloads should be turned off for every video, overriding each video’s own setting', 'jetpack-videopress-pkg' ),
							'type'        => 'boolean',
						),
						'videopress_share_menu_disabled'   => array(
							'description' => __( 'If the share menu should be hidden on every video, overriding each video’s own setting', 'jetpack-videopress-pkg' ),
							'type'        => 'boolean',
						),
					),
				),
			)
		);

		// Writes only the caller's own user meta, so any logged-in user may call it.
		register_rest_route(
			'videopress/v1',
			'onboarding',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( static::class, 'update_onboarding_seen' ),
				'permission_callback' => function () {
					return is_user_logged_in();
				},
				'args'                => array(
					'seen' => array(
						'description' => __( 'Whether the current user has dismissed the VideoPress onboarding modal', 'jetpack-videopress-pkg' ),
						'type'        => 'boolean',
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * Records, or forgets, that the current user dismissed the onboarding modal.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public static function update_onboarding_seen( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$seen    = (bool) $request->get_param( 'seen' );

		if ( $seen ) {
			update_user_meta( $user_id, self::ONBOARDING_SEEN_META_KEY, true );
		} else {
			delete_user_meta( $user_id, self::ONBOARDING_SEEN_META_KEY );
		}

		return rest_ensure_response( array( 'seen' => $seen ) );
	}

	/**
	 * Returns the value of the VideoPress settings.
	 *
	 * @return WP_Rest_Response - The response object.
	 */
	public static function get_settings() {
		$has_connected_owner = Data::has_connected_owner();
		if ( ! $has_connected_owner ) {
			return rest_ensure_response(
				new WP_Error(
					'owner_not_connected',
					'User not connected.',
					array(
						'code'        => 503,
						'connect_url' => Admin_UI::get_admin_page_url(),
					)
				)
			);
		}

		$blog_id = Data::get_blog_id();
		if ( ! $blog_id ) {
			return rest_ensure_response(
				new WP_Error( 'site_not_registered', 'Site not registered.', 503 )
			);
		}

		$status = 200;
		$data   = Data::get_videopress_settings();

		return rest_ensure_response(
			new WP_REST_Response( $data, $status )
		);
	}

	/**
	 * Updates the value of the VideoPress settings when a new value
	 * is present on the request body.
	 *
	 * @param WP_REST_Request $request the request object.
	 * @return WP_Rest_Response - The response object.
	 */
	public static function update_settings( $request ) {
		$has_connected_owner = Data::has_connected_owner();
		if ( ! $has_connected_owner ) {
			return rest_ensure_response(
				new WP_Error(
					'owner_not_connected',
					'User not connected.',
					array(
						'code'        => 503,
						'connect_url' => Admin_UI::get_admin_page_url(),
					)
				)
			);
		}

		$blog_id = Data::get_blog_id();
		if ( ! $blog_id ) {
			return rest_ensure_response(
				new WP_Error( 'site_not_registered', 'Site not registered.', 503 )
			);
		}

		$private_for_site        = $request->get_param( 'videopress_videos_private_for_site' );
		$auto_subtitles_disabled = $request->get_param( 'videopress_auto_subtitles_disabled' );
		$player_preload_disabled = $request->get_param( 'videopress_player_preload_disabled' );
		$inline_player_enabled   = $request->get_param( 'videopress_inline_player_enabled' );
		$download_disabled       = $request->get_param( 'videopress_download_disabled' );
		$share_menu_disabled     = $request->get_param( 'videopress_share_menu_disabled' );

		if ( null !== $private_for_site ) {
			update_option( 'videopress_private_enabled_for_site', $private_for_site );
		}

		if ( null !== $auto_subtitles_disabled ) {
			update_option( 'videopress_auto_subtitles_disabled', $auto_subtitles_disabled );
		}

		if ( null !== $player_preload_disabled ) {
			update_option( 'videopress_player_preload_disabled', $player_preload_disabled );
		}

		if ( null !== $inline_player_enabled ) {
			update_option( 'videopress_inline_player_enabled', $inline_player_enabled );
		}

		if ( null !== $download_disabled ) {
			update_option( 'videopress_download_disabled', $download_disabled );
		}

		if ( null !== $share_menu_disabled ) {
			update_option( 'videopress_share_menu_disabled', $share_menu_disabled );
		}

		return rest_ensure_response(
			array(
				'code'    => 'success',
				'message' => __( 'VideoPress settings updated successfully.', 'jetpack-videopress-pkg' ),
				'data'    => 200,
			)
		);
	}
}
