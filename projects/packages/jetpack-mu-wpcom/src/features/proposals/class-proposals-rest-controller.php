<?php
/**
 * REST routes that let WordPress.com reach proposals on Atomic sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use Automattic\Jetpack\Connection\Rest_Authentication;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Thin wrappers over the Proposals API, for requests WordPress.com signs as the user.
 */
class Proposals_REST_Controller {

	const REST_NAMESPACE = 'wpcom/v2';

	const BASE = '/proposals';

	/**
	 * Register the routes.
	 */
	public static function register_routes(): void {
		$permission = array( __CLASS__, 'check_permission' );
		$id         = self::BASE . '/(?P<id>\d+)';
		$hash       = array(
			'type'     => 'string',
			'required' => true,
		);
		$context    = array(
			'client' => array( 'type' => 'string' ),
			'agent'  => array( 'type' => 'string' ),
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::BASE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_proposals' ),
					'permission_callback' => $permission,
					'args'                => array(
						'status'  => array(
							'type'     => 'array',
							'required' => true,
							'items'    => array(
								'type' => 'string',
								'enum' => array_keys( Proposal_Store::STATUSES ),
							),
						),
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_proposal' ),
					'permission_callback' => $permission,
					'args'                => array(
						'title' => array(
							'type'     => 'string',
							'required' => true,
						),
						'posts' => array(
							'type'     => 'array',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			$id,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_proposal' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_proposal' ),
					'permission_callback' => $permission,
					'args'                => array(
						'title' => array( 'type' => 'string' ),
						'posts' => array( 'type' => 'array' ),
					),
				),
			)
		);
		// Jetpack refuses signed requests other than GET and POST, so discard is not a DELETE.
		register_rest_route(
			self::REST_NAMESPACE,
			$id . '/discard',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'discard_proposal' ),
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			$id . '/apply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'apply_proposal' ),
				'permission_callback' => $permission,
				'args'                => array( 'hash' => $hash ) + $context,
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			$id . '/reject',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reject_proposal' ),
				'permission_callback' => $permission,
				'args'                => array(
					'hash' => $hash,
					'note' => array( 'type' => 'string' ),
				) + $context,
			)
		);
	}

	/**
	 * Only requests WordPress.com signs with the user's token, which keeps out cookie, application password and blog-token callers.
	 *
	 * @return true|WP_Error
	 */
	public static function check_permission() {
		if ( ! Rest_Authentication::is_signed_with_user_token() ) {
			return new WP_Error( 'rest_forbidden', 'Proposals are only available through WordPress.com.', array( 'status' => rest_authorization_required_code() ) );
		}
		return Proposals::check_available() ?? true;
	}

	/**
	 * List proposals.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_proposals( WP_REST_Request $request ) {
		$result = Proposals::query(
			(array) $request['status'],
			$request['post_id'] ? 'post:' . (int) $request['post_id'] : null
		);
		return self::respond( is_wp_error( $result ) ? $result : array( 'proposals' => $result ) );
	}

	/**
	 * Create a proposal.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_proposal( WP_REST_Request $request ) {
		$result = Proposals::create( (string) $request['title'], (array) $request['posts'] );
		return self::respond( is_wp_error( $result ) ? $result : Proposals::to_response( $result['proposal'], $result['warnings'] ), 201 );
	}

	/**
	 * Read a proposal the user can manage or review.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_proposal( WP_REST_Request $request ) {
		$proposal = Proposals::get( (int) $request['id'] );
		if ( ! $proposal || ! ( Proposals::current_user_can_manage( $proposal ) || Proposals::current_user_can_review( $proposal ) ) ) {
			return Proposals::not_found();
		}
		return self::respond( Proposals::to_response( $proposal ) );
	}

	/**
	 * Revise a proposal.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_proposal( WP_REST_Request $request ) {
		$result = Proposals::update(
			(int) $request['id'],
			isset( $request['title'] ) ? (string) $request['title'] : null,
			isset( $request['posts'] ) ? (array) $request['posts'] : null
		);
		return self::respond( is_wp_error( $result ) ? $result : Proposals::to_response( $result['proposal'], $result['warnings'] ) );
	}

	/**
	 * Discard a proposal.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function discard_proposal( WP_REST_Request $request ) {
		$result = Proposals::discard( (int) $request['id'] );
		return self::respond( is_wp_error( $result ) ? $result : Proposals::to_response( $result ) );
	}

	/**
	 * Apply the version of a proposal the person approved.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function apply_proposal( WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Proposals::apply( $id, (string) $request['hash'], self::review_context( $request ) );
		return self::respond( is_wp_error( $result ) ? $result : self::read( $id ) );
	}

	/**
	 * Reject a proposal, with the person's note.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reject_proposal( WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Proposals::reject( $id, (string) $request['hash'], (string) ( $request['note'] ?? '' ), self::review_context( $request ) );
		return self::respond( is_wp_error( $result ) ? $result : self::read( $id ) );
	}

	/**
	 * A proposal as it stands after a review.
	 *
	 * @param int $id Proposal ID.
	 * @return array|WP_Error
	 */
	private static function read( int $id ) {
		$proposal = Proposals::get( $id );
		return $proposal ? Proposals::to_response( $proposal ) : Proposals::not_found();
	}

	/**
	 * The client and agent WordPress.com recorded with an apply or reject.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{client?: string, agent?: string}
	 */
	private static function review_context( WP_REST_Request $request ): array {
		return array_filter(
			array(
				'client' => (string) ( $request['client'] ?? '' ),
				'agent'  => (string) ( $request['agent'] ?? '' ),
			)
		);
	}

	/**
	 * Engine errors carry no status unless one matters, and REST would report them as 500.
	 *
	 * @param array|WP_Error $result Response body, or an engine error.
	 * @param int            $status Status for a success.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function respond( $result, int $status = 200 ) {
		if ( ! is_wp_error( $result ) ) {
			return new WP_REST_Response( $result, $status );
		}
		$data = $result->get_error_data();
		if ( ! isset( $data['status'] ) ) {
			$data           = is_array( $data ) ? $data : array();
			$data['status'] = 'proposal_not_saved' === $result->get_error_code() ? 500 : 400;
			$result->add_data( $data );
		}
		return $result;
	}
}
