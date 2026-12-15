import { test, expect, type Page } from '@playwright/test';
import {
	installShellProbe,
	menuLink,
	openMember,
	siteRest,
	switchTo,
} from '../../helpers/admin-shell-helper';

const MJ = 'my-jetpack';
const SEARCH = 'jetpack-search';
const FORMS = 'jetpack-forms-responses-wp-admin';

/**
 * Switch Podcast on or off as the Features tab does, from the signed-in session.
 *
 * @param page   - Page under test.
 * @param active - Whether to switch it on.
 */
async function switchPodcast( page: Page, active: boolean ): Promise< void > {
	// The route answers 200 even when it refuses, listing the refusal in `failed`.
	const { failed } = await siteRest( page, '/wpcom/v2/my-jetpack/site/features/bulk', {
		active,
		modules: [ 'podcast' ],
	} );
	expect( failed, `switching Podcast ${ active ? 'on' : 'off' }` ).toEqual( [] );
}

/**
 * Read or write Search's settings from the signed-in session.
 *
 * @param page - Page under test.
 * @param data - Settings to write, or nothing to read them.
 * @return The settings.
 */
function searchSettings( page: Page, data?: object ): Promise< { experience?: string } > {
	return page.evaluate( async body => {
		const nonce = await ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		const response = await fetch( '/wp-json/jetpack/v4/search/settings', {
			method: body ? 'POST' : 'GET',
			headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify( body ) : undefined,
		} );
		return response.json();
	}, data );
}

const searchSwitch = ( page: Page ) => page.getByRole( 'switch', { name: 'Toggle Search module' } );

test.describe(
	'Admin shell: My Jetpack after a feature is switched on its own page',
	{ tag: '@alone' },
	() => {
		// Browsers run in parallel on one site, so another's cleanup could turn Search back on mid-test.
		test.skip( ( { browserName } ) => browserName !== 'chromium', 'Switches a site-wide setting' );

		let experience: string | undefined;

		test.beforeEach( async ( { page } ) => {
			await installShellProbe( page );
			await openMember( page, MJ, '&p=%2Ffeatures' );
			test.skip( ! ( await menuLink( page, SEARCH ).count() ), 'Search is not on this site' );
			( { experience } = await searchSettings( page ) );
			test.skip( ! experience || experience === 'off', 'Search is not on' );
		} );

		test.afterEach( async ( { page } ) => {
			if ( experience && experience !== 'off' ) {
				await searchSettings( page, { experience } );
			}
		} );

		test( 'shows Search off once it is turned off on the Search page', async ( { page } ) => {
			await expect( searchSwitch( page ) ).toBeChecked();

			await switchTo( page, SEARCH );
			await page.getByRole( 'tab', { name: 'Settings' } ).click();
			await page.getByRole( 'button', { name: 'Turn off Jetpack Search' } ).click();
			await page
				.getByRole( 'alertdialog' )
				.getByRole( 'button', { name: 'Turn off Jetpack Search' } )
				.click();
			await expect.poll( async () => ( await searchSettings( page ) ).experience ).toBe( 'off' );

			await switchTo( page, MJ );
			await expect( searchSwitch( page ) ).not.toBeChecked();
		} );
	}
);

test.describe(
	'Admin shell: My Jetpack after a feature is switched off elsewhere',
	{ tag: '@alone' },
	() => {
		const podcastSwitch = ( page: Page ) =>
			page.getByRole( 'switch', { name: 'Toggle Podcast module' } );

		test.beforeEach( async ( { page } ) => {
			await installShellProbe( page );
		} );

		test.afterEach( async ( { page } ) => {
			await switchPodcast( page, true );
		} );

		test( 'shows Podcast off once it is turned off while another dashboard is shown', async ( {
			page,
		} ) => {
			await openMember( page, MJ, '&p=%2Ffeatures' );
			await expect( podcastSwitch( page ) ).toBeChecked();

			await switchTo( page, FORMS );
			await switchPodcast( page, false );

			await switchTo( page, MJ );
			await expect( podcastSwitch( page ) ).not.toBeChecked();
		} );
	}
);
