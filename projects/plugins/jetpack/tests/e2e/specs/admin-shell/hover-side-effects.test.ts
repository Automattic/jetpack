import { test, expect, type Page } from '@playwright/test';
import {
	MEMBERS,
	installShellProbe,
	menuLink,
	openMember,
	settle,
} from '../../helpers/admin-shell-helper';

/* Loading Forms' guest data used to save its classic forms state; plugins/e2e-admin-shell.php logs such writes.
 * The optional members aren't on the CI site. */
const GUESTS = MEMBERS.filter( m => m.slug !== 'my-jetpack' && ! m.optional ).map( m => m.slug );
const LOG = '/wp-admin/admin-ajax.php?action=e2e_admin_shell_guest_writes';
const CONFIG_ID = 'wp-script-module-data-@automattic/jetpack-admin-shell';

type GuestWrites = { member: string; writes: string[] }[];

/**
 * Option and user meta writes the shell's guest requests made, as the e2e plugin logged them.
 *
 * @param page - Page under test, for its session.
 * @return Writes per guest request.
 */
async function guestWrites( page: Page ): Promise< GuestWrites > {
	const response = await page.request.get( LOG );
	expect( response.ok(), 'the e2e plugin answers' ).toBe( true );
	return ( await response.json() ).data;
}

test.describe( 'Admin shell: hover side effects', { tag: '@alone' }, () => {
	test.beforeEach( async ( { page } ) => {
		// Enough memory that the shell downloads every member's code on hover.
		await page.addInitScript( () =>
			Object.defineProperty( Navigator.prototype, 'deviceMemory', { get: () => 8 } )
		);
		await installShellProbe( page );
	} );

	test( 'hovering each dashboard in the menu fetches none of their page data', async ( {
		page,
	} ) => {
		const fetched: string[] = [];
		page.on( 'request', request => {
			const url = new URL( request.url() );
			if ( url.searchParams.get( 'action' ) === 'jetpack_admin_shell_guest' ) {
				fetched.push( url.searchParams.get( 'member' ) ?? '' );
			}
		} );
		await openMember( page, 'my-jetpack' );

		for ( const slug of GUESTS ) {
			await menuLink( page, slug ).hover();
			// Past the shell's hover delay.
			await settle( page, 300 );
		}

		expect( fetched ).toEqual( [] );
	} );

	test( "each dashboard's guest data saves nothing", async ( { page } ) => {
		const reset = await page.request.get( `${ LOG }&reset=1` );
		// In CI the plugin is always on, so a failed reset there is a broken site, not a missing plugin.
		test.skip( ! reset.ok() && ! process.env.CI, 'Needs the e2e-admin-shell plugin' );
		expect( reset.ok(), 'the e2e plugin resets its log' ).toBe( true );
		await openMember( page, 'my-jetpack' );

		for ( const slug of GUESTS ) {
			// The request the shell sends, read to the end: the plugin logs the writes as it shuts down.
			const fetched = await page.evaluate(
				async ( { member, configId } ) => {
					const config = JSON.parse( document.getElementById( configId )?.textContent ?? '{}' );
					const url = new URL( config.guestAssetsUrl, location.href );
					url.searchParams.set( 'member', member );
					const response = await fetch( url, {
						credentials: 'same-origin',
						method: 'POST',
						body: new URLSearchParams( { printed: JSON.stringify( config.printed ) } ),
					} );
					return response.ok && ( await response.json() ).success === true;
				},
				{ member: slug, configId: CONFIG_ID }
			);
			expect( fetched, `${ slug }'s guest data was fetched` ).toBe( true );
		}

		expect( await guestWrites( page ) ).toEqual( [] );
	} );
} );
