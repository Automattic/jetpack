<?php
/**
 * REST API endpoint for the External Media.
 *
 * @package automattic/jetpack
 * @since 8.7.0
 */

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\IP\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

require_once dirname( __DIR__, 2 ) . '/class-jetpack-upload-limits.php';

/**
 * External Media helper API.
 *
 * @since 8.7.0
 */
class WPCOM_REST_API_V2_Endpoint_External_Media extends WP_REST_Controller {

	/**
	 * Maximum number of redirect hops to follow when downloading a media file.
	 *
	 * Matches WordPress's default `redirection` limit, so media URLs that redirect
	 * to a CDN keep resolving exactly as before.
	 *
	 * @var int
	 */
	const MAX_REDIRECTS = 5;

	/**
	 * Seconds a media download may take, redirects included.
	 *
	 * @var int
	 */
	const DOWNLOAD_TIMEOUT = 300;

	/**
	 * Media argument schema for /copy endpoint.
	 *
	 * @var array
	 */
	public $media_schema = array(
		'type'  => 'array',
		'items' => array(
			'type'       => 'object',
			'required'   => true,
			'properties' => array(
				'caption' => array(
					'type' => 'string',
				),
				'guid'    => array(
					'type'       => 'object',
					'properties' => array(
						'caption' => array(
							'type' => 'string',
						),
						'name'    => array(
							'type' => 'string',
						),
						'title'   => array(
							'type' => 'string',
						),
						'url'     => array(
							'format' => 'uri',
							'type'   => 'string',
						),
					),
				),
				'title'   => array(
					'type' => 'string',
				),
				'meta'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'vertical_id'   => array(
							'type'   => 'string',
							'format' => 'text-field',
						),
						'pexels_object' => array(
							'type' => 'object',
						),
					),
				),
			),
		),
	);

	/**
	 * Service regex.
	 *
	 * @var string
	 */
	private static $services_regex = '(?P<service>google_photos|openverse|pexels)';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'wpcom/v2';
		$this->rest_base = 'external-media';

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes for external media.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/list/' . self::$services_regex,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_external_media' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'search'      => array(
						'description' => __( 'Media collection search term.', 'jetpack' ),
						'type'        => 'string',
					),
					'number'      => array(
						'description' => __( 'Number of media items in the request', 'jetpack' ),
						'type'        => 'number',
						'default'     => 20,
					),
					'path'        => array(
						'type' => 'string',
					),
					'page_handle' => array(
						'type' => 'string',
					),
					'session_id'  => array(
						'description' => __( 'Session id of a service, currently only Google Photos Picker', 'jetpack' ),
						'type'        => 'string',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$this->rest_base . '/copy/' . self::$services_regex,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'copy_external_media' ),
				'permission_callback' => array( $this, 'create_item_permissions_check' ),
				'args'                => array(
					'media'        => array(
						'description'       => __( 'Media data to copy.', 'jetpack' ),
						'items'             => $this->media_schema,
						'required'          => true,
						'type'              => 'array',
						'sanitize_callback' => array( $this, 'sanitize_media' ),
						'validate_callback' => array( $this, 'validate_media' ),
					),
					'post_id'      => array(
						'description' => __( 'The post ID to attach the upload to.', 'jetpack' ),
						'type'        => 'number',
						'minimum'     => 0,
					),
					'should_proxy' => array(
						'description' => __( 'Whether to proxy the media request.', 'jetpack' ),
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$this->rest_base . '/connection/(?P<service>google_photos)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_connection_details' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			$this->namespace,
			$this->rest_base . '/connection/(?P<service>google_photos)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_connection' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		register_rest_route(
			$this->namespace,
			$this->rest_base . '/connection/(?P<service>google_photos)/picker_status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_picker_status' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		// Add new session route, currently for Google Photos Picker only
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/session/(?P<service>google_photos)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_session' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		// Get new session route, currently for Google Photos Picker only
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/session/(?P<service>google_photos)/(?P<session_id>.*)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_session' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		// Delete session route, currently for Google Photos Picker only
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/session/(?P<service>google_photos)/(?P<session_id>.*)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_session' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		// Add new proxy route for media files
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/proxy/(?P<service>google_photos)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'proxy_media_request' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'url' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * Checks if a given request has access to external media libraries.
	 */
	public function permission_callback() {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Checks if a given request has access to create an attachment.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True if the request has access to create items, WP_Error object otherwise.
	 */
	public function create_item_permissions_check( $request ) {
		if ( ! empty( $request['id'] ) ) {
			return new WP_Error(
				'rest_post_exists',
				__( 'Cannot create existing post.', 'jetpack' ),
				array( 'status' => 400 )
			);
		}

		$post_type = get_post_type_object( 'attachment' );

		if ( ! current_user_can( $post_type->cap->create_posts ) ) {
			return new WP_Error(
				'rest_cannot_create',
				__( 'Sorry, you are not allowed to create posts as this user.', 'jetpack' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error(
				'rest_cannot_create',
				__( 'Sorry, you are not allowed to upload media on this site.', 'jetpack' ),
				array( 'status' => 400 )
			);
		}

		// Attaching media to a post requires the ability to edit that post, mirroring
		// WP_REST_Attachments_Controller::create_item_permissions_check(). Without this
		// check any user with upload_files could parent an attachment to a post they
		// cannot edit.
		$post_id = (int) $request->get_param( 'post_id' );
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error(
				'rest_cannot_edit',
				__( 'Sorry, you are not allowed to upload media to this post.', 'jetpack' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Sanitization callback for media parameter.
	 *
	 * @param array $param Media parameter.
	 * @return true|\WP_Error
	 */
	public function sanitize_media( $param ) {
		$param = $this->prepare_media_param( $param );

		return rest_sanitize_value_from_schema( $param, $this->media_schema );
	}

	/**
	 * Validation callback for media parameter.
	 *
	 * @param array $param Media parameter.
	 * @return true|\WP_Error
	 */
	public function validate_media( $param ) {
		$param = $this->prepare_media_param( $param );

		return rest_validate_value_from_schema( $param, $this->media_schema, 'media' );
	}

	/**
	 * Decodes guid json and sets parameter defaults.
	 *
	 * @param mixed $param Media parameter.
	 * @return mixed
	 */
	private function prepare_media_param( $param ) {
		// Leave malformed input untouched so schema validation can reject it.
		if ( ! is_array( $param ) ) {
			return $param;
		}

		foreach ( $param as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( ! empty( $item['guid'] ) && is_string( $item['guid'] ) ) {
				$param[ $key ]['guid'] = json_decode( $item['guid'], true );
			}

			if ( empty( $param[ $key ]['caption'] ) ) {
				$param[ $key ]['caption'] = '';
			}
			if ( empty( $param[ $key ]['title'] ) ) {
				$param[ $key ]['title'] = '';
			}
		}

		return $param;
	}

	/**
	 * Retrieves media items from external libraries.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 */
	public function get_external_media( \WP_REST_Request $request ) {
		$params     = $request->get_params();
		$wpcom_path = sprintf( '/meta/external-media/%s', rawurlencode( $params['service'] ) );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$request = new \WP_REST_Request( 'GET', '/' . $this->namespace . $wpcom_path );
			$request->set_query_params( $params );

			return rest_do_request( $request );
		}

		// Build query string to pass to wpcom endpoint.
		$service_args = array_filter(
			$params,
			function ( $key ) {
				return in_array( $key, array( 'search', 'number', 'path', 'page_handle', 'session_id' ), true );
			},
			ARRAY_FILTER_USE_KEY
		);
		if ( ! empty( $service_args ) ) {
			$wpcom_path .= '?' . http_build_query( $service_args );
		}

		$response = Client::wpcom_json_api_request_as_user( $wpcom_path );

		switch ( wp_remote_retrieve_response_code( $response ) ) {
			case 200:
				$response = json_decode( wp_remote_retrieve_body( $response ), true );
				break;

			case 401:
				$response = new WP_Error(
					'authorization_required',
					__( 'You are not connected to that service.', 'jetpack' ),
					array( 'status' => 403 )
				);
				break;

			case 403:
				$error    = json_decode( wp_remote_retrieve_body( $response ) );
				$response = new WP_Error( $error->code, $error->message, $error->data );
				break;

			default:
				if ( is_wp_error( $response ) ) {
					$response->add_data( array( 'status' => 400 ) );
					break;
				}
				$response = new WP_Error(
					'rest_request_error',
					__( 'An unknown error has occurred. Please try again later.', 'jetpack' ),
					array( 'status' => wp_remote_retrieve_response_code( $response ) )
				);
		}

		return $response;
	}

	/**
	 * Saves an external media item to the media library.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 **/
	public function copy_external_media( \WP_REST_Request $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$post_id      = (int) $request->get_param( 'post_id' );
		$should_proxy = $request->get_param( 'should_proxy' );
		$service      = rawurlencode( $request->get_param( 'service' ) );

		// Fail closed: never parent an attachment to a post the caller cannot edit,
		// even if a future change lets an unauthorized request reach this handler.
		// The permission callback already rejects such requests with a 403.
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			$post_id = 0;
		}

		$responses = array();

		foreach ( $request->get_param( 'media' ) as $item ) {
			$space_check = Jetpack_Upload_Limits::check_space_left();
			if ( is_wp_error( $space_check ) ) {
				$responses[] = $space_check;
				continue;
			}

			// Download file to temp dir.
			if ( $should_proxy ) {
				$wpcom_path   = sprintf( '/meta/external-media/proxy/%s', $service );
				$wpcom_path  .= '?url=' . rawurlencode( $item['guid']['url'] );
				$download_url = wp_tempnam();
				$response     = Client::wpcom_json_api_request_as_user(
					$wpcom_path,
					'2',
					array(
						'method' => 'POST',
					)
				);

				if ( is_wp_error( $response ) ) {
					wp_delete_file( $download_url );
					$responses[] = $response;
					continue;
				}
				$wp_filesystem = $this->get_wp_filesystem();
				$written       = $wp_filesystem->put_contents( $download_url, wp_remote_retrieve_body( $response ) );

				if ( false === $written ) {
					wp_delete_file( $download_url );
					$responses[] = new WP_Error(
						'rest_upload_error',
						__( 'Could not download media file.', 'jetpack' ),
						array( 'status' => 400 )
					);
					continue;
				}
			} else {
				$download_url = $this->get_download_url( $item['guid'] );
			}

			if ( is_wp_error( $download_url ) ) {
				$responses[] = $download_url;
				continue;
			}

			$id = $this->sideload_media( $item['guid']['name'], $download_url, $post_id );
			if ( is_wp_error( $id ) ) {
				$responses[] = $id;
				continue;
			}

			$this->update_attachment_meta( $id, $item );

			// Add attachment data or WP_Error.
			$responses[] = $this->get_attachment_data( $id, $item );
		}

		return $responses;
	}

	/**
	 * Gets connection authorization details.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 */
	public function get_connection_details( \WP_REST_Request $request ) {
		$service = $request->get_param( 'service' );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$wpcom_path       = sprintf( '/meta/external-media/connection/%s', rawurlencode( $service ) );
			$internal_request = new \WP_REST_Request( 'GET', '/' . $this->namespace . $wpcom_path );
			$internal_request->set_query_params( $request->get_params() );

			return rest_do_request( $internal_request );
		}

		$site_id = Manager::get_site_id();
		if ( is_wp_error( $site_id ) ) {
			return $site_id;
		}

		$path     = sprintf( '/sites/%d/external-services', $site_id );
		$response = Client::wpcom_json_api_request_as_user( $path );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ) );
		if ( ! property_exists( $body, 'services' ) || ! property_exists( $body->services, $service ) ) {
			return new WP_Error(
				'bad_request',
				__( 'An error occurred. Please try again later.', 'jetpack' ),
				array( 'status' => 400 )
			);
		}

		return $body->services->{ $service };
	}

	/**
	 * Deletes a Google Photos connection.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return array|WP_Error|WP_REST_Response
	 */
	public function delete_connection( WP_REST_Request $request ) {
		$service    = rawurlencode( $request->get_param( 'service' ) );
		$wpcom_path = sprintf( '/meta/external-media/connection/%s', $service );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$internal_request = new WP_REST_Request( 'DELETE', '/' . $this->namespace . $wpcom_path );
			$internal_request->set_query_params( $request->get_params() );

			return rest_do_request( $internal_request );
		}

		$response = Client::wpcom_json_api_request_as_user(
			$wpcom_path,
			'2',
			array(
				'method' => 'DELETE',
			)
		);

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Gets Google Photos Picker enabled Status.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 */
	public function get_picker_status( \WP_REST_Request $request ) {
		$service    = $request->get_param( 'service' );
		$wpcom_path = sprintf( '/meta/external-media/connection/%s/picker_status', rawurlencode( $service ) );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$internal_request = new \WP_REST_Request( 'GET', '/' . $this->namespace . $wpcom_path );
			$internal_request->set_query_params( $request->get_params() );

			return rest_do_request( $internal_request );
		}

		$response = Client::wpcom_json_api_request_as_user(
			$wpcom_path,
			'2',
			array(
				'method' => 'GET',
			)
		);

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Creates a new session for a service.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 */
	public function create_session( \WP_REST_Request $request ) {
		$service    = $request->get_param( 'service' );
		$wpcom_path = sprintf( '/meta/external-media/session/%s', rawurlencode( $service ) );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$internal_request = new \WP_REST_Request( 'POST', '/' . $this->namespace . $wpcom_path );
			$internal_request->set_query_params( $request->get_params() );

			return rest_do_request( $internal_request );
		}

		$response = Client::wpcom_json_api_request_as_user(
			$wpcom_path,
			'2',
			array(
				'method' => 'POST',
			)
		);

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Gets a session for a service.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 */
	public function get_session( \WP_REST_Request $request ) {
		$service    = $request->get_param( 'service' );
		$session_id = $request->get_param( 'session_id' );
		$wpcom_path = sprintf( '/meta/external-media/session/%s/%s', rawurlencode( $service ), rawurlencode( $session_id ) );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$internal_request = new \WP_REST_Request( 'GET', '/' . $this->namespace . $wpcom_path );
			$internal_request->set_query_params( $request->get_params() );

			return rest_do_request( $internal_request );
		}

		$response = Client::wpcom_json_api_request_as_user(
			$wpcom_path,
			'2',
			array(
				'method' => 'GET',
			)
		);

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Deletes a session for a service.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 * @return array|\WP_Error|mixed
	 */
	public function delete_session( \WP_REST_Request $request ) {
		$service    = $request->get_param( 'service' );
		$session_id = $request->get_param( 'session_id' );
		$wpcom_path = sprintf( '/meta/external-media/session/%s/%s', rawurlencode( $service ), rawurlencode( $session_id ) );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$internal_request = new \WP_REST_Request( 'DELETE', '/' . $this->namespace . $wpcom_path );
			$internal_request->set_query_params( $request->get_params() );

			return rest_do_request( $internal_request );
		}

		$response = Client::wpcom_json_api_request_as_user(
			$wpcom_path,
			'2',
			array(
				'method' => 'DELETE',
			)
		);

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Proxies media requests with proper authorization headers
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error|array Response object or WP_Error.
	 */
	public function proxy_media_request( $request ) {
		$params     = $request->get_params();
		$service    = rawurlencode( $request->get_param( 'service' ) );
		$wpcom_path = sprintf( '/meta/external-media/proxy/%s', $service );

		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$request = new \WP_REST_Request( 'POST', '/' . $this->namespace . $wpcom_path );
			$request->set_query_params( $params );

			return rest_do_request( $request );

		} else {
			// Build query string to pass to wpcom endpoint.
			$service_args = array_filter(
				$params,
				function ( $key ) {
					return in_array( $key, array( 'url' ), true );
				},
				ARRAY_FILTER_USE_KEY
			);

			if ( ! empty( $service_args ) ) {
				$wpcom_path .= '?' . http_build_query( $service_args );
			}

			$response = Client::wpcom_json_api_request_as_user(
				$wpcom_path,
				'2',
				array(
					'method' => 'POST',
				)
			);

			$status_code = wp_remote_retrieve_response_code( $response );
			$headers     = wp_remote_retrieve_headers( $response );
			$body        = wp_remote_retrieve_body( $response );

			// For non-200 responses, parse and return JSON error
			if ( $status_code !== 200 ) {
				$error_data = json_decode( $body, true );
				return new \WP_REST_Response( $error_data, $status_code );
			}
		}

		// Return binary content directly
		$valid_headers = array(
			'content-type',
			'content-length',
			'content-disposition',
		);
		// Set content headers
		foreach ( $valid_headers as $header ) {
			if ( ! empty( $headers[ $header ] ) ) {
				header( ucwords( $header, '-' ) . ': ' . $headers[ $header ] );
			}
		}

		// Set cache headers
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Media binary data
		echo $body;
		exit( 0 );
	}

	/**
	 * Downloads a remote media file into a temporary file for sideloading.
	 *
	 * The URL is checked against Utils::url_is_public() before the fetch and again
	 * on every redirect hop, the same rule the resolve-redirect endpoint applies.
	 *
	 * The remote file is streamed into a randomly-named temporary file created by
	 * wp_tempnam(). The caller-supplied name is never used for the temporary file
	 * itself; it is only applied — and validated by WordPress — later, when the
	 * completed download is handed to media_handle_sideload(). This prevents a
	 * crafted name from controlling the physical path or extension of the file
	 * written to disk.
	 *
	 * @param array $guid Media information.
	 * @return string|\WP_Error Path to the downloaded temporary file, or WP_Error on failure.
	 */
	public function get_download_url( $guid ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$url = isset( $guid['url'] ) && is_string( $guid['url'] ) ? $guid['url'] : '';

		if ( ! $this->url_is_public( $url ) ) {
			return $this->download_failed_error();
		}

		$tmp_name = wp_tempnam();
		if ( ! $tmp_name ) {
			return new WP_Error(
				'rest_upload_error',
				__( 'Could not create a temporary file.', 'jetpack' ),
				array( 'status' => 500 )
			);
		}

		$result = $this->stream_to_temp_file( $url, $tmp_name );

		if ( is_wp_error( $result ) ) {
			wp_delete_file( $tmp_name );
		}

		return $result;
	}

	/**
	 * Streams an already-validated URL into a temporary file, following redirects.
	 *
	 * Each hop is fetched with `redirection => 0` and re-checked with
	 * Utils::url_is_public() before the next request. The caller owns $tmp_name and
	 * deletes it when this returns an error.
	 *
	 * @param string $url      Validated URL to download.
	 * @param string $tmp_name Path of the temporary file to stream into.
	 * @return string|\WP_Error $tmp_name on success, WP_Error on failure.
	 */
	private function stream_to_temp_file( $url, $tmp_name ) {
		// One budget for the whole chain: WordPress used to apply the timeout across
		// the redirects it followed itself, and following them here must not multiply
		// how long a single import can hold a request open.
		$deadline = microtime( true ) + self::DOWNLOAD_TIMEOUT;

		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$remaining = (int) ceil( $deadline - microtime( true ) );
			if ( $remaining < 1 ) {
				return $this->download_failed_error();
			}

			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => $remaining,
					'stream'              => true,
					'filename'            => $tmp_name,
					// Do not let WordPress follow redirects for us; we validate each hop first.
					'redirection'         => 0,
					'limit_response_size' => Jetpack_Upload_Limits::get_download_limit(),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $this->download_failed_error();
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( $status < 300 || $status >= 400 ) {
				return 200 === $status ? $tmp_name : $this->download_failed_error();
			}

			// Budget exhausted: stop before validating a destination we will never fetch.
			if ( self::MAX_REDIRECTS === $hop ) {
				break;
			}

			$location = wp_remote_retrieve_header( $response, 'location' );

			// Multiple Location headers: follow the last, as core does.
			if ( is_array( $location ) ) {
				$location = end( $location );
			}

			// Location may be relative; resolve it against the current URL.
			$next_url = is_string( $location ) && '' !== $location
				? WP_Http::make_absolute_url( $location, $url )
				: '';

			if ( ! is_string( $next_url ) || ! $this->url_is_public( $next_url ) ) {
				return $this->download_failed_error();
			}

			$url = $next_url;
		}

		return $this->download_failed_error();
	}

	/**
	 * Checks whether a URL is a public destination for a media download.
	 *
	 * An older jetpack-ip without url_is_public() may win the autoloader; that case
	 * falls back to core's check, the same one wp_safe_remote_get() applies.
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	private function url_is_public( $url ) {
		if ( method_exists( Utils::class, 'url_is_public' ) ) {
			return Utils::url_is_public( $url );
		}

		return (bool) wp_http_validate_url( $url );
	}

	/**
	 * Builds the WP_Error returned when a media file cannot be downloaded.
	 *
	 * Every failed download shares this one generic error.
	 *
	 * @return WP_Error
	 */
	private function download_failed_error() {
		return new WP_Error(
			'rest_upload_error',
			__( 'Could not download the media file.', 'jetpack' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Uploads media file and creates attachment object.
	 *
	 * @param string $file_name    Name of media file.
	 * @param string $download_url Download URL.
	 * @param int    $post_id      The ID of the post to attach the image to.
	 *
	 * @return int|\WP_Error
	 */
	public function sideload_media( $file_name, $download_url, $post_id = 0 ) {
		$upload_check = Jetpack_Upload_Limits::check_downloaded_file( $download_url );
		if ( is_wp_error( $upload_check ) ) {
			unlink( $download_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			return $upload_check;
		}

		$file = array(
			'name'     => sanitize_file_name( wp_basename( $file_name ) ),
			'tmp_name' => $download_url,
		);

		$id = media_handle_sideload( $file, $post_id, null );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file['tmp_name'] );
			$id->add_data( array( 'status' => 400 ) );
		}

		return $id;
	}

	/**
	 * Updates attachment meta data for media item.
	 *
	 * @param int   $id   Attachment ID.
	 * @param array $item Media item.
	 */
	public function update_attachment_meta( $id, $item ) {
		$meta                          = wp_get_attachment_metadata( $id );
		$meta['image_meta']['title']   = $item['title'];
		$meta['image_meta']['caption'] = $item['caption'];

		wp_update_attachment_metadata( $id, $meta );

		update_post_meta( $id, '_wp_attachment_image_alt', $item['title'] );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => $item['caption'],
			)
		);

		if ( ! empty( $item['meta'] ) ) {
			foreach ( $item['meta'] as $meta_key => $meta_value ) {
				update_post_meta( $id, $meta_key, $meta_value );
			}
		}
	}

	/**
	 * Retrieves attachment data for media item.
	 *
	 * @param int   $id   Attachment ID.
	 * @param array $item Media item.
	 *
	 * @return array|\WP_REST_Response Attachment data on success, WP_Error on failure.
	 */
	public function get_attachment_data( $id, $item ) {
		$image_src = wp_get_attachment_image_src( $id, 'full' );

		if ( empty( $image_src[0] ) ) {
			$response = new WP_Error(
				'rest_upload_error',
				__( 'Could not retrieve source URL.', 'jetpack' ),
				array( 'status' => 400 )
			);
		} else {
			$response = array(
				'id'      => $id,
				'caption' => $item['caption'],
				'alt'     => $item['title'],
				'type'    => 'image',
				'url'     => $image_src[0],
			);
		}

		return $response;
	}

	/**
	 * Get the wp filesystem.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private function get_wp_filesystem() {
		global $wp_filesystem;

		if ( ! isset( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();
		}

		return $wp_filesystem;
	}
}

wpcom_rest_api_v2_load_plugin( 'WPCOM_REST_API_V2_Endpoint_External_Media' );
