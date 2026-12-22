<?php
/**
 * The flag for My Jetpack on Atomic Personal and Premium plans, registered at mu-plugin time on every request.
 * The Protect dashboard's availability reads it before plugins_loaded, and for users not linked to WordPress.com.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Feature_Flags\Feature_Flags;

/**
 * Feature flag showing My Jetpack on Atomic Personal and Premium plans.
 */
const WPCOM_MY_JETPACK_ALL_ATOMIC_PLANS_FLAG = 'wpcom-my-jetpack-all-atomic-plans';

/**
 * Registers the feature flag for My Jetpack on Atomic Personal and Premium plans as this file loads.
 *
 * @since 6.12.0
 *
 * @return void
 */
function wpcom_register_my_jetpack_all_atomic_plans_flag() {
	Feature_Flags::register(
		WPCOM_MY_JETPACK_ALL_ATOMIC_PLANS_FLAG,
		array(
			'default'     => false,
			'description' => 'Show My Jetpack, Jetpack Settings and the Protect page on Atomic Personal and Premium plans and drop the Calypso Traffic menu item, instead of redirecting My Jetpack to Stats.',
			'owner'       => 'jetpack-mu-wpcom',
		)
	);
}
wpcom_register_my_jetpack_all_atomic_plans_flag();
