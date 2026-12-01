/**
 * External dependencies
 */
import type { DashboardWidget } from '@wordpress/widget-dashboard';

/**
 * A header control a page or a section declares: a DataViews field of a type the stage binds
 * to the page state, `jpa/report-params` today.
 */
export type SingleReportControlField = {
	id: string;
	type: string;
	label?: string;
	elements?: Array< { value: string | number | boolean | null; label: string } >;
	[ key: string ]: unknown;
};

/**
 * The header controls a page or a section declares: field declarations, empty for none,
 * null for the default date control.
 */
export type SingleReportControls = SingleReportControlField[] | null;

/**
 * An inner section of a single-report page, with its own layout.
 */
export type SingleReportPageSection = {
	/*
	 * The `?section=` value and the stored layout id.
	 */
	slug: string;

	/*
	 * The section's name in the page navigation.
	 */
	label: string;

	/*
	 * The section's composition, after the default-layout filter.
	 */
	default_layout: DashboardWidget[];

	/*
	 * The section's header controls; null inherits the page's.
	 */
	controls: SingleReportControls;
};

/**
 * What every report page declares, a reports page and a single-report page alike: its
 * identity, its controls and the widgets of each section.
 */
export type ReportPageRecord = {
	/*
	 * The namespaced id the owner registered, e.g. `analytics/video`.
	 */
	id: string;

	/*
	 * The core-data entity the page is about. Null when the page names none.
	 */
	entity?: {
		kind: string;
		name: string;
		key?: string;
	} | null;

	/*
	 * The page's URL segment: `$kind` in `/report/$kind/$id`, `$report` in `/reports/$report`.
	 */
	path: string;

	/*
	 * The page's name, translated: the crumb and the title fallback.
	 */
	label: string;

	/*
	 * The dashboard section the page belongs to; the page is absent when the section is.
	 */
	dashboard_section: string | null;

	/*
	 * The Stats feature a plan may lock.
	 */
	feature: string | null;

	/*
	 * A registered icon name (`jpa/video`), the header's visual without media; null for the Stats icon.
	 */
	icon: string | null;

	/*
	 * The page's header controls; null for the default date control.
	 */
	controls: SingleReportControls;

	/*
	 * Where the stage persists the arrangement.
	 */
	preferences_scope: string;

	/*
	 * The layout of a page with one section; empty when `sections` carry the layouts.
	 */
	default_layout: DashboardWidget[];

	/*
	 * The inner sections, each with its own layout; empty for a page with one layout.
	 */
	sections: SingleReportPageSection[];
};

/**
 * The layout the page renders: the active section's, or the page's own.
 *
 * @param page    - The page.
 * @param section - The active inner section, if any.
 * @return The default layout.
 */
export function getSingleReportLayout(
	page: ReportPageRecord,
	section: SingleReportPageSection | undefined
): DashboardWidget[] {
	return section ? section.default_layout : page.default_layout;
}

/**
 * The header controls the page renders: the active section's unless it inherits, else the page's.
 *
 * @param page    - The page.
 * @param section - The active inner section, if any.
 * @return The field declarations, empty for none, null for the default date control.
 */
export function resolveSingleReportControls(
	page: ReportPageRecord,
	section: SingleReportPageSection | undefined
): SingleReportControls {
	return section && section.controls !== null ? section.controls : page.controls;
}
