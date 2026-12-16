import './set-config';
import { getSearchOptionsQueryParams as getCampaignParams } from '../../src/dashboard/data/promote-post/use-promote-post-campaigns-query-paged';
import { getSearchOptionsQueryParams as getPostParams } from '../../src/dashboard/data/promote-post/use-promote-post-posts-query-paged';

describe.each( [
	[ 'posts', getPostParams ],
	[ 'campaigns', getCampaignParams ],
] )( '%s search query', ( _name, getParams ) => {
	it( 'keeps &, + and # inside the title', () => {
		const params = new URLSearchParams( getParams( { search: 'Q&A + C++ #1' } as never ) );
		expect( params.get( 'title' ) ).toBe( 'Q&A + C++ #1' );
	} );
} );
