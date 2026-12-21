import { test, expect } from '@playwright/test';
import {
	installShellProbe,
	openMember,
	skipUnlessOnSite,
	switchTo,
} from '../../helpers/admin-shell-helper';

const STATS = 'jetpack-premium-analytics-wp-admin';
const DAY_MS = 24 * 60 * 60 * 1000;

/**
 * Views in the seven UTC days up to `now`: the helper plugin gives each day as many views as its day of the month.
 *
 * @param now - Time in milliseconds.
 * @return Total views.
 */
function lastSevenDaysViews( now: number ): number {
	let total = 0;
	for ( let ago = 0; ago < 7; ago++ ) {
		total += new Date( now - ago * DAY_MS ).getUTCDate();
	}
	return total;
}

test.describe( 'Admin shell: Stats', () => {
	test.beforeEach( async ( { page } ) => {
		await installShellProbe( page );
	} );

	test( 'a switch to Stats loads the last seven days of views', async ( { page } ) => {
		await skipUnlessOnSite( page, STATS );
		const helper = await page.request.get( '/?rest_route=/e2e-premium-analytics/v1' );
		// In CI the helper is always on, so a missing one there is a broken site.
		test.skip( ! helper.ok() && ! process.env.CI, 'Needs the e2e-premium-analytics-helper plugin' );
		expect( helper.ok(), 'the helper plugin answers' ).toBe( true );

		await openMember( page, 'my-jetpack' );
		const before = lastSevenDaysViews( Date.now() );
		await switchTo( page, STATS );
		const views = page
			.locator( `[data-shell-page="${ STATS }"]` )
			.getByRole( 'tab', { name: /^Views \d/ } );
		await expect( views ).toBeVisible();
		// UTC midnight can pass while Stats loads, so either total is right.
		const after = lastSevenDaysViews( Date.now() );
		await expect( views ).toHaveAccessibleName(
			new RegExp( `^Views (${ before }|${ after })( |$)` )
		);
	} );
} );
