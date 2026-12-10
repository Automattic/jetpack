import { test, expect } from '../../lib/fixtures/test';

test.describe( 'Getting started page', () => {
	test.beforeEach( async ( { boostUtils, jetpackBoostPage } ) => {
		await boostUtils.resetEnvironment();
		await jetpackBoostPage.visit();
	} );

	test( 'User should see the getting started pricing table', async ( { page } ) => {
		await expect(
			page.getByRole( 'button', { name: 'Get Boost' } ),
			'Premium CTA should be visible'
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Start for free' } ),
			'Free CTA should be visible'
		).toBeVisible();
	} );

	test( 'User should be able to purchase the premium plan', async ( {
		page,
		jetpackBoostPage,
	} ) => {
		const expectedUrlPattern = /https:\/\/wordpress.com\/.*checkout.*/;

		await jetpackBoostPage.choosePremiumPlan();

		// My Jetpack rewrites its `#/` links into the boot router's `?p=`.
		await expect( page, 'User should be redirected to My Jetpack pricing page' ).toHaveURL(
			/admin\.php\?page=my-jetpack(?:#\/add-boost|&p=%2Fadd-boost)$/,
			{ timeout: 40000 }
		);
		await page
			.locator( '#my-jetpack-dashboard-wp-admin-app' )
			.getByRole( 'button', { name: 'Get Boost', exact: true } )
			.click();

		await expect( page, 'User should be redirected to checkout page' ).toHaveURL(
			expectedUrlPattern,
			{
				timeout: 60000,
			}
		);
	} );

	test( 'User should be able to get started with the free plan', async ( {
		page,
		jetpackBoostPage,
		boostUtils,
	} ) => {
		await boostUtils.mockSpeedScore();

		await jetpackBoostPage.chooseFreePlan();
		await page.reload();
		await jetpackBoostPage.expectScoreToBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Start for free', exact: true } ),
			'Getting started should not return after connecting'
		).toBeHidden();

		await boostUtils.unMockSpeedScore();
	} );
} );
