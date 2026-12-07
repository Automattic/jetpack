/**
 * Internal dependencies
 */
import { buildCompanyRows } from '../build-company-rows';
import type { StatsAiCompanyComparison } from '@jetpack-premium-analytics/data';

function company(
	name: string,
	requests: number,
	{
		blocked = 0,
		previousValue,
		previousBlocked,
	}: { blocked?: number; previousValue?: number; previousBlocked?: number } = {}
): StatsAiCompanyComparison {
	return {
		key: name.toLowerCase(),
		name,
		requests,
		blocked,
		previousValue,
		previousBlocked,
		bots: [ { name: `${ name }Bot`, type: 'ai_training', requests, blocked } ],
		botsHaveComparison: false,
	};
}

describe( 'buildCompanyRows', () => {
	it( 'lists every company, each opening onto its bots, when they fit', () => {
		const rows = buildCompanyRows(
			[ company( 'OpenAI', 40, { blocked: 6 } ), company( 'Anthropic', 25 ) ],
			4,
			{}
		);

		expect( rows.map( row => [ row.label, row.value ] ) ).toEqual( [
			[ 'OpenAI', 40 ],
			[ 'Anthropic', 25 ],
		] );
		expect( rows[ 0 ].children ).toEqual( [
			{ id: 'openai/OpenAIBot', label: 'OpenAIBot', value: 40, figures: { blocked: { value: 6 } } },
		] );
	} );

	it( 'folds the companies past the limit into one row and keeps the ownerless bots last', () => {
		const rows = buildCompanyRows(
			[
				company( 'OpenAI', 40, { blocked: 6 } ),
				company( 'Anthropic', 25 ),
				company( 'Unknown', 9, { blocked: 1 } ),
				company( 'Meta', 8, { blocked: 3 } ),
				company( 'Amazon', 2, { blocked: 5 } ),
			],
			4,
			{}
		);

		expect( rows.map( row => [ row.label, row.value, row.figures?.blocked?.value ] ) ).toEqual( [
			[ 'OpenAI', 40, 6 ],
			[ 'Anthropic', 25, 0 ],
			[ 'Other companies', 10, 8 ],
			[ 'Unattributed', 9, 1 ],
		] );
		expect( rows[ 2 ].children?.map( row => row.label ) ).toEqual( [ 'Meta', 'Amazon' ] );
	} );

	it.each( [
		[ 'counts a folded company missing from the comparison period as none', 6, 3, 6, 3 ],
		[
			'leaves the change out when no folded company is in the comparison period',
			undefined,
			undefined,
			undefined,
			undefined,
		],
	] )( '%s', ( _, metaPrevious, metaPreviousBlocked, otherPrevious, otherPreviousBlocked ) => {
		const rows = buildCompanyRows(
			[
				company( 'OpenAI', 40, { previousValue: 20 } ),
				company( 'Anthropic', 25, { previousValue: 25 } ),
				company( 'Meta', 8, {
					previousValue: metaPrevious,
					previousBlocked: metaPreviousBlocked,
				} ),
				company( 'Amazon', 2 ),
			],
			3,
			{}
		);

		expect( rows[ 2 ].id ).toBe( 'other-companies' );
		expect( rows[ 2 ].previousValue ).toBe( otherPrevious );
		expect( rows[ 2 ].figures?.blocked?.previousValue ).toBe( otherPreviousBlocked );
	} );

	it( 'heads the bots of a company Bots, and the companies of the folded row Companies', () => {
		const rows = buildCompanyRows(
			Array.from( { length: 12 }, ( _, index ) =>
				company( `Company ${ index }`, 120 - index, { blocked: index } )
			),
			10,
			{}
		);

		expect( rows[ 0 ].childrenLabel ).toBe( 'Bots' );
		expect( rows[ 0 ].figures ).toEqual( { blocked: { value: 0 } } );
		expect( rows[ 1 ].figures ).toEqual( { blocked: { value: 1 } } );
		expect( rows[ 9 ].id ).toBe( 'other-companies' );
		expect( rows[ 9 ].figures ).toEqual( { blocked: { value: 9 + 10 + 11 } } );
		expect( rows[ 9 ].childrenLabel ).toBe( 'Companies' );
		expect( rows[ 9 ].children?.[ 0 ].childrenLabel ).toBe( 'Bots' );
	} );
} );
