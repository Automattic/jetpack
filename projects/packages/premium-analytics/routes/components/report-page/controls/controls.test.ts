/**
 * Internal dependencies
 */
import { ReportParamsField } from '../../../../packages/fields/src/field-report-params';
import { buildControlFields, getEditedControl } from './controls';

describe( 'buildControlFields', () => {
	it( 'resolves a declared field through its registered type', () => {
		const elements = [ { value: 'last-7-days', label: 'Last 7 days' } ];
		const fields = buildControlFields( [ { id: 'range', type: 'jpa/report-params', elements } ] );

		expect( fields ).toHaveLength( 1 );
		expect( fields[ 0 ] ).toMatchObject( { id: 'range', elements, Edit: ReportParamsField } );
	} );

	it.each( [
		[ 'none for an empty list', [], [] ],
		[ 'the default date control for null', null, [ 'reportParams' ] ],
	] )( 'builds %s', ( _, controls, ids ) => {
		const fields = buildControlFields( controls );

		expect( fields.map( field => field.id ) ).toEqual( ids );
		expect( fields.every( field => field.Edit === ReportParamsField ) ).toBe( true );
	} );

	it( 'leaves the comparison out for a page that does not compare', () => {
		const controls = [
			{ id: 'reportParams', type: 'jpa/report-params' },
			{ id: 'comparison', type: 'jpa/report-comparison' },
			{ id: 'interval', type: 'jpa/report-interval' },
		];

		expect( buildControlFields( controls, false ).map( field => field.id ) ).toEqual( [
			'reportParams',
			'interval',
		] );
	} );
} );

describe( 'getEditedControl', () => {
	const CURRENT = {
		preset: 'last-7-days',
		from: '2026-06-10',
		to: '2026-06-16',
		interval: 'day',
		comp: '1',
		compare_from: '2026-06-03',
		compare_to: '2026-06-09',
		compare_preset: 'previous-period',
	};

	it.each( [
		[ 'the range for a new window', { from: '2026-06-01' }, 'range' ],
		[
			'the range for a new window that moves its compared period and its bucket',
			{ preset: 'last-30-days', from: '2026-05-18', compare_from: '2026-04-18', interval: 'week' },
			'range',
		],
		[ 'the range for the window the page is already on', {}, 'range' ],
		[
			'the comparison for another compared period',
			{ compare_preset: 'previous-year', compare_from: '2025-06-10', compare_to: '2025-06-16' },
			'comparison',
		],
		[
			'the comparison for a cleared one',
			{
				comp: undefined,
				compare_from: undefined,
				compare_to: undefined,
				compare_preset: undefined,
			},
			'comparison',
		],
		[ 'the interval for another bucket', { interval: 'week' }, 'interval' ],
	] )( 'names %s', ( _, patch, control ) => {
		expect( getEditedControl( CURRENT, { ...CURRENT, ...patch } ) ).toBe( control );
	} );
} );
