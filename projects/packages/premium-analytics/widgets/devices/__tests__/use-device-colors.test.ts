/**
 * External dependencies
 */
import { renderHook } from '@testing-library/react';
/**
 * Internal dependencies
 */
import useDeviceColors from '../use-device-colors';

jest.mock( '@jetpack-premium-analytics/widgets-toolkit', () => {
	const paletteColor = ( slot: number ) => `slot-${ slot }`;
	return {
		...jest.requireActual( '@jetpack-premium-analytics/widgets-toolkit' ),
		usePaletteColor: () => paletteColor,
	};
} );

describe( 'useDeviceColors', () => {
	it.each( [
		[ 'by share', [ 'tablet', 'desktop' ], { desktop: 'slot-0', tablet: 'slot-2' } ],
		[
			'in the bar order',
			[ 'desktop', 'mobile', 'tablet' ],
			{ desktop: 'slot-0', mobile: 'slot-1', tablet: 'slot-2' },
		],
		[
			'with unknown devices',
			[ 'zeta', 'alpha', 'desktop' ],
			{ desktop: 'slot-0', alpha: 'slot-5', zeta: 'slot-6' },
		],
	] )( 'gives each device its fixed slot when the keys arrive %s', ( _order, keys, expected ) => {
		const { result } = renderHook( () => useDeviceColors( keys ) );

		expect( Object.fromEntries( result.current ) ).toEqual( expected );
	} );
} );
