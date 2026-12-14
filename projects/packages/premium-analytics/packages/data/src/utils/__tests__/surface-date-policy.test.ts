/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
/**
 * Internal dependencies
 */
import { datePolicyFromDataPolicy } from '../report-data-policy';
import { getSectionDatePolicy, getSurfaceDatePolicy } from '../surface-date-policy';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);

const UP_TO_WEEKS = { intervals: [ 'hour', 'day', 'week' ] } as const;
const DAYS_ONLY = { intervals: [ 'hour', 'day' ] } as const;
const COPY = {
	description: 'See more.',
	link_url: 'https://example.com/support',
	action: { label: 'More', url: 'https://example.com/more' },
};
const SCOPE_COPY = {
	description: 'See more.',
	linkUrl: 'https://example.com/support',
	action: { label: 'More', url: 'https://example.com/more' },
};

const page = ( declaration = {} ) => ( {
	dashboard_section: 'traffic',
	data_policy: null,
	policy_message: null,
	...declaration,
} );

const mockScriptData = ( { limited, declared }: { limited?: string[]; declared?: object } ) =>
	( getScriptData as jest.Mock ).mockReturnValue( {
		premium_analytics: {
			plan_date_limited_sections: limited,
			section_data_policies: declared,
			plan_gates: {
				locked_features: {
					'recent-7-days': { description: '', support_url: '', upgrade_url: '' },
				},
				locked_widget_types: {},
			},
		},
	} );

describe( 'getSectionDatePolicy', () => {
	it.each( [
		[ 'traffic', [ 'traffic' ], 'recent-7-days' ],
		[ 'insights', [ 'traffic' ], undefined ],
		[ undefined, [ 'traffic' ], undefined ],
		[ 'store', [ 'traffic', 'store' ], 'recent-7-days' ],
		[ 'traffic', undefined, undefined ],
	] )( 'gives %p, when the server limits %p, the plan limit %p', ( section, limited, feature ) => {
		mockScriptData( { limited } );

		expect( getSectionDatePolicy( section ).feature ).toBe( feature );
	} );

	it( 'gives a section the policy it declares, before the plan limit', () => {
		mockScriptData( {
			limited: [ 'traffic' ],
			declared: { traffic: { data_policy: DAYS_ONLY, policy_message: null } },
		} );

		expect( getSectionDatePolicy( 'traffic' ) ).toEqual(
			datePolicyFromDataPolicy( DAYS_ONLY, 'UTC' )
		);
	} );
} );

describe( 'getSurfaceDatePolicy', () => {
	it.each( [
		[
			'a section, the policy it declares',
			{ section: 'traffic' },
			UP_TO_WEEKS,
			{ period: SCOPE_COPY },
		],
		[
			'a page that declares none, its section’s',
			{ page: page() },
			UP_TO_WEEKS,
			{ period: SCOPE_COPY },
		],
		[
			'a page, the policy it declares',
			{ page: page( { data_policy: DAYS_ONLY, policy_message: { intervals: COPY } } ) },
			DAYS_ONLY,
			{ intervals: SCOPE_COPY },
		],
		[
			'a page that declares a policy alone, no copy',
			{ page: page( { data_policy: DAYS_ONLY } ) },
			DAYS_ONLY,
			{},
		],
	] )( 'gives %s', ( _, surface, policy, upsell ) => {
		mockScriptData( {
			limited: [ 'traffic' ],
			declared: { traffic: { data_policy: UP_TO_WEEKS, policy_message: { period: COPY } } },
		} );

		expect( getSurfaceDatePolicy( surface ) ).toEqual( {
			datePolicy: datePolicyFromDataPolicy( policy, 'UTC' ),
			upsell,
		} );
	} );

	it( 'leaves a page that declares none, under a section that declares none, to the plan limit', () => {
		mockScriptData( { limited: [ 'traffic' ] } );

		const { datePolicy, upsell } = getSurfaceDatePolicy( { page: page() } );

		expect( datePolicy.feature ).toBe( 'recent-7-days' );
		expect( upsell ).toBeUndefined();
	} );
} );
