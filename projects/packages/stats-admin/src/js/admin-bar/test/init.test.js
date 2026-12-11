const PAGE = `
	<a href="#"><span id="jetpack-stats-admin-bar-chart"></span><span class="jp-stats-admin-bar-label">Stats</span></a>
	<div id="jetpack-stats-admin-bar-panel">
		<span class="jp-stats-admin-bar-panel__bars"></span>
		<dl class="jp-stats-admin-bar-panel__metrics">
			<dd data-metric="views">–</dd>
			<dd data-metric="visitors">–</dd>
		</dl>
		<p class="jp-stats-admin-bar-panel__error" hidden>Stats are unavailable right now.</p>
	</div>`;

/**
 * Load the admin bar script against a fresh page and config, and let its promise settle.
 *
 * @param {object} config - The `window.jetpackStatsAdminBar` config.
 */
async function loadAdminBar( config ) {
	document.body.innerHTML = PAGE;
	window.jetpackStatsAdminBar = config;
	jest.isolateModules( () => require( '../index' ) );
	await new Promise( resolve => setTimeout( resolve, 0 ) );
}

describe( 'admin bar init', () => {
	beforeEach( () => {
		// eslint-disable-next-line jest/prefer-spy-on -- jsdom has no fetch to spy on.
		global.fetch = jest.fn();
	} );

	afterEach( () => {
		delete global.fetch;
		delete window.jetpackStatsAdminBar;
		window.localStorage.clear();
	} );

	it( 'draws the visits a host supplied without fetching them', async () => {
		await loadAdminBar( {
			days: 7,
			visits: { views: [ 1, 2, 3, 4, 5, 6, 7 ], visitors: [ 1, 1, 2, 2, 3, 3, 4 ] },
		} );

		expect( global.fetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '[data-metric="views"]' ) ).toHaveTextContent( '28' );
		expect( document.querySelector( '.jp-stats-admin-bar-panel__error' ) ).not.toBeVisible();
	} );

	const saveChartType = type => () =>
		window.localStorage.setItem( 'jetpack_stats_chart_type_123', type );
	const blockStorage = () =>
		jest.spyOn( window, 'localStorage', 'get' ).mockImplementation( () => {
			throw new Error( 'SecurityError' );
		} );

	// Each shape's elements, and how many a chart of seven days draws.
	const drawn = {
		line: {
			toolbar: [ '#jetpack-stats-admin-bar-chart svg path', 2 ],
			panel: [ '.jp-stats-admin-bar-panel__bars.is-line svg path', 2 ],
		},
		bar: {
			toolbar: [ '#jetpack-stats-admin-bar-chart.is-bars .jp-stats-admin-bar-chart__bar', 7 ],
			panel: [ '.jp-stats-admin-bar-panel__bars .jp-stats-admin-bar-panel__bar', 7 ],
		},
	};

	it.each( [
		[ 'a saved line chart type', saveChartType( 'line' ), 'line' ],
		[ 'no saved chart type', () => {}, 'bar' ],
		[ 'storage blocked', blockStorage, 'bar' ],
	] )( 'draws both charts as Stats does with %s', async ( _, setUp, shape ) => {
		const storageSpy = setUp();
		await loadAdminBar( {
			days: 7,
			blogId: 123,
			visits: { views: [ 1, 2, 3, 4, 5, 6, 7 ], visitors: [ 1, 1, 2, 2, 3, 3, 4 ] },
		} );
		storageSpy?.mockRestore();

		for ( const [ selector, count ] of Object.values( drawn[ shape ] ) ) {
			expect( document.querySelectorAll( selector ) ).toHaveLength( count );
		}
	} );

	it.each( [
		[
			'Stats switches to bars in this window',
			() => {
				saveChartType( 'bar' )();
				window.dispatchEvent( new CustomEvent( 'jetpack-stats-chart-type-change' ) );
			},
		],
		[
			'Stats switches to bars in another tab',
			() => {
				saveChartType( 'bar' )();
				window.dispatchEvent(
					new StorageEvent( 'storage', { key: 'jetpack_stats_chart_type_123' } )
				);
			},
		],
		[
			'another tab clears storage',
			() => {
				window.localStorage.clear();
				window.dispatchEvent( new StorageEvent( 'storage', { key: null } ) );
			},
		],
	] )( 'redraws both charts as bars when %s', async ( _, announce ) => {
		saveChartType( 'line' )();
		await loadAdminBar( {
			days: 7,
			blogId: 123,
			visits: { views: [ 1, 2, 3, 4, 5, 6, 7 ], visitors: [ 1, 1, 2, 2, 3, 3, 4 ] },
		} );

		announce();

		for ( const [ selector, count ] of Object.values( drawn.bar ) ) {
			expect( document.querySelectorAll( selector ) ).toHaveLength( count );
		}
		expect( document.querySelectorAll( drawn.line.toolbar[ 0 ] ) ).toHaveLength( 0 );
	} );

	it( 'shows the error when there are neither visits nor an endpoint', async () => {
		await loadAdminBar( { days: 7 } );

		expect( global.fetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '.jp-stats-admin-bar-panel__error' ) ).toBeVisible();
		expect( console ).toHaveWarned();
	} );
} );
