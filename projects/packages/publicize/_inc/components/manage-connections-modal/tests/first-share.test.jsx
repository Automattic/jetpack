import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { setup } from '../../../utils/test-factory';
import { FirstShare } from '../first-share';

jest.mock( '@wordpress/api-fetch' );

const connection = {
	connection_id: '2',
	service_name: 'facebook',
	display_name: 'Sable Coffee',
	profile_link: 'https://facebook.com/sable',
};

describe( 'FirstShare', () => {
	beforeEach( () => {
		setup( {
			connections: [ { service_name: 'linkedin', connection_id: '1' }, connection ],
		} );
		apiFetch.mockImplementation( ( { path, method } ) => {
			if ( path.startsWith( '/wp/v2/posts' ) ) {
				return Promise.resolve( [
					{ id: 5, link: 'https://example.com/winter', title: { rendered: 'Winter beans' } },
				] );
			}
			if ( method === 'POST' ) {
				return Promise.resolve( {} );
			}
			return Promise.resolve( {
				shares: [
					{
						connection_id: 2,
						status: 'success',
						message: 'https://facebook.com/sable/posts/1',
						timestamp: Math.floor( Date.now() / 1000 ),
					},
				],
			} );
		} );
	} );

	it( 'shares the latest post to the new account only, then links to it', async () => {
		render(
			<FirstShare
				connection={ connection }
				service={ { label: 'Facebook', icon: () => null } }
				onDone={ jest.fn() }
			/>
		);

		await userEvent.click( await screen.findByRole( 'button', { name: 'Share it on Facebook' } ) );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/publicize/share-post/5',
			method: 'POST',
			data: { message: 'New on the blog: Winter beans', skipped_connections: [ '1' ] },
		} );
		await waitFor( () =>
			expect( screen.getByRole( 'link', { name: /See it on Facebook/ } ) ).toHaveAttribute(
				'href',
				'https://facebook.com/sable/posts/1'
			)
		);
	} );
} );
