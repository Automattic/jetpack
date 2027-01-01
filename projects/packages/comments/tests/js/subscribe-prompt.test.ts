import {
	outcomeFor,
	pickWay,
	readCookie,
	shouldOpen,
	tripResult,
	withoutTrip,
} from '../../src/shared/subscribe-prompt';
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
const form = { action: 'https://subscribe.example/', fields: { action: 'subscribe' } };
const simple: SubscribePrompt = {
	form,
	api: { siteId: 7 },
	resultParam: 'blogsub',
	results,
};
const open = { submitted: true, hash: '#comment-12', cookie: '12' };

describe( 'shouldOpen', () => {
	it.each( [
		[ 'all three hold', open, true ],
		[ 'nothing posted from this tab', { ...open, submitted: false }, false ],
		[ 'no comment hash', { ...open, hash: '' }, false ],
		[ 'no cookie', { ...open, cookie: null }, false ],
		[ "another comment's cookie", { ...open, cookie: '11' }, false ],
		[ 'a subscribed cookie', { ...open, cookie: 'subscribed' }, false ],
	] )( '%s', ( _, args, expected ) => {
		expect( shouldOpen( args ) ).toBe( expected );
	} );
} );

describe( 'pickWay', () => {
	it.each( [
		[ 'knock first', { ...simple, knock: config.knock }, true, 'knock' ],
		[ 'api when logged in', simple, true, 'api' ],
		[ 'form when logged out', simple, false, 'form' ],
		[ 'form when api has no site', { ...simple, api: { siteId: 0 } }, true, 'form' ],
		[
			'nothing for a relative form action',
			{ ...simple, form: { ...form, action: 'subscribe' } },
			false,
			null,
		],
	] )( '%s', ( _, prompt, isLoggedIn, expected ) => {
		expect( pickWay( prompt, isLoggedIn ) ).toBe( expected );
	} );
} );

const back = 'https://example.com/post/?unapproved=3&jetpack_comments_subscribe=1&blogid=7';
const trip = {
	address: `${ back }&blogsub=pending`,
	hash: '#comment-3',
	prompt: simple,
	marker: '#comment-3',
};

describe( 'tripResult', () => {
	it.each( [
		[ 'a mapped word', trip, { outcome: 'check_inbox', word: 'pending' } ],
		[
			'an unmapped word',
			{ ...trip, address: `${ back }&blogsub=spammed` },
			{ outcome: null, word: 'spammed' },
		],
		[ 'no word', { ...trip, address: back }, { outcome: null, word: 'no_result' } ],
		[ 'no flag', { ...trip, address: 'https://example.com/post/?blogsub=pending' }, null ],
		[ 'a hash that is not a comment', { ...trip, hash: '#respond' }, null ],
		[ 'no form', { ...trip, prompt: config }, null ],
		[ 'no marker', { ...trip, marker: null }, null ],
		[ 'a marker for another comment', { ...trip, marker: '#comment-4' }, null ],
	] )( '%s', ( _, { address, hash, prompt, marker }, expected ) => {
		expect( tripResult( address, hash, prompt, marker ) ).toEqual( expected );
	} );
} );

it( 'withoutTrip keeps every arg the trip did not add', () => {
	expect( withoutTrip( `${ trip.address }#comment-3`, simple ) ).toBe(
		'https://example.com/post/?unapproved=3#comment-3'
	);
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
