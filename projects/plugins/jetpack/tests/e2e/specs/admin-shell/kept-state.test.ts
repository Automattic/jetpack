import { test, expect } from '@playwright/test';
import {
	installShellProbe,
	menuLink,
	openMember,
	skipUnlessOnSite,
	switchTo,
	waitForQuiet,
	where,
} from '../../helpers/admin-shell-helper';

const FORMS = 'jetpack-forms-responses-wp-admin';
const NEWSLETTER = 'jetpack-newsletter';

test.describe( 'Admin shell: state survives a round trip', () => {
	test.beforeEach( async ( { page } ) => {
		await installShellProbe( page );
	} );

	test( 'My Jetpack keeps its tab after visiting Forms', async ( { page } ) => {
		// Start elsewhere so My Jetpack is a guest app, as most visits to it are.
		await openMember( page, FORMS );
		await switchTo( page, 'my-jetpack' );
		const features = page.getByRole( 'tab', { name: 'Features' } ).filter( { visible: true } );
		await features.click();
		await expect( features ).toHaveAttribute( 'aria-selected', 'true' );
		const url = await where( page );

		await switchTo( page, FORMS );
		await switchTo( page, 'my-jetpack' );
		await expect( features ).toHaveAttribute( 'aria-selected', 'true' );
		expect( await where( page ) ).toBe( url );
	} );

	test( 'Forms keeps its tab and search', async ( { page } ) => {
		await openMember( page, FORMS );
		const responses = page.getByRole( 'tab', { name: /^Responses/ } ).filter( { visible: true } );
		await responses.click();
		await expect( responses ).toHaveAttribute( 'aria-selected', 'true' );
		const search = page
			.locator( '#wpbody-content input[type="search"]' )
			.filter( { visible: true } );
		await search.fill( 'shell-regression' );
		await expect
			.poll( () => where( page ), 'search reaches the URL' )
			.toContain( 'shell-regression' );
		const url = await where( page );

		await switchTo( page, 'my-jetpack' );
		await switchTo( page, FORMS );
		await expect( responses ).toHaveAttribute( 'aria-selected', 'true' );
		await expect( search ).toHaveValue( 'shell-regression' );
		expect( await where( page ) ).toBe( url );
	} );

	test( 'Newsletter keeps an unsaved Settings edit without asking', async ( { page } ) => {
		const edit = 'Admin shell unsaved edit';
		const dialogs: string[] = [];
		page.on( 'dialog', dialog => {
			dialogs.push( dialog.type() );
			return dialog.accept();
		} );
		await skipUnlessOnSite( page, NEWSLETTER );
		await openMember( page, 'my-jetpack' );
		await switchTo( page, NEWSLETTER );
		const settings = page
			.getByRole( 'tab', { name: 'Settings', exact: true } )
			.filter( { visible: true } );
		// Development React loads the settings twice, and a late answer would replace the edit.
		await Promise.all( [ waitForQuiet( page, 8000 ), settings.click() ] );
		const form = page.getByRole( 'form', { name: 'Sender settings' } );
		const sender = form.getByRole( 'textbox', { name: 'Sender name' } );
		const save = form.getByRole( 'button', { name: 'Save', exact: true } );
		await sender.fill( edit );
		await expect( save ).toBeEnabled();

		await switchTo( page, 'my-jetpack' );
		await switchTo( page, NEWSLETTER );
		await expect( sender ).toHaveValue( edit );
		// A remounted Settings can briefly show the edit from its cache, but with Save disabled.
		await expect( save ).toBeEnabled();
		expect( dialogs ).toEqual( [] );
	} );

	test( 'scroll position survives a round trip', async ( { page } ) => {
		await page.setViewportSize( { width: 1280, height: 500 } );
		await openMember( page, 'my-jetpack' );
		// Late cards above the fold would shift a scroll position set now (scroll anchoring).
		await waitForQuiet( page, 8000 );
		// Playwright scrolls a link out from under the fixed admin bar before clicking it, moving the page.
		const belowAdminBar = await menuLink( page, FORMS ).evaluate(
			a =>
				a.getBoundingClientRect().top -
				document.getElementById( 'wpadminbar' )!.getBoundingClientRect().bottom
		);
		const room = await page.evaluate( () => document.documentElement.scrollHeight - innerHeight );
		const scrolled = Math.floor( Math.min( 200, room, belowAdminBar - 8 ) );
		test.skip(
			scrolled < 100,
			'My Jetpack cannot scroll far enough here with the Forms link in view'
		);
		// A wheel can land on an inner scroller and leave the document where it was.
		await page.evaluate( y => window.scrollTo( { top: y, behavior: 'instant' } ), scrolled );
		await expect.poll( () => page.evaluate( () => Math.round( scrollY ) ) ).toBe( scrolled );
		await page.evaluate( () =>
			document.addEventListener(
				'click',
				() => ( document.documentElement.dataset.scrollAtClick = String( Math.round( scrollY ) ) ),
				{ capture: true, once: true }
			)
		);

		await switchTo( page, FORMS );
		expect(
			Number( await page.locator( 'html' ).getAttribute( 'data-scroll-at-click' ) ),
			'the click scrolled the page first: is the Forms link under the admin bar?'
		).toBe( scrolled );
		await expect.poll( () => page.evaluate( () => scrollY ), 'Forms opens at the top' ).toBe( 0 );
		await switchTo( page, 'my-jetpack' );
		await expect.poll( () => page.evaluate( () => Math.round( scrollY ) ) ).toBe( scrolled );
	} );
} );
