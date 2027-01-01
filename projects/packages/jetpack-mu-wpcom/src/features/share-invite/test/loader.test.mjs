import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import { setTimeout as wait } from 'node:timers/promises';
import { JSDOM, VirtualConsole } from 'jsdom';

const SIGNATURE = 'AAAAAAAAAAAAAAAAAAAAAA';
const CODE = `some.user.12345.42.${ SIGNATURE }`;
const STORAGE_KEY = `wpcom_share_invite_${ SIGNATURE }`;
const MODAL_URL = 'https://s0.wp.com/modal.js?m=1i';
const CONFIG = { blogId: 12345, postId: 42 };
const source = readFileSync( new URL( '../loader.js', import.meta.url ), 'utf8' );

/**
 * Opens a page that runs loader.js, with the lookup and the scripts it loads faked.
 *
 * @param {string}   search         - The page's query string.
 * @param {object}   options        - Page options.
 * @param {Function} options.lookUp - Answers the lookup.
 * @param {string}   options.head   - Markup for the page's head.
 * @param {boolean}  options.seen   - Whether this browser already showed the invitation.
 * @return {Promise<object>} The window, and the addresses looked up and loaded.
 */
async function open( search, { lookUp = () => ( {} ), head = '', seen = false } = {} ) {
	const { window } = new JSDOM( `<!doctype html><head>${ head }</head><body></body>`, {
		url: `https://example.com/post/${ search }#comments`,
		runScripts: 'outside-only',
		virtualConsole: new VirtualConsole(),
	} );
	const lookups = [];
	const scripts = [];
	window.fetch = async url => {
		lookups.push( url );
		return { json: async () => lookUp() };
	};
	window.document.head.append = script => {
		scripts.push( script.src );
		setTimeout( () => script.onload() );
	};
	if ( seen ) {
		window.localStorage.setItem( STORAGE_KEY, '1' );
	}
	window.eval( source.replace( '/* wpcom-share-invite-config */ {}', JSON.stringify( CONFIG ) ) );
	await wait( 50 );
	return {
		window,
		lookups,
		scripts,
		modal: window.document.querySelector( 'wpcom-share-invite' ),
		isHeld: 'subscribePopupHold' in window.document.documentElement.dataset,
	};
}

const eligible = () => ( { eligible: true, modal_url: MODAL_URL } );

describe( 'share invite loader', () => {
	it( 'leaves any other sb value alone', async () => {
		const { window, lookups, isHeld } = await open( '?sb=1' );
		assert.equal( window.location.search, '?sb=1' );
		assert.deepEqual( lookups, [] );
		assert.equal( isHeld, false );
	} );

	it( 'shows the invitation, holding the popup and cleaning the address', async () => {
		const { window, lookups, scripts, modal, isHeld } = await open( `?a=1&sb=${ CODE }&b=%20`, {
			lookUp: eligible,
		} );
		assert.equal( window.location.href, 'https://example.com/post/?a=1&b=%20#comments' );
		assert.deepEqual( lookups, [
			`https://public-api.wordpress.com/rest/v1.1/share-invite/${ CODE }?blog_id=12345&post_id=42`,
		] );
		assert.deepEqual( scripts, [ MODAL_URL, 'https://stats.wp.com/w.js' ] );
		assert.equal( isHeld, true );

		assert.deepEqual( { ...modal.config }, CONFIG );
		assert.equal( modal.invitation.eligible, true );
		modal.remember();
		assert.deepEqual( Object.keys( window.localStorage ), [ STORAGE_KEY ] );
		modal.releasePopup();
		assert.equal( 'subscribePopupHold' in window.document.documentElement.dataset, false );
	} );

	it( 'does not load Tracks twice', async () => {
		const { scripts } = await open( `?sb=${ CODE }`, {
			lookUp: eligible,
			head: '<script src="//stats.wp.com/w.js?67"></script>',
		} );
		assert.deepEqual( scripts, [ MODAL_URL ] );
	} );

	it( 'only cleans the address when this browser already showed the invitation', async () => {
		const { window, lookups, isHeld } = await open( `?sb=${ CODE }`, { seen: true } );
		assert.equal( window.location.search, '' );
		assert.deepEqual( lookups, [] );
		assert.equal( isHeld, false );
	} );

	for ( const [ name, lookUp ] of [
		[ 'there is no invitation', () => ( { eligible: false } ) ],
		[
			'the lookup fails',
			() => {
				throw new Error( 'offline' );
			},
		],
	] ) {
		it( `releases the popup when ${ name }`, async () => {
			const { scripts, modal, isHeld } = await open( `?sb=${ CODE }`, { lookUp } );
			assert.deepEqual( scripts, [] );
			assert.equal( modal, null );
			assert.equal( isHeld, false );
		} );
	}
} );
