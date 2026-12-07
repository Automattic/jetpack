/**
 * Internal dependencies
 */
import {
	mergeStatsArchivesComparisonRows,
	mergeStatsClicksComparisonRows,
	mergeStatsFileDownloadsComparisonRows,
	mergeStatsLocationsComparisonRows,
	mergeStatsReferrersComparisonRows,
	mergeStatsTopAuthorsComparisonRows,
	mergeStatsTopPostsComparisonRows,
	mergeStatsUtmComparisonRows,
	mergeStatsVideoPlaysComparisonRows,
	type StatsAiCompany,
	type StatsArchivesComparisonItem,
	type StatsClicksComparisonItem,
	type StatsCommentsResponse,
	type StatsEmailSummaryItem,
	type StatsFileDownloadsComparisonItem,
	type StatsInsightsYear,
	type StatsLocationsComparisonItem,
	type StatsNormalizedReport,
	type StatsReferrersComparisonItem,
	type StatsSearchTermsItem,
	type StatsTagsItem,
	type StatsTopAiUrl,
	type StatsTopAuthorsComparisonItem,
	type StatsTopPostsComparisonItem,
	type StatsUtmComparisonItem,
	type StatsVideoPlaysComparisonItem,
} from '../processing/stats';
import { queryClient } from '../providers/query-client-provider';
import { withoutComparison } from '../utils/without-comparison';
import { statsAiCompaniesQuery } from './stats-ai-companies-query';
import { statsArchivesQuery } from './stats-archives-query';
import { statsClicksQuery } from './stats-clicks-query';
import { statsCommentsQuery } from './stats-comments-query';
import { statsEmailSummaryQuery, type StatsEmailSummaryParams } from './stats-email-summary-query';
import { statsFileDownloadsQuery } from './stats-file-downloads-query';
import { statsInsightsQuery } from './stats-insights-query';
import { statsLocationsQuery, type StatsLocationsParams } from './stats-locations-query';
import { statsReferrersQuery } from './stats-referrers-query';
import { statsSearchTermsQuery } from './stats-search-terms-query';
import { statsTagsQuery, type StatsTagsParams } from './stats-tags-query';
import { statsTopAiUrlsQuery, type StatsTopAiUrlsParams } from './stats-top-ai-urls-query';
import { statsTopAuthorsQuery } from './stats-top-authors-query';
import { statsTopPostsQuery } from './stats-top-posts-query';
import { statsUtmQuery, type StatsUtmParams } from './stats-utm-query';
import { statsVideoPlaysReportQuery } from './stats-video-plays-query';
import type { StatsReportParams } from './stats-query';

// Same primary query key and row processing as the report hooks; no comparison
// request, because exports carry no previous-period columns.

// A click can be retried, so a failed download should report at once, not after backoff.
const fetchReport: typeof queryClient.fetchQuery = options =>
	queryClient.fetchQuery( { ...options, retry: false } );

/** Fetch every top-posts row for a report window, ranked as the report ranks them. */
export async function fetchStatsTopPostsRows(
	params: StatsReportParams
): Promise< StatsTopPostsComparisonItem[] > {
	const report = await fetchReport( statsTopPostsQuery( withoutComparison( params ) ) );
	return mergeStatsTopPostsComparisonRows( report, undefined ).rows;
}

/** Fetch the archives tree for a report window, sorted as the report sorts it. */
export async function fetchStatsArchivesRows(
	params: StatsReportParams
): Promise< StatsArchivesComparisonItem[] > {
	const report = await fetchReport( statsArchivesQuery( withoutComparison( params ) ) );
	return mergeStatsArchivesComparisonRows( report, undefined ).rows;
}

/** Fetch every file-download row for a report window. */
export async function fetchStatsFileDownloadsRows(
	params: StatsReportParams
): Promise< StatsFileDownloadsComparisonItem[] > {
	const report = await fetchReport( statsFileDownloadsQuery( withoutComparison( params ) ) );
	return mergeStatsFileDownloadsComparisonRows( report, undefined ).rows;
}

