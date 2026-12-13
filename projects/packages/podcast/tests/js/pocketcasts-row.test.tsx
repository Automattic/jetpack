import { render, screen } from '@testing-library/react';
import { pocketcasts } from '../../src/dashboard/distribution/podcast-apps/pocketcasts';
import PocketCastsRow from '../../src/dashboard/distribution/podcast-apps/pocketcasts/inline-row';
import type { PodcastShowState } from '../../src/dashboard/types';

jest.mock( '../../src/dashboard/connection', () => ( {
	isSiteConnected: () => true,
	getConnectUrl: () => '',
} ) );
jest.mock( '../../src/dashboard/hooks/use-podcast-settings', () => ( {
	usePodcastSettings: () => ( {
		data: { podcasting_show_urls: {}, podcasting_show_states: {} },
	} ),
} ) );
// DirectoryRow's deprecated Tooltip warns, which the console setup fails on.
jest.mock( '@wordpress/components', () => ( {
	...jest.requireActual( '@wordpress/components' ),
	Tooltip: ( { children } ) => children,
} ) );

const GUIDE_URL =
	'https://support.pocketcasts.com/knowledge-base/how-to-update-a-podcast-for-authors/';

it.each( [
	[ 'active', GUIDE_URL ],
	[ 'pending', GUIDE_URL ],
	[ '', undefined ],
] )(
	'links the Pocket Casts author guide only for an active or pending show (stored state %p)',
	( state, href ) => {
		render(
			<PocketCastsRow app={ pocketcasts } state={ state as PodcastShowState } blockedReason="" />
		);

		expect( screen.getByText( 'Pocket Casts' ) ).toBeInTheDocument();
		expect(
			screen
				.queryByRole( 'link', { name: /Pocket Casts guide for podcast authors/ } )
				?.getAttribute( 'href' )
		).toBe( href );
	}
);
