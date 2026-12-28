/**
 * Internal dependencies
 */
import { AI_BOT_UNKNOWN } from '@jetpack-premium-analytics/data';
import { buildBotGroupRows } from '../build-bot-groups';

describe( 'buildBotGroupRows', () => {
	it( 'labels the template group keys, and names a group added later from its key', () => {
		const keys = [
			'ai_training',
			'ai_search',
			'ai_assistants_agents',
			'search_engines',
			'other_known',
			'unidentified',
			'ad_crawlers',
		];

		const rows = buildBotGroupRows(
			keys.map( key => ( { key, requests: 1, bots: [], botsHaveComparison: false } ) )
		);

		expect( rows.map( row => row.label ) ).toEqual( [
			'AI',
			'AI training',
			'AI search',
			'AI assistants & agents',
			'Other',
			'Search engines',
			'Identified bots',
			'Unidentified bots',
			'Ad crawlers',
		] );
	} );

	it( 'heads the AI groups and the rest with their totals, each section by requests', () => {
		const group = ( key: string, requests: number, previousValue?: number ) => ( {
			key,
			requests,
			previousValue,
			bots: [],
			botsHaveComparison: false,
		} );

		const rows = buildBotGroupRows( [
			group( 'ai_training', 15, 700 ),
			group( 'ai_search', 1100, 1000 ),
			group( 'search_engines', 900, 900 ),
			group( 'other_known', 2200 ),
		] );

		expect(
			rows.map( ( { id, value, previousValue, heading } ) => ( {
				id,
				value,
				previousValue,
				heading,
			} ) )
		).toEqual( [
			{ id: 'section/ai', value: 1115, previousValue: 1700, heading: true },
			{ id: 'ai_search', value: 1100, previousValue: 1000, heading: undefined },
			{ id: 'ai_training', value: 15, previousValue: 700, heading: undefined },
			{ id: 'section/other', value: 3100, previousValue: 900, heading: true },
			{ id: 'other_known', value: 2200, previousValue: undefined, heading: undefined },
			{ id: 'search_engines', value: 900, previousValue: 900, heading: undefined },
		] );
	} );

	it( 'leaves out a section with no groups, and its change when nothing compares', () => {
		const rows = buildBotGroupRows( [
			{ key: 'search_engines', requests: 9, bots: [], botsHaveComparison: false },
		] );

		expect( rows.map( ( { id, previousValue } ) => ( { id, previousValue } ) ) ).toEqual( [
			{ id: 'section/other', previousValue: undefined },
			{ id: 'search_engines', previousValue: undefined },
		] );
	} );

	it( 'shows a bot the edge could not name as Unnamed bots, not as Unknown', () => {
		const [ , row ] = buildBotGroupRows( [
			{
				key: 'unidentified',
				requests: 5,
				bots: [ { name: AI_BOT_UNKNOWN, requests: 5 } ],
				botsHaveComparison: false,
			},
		] );

		expect( row.children?.map( child => child.label ) ).toEqual( [ 'Unnamed bots' ] );
	} );
} );
