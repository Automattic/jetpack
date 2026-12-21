/**
 * External dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { renderHook } from '@testing-library/react';
/**
 * Internal dependencies
 */
import refusals from '../../../../tests/fixtures/report-refusals.json';
import { useRefusableReport } from '../use-refusable-report';
import { useReportConversionRate } from '../use-report-conversion-rate';
import { useReportVisitors } from '../use-report-visitors';

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( { useReport: jest.fn() } ) );
jest.mock( '../../queries/report-visitors-query', () => ( { reportVisitorsQuery: jest.fn() } ) );
jest.mock( '../../queries/report-conversion-rate-query', () => ( {
	reportConversionRateQuery: jest.fn(),
} ) );

const PERIOD = { from: '2026-06-01', to: '2026-06-07', interval: 'day' };

const refusal = ( data: Record< string, unknown > = {} ) => ( {
	isError: true,
	error: {
		code: 'jetpack_stats_requires_plan',
		data: { status: 403, feature: 'history', ...data },
	},
} );

describe( 'useRefusableReport', () => {
	it.each( [
		[
			'from the first day the plan covers',
			{ earliest_date: '2026-11-11' },
			'Your plan includes this data from November 11, 2026. Upgrade to access your full history.',
		],
		[
			'with no day when the refusal names none',
			{},
			"Your plan doesn't include this data. Upgrade to access it.",
		],
	] )( 'words a refusal %s', ( _case, data, description ) => {
		const { result } = renderHook( () => useRefusableReport( refusal( data ) ) );

		expect( result.current.message ).toEqual( {
			icon: 'jpa/lock',
			badge: 'Upgrade',
			description,
			action: { label: 'Upgrade', onClick: expect.any( Function ) },
		} );
	} );

	it.each( [
		[
			'no_connection',
			{
				icon: 'jpa/lock',
				badge: 'Connect',
				description: 'Connect Jetpack to WordPress.com to see this data.',
			},
		],
		[
			'needs_connection',
			{
				icon: 'jpa/lock',
				badge: 'Connect',
				description: 'Connect Jetpack to WordPress.com to see this data.',
			},
		],
		[ 'unsupported_provider', { description: 'This data isn’t available for your store.' } ],
	] as const )( 'words a %s refusal', ( code, message ) => {
		const refused = { isError: true, error: refusals[ code ] };

		const { result } = renderHook( () => useRefusableReport( refused ) );

		expect( result.current.message ).toEqual( message );
	} );

	it( 'leaves any other error without a message', () => {
		const forbidden = { isError: true, error: { code: 'rest_forbidden', data: { status: 403 } } };

		const { result } = renderHook( () => useRefusableReport( forbidden ) );

		expect( result.current.message ).toBeUndefined();
	} );

	it( 'keeps one message while the refusal stands', () => {
		const refused = refusal();
		const { result, rerender } = renderHook( () => useRefusableReport( { ...refused } ) );
		const { message } = result.current;

		rerender();

		expect( result.current.message ).toBe( message );
	} );
} );

it.each( [
	[ 'useReportVisitors', useReportVisitors ],
	[ 'useReportConversionRate', useReportConversionRate ],
] )( '%s carries the message of a refusal', ( _name, useLimitedReport ) => {
	( useReport as jest.Mock ).mockReturnValue( refusal() );

	const { result } = renderHook( () => useLimitedReport( PERIOD ) );

	expect( result.current.message ).toEqual( expect.objectContaining( { icon: 'jpa/lock' } ) );
} );
