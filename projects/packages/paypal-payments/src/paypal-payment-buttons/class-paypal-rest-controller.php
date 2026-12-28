<?php
/**
 * REST API controller for PayPal Payment Buttons.
 *
 * Provides endpoints for PayPal OAuth connection management
 * and PayPal Pay Links & Buttons API operations.
 *
 * Updated for WOOPTP-151: Server-side validation via PayPal_Attribute_Mapper
 * before all API calls, enhanced error responses, and 404 stale resource handling.
 *
 * @package automattic/jetpack-paypal-payments
 * @since 0.7.0
 */

namespace Automattic\Jetpack\PaypalPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class PayPal_REST_Controller
 *
 * Registers and handles WordPress REST API endpoints for
 * PayPal OAuth connection and button management.
 */
class PayPal_REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * Deliberately `wpcom/v2` rather than `jetpack/v4`: public-api.wordpress.com only
	 * routes `wpcom/v2` for WordPress.com Simple sites, so `jetpack/v4` routes register
	 * fine but 404 at the proxy. `wpcom/v2` is served everywhere -- by WordPress.com for
	 * Simple sites, and by the Jetpack plugin itself on Atomic and self-hosted (see
	 * plugins/jetpack/_inc/lib/core-api/load-wpcom-endpoints.php). Same as the Donations
	 * block's `wpcom/v2/memberships/*` routes.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'wpcom/v2';

	/**
	 * REST API route base for PayPal operations.
	 *
	 * @var string
	 */
	const ROUTE_BASE = '/paypal';

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		// Connection management (manual credentials — fallback/advanced mode).
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/connect',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_connect' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'client_id'     => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => array( __CLASS__, 'sanitize_oauth_value' ),
							'validate_callback' => array( __CLASS__, 'validate_non_empty_string' ),
							'description'       => __( 'PayPal OAuth client ID.', 'jetpack-paypal-payments' ),
						),
						'client_secret' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => array( __CLASS__, 'sanitize_oauth_value' ),
							'validate_callback' => array( __CLASS__, 'validate_non_empty_string' ),
							'description'       => __( 'PayPal OAuth client secret.', 'jetpack-paypal-payments' ),
						),
						'environment'   => array(
							'required'          => false,
							'type'              => 'string',
							'default'           => 'production',
							'enum'              => array( 'sandbox', 'production' ),
							'sanitize_callback' => 'sanitize_text_field',
							'description'       => __( 'PayPal environment: sandbox or production.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);

		// Partner Referrals onboarding — generate signup link.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/onboarding/signup-link',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_generate_signup_link' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'return_url'  => array(
							'required'          => true,
							'type'              => 'string',
							'format'            => 'uri',
							'sanitize_callback' => 'esc_url_raw',
							'description'       => __( 'URL PayPal redirects to after onboarding.', 'jetpack-paypal-payments' ),
						),
						'environment' => array(
							'required'          => false,
							'type'              => 'string',
							'default'           => 'production',
							'enum'              => array( 'sandbox', 'production' ),
							'sanitize_callback' => 'sanitize_text_field',
							'description'       => __( 'PayPal environment: sandbox or production.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);

		// Partner Referrals onboarding — complete (record the seller PayPal just onboarded).
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/onboarding/complete',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_onboarding_complete' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'merchant_id_in_paypal' => array(
							'required'          => false,
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
							'description'       => __( 'Merchant PayPal payer ID from onboarding callback.', 'jetpack-paypal-payments' ),
						),
						'quiet'                 => array(
							'required'    => false,
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Whether this is the check made when the merchant closes PayPal, where no seller yet means they cancelled.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);

		// Partner Referrals onboarding — check merchant status.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/onboarding/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_merchant_status' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
				),
			)
		);

		// Connection status.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/connection',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_connection_status' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
				),
			)
		);

		// Disconnect.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/disconnect',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_disconnect' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
				),
			)
		);

		// --- Button CRUD endpoints ---

		// Create a payment resource (button/link).
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/buttons',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_create_button' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array_merge(
						self::get_button_create_args(),
						array(
							'recreated' => array(
								'required'    => false,
								'type'        => 'boolean',
								'default'     => false,
								'description' => __( 'Whether this replaces a payment button PayPal no longer has.', 'jetpack-paypal-payments' ),
							),
						)
					),
				),
			)
		);

		// List payment resources.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/buttons',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_list_buttons' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'page_size'  => array(
							'required'    => false,
							'type'        => 'integer',
							// PayPal has no server-side search, so callers filter
							// client-side. Fetch a whole page by default.
							'default'     => 100,
							'minimum'     => 1,
							'maximum'     => 100,
							'description' => __( 'Payment resources per page.', 'jetpack-paypal-payments' ),
						),
						'page_token' => array(
							'required'          => false,
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
							'description'       => __( 'Cursor from the previous page\'s next link.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);

		// Get a single payment resource.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_get_button' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
				),
			)
		);

		// Update a payment resource (full replacement via PUT).
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( __CLASS__, 'handle_update_button' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array_merge(
						self::get_button_create_args(),
						array(
							'include_snippets' => array(
								'required'    => false,
								'type'        => 'boolean',
								'default'     => false,
								'description' => __( 'Read the payment back after updating it, for the SDK snippets a stacked block needs.', 'jetpack-paypal-payments' ),
							),
						)
					),
				),
			)
		);

		// Delete a payment resource.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/buttons/(?P<resource_id>PLB-[A-Za-z0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'handle_delete_button' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'unused_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Keep the payment button when another published post still embeds it.', 'jetpack-paypal-payments' ),
						),
						'post_id'     => array(
							'type'        => 'integer',
							'default'     => 0,
							'description' => __( 'One post to leave out of the embed count.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);

		// Product images: send media library files to PayPal, and delete one no payment carries.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/images',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_upload_images' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'attachment_ids' => array(
							'required'    => true,
							'type'        => 'array',
							'minItems'    => 1,
							'maxItems'    => PayPal_API_Client::MAX_IMAGES_PER_UPLOAD,
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'description' => __( 'Media library attachments to send to PayPal.', 'jetpack-paypal-payments' ),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'handle_delete_image' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'asset_id' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => array( __CLASS__, 'validate_non_empty_string' ),
							'description'       => __( 'The image, as PayPal identifies it.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);

		// Environment switch.
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE . '/environment',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_set_environment' ),
					'permission_callback' => array( __CLASS__, 'manage_options_permission_check' ),
					'args'                => array(
						'environment' => array(
							'required'          => true,
							'type'              => 'string',
							'enum'              => array( 'sandbox', 'production' ),
							'sanitize_callback' => 'sanitize_text_field',
							'description'       => __( 'PayPal environment: sandbox or production.', 'jetpack-paypal-payments' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Permission check: the API-managed buttons flag is on and the current user can
	 * manage_options.
	 *
	 * @return bool|WP_Error True if permitted, WP_Error otherwise.
	 */
	public static function manage_options_permission_check() {
		if ( ! PayPal_Payment_Buttons::is_api_managed_enabled() ) {
			return new WP_Error(
				'rest_no_route',
				__( 'No route was found matching the URL and request method.', 'jetpack-paypal-payments' ),
				array( 'status' => 404 )
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to manage PayPal settings.', 'jetpack-paypal-payments' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Sanitize an OAuth credential or token value.
	 *
	 * Uses trim() instead of sanitize_text_field() to preserve valid OAuth
	 * characters (+, /, =) that sanitize_text_field() would strip. These
	 * values are never rendered to HTML — they go into encrypted storage
	 * and HTTP Authorization headers.
	 *
	 * @param string $value The value to sanitize.
	 * @return string The trimmed value.
	 */
	public static function sanitize_oauth_value( $value ) {
		return trim( wp_unslash( $value ) );
	}

	/**
	 * Validate that a string parameter is non-empty.
	 *
	 * Used as a REST validate_callback, so the incoming value may be of any type;
	 * anything that is not a non-empty string is rejected.
	 *
	 * @param mixed           $value   The value to validate.
	 * @param WP_REST_Request $request The REST request.
	 * @param string          $param   The parameter name.
	 * @return bool|WP_Error True if valid, WP_Error otherwise.
	 */
	public static function validate_non_empty_string( $value, $request, $param ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return new WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %s: parameter name */
					__( 'The %s parameter must be a non-empty string.', 'jetpack-paypal-payments' ),
					$param
				),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Handle POST /paypal/connect -- store credentials and validate via token exchange.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_connect( WP_REST_Request $request ) {
		$result = self::connect_with_credentials( $request );

		self::record_connection( $result, $request->get_param( 'environment' ), 'manual' );

		return $result;
	}

	/**
	 * Store the credentials from a connect request and check them with PayPal.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	private static function connect_with_credentials( WP_REST_Request $request ) {
		$client_id     = $request->get_param( 'client_id' );
		$client_secret = $request->get_param( 'client_secret' );
		$environment   = $request->get_param( 'environment' );

		// Save previous environment so we can restore it if connect fails.
		$previous_environment = PayPal_OAuth::get_environment();

		// Set environment first so token exchange uses the right base URL.
		PayPal_OAuth::set_environment( $environment );

		// Store the credentials.
		$stored = PayPal_OAuth::store_credentials( $client_id, $client_secret );
		if ( is_wp_error( $stored ) ) {
			PayPal_OAuth::set_environment( $previous_environment );
			return self::api_error_to_rest_error( $stored );
		}
		if ( ! $stored ) {
			PayPal_OAuth::set_environment( $previous_environment );
			return new WP_Error(
				'paypal_credentials_storage_failed',
				__( 'Failed to store PayPal credentials. Please ensure your WordPress installation supports encryption (OpenSSL extension).', 'jetpack-paypal-payments' ),
				array( 'status' => 500 )
			);
		}

		// Validate by attempting a token exchange.
		$validation = PayPal_OAuth::validate_credentials();
		if ( is_wp_error( $validation ) ) {
			// Credentials are invalid — remove them and restore previous environment.
			PayPal_OAuth::delete_credentials();
			PayPal_OAuth::set_environment( $previous_environment );

			// Provide a user-friendly message based on the error type.
			$error_data = $validation->get_error_data();
			$status     = isset( $error_data['status'] ) ? (int) $error_data['status'] : 401;

			if ( 401 === $status ) {
				$message = __( 'The Client ID or Client Secret is incorrect. Please double-check your credentials in the PayPal Developer Dashboard.', 'jetpack-paypal-payments' );
			} else {
				$message = __( 'Could not connect to PayPal. Please check your credentials and try again.', 'jetpack-paypal-payments' );
			}

			return new WP_Error(
				'paypal_credentials_invalid',
				$message,
				array( 'status' => $status )
			);
		}

		// Validate that the account has Payment Links & Buttons API access.
		$api_access = PayPal_OAuth::validate_api_access();
		if ( is_wp_error( $api_access ) ) {
			// Credentials are valid but the app lacks the required scope — remove them and restore previous environment.
			PayPal_OAuth::delete_credentials();
			PayPal_OAuth::set_environment( $previous_environment );

			$error_data = $api_access->get_error_data();
			$status     = isset( $error_data['status'] ) ? (int) $error_data['status'] : 403;

			return new WP_Error(
				$api_access->get_error_code(),
				$api_access->get_error_message(),
				array( 'status' => $status )
			);
		}

		// These credentials replace any seller referred earlier.
		PayPal_Partner_Onboarding::cleanup();

		return new WP_REST_Response(
			array(
				'connected'   => true,
				'environment' => PayPal_OAuth::get_environment(),
				'message'     => __( 'PayPal account connected successfully.', 'jetpack-paypal-payments' ),
			),
			200
		);
	}

	/**
	 * Handle GET /paypal/connection -- return current connection status.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response Response with connection status.
	 */
	public static function handle_connection_status( WP_REST_Request $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$status = PayPal_OAuth::get_connection_status();

		// The editor appends this to payment links it copies to the clipboard,
		// so those links are attributed the same way the rendered button is.
		$status['partner_attribution_id'] = PayPal_Payment_Buttons::get_partner_attribution_id();

		return new WP_REST_Response( $status, 200 );
	}

	/**
	 * Handle POST /paypal/disconnect -- remove credentials and cached token.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response Response confirming disconnection.
	 */
	public static function handle_disconnect( WP_REST_Request $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		// Read these before disconnect() deletes them.
		$was_connected = PayPal_OAuth::is_connected();
		$environment   = PayPal_OAuth::get_environment();

		PayPal_OAuth::disconnect();
		PayPal_Partner_Onboarding::cleanup();

		// Record only when PayPal was connected, which skips a repeat POST from a stale tab.
		if ( $was_connected ) {
			PayPal_Tracks::record_event( 'jetpack_paypal_disconnected', array( 'environment' => $environment ) );
		}

		return new WP_REST_Response(
			array(
				'connected' => false,
				'message'   => __( 'PayPal account disconnected.', 'jetpack-paypal-payments' ),
			),
			200
		);
	}

	/**
	 * Handle POST /paypal/environment -- switch between sandbox and production.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_set_environment( WP_REST_Request $request ) {
		$environment = $request->get_param( 'environment' );

		PayPal_OAuth::set_environment( $environment );

		return new WP_REST_Response(
			array(
				'environment' => PayPal_OAuth::get_environment(),
				'message'     => sprintf(
					/* translators: %s: environment name (sandbox or production) */
					__( 'PayPal environment set to %s. Cached token has been cleared.', 'jetpack-paypal-payments' ),
					$environment
				),
			),
			200
		);
	}

	// --- Partner Referrals onboarding handlers ---

	/**
	 * Handle POST /paypal/onboarding/signup-link -- generate a Partner Referrals signup URL.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response with action_url on success.
	 */
	public static function handle_generate_signup_link( WP_REST_Request $request ) {
		$return_url  = $request->get_param( 'return_url' );
		$environment = $request->get_param( 'environment' );

		// Set environment so the referral uses the right PayPal base URL.
		PayPal_OAuth::set_environment( $environment );

		$result = PayPal_Partner_Onboarding::generate_signup_link( $return_url, $environment );

		if ( is_wp_error( $result ) ) {
			return self::api_error_to_rest_error( $result );
		}

		return new WP_REST_Response(
			array(
				'action_url'  => $result['action_url'],
				'referral_id' => $result['referral_id'],
				'environment' => $environment,
			),
			200
		);
	}

	/**
	 * Handle POST /paypal/onboarding/complete -- record the seller PayPal just onboarded.
	 *
	 * Called by the block editor after the merchant completes the PayPal
	 * mini-browser onboarding flow.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_onboarding_complete( WP_REST_Request $request ) {
		$result = PayPal_Partner_Onboarding::complete_onboarding(
			(string) $request->get_param( 'merchant_id_in_paypal' )
		);

		// No seller yet on the close check is a cancel, not a failed connect.
		$cancelled = $request->get_param( 'quiet' )
			&& is_wp_error( $result )
			&& in_array( $result->get_error_code(), array( 'paypal_merchant_not_found', 'paypal_onboarding_no_session' ), true );

		if ( ! $cancelled ) {
			self::record_connection( $result, PayPal_OAuth::get_environment(), 'partner_referrals' );
		}

		if ( is_wp_error( $result ) ) {
			return self::api_error_to_rest_error( $result );
		}

		return new WP_REST_Response(
			array(
				'connected'     => true,
				'environment'   => PayPal_OAuth::get_environment(),
				'merchant_id'   => PayPal_Partner_Onboarding::get_merchant_id(),
				'account_email' => PayPal_Partner_Onboarding::get_merchant_email(),
				'method'        => 'partner_referrals',
				'message'       => __( 'PayPal account connected successfully via Connect with PayPal.', 'jetpack-paypal-payments' ),
			),
			200
		);
	}

	/**
	 * Handle GET /paypal/onboarding/status -- check merchant integration status.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response with merchant status.
	 */
	public static function handle_merchant_status( WP_REST_Request $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$status = PayPal_Partner_Onboarding::check_merchant_status();

		if ( is_wp_error( $status ) ) {
			return self::api_error_to_rest_error( $status );
		}

		return new WP_REST_Response( $status, 200 );
	}

	// --- Button CRUD handlers ---

	/**
	 * Handle POST /paypal/buttons -- create a payment resource via the PayPal API.
	 *
	 * Validates input via PayPal_Attribute_Mapper before calling the API.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_create_button( WP_REST_Request $request ) {
		// Server-side validation before API call.
		$validation = self::validate_button_request( $request );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$resource_data = self::build_resource_data( $request );

		$result = PayPal_API_Client::create_resource( $resource_data );

		if ( is_wp_error( $result ) ) {
			return self::api_error_to_rest_error( $result );
		}

		// The 201 includes code_snippets, so map it here too: a new stacked block would
		// otherwise save an empty scriptSrc, and the mount GET comes too late to fix it.
		$result['attributes'] = PayPal_Attribute_Mapper::api_response_to_attributes( $result );

		// Replacements are tracked as recreated, so "created" counts only new links.
		PayPal_Tracks::record_event(
			$request->get_param( 'recreated' ) ? 'jetpack_paypal_button_recreated' : 'jetpack_paypal_button_created',
			self::get_button_event_properties( $resource_data )
		);

		return new WP_REST_Response( $result, 201 );
	}

	/**
	 * Handle GET /paypal/buttons -- list payment resources.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_list_buttons( WP_REST_Request $request ) {
		$page_size  = $request->get_param( 'page_size' );
		$page_token = $request->get_param( 'page_token' );

		$result = PayPal_API_Client::list_resources( $page_size, $page_token );

		if ( is_wp_error( $result ) ) {
			return self::api_error_to_rest_error( $result );
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Handle GET /paypal/buttons/{resource_id} -- get a single payment resource.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_get_button( WP_REST_Request $request ) {
		$resource_id = $request->get_param( 'resource_id' );

		$result = PayPal_API_Client::get_resource( $resource_id );

		if ( is_wp_error( $result ) ) {
			return self::api_error_to_rest_error( $result );
		}

		// The editor reads a payment back to line its block up with what PayPal
		// holds, so hand it the block shape alongside the raw resource, and the
		// published posts embedding it for the link details view.
		$result['attributes'] = PayPal_Attribute_Mapper::api_response_to_attributes( $result );
		$result['embeds']     = PayPal_Admin_Page::count_published_embeds()[ $resource_id ] ?? 0;

		// The editor's stacked preview loads PayPal's SDK from this until the block has a scriptSrc.
		$result['sdk_url'] = self::get_sdk_url( $result['attributes']['currencyCode'] ?? 'USD' );

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Build the PayPal SDK URL for the connected account, with the same parameters as
	 * PayPal's stacked buttons snippet.
	 *
	 * @param string $currency The payment's currency.
	 * @return string The URL, or '' when PayPal is disconnected.
	 */
	private static function get_sdk_url( $currency ) {
		// add_query_arg() leaves values as they are, and a client id can contain + / =.
		if ( PayPal_Partner_Onboarding::is_platform_managed() ) {
			// A referred seller's buttons load under the platform's client ID, on the seller's account.
			$partner_client_id = PayPal_Partner_Onboarding::get_partner_client_id();
			if ( '' === $partner_client_id ) {
				return '';
			}
			$account = array(
				'client-id'   => rawurlencode( $partner_client_id ),
				'merchant-id' => rawurlencode( PayPal_Partner_Onboarding::get_merchant_id() ),
			);
		} else {
			$credentials = PayPal_OAuth::get_credentials();
			if ( false === $credentials ) {
				return '';
			}
			$account = array( 'client-id' => rawurlencode( $credentials['client_id'] ) );
		}

		return add_query_arg(
			$account + array(
				'components'     => 'hosted-buttons',
				'enable-funding' => 'venmo',
				'currency'       => rawurlencode( $currency ),
			),
			PayPal_OAuth::get_sdk_base_url()
		);
	}

	/**
	 * Handle PUT /paypal/buttons/{resource_id} -- update a payment resource (full replacement).
	 *
	 * Validates input via PayPal_Attribute_Mapper before calling the API.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_update_button( WP_REST_Request $request ) {
		// Server-side validation before API call.
		$validation = self::validate_button_request( $request );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$resource_id   = $request->get_param( 'resource_id' );
		$resource_data = self::build_resource_data( $request );

		// A PUT replaces the whole payment, and a link made through PayPal's API can hold
		// keys the block has no control for, so read it first and carry those over.
		$current = PayPal_API_Client::get_resource( $resource_id );
		if ( is_wp_error( $current ) ) {
			return self::api_error_to_rest_error( $current );
		}
		$resource_data = PayPal_Attribute_Mapper::merge_into_resource( $current, $resource_data );

		$result = PayPal_API_Client::update_resource( $resource_id, $resource_data );

		if ( is_wp_error( $result ) ) {
			return self::api_error_to_rest_error( $result );
		}

		// A PUT detaches the images it leaves out but keeps them in the account.
		self::delete_detached_images( $current, $resource_data );

		// PayPal answers a PUT with an empty 204, so a stacked block's save asks for a re-read
		// to get its SDK URL in the same save. Only the re-read gets `attributes`. The echo has
		// no code_snippets, so mapping it would blank a stacked block's scriptSrc.
		if ( $request->get_param( 'include_snippets' ) ) {
			$fresh = PayPal_API_Client::get_resource( $resource_id );
			if ( ! is_wp_error( $fresh ) ) {
				$result               = $fresh;
				$result['attributes'] = PayPal_Attribute_Mapper::api_response_to_attributes( $result );
			}
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Handle DELETE /paypal/buttons/{resource_id} -- delete a payment resource.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_delete_button( WP_REST_Request $request ) {
		$resource_id = $request->get_param( 'resource_id' );

		// Spare a link another published post still embeds.
		if ( $request->get_param( 'unused_only' ) ) {
			$embeds = PayPal_Admin_Page::count_published_embeds( absint( $request->get_param( 'post_id' ) ) );
			$others = $embeds[ $resource_id ] ?? 0;
			if ( $others > 0 ) {
				return new WP_REST_Response(
					array(
						'deleted'     => false,
						'resource_id' => $resource_id,
						'message'     => sprintf(
							/* translators: %d: number of published posts */
							_n(
								'Kept the payment button: %d other published post still uses it.',
								'Kept the payment button: %d other published posts still use it.',
								$others,
								'jetpack-paypal-payments'
							),
							$others
						),
					),
					200
				);
			}
		}

		$result = PayPal_API_Client::delete_resource( $resource_id );

		if ( is_wp_error( $result ) ) {
			// If the resource is already gone (404), treat as success.
			$error_data = $result->get_error_data();
			if ( isset( $error_data['status'] ) && 404 === (int) $error_data['status'] ) {
				PayPal_Tracks::record_event(
					'jetpack_paypal_button_deleted',
					array(
						'environment'  => PayPal_OAuth::get_environment(),
						'source'       => 'editor',
						'already_gone' => true,
					)
				);

				return new WP_REST_Response(
					array(
						'deleted'     => true,
						'resource_id' => $resource_id,
						'message'     => __( 'Payment resource was already deleted from PayPal.', 'jetpack-paypal-payments' ),
					),
					200
				);
			}

			return self::api_error_to_rest_error( $result );
		}

		PayPal_Tracks::record_event(
			'jetpack_paypal_button_deleted',
			array(
				'environment'  => PayPal_OAuth::get_environment(),
				'source'       => 'editor',
				'already_gone' => false,
			)
		);

		return new WP_REST_Response(
			array(
				'deleted'     => true,
				'resource_id' => $resource_id,
				'message'     => __( 'Payment resource deleted successfully.', 'jetpack-paypal-payments' ),
			),
			200
		);
	}

	/**
	 * Handle POST /paypal/images -- send media library images to PayPal.
	 *
	 * Answers one row per attachment, in the order asked: `asset_id` and `status` for
	 * an image PayPal took, or `error` (name and message) for one it, or the checks
	 * here, refused. A failure of the whole call is an error response instead.
	 *
	 * @since 0.15.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_upload_images( WP_REST_Request $request ) {
		$attachment_ids = array_values( array_unique( array_map( 'absint', (array) $request->get_param( 'attachment_ids' ) ) ) );

		$rows  = array();
		$files = array();
		foreach ( $attachment_ids as $attachment_id ) {
			$file = self::read_image_attachment( $attachment_id );
			if ( is_wp_error( $file ) ) {
				$rows[ $attachment_id ] = array(
					'attachment_id' => $attachment_id,
					'error'         => array(
						'name'    => $file->get_error_code(),
						'message' => $file->get_error_message(),
					),
				);
				continue;
			}
			$file['attachment_id']  = $attachment_id;
			$files[]                = $file;
			$rows[ $attachment_id ] = array( 'attachment_id' => $attachment_id );
		}

		if ( ! empty( $files ) ) {
			$result = PayPal_API_Client::upload_images(
				array_map(
					function ( $file ) {
						return array(
							'name'    => $file['name'],
							'type'    => $file['type'],
							'content' => $file['content'],
						);
					},
					$files
				)
			);
			if ( is_wp_error( $result ) ) {
				return self::api_error_to_rest_error( $result );
			}

			// PayPal answers in the order sent; a refused file also says which it was.
			$answers = isset( $result['images'] ) && is_array( $result['images'] ) ? array_values( $result['images'] ) : array();
			foreach ( $answers as $position => $answer ) {
				if ( ! is_array( $answer ) ) {
					continue;
				}
				$index = isset( $answer['input_index'] ) ? (int) $answer['input_index'] : $position;
				if ( ! isset( $files[ $index ] ) ) {
					continue;
				}
				$attachment_id          = $files[ $index ]['attachment_id'];
				$rows[ $attachment_id ] = self::uploaded_image_row( $attachment_id, $files[ $index ]['name'], $answer );
			}
		}

		$taken = 0;
		foreach ( $rows as $attachment_id => $row ) {
			if ( isset( $row['asset_id'] ) ) {
				++$taken;
			} elseif ( ! isset( $row['error'] ) ) {
				$rows[ $attachment_id ]['error'] = array(
					'name'    => 'NO_RESPONSE',
					'message' => self::image_error_message( 'NO_RESPONSE', $row['attachment_id'] ? self::attachment_name( $row['attachment_id'] ) : '' ),
				);
			}
		}

		PayPal_Tracks::record_event(
			'jetpack_paypal_images_uploaded',
			array(
				'environment' => PayPal_OAuth::get_environment(),
				'sent'        => count( $files ),
				'taken'       => $taken,
			)
		);

		return new WP_REST_Response( array( 'images' => array_values( $rows ) ), 200 );
	}

	/**
	 * Handle DELETE /paypal/images -- delete an image no payment carries.
	 *
	 * @since 0.15.0
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error Response on success, WP_Error on failure.
	 */
	public static function handle_delete_image( WP_REST_Request $request ) {
		$asset_id = (string) $request->get_param( 'asset_id' );

		$result = PayPal_API_Client::delete_image( $asset_id );

		if ( is_wp_error( $result ) ) {
			// Gone already is the outcome asked for.
			$error_data = $result->get_error_data();
			if ( 404 !== (int) ( $error_data['status'] ?? 0 ) ) {
				return self::api_error_to_rest_error( $result );
			}
		}

		return new WP_REST_Response(
			array(
				'deleted'  => true,
				'asset_id' => $asset_id,
			),
			200
		);
	}

	/**
	 * The file name shown for a media library item.
	 *
	 * @param int $attachment_id The attachment.
	 * @return string Its file name, or its title.
	 */
	private static function attachment_name( $attachment_id ) {
		$name = wp_basename( (string) get_attached_file( $attachment_id ) );

		return '' !== $name ? $name : (string) get_the_title( $attachment_id );
	}

	/**
	 * Read a media library image, checked against PayPal's limits first.
	 *
	 * @since 0.15.0
	 *
	 * @param int $attachment_id The attachment.
	 * @return array|WP_Error Its name, type and content, or why it cannot go, as PayPal would name it.
	 */
	private static function read_image_attachment( $attachment_id ) {
		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'IMAGE_NOT_FOUND', __( 'This image is not in the media library.', 'jetpack-paypal-payments' ) );
		}

		$name = self::attachment_name( $attachment_id );
		$type = (string) $post->post_mime_type;
		if ( ! in_array( $type, PayPal_API_Client::IMAGE_MIME_TYPES, true ) ) {
			return new WP_Error( 'UNSUPPORTED_FORMAT', self::image_error_message( 'UNSUPPORTED_FORMAT', $name ) );
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		$meta = is_array( $meta ) ? $meta : array();
		foreach ( array( 'width', 'height' ) as $side ) {
			$px = (int) ( $meta[ $side ] ?? 0 );
			if ( $px > 0 && ( $px < PayPal_API_Client::MIN_IMAGE_PX || $px > PayPal_API_Client::MAX_IMAGE_PX ) ) {
				return new WP_Error( 'DIMENSION_OUT_OF_RANGE', self::image_error_message( 'DIMENSION_OUT_OF_RANGE', $name ) );
			}
		}
		if ( (int) ( $meta['filesize'] ?? 0 ) > PayPal_API_Client::MAX_IMAGE_BYTES ) {
			return new WP_Error( 'FILE_TOO_LARGE', self::image_error_message( 'FILE_TOO_LARGE', $name ) );
		}

		$content = self::read_attachment_bytes( $attachment_id );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( strlen( $content ) > PayPal_API_Client::MAX_IMAGE_BYTES ) {
			return new WP_Error( 'FILE_TOO_LARGE', self::image_error_message( 'FILE_TOO_LARGE', $name ) );
		}

		return array(
			'name'    => $name,
			'type'    => $type,
			'content' => $content,
		);
	}

	/**
	 * The bytes of a media library file: from disk, or over HTTP when it only lives on a CDN.
	 *
	 * @param int $attachment_id The attachment.
	 * @return string|WP_Error The bytes, or IMAGE_UNREADABLE.
	 */
	private static function read_attachment_bytes( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		if ( $path && is_readable( $path ) ) {
			$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload, not a URL.
			if ( false !== $content && '' !== $content ) {
				return $content;
			}
		}

		$url      = wp_get_attachment_url( $attachment_id );
		$response = $url ? wp_remote_get( $url, array( 'timeout' => PayPal_API_Client::REQUEST_TIMEOUT ) ) : null;
		$content  = $response && ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response )
			? (string) wp_remote_retrieve_body( $response )
			: '';

		if ( '' === $content ) {
			return new WP_Error(
				'IMAGE_UNREADABLE',
				sprintf(
					/* translators: %s: file name */
					__( '%s could not be read from the media library.', 'jetpack-paypal-payments' ),
					self::attachment_name( $attachment_id )
				)
			);
		}

		return $content;
	}

	/**
	 * One row of the upload response, from PayPal's row for the file.
	 *
	 * @param int    $attachment_id The attachment the file came from.
	 * @param string $name          Its file name.
	 * @param array  $answer        PayPal's row: asset_id and status, or error and input_index.
	 * @return array The row.
	 */
	private static function uploaded_image_row( $attachment_id, $name, array $answer ) {
		if ( ! empty( $answer['asset_id'] ) ) {
			$urls = array();
			foreach ( ( isset( $answer['sizes'] ) && is_array( $answer['sizes'] ) ? $answer['sizes'] : array() ) as $size ) {
				if ( is_array( $size ) && isset( $size['type'] ) && isset( $size['url'] ) ) {
					$urls[ (string) $size['type'] ] = esc_url_raw( (string) $size['url'] );
				}
			}

			return array(
				'attachment_id' => $attachment_id,
				'asset_id'      => sanitize_text_field( (string) $answer['asset_id'] ),
				'status'        => 'IN_REVIEW' === ( $answer['status'] ?? '' ) ? 'IN_REVIEW' : 'APPROVED',
				'url'           => $urls['medium'] ?? '',
				'thumbnail_url' => $urls['thumbnail'] ?? '',
			);
		}

		$error_name = sanitize_text_field( (string) ( $answer['error']['name'] ?? 'UNKNOWN' ) );

		return array(
			'attachment_id' => $attachment_id,
			'error'         => array(
				'name'    => $error_name,
				'message' => self::image_error_message( $error_name, $name ),
			),
		);
	}

	/**
	 * What to tell the merchant about a file PayPal refused.
	 *
	 * @param string $error_name PayPal's row error name.
	 * @param string $file_name  The file.
	 * @return string The message.
	 */
	private static function image_error_message( $error_name, $file_name ) {
		switch ( $error_name ) {
			case 'IMAGE_REJECTED':
				/* translators: %s: file name */
				$message = __( '%s did not pass PayPal\'s content check.', 'jetpack-paypal-payments' );
				break;
			case 'UNSUPPORTED_FORMAT':
				/* translators: %s: file name */
				$message = __( 'PayPal does not accept the format of %s. Use a JPEG, PNG or BMP image.', 'jetpack-paypal-payments' );
				break;
			case 'FILE_TOO_LARGE':
				/* translators: %s: file name */
				$message = __( '%s is over 12 MB.', 'jetpack-paypal-payments' );
				break;
			case 'DIMENSION_OUT_OF_RANGE':
				/* translators: %s: file name */
				$message = __( '%s must be between 10 and 9000 pixels on each side.', 'jetpack-paypal-payments' );
				break;
			case 'SCAN_FAILED':
			case 'OWNERSHIP_PERSIST_FAILED':
			case 'NO_RESPONSE':
				/* translators: %s: file name */
				$message = __( 'PayPal could not take %s just now. Please try again.', 'jetpack-paypal-payments' );
				break;
			default:
				/* translators: %s: file name */
				$message = __( 'PayPal did not accept %s.', 'jetpack-paypal-payments' );
		}

		return sprintf( $message, $file_name );
	}

	/**
	 * Delete the images an update took off a payment.
	 *
	 * Best effort: a delete that fails leaves an unused image in the account, nothing more.
	 *
	 * @since 0.15.0
	 *
	 * @param array $current The payment as the GET before the update returned it.
	 * @param array $updated The body the update sent.
	 * @return void
	 */
	private static function delete_detached_images( array $current, array $updated ) {
		$gone = array_diff( self::image_asset_ids( $current ), self::image_asset_ids( $updated ) );
		foreach ( $gone as $asset_id ) {
			PayPal_API_Client::delete_image( $asset_id );
		}
	}

	/**
	 * Every image a payment carries, on its line items and its variant options.
	 *
	 * @param array $resource A payment, as PayPal returns it or as a body sends it.
	 * @return string[] The asset ids.
	 */
	private static function image_asset_ids( array $resource ) {
		$ids = array();

		foreach ( ( $resource['line_items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$lists = array( $item['images'] ?? array() );
			foreach ( ( $item['variants']['dimensions'] ?? array() ) as $dimension ) {
				foreach ( ( $dimension['options'] ?? array() ) as $option ) {
					$lists[] = $option['images'] ?? array();
				}
			}
			foreach ( $lists as $images ) {
				foreach ( ( is_array( $images ) ? $images : array() ) as $image ) {
					if ( is_array( $image ) && ! empty( $image['asset_id'] ) ) {
						$ids[] = (string) $image['asset_id'];
					}
				}
			}
		}

		return array_values( array_unique( $ids ) );
	}

	// --- Shared helpers ---

	/**
	 * Validate a button create/update request using PayPal_Attribute_Mapper.
	 *
	 * Extracts the line_items from the request, maps them to block attributes,
	 * and runs full validation before the API call is made. This catches
	 * issues that client-side validation might miss.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return true|WP_Error True if valid, WP_Error on validation failure.
	 */
	private static function validate_button_request( WP_REST_Request $request ) {
		$line_items = $request->get_param( 'line_items' );

		if ( empty( $line_items ) || ! is_array( $line_items ) ) {
			return new WP_Error(
				'missing_line_items',
				__( 'At least one line item is required.', 'jetpack-paypal-payments' ),
				array( 'status' => 400 )
			);
		}

		// Extract the first line item into attribute-style format for validation.
		$first_item = $line_items[0];
		$attributes = array(
			'productName' => $first_item['name'] ?? '',
		);

		if ( isset( $first_item['unit_amount'] ) && is_array( $first_item['unit_amount'] ) ) {
			$attributes['price']        = $first_item['unit_amount']['value'] ?? '';
			$attributes['currencyCode'] = $first_item['unit_amount']['currency_code'] ?? 'USD';
		}

		// Per-option prices stand in for the product-level price, so the
		// validator needs them to know a missing `unit_amount` is legitimate.
		if ( ! empty( $first_item['variants'] ) && is_array( $first_item['variants'] ) ) {
			$attributes['variantsEnabled'] = true;
			$attributes['variants']        = $first_item['variants'];

			if ( ! isset( $attributes['currencyCode'] ) ) {
				$attributes['currencyCode'] = self::get_variant_currency( $first_item['variants'] );
			}
		}

		if ( ! empty( $first_item['product_id'] ) ) {
			$attributes['productId'] = $first_item['product_id'];
		}

		if ( ! empty( $first_item['adjustable_quantity'] ) && is_array( $first_item['adjustable_quantity'] ) ) {
			$attributes['adjustableQuantity'] = true;
			$attributes['maxQuantity']        = $first_item['adjustable_quantity']['maximum'] ?? null;
		}

		if ( ! empty( $first_item['description'] ) ) {
			$attributes['productDescription'] = $first_item['description'];
		}

		if ( ! empty( $first_item['customer_notes'] ) && is_array( $first_item['customer_notes'] ) ) {
			$attributes['customerNotes'] = $first_item['customer_notes'];
		}

		$return_url = $request->get_param( 'return_url' );
		if ( ! empty( $return_url ) ) {
			$attributes['returnUrl'] = $return_url;
		}

		$validation = PayPal_Attribute_Mapper::validate_attributes( $attributes );

		if ( is_wp_error( $validation ) ) {
			// Re-wrap with status for REST response.
			$data = $validation->get_error_data();
			return new WP_Error(
				$validation->get_error_code(),
				$validation->get_error_message(),
				array( 'status' => $data['status'] ?? 400 )
			);
		}

		return true;
	}

	/**
	 * Read the currency from the first priced variant option.
	 *
	 * Used when a line item has no product-level `unit_amount` because its
	 * options carry their own prices.
	 *
	 * @since 0.9.0
	 *
	 * @param array $variants Variants structure from the request.
	 * @return string The currency code, defaulting to USD.
	 */
	private static function get_variant_currency( $variants ) {
		foreach ( ( $variants['dimensions'] ?? array() ) as $dimension ) {
			foreach ( ( $dimension['options'] ?? array() ) as $option ) {
				if ( '' !== trim( (string) ( $option['unit_amount']['value'] ?? '' ) ) ) {
					return $option['unit_amount']['currency_code'] ?? 'USD';
				}
			}
		}

		return 'USD';
	}

	/**
	 * Record whether a connect attempt succeeded.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed  $result      The connect result; a WP_Error when it failed.
	 * @param string $environment The environment the connect used.
	 * @param string $method      `manual` or `partner_referrals`.
	 * @return void
	 */
	private static function record_connection( $result, $environment, $method ) {
		$properties = array(
			'environment' => $environment,
			'method'      => $method,
		);

		if ( is_wp_error( $result ) ) {
			// Send only the code, since the message can include PayPal's text.
			$properties['error_code'] = $result->get_error_code();
			PayPal_Tracks::record_event( 'jetpack_paypal_connection_failed', $properties );
			return;
		}

		PayPal_Tracks::record_event( 'jetpack_paypal_connection_succeeded', $properties );
	}

	/**
	 * Tracks properties for a created payment link, from the data sent to PayPal.
	 *
	 * @since 0.12.0
	 *
	 * @param array $resource_data The data from build_resource_data().
	 * @return array Event properties.
	 */
	private static function get_button_event_properties( $resource_data ) {
		$line_item = $resource_data['line_items'][0] ?? array();

		// Priced options replace the product-level price, so take the currency from the options.
		$currency = $line_item['unit_amount']['currency_code'] ?? self::get_variant_currency( $line_item['variants'] ?? array() );

		return array(
			'environment'      => PayPal_OAuth::get_environment(),
			'integration_mode' => $resource_data['integration_mode'],
			'currency'         => strtoupper( $currency ),
			'has_variants'     => ! empty( $line_item['variants'] ),
			'image_count'      => count( self::image_asset_ids( $resource_data ) ),
		);
	}

	/**
	 * Get REST API arg definitions for button create/update endpoints.
	 *
	 * Defines the line_items schema matching PayPal's Pay Links & Buttons API.
	 *
	 * @return array REST API args definition.
	 */
	private static function get_button_create_args() {
		// Shipping, handling and discounts take the same fields.
		$amount_list = array(
			'type'     => 'array',
			'required' => false,
			'items'    => array(
				'type'       => 'object',
				'properties' => array(
					'type'                  => array( 'type' => 'string' ),
					'value'                 => array( 'type' => 'string' ),
					'additional_unit_value' => array( 'type' => 'string' ),
				),
			),
		);

		return array(
			'name'             => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Display name for the payment resource.', 'jetpack-paypal-payments' ),
			),
			'type'             => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => 'BUY_NOW',
				'enum'              => array( 'BUY_NOW' ),
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Payment type. Currently only BUY_NOW is supported.', 'jetpack-paypal-payments' ),
			),
			'integration_mode' => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => 'LINK',
				'enum'              => array( 'LINK', 'BUTTON' ),
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Integration mode. LINK returns a payment URL.', 'jetpack-paypal-payments' ),
			),
			'reusable'         => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => 'MULTIPLE',
				'enum'              => array( 'MULTIPLE', 'SINGLE' ),
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Whether the link can be used multiple times.', 'jetpack-paypal-payments' ),
			),
			'return_url'       => array(
				'required'          => false,
				'type'              => 'string',
				'format'            => 'uri',
				'sanitize_callback' => 'esc_url_raw',
				'description'       => __( 'URL to redirect the buyer to after payment.', 'jetpack-paypal-payments' ),
			),
			'line_items'       => array(
				'required'    => true,
				'type'        => 'array',
				'minItems'    => 1,
				'description' => __( 'Line items for the payment resource.', 'jetpack-paypal-payments' ),
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'name'                     => array(
							'type'     => 'string',
							'required' => true,
						),
						'description'              => array(
							'type'     => 'string',
							'required' => false,
						),
						// Not required: omitted when the product options carry
						// their own per-option prices.
						'unit_amount'              => array(
							'type'       => 'object',
							'required'   => false,
							'properties' => array(
								'currency_code' => array(
									'type'     => 'string',
									'required' => true,
								),
								'value'         => array(
									'type'     => 'string',
									'required' => true,
								),
							),
						),
						'quantity'                 => array(
							'type'     => 'string',
							'required' => false,
							'default'  => '1',
						),
						'variants'                 => array(
							'type'       => 'object',
							'required'   => false,
							'properties' => array(
								'dimensions' => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'name'    => array( 'type' => 'string' ),
											'primary' => array( 'type' => 'boolean' ),
											'options' => array(
												'type'  => 'array',
												'items' => array(
													'type' => 'object',
													'properties' => array(
														'label'       => array( 'type' => 'string' ),
														'unit_amount' => array(
															'type'       => 'object',
															'properties' => array(
																'currency_code' => array( 'type' => 'string' ),
																'value'         => array( 'type' => 'string' ),
															),
														),
														// One per option, on the primary group only.
														'images'      => array(
															'type'  => 'array',
															'items' => array(
																'type'       => 'object',
																'properties' => array(
																	'asset_id' => array( 'type' => 'string' ),
																),
															),
														),
													),
												),
											),
										),
									),
								),
							),
						),
						'adjustable_quantity'      => array(
							'type'       => 'object',
							'required'   => false,
							'properties' => array(
								'maximum' => array( 'type' => 'integer' ),
							),
						),
						'customer_notes'           => array(
							'type'     => 'array',
							'required' => false,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'label'    => array( 'type' => 'string' ),
									'required' => array( 'type' => 'boolean' ),
								),
							),
						),
						'taxes'                    => array(
							'type'     => 'array',
							'required' => false,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'name'  => array( 'type' => 'string' ),
									'type'  => array(
										'type' => 'string',
										'enum' => array( 'PERCENTAGE', 'PREFERENCE', 'FLAT' ),
									),
									'value' => array( 'type' => 'string' ),
								),
							),
						),
						'product_id'               => array(
							'type'     => 'string',
							'required' => false,
						),
						// Uploaded first through the images route; the first, or the one
						// flagged, is the primary image.
						'images'                   => array(
							'type'     => 'array',
							'required' => false,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'asset_id'   => array( 'type' => 'string' ),
									'is_primary' => array( 'type' => 'boolean' ),
								),
							),
						),
						'shipping'                 => $amount_list,
						'handling'                 => $amount_list,
						'discounts'                => $amount_list,
						'collect_shipping_address' => array(
							'type'     => 'boolean',
							'required' => false,
						),
					),
				),
			),
		);
	}

	/**
	 * Build the resource data array from a REST request for PayPal API submission.
	 *
	 * Sanitizes the line items and adds name and return_url when the request sent them.
	 *
	 * @param WP_REST_Request $request The incoming REST request.
	 * @return array The sanitized resource data ready for the PayPal API.
	 */
	private static function build_resource_data( WP_REST_Request $request ) {
		$data = array(
			'type'             => $request->get_param( 'type' ),
			'integration_mode' => $request->get_param( 'integration_mode' ),
			'reusable'         => $request->get_param( 'reusable' ),
			'line_items'       => $request->get_param( 'line_items' ),
		);

		// Sanitize line_items deeply.
		if ( is_array( $data['line_items'] ) ) {
			$data['line_items'] = self::sanitize_line_items( $data['line_items'] );
		}

		// Add optional fields only when present.
		$name = $request->get_param( 'name' );
		if ( ! empty( $name ) ) {
			$data['name'] = $name;
		}

		$return_url = $request->get_param( 'return_url' );
		if ( ! empty( $return_url ) ) {
			$data['return_url'] = $return_url;
		}

		return $data;
	}

	/**
	 * Sanitize line items array for PayPal API submission.
	 *
	 * @param array $line_items Raw line items from the REST request.
	 * @return array Sanitized line items.
	 */
	private static function sanitize_line_items( $line_items ) {
		$sanitized = array();

		foreach ( $line_items as $item ) {
			$clean_item = array(
				'name' => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '',
			);

			// Variants (product options with optional per-option pricing).
			if ( ! empty( $item['variants'] ) && is_array( $item['variants'] ) ) {
				$clean_item['variants'] = self::sanitize_variants( $item['variants'] );
			}

			// PayPal rejects a line item that specifies `unit_amount` at both the
			// product level and the variant level, so per-option prices replace
			// the product-level price rather than sitting alongside it.
			if ( ! PayPal_Attribute_Mapper::variants_have_pricing( $clean_item['variants'] ?? null ) ) {
				$clean_item['unit_amount'] = array(
					'currency_code' => isset( $item['unit_amount']['currency_code'] )
						? sanitize_text_field( $item['unit_amount']['currency_code'] )
						: 'USD',
					'value'         => isset( $item['unit_amount']['value'] )
						? sanitize_text_field( $item['unit_amount']['value'] )
						: '0.00',
				);
			}

			// Optional fields.
			if ( ! empty( $item['description'] ) ) {
				// The control is a textarea, so keep the line breaks PayPal stores.
				$clean_item['description'] = sanitize_textarea_field( $item['description'] );
			}
			if ( ! empty( $item['quantity'] ) ) {
				$clean_item['quantity'] = (string) max( 1, absint( $item['quantity'] ) );
			}

			// Adjustable quantity configuration.
			if ( ! empty( $item['adjustable_quantity'] ) && is_array( $item['adjustable_quantity'] ) ) {
				$clean_item['adjustable_quantity'] = array(
					'maximum' => isset( $item['adjustable_quantity']['maximum'] )
						? absint( $item['adjustable_quantity']['maximum'] )
						: 10,
				);
			}

			// Customer notes (custom checkout fields).
			if ( ! empty( $item['customer_notes'] ) && is_array( $item['customer_notes'] ) ) {
				$clean_notes = array();
				foreach ( $item['customer_notes'] as $note ) {
					if ( is_array( $note ) && ! empty( $note['label'] ) ) {
						$clean_notes[] = array(
							'label'    => sanitize_text_field( $note['label'] ),
							'required' => ! empty( $note['required'] ),
						);
					}
				}
				if ( ! empty( $clean_notes ) ) {
					$clean_item['customer_notes'] = $clean_notes;
				}
			}

			// The type decides how the value reads, so a type outside this list falls
			// back to PERCENTAGE and turns a flat 5.00 into 5%.
			if ( ! empty( $item['taxes'] ) && is_array( $item['taxes'] ) ) {
				$clean_taxes = array();
				$valid_types = array( 'PERCENTAGE', 'PREFERENCE', 'FLAT' );
				foreach ( $item['taxes'] as $tax ) {
					// No name: PayPal labels the tax itself, and requiring one here
					// threw the whole tax away.
					if ( is_array( $tax ) ) {
						$tax_type = isset( $tax['type'] ) ? sanitize_text_field( $tax['type'] ) : 'PERCENTAGE';
						if ( ! in_array( $tax_type, $valid_types, true ) ) {
							$tax_type = 'PERCENTAGE';
						}

						if ( 'PREFERENCE' === $tax_type ) {
							// The rate comes from the merchant's PayPal profile.
							$tax_value = 'PROFILE';
						} elseif ( 'FLAT' === $tax_type ) {
							// A flat tax is an amount, not a rate - keep a string as sent
							// so '1.50' does not become 1.5. PayPal validates it itself.
							$tax_value = trim( sanitize_text_field( (string) ( $tax['value'] ?? '0' ) ) );
							if ( '' === $tax_value ) {
								$tax_value = '0';
							}
						} else {
							$tax_value = (string) max( 0, floatval( $tax['value'] ?? 0 ) );
						}

						$clean_tax = array(
							'type'  => $tax_type,
							'value' => $tax_value,
						);

						// name is optional, so only send a real one - an empty string
						// is not a name.
						if ( ! empty( $tax['name'] ) ) {
							$clean_tax['name'] = sanitize_text_field( $tax['name'] );
						}

						$clean_taxes[] = $clean_tax;
					}
				}
				if ( ! empty( $clean_taxes ) ) {
					$clean_item['taxes'] = $clean_taxes;
				}
			}

			// An id of only whitespace or tags sanitizes down to '', and PayPal rejects an
			// empty one, so drop it.
			$product_id = sanitize_text_field( (string) ( $item['product_id'] ?? '' ) );
			if ( '' !== $product_id ) {
				$clean_item['product_id'] = $product_id;
			}

			if ( ! empty( $item['images'] ) && is_array( $item['images'] ) ) {
				$clean_images = self::sanitize_images( $item['images'], true );
				if ( ! empty( $clean_images ) ) {
					$clean_item['images'] = $clean_images;
				}
			}

			foreach ( array( 'shipping', 'handling', 'discounts' ) as $field ) {
				if ( ! empty( $item[ $field ] ) && is_array( $item[ $field ] ) ) {
					$clean_amounts = self::sanitize_amount_list( $item[ $field ] );
					if ( ! empty( $clean_amounts ) ) {
						$clean_item[ $field ] = $clean_amounts;
					}
				}
			}

			// Send it even when off - omit it and PayPal turns address collection back on.
			if ( isset( $item['collect_shipping_address'] ) ) {
				$clean_item['collect_shipping_address'] = (bool) $item['collect_shipping_address'];
			}

			$sanitized[] = $clean_item;
		}

		return $sanitized;
	}

	/**
	 * Sanitize an image list for PayPal API submission.
	 *
	 * Line-item images are capped at five with exactly one primary: the one flagged,
	 * or else the first. A variant option takes one image and no flag.
	 *
	 * @since 0.15.0
	 *
	 * @param array $images       Raw entries from the REST request.
	 * @param bool  $is_line_item Whether these are the line item's images rather than an option's.
	 * @return array Sanitized entries, each with asset_id and, on a line item, is_primary.
	 */
	private static function sanitize_images( array $images, $is_line_item ) {
		$limit      = $is_line_item ? PayPal_Attribute_Mapper::MAX_PRODUCT_IMAGES : 1;
		$clean      = array();
		$primary_at = null;

		foreach ( $images as $image ) {
			$asset_id = is_array( $image ) ? trim( sanitize_text_field( (string) ( $image['asset_id'] ?? '' ) ) ) : '';
			if ( '' === $asset_id ) {
				continue;
			}
			if ( null === $primary_at && ! empty( $image['is_primary'] ) ) {
				$primary_at = count( $clean );
			}
			$clean[] = array( 'asset_id' => $asset_id );
			if ( count( $clean ) >= $limit ) {
				break;
			}
		}

		if ( $is_line_item ) {
			$primary_at ??= 0;
			foreach ( $clean as $index => $image ) {
				$clean[ $index ]['is_primary'] = ( $index === $primary_at );
			}
		}

		return $clean;
	}

	/**
	 * Sanitize a shipping, handling or discount list for PayPal API submission.
	 *
	 * All three take a type, a value, and for per-unit shipping a rate per extra unit.
	 * The type passes through as sent, so one set in PayPal's dashboard survives a PUT.
	 *
	 * @param array $amounts Raw entries from the REST request.
	 * @return array Sanitized entries.
	 */
	private static function sanitize_amount_list( $amounts ) {
		$clean = array();

		foreach ( $amounts as $amount ) {
			// A zero is a legitimate amount, and in a zero-decimal currency it is
			// written "0", which empty() would throw away.
			if ( ! is_array( $amount ) || ! isset( $amount['value'] ) || '' === (string) $amount['value'] ) {
				continue;
			}

			$clean_amount = array(
				'type'  => isset( $amount['type'] ) ? sanitize_text_field( $amount['type'] ) : 'FLAT',
				'value' => sanitize_text_field( (string) $amount['value'] ),
			);

			if ( isset( $amount['additional_unit_value'] ) && '' !== (string) $amount['additional_unit_value'] ) {
				$clean_amount['additional_unit_value'] = sanitize_text_field( (string) $amount['additional_unit_value'] );
			}

			$clean[] = $clean_amount;
		}

		return $clean;
	}

	/**
	 * Sanitize variant dimensions and options.
	 *
	 * @param array $variants Raw variants data from the REST request.
	 * @return array Sanitized variants.
	 */
	private static function sanitize_variants( $variants ) {
		$clean = array();

		if ( ! empty( $variants['dimensions'] ) && is_array( $variants['dimensions'] ) ) {
			$clean_dims = array();
			foreach ( $variants['dimensions'] as $dimension ) {
				if ( ! is_array( $dimension ) ) {
					continue;
				}
				$clean_dim = array(
					'name'    => isset( $dimension['name'] ) ? sanitize_text_field( $dimension['name'] ) : '',
					'primary' => ! empty( $dimension['primary'] ),
				);

				if ( ! empty( $dimension['options'] ) && is_array( $dimension['options'] ) ) {
					$clean_opts = array();
					foreach ( $dimension['options'] as $option ) {
						if ( ! is_array( $option ) ) {
							continue;
						}
						$clean_opt = array(
							'label' => isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : '',
						);
						// Per-option pricing, on the primary dimension only. The
						// editor sends an empty value for un-priced options —
						// that's "no price", not a price of zero, and passing it
						// through would make PayPal see variant-level pricing.
						if ( $clean_dim['primary'] && ! empty( $option['unit_amount'] ) && is_array( $option['unit_amount'] ) ) {
							$value = trim( sanitize_text_field( (string) ( $option['unit_amount']['value'] ?? '' ) ) );
							if ( '' !== $value ) {
								$clean_opt['unit_amount'] = array(
									'currency_code' => isset( $option['unit_amount']['currency_code'] )
										? sanitize_text_field( $option['unit_amount']['currency_code'] )
										: 'USD',
									'value'         => $value,
								);
							}
						}
						// One image per option, on the primary group only: PayPal rejects
						// an image on any other group.
						if ( $clean_dim['primary'] && ! empty( $option['images'] ) && is_array( $option['images'] ) ) {
							$clean_images = self::sanitize_images( $option['images'], false );
							if ( ! empty( $clean_images ) ) {
								$clean_opt['images'] = $clean_images;
							}
						}
						$clean_opts[] = $clean_opt;
					}
					$clean_dim['options'] = $clean_opts;
				}

				$clean_dims[] = $clean_dim;
			}
			$clean['dimensions'] = $clean_dims;
		}

		return $clean;
	}

	/**
	 * Convert a PayPal API WP_Error into a REST-appropriate WP_Error with HTTP status.
	 *
	 * Preserves the original error code and message, extracting the HTTP status
	 * from the error data if available.
	 *
	 * @param WP_Error $error The API client error.
	 * @return WP_Error Error with appropriate REST status code.
	 */
	public static function api_error_to_rest_error( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = $data['status'] ?? 500;

		// Ensure we never return a 0 status (network errors).
		if ( 0 === $status || empty( $status ) ) {
			$status = 503;
		}

		$rest_data = array( 'status' => $status );

		// PayPal's debug ID is what their support resolves a failed request by, so
		// keep it for the editor and record it. Send only the code, not the message.
		if ( ! empty( $data['paypal_debug_id'] ) ) {
			$rest_data['paypal_debug_id'] = $data['paypal_debug_id'];
			PayPal_Tracks::record_event(
				'jetpack_paypal_api_error',
				array(
					'environment' => PayPal_OAuth::get_environment(),
					'error_code'  => $error->get_error_code(),
					'status'      => (int) $status,
					'debug_id'    => $data['paypal_debug_id'],
				)
			);
		}

		// WordPress.com's own error code, for the editor.
		if ( ! empty( $data['platform_error_code'] ) ) {
			$rest_data['platform_error_code'] = $data['platform_error_code'];
		}

		return new WP_Error(
			$error->get_error_code(),
			$error->get_error_message(),
			$rest_data
		);
	}
}
