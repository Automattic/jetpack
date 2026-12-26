<?php
/**
 * Proposals: the only file in the feature that adds hooks. The classes are autoloaded and side-effect free.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals_Preview;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals_REST_Controller;
use Automattic\Jetpack\Status\Host;

Feature_Flags::register(
	Proposals::FLAG,
	array(
		'default'     => false,
		'description' => 'Let agents stage changes that a person previews, then approves in chat.',
		'owner'       => 'jetpack-mu-wpcom',
	)
);

/**
 * Add the feature's hooks for this request.
 *
 * Previews only boot for requests carrying the proposal query var, so other requests pay nothing.
 */
function jetpack_proposals_init(): void {
	if ( ! Proposals::is_enabled() ) {
		return;
	}

	// WordPress.com sends no Sync, and there the option also returns other sites' synced settings.
	if ( ! Constants::is_true( 'IS_WPCOM' ) ) {
		add_filter( 'option_jetpack_sync_settings_post_types_blacklist', array( Proposals::class, 'exclude_from_sync' ) );
		add_filter( 'default_option_jetpack_sync_settings_post_types_blacklist', array( Proposals::class, 'exclude_from_sync' ) );
	}

	// Simple sites call Proposals in-process; WordPress.com reaches Atomic sites through these routes.
	if ( ( new Host() )->is_woa_site() ) {
		add_action( 'rest_api_init', array( Proposals_REST_Controller::class, 'register_routes' ) );
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check only.
	if ( ! isset( $_GET[ Proposals::QUERY_VAR ] ) ) {
		return;
	}

	// REST requests are served and exit during parse_request at priority 10, and wp-admin never parses one.
	add_action( 'parse_request', array( Proposals_Preview::class, 'boot' ), 20 );
}
jetpack_proposals_init();
