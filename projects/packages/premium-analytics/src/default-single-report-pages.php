<?php
/**
 * The package's own single-report pages, registered through the single-report page API.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/single-report-pages.php';

/**
 * The author page's fixed composition: performance, the scoped spotlights, top posts, all-time traffic.
 *
 * @return array
 */
function get_author_single_report_page_default_layout() {
	return array(
		get_dashboard_default_widget_instance( 'author-performance', 'jpa/author-performance', 1, 3, 2, array( 'chartType' => 'bar' ) ),
		get_dashboard_default_widget_instance( 'author-popular-post', 'jpa/popular-post--author', 2, 2, 2, array( 'authorScoped' => true ) ),
		get_dashboard_default_widget_instance( 'author-latest-post', 'jpa/latest-post--author', 3, 1, 2, array( 'authorScoped' => true ) ),
		get_dashboard_default_widget_instance( 'author-top-posts', 'jpa/author-top-posts', 4, 3, 2 ),
		get_dashboard_default_widget_instance( 'author-all-time-traffic', 'jpa/views-over-years--author', 5, 3, 2, array( 'authorScoped' => true ) ),
	);
}

/**
 * The Post traffic section of the post page: highlights, views, likes, comments, UTM, requests by source, top AI companies, bot activity, all-time traffic.
 *
 * @return array
 */
function get_post_traffic_single_report_section_default_layout() {
	return array(
		get_dashboard_default_widget_instance( 'post-detail-highlights', 'jpa/post-detail-highlights', 1, 3, 1 ),
		get_dashboard_default_widget_instance( 'post-views', 'jpa/post-views', 2, 3, 2, array( 'chartType' => 'bar' ) ),
		get_dashboard_default_widget_instance( 'post-likes', 'jpa/post-likes', 3, 1, 2 ),
		get_dashboard_default_widget_instance( 'post-comments', 'jpa/post-comments', 4, 1, 2 ),
		// No "View all" or "Download CSV": the site-wide UTM report would drop this post's scope.
		get_dashboard_default_widget_instance(
			'post-utm',
			'jpa/utm-insights--utm',
			5,
			1,
			2,
			array(
				'utmDimension'   => 'utm_source,utm_medium',
				'showReportLink' => false,
			)
		),
		get_dashboard_default_widget_instance( 'post-requests-by-source', 'ai-traffic/requests-by-source--post', 6, 3, 2 ),
		get_dashboard_default_widget_instance( 'post-top-ai-companies', 'ai-traffic/top-ai-companies--post', 7, 2, 2 ),
		get_dashboard_default_widget_instance( 'post-bot-activity', 'ai-traffic/bot-activity', 8, 1, 2 ),
		get_dashboard_default_widget_instance( 'post-all-time-traffic', 'jpa/post-all-time-traffic', 9, 3, 2 ),
	);
}

/**
 * The Page traffic section of the page report: the post traffic layout, its two post cards titled for a page.
 *
 * @return array
 */
function get_page_traffic_single_report_section_default_layout() {
	$page_types = array(
		'jpa/post-detail-highlights' => 'jpa/post-detail-highlights--page',
		'jpa/post-views'             => 'jpa/post-views--page',
	);

	return array_map(
		static function ( $widget ) use ( $page_types ) {
			$widget['type'] = $page_types[ $widget['type'] ] ?? $widget['type'];

			return $widget;
		},
		get_post_traffic_single_report_section_default_layout()
	);
}

/**
 * The Email opens section of the post page.
 *
 * @return array
 */
function get_email_opens_single_report_section_default_layout() {
	return array(
		get_dashboard_default_widget_instance( 'email-opens-highlights', 'jpa/email-top-row', 1, 3, 1, array( 'metric' => 'opens' ) ),
		get_dashboard_default_widget_instance( 'email-opens-trend', 'jpa/email-time-series--total-opens', 2, 3, 2, array( 'metric' => 'opens' ) ),
		get_dashboard_default_widget_instance(
			'email-opens-countries',
			'jpa/email-breakdown--location-opens',
			3,
			1,
			2,
			array(
				'view'   => 'countries',
				'metric' => 'opens',
			)
		),
		get_dashboard_default_widget_instance(
			'email-opens-devices',
			'jpa/email-breakdown--platforms-opens',
			4,
			1,
			2,
			array(
				'view'   => 'devices',
				'metric' => 'opens',
			)
		),
		get_dashboard_default_widget_instance(
			'email-opens-clients',
			'jpa/email-breakdown--clients-opens',
			5,
			1,
			2,
			array(
				'view'   => 'clients',
				'metric' => 'opens',
			)
		),
	);
}

/**
 * The Email clicks section of the post page.
 *
 * @return array
 */
