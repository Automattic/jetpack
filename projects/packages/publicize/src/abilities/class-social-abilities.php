<?php
/**
 * Jetpack Social Abilities Registration.
 *
 * @package automattic/jetpack-publicize
 */

namespace Automattic\Jetpack\Publicize\Abilities;

use Automattic\Jetpack\Publicize\Publicize_Utils;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers Jetpack Social abilities with the WordPress Abilities API.
 *
 * Each ability calls the matching `wpcom/v2/publicize` REST route in-process, so
 * the route's own permission and ownership checks run and Jetpack and WordPress.com
 * sites share one code path. Creating a connection needs OAuth and stays in the UI.
 *
 * - `jetpack-social/get-connections` — list the connected social accounts.
 * - `jetpack-social/share-post` — share a published post to its connections now.
 * - `jetpack-social/delete-connection` — remove one connection.
 * - `jetpack-social/get-share-history` — list where one post was shared.
 * - `jetpack-social/get-scheduled-shares` — list the shares waiting to go out.
 */
class Social_Abilities extends Registrar {

	const CONNECTIONS_ROUTE       = '/wpcom/v2/publicize/connections';
	const SHARE_POST_ROUTE        = '/wpcom/v2/publicize/share-post';
	const SHARE_STATUS_ROUTE      = '/wpcom/v2/publicize/share-status';
	const SCHEDULED_ACTIONS_ROUTE = '/wpcom/v2/publicize/scheduled-actions';
	const MAX_SKIPPED             = 100;
	const DEFAULT_PER_PAGE        = 20;
	const MAX_PER_PAGE            = 100;
	const SCHEDULED_SHARES_LIMIT  = 100;

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Return the ability category slug.
	 *
	 * @return string
	 */
	public static function get_category_slug(): string {
		return 'jetpack-social';
	}

	/**
	 * Return the ability category definition.
	 *
	 * @return array
	 */
	public static function get_category_definition(): array {
		return array(
			'label'       => __( 'Jetpack Social', 'jetpack-publicize-pkg' ),
			'description' => 'Abilities for the social networks connected to the site and for sharing posts to them.',
		);
	}

	/**
	 * Register the category only while Jetpack Social sharing is on.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( self::social_is_on() ) {
			parent::register_category();
		}
	}

	/**
	 * Register the abilities only while Jetpack Social sharing is on.
	 *
	 * With the Publicize module off, its REST routes do not exist and every call would fail.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( self::social_is_on() ) {
			parent::register_abilities();
		}
	}

	/**
	 * Is Jetpack Social sharing turned on for this site?
	 *
	 * @return bool
	 */
	private static function social_is_on(): bool {
		/**
		 * Filters whether the Jetpack Social abilities register. Defaults to whether the Publicize module is active.
		 *
		 * @since 0.90.0
		 *
		 * @param bool $should_load Whether to register the Jetpack Social abilities.
		 */
		return (bool) apply_filters( 'jetpack_social_abilities_should_load', Publicize_Utils::is_publicize_active() );
	}

