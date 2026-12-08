<?php

namespace Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Data_Sync_Actions;

use Automattic\Jetpack\WP_JS_Data_Sync\Contracts\Data_Sync_Action;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Page_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Page_Cache_Setup;

/**
 * Critical CSS Action: request regeneration.
 */
class Run_Setup implements Data_Sync_Action {

	/**
	 * Handles the action logic.
	 *
	 * @param mixed            $_data    JSON Data passed to the action.
	 * @param \WP_REST_Request $_request The request object.
	 */
	public function handle( $_data, $_request ) {
		if ( ! Page_Cache::current_user_can_manage() ) {
			return Page_Cache::get_permission_error();
		}

		$setup_result = Page_Cache_Setup::enable();

		if ( is_wp_error( $setup_result ) ) {
			return $setup_result;
		}

		return array(
			'success' => true,
			'notices' => Page_Cache_Setup::get_notices(),
		);
	}
}