function get_email_clicks_single_report_section_default_layout() {
	return array(
		get_dashboard_default_widget_instance( 'email-clicks-highlights', 'jpa/email-top-row', 1, 3, 1, array( 'metric' => 'clicks' ) ),
		get_dashboard_default_widget_instance( 'email-clicks-trend', 'jpa/email-time-series--total-clicks', 2, 3, 2, array( 'metric' => 'clicks' ) ),
		// Width 2: the map unmounts below a 720px container floor.
		get_dashboard_default_widget_instance(
			'email-clicks-countries',
			'jpa/email-breakdown--location-clicks',
			3,
			2,
			2,
			array(
				'view'    => 'countries',
				'metric'  => 'clicks',
				'showMap' => true,
			)
		),
		get_dashboard_default_widget_instance(
			'email-clicks-devices',
			'jpa/email-breakdown--platforms-clicks',
			4,
			1,
			2,
			array(
				'view'   => 'devices',
				'metric' => 'clicks',
			)
		),
		get_dashboard_default_widget_instance(
			'email-clicks-clients',
			'jpa/email-breakdown--clients-clicks',
			5,
			1,
			2,
			array(
				'view'   => 'clients',
				'metric' => 'clicks',
			)
		),
		get_dashboard_default_widget_instance(
			'email-clicks-links',
			'jpa/email-breakdown--top-links',
			6,
			2,
			2,
			array(
				'view'   => 'links',
				'metric' => 'clicks',
			)
		),
	);
}

/**
 * The AI company page's fixed composition: the summary chart, then the company's top pages and its bots by type.
 *
 * @return array
 */
function get_ai_company_single_report_page_default_layout() {
	return array(
		get_dashboard_default_widget_instance( 'ai-company-summary', 'ai-traffic/ai-company-summary', 1, 3, 2 ),
		get_dashboard_default_widget_instance( 'ai-company-top-pages', 'ai-traffic/top-ai-pages--company', 2, 2, DASHBOARD_TILE_LIST ),
		get_dashboard_default_widget_instance( 'ai-company-bots', 'ai-traffic/bot-activity--company', 3, 1, DASHBOARD_TILE_LIST ),
	);
}

/**
 * Registers the package's own single-report pages into the registry being hydrated.
 *
 * @param Single_Report_Page_Registry|null $registry The registry the action hands over.
 */
function register_default_single_report_pages( $registry = null ) {
	if ( ! $registry instanceof Single_Report_Page_Registry ) {
		$registry = Single_Report_Page_Registry::get_instance();
	}

	$post_sections = array(
		array(
			'slug'           => 'post-traffic',
			'label'          => __( 'Post traffic', 'jetpack-premium-analytics-pkg' ),
			'default_layout' => __NAMESPACE__ . '\\get_post_traffic_single_report_section_default_layout',
		),
		array(
			'slug'           => 'email-opens',
			'label'          => __( 'Email opens', 'jetpack-premium-analytics-pkg' ),
			'default_layout' => __NAMESPACE__ . '\\get_email_opens_single_report_section_default_layout',
			'controls'       => false,
		),
		array(
			'slug'           => 'email-clicks',
			'label'          => __( 'Email clicks', 'jetpack-premium-analytics-pkg' ),
			'default_layout' => __NAMESPACE__ . '\\get_email_clicks_single_report_section_default_layout',
			'controls'       => false,
		),
	);

	$pages = array(
		'analytics/author'     => array(
			'path'              => 'author',
			'label'             => __( 'Author', 'jetpack-premium-analytics-pkg' ),
			'dashboard_section' => 'traffic',
			'feature'           => 'authors',
			'scope_param'       => 'author_id',
			'icon'              => 'jpa/post-author',
			'reports_page'      => 'authors',
			'default_layout'    => __NAMESPACE__ . '\\get_author_single_report_page_default_layout',
			'preferences_scope' => 'jetpack-premium-analytics/author-detail',
		),
		'analytics/post'       => array(
			'entity'               => array(
				'kind' => 'postType',
				'name' => 'post',
			),
			'dashboard_section'    => 'traffic',
			'icon'                 => 'jpa/post',
			'with_date_comparison' => true,
			'sections'             => $post_sections,
			// Its adapter reads the entry from Stats, so the type need not be in REST.
			'is_available'         => array( Capabilities::class, 'current_user_can_view_stats' ),
		),
		'analytics/page'       => array(
			'entity'               => array(
				'kind' => 'postType',
				'name' => 'page',
			),
			'dashboard_section'    => 'traffic',
			'icon'                 => 'jpa/page',
			'with_date_comparison' => true,
			// The post page's: a page opens on either report, so both keep one arrangement.
			'preferences_scope'    => 'jetpack-premium-analytics/post-detail',
			'sections'             => array(
				array(
					'slug'           => 'post-traffic',
					'label'          => __( 'Page traffic', 'jetpack-premium-analytics-pkg' ),
					'default_layout' => __NAMESPACE__ . '\\get_page_traffic_single_report_section_default_layout',
				),
			),
		),
		'analytics/ai-company' => array(
			'path'              => 'ai-company',
			'label'             => __( 'AI company', 'jetpack-premium-analytics-pkg' ),
			'dashboard_section' => 'ai',
			'scope_param'       => 'company',
			// The keys the edge templates give companies: lowercase words joined by hyphens, except `other`, the sum of the companies past the template's limit.
			'id_pattern'        => '^(?!other$)[a-z0-9]+(-[a-z0-9]+)*$',
			'icon'              => 'jpa/cloud',
			'reports_page'      => 'ai-companies',
			'default_layout'    => __NAMESPACE__ . '\\get_ai_company_single_report_page_default_layout',
			'is_available'      => array( AI_Traffic::class, 'is_available' ),
		),
	);

	foreach ( $pages as $id => $args ) {
		if ( ! $registry->is_registered( DASHBOARD_NAME, $id ) ) {
			$registry->register( DASHBOARD_NAME, $id, $args );
		}
	}
}

add_action( Single_Report_Page_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_single_report_pages' );
