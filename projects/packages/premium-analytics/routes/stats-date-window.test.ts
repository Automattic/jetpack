/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import { dispatch } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import {
	DASHBOARD_PREFERENCES_SCOPE,
	datePolicyFromDataPolicy,
	getStatsDatePolicy,
	setSectionOrder,
} from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import { planGatesScriptData } from '../tests/js/plan-gates-test-utils';
import { dashboardSectionOf, limitStatsDateSearch } from './stats-date-window';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../tests/js/script-data-test-utils' ).mockJetpackScriptData
);

const setLocks = ( locked: string[], sections = [ 'traffic', 'store' ] ) =>
	( getScriptData as jest.Mock ).mockReturnValue( planGatesScriptData( locked, sections ) );

beforeEach( () => {
	jest.useFakeTimers().setSystemTime( new Date( '2026-10-15T12:00:00Z' ) );
	setLocks( [ 'recent-7-days' ] );
} );

afterEach( () => {
	jest.useRealTimers();
	dispatch( preferencesStore ).set( DASHBOARD_PREFERENCES_SCOPE, 'datePreset', undefined );
	setSectionOrder( DASHBOARD_PREFERENCES_SCOPE );
} );

describe( 'limitStatsDateSearch', () => {
	it( 'opens a window the reader did not ask for on their default preset', () => {
		dispatch( preferencesStore ).set( DASHBOARD_PREFERENCES_SCOPE, 'datePreset', 'yesterday' );
		const seeded = {
			preset: 'all-time',
			from: '2005-01-01',
			to: '2026-10-15',
			interval: 'month',
		};

		const limited = limitStatsDateSearch( seeded, getStatsDatePolicy() );

		expect( limited ).toMatchObject( { preset: 'yesterday' } );
	} );

	// The step belongs to the window the arrows reached, not to the one the plan put in its place.
	it( 'forgets the step of a window it moves', () => {
		const stepped = {
			preset: 'custom',
			from: '2005-01-01',
			to: '2005-01-30',
			step: 'P30D',
			interval: 'day',
		};

		const limited = limitStatsDateSearch( stepped, getStatsDatePolicy() );

		expect( limited ).toBeDefined();
		expect( limited ).not.toHaveProperty( 'step' );
	} );

	it( 'moves a window a data policy leaves outside its period', () => {
		const requested = {
			preset: 'last-90-days',
			from: '2026-07-18',
			to: '2026-10-15',
			interval: 'day',
		};
		const policy = datePolicyFromDataPolicy( { period: [ { last: { days: 30 } } ] }, 'UTC' );

		expect( limitStatsDateSearch( requested, policy, { requested } ) ).toMatchObject( {
			preset: 'last-30-days',
			from: '2026-09-16T00:00:00.000+00:00',
		} );
	} );

	it( 'drops the comparison a data policy withholds and keeps the window', () => {
		const requested = {
			preset: 'last-90-days',
			from: '2026-07-18',
			to: '2026-10-15',
			interval: 'day',
			comp: '1',
			compare_from: '2026-04-19',
			compare_to: '2026-07-17',
		};
		const limited = limitStatsDateSearch(
			requested,
			datePolicyFromDataPolicy( { comparison: false }, 'UTC' )
		);

		expect( limited ).toMatchObject( { preset: 'last-90-days', from: '2026-07-18' } );
		expect( limited ).not.toHaveProperty( 'comp' );
	} );
} );

describe( 'dashboardSectionOf', () => {
	it.each( [
		[ 'traffic', [ 'traffic', 'store' ], 'traffic' ],
		[ 'store', [ 'traffic', 'store' ], 'store' ],
		[ undefined, [ 'traffic', 'store' ], 'traffic' ],
		[ undefined, [ 'store' ], 'store' ],
		[ 'unknown-tab', [ 'traffic' ], 'traffic' ],
	] )( 'resolves %p among %p to %p', ( section, sections, expected ) => {
		setLocks( [ 'recent-7-days' ], sections );

		expect( dashboardSectionOf( section ) ).toBe( expected );
	} );

	it.each( [
		[ 'the first tab of the order the reader arranged', [ 'store' ], undefined, 'store' ],
		[ 'past a tab the server does not list', [ 'ads', 'store' ], undefined, 'store' ],
		[ 'the tab the URL names all the same', [ 'store' ], 'traffic', 'traffic' ],
	] )( 'opens on %s', ( _case, order, section, expected ) => {
		setSectionOrder( DASHBOARD_PREFERENCES_SCOPE, order );

		expect( dashboardSectionOf( section ) ).toBe( expected );
	} );
} );
