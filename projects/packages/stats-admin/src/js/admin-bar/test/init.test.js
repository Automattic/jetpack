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

	it( 'shows the error when there are neither visits nor an endpoint', async () => {
		await loadAdminBar( { days: 7 } );

		expect( global.fetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '.jp-stats-admin-bar-panel__error' ) ).toBeVisible();
		expect( console ).toHaveWarned();
	} );
} );
