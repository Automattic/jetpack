<?php
/**
 * The site's address, for the links the dashboard builds to its pages.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

/**
 * Configures the home URL script data.
 *
 * @since $$next-version$$
 *
 * @return void
 */
function configure_home_url() {
	add_filter( 'jetpack_admin_js_script_data', __NAMESPACE__ . '\\inject_home_url_script_data', 20 );
}

/**
 * Injects the site's home URL into JetpackScriptData. The client would otherwise read it from
 * `/wp/v2/settings`, which needs `manage_options`, and a Stats reader may not have that.
 *
 * @since $$next-version$$
 *
 * @param array $data The script data passed by the assets package.
 * @return array
 */
function inject_home_url_script_data( array $data ): array {
	if ( ! Analytics::renders_dashboard() ) {
		return $data;
	}

	if ( ! isset( $data['premium_analytics'] ) || ! is_array( $data['premium_analytics'] ) ) {
		$data['premium_analytics'] = array();
	}

	$data['premium_analytics']['home_url'] = esc_url_raw( home_url() );

	return $data;
}
