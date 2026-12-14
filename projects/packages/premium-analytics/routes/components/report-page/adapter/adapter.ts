/**
 * External dependencies
 */
import type { ReportPageRecord, ReportPageSection } from '../record';
import type { DateRange } from '@jetpack-premium-analytics/datetime';
import type { PageEmptyStateProps } from '@jetpack-premium-analytics/widgets-toolkit';
import type { WidgetType } from '@wordpress/widget-primitives';
import type { ReactNode } from 'react';

/**
 * What a page knows about its entity once the summary request settles.
 */
export type EntitySummary = {
	/*
	 * The entity's title as saved, possibly blank; the page then states the adapter's untitled title.
	 */
	title?: string;

	/*
	 * Where All time starts for this entity, as a site-local wall time or an offset instant.
	 */
	allTimeStart?: string;

	isLoading: boolean;

	/*
	 * Whether the request failed; the page then presents no fallback title as data.
	 */
	isError: boolean;

	/*
	 * The failed request's error, for `describeError`.
	 */
	error: unknown;

	/*
	 * Whether the entity is missing or is not of the page's kind.
	 */
	isNotFound: boolean;

	/*
	 * Re-runs the failed request.
	 */
	refetch: () => void;
};

/**
 * The slots of the page header, as `SectionHeader` takes them.
 */
export type ReportPageHeaderSlots = {
	visual?: ReactNode;
	title: ReactNode;
	subTitle?: ReactNode;
	busy?: boolean;
};

/**
 * The window a section pins its widgets to in place of the URL's, or why it has none yet:
 * `pending` while the window resolves, `blocked` when it never will and the widgets mount anyway.
 */
export type SectionScope =
	| {
			reportParams: Record< string, unknown >;
			range: DateRange;
			/** The window the header states when a widget in the layout picks its own, else `range`. */
			headerRange?: ( layout: readonly SectionWidget[] ) => DateRange | undefined;
	  }
	| 'pending'
	| 'blocked';

/** What a section reads of a widget in its layout. */
export type SectionWidget = { type: string; attributes?: unknown };

/**
 * What an adapter says about one of the record's sections for the current entity.
 */
export type SectionState = {
	section: ReportPageSection;

	/*
	 * The tab is absent: the section does not apply to this entity.
	 */
	hidden?: boolean;

	/*
	 * The tab's name when the adapter names it, such as "Page traffic"; absent, the record's.
	 */
	label?: string;

	/*
	 * The label waits on data that has not loaded: the tab shows a placeholder.
	 */
	isPending?: boolean;

	/*
	 * A pinned window; the section then renders no date controls.
	 */
	scope?: SectionScope;

	/*
	 * Replaces the header and the widgets with one page-level state.
	 */
	emptyState?: PageEmptyStateProps;
};

/**
 * What the page knows when it asks an adapter about the sections.
 */
export type SectionsContext = {
	/*
	 * The entity id, as the URL carries it; absent on a page without an entity.
	 */
	entityId?: string;

	/*
	 * The section the URL names, if any.
	 */
	activeSlug?: string;

	/*
	 * The site timezone, for a window computed from a date.
	 */
	timeZone: string;
};

/**
 * What the page hands an adapter along with the summary.
 */
export type HeaderContext = {
	/*
	 * The record's label, the entity kind.
	 */
	label: string;

	/*
	 * The title the page states, in the crumb and the header: the entity's, else the untitled one.
	 */
	title: string;

	/*
	 * The active inner section, on a page with sections.
	 */
	section?: SectionState;

	/*
	 * The committed report range, stated as the performance window.
	 */
	performanceRange?: DateRange;
};

/**
 * The code a page needs beyond its record, keyed by the record's `path`. Method
 * signatures, so an adapter over a narrower summary fits the lookup table.
 */
export type ReportPageAdapter< Summary extends EntitySummary = EntitySummary > = {
	/*
	 * The entity's summary request, over the id as the URL carries it and the page's record.
	 * Absent, or on a page without an entity, the page waits on nothing.
	 */
	useSummary?( entityId: string, page: ReportPageRecord ): Summary;

	/*
	 * The title of an entity saved without one, such as "Untitled video"; absent, the record's label stands in.
	 */
	untitledTitle?( summary: Summary ): string;

	/*
	 * The header slots for a summary in any state.
	 */
	headerSlots( summary: Summary, context: HeaderContext ): ReportPageHeaderSlots;

	/*
	 * Actions beside the Stats options, such as View post.
	 */
	headerActions?( summary: Summary ): ReactNode;

	/*
	 * The not-found notice's sentence, whole for translators; a page without one names no kind.
	 */
	notFoundDescription?(): string;

	/*
	 * The state of each of the record's sections for this entity; absent, every section renders as declared.
	 */
	useSections?(
		summary: Summary,
		sections: ReportPageSection[],
		context: SectionsContext
	): SectionState[];

	/*
	 * The widget types as this page presents them, such as a card title naming the entity's kind; absent, as registered.
	 */
	useWidgetTypes?( widgetTypes: WidgetType[], summary: Summary ): WidgetType[];
};
