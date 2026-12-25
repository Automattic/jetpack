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
			'label'  => array( 'type' => 'string' ),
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
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'integration_status' ),
				'permission_callback' => $can,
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
					'callback'            => static fn( $request ) => rest_ensure_response( Connection_Store::create( $request['integration'], (string) $request['label'], $request['fields'] ) ),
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
					'callback'            => static fn( $request ) => rest_ensure_response( Connection_Store::update( (int) $request['id'], $request['label'], $request['fields'] ) ),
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
			'/connections/(?P<id>\d+)/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'test_connection' ),
				'permission_callback' => $can,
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
				'plan_required' => ! Plan::has( $integration->plan_feature() ),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Saved connections and the flows that use each.
	 *
	 * @return \WP_REST_Response
	 */
	public static function list_connections() {
		return rest_ensure_response(
			array_map(
				static fn( $connection ) => array(
					'settings' => (object) $connection['settings'],
					'used_by'  => Connection_Store::used_by( $connection['id'] ),
				) + $connection,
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
				array(
					'connected'     => $integration->is_connected(),
					'accounts'      => $integration->accounts(),
					'plan_required' => ! Plan::has_now( $integration->plan_feature() ),
				)
			)
			: new \WP_Error( 'not_found', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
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
				'recipients' => is_wp_error( $recipients ) ? array() : $recipients,
			)
		);
	}
}
