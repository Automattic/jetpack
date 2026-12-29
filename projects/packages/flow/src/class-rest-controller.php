<?php
/**
 * REST API for the Flow dashboard and inbound events.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Custom_Triggers;
use Automattic\Jetpack\Flow\Triggers\Payload;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers the jetpack-flow/v1 routes.
 */
class REST_Controller {

	const API_NAMESPACE = 'jetpack-flow/v1';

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
		register_rest_route(
			self::API_NAMESPACE,
			'/catalog',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_catalog' ),
				'permission_callback' => array( Flow::class, 'current_user_can_manage' ),
			)
		);

		$can = array( Flow::class, 'current_user_can_manage' );

		register_rest_route(
			self::API_NAMESPACE,
			'/flows',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static fn() => rest_ensure_response( Flow_Check::with_problems( Flow_Store::all() ) ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => static fn( $request ) => self::respond( Flow_Store::save( (array) $request->get_json_params() ) ),
					'permission_callback' => $can,
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/flows/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static fn( $request ) => self::respond( Flow_Store::get( (int) $request['id'] ) ?? self::not_found() ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => static fn( $request ) => self::respond( Flow_Store::save( (array) $request->get_json_params(), (int) $request['id'] ) ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => static fn( $request ) => self::respond( Flow_Store::delete( (int) $request['id'] ) ? array( 'deleted' => true ) : self::not_found() ),
					'permission_callback' => $can,
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/flows/draft',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static fn( $request ) => self::respond( Flow_Store::save_draft( (array) $request->get_json_params() ) ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/flows/(?P<id>\d+)/draft',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => static fn( $request ) => self::respond( Flow_Store::save_draft( (array) $request->get_json_params(), (int) $request['id'] ) ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => static fn( $request ) => self::respond( Flow_Store::discard_draft( (int) $request['id'] ) ),
					'permission_callback' => $can,
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/content-types',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function ( $request ) {
					$type = (string) $request->get_param( 'post_type' );
					if ( null !== $request->get_param( 'terms' ) ) {
						return rest_ensure_response( Triggers\Post_Triggers::terms( $type, $request->get_param( 'terms' ) ) );
					}
					return rest_ensure_response( '' === $type ? Items::post_types() : Items::meta_fields( $type ) );
				},
				'permission_callback' => $can,
				'args'                => array(
					'post_type' => array( 'type' => 'string' ),
					'terms'     => array(
						'type' => 'string',
						'enum' => array( 'category', 'tag' ),
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/content-types/find',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static fn( $request ) => self::respond( Source_Finder::find( (string) $request->get_param( 'description' ) ) ),
				'permission_callback' => $can,
				'args'                => array(
					'description' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/decide',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static function ( $request ) {
					$answers = Decisions\Decision_Service::ask( $request->get_param( 'state' ), (array) $request->get_param( 'questions' ) );
					return self::respond( is_wp_error( $answers ) ? $answers : $answers->to_array() );
				},
				'permission_callback' => $can,
				'args'                => array(
					'state'     => array(
						'type'     => array( 'string', 'object' ),
						'required' => true,
					),
					'questions' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/flows/(?P<id>\d+)/enabled',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static fn( $request ) => self::respond( Flow_Store::set_enabled( (int) $request['id'], (bool) $request->get_param( 'enabled' ) ) ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/triggers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static fn() => rest_ensure_response( (object) Custom_Triggers::all() ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => static fn( $request ) => self::respond( Custom_Triggers::add( $request['description'], $request['hook'] ) ),
					'permission_callback' => $can,
					'args'                => array(
						'description' => array(
							'type'     => 'string',
							'required' => true,
						),
						'hook'        => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/triggers/(?P<id>custom_[a-f0-9]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => static function ( $request ) {
					$deleted = Custom_Triggers::delete( $request['id'] );
					return self::respond( is_wp_error( $deleted ) ? $deleted : array( 'deleted' => true ) );
				},
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/runs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static fn( $request ) => rest_ensure_response( Run_Store::search( $request->get_params() ) ),
				'permission_callback' => $can,
				'args'                => Run_Store::filters(),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/runs/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static fn( $request ) => self::respond( Run_Store::get( (int) $request['id'] ) ?? new \WP_Error( 'not_found', __( 'Run not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) ) ),
				'permission_callback' => $can,
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/plan',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'plan' ),
				'permission_callback' => array( Flow::class, 'current_user_can_manage' ),
				'args'                => array(
					'prompt'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'triggers'   => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'actions'    => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'recipients' => array(
						'type'    => 'array',
						'items'   => array(
							'type'       => 'object',
							'properties' => array_fill_keys( array( 'action', 'connection', 'value', 'label' ), array( 'type' => 'string' ) ),
						),
						'default' => array(),
					),
					'flow'       => array( 'type' => 'object' ),
					'focus'      => array(
						'type'       => 'object',
						'properties' => array(
							'kind' => array(
								'type' => 'string',
								'enum' => array( 'step', 'new_step', 'trigger', 'new_trigger' ),
							),
							'id'   => array( 'type' => 'string' ),
						),
					),
					'question'   => array(
						'type'       => 'object',
						'properties' => array(
							'step'  => array( 'type' => 'string' ),
							'field' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => static fn() => rest_ensure_response( Settings::get() ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => static fn( $request ) => self::respond( Settings::save( $request->get_params() ) ),
					'permission_callback' => $can,
					'args'                => Settings::schema(),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/setup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static fn( $request ) => rest_ensure_response( Setup_Guide::steps( $request->get_param( 'flow' ) ) ),
				'permission_callback' => $can,
				'args'                => array(
					'flow' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => static fn( $request ) => self::respond( Preview::run( $request->get_param( 'flow' ), (string) $request->get_param( 'about' ) ) ),
				'permission_callback' => $can,
				'args'                => array(
					'flow'  => array(
						'type'     => 'object',
						'required' => true,
					),
					'about' => Run_Store::filters()['about'],
				),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/name',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'suggest_name' ),
				'permission_callback' => array( Flow::class, 'current_user_can_manage' ),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/events/(?P<trigger>[a-z_]+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'receive_event' ),
				'permission_callback' => array( __CLASS__, 'check_inbound_token' ),
			)
		);

		register_rest_route(
			self::API_NAMESPACE,
			'/hooks/(?P<token>[A-Za-z0-9]{32,})',
			array(
				'methods'             => WP_REST_Server::READABLE . ', ' . WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'receive_hook' ),
				'permission_callback' => '__return_true', // The long secret in the URL is the credential.
			)
		);
	}

	/**
	 * Queue the flow behind a secret inbound URL.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive_hook( $request ) {
		$flow = Flow_Store::find_by_token( (string) $request['token'] );
		if ( ! $flow ) {
			return new \WP_Error( 'not_found', __( 'Not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
		}

		$fields = array_merge( (array) $request->get_query_params(), (array) $request->get_body_params(), (array) $request->get_json_params() );
		$data   = array( 'method' => $request->get_method() ) + Payload::flatten( $fields );

		$run = Engine::queue_flow( $flow, 'inbound_event', $data, Runner::chain_from_request( $request ) );
		return is_wp_error( $run ) ? $run : rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Catalog plus site data the dashboard needs.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_catalog() {
		$users = array();
		foreach ( get_users(
			array(
				'number'  => 200,
				'orderby' => 'display_name',
			)
		) as $user ) {
			$users[] = array(
				'value' => (string) $user->ID,
				'label' => sprintf( '%s (%s)', $user->display_name, $user->user_email ),
			);
		}

		$roles = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[] = array(
				'value' => $slug,
				'label' => translate_user_role( $name ),
			);
		}

		return rest_ensure_response(
			array_merge(
				Catalog::for_rest(),
				array(
					'users'              => $users,
					'roles'              => $roles,
					'examples'           => Examples::all(),
					'example_categories' => Examples::categories(),
					'connectors_url'     => AI::connect_url(),
					'inbound_url'        => add_query_arg( 'token', Flow_Store::inbound_token(), rest_url( self::API_NAMESPACE . '/events/' ) ),
				)
			)
		);
	}

	/**
	 * Wrap a result for REST.
	 *
	 * @param mixed $result Data or WP_Error.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function respond( $result ) {
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Standard 404.
	 *
	 * @return \WP_Error
	 */
	private static function not_found() {
		return new \WP_Error( 'not_found', __( 'Flow not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
	}

	/**
	 * Plan flows from a description, or change the given flow.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function plan( $request ) {
		return rest_ensure_response(
			Planner::plan(
				(string) $request->get_param( 'prompt' ),
				array(
					'triggers'   => $request->get_param( 'triggers' ),
					'actions'    => $request->get_param( 'actions' ),
					'recipients' => $request->get_param( 'recipients' ),
				),
				$request->get_param( 'flow' ),
				$request->get_param( 'focus' ),
				$request->get_param( 'question' )
			)
		);
	}

	/**
	 * Suggest a short name for a flow: AI when available, else its default name.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function suggest_name( $request ) {
		$flow = Flow_Store::sanitize_one( $request->get_param( 'flow' ) );
		$name = '';
		if ( $flow && $flow['steps'] ) {
			$name = Planner::suggest_name( $flow );
			if ( '' === $name ) {
				$name = Flow_Store::default_name( $flow );
			}
		}
		return rest_ensure_response( array( 'name' => $name ) );
	}

	/**
	 * Accept an event posted by an external service such as Monitor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive_event( $request ) {
		$trigger = (string) $request['trigger'];
		if ( empty( Catalog::triggers()[ $trigger ]['inbound'] ) ) {
			return new \WP_Error( 'unknown_trigger', __( 'Unknown trigger.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
		}

		$payload = array();
		foreach ( (array) $request->get_json_params() as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$payload[ sanitize_key( $key ) ] = sanitize_text_field( (string) $value );
			}
		}

		Engine::fire( $trigger, $payload, Runner::chain_from_request( $request ) );
		return rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Check the shared secret on inbound events.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function check_inbound_token( $request ) {
		return hash_equals( Flow_Store::inbound_token(), (string) $request->get_param( 'token' ) );
	}
}
