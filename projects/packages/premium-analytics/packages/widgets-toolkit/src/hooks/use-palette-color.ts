/**
 * External dependencies
 */
import { useGlobalChartsContext } from '@jetpack-premium-analytics/externals';
import { useCallback } from 'react';

/**
 * Reads the charts palette by slot, for a widget that pins its items to fixed colors.
 *
 * @return The color of a zero-based palette slot.
 */
export function usePaletteColor(): ( slot: number ) => string {
	const { getElementStyles } = useGlobalChartsContext();

	return useCallback(
		( slot: number ) => getElementStyles( { index: slot } ).color,
		[ getElementStyles ]
	);
}
