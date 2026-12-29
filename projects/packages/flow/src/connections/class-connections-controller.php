<?php
/**
 * REST API for services and connections.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Flow;
use Automattic\Jetpack\Flow\REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Lists services and manages connections. Responses never include secrets.
 */
class Connections_Controller {

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$can       = array( Flow::class, 'current_user_can_manage' );
		$save_args = array(
			'fields' => array(
				'type'    => 'object',
				'default' => array(),
			),
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/integrations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_integrations' ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/integrations/(?P<id>[a-z0-9_]+)/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'integration_status' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'disconnect_integration' ),
					'permission_callback' => $can,
				),
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/connections',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_connections' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => static fn( $request ) => rest_ensure_response( Connection_Store::create( $request['integration'], $request['fields'] ) ),
					'permission_callback' => $can,
					'args'                => $save_args + array(
						'integration' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/connections/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => static fn( $request ) => rest_ensure_response( Connection_Store::update( (int) $request['id'], $request['fields'] ) ),
					'permission_callback' => $can,
					'args'                => $save_args,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => static fn( $request ) => rest_ensure_response( Connection_Store::delete( (int) $request['id'] ) ? array( 'deleted' => true ) : Connection_Store::not_found() ),
					'permission_callback' => $can,
				),
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/connections/(?P<id>\d+)/recipients',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static fn( $request ) => rest_ensure_response( Connection_Store::recipients( (int) $request['id'] ) ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/connections/(?P<id>\d+)/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'test_connection' ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/services',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'add_service' ),
				'permission_callback' => $can,
				'args'                => array(
					'description' => array(
						'type'    => 'string',
						'default' => '',
					),
					'definition'  => array( 'type' => 'object' ),
				),
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/services/(?P<id>other_[a-z0-9_]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => static function ( $request ) {
					$deleted = Custom_Services::delete( $request['id'] );
					return rest_ensure_response( is_wp_error( $deleted ) ? $deleted : array( 'deleted' => true ) );
				},
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/services/hook/(?P<token>[a-f0-9]{64})',
			array(
				'methods'             => WP_REST_Server::READABLE . ', ' . WP_REST_Server::CREATABLE,
				'callback'            => array( Custom_Services::class, 'receive' ),
				'permission_callback' => '__return_true', // The long secret in the URL is the credential.
			)
		);

		register_rest_route(
			REST_Controller::API_NAMESPACE,
			'/connections/hook/(?P<token>[a-f0-9]{64})',
			array(
				'methods'             => WP_REST_Server::READABLE . ', ' . WP_REST_Server::CREATABLE,
				'callback'            => array( Service_Events::class, 'receive' ),
				'permission_callback' => '__return_true', // The same goes for this one.
			)
		);
	}

	/**
	 * Services and what each needs to connect.
	 *
	 * @return \WP_REST_Response
	 */
	public static function list_integrations() {
		$out = array();
		foreach ( Integrations::all() as $integration ) {
			$out[] = array(
				'id'            => $integration->id(),
				'label'         => $integration->label(),
				'storage'       => $integration->storage(),
				'fields'        => $integration->connection_fields(),
				'instructions'  => $integration->instructions(),
				'plan_required' => ! Plan::has( $integration->plan_feature() ),
			)
			+ ( $integration instanceof Custom_Service ? $integration->details() : array() )
			+ ( $integration instanceof WPCOM_Integration ? array( 'setup' => $integration->setup() ) : array() );
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Add a service from a complete definition, or let AI write one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function add_service( $request ) {
		$service = $request['definition']
			? Custom_Services::add( $request['definition'] )
			: Custom_Services::draft( $request['description'] );
		return rest_ensure_response( is_wp_error( $service ) ? $service : array( 'id' => $service->id() ) );
	}

	/**
	 * Saved connections and the flows that use each.
	 *
	 * @return \WP_REST_Response
	 */
	public static function list_connections() {
		return rest_ensure_response(
			array_map(
				static function ( $connection ) {
					$integration = Integrations::get( $connection['integration'] );
					return array(
						'settings' => (object) $connection['settings'],
						'used_by'  => Connection_Store::used_by( $connection['id'] ),
						'problem'  => Service_Events::problem( $connection['id'] ),
						'url'      => $integration ? $integration->account_url( $connection['label'] ) : '',
					) + $connection;
				},
				Connection_Store::all()
			)
		);
	}

	/**
	 * Whether a service is connected. Separate from the list because WordPress.com services need a remote request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function integration_status( $request ) {
		$integration = Integrations::get( $request['id'] );
		return $integration
			? rest_ensure_response(
				( $integration instanceof WPCOM_Integration ? $integration->status() : array(
					'connected' => $integration->is_connected(),
					'accounts'  => $integration->accounts(),
				) ) + array( 'plan_required' => ! Plan::has_now( $integration->plan_feature() ) )
			)
			: new \WP_Error( 'not_found', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
	}

	/**
	 * Disconnect the user's account of a service that has one account per user on WordPress.com.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function disconnect_integration( $request ) {
		$integration = Integrations::get( $request['id'] );
		if ( ! $integration instanceof Google_Drive ) {
			return new \WP_Error( 'not_found', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
		}
		return $integration->disconnect()
			? rest_ensure_response( array( 'deleted' => true ) )
			: new \WP_Error( 'not_disconnected', __( 'Could not disconnect. Try again.', 'jetpack-flow-pkg' ), array( 'status' => 502 ) );
	}

	/**
	 * Check a connection against its service, and list who it can send to.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function test_connection( $request ) {
		$result = Connection_Store::test( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$recipients = Connection_Store::recipients( (int) $request['id'] );
		return rest_ensure_response(
			array(
				'ok'         => true,
				'checked'    => Connection_Store::is_checked( (int) $request['id'] ),
				'recipients' => is_wp_error( $recipients ) ? array() : $recipients,
			)
		);
	}
}
