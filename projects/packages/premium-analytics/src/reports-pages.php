<?php
/**
 * Reports page API: the registration helper, the default-layout filter, the script data and
 * the REST route.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/dashboard-grammar.php';
require_once __DIR__ . '/class-reports-page.php';
require_once __DIR__ . '/class-reports-page-registry.php';
require_once __DIR__ . '/dashboard-layout.php';
require_once __DIR__ . '/widget-types.php';
require_once __DIR__ . '/rest-namespace.php';

/**
 * Filter run over a reports page's default layout, with the page id, the inner section slug and the page.
 */
const REPORTS_PAGE_DEFAULT_LAYOUT_FILTER = 'jetpack_premium_analytics_reports_page_default_layout';

add_filter( REPORTS_PAGE_DEFAULT_LAYOUT_FILTER, __NAMESPACE__ . '\\resolve_former_widget_types_in_default_layout', 99 );
add_filter( REPORTS_PAGE_DEFAULT_LAYOUT_FILTER, __NAMESPACE__ . '\\remove_unsupported_default_layout_items', 100 );

/**
 * Registers a reports page.
 *
 * @since 0.21.0
 *
 * @param string $dashboard_name Dashboard identifier.
 * @param string $id             Page identifier, namespaced.
 * @param array  $args           Optional. Page arguments.
 * @return Reports_Page|false The registered page on success, or false on failure.
 */
function register_reports_page( $dashboard_name, $id, $args = array() ) {
	return Reports_Page_Registry::get_instance()->register( $dashboard_name, $id, $args );
}

/**
 * The records of the available pages of the dashboard, or null while nothing is registered.
 *
 * @return array[]|null
 */
function get_available_reports_page_records() {
	$registry = Reports_Page_Registry::get_instance();

	if ( empty( $registry->get_all_registered( DASHBOARD_NAME ) ) ) {
		return null;
	}

	return array_map(
		static function ( Reports_Page $page ) {
			return $page->to_array();
		},
		$registry->get_available_pages( DASHBOARD_NAME )
	);
}

/**
 * Publishes the available pages to the client.
 */
function configure_reports_pages_script_data() {
	add_filter( 'jetpack_admin_js_script_data', __NAMESPACE__ . '\\inject_reports_pages_script_data', 20 );
}

/**
 * Adds `premium_analytics.reports_pages` to the dashboard's script data; other admin screens get nothing.
 *
 * @param array $data Script data.
 * @return array
 */
function inject_reports_pages_script_data( array $data ): array {
	if ( ! Analytics::renders_dashboard() ) {
		return $data;
	}

	if ( ! isset( $data['premium_analytics'] ) || ! is_array( $data['premium_analytics'] ) ) {
		$data['premium_analytics'] = array();
	}

	$pages = get_available_reports_page_records();

	if ( null !== $pages ) {
		$data['premium_analytics']['reports_pages'] = $pages;
	}

	return $data;
}

/**
 * The REST schema of a reports page record.
 *
 * @return array
 */
function get_reports_page_schema() {
	$layout = array(
		'type'  => 'array',
		'items' => array( 'type' => 'object' ),
	);

	return array(
		'$schema'    => 'http://json-schema.org/draft-04/schema#',
		'title'      => 'jetpack-premium-analytics-reports-page',
		'type'       => 'object',
		'properties' => array(
			'id'                  => array( 'type' => 'string' ),
			'path'                => array( 'type' => 'string' ),
			'label'               => array( 'type' => 'string' ),
			'dashboard_section'   => array( 'type' => array( 'string', 'null' ) ),
			'feature'             => array( 'type' => array( 'string', 'null' ) ),
			'icon'                => array( 'type' => array( 'string', 'null' ) ),
			'controls'            => Report_Page::get_controls_schema(),
			'preferences_scope'   => array( 'type' => 'string' ),
			'data_policy'         => Report_Data_Policy::get_schema(),
			'data_policy_message' => Report_Data_Policy::get_message_schema(),
			'default_layout'      => $layout,
			'sections'            => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'           => array( 'type' => 'string' ),
						'label'          => array( 'type' => 'string' ),
						'default_layout' => $layout,
						'controls'       => Report_Page::get_controls_schema(),
					),
				),
			),
		),
	);
}

/**
 * The reports pages available to the reader, for `GET …/dashboards/{name}/reports-pages`.
 *
 * @param \WP_REST_Request $request The request.
 * @return \WP_REST_Response
 */
function get_reports_pages_response( $request ) {
	$pages = array_map(
		static function ( Reports_Page $page ) {
			return $page->to_array();
		},
		Reports_Page_Registry::get_instance()->get_available_pages( $request['name'] )
	);

	return rest_ensure_response( $pages );
}

/**
 * Registers the reports pages route under the dashboard REST namespace.
 */
function register_reports_pages_rest_routes() {
	register_rest_route(
		DASHBOARD_REST_NAMESPACE,
		'/dashboards/(?P<name>' . get_dashboard_name_pattern() . ')/reports-pages',
		array(
			array(
				// @phan-suppress-next-line PhanPluginMixedKeyNoKey -- register_rest_route()'s own signature mixes a numerically keyed endpoint list with a route-level `schema` key.
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => __NAMESPACE__ . '\\get_reports_pages_response',
				'permission_callback' => array( Capabilities::class, 'current_user_can_view_analytics' ),
				'args'                => array(
					'name' => array(
						'description' => __( 'Dashboard identifier as produced by the build pipeline.', 'jetpack-premium-analytics-pkg' ),
						'type'        => 'string',
					),
				),
			),
			'schema' => __NAMESPACE__ . '\\get_reports_page_schema',
		)
	);
}
