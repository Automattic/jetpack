import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import ActivityLog from '../../src/js/components/ActivityLog';
import { DEFAULT_VIEW } from '../../src/js/components/ActivityLog/views';

jest.mock( '@wordpress/api-fetch' );

const globals = globalThis as Record< string, unknown >;

/**
 * Render the Activity Log page.
 */
function renderPage() {
	render(
		<QueryClientProvider client={ new QueryClient() }>
			<ActivityLog />
		</QueryClientProvider>
	);
}

describe( 'Activity Log on a free plan', () => {
	beforeEach( () => {
		globals.JPACTIVITYLOG_INITIAL_STATE = { siteData: { hasActivityLogsAccess: false } };
		jest.mocked( apiFetch ).mockResolvedValue( {} );
	} );

	afterEach( () => {
		window.localStorage.clear();
		delete globals.JPACTIVITYLOG_INITIAL_STATE;
	} );

	it.each( [
		[ 'Search', 'Upgrade your plan to search your activity.' ],
		[ 'Filter', 'Upgrade your plan to filter your activity.' ],
		[ 'Select a date range', 'Upgrade your plan to filter by date.' ],
	] )( 'explains why %s is locked', async ( name, explanation ) => {
		renderPage();
		const control = await screen.findByRole( 'button', { name } );
		expect( control ).toHaveAccessibleDescription( explanation );

		await userEvent.click( control );

		const popover = await screen.findByRole( 'dialog', { name } );
		expect( popover ).toHaveTextContent( explanation );
	} );

	it( 'keeps the explanation open when the control is clicked again', async () => {
		renderPage();
		const control = await screen.findByRole( 'button', { name: 'Search' } );

		await userEvent.click( control );
		expect( control ).toHaveAttribute( 'aria-expanded', 'true' );
		await userEvent.click( control );

		expect( control ).toHaveAttribute( 'aria-expanded', 'true' );
	} );

	it( 'offers no filter in a column menu', async () => {
		window.localStorage.setItem(
			'jetpack-activity-log:view:default',
			JSON.stringify( { ...DEFAULT_VIEW, fields: [ 'activity_type' ] } )
		);
		jest.mocked( apiFetch ).mockResolvedValue( {
			current: { orderedItems: [ { activity_id: '1', name: 'plugin__activated' } ] },
			groups: { plugin: { name: 'Plugins', count: 1 } },
		} );
		renderPage();

		await userEvent.click( await screen.findByRole( 'button', { name: 'Activity type' } ) );

		await expect( screen.findByRole( 'menuitem', { name: 'Hide column' } ) ).resolves.toBeVisible();
		expect( screen.queryByRole( 'menuitem', { name: 'Add filter' } ) ).not.toBeInTheDocument();
	} );
} );