	/**
	 * Return the abilities this Registrar exposes, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_abilities(): array {
		$connection_id_schema = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'Connection ID from the list of the site\'s social connections.',
		);

		$mcp = array(
			'public' => true,
			'type'   => 'tool',
		);

		$paging = array(
			'page'     => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'default'     => 1,
				'description' => 'Page of results to return.',
			),
			'per_page' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => self::MAX_PER_PAGE,
				'default'     => self::DEFAULT_PER_PAGE,
				'description' => 'Results per page.',
			),
		);

		$read_meta = array(
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => $mcp,
		);

		return array(
			'jetpack-social/get-connections'      => array(
				'label'               => __( 'Get social connections', 'jetpack-publicize-pkg' ),
				'description'         => 'List the social network accounts connected to this site through Jetpack Social. `shared` is true when every author on the site can use the connection. Filter by `service_name` (for example facebook or linkedin). Set `test_connections` to check each connection against its network, which is slower; `status` is then ok, broken or must_reauth, and is null without it. A connection that is not ok cannot publish until it is reconnected in the Jetpack Social settings. Returns an empty list when nothing is connected. On a Jetpack site the current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'service_name'     => array(
							'type'        => 'string',
							'description' => 'Only return connections to this network, for example facebook.',
							'pattern'     => '^[a-z0-9_-]+$',
						),
						'test_connections' => array(
							'type'        => 'boolean',
							'description' => 'Check each connection against its network before answering.',
							'default'     => false,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total'       => array( 'type' => 'integer' ),
						'connections' => array(
							'type'  => 'array',
							'items' => self::connection_schema(),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_connections' ),
				'permission_callback' => array( __CLASS__, 'can_view_connections' ),
				'meta'                => $read_meta,
			),
			'jetpack-social/share-post'           => array(
				'label'               => __( 'Share a post to social networks', 'jetpack-publicize-pkg' ),
				'description'         => 'Share one published post to the site\'s connected social networks right now, as a new public post on each network. `connections` in the result counts the working accounts the share goes to. Each connection is checked against its network first, and the call returns an error when no working connection would receive the share. The shares are queued and go out in the background, so the call returns before they are posted. Each call publishes again, so repeating it posts a duplicate. Publishing a post can already share it to the connections switched on for it, so calling this right after publishing can post duplicates. Only published posts without a password can be shared, and only post types that Jetpack Social supports (posts by default). `message` is optional text posted with the link. Connections listed in `skipped_connections` are left out. The sharing toggles in the post editor have no effect on this share, so pass a connection here to leave it out. Requires at least one working connection. Works on posts the user can edit. On a Jetpack site the current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'properties'           => array(
						'post_id'             => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the published post to share.',
						),
						'message'             => array(
							'type'        => 'string',
							'maxLength'   => 1000,
							'description' => 'Optional text to post with the link. When omitted or empty, a message saved on a connection is used, then the custom message saved on the post, then each network\'s default text built from the post title and link.',
						),
						'skipped_connections' => array(
							'type'        => 'array',
							'description' => 'Connection IDs to leave out of this share.',
							'items'       => $connection_id_schema,
							'maxItems'    => self::MAX_SKIPPED,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'queued'      => array( 'type' => 'boolean' ),
						'connections' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'share_post' ),
				'permission_callback' => array( __CLASS__, 'can_view_connections' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'      => false,
						'destructive'   => true,
						'idempotent'    => false,
						'openWorldHint' => true,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => $mcp,
				),
			),
			'jetpack-social/delete-connection'    => array(
				'label'               => __( 'Delete a social connection', 'jetpack-publicize-pkg' ),
				'description'         => 'Remove one connected social account from the site. Posts already shared stay on the network; future shares skip this account. A connection cannot be restored through abilities, because connecting an account needs a sign-in on the network in the Jetpack Social settings. Editors can delete any connection; other users can delete their own. An unknown connection_id returns an error. On a Jetpack site the current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'connection_id' ),
					'properties'           => array(
						'connection_id' => $connection_id_schema,
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'deleted'       => array( 'type' => 'boolean' ),
						'connection_id' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'delete_connection' ),
				'permission_callback' => array( __CLASS__, 'can_view_connections' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => $mcp,
				),
			),
			'jetpack-social/get-share-history'    => array(
				'label'               => __( 'Get a post\'s share history', 'jetpack-publicize-pkg' ),
				'description'         => 'List the times one published post was shared to social networks through Jetpack Social, newest first. Each share has a `status` of success or failure; `message` is the link to the post on the network when it worked and the error message when it failed. `shared_at` is an ISO 8601 date in UTC. `connection_id` is an id from jetpack-social/get-connections. Only shares made through connections that still exist and that the current user can use are listed; shares through an account that was later removed are left out. The list is also empty when the site cannot load its connections from WordPress.com. `total` counts every matching share, and `page` and `per_page` choose which ones come back. Returns an empty list for a post with no shares yet, and an error for a post that is not published. Works on posts the user can edit. A share queued with jetpack-social/share-post shows up here once the network has answered. On a Jetpack site, a user who is not connected to WordPress.com only sees shares made through connections shared with every author.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'properties'           => array(
						'post_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the published post.',
						),
					) + $paging,
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'total'   => array( 'type' => 'integer' ),
						'shares'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'status'        => array( 'type' => 'string' ),
									'message'       => array( 'type' => 'string' ),
									'shared_at'     => array( 'type' => array( 'string', 'null' ) ),
									'service_name'  => array( 'type' => 'string' ),
									'connection_id' => array( 'type' => 'integer' ),
									'external_name' => array( 'type' => 'string' ),
									'profile_link'  => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_share_history' ),
				'permission_callback' => array( __CLASS__, 'can_view_connections' ),
				'meta'                => $read_meta,
			),
			'jetpack-social/get-scheduled-shares' => array(
				'label'               => __( 'Get scheduled social shares', 'jetpack-publicize-pkg' ),
				'description'         => 'List the shares to social networks that are scheduled and have not gone out yet, soonest first. Pass `post_id` to list them for one post the user can edit. Without `post_id` the whole site is listed, which needs permission to edit other people\'s posts. `message` is the text that will be posted with the link. `scheduled_at` is an ISO 8601 date in UTC. `connection_id` is an id from jetpack-social/get-connections. At most the 100 most recently created scheduled shares are read, so `total` stops at 100. `truncated` is true when that limit was reached, which means there may be more scheduled shares that are not listed, including ones due sooner. `page` and `per_page` choose which of the listed ones come back. Returns an empty list when nothing is scheduled. Shares that already went out are in jetpack-social/get-share-history. On a Jetpack site the current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'post_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only list shares scheduled for this post.',
						),
					) + $paging,
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total'            => array( 'type' => 'integer' ),
						'truncated'        => array( 'type' => 'boolean' ),
						'scheduled_shares' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'            => array( 'type' => 'integer' ),
									'post_id'       => array( 'type' => 'integer' ),
									'connection_id' => array( 'type' => 'integer' ),
									'message'       => array( 'type' => 'string' ),
									'scheduled_at'  => array( 'type' => array( 'string', 'null' ) ),
								),
							),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_scheduled_shares' ),
				'permission_callback' => array( __CLASS__, 'can_view_connections' ),
				'meta'                => $read_meta,
			),
		);
	}

	/**
	 * Output schema for one connection.
	 *
	 * @return array
	 */
	private static function connection_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'connection_id'   => array( 'type' => 'integer' ),
				'service_name'    => array( 'type' => 'string' ),
				'service_label'   => array( 'type' => 'string' ),
				'display_name'    => array( 'type' => 'string' ),
				'external_handle' => array( 'type' => array( 'string', 'null' ) ),
				'profile_link'    => array( 'type' => 'string' ),
				'shared'          => array( 'type' => 'boolean' ),
				'status'          => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * Can the current user use Jetpack Social data (connections and shares)?
	 *
	 * @return bool
	 */
	public static function can_view_connections(): bool {
		return Publicize_Utils::current_user_can_access_publicize_data();
	}

