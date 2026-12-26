import { expect, Admin } from '@automattic/_jetpack-e2e-commons/fixtures/base-test';
import logger from '@automattic/_jetpack-e2e-commons/logger';
import type { Page } from '@playwright/test';

/**
 * Connect Jetpack Protect
 * @param {Page}  page  - Playwright page object
 * @param {Admin} admin - e2e-utils admin object
 */
export async function connect( page: Page, admin: Admin ) {
	logger.debug( 'Connect Jetpack Protect' );

	// The dashboard's first-visit welcome guide is modal and hides the tabs from role queries.
	await page.addInitScript( () =>
		window.localStorage.setItem( `jetpack-protect-welcome-seen-${ window.location.host }`, '1' )
	);

	await admin.visitAdminPage( 'admin.php', 'page=jetpack-protect' );

	const getJetpackProtectButton = page.getByRole( 'button', { name: 'Get Jetpack Protect' } );
	await expect(
		getJetpackProtectButton,
		'"Get Jetpack Protect" button should be visible'
	).toBeVisible();
	await expect(
		getJetpackProtectButton,
		'"Get Jetpack Protect" button should be enabled'
	).toBeEnabled();

	const startForFreeButton = page.getByRole( 'button', { name: 'Start for free' } );
	await expect( startForFreeButton, '"Start for free" button should be visible' ).toBeVisible();
	await expect( startForFreeButton, '"Start for free" button should be enabled' ).toBeEnabled();

	await startForFreeButton.click();

	// Connecting reloads the page, and a connected site gets the shared dashboard instead of this app.
	await expect(
		page.getByRole( 'tab', { name: 'Overview' } ),
		'The shared dashboard should load once connected'
	).toBeVisible( {
		timeout: 30_000,
	} );
}
