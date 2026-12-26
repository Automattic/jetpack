import { readComparisonEdit } from './comparison-edit';

const WEEK = { preset: 'custom', from: '2026-06-10T00:00:00', to: '2026-06-16T23:59:59' };
const YEAR = { preset: 'custom', from: '2025-01-01T00:00:00', to: '2025-12-31T23:59:59' };
const LAST_WEEK = {
	comp: '1',
	compare_preset: 'previous-period',
	compare_from: '2026-06-03T00:00:00',
	compare_to: '2026-06-09T23:59:59',
};
const LAST_MONTH = {
	comp: '1',
	compare_preset: 'previous-month',
	compare_from: '2026-05-10T00:00:00',
	compare_to: '2026-05-16T23:59:59',
};
const YEAR_BEFORE = {
	comp: '1',
	compare_preset: 'previous-period',
	compare_from: '2024-01-01T00:00:00',
	compare_to: '2024-12-31T23:59:59',
};

describe( 'readComparisonEdit', () => {
	it.each( [
		[ 'switches it on', WEEK, { ...WEEK, ...LAST_WEEK }, 'previous-period' ],
		[ 'picks another', { ...WEEK, ...LAST_WEEK }, { ...WEEK, ...LAST_MONTH }, 'previous-month' ],
	] )( 'returns the comparison when the reader %s', ( _, applied, next, presetId ) => {
		const edit = readComparisonEdit( applied, next, 'UTC' );

		expect( edit?.presetId ).toBe( presetId );
		expect( edit?.range?.from?.toISOString() ).toContain( next.compare_from.slice( 0, 10 ) );
	} );

	it( 'returns no range when the reader switches it off', () => {
		expect( readComparisonEdit( { ...WEEK, ...LAST_WEEK }, WEEK, 'UTC' ) ).toEqual( {} );
	} );

	it.each( [
		[ 'stays off', WEEK, YEAR ],
		[ 'moves with the window', { ...WEEK, ...LAST_WEEK }, { ...YEAR, ...YEAR_BEFORE } ],
		[
			'falls back for a window its preset cannot serve',
			{ ...WEEK, ...LAST_MONTH },
			{ ...YEAR, ...YEAR_BEFORE },
		],
	] )( 'returns nothing when the comparison %s', ( _, applied, next ) => {
		expect( readComparisonEdit( applied, next, 'UTC' ) ).toBeUndefined();
	} );
} );
