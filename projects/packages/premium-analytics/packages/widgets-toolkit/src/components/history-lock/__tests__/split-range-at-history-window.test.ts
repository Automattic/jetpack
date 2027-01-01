/**
 * Internal dependencies
 */
import { splitRangeAtHistoryWindow } from '../history-lock';

const spans = ( points: Array< { date: Date; endDate?: Date } > ) =>
	points.map( point =>
		[ point.date, point.endDate ].map( day => day?.toISOString().slice( 0, 10 ) ).join( '/' )
	);

describe( 'splitRangeAtHistoryWindow', () => {
	afterEach( () => {
		delete ( window as { JetpackScriptData?: unknown } ).JetpackScriptData;
	} );

	it.each( [
		[ 'day', [ '2026-06-29/2026-06-29', '2026-06-30/2026-06-30' ] ],
		// The window opens midweek, so its week is the first it covers and no gap stands for it.
		[ 'week', [ '2026-06-10/2026-06-14', '2026-06-15/2026-06-21', '2026-06-22/2026-06-28' ] ],
	] as const )( 'leaves a gap for each %s wholly before the window', ( period, gaps ) => {
		window.JetpackScriptData = {
			premium_analytics: { plan_gates: { history_window: { earliest_date: '2026-07-01' } } },
		} as unknown as typeof window.JetpackScriptData;
		const from = period === 'day' ? '2026-06-29' : '2026-06-10';

		const split = splitRangeAtHistoryWindow( { from, to: '2026-07-10' }, period );

		expect( spans( split.gaps ) ).toEqual( gaps );
		expect( split.gaps.every( gap => gap.value === null ) ).toBe( true );
		expect( split.covered ).toEqual( { from: '2026-07-01', to: '2026-07-10' } );
		expect( split.historyStart ).toBeDefined();
	} );

	it( 'keeps a range inside the window whole', () => {
		window.JetpackScriptData = {
			premium_analytics: { plan_gates: { history_window: { earliest_date: '2026-07-01' } } },
		} as unknown as typeof window.JetpackScriptData;

		expect( splitRangeAtHistoryWindow( { from: '2026-07-02', to: '2026-07-10' }, 'day' ) ).toEqual(
			{ gaps: [], covered: { from: '2026-07-02', to: '2026-07-10' } }
		);
	} );
} );
