import { PeriodSelector } from '@automattic/jetpack-components';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import DashboardLayout from '../../src/dashboard/components/dashboard-layout';
import FetchErrorNotice from '../../src/dashboard/components/fetch-error-notice';
import FreeTierNotice, {
	FREE_TIER_AT_LIMIT_MESSAGE,
} from '../../src/dashboard/components/free-tier-notice';
import KpiCardsRow from '../../src/dashboard/components/overview/kpi-cards-row';
import MostViewedCard from '../../src/dashboard/components/overview/most-viewed-card';
import StorageMeterCard from '../../src/dashboard/components/overview/storage-meter-card';
import TopByWatchTimeCard from '../../src/dashboard/components/overview/top-by-watch-time-card';
import ViewsTrendsCard from '../../src/dashboard/components/overview/views-trends-card';
import QueryClientWrapper from '../../src/dashboard/components/query-client-wrapper';
import { useFreeTier } from '../../src/dashboard/hooks/use-free-tier';
import { useStats } from '../../src/dashboard/hooks/use-stats';
import './style.scss';
import type { ActiveMetric, DateRange } from '../../src/dashboard/types/stats';
import type { PeriodPreset } from '@automattic/jetpack-components';

// Stable ids that wire the KPI tablist to the chart tabpanel via ARIA.
// Defined here so both children agree without a separate constants file.
const TRENDS_PANEL_ID = 'vp-overview-trends-panel';
const KPI_TAB_IDS: Record< ActiveMetric, string > = {
	views: 'vp-overview-kpi-tab-views',
	impressions: 'vp-overview-kpi-tab-impressions',
	watch_time: 'vp-overview-kpi-tab-watch-time',
};

const getDateRangePresets = (): PeriodPreset< DateRange >[] => [
	{ value: 'last_7_days', label: __( 'Last 7 days', 'jetpack-videopress-pkg' ) },
	{ value: 'last_30_days', label: __( 'Last 30 days', 'jetpack-videopress-pkg' ) },
	{ value: 'last_90_days', label: __( 'Last 90 days', 'jetpack-videopress-pkg' ) },
	{ value: 'last_365_days', label: __( 'Last 365 days', 'jetpack-videopress-pkg' ) },
];

const StageInner = () => {
	const {
		stats,
		isLoading,
		isError,
		error: statsError,
		hasData,
		refetch,
		dateRange,
		setDateRange,
		granularity,
		setGranularity,
		activeMetric,
		setActiveMetric,
		compare,
		setCompare,
	} = useStats();
	const { isFree, isAtomic, isUnlimited, isAtLimit, videoCount, videoCountKnown } = useFreeTier();
	const dateRangePresets = useMemo( getDateRangePresets, [] );

	const showStorageMeter = isFree === false && videoCount > 0 && ! isUnlimited && ! isAtomic;
	// A failed stats request would otherwise render as all-zero KPI cards —
	// indistinguishable from a genuine zero-activity site. Only when there's
	// no (cached) data behind it, though: a failed *background* refetch keeps
	// the stats already on screen instead of swapping them for the error pane.
	const statsUnavailable = isError && ! hasData;

	return (
		<DashboardLayout
			activeTab="stats"
			actions={
				<PeriodSelector< DateRange >
					label={ __( 'Date range', 'jetpack-videopress-pkg' ) }
					presets={ dateRangePresets }
					value={ dateRange }
					onChange={ setDateRange }
				/>
			}
		>
			<div className="vp-overview">
				{ /* Once the free uploads are used, say so in the Library's words:
				     the generic "allows 10 video uploads" copy reads as if some
				     are still left (VIDP-250). The location stays `overview` so the
				     impression series isn't split; its video_count tells the
				     two states apart. */ }
				{ isFree && (
					<FreeTierNotice
						location="overview"
						message={ isAtLimit ? FREE_TIER_AT_LIMIT_MESSAGE : undefined }
						videoCount={ videoCountKnown ? videoCount : undefined }
					/>
				) }
				{ statsUnavailable ? (
					<FetchErrorNotice
						className="vp-overview__error"
						message={ __( 'We couldn’t load your video stats.', 'jetpack-videopress-pkg' ) }
						error={ statsError }
						onRetry={ () => refetch() }
					/>
				) : (
					<>
						<KpiCardsRow
							views={ stats.views }
							impressions={ stats.impressions }
							watchTimeSeconds={ stats.watchTimeSeconds }
							isLoading={ isLoading }
							activeMetric={ activeMetric }
							onChangeActiveMetric={ setActiveMetric }
							tabIds={ KPI_TAB_IDS }
							panelId={ TRENDS_PANEL_ID }
						/>
						<ViewsTrendsCard
							series={ stats.series }
							activeMetric={ activeMetric }
							compare={ compare }
							granularity={ granularity }
							isLoading={ isLoading }
							onChangeCompare={ setCompare }
							onChangeGranularity={ setGranularity }
							panelId={ TRENDS_PANEL_ID }
							activeTabId={ KPI_TAB_IDS[ activeMetric ] }
						/>
					</>
				) }
				{ /* Storage isn't stats-derived (it sources its own data via
				     useSite), so a stats failure doesn't take it down. */ }
				{ showStorageMeter && <StorageMeterCard /> }
				{ ! statsUnavailable && (
					<div className="vp-overview__row--bottom">
						<MostViewedCard videos={ stats.topVideos } isLoading={ isLoading } />
						<TopByWatchTimeCard videos={ stats.topVideosByWatchTime } isLoading={ isLoading } />
					</div>
				) }
			</div>
		</DashboardLayout>
	);
};

const Stage = () => (
	<QueryClientWrapper route="overview">
		<StageInner />
	</QueryClientWrapper>
);

export { Stage as stage };
