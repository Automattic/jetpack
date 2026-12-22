<?php
/**
 * One route for every reader engagement feature: which are on, their options the
 * other routes don't cover, and a few counts for an overview.
 *
 * @package automattic/jetpack-sharing-likes
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Sharing_Likes\REST;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Modules as Jetpack_Modules;
use Automattic\Jetpack\Sharing_Likes\Modules;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Proof of concept: `wpcom/v2/sharing-likes/engagement`.
 */
final class Engagement_Controller extends Controller {

	/**
	 * Comment form color schemes the remote form supports.
	 */
	private const COLOR_SCHEMES = array( 'light', 'dark', 'transparent' );

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . Endpoints::BASE . '/engagement',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_engagement' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_engagement' ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => array(
						'modules'  => array(
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => 'boolean' ),
						),
						'comments' => array(
							'type'       => 'object',
							'properties' => array(
								'greeting'     => array( 'type' => 'string' ),
								'color_scheme' => array(
									'type' => 'string',
									'enum' => self::COLOR_SCHEMES,
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Everything the engagement surfaces show.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_engagement() {
		$modules   = new Jetpack_Modules();
		$connected = ( new Connection_Manager() )->is_connected();
		$states    = array();

		foreach ( Modules::MODULES as $slug => $requires_connection ) {
			$states[ $slug ] = array(
				'active'              => $modules->is_active( $slug ),
				'requires_connection' => $requires_connection,
				'available'           => ! $requires_connection || $connected,
			);
		}

		return rest_ensure_response(
			array(
				'modules'        => $states,
				'comments'       => array(
					'greeting'     => (string) get_option( 'highlander_comment_form_prompt', __( 'Leave a Reply', 'jetpack-sharing-likes' ) ),
					'color_scheme' => (string) get_option( 'jetpack_comment_form_color_scheme', 'light' ),
				),
				'stats'          => self::stats(),
				// The blocks are still registered by the Jetpack plugin, so a Social-only site lacks them.
				'blocks'         => array(
					'sharing_buttons' => \WP_Block_Type_Registry::get_instance()->is_registered( 'jetpack/sharing-buttons' ),
					'like'            => \WP_Block_Type_Registry::get_instance()->is_registered( 'jetpack/like' ),
				),
				'is_block_theme' => wp_is_block_theme(),
				'urls'           => array(
					'sharing_settings' => admin_url( 'options-general.php?page=sharing' ),
					'discussion'       => admin_url( 'options-discussion.php' ),
					'comments'         => admin_url( 'edit-comments.php' ),
					'site_editor'      => admin_url( 'site-editor.php?p=%2Fwp_template%2F' . rawurlencode( get_stylesheet() . '//single' ) . '&canvas=edit' ),
				),
			)
		);
	}

	/**
	 * Switch modules on or off, and save the Comments options.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_engagement( $request ) {
		$modules = new Jetpack_Modules();

		foreach ( (array) $request->get_param( 'modules' ) as $slug => $on ) {
			if ( ! isset( Modules::MODULES[ $slug ] ) ) {
				return new WP_Error( 'rest_engagement_unknown_module', __( 'That feature is not part of reader engagement.', 'jetpack-sharing-likes' ), array( 'status' => 400 ) );
			}

			if ( $on ) {
				$modules->activate( $slug, false, false );
			} else {
				$modules->deactivate( $slug );
			}
		}

		$comments = (array) $request->get_param( 'comments' );

		if ( isset( $comments['greeting'] ) ) {
			update_option( 'highlander_comment_form_prompt', sanitize_text_field( $comments['greeting'] ) );
		}

		if ( isset( $comments['color_scheme'] ) ) {
			update_option( 'jetpack_comment_form_color_scheme', $comments['color_scheme'] );
		}

		return $this->get_engagement();
	}

	/**
	 * Counts that can be read on the site; Like counts live on WordPress.com.
	 *
	 * @return array<string, int>
	 */
	private static function stats(): array {
		$recent = get_comments(
			array(
				'count'      => true,
				'status'     => 'approve',
				'type'       => 'comment',
				'date_query' => array( array( 'after' => '30 days ago' ) ),
			)
		);

		$counts = wp_count_comments();

		return array(
			'comments_30_days'  => (int) $recent,
			'comments_approved' => (int) $counts->approved,
			'comments_pending'  => (int) $counts->moderated,
			'published_posts'   => (int) wp_count_posts( 'post' )->publish,
		);
	}
}
