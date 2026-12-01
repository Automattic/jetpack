jest.mock( '@wordpress/route', () => {
	const { mockWordPressRoute } = jest.requireActual( '../../../../../tests/js/route-test-utils' );

	return mockWordPressRoute;
} );

/**
 * External dependencies
 */
import { renderHook } from '@testing-library/react';
import { getSettings, setSettings } from '@wordpress/date';
import {
	MENU_SURFACE_PRESETS_WITH_ALL_TIME,
	PRESET_ALL_TIME,
	computePrimaryRange,
	dateToISOStringWithTZ,
} from '@jetpack-premium-analytics/datetime';
import { useReportDateFilters } from '@jetpack-premium-analytics/routing';
/**
 * Internal dependencies
 */
import { mockWordPressRoute, setMockRouteSearch } from '../../../../../tests/js/route-test-utils';
import { useDetailDateControls } from './use-detail-date-controls';

// A zone ahead of UTC, so a visitor-zone reading of the wall time would land on
// a different day than the site's.
const TIME_ZONE = 'Asia/Taipei';
const DEFAULTS = getSettings();

/**
 * A date-filter controller slice with nothing applied or staged, overridable per test.
 *
 * @param overrides - Fields to set on the slice; the draft follows the applied fields unless set.
 * @return The controller slice.
 */
function filters( overrides: Partial< Parameters< typeof useDetailDateControls >[ 1 ] > = {} ) {
	return {
		appliedPresetId: overrides.appliedPresetId,
		appliedRange: overrides.appliedRange ?? {},
		presetId: overrides.appliedPresetId,
		range: overrides.appliedRange ?? {},
		replaceRange: jest.fn(),
		timeZone: TIME_ZONE,
		...overrides,
	};
}

