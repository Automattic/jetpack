import { useMemo } from 'react';
import { DIMMED_SERIES_OPACITY } from '../../constants';
import { warnOnce } from '../../utils/warn-once';
import type { SeriesData } from '../../types';

/** Reads the opacity a series draws at, or undefined for full strength. */
export type GetSeriesOpacity = ( label: string ) => number | undefined;

/**
 * Resolves `emphasizedSeries` against the primary series.
 *
 * @param data             - The chart's series.
 * @param emphasizedSeries - The label to bring out; null or undefined for none.
 * @return An opacity reader, where a comparison series reads as the primary it shadows. A label
 * no primary series carries dims nothing and warns once, but not before the data has arrived.
 */
export function useSeriesEmphasis(
	data: SeriesData[],
	emphasizedSeries: string | null | undefined
): GetSeriesOpacity {
	const known =
		emphasizedSeries != null &&
		data.some(
			series => series.options?.type !== 'comparison' && series.label === emphasizedSeries
		);
	if ( emphasizedSeries != null && data.length && ! known ) {
		warnOnce(
			`series-emphasis-${ emphasizedSeries }`,
			`emphasizedSeries "${ emphasizedSeries }" matches no primary series label, so nothing is dimmed.`
		);
	}

	// A comparison series shadows the primary in its group, or the only primary.
	const shadowedPrimary = useMemo( () => {
		const primaries = data.filter( series => series.options?.type !== 'comparison' );
		const primaryByGroup = new Map( primaries.map( series => [ series.group, series.label ] ) );
		const onlyPrimary = primaries.length === 1 ? primaries[ 0 ].label : undefined;
		return new Map(
			data.flatMap( ( series ): [ string, string ][] => {
				const primary = primaryByGroup.get( series.group ) ?? onlyPrimary;
				return series.options?.type === 'comparison' && primary
					? [ [ series.label, primary ] ]
					: [];
			} )
		);
	}, [ data ] );

	return useMemo(
		() => ( label: string ) =>
			known && ( shadowedPrimary.get( label ) ?? label ) !== emphasizedSeries
				? DIMMED_SERIES_OPACITY
				: undefined,
		[ emphasizedSeries, known, shadowedPrimary ]
	);
}