/** Fetch every location row for a report window, inside its country or region filter. */
export async function fetchStatsLocationsRows(
	params: StatsLocationsParams
): Promise< StatsLocationsComparisonItem[] > {
	const report = await fetchReport( statsLocationsQuery( withoutComparison( params ) ) );
	return mergeStatsLocationsComparisonRows( report, undefined ).rows;
}

/** Fetch the raw search-terms report; its Unknown row is built by the caller. */
export function fetchStatsSearchTermsReport(
	params: StatsReportParams
): Promise< StatsNormalizedReport< StatsSearchTermsItem > > {
	return fetchReport( statsSearchTermsQuery( withoutComparison( params ) ) );
}

/** Fetch every video row for a report window. */
export async function fetchStatsVideoPlaysRows(
	params: StatsReportParams
): Promise< StatsVideoPlaysComparisonItem[] > {
	const report = await fetchReport( statsVideoPlaysReportQuery( withoutComparison( params ) ) );
	return mergeStatsVideoPlaysComparisonRows( report, undefined ).rows;
}

/** Fetch every click group and URL for a report window. */
export async function fetchStatsClicksRows(
	params: StatsReportParams
): Promise< StatsClicksComparisonItem[] > {
	const report = await fetchReport( statsClicksQuery( withoutComparison( params ) ) );
	return mergeStatsClicksComparisonRows( report, undefined ).rows;
}

/** Fetch every AI company, with its bots, for a report window. */
export async function fetchStatsAiCompanies(
	params: StatsReportParams
): Promise< StatsAiCompany[] > {
	const report = await fetchReport( statsAiCompaniesQuery( params ) );
	return report.data;
}

/** Fetch the URLs AI bots requested in a report window, up to `limit`. */
export async function fetchStatsTopAiUrls(
	params: StatsTopAiUrlsParams
): Promise< StatsTopAiUrl[] > {
	const report = await fetchReport( statsTopAiUrlsQuery( params ) );
	return report.data;
}

/** Fetch the referrer tree for a report window. */
export async function fetchStatsReferrersRows(
	params: StatsReportParams
): Promise< StatsReferrersComparisonItem[] > {
	const report = await fetchReport( statsReferrersQuery( withoutComparison( params ) ) );
	return mergeStatsReferrersComparisonRows( report, undefined ).rows;
}

/** Fetch every author and their posts for a report window. */
export async function fetchStatsTopAuthorsRows(
	params: StatsReportParams
): Promise< StatsTopAuthorsComparisonItem[] > {
	const report = await fetchReport( statsTopAuthorsQuery( withoutComparison( params ) ) );
	return mergeStatsTopAuthorsComparisonRows( report, undefined ).rows;
}

/** Fetch every UTM value and its top posts for a report window. */
export async function fetchStatsUtmRows(
	params: StatsUtmParams
): Promise< StatsUtmComparisonItem[] > {
	const report = await fetchReport( statsUtmQuery( withoutComparison( params ) ) );
	return mergeStatsUtmComparisonRows( report, undefined ).rows;
}

export async function fetchStatsInsightsYears(): Promise< StatsInsightsYear[] > {
	const report = await fetchReport( statsInsightsQuery() );
	return report.years ?? [];
}

/** Fetch the whole comments report; callers pick the authors or posts group. */
export function fetchStatsComments(): Promise< StatsCommentsResponse > {
	return fetchReport( statsCommentsQuery() );
}

export async function fetchStatsTagsRows( params: StatsTagsParams ): Promise< StatsTagsItem[] > {
	const report = await fetchReport( statsTagsQuery( params ) );
	return report.data?.[ 0 ]?.items ?? [];
}

export async function fetchStatsEmailSummaryRows(
	params: StatsEmailSummaryParams
): Promise< StatsEmailSummaryItem[] > {
	const report = await fetchReport( statsEmailSummaryQuery( params ) );
	return report.data?.[ 0 ]?.items ?? [];
}
