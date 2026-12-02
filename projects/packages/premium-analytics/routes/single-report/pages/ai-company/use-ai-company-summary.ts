/**
 * External dependencies
 */
import {
	EDGE_ROLLUP_MAX_DAYS,
	useStatsAiCompanies,
	type ReportParams,
} from '@jetpack-premium-analytics/data';
import { useCallback, useMemo } from '@wordpress/element';
/**
 * Internal dependencies
 */
import type { EntitySummary } from '../../../components';

const MS_PER_DAY = 24 * 60 * 60 * 1000;

export type AiCompanySummary = EntitySummary & {
	/** The bots of the company that requested the site. */
	botCount?: number;
};

/**
 * The longest window the edge serves in one request, ending today: the company's identity
 * does not depend on the window the page reads, and All time starts where it does.
 *
 * @return The window as report params.
 */
function edgeHistoryParams(): ReportParams {
	const to = new Date();
	const from = new Date( to.getTime() - ( EDGE_ROLLUP_MAX_DAYS - 1 ) * MS_PER_DAY );

	return { from: from.toISOString(), to: to.toISOString(), interval: 'day' };
}

/**
 * Resolve an AI company's name and bots from its URL key, over the edge history. The lookup lists
 * only the top companies of the rollup, which lags, so a company it misses is still a company: the
 * page keeps its widgets, under the key.
 *
 * @param companyKey - The company key, as the URL carries it.
 * @return The resolved company summary.
 */
export function useAiCompanySummary( companyKey: string ): AiCompanySummary {
	const params = useMemo( edgeHistoryParams, [] );
	const { primary, isLoading, isError, error, refetch } = useStatsAiCompanies( params );
	const providers = primary.data?.data;
	const company = providers?.find( provider => provider.key === companyKey );

	const retry = useCallback( () => {
		void refetch();
	}, [ refetch ] );

	return {
		title: company?.name ?? companyKey,
		botCount: company?.bots.length,
		allTimeStart: params.from,
		isLoading,
		isError,
		error,
		isNotFound: false,
		refetch: retry,
	};
}
