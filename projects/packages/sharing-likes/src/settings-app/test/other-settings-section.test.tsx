import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { OtherSettingsSection } from '../sections/other-settings-section';
import { apiCalls, baseSettings, baseStatus, renderWithData, setScriptData } from './helpers';

jest.mock( '@wordpress/api-fetch' );
const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

beforeEach( () => {
	mockApiFetch.mockReset();
	setScriptData();
	mockApiFetch.mockImplementation( ( { method, data } ) =>
		Promise.resolve( method === 'PUT' ? { ...baseSettings, ...( data as object ) } : baseStatus )
	);
} );

describe( 'OtherSettingsSection', () => {
	it( 'clears the X username when Credit on X is switched off', async () => {
		renderWithData( <OtherSettingsSection />, {
			settings: { ...baseSettings, twitter_site_tag: '@example' },
		} );
		expect( screen.getByRole( 'textbox', { name: 'Your X username' } ) ).toBeInTheDocument();

		await userEvent.click(
			screen.getByRole( 'switch', { name: 'Name your X account when readers share to X' } )
		);

		await waitFor( () =>
			expect( apiCalls( 'PUT' ) ).toEqual( [
				expect.objectContaining( { data: { twitter_site_tag: '' } } ),
			] )
		);
		expect( screen.queryByRole( 'textbox', { name: 'Your X username' } ) ).not.toBeInTheDocument();
	} );

	it( 'shows the username field once switched on, saving nothing yet', async () => {
		renderWithData( <OtherSettingsSection />, { settings: baseSettings } );
		expect( screen.queryByRole( 'textbox', { name: 'Your X username' } ) ).not.toBeInTheDocument();

		await userEvent.click(
			screen.getByRole( 'switch', { name: 'Name your X account when readers share to X' } )
		);

		expect( screen.getByRole( 'textbox', { name: 'Your X username' } ) ).toBeInTheDocument();
		expect( apiCalls( 'PUT' ) ).toEqual( [] );
	} );
} );
