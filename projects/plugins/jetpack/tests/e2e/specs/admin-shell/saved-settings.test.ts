import { test, expect, type Page } from '@playwright/test';
import {
	installShellProbe,
	openMember,
	siteRest,
	skipUnlessOnSite,
	switchTo,
	waitForShown,
} from '../../helpers/admin-shell-helper';

const NEWSLETTER = 'jetpack-newsletter';
const NEWSLETTER_SETTINGS = '/jetpack/v4/settings';
const PROTECT = 'jetpack-protect';
const PROTECT_SETTINGS = '/jetpack/v4/protect-dashboard/settings';

/**
 * Switch from My Jetpack to a member, and open its Settings tab.
 *
 * @param page - Page under test, on My Jetpack.
 * @param slug - Member page slug.
 */
async function switchToSettings( page: Page, slug: string ): Promise< void > {
	await switchTo( page, slug );
	await page
		.locator( `[data-shell-page="${ slug }"]` )
		.getByRole( 'tab', { name: 'Settings', exact: true } )
		.click();
}

/**
 * Run `action`, which saves a setting, and wait for the site to answer that it did.
 *
 * @param page   - Page under test.
 * @param route  - REST route the dashboard saves to.
 * @param action - Makes the change.
 */
async function save( page: Page, route: string, action: () => Promise< void > ): Promise< void > {
	const [ response ] = await Promise.all( [
		// The dashboards may send `?rest_route=` with the route encoded.
		page.waitForResponse(
			answer =>
				answer.request().method() === 'POST' && decodeURIComponent( answer.url() ).includes( route )
		),
		action(),
	] );
	expect( response.ok(), `${ route } saved: ${ await response.text() }` ).toBe( true );
}

test.describe(
	'Admin shell: settings saved after switching to a dashboard',
	{ tag: '@alone' },
	() => {
		let restore: ( () => Promise< unknown > ) | undefined;

		/**
		 * Save known values for a test to change, and have its cleanup put back the site's own.
		 *
		 * @param page   - Page under test, for its session.
		 * @param route  - REST route of the settings.
		 * @param values - Values to start from.
		 */
		async function startFrom( page: Page, route: string, values: Record< string, unknown > ) {
			const current = await siteRest( page, route );
			// A missing key would be left out of the restore.
			expect( Object.keys( current ) ).toEqual( expect.arrayContaining( Object.keys( values ) ) );
			const own = Object.fromEntries( Object.keys( values ).map( key => [ key, current[ key ] ] ) );
			restore = () => siteRest( page, route, own );
			await siteRest( page, route, values );
		}

		test.beforeEach( async ( { page } ) => {
			restore = undefined;
			await installShellProbe( page );
		} );

		test.afterEach( async () => {
			await restore?.();
		} );

		test( 'Newsletter keeps how much of each post its emails include', async ( { page } ) => {
			await skipUnlessOnSite( page, NEWSLETTER );
			await openMember( page, 'my-jetpack' );
			await startFrom( page, NEWSLETTER_SETTINGS, {
				wpcom_subscription_emails_use_excerpt: false,
			} );
			await switchToSettings( page, NEWSLETTER );

			const excerpt = page.getByRole( 'radio', { name: 'Excerpt', exact: true } );
			await expect( excerpt ).not.toBeChecked();
			await save( page, NEWSLETTER_SETTINGS, () => excerpt.check() );
			// Newsletter asks before a reload until it has handled the save; then it says so.
			await expect(
				page
					.locator( `[data-shell-page="${ NEWSLETTER }"] .components-snackbar` )
					.filter( { hasText: 'Email content saved' } )
			).toBeVisible();

			await page.reload();
			await waitForShown( page, NEWSLETTER );
			await expect( excerpt ).toBeChecked();
		} );

		test( 'Protect keeps the IP addresses it always allows', async ( { page } ) => {
			const address = '192.0.2.10';
			await skipUnlessOnSite( page, PROTECT );
			await openMember( page, 'my-jetpack' );
			await startFrom( page, PROTECT_SETTINGS, {
				jetpack_waf_ip_allow_list_enabled: false,
				jetpack_waf_ip_allow_list: '',
			} );
			await switchToSettings( page, PROTECT );

			// The Firewall card has a list with the same name.
			const card = page.getByRole( 'region', { name: 'Login protection', exact: true } );
			const toggle = card.getByRole( 'switch', { name: 'Always allow specific IP addresses' } );
			const addresses = card.getByRole( 'textbox', { name: 'Always allowed IP addresses' } );
			await expect( toggle ).not.toBeChecked();
			await save( page, PROTECT_SETTINGS, () => toggle.click() );
			await addresses.fill( address );
			await save( page, PROTECT_SETTINGS, () =>
				card.getByRole( 'button', { name: 'Save', exact: true } ).click()
			);

			await page.reload();
			await waitForShown( page, PROTECT );
			await expect( toggle ).toBeChecked();
			await expect( addresses ).toHaveValue( address );
		} );
	}
);
