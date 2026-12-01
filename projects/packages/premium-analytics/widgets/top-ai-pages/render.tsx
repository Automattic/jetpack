/**
 * External dependencies
 */
import {
	isTopAiUrlsRangeTooLong,
	useSiteHomeUrl,
	useStatsTopAiUrls,
	withoutComparison,
} from '@jetpack-premium-analytics/data';
import {
	Leaderboard,
	WIDGET_ROW_LIMIT,
	WidgetRoot,
	describeError,
	useWidgetRootContext,
	type ReportParamsFieldAttributes,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { buildPageRows } from './build-page-rows';
import styles from './style.module.css';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps } from 'react';

export type TopAiPagesAttributes = Record< never, never >;

type TopAiPagesRenderAttributes = TopAiPagesAttributes & Partial< ReportParamsFieldAttributes >;
type TopAiPagesProps = WidgetRenderProps< TopAiPagesRenderAttributes > & {
	/**
	 * Host callback to surface a widget error in the dashboard frame.
	 */
	setError?: ComponentProps< typeof WidgetRoot >[ 'setError' ];
};

function TopAiPagesInner() {
	const { reportParams } = useWidgetRootContext();
	const homeUrl = useSiteHomeUrl();
	// The widget shows no comparison yet, so the comparison period is not requested.
	const params = useMemo(
		() => ( { ...withoutComparison( reportParams ), limit: WIDGET_ROW_LIMIT } ),
		[ reportParams ]
	);
	const { primary, isLoading, isFetching, isError, error, refetch } = useStatsTopAiUrls( params );
	const isRangeTooLong = isTopAiUrlsRangeTooLong( reportParams );
	// A window too long to request still holds the previous window's rows as placeholder data.
	const urls = isRangeTooLong ? undefined : primary.data?.data;
	const rows = useMemo( () => buildPageRows( urls ?? [], homeUrl ), [ urls, homeUrl ] );
	const columns = useMemo(
		() => ( {
			label: __( 'Pages', 'jetpack-premium-analytics-pkg' ),
			metric: 'crawl-requests' as const,
		} ),
		[]
	);

	return (
		<div className={ styles.root }>
			<Leaderboard
				rows={ rows }
				// Placeholder rows from the previous window outlive a failed refetch.
				status={ { isLoading, isFetching, isError: isError && ! rows.length, refetch } }
				error={ describeError( error, {
					retryDescription: __(
						"We couldn't load the pages. Please try again in a moment.",
						'jetpack-premium-analytics-pkg'
					),
					onRetry: refetch,
				} ) }
				empty={
					isRangeTooLong
						? {
								description: __(
									'Requests are available for up to a year at a time. Choose a shorter period.',
									'jetpack-premium-analytics-pkg'
								),
							}
						: undefined
				}
				columns={ columns }
			/>
		</div>
	);
}

export default function TopAiPages( { attributes = {}, setError }: TopAiPagesProps ) {
	return (
		<WidgetRoot attributes={ attributes } setError={ setError }>
			<TopAiPagesInner />
		</WidgetRoot>
	);
}
