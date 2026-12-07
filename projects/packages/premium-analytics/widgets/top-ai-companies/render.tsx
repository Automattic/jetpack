/**
 * External dependencies
 */
import {
	isEdgeWindowTooLong,
	toPostId,
	useStatsAiCompanies,
} from '@jetpack-premium-analytics/data';
import { buildDashboardHref } from '@jetpack-premium-analytics/routing';
import {
	Leaderboard,
	WidgetRoot,
	aiCompaniesCsvExporter,
	describeError,
	useReportActions,
	useWidgetNavigationSearch,
	useWidgetRootContext,
	type LeaderboardRowInput,
	type ReportParamsFieldAttributes,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useMemo } from 'react';
/**
 * Internal dependencies
 */
import {
	OTHER_COMPANIES_ID,
	buildCompanyRows,
	buildMoreRow,
	buildOtherCompaniesRow,
} from './build-company-rows';
import styles from './style.module.css';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps } from 'react';

export type TopAiCompaniesAttributes = Record< never, never >;

type TopAiCompaniesRenderAttributes = TopAiCompaniesAttributes &
	Partial< ReportParamsFieldAttributes >;
type TopAiCompaniesProps = WidgetRenderProps< TopAiCompaniesRenderAttributes > & {
	/**
	 * Host callback to surface a widget error in the dashboard frame.
	 */
	setError?: ComponentProps< typeof WidgetRoot >[ 'setError' ];
};

function rowAriaLabel( row: LeaderboardRowInput ) {
	if ( row.id === OTHER_COMPANIES_ID ) {
		return __( 'View the other companies', 'jetpack-premium-analytics-pkg' );
	}
	return sprintf(
		/* translators: %s: an AI company. */
		__( 'View the bots of %s', 'jetpack-premium-analytics-pkg' ),
		row.label
	);
}

function TopAiCompaniesInner() {
	const { reportParams } = useWidgetRootContext();
	const { comparisonRows, hasComparison, isLoading, isFetching, isError, error, refetch } =
		useStatsAiCompanies( reportParams );
	const isRangeTooLong = isEdgeWindowTooLong( reportParams );
	// A window too long to request still holds the previous window's rows as placeholder data.
	const companies = isRangeTooLong ? undefined : comparisonRows?.rows;
	const rows = useMemo( () => buildCompanyRows( companies ?? [] ), [ companies ] );

	// On a post's page the rows count that post, and the report and its CSV would count the site.
	const isPostScoped = toPostId( reportParams.post_id ) > 0;
	useReportActions(
		isPostScoped
			? {}
			: {
					report: 'ai-companies',
					csv: {
						exporter: aiCompaniesCsvExporter,
						status: { isLoading, isError },
						rowCount: rows.length,
					},
				}
	);

	const navigationSearch = useWidgetNavigationSearch( {} );
	const reportHref = isPostScoped
		? undefined
		: buildDashboardHref( '/reports/ai-companies', navigationSearch );
	const moreRow = useCallback(
		( hidden: LeaderboardRowInput[], parent: LeaderboardRowInput ) =>
			buildMoreRow( hidden, parent, reportHref ),
		[ reportHref ]
	);

	const columns = useMemo(
		() => ( {
			label: __( 'Companies', 'jetpack-premium-analytics-pkg' ),
			metric: 'crawl-requests' as const,
			figures: [ 'blocked' as const ],
		} ),
		[]
	);
	const drillDown = useMemo(
		() => ( {
			backLabel: __( 'All AI companies', 'jetpack-premium-analytics-pkg' ),
			rowAriaLabel,
		} ),
		[]
	);

	return (
		<div className={ styles.root }>
			<Leaderboard
				rows={ rows }
				// Placeholder rows from the previous window outlive a failed refetch.
				status={ {
					isLoading,
					isFetching,
					isError: isError && ! rows.length,
					hasComparison,
					refetch,
				} }
				error={ describeError( error, {
					retryDescription: __(
						"We couldn't load the AI companies. Please try again in a moment.",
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
				drillDown={ drillDown }
				overflowRow={ buildOtherCompaniesRow }
				moreRow={ moreRow }
			/>
		</div>
	);
}

export default function TopAiCompanies( { attributes = {}, setError }: TopAiCompaniesProps ) {
	return (
		<WidgetRoot attributes={ attributes } setError={ setError }>
			<TopAiCompaniesInner />
		</WidgetRoot>
	);
}