	/**
	 * Execute jetpack-social/get-connections.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_connections( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$request = new WP_REST_Request( 'GET', self::CONNECTIONS_ROUTE );
		$request->set_param( 'test_connections', rest_sanitize_boolean( $input['test_connections'] ?? false ) );

		$items = self::dispatch( $request );
		if ( is_wp_error( $items ) ) {
			return $items;
		}

		$service     = isset( $input['service_name'] ) && is_string( $input['service_name'] ) ? $input['service_name'] : '';
		$connections = array();
		foreach ( (array) $items as $item ) {
			if ( ! is_array( $item ) || ( '' !== $service && ( $item['service_name'] ?? '' ) !== $service ) ) {
				continue;
			}
			$connections[] = array(
				'connection_id'   => (int) ( $item['connection_id'] ?? 0 ),
				'service_name'    => (string) ( $item['service_name'] ?? '' ),
				'service_label'   => (string) ( $item['service_label'] ?? '' ),
				'display_name'    => (string) ( $item['display_name'] ?? '' ),
				'external_handle' => isset( $item['external_handle'] ) ? (string) $item['external_handle'] : null,
				'profile_link'    => (string) ( $item['profile_link'] ?? '' ),
				'shared'          => ! empty( $item['shared'] ),
				'status'          => isset( $item['status'] ) ? (string) $item['status'] : null,
			);
		}

		return array(
			'total'       => count( $connections ),
			'connections' => $connections,
		);
	}

	/**
	 * Execute jetpack-social/share-post.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function share_post( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$post_id = (int) ( $input['post_id'] ?? 0 );
		$message = trim( (string) ( $input['message'] ?? '' ) );

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'jetpack_social_post_not_found', __( 'No post with that id.', 'jetpack-publicize-pkg' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'publish_post', $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'jetpack_social_cannot_share_post', __( 'You can only share posts you are allowed to edit.', 'jetpack-publicize-pkg' ), array( 'status' => 403 ) );
		}
		if ( 'publish' !== $post->post_status ) {
			return new WP_Error( 'jetpack_social_not_published', __( 'Only published posts can be shared.', 'jetpack-publicize-pkg' ), array( 'status' => 400 ) );
		}
		if ( '' !== $post->post_password ) {
			return new WP_Error( 'jetpack_social_password_protected', __( 'Password-protected posts cannot be shared.', 'jetpack-publicize-pkg' ), array( 'status' => 400 ) );
		}
		if ( ! self::post_type_is_shareable( $post->post_type ) ) {
			return new WP_Error( 'jetpack_social_post_type_not_shareable', __( 'Jetpack Social does not share this post type.', 'jetpack-publicize-pkg' ), array( 'status' => 400 ) );
		}

		// REST array validation also accepts a single ID or a comma-separated string, and abilities get the input unsanitized.
		$skipped = array_values( wp_parse_id_list( $input['skipped_connections'] ?? array() ) );

		$body = array(
			'message'             => $message,
			'async'               => true,
			// Send the list even when it is empty: WordPress.com drops the queued share without it.
			'skipped_connections' => $skipped,
		);

		// Without test_connections the route reports every status as null, so broken accounts would count as working.
		$list = new WP_REST_Request( 'GET', self::CONNECTIONS_ROUTE );
		$list->set_param( 'test_connections', true );
		$items = self::dispatch( $list );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$reachable = 0;
		foreach ( (array) $items as $item ) {
			$working = is_array( $item ) && ! in_array( $item['status'] ?? null, array( 'broken', 'must_reauth' ), true );
			if ( $working && ! in_array( (int) ( $item['connection_id'] ?? 0 ), $skipped, true ) ) {
				++$reachable;
			}
		}
		if ( 0 === $reachable ) {
			return new WP_Error(
				'jetpack_social_no_connections',
				__( 'No working social connection would receive this share. Call jetpack-social/get-connections to see the accounts and their status; connecting an account is done in the Jetpack Social settings.', 'jetpack-publicize-pkg' ),
				array( 'status' => 400 )
			);
		}

		// A JSON body is what the Jetpack-site proxy forwards to WordPress.com.
		$request = new WP_REST_Request( 'POST', self::SHARE_POST_ROUTE . '/' . $post_id );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );

		$result = self::dispatch( $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$data = (array) $result;
		if ( ! empty( $data['errors'] ) && empty( $data['results'] ) ) {
			return new WP_Error( 'jetpack_social_share_failed', __( 'No connection accepted the share. Call jetpack-social/get-connections to check their status.', 'jetpack-publicize-pkg' ) );
		}

		return array(
			'post_id'     => $post_id,
			'queued'      => true,
			'connections' => $reachable,
		);
	}

	/**
	 * Execute jetpack-social/delete-connection.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function delete_connection( $input = null ) {
		$input         = is_array( $input ) ? $input : array();
		$connection_id = (int) ( $input['connection_id'] ?? 0 );

		$result = self::dispatch( new WP_REST_Request( 'DELETE', self::CONNECTIONS_ROUTE . '/' . $connection_id ) );
		if ( is_wp_error( $result ) ) {
			// The route answers an unknown id with a generic failure; confirm against the list.
			if ( empty( $result->get_error_data()['status'] ) && ! self::connection_is_listed( $connection_id ) ) {
				return new WP_Error(
					'jetpack_social_connection_not_found',
					__( 'No connection with that id. Call jetpack-social/get-connections to list the ids.', 'jetpack-publicize-pkg' ),
					array( 'status' => 404 )
				);
			}
			return $result;
		}

		return array(
			'deleted'       => true,
			'connection_id' => $connection_id,
		);
	}

	/**
	 * Execute jetpack-social/get-share-history.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_share_history( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$post_id = (int) ( $input['post_id'] ?? 0 );

		$post = get_post( $post_id );
		if ( $post_id < 1 || ! $post ) {
			return new WP_Error( 'jetpack_social_post_not_found', __( 'No post with that id.', 'jetpack-publicize-pkg' ), array( 'status' => 404 ) );
		}
		// The share-status route lets any author read any published post, so the per-post check lives here.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'jetpack_social_cannot_view_share_history', __( 'You can only see the share history of posts you are allowed to edit.', 'jetpack-publicize-pkg' ), array( 'status' => 403 ) );
		}
		if ( 'publish' !== $post->post_status ) {
			return new WP_Error( 'jetpack_social_not_published', __( 'Only published posts have a share history.', 'jetpack-publicize-pkg' ), array( 'status' => 400 ) );
		}

		$request = new WP_REST_Request( 'GET', self::SHARE_STATUS_ROUTE );
		$request->set_param( 'post_id', $post_id );

		$data = self::dispatch( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$data   = (array) $data;
		$items  = array_values( array_filter( (array) ( $data['shares'] ?? array() ), 'is_array' ) );
		$shares = array();
		foreach ( self::page_of( $items, $input ) as $item ) {
			$shares[] = array(
				'status'        => (string) ( $item['status'] ?? '' ),
				'message'       => (string) ( $item['message'] ?? '' ),
				'shared_at'     => self::iso_date( $item['timestamp'] ?? 0 ),
				'service_name'  => (string) ( $item['service'] ?? '' ),
				'connection_id' => (int) ( $item['connection_id'] ?? 0 ),
				'external_name' => (string) ( $item['external_name'] ?? '' ),
				'profile_link'  => (string) ( $item['profile_link'] ?? '' ),
			);
		}

		return array(
			'post_id' => $post_id,
			'total'   => count( $items ),
			'shares'  => $shares,
		);
	}

	/**
	 * Execute jetpack-social/get-scheduled-shares.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_scheduled_shares( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$post_id = (int) ( $input['post_id'] ?? 0 );

		// The route answers a missing post with a 400; share history answers it with a 404.
		if ( $post_id > 0 && ! get_post( $post_id ) ) {
			return new WP_Error( 'jetpack_social_post_not_found', __( 'No post with that id.', 'jetpack-publicize-pkg' ), array( 'status' => 404 ) );
		}

		$request = new WP_REST_Request( 'GET', self::SCHEDULED_ACTIONS_ROUTE );
		// The route reads a missing post_id as a request for the whole site.
		if ( $post_id > 0 ) {
			$request->set_param( 'post_id', $post_id );
		}

		$data = self::dispatch( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$items = array_values( array_filter( (array) $data, 'is_array' ) );
		usort(
			$items,
			function ( $a, $b ) {
				return (int) ( $a['timestamp'] ?? 0 ) <=> (int) ( $b['timestamp'] ?? 0 );
			}
		);

		$scheduled = array();
		foreach ( self::page_of( $items, $input ) as $item ) {
			$scheduled[] = array(
				'id'            => (int) ( $item['id'] ?? 0 ),
				'post_id'       => (int) ( $item['post_id'] ?? 0 ),
				'connection_id' => (int) ( $item['connection_id'] ?? 0 ),
				'message'       => (string) ( $item['message'] ?? '' ),
				'scheduled_at'  => self::iso_date( $item['timestamp'] ?? 0 ),
			);
		}

		return array(
			'total'            => count( $items ),
			// WordPress.com sends its newest 100 and no count, so a full list may be missing some.
			'truncated'        => count( $items ) >= self::SCHEDULED_SHARES_LIMIT,
			'scheduled_shares' => $scheduled,
		);
	}

	/**
	 * Cut one page out of a list, from the `page` and `per_page` ability input.
	 *
	 * @param array $items Full list.
	 * @param array $input Ability input.
	 * @return array
	 */
	private static function page_of( array $items, array $input ): array {
		// Schema defaults are not filled in, and direct callers skip schema validation.
		$per_page = min( self::MAX_PER_PAGE, max( 1, (int) ( $input['per_page'] ?? self::DEFAULT_PER_PAGE ) ) );
		// Capping the page near the end keeps the offset from overflowing to a float, which array_slice() rejects.
		$page = min( intdiv( count( $items ), $per_page ) + 2, max( 1, (int) ( $input['page'] ?? 1 ) ) );

		return array_slice( $items, ( $page - 1 ) * $per_page, $per_page );
	}