describe( 'useDetailDateControls with the site ahead of UTC', () => {
	beforeAll( () => {
		setSettings( {
			...DEFAULTS,
			timezone: { offset: 8, offsetFormatted: '8', string: TIME_ZONE, abbr: '' },
		} );
	} );

	afterAll( () => {
		setSettings( DEFAULTS );
	} );

	describe( 'useDetailDateControls', () => {
		it( 'offers the period menu alone, anchored on the site-local publish instant', () => {
			const { result } = renderHook( () =>
				useDetailDateControls( '2026-07-08 00:29:35', filters() )
			);

			expect( result.current.dateControls ).toMatchObject( {
				presetIds: MENU_SURFACE_PRESETS_WITH_ALL_TIME,
				withIntervalControl: false,
				stepping: undefined,
			} );
			// Unset, not false: the panel's own default is what offers Custom range.
			expect( result.current.dateControls ).not.toHaveProperty( 'withCustomRange' );
			// Half past midnight in Taipei, not in the runner's zone.
			expect( result.current.dateControls.allTimeStart?.toISOString() ).toBe(
				'2026-07-07T16:29:35.000Z'
			);
		} );

		it( 'reads an offset-bearing publish instant as given', () => {
			const { result } = renderHook( () =>
				useDetailDateControls( '2026-07-08 10:29:35Z', filters() )
			);

			expect( result.current.dateControls.allTimeStart?.toISOString() ).toBe(
				'2026-07-08T10:29:35.000Z'
			);
		} );

		it( 'leaves all time unanchored while the publish date is unknown or unreadable', () => {
			expect(
				renderHook( () => useDetailDateControls( undefined, filters() ) ).result.current
					.dateControls.allTimeStart
			).toBeUndefined();
			expect(
				renderHook( () => useDetailDateControls( 'not a date', filters() ) ).result.current
					.dateControls.allTimeStart
			).toBeUndefined();
		} );

		it( 're-anchors an applied all-time range once the publish date resolves', () => {
			const replaceRange = jest.fn();
			const unanchored = { from: new Date( '2020-01-01T00:00:00+08:00' ), to: new Date() };
			const { rerender } = renderHook(
				( { publishedDate }: { publishedDate?: string } ) =>
					useDetailDateControls(
						publishedDate,
						filters( { appliedPresetId: 'all-time', appliedRange: unanchored, replaceRange } )
					),
				{ initialProps: {} }
			);

			expect( replaceRange ).not.toHaveBeenCalled();

			rerender( { publishedDate: '2026-07-08 00:29:35' } );

			expect( replaceRange ).toHaveBeenCalledTimes( 1 );
			const [ range, presetId ] = replaceRange.mock.calls[ 0 ];
			expect( presetId ).toBe( 'all-time' );
			expect( dateToISOStringWithTZ( range.from, TIME_ZONE ) ).toBe(
				'2026-07-08T00:00:00.000+08:00'
			);
		} );

		it( 'asks the router for the anchor once while it is still navigating', () => {
			setMockRouteSearch( {
				preset: 'all-time',
				from: '2020-01-01T00:00:00.000+08:00',
				to: '2026-12-31T23:59:59.999+08:00',
				interval: 'month',
			} );
			// The navigation never lands, so the URL keeps its range. Fail fast: without
			// the fix the loop never ends, and the run dies out of memory.
			const navigate = jest.fn( () => {
				if ( navigate.mock.calls.length > 5 ) {
					throw new Error( 'The anchor kept navigating.' );
				}
			} );
			const useNavigate = jest
				.spyOn( mockWordPressRoute, 'useNavigate' )
				.mockReturnValue( navigate );

			try {
				renderHook( () =>
					useDetailDateControls( '2026-07-08 00:29:35', useReportDateFilters( '/post/$postId' ) )
				);
			} finally {
				useNavigate.mockRestore();
				setMockRouteSearch();
			}

			expect( navigate ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'leaves an all-time range that already starts on the publish day alone', () => {
			const replaceRange = jest.fn();
			renderHook( () =>
				useDetailDateControls(
					'2026-07-08 00:29:35',
					filters( {
						appliedPresetId: 'all-time',
						appliedRange: { from: new Date( '2026-07-08T00:00:00+08:00' ), to: new Date() },
						replaceRange,
					} )
				)
			);

			expect( replaceRange ).not.toHaveBeenCalled();
		} );

		it( 'never touches a range that is not all time', () => {
			const replaceRange = jest.fn();
			renderHook( () =>
				useDetailDateControls(
					'2026-07-08 00:29:35',
					filters( {
						appliedPresetId: 'last-7-days',
						appliedRange: { from: new Date( '2020-01-01T00:00:00+08:00' ), to: new Date() },
						replaceRange,
					} )
				)
			);

			expect( replaceRange ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'useDetailDateControls anchoring', () => {
		const PUBLISHED = new Date( '2026-07-08T00:00:00+08:00' );
		const PROVISIONAL = computePrimaryRange( PRESET_ALL_TIME, TIME_ZONE );
		const ANCHORED = computePrimaryRange( PRESET_ALL_TIME, TIME_ZONE, { startDate: PUBLISHED } );

		it.each( [
			[ 'holds widgets while the start is still loading', undefined, PROVISIONAL, true, true ],
			[ 'releases them once the start will not arrive', undefined, PROVISIONAL, false, false ],
			[ 'holds them until the range moves to the start', PUBLISHED, PROVISIONAL, false, true ],
			[ 'releases them once anchored', PUBLISHED, ANCHORED, false, false ],
			[
				'never holds a reload already anchored while the start loads',
				undefined,
				ANCHORED,
				true,
				false,
			],
		] )( '%s', ( _case, start, appliedRange, isStartPending, expected ) => {
			const { result } = renderHook( () =>
				useDetailDateControls(
					start?.toISOString(),
					filters( { appliedPresetId: 'all-time', appliedRange } ),
					isStartPending
				)
			);

			expect( result.current.isAnchoringAllTime ).toBe( expected );
		} );

		it( 'never holds a range that is not all time', () => {
			const { result } = renderHook( () =>
				useDetailDateControls(
					undefined,
					filters( { appliedPresetId: 'last-7-days', appliedRange: PROVISIONAL } ),
					true
				)
			);

			expect( result.current.isAnchoringAllTime ).toBe( false );
		} );
	} );
} );
