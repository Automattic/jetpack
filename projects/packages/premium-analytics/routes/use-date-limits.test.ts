/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import { act, renderHook } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { planGatesScriptData } from '../tests/js/plan-gates-test-utils';
import { useDateLimits } from './use-date-limits';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
const mockTrackEvent = jest.fn();
jest.mock( '@jetpack-premium-analytics/widgets-toolkit', () => ( {
	useTrackEvent: () => mockTrackEvent,
} ) );

const LOCKED = {
	description: 'See more than the last 7 days of your stats.',
	support_url: '',
	upgrade_url: 'https://wordpress.com/checkout/example.com/personal',
};

beforeEach( () => {
	( getScriptData as jest.Mock ).mockReturnValue(
		planGatesScriptData( { 'recent-7-days': LOCKED } )
	);
} );

afterEach( () => {
	jest.useRealTimers();
	mockTrackEvent.mockClear();
} );

it( 'hands a limited surface its locks and the server upsell', () => {
	const { result } = renderHook( () => useDateLimits( { section: 'traffic' } ) );

	expect( result.current.offersComparison ).toBe( false );
	expect( result.current.dateLimits ).toMatchObject( {
		lockedPresetIds: expect.arrayContaining( [ 'last-30-days' ] ),
		upsell: {
			description: LOCKED.description,
			linkUrl: '',
			action: { label: 'Upgrade', url: LOCKED.upgrade_url },
		},
	} );
} );

it.each( [
	[ 'upsell', 'recent-7-days' ],
	[ 'intervalUpsell', 'intervals' ],
] as const )( 'tracks the %s upgrade click under %s', ( upsell, feature ) => {
	( getScriptData as jest.Mock ).mockReturnValue(
		planGatesScriptData( { 'recent-7-days': LOCKED, intervals: LOCKED } )
	);
	const { result } = renderHook( () => useDateLimits( { section: 'traffic' } ) );

	result.current.dateLimits?.[ upsell ]?.action?.onClick?.();

	expect( mockTrackEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_plan_upgrade_click', {
		feature,
		source: 'locked_date_control',
	} );
} );

it( 'offers no action where the plan gives nowhere to upgrade', () => {
	( getScriptData as jest.Mock ).mockReturnValue(
		planGatesScriptData( { 'recent-7-days': { ...LOCKED, upgrade_url: '' } } )
	);
	const { result } = renderHook( () => useDateLimits( { section: 'traffic' } ) );

	expect( result.current.dateLimits?.upsell ).toEqual( {
		description: LOCKED.description,
		linkUrl: '',
	} );
} );

it( 'hands an unlimited surface nothing', () => {
	const { result } = renderHook( () => useDateLimits( { section: 'insights' } ) );

	expect( result.current ).toEqual( { offersComparison: true } );
} );

it.each( [
	[ 'section', { section: 'traffic' } ],
	[
		'page under that section',
		{ page: { dashboard_section: 'traffic', data_policy: null, policy_message: null } },
	],
] )( 'hands a %s the limits and the copy the section declares, not the plan’s', ( _, surface ) => {
	( getScriptData as jest.Mock ).mockReturnValue( {
		premium_analytics: {
			...planGatesScriptData( { 'recent-7-days': LOCKED } ).premium_analytics,
			section_data_policies: {
				traffic: {
					data_policy: { intervals: [ 'hour', 'day' ] },
					policy_message: {
						intervals: {
							description: 'This report groups by day.',
							link_url: '',
							action: { label: 'More', url: 'https://example.com/more' },
						},
					},
				},
			},
		},
	} );
	const { result } = renderHook( () => useDateLimits( surface ) );

	expect( result.current ).toMatchObject( {
		offersComparison: true,
		dateLimits: {
			lockedPresetIds: [],
			lockedIntervals: [ 'week', 'month', 'quarter', 'year' ],
			intervalUpsell: {
				description: 'This report groups by day.',
				linkUrl: '',
				action: { label: 'More', url: 'https://example.com/more' },
			},
		},
	} );
	expect( result.current.dateLimits?.upsell ).toBeUndefined();
} );

it( 'moves the limits forward when the site’s day turns over', () => {
	jest.useFakeTimers().setSystemTime( new Date( '2026-10-15T23:59:00Z' ) );
	const { result } = renderHook( () => useDateLimits( { section: 'traffic' } ) );
	const before = result.current.dateLimits?.earliestDate?.getTime() ?? 0;

	act( () => {
		jest.advanceTimersByTime( 2 * 60 * 1000 );
	} );

	expect( result.current.dateLimits?.earliestDate?.getTime() ).toBe( before + 24 * 60 * 60 * 1000 );
} );