	/**
	 * Format a Unix timestamp as an ISO 8601 date in UTC, or null when there is none.
	 *
	 * @param mixed $timestamp Unix timestamp in seconds.
	 * @return string|null
	 */
	private static function iso_date( $timestamp ): ?string {
		return (int) $timestamp > 0 ? gmdate( 'c', (int) $timestamp ) : null;
	}

	/**
	 * Does Jetpack Social share posts of this type?
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function post_type_is_shareable( string $post_type ): bool {
		// Same rule as Publicize_Base::post_type_is_publicizeable(); reading the global $publicize here widens Phan's type for it.
		return 'post' === $post_type || post_type_supports( $post_type, 'publicize' );
	}

	/**
	 * Is this connection id in the list the current user can see?
	 *
	 * @param int $connection_id Connection id.
	 * @return bool
	 */
	private static function connection_is_listed( int $connection_id ): bool {
		$items = self::dispatch( new WP_REST_Request( 'GET', self::CONNECTIONS_ROUTE ) );

		foreach ( is_wp_error( $items ) ? array() : (array) $items as $item ) {
			if ( is_array( $item ) && (int) ( $item['connection_id'] ?? 0 ) === $connection_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run a request against the REST server and return its data, or a WP_Error.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return mixed|WP_Error
	 */
	private static function dispatch( WP_REST_Request $request ) {
		$response = rest_do_request( $request );

		if ( $response instanceof WP_REST_Response && $response->is_error() ) {
			$error = $response->as_error();
			return new WP_Error(
				'jetpack_social_' . $error->get_error_code(),
				$error->get_error_message(),
				$error->get_error_data()
			);
		}

		return $response instanceof WP_REST_Response ? $response->get_data() : $response;
	}
}
