/**
 * External dependencies
 */
import {
	chartInterval,
	getDefaultPreset,
	intervalMenuOptions,
	normalizeReportParams,
	useReportScope,
	useScopeLockedIntervals,
	useSiteDay,
	type StatsPeriod,
} from '@jetpack-premium-analytics/data';
import { DateIntervalDropdown } from '@jetpack-premium-analytics/ui';
import { useCallback, useMemo } from 'react';
/**
 * Internal dependencies
 */
import type { ReportParamsFieldAttributes } from '../field-report-params';
import type { DataFormControlProps } from '@jetpack-premium-analytics/externals';

type ReportParams = ReportParamsFieldAttributes[ 'reportParams' ];

const NO_REPORT_PARAMS: ReportParams = {};

/**
 * The `jpa/report-interval` control: the bucket the item's report params chart by, among the
 * ones their range allows and, when the field lists `elements`, among those. A pick applies
 * at once.
 *
 * @param {DataFormControlProps< Partial< ReportParamsFieldAttributes > >} props - The DataForm control props.
 * @return The control.
 */
export function ReportIntervalField( {
	data,
	field,
	onChange,
}: DataFormControlProps< Partial< ReportParamsFieldAttributes > > ) {
	const committed = data?.reportParams ?? NO_REPORT_PARAMS;
	const { elements } = field;
	const lockedIntervals = useScopeLockedIntervals();
	const intervalUpsell = useReportScope().dateLimits?.intervalUpsell;
	const siteDay = useSiteDay();

	const { options, lockedOptions, unavailableOptions, unavailableHint, value } = useMemo( () => {
		// A window a preset names moves with the site's day.
		void siteDay;
		const periods = elements?.length
			? ( elements.map( element => element.value ) as [ StatsPeriod, ...StatsPeriod[] ] )
			: undefined;
		const params = normalizeReportParams( committed, getDefaultPreset(), { lockedIntervals } );

		return {
			...intervalMenuOptions(
				{ preset: params.preset, from: params.from, to: params.to },
				lockedIntervals,
				periods
			),
			// Clamp, don't rewrite: the saved bucket shows again once the range allows it.
			value: periods ? chartInterval( params, periods, lockedIntervals ) : params.interval,
		};
	}, [ elements, committed, lockedIntervals, siteDay ] );

	const changeInterval = useCallback(
		( next: string ) => {
			// A pick that changes nothing is no edit.
			if ( next !== committed.interval ) {
				onChange( { reportParams: { ...committed, interval: next } } );
			}
		},
		[ committed, onChange ]
	);

	return (
		<DateIntervalDropdown
			options={ options }
			lockedOptions={ lockedOptions }
			lockUpsell={ intervalUpsell }
			unavailableOptions={ unavailableOptions }
			unavailableHint={ unavailableHint }
			value={ value }
			onChange={ changeInterval }
		/>
	);
}
