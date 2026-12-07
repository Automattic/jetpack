<?php
/**
 * Records how someone left My Jetpack's setup flow.
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;

/**
 * Registers the REST route that settles the setup flow.
 *
 * @phan-constructor-used-for-side-effects
 */
class REST_Onboarding {
	/**
	 * Register the routes.
	 */
	public function register_rest_routes() {
		register_rest_route(
			'my-jetpack/v1',
			'/site/onboarding/settled',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => __CLASS__ . '::settle',
					'permission_callback' => __CLASS__ . '::permissions_callback',
					'args'                => array(
						'outcome' => array(
							'description' => __( 'How the user left setup.', 'jetpack-my-jetpack' ),
							'type'        => 'string',
							'required'    => true,
							'enum'        => array( 'completed', 'skipped' ),
						),
					),
				),
			)
		);

		register_rest_route(
			'my-jetpack/v1',
			'/site/onboarding/held-modules',
			array(
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => __CLASS__ . '::forget_held_modules',
					'permission_callback' => __CLASS__ . '::permissions_callback',
				),
			)
		);
	}

	/**
	 * Who may settle setup.
	 *
	 * The same capability the takeover itself is gated on, since this is the record
	 * of a decision only someone who was shown it can have made.
	 *
	 * @return bool
	 */
	public static function permissions_callback() {
		// Checked here rather than at registration, so it runs only when the route is hit.
		return Initializer::is_onboarding_wizard_enabled() && current_user_can( 'jetpack_connect' );
	}

	/**
	 * Record that setup has been settled, and how, and on a skip switch on the defaults the wizard held back.
	 *
	 * Finishing is site-wide: the flow connects the site and switches modules on, so
	 * once it is done nobody needs the takeover again. Skipping is one person saying
	 * "not now" and is kept on that person, or the first admin to skip would answer
	 * for everyone else on a site nobody has set up.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function settle( $request ) {
		$outcome    = $request->get_param( 'outcome' );
		$requested  = $outcome;
		$connection = new Connection_Manager();

		// Accepting the terms registers the site, and My Jetpack requires at least that much.
		if ( ! $connection->is_connected() ) {
			return new \WP_Error(
				'site_not_connected',
				__( 'Connect this site before leaving setup.', 'jetpack-my-jetpack' ),
				array( 'status' => 409 )
			);
		}

		// A saved run can resume on a site that has since lost its owner, so a finish
		// without one is downgraded rather than refused: the user did leave the screen,
		// and erroring would lose that and interrupt them again.
		if ( 'completed' === $outcome && ! $connection->has_connected_owner() ) {
			$outcome = 'skipped';
		}

		if ( 'completed' === $outcome ) {
			update_option( Initializer::ONBOARDING_COMPLETED_OPTION, true, false );
		}

		// A finish already applied the user's switches; a skip never reached them.
		if ( 'skipped' === $requested ) {
			Initializer::activate_held_modules();
		} else {
			Initializer::forget_held_modules();
		}

		// Recorded for a skip as well as a finish: someone who has been all the way
		// through should not be offered it again on their next visit either.
		update_user_option( get_current_user_id(), Initializer::ONBOARDING_DISMISSED_USER_OPTION, true );

		return rest_ensure_response(
			array(
				'completed' => (bool) get_option( Initializer::ONBOARDING_COMPLETED_OPTION, false ),
				'outcome'   => $outcome,
				'settled'   => true,
			)
		);
	}

	/**
	 * Forget the defaults the wizard held back, once the features step has applied the user's switches.
	 *
	 * @since $$next-version$$
	 *
	 * @return \WP_REST_Response
	 */
	public static function forget_held_modules() {
		Initializer::forget_held_modules();

		return rest_ensure_response( array( 'forgotten' => true ) );
	}
}
