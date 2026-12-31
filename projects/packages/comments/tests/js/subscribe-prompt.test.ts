import { outcomeFor, readCookie, shouldOpen } from '../../src/shared/subscribe-prompt';
import type { SubscribePrompt } from '../../src/shared/types';

const results: SubscribePrompt[ 'results' ] = {
	success: 'check_inbox',
	pending: 'check_inbox',
	already: 'subscribed',
};
const config: SubscribePrompt = {
	knock: { fields: { _wpnonce: 'abc' } },
	resultParam: 'subscribe',
	results,
};
const open = { submitted: true, hash: '#comment-12', cookie: '12', config };

describe( 'shouldOpen', () => {
	it.each( [
		[ 'all four hold', open, true ],
		[ 'nothing posted from this tab', { ...open, submitted: false }, false ],
		[ 'no comment hash', { ...open, hash: '' }, false ],
		[ 'no cookie', { ...open, cookie: null }, false ],
		[ 'no config', { ...open, config: undefined }, false ],
		[ 'no supported way', { ...open, config: { resultParam: 'subscribe', results } }, false ],
		[ "another comment's cookie", { ...open, cookie: '11' }, false ],
		[ 'a subscribed cookie', { ...open, cookie: 'subscribed' }, false ],
	] )( '%s', ( _, args, expected ) => {
		expect( shouldOpen( args ) ).toBe( expected );
	} );
} );

describe( 'readCookie', () => {
	it.each( [
		[ 'a=1; jetpack_comments_subscribe_prompt=12; b=2', '12' ],
		[ 'jetpack_comments_subscribe_prompt_abc_12=1', null ],
	] )( 'reads %s', ( cookies, expected ) => {
		expect( readCookie( 'jetpack_comments_subscribe_prompt', cookies ) ).toBe( expected );
	} );
} );

describe( 'outcomeFor', () => {
	it.each( [
		[ 'already', 'subscribed' ],
		[ 'error', null ],
		[ null, null ],
	] )( 'maps %s', ( word, expected ) => {
		expect( outcomeFor( results, word ) ).toBe( expected );
	} );
} );
