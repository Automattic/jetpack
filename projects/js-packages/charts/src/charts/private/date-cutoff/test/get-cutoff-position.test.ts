import { scaleBand, scaleTime } from '@visx/scale';
import { getCutoffPosition } from '../get-cutoff-position';

const months = [ '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01' ].map(
	day => new Date( `${ day }T00:00:00Z` )
);
const at = ( day: string ) => new Date( `${ day }T00:00:00Z` );

describe( 'getCutoffPosition', () => {
	describe( 'on a band scale over dates', () => {
		// Steps of 100 with a 20 gap between bars: September's step runs 0–100.
		const band = scaleBand< Date >( {
			domain: months,
			range: [ 0, 400 ],
			paddingInner: 0.2,
			paddingOuter: 0.1,
		} );

		it.each( [
			[ 'part way into a month', '2026-11-11', 200 + ( 10 / 30 ) * 100, false ],
			[ 'on the first day of a month, in the gap before it', '2026-10-01', 100, false ],
			[ 'in the last month, by its own length', '2026-12-16', 300 + ( 15 / 31 ) * 100, false ],
			[ 'on the last day of the last month', '2026-12-31', 300 + ( 30 / 31 ) * 100, false ],
			[ 'past the last month, at the plot edge', '2027-06-01', 400, true ],
		] )( 'places a date %s', ( _, day, expected, pastEnd ) => {
			const position = getCutoffPosition( band, at( day ) );

			expect( position?.x ).toBeCloseTo( expected );
			expect( position?.pastEnd ).toBe( pastEnd );
		} );

		it.each( [
			[ 'before the first bucket', '2026-08-01' ],
			[ 'on the first bucket', '2026-09-01' ],
		] )( 'draws nothing for a date %s', ( _, day ) => {
			expect( getCutoffPosition( band, at( day ) ) ).toBeNull();
		} );

		it( 'draws nothing on a band of labels', () => {
			const labels = scaleBand< string >( { domain: [ 'a', 'b' ], range: [ 0, 200 ] } );

			expect(
				getCutoffPosition(
					labels as unknown as Parameters< typeof getCutoffPosition >[ 0 ],
					at( '2026-11-11' )
				)
			).toBeNull();
		} );
	} );

	describe( 'on a time scale', () => {
		const time = scaleTime( {
			domain: [ at( '2026-11-01' ), at( '2026-12-01' ) ],
			range: [ 0, 300 ],
		} );

		it.each( [
			[ 'inside the domain', '2026-11-11', 100, false ],
			[ 'on the domain end', '2026-12-01', 300, false ],
			[ 'past the domain, at the plot edge', '2027-01-01', 300, true ],
		] )( 'places a date %s', ( _, day, expected, pastEnd ) => {
			const position = getCutoffPosition( time, at( day ) );

			expect( position?.x ).toBeCloseTo( expected );
			expect( position?.pastEnd ).toBe( pastEnd );
		} );

		it( 'draws nothing for a date on or before the domain start', () => {
			expect( getCutoffPosition( time, at( '2026-11-01' ) ) ).toBeNull();
		} );
	} );
} );
