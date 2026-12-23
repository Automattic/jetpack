import { leaveAfterSiteDisconnect } from '../leave-after-site-disconnect';
import { leavePageFor, reloadPage } from '../reload-page';

jest.mock( '../reload-page', () => ( { leavePageFor: jest.fn(), reloadPage: jest.fn() } ) );

afterEach( () => {
	delete window.myJetpackInitialState;
	jest.clearAllMocks();
} );

describe( 'leaveAfterSiteDisconnect', () => {
	it.each( [
		[
			'leaves for the admin URL',
			'https://example.org/wp-admin/',
			[ [ 'https://example.org/wp-admin/' ] ],
			0,
		],
		[ 'reloads without one', '', [], 1 ],
		[ 'reloads without any initial state', undefined, [], 1 ],
	] )( '%s', ( _, adminUrl, leaveCalls, reloads ) => {
		if ( adminUrl !== undefined ) {
			// Only the field the helper reads.
			window.myJetpackInitialState = { adminUrl } as unknown as Window[ 'myJetpackInitialState' ];
		}

		leaveAfterSiteDisconnect();

		expect( jest.mocked( leavePageFor ).mock.calls ).toEqual( leaveCalls );
		expect( reloadPage ).toHaveBeenCalledTimes( reloads );
	} );
} );
