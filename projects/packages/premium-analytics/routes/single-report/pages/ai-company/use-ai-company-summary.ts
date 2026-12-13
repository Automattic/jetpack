/**
 * External dependencies
 */
import {
	EDGE_ROLLUP_MAX_DAYS,
	normalizeReportParams,
	useSiteDay,
	useStatsAiCompanies,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { dateToISOStringWithLocalTZ, localTZDate } from '@jetpack-premium-analytics/datetime';
import { useCallback, useMemo } from '@wordpress/element';
import { useSearch } from '@wordpress/route';
import { subDays } from 'date-fns';
/**
 * Internal dependencies
 */
import type { EntitySummary } from '../../../components';

export type AiCompanySummary = EntitySummary & {
	/** The company's bots that requested the site in the page's window. */
	botCount?: number;
	/** Whether the company's name and bots are on their way; the widgets do not wait for them. */
	isIdentityLoading: boolean;
};

/**
 * The longest window the edge serves in one request, ending on the given site day, in whole site days.
 *
 * @param siteDay - The start of the site's current day.
 * @return The window as report params.
 */
function edgeHistoryParams( siteDay: number ): ReportParams {
	const today = localTZDate( siteDay );

	return {
		from: dateToISOStringWithLocalTZ( subDays( today, EDGE_ROLLUP_MAX_DAYS - 1 ) ),
		to: dateToISOStringWithLocalTZ( today ),
		interval: 'day',
	};
}

/**
 * Resolve an AI company's name and bots from its URL key, over the page's window. A company the window
 * misses is named from the edge history, and one the history misses too (outside the top companies, or
 * newer than the rollup) keeps its key: the widgets show its data either way.
 *
 * @param companyKey - The company key, as the URL carries it.
 * @return The resolved company summary.
 */
export function useAiCompanySummary( companyKey: string ): AiCompanySummary {
	const search = useSearch( { strict: false } );
	// A preset and the history both end today, so each is read again when the site day turns.
	const siteDay = useSiteDay();
	const windowParams = useMemo( () => {
		void siteDay;
		return normalizeReportParams( search as Parameters< typeof normalizeReportParams >[ 0 ] );
	}, [ search, siteDay ] );
	const historyParams = useMemo( () => edgeHistoryParams( siteDay ), [ siteDay ] );

	const inWindow = useStatsAiCompanies( windowParams );
	const windowCompany = inWindow.primary.data?.data.find( provider => provider.key === companyKey );
	const history = useStatsAiCompanies( historyParams, {
		enabled: ! inWindow.isLoading && ! windowCompany,
	} );
	const company =
		windowCompany ?? history.primary.data?.data.find( provider => provider.key === companyKey );

	const { refetch } = inWindow;
	const retry = useCallback( () => {
		void refetch();
	}, [ refetch ] );

	return {
		title: company?.name ?? companyKey,
		botCount: windowCompany?.bots.length,
		allTimeStart: historyParams.from,
		isIdentityLoading: inWindow.isLoading || history.isLoading,
		isLoading: false,
		isError: false,
		error: null,
		isNotFound: false,
		refetch: retry,
	};
}
