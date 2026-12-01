<?php
/**
 * A reports page: the dashboard page that lists the records of one report.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/class-report-page.php';

/**
 * Describes one reports page registered with the dashboard: a report page over many
 * entities, at `/reports/{path}`.
 *
 * @since $$next-version$$
 */
class Reports_Page extends Report_Page {

	/**
	 * The preferences scope of a page that declares none.
	 *
	 * @return string
	 */
	protected function get_default_preferences_scope() {
		return 'jetpack-premium-analytics/' . $this->path . '-report';
	}

	/**
	 * Runs a default layout through the reports page filter.
	 *
	 * @param array       $layout       Widget instances.
	 * @param string|null $section_slug Inner section, or null for a page with one section.
	 * @return mixed The filtered layout.
	 */
	protected function filter_default_layout( array $layout, $section_slug ) {
		/**
		 * Filters the default layout of a reports page, or of one of its inner sections.
		 *
		 * @since $$next-version$$
		 *
		 * @param array        $layout       Widget instances.
		 * @param string       $page_id      Page identifier.
		 * @param string|null  $section_slug Inner section, or null for a page with one section.
		 * @param Reports_Page $page         The page.
		 */
		return apply_filters( REPORTS_PAGE_DEFAULT_LAYOUT_FILTER, $layout, $this->id, $section_slug, $this );
	}
}
