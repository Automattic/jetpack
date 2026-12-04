/**
 * Internal dependencies
 */
import { buildCompanyRows, buildOtherCompaniesRow } from '../build-company-rows';
import type { StatsAiCompany } from '@jetpack-premium-analytics/data';

function company( name: string, requests: number, blocked = 0 ): StatsAiCompany {
	return {
		key: name.toLowerCase(),
		name,
		requests,
		blocked,
		bots: [ { name: `${ name }Bot`, type: 'ai_training', requests, blocked } ],
	};
}

describe( 'buildCompanyRows', () => {
	it( 'lists every company, each opening onto its bots', () => {
		const rows = buildCompanyRows( [ company( 'OpenAI', 40, 6 ), company( 'Anthropic', 25 ) ] );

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
		const hidden = buildCompanyRows( [ company( 'Meta', 8, 3 ), company( 'Amazon', 2, 5 ) ] );
		const row = buildOtherCompaniesRow( hidden );

		expect( [ row.label, row.value, row.figures?.blocked?.value ] ).toEqual( [
			'Other companies',
			10,
			8,
		] );
		expect( row.childrenLabel ).toBe( 'Companies' );
		expect( row.children ).toBe( hidden );
	} );
} );
