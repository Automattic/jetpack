/**
 * External dependencies
 */
import {
	getDefaultPreset,
	hasComparisonEnabled,
	normalizeReportParams,
	useSiteDay,
} from '@jetpack-premium-analytics/data';
import {
	PRESET_CUSTOM,
	isComparisonPresetId,
	isPrimaryPreset,
	type ComparisonPresetId,
} from '@jetpack-premium-analytics/datetime';
import { decodeDateSearchParam, encodeDateToSearchParam } from '@jetpack-premium-analytics/routing';
import { DateComparisonDropdown, useComparisonDatePresets } from '@jetpack-premium-analytics/ui';
import { useCallback, useMemo } from 'react';
/**
 * Internal dependencies
 */
import type { ReportParamsFieldAttributes } from '../field-report-params';
import type { DataFormControlProps } from '@jetpack-premium-analytics/externals';

type ReportParams = ReportParamsFieldAttributes[ 'reportParams' ];

const NO_REPORT_PARAMS: ReportParams = {};

/**
 * The `jpa/report-comparison` control: the period the item's report params compare against,
 * among the ones their range offers. A pick applies at once.
 *
 * @param {DataFormControlProps< Partial< ReportParamsFieldAttributes > >} props - The DataForm control props.
 * @return The control.
 */
export function ReportComparisonField( {
	data,
	onChange,
}: DataFormControlProps< Partial< ReportParamsFieldAttributes > > ) {
	const committed = data?.reportParams ?? NO_REPORT_PARAMS;
	const siteDay = useSiteDay();

	const { range, presetId } = useMemo( () => {
		// A window a preset names moves with the site's day.
		void siteDay;
		const params = normalizeReportParams( committed, getDefaultPreset() );
		// Normalizing reads a custom range as no preset.
		const preset = committed.preset === PRESET_CUSTOM ? PRESET_CUSTOM : params.preset;

		return {
			range: {
				from: decodeDateSearchParam( params.from ),
				to: decodeDateSearchParam( params.to ),
			},
			presetId: preset && isPrimaryPreset( preset ) ? preset : undefined,
		};
	}, [ committed, siteDay ] );
	const presets = useComparisonDatePresets( range, presetId );

	const comparisonPresetId =
		hasComparisonEnabled( committed ) && isComparisonPresetId( committed.compare_preset )
			? committed.compare_preset
			: undefined;

	const changePreset = useCallback(
		( id: ComparisonPresetId ) => {
			const preset = presets.find( candidate => candidate.id === id );

			onChange( {
				reportParams: {
					...committed,
					compare_from: encodeDateToSearchParam( preset?.range.from ),
					compare_to: encodeDateToSearchParam( preset?.range.to ),
					compare_preset: preset ? id : undefined,
					comp: preset ? '1' : undefined,
				},
			} );
		},
		[ committed, onChange, presets ]
	);

	const clear = useCallback( () => {
		onChange( {
			reportParams: {
				...committed,
				compare_from: undefined,
				compare_to: undefined,
				compare_preset: undefined,
				comp: undefined,
			},
		} );
	}, [ committed, onChange ] );

	return (
		<DateComparisonDropdown
			presets={ presets }
			enabled={ !! comparisonPresetId }
			presetId={ comparisonPresetId }
			onPresetChange={ changePreset }
			onClear={ clear }
		/>
	);
}
