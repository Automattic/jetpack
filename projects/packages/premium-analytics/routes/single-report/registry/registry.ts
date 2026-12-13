/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import { isDashboardSectionAvailable } from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import type { ReportPageRecord, ReportPageSection } from '../../components';

/**
 * A single-report page as the server publishes it in `premium_analytics.single_report_pages`:
 * a report page scoped to one entity.
 */
export type SingleReportPageRecord = ReportPageRecord & {
	/*
	 * The core-data entity the page is about. Null when the page names none.
	 */
	entity?: {
		kind: string;
		name: string;
		key?: string;
	} | null;

	/*
	 * The report param that carries the entity id to the widgets.
	 */
	scope_param: string;

	/*
	 * The regex the `$id` segment must match.
	 */
	id_pattern: string;

	/*
	 * The reports page of the same entities, for the not-found notice's back link.
	 */
	reports_page: string | null;
};

/**
 * The registered page a URL segment names, or undefined when there is none the
 * reader may open. The server lists only the pages available to the reader;
 * the section check mirrors the reports route, for a payload from an older server.
 *
 * @param kind - The `$kind` segment of `/report/$kind/$id`.
 * @return The page record, or undefined.
 */
export function getSingleReportPage(
	kind: string | undefined
): SingleReportPageRecord | undefined {
	const pages = getScriptData()?.premium_analytics?.single_report_pages;
	if ( ! kind || ! Array.isArray( pages ) ) {
		return undefined;
	}

	// The script data type keeps the layout loose; the server serializes `DashboardWidget` instances.
	const page = pages.find( candidate => candidate.path === kind ) as unknown as
		SingleReportPageRecord | undefined;
	if ( ! page ) {
		return undefined;
	}

	if ( page.dashboard_section && ! isDashboardSectionAvailable( page.dashboard_section ) ) {
		return undefined;
	}

	return page;
}

/**
 * Whether an entity id is one the page accepts.
 *
 * @param page - The page.
 * @param id   - The `$id` segment.
 * @return Whether the id matches the page's pattern.
 */
export function isValidEntityId(
	page: SingleReportPageRecord,
	id: string | undefined
): id is string {
	if ( ! id ) {
		return false;
	}

	try {
		return new RegExp( page.id_pattern ).test( id );
	} catch {
		return /^[1-9]\d*$/.test( id );
	}
}

/**
 * The inner section a raw `?section=` value names, falling back to the first one, so a
 * shared URL never persists a section the page cannot render. Undefined for a page
 * with one layout.
 *
 * @param page  - The page.
 * @param value - The raw search value.
 * @return The section, or undefined.
 */
export function resolveSingleReportSection(
	page: ReportPageRecord,
	value: string | undefined
): ReportPageSection | undefined {
	const sections = page.sections ?? [];
	if ( ! sections.length ) {
		return undefined;
	}

	return sections.find( section => section.slug === value ) ?? sections[ 0 ];
}
