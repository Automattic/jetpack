/**
 * External dependencies
 */
import { usePaletteColor } from '@jetpack-premium-analytics/widgets-toolkit';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { DEVICE_LABELS } from './use-device-views';

const KNOWN_DEVICES = Object.keys( DEVICE_LABELS );

/**
 * Each device's color, by a fixed palette slot rather than by share, so a device keeps its color in both views and across loads.
 *
 * @param keys - The devices' API keys.
 * @return The color of each key.
 */
export default function useDeviceColors( keys: readonly string[] ): Map< string, string > {
	const paletteColor = usePaletteColor();

	return useMemo( () => {
		const others = keys.filter( key => ! KNOWN_DEVICES.includes( key ) ).sort();
		return new Map(
			keys.map( key => {
				const slot = KNOWN_DEVICES.indexOf( key );
				return [
					key,
					paletteColor( slot === -1 ? KNOWN_DEVICES.length + others.indexOf( key ) : slot ),
				];
			} )
		);
	}, [ keys, paletteColor ] );
}
