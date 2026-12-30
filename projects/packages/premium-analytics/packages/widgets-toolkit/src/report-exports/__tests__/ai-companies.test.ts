/**
 * Internal dependencies
 */
import { aiCompaniesCsvExporter, flattenAiCompanyRows } from '../ai-companies';

describe( 'aiCompaniesCsvExporter', () => {
	it( 'lists each company before its bots, with the bots nobody owns last', () => {
		const rows = flattenAiCompanyRows( [
			{
				key: 'unknown',
				name: 'Unknown',
				requests: 90,
				blocked: 4,
				bots: [ { name: 'Unknown', type: '', requests: 90, blocked: 4 } ],
			},
			{
				key: 'openai',
				name: 'OpenAI',
				requests: 40,
				blocked: 2,
				bots: [ { name: 'GPTBot', type: 'ai_training', requests: 40, blocked: 2 } ],
			},
		] );
		const columns = aiCompaniesCsvExporter.getColumns();

		expect( [
			columns.map( column => column.label ),
			...aiCompaniesCsvExporter
				.toCsvRows( rows )
				.map( row => columns.map( column => column.getValue( row ) ) ),
		] ).toEqual( [
			[ 'Company', 'Bot', 'Crawl requests', 'Blocked' ],
			[ 'OpenAI', '', 40, 2 ],
			[ 'OpenAI', 'GPTBot', 40, 2 ],
			[ 'Unattributed', '', 90, 4 ],
			[ 'Unattributed', 'Unnamed bots', 90, 4 ],
		] );
	} );
} );
