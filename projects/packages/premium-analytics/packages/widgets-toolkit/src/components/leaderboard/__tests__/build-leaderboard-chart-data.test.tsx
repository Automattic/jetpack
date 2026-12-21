/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import {
	buildLeaderboardChartData,
	type LeaderboardRowInput,
} from '../build-leaderboard-chart-data';
import { resolveDrillDownTrail } from '../drill-down-trail';

const ROWS: LeaderboardRowInput[] = [
	{ id: 'a', label: 'Alpha', value: 80, previousValue: 100 },
	{ id: 'b', label: 'Beta', value: 40 },
	{ id: 'c', label: 'Gamma', value: 20, previousValue: 10 },
];

describe( 'buildLeaderboardChartData', () => {
	it( 'passes both period values through and leaves shares and deltas to the chart', () => {
		const data = buildLeaderboardChartData( ROWS );

		expect( data.map( row => row.currentValue ) ).toEqual( [ 80, 40, 20 ] );
		expect( data.map( row => row.previousValue ) ).toEqual( [ 100, undefined, 10 ] );
		expect(
			data.some( row => [ 'currentShare', 'previousShare', 'delta' ].some( key => key in row ) )
		).toBe( false );
	} );

	it( 'passes a row’s further figures through under their metric', () => {
		const data = buildLeaderboardChartData( [
			{ id: 'a', label: 'Alpha', value: 80, figures: { blocked: { value: 5, previousValue: 2 } } },
			{ id: 'b', label: 'Beta', value: 40 },
		] );

		expect( data[ 0 ].figures ).toEqual( { blocked: { value: 5, previousValue: 2 } } );
	} );

	it( 'keeps the first maxRows rows', () => {
		const data = buildLeaderboardChartData( ROWS, { maxRows: 2 } );

		expect( data.map( row => row.id ) ).toEqual( [ 'a', 'b' ] );
	} );

	it( 'defaults a row to no media and no action', () => {
		const [ row ] = buildLeaderboardChartData( [ { id: 'a', label: 'Alpha', value: 1 } ] );

		render( row.label );

		expect( screen.getByText( 'Alpha' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'img' ) ).not.toBeInTheDocument();
		expect( row.onClick ).toBeUndefined();
	} );

	it( 'hands a heading to the chart as a plain label with no action', () => {
		const [ heading ] = buildLeaderboardChartData(
			[
				{
					id: 'h',
					label: 'Section',
					value: 3,
					heading: true,
					children: [ { id: 'c', label: 'Child', value: 1 } ],
				},
			],
			{ drillDown: { onSelect: jest.fn(), rowAriaLabel: row => row.label } }
		);

		expect( heading ).toMatchObject( { label: 'Section', heading: true, currentValue: 3 } );
		expect( heading.onClick ).toBeUndefined();
	} );

	it( 'turns a row with children into a drill-down when asked, over its own action', () => {
		const onSelect = jest.fn();
		const parent: LeaderboardRowInput = {
			id: 'p',
			label: 'Parent',
			value: 3,
			action: { kind: 'link', href: 'https://example.com/' },
			children: [ { id: 'c', label: 'Child', value: 1 } ],
		};

		const [ drilled ] = buildLeaderboardChartData( [ parent ], {
			drillDown: { onSelect, rowAriaLabel: row => `Open ${ row.label }` },
		} );
		drilled.onClick?.( {} as never );

		expect( drilled.ariaLabel ).toBe( 'Open Parent' );
		expect( onSelect ).toHaveBeenCalledWith( parent );

		// Without a drill-down the row keeps its link.
		render( buildLeaderboardChartData( [ parent ] )[ 0 ].label );
		expect( screen.getByRole( 'link', { name: /Parent/ } ) ).toHaveAttribute(
			'href',
			'https://example.com/'
		);
	} );
} );

describe( 'resolveDrillDownTrail', () => {
	const TREE: LeaderboardRowInput[] = [
		{
			id: 'google',
			label: 'Google',
			value: 10,
			children: [
				{
					id: 'images',
					label: 'Images',
					value: 4,
					children: [ { id: 'x', label: 'X', value: 1 } ],
				},
				{ id: 'search', label: 'Search', value: 6 },
			],
		},
		{ id: 'direct', label: 'Direct', value: 5 },
	];

	it( 'walks the path through the children', () => {
		expect( resolveDrillDownTrail( TREE, [ 'google', 'images' ] ).map( row => row.id ) ).toEqual( [
			'google',
			'images',
		] );
	} );

	it( 'stops where the path no longer matches a row with children', () => {
		expect( resolveDrillDownTrail( TREE, [ 'google', 'search' ] ).map( row => row.id ) ).toEqual( [
			'google',
		] );
		expect( resolveDrillDownTrail( TREE, [ 'direct' ] ) ).toEqual( [] );
		expect( resolveDrillDownTrail( TREE, [ 'gone' ] ) ).toEqual( [] );
	} );

	it( 'is empty without a path', () => {
		expect( resolveDrillDownTrail( TREE, null ) ).toEqual( [] );
	} );
} );
