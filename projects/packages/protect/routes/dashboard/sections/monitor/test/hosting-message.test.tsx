import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import HostingMessage, { formatDowntime, hasRecentDowntime } from '../hosting-message';
import type { UptimeDay } from '../types';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const MESSAGE_PATH = '/jetpack/v4/protect-dashboard/hosting-message';

const day = ( downtimeInMinutes: number, status: UptimeDay[ 'status' ] = 'down' ): UptimeDay => ( {
	date: '2026-03-01',
	status,
	downtimeInMinutes,
} );
const INSTALL = {
	path: '/wp/v2/plugins',
	method: 'POST',
	data: { slug: 'wpcom-migration', status: 'active' },
};
const ACTIVATE = {
	path: '/wp/v2/plugins/wpcom-migration/wpcom_migration',
	method: 'POST',
	data: { status: 'active' },
};

// WordPress.com says to show the message; installing fails with `installError`, if given.
const answer =
	( installError?: { code: string } ) =>
	( { path }: { path: string } ): Promise< unknown > => {
		if ( path === MESSAGE_PATH ) {
			return Promise.resolve( { show: true } );
		}
		return path === INSTALL.path && installError
			? Promise.reject( installError )
			: Promise.resolve( {} );
	};

const upDays = ( count: number ) => Array.from( { length: count }, () => day( 0, 'up' ) );

describe( 'hasRecentDowntime', () => {
	it.each( [
		[ '59 minutes', [ ...upDays( 29 ), day( 59 ) ], false ],
		[ '60 minutes over two days', [ ...upDays( 28 ), day( 30 ), day( 30 ) ], true ],
		[ '60 minutes more than 30 days ago', [ day( 60 ), ...upDays( 30 ) ], false ],
	] )( 'is %s → %s', ( _name, days, expected ) => {
		expect( hasRecentDowntime( days ) ).toBe( expected );
	} );
} );

describe( 'formatDowntime', () => {
	it.each( [
		[ 45, '45 minutes' ],
		[ 60, '1 hour' ],
		[ 179, '2 hours' ],
	] )( 'shows %d minutes as "%s"', ( minutes, expected ) => {
		expect( formatDowntime( minutes ) ).toBe( expected );
	} );
} );

describe( 'HostingMessage', () => {
	beforeEach( () => {
		mockApiFetch.mockReset();
	} );

	it( 'stays hidden when WordPress.com says not to show it', async () => {
		mockApiFetch.mockResolvedValue( { show: false } );
		render( <HostingMessage downtimeMinutes={ 75 } /> );

		await waitFor( () => expect( mockApiFetch ).toHaveBeenCalledWith( { path: MESSAGE_PATH } ) );
		expect(
			screen.queryByText( 'Looks like your site has gone down lately' )
		).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'installs and activates', undefined, [ INSTALL ] ],
		[ 'activates an already-installed', { code: 'folder_exists' }, [ INSTALL, ACTIVATE ] ],
	] )( '%s migration plugin, then opens it', async ( _name, installError, expected ) => {
		mockApiFetch.mockImplementation( answer( installError ) );
		render( <HostingMessage downtimeMinutes={ 75 } /> );

		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Migrate to WordPress.com' } )
		);

		await waitFor( () => expect( console ).toHaveErrored() ); // jsdom can't navigate.
		const writes = mockApiFetch.mock.calls
			.map( ( [ args ] ) => args )
			.filter( args => args.method );
		expect( writes ).toEqual( expected );
	} );

	it( 'links to the plugin directory when the install fails', async () => {
		mockApiFetch.mockImplementation( answer( { code: 'unable_to_connect_to_filesystem' } ) );
		render( <HostingMessage downtimeMinutes={ 75 } /> );

		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Migrate to WordPress.com' } )
		);

		await expect(
			screen.findByRole( 'link', { name: 'Find the migration plugin' } )
		).resolves.toHaveAttribute(
			'href',
			'plugin-install.php?tab=search&type=term&s=wpcom-migration'
		);
	} );

	it( 'remembers a dismissal', async () => {
		mockApiFetch.mockResolvedValue( { show: true } );
		render( <HostingMessage downtimeMinutes={ 75 } /> );

		await expect(
			screen.findByText( 'Looks like your site has gone down lately' )
		).resolves.toBeInTheDocument();
		await userEvent.click( screen.getByRole( 'button', { name: /dismiss|close/i } ) );

		expect(
			screen.queryByText( 'Looks like your site has gone down lately' )
		).not.toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: `${ MESSAGE_PATH }/dismiss`,
			method: 'POST',
		} );
	} );
} );
