/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { useStatsDevices } from '@jetpack-premium-analytics/data';
import { formatDisplayLabel } from '@jetpack-premium-analytics/widgets-toolkit';
import type {
	ReportParams,
	StatsDevicesComparisonItem,
	StatsDeviceProperty,
} from '@jetpack-premium-analytics/data';

export interface DeviceView {
	label: string;
	displayLabel: string;
	percentage: number;
	previousPercentage?: number;
}

interface UseDeviceViewsArgs {
	/**
	 * PA ReportParams injected by the host via attributes.
	 */
	reportParams: ReportParams;
	/**
	 * Maximum rows to display (0 = all).
	 */
	max: number;
	/**
	 * Device dimension to break down by.
	 */
	deviceProperty?: StatsDeviceProperty;
}

interface DeviceViewsState {
	data: DeviceView[];
	hasComparison: boolean;
	isLoading: boolean;
	isFetching: boolean;
	isError: boolean;
	csvIsError: boolean;
	csvIsPlaceholderData: boolean;
	error: unknown;
	refetch: () => void;
}

/**
 * Maps raw API device keys to human-readable display labels.
 * Keys not in this map are title-cased as a fallback.
 * Key order also sets each device's chart color, so add new devices at the end.
 */
export const DEVICE_LABELS: Record< string, string > = {
	desktop: __( 'Desktop', 'jetpack-premium-analytics-pkg' ),
	mobile: __( 'Mobile', 'jetpack-premium-analytics-pkg' ),
	tablet: __( 'Tablet', 'jetpack-premium-analytics-pkg' ),
	phone: __( 'Phone', 'jetpack-premium-analytics-pkg' ),
	unknown: __( 'Unknown', 'jetpack-premium-analytics-pkg' ),
};

/**
 * Converts a StatsDevicesItem from the data layer to the widget's DeviceView shape.
 */
function toDeviceView( item: StatsDevicesComparisonItem ): DeviceView {
	const key = typeof item.label === 'string' ? item.label : String( item.label );
	return {
		label: key,
		displayLabel: formatDisplayLabel( key, DEVICE_LABELS ),
		percentage: item.value,
		previousPercentage: item.previousValue,
	};
}

/**
 * Fetch device percentages for the Devices widget via the shared Stats data layer.
 */
export default function useDeviceViews( {
	reportParams,
	max,
	deviceProperty = 'screensize',
}: UseDeviceViewsArgs ): DeviceViewsState {
	const statsParams = {
		...reportParams,
		deviceProperty,
	};

	const { primary, comparisonRows, hasComparison, isLoading, isFetching, isError, error, refetch } =
		useStatsDevices( statsParams, { maxRows: max } );

	const items = useMemo(
		() => ( comparisonRows?.rows ?? [] ).map( toDeviceView ),
		[ comparisonRows ]
	);

	// The Stats queries carry `placeholderData: previousData => previousData`, so a
	// failed range change keeps the prior period's rows in `data` while `isError`
	// flips true. Only surface the error when there's nothing to show, so a transient
	// refetch failure doesn't replace populated rows with the error state. `error` is
	// gated by the same predicate so it is populated iff `isError` is true.
	const showError = items.length === 0 && isError;

	return {
		data: items,
		hasComparison,
		isLoading,
		isFetching,
		isError: showError,
		csvIsError: primary.isError,
		csvIsPlaceholderData: primary.isPlaceholderData,
		error: showError ? error : null,
		refetch,
	};
}
