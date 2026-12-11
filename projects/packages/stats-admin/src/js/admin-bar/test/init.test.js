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

	it.each( [
		[ 'a saved line chart type', saveChartType( 'line' ), 'svg path', 'svg path' ],
		[
			'a saved bar chart type',
			saveChartType( 'bar' ),
			'.jp-stats-admin-bar-chart__bar',
			'.jp-stats-admin-bar-panel__bar',
		],
		[
			'no saved chart type',
			() => {},
			'.jp-stats-admin-bar-chart__bar',
			'.jp-stats-admin-bar-panel__bar',
		],
		[
			'storage blocked',
			blockStorage,
			'.jp-stats-admin-bar-chart__bar',
			'.jp-stats-admin-bar-panel__bar',
		],
	] )( 'draws both charts as Stats does with %s', async ( _, setUp, selector, panelSelector ) => {
		const storageSpy = setUp();
		await loadAdminBar( {
			days: 7,
			blogId: 123,
			visits: { views: [ 1, 2, 3, 4, 5, 6, 7 ], visitors: [ 1, 1, 2, 2, 3, 3, 4 ] },
		} );
		storageSpy?.mockRestore();

		expect(
			document.querySelector( `#jetpack-stats-admin-bar-chart ${ selector }` )
		).toBeInTheDocument();
		expect(
			document.querySelector( `.jp-stats-admin-bar-panel__bars ${ panelSelector }` )
		).toBeInTheDocument();
	} );

	it( 'redraws the toolbar chart when Stats switches chart type', async () => {
		await loadAdminBar( {
			days: 7,
			blogId: 123,
			visits: { views: [ 1, 2, 3, 4, 5, 6, 7 ], visitors: [ 1, 1, 2, 2, 3, 3, 4 ] },
		} );
		const chart = document.getElementById( 'jetpack-stats-admin-bar-chart' );
		expect( chart.querySelector( '.jp-stats-admin-bar-chart__bar' ) ).toBeInTheDocument();

		window.localStorage.setItem( 'jetpack_stats_chart_type_123', 'line' );
		window.dispatchEvent( new CustomEvent( 'jetpack-stats-chart-type-change' ) );

		expect( chart.querySelector( 'svg path' ) ).toBeInTheDocument();
		expect( chart.querySelector( '.jp-stats-admin-bar-chart__bar' ) ).not.toBeInTheDocument();
		expect( chart ).not.toHaveClass( 'is-bars' );
		expect(
			document.querySelector( '.jp-stats-admin-bar-panel__bars svg path' )
		).toBeInTheDocument();
	} );

	it( 'shows the error when there are neither visits nor an endpoint', async () => {
		await loadAdminBar( { days: 7 } );

		expect( global.fetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '.jp-stats-admin-bar-panel__error' ) ).toBeVisible();
		expect( console ).toHaveWarned();
	} );
} );
