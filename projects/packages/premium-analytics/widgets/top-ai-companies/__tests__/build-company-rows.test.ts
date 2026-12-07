/**
 * Internal dependencies
 */
import { buildCompanyRows, buildMoreRow, buildOtherCompaniesRow } from '../build-company-rows';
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
	it( 'lists every company, each opening onto its bots', () => {
		const rows = buildCompanyRows( [
			company( 'OpenAI', 40, { blocked: 6 } ),
			company( 'Anthropic', 25 ),
		] );

		expect( rows.map( row => [ row.label, row.value, row.figures?.blocked?.value ] ) ).toEqual( [
			[ 'OpenAI', 40, 6 ],
			[ 'Anthropic', 25, 0 ],
		] );
		expect( rows[ 0 ].childrenLabel ).toBe( 'Bots' );
		expect( rows[ 0 ].children ).toEqual( [
			{ id: 'openai/OpenAIBot', label: 'OpenAIBot', value: 40, figures: { blocked: { value: 6 } } },
		] );
	} );

	it( 'moves the ownerless bots last and pins them there', () => {
		const rows = buildCompanyRows( [
			company( 'OpenAI', 40 ),
			company( 'Unknown', 30 ),
			company( 'Anthropic', 25 ),
		] );

		expect( rows.map( row => [ row.label, row.pinned ] ) ).toEqual( [
			[ 'OpenAI', undefined ],
			[ 'Anthropic', undefined ],
			[ 'Unattributed', 'end' ],
		] );
	} );
} );

describe( 'buildOtherCompaniesRow', () => {
	it( 'sums the companies it folds and opens onto them, headed Companies', () => {
		const row = buildOtherCompaniesRow(
			buildCompanyRows( [
				company( 'Meta', 8, { blocked: 3 } ),
				company( 'Amazon', 2, { blocked: 5 } ),
			] )
		);

		expect( [ row.label, row.value, row.figures?.blocked?.value ] ).toEqual( [
			'Other companies',
			10,
			8,
		] );
		expect( row.childrenLabel ).toBe( 'Companies' );
		expect( row.children?.map( child => child.label ) ).toEqual( [ 'Meta', 'Amazon' ] );
	} );

	it( 'unpins the ownerless bots it folds, so they do not hold the end of the opened list', () => {
		const row = buildOtherCompaniesRow(
			buildCompanyRows( [ company( 'Meta', 8 ), company( 'Unknown', 4 ) ] )
		);

		expect( row.value ).toBe( 12 );
		expect( row.children?.map( child => [ child.label, child.pinned ] ) ).toEqual( [
			[ 'Meta', undefined ],
			[ 'Unattributed', undefined ],
		] );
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
		const row = buildOtherCompaniesRow(
			buildCompanyRows( [
				company( 'Meta', 8, { previousValue: metaPrevious, previousBlocked: metaPreviousBlocked } ),
				company( 'Amazon', 2 ),
			] )
		);

		expect( row.previousValue ).toBe( otherPrevious );
		expect( row.figures?.blocked?.previousValue ).toBe( otherPreviousBlocked );
		expect( row.childrenHaveComparison ).toBe( otherPrevious !== undefined );
	} );
} );

describe( 'buildMoreRow', () => {
	const hidden = buildCompanyRows( [
		company( 'Meta', 8, { blocked: 3 } ),
		company( 'Amazon', 2, { blocked: 5 } ),
	] );

	it( 'sums the rows it stands for, and opens nothing but the report', () => {
		const row = buildMoreRow( hidden, buildOtherCompaniesRow( hidden ), '/reports/ai-companies' );

		expect( [ row.value, row.figures?.blocked?.value ] ).toEqual( [ 10, 8 ] );
		expect( row.children ).toBeUndefined();
		expect( row.action ).toEqual( { kind: 'link', href: '/reports/ai-companies' } );
	} );

	it.each( [
		[ 'companies under Other companies', 'other-companies', '2 more companies' ],
		[ 'bots under a company', 'openai', '2 more bots' ],
	] )( 'counts %s', ( _, parentId, label ) => {
		expect( buildMoreRow( hidden, { id: parentId, label: '', value: 0 } ).label ).toBe( label );
	} );
} );
