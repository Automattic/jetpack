import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import { JSDOM, VirtualConsole } from 'jsdom';

const SITE = 'https://example.com';
const APP = 'https://app.claudemcpcontent.com';
const TOKEN = 'abc.def.ghi';
const source = readFileSync( new URL( '../frame.js', import.meta.url ), 'utf8' );

/**
 * Runs frame.js in a page framed by a stand-in app.
 *
 * @param {object} options       - Page options.
 * @param {string} options.state - Token state the server reports.
 * @param {string} options.body  - Page markup.
 * @return {object} The page's document and location, what it posted and where it navigated, and a way to post to it.
 */
function frame( { state = 'valid', body = '' } = {} ) {
	const { window } = new JSDOM( `<!doctype html><body>${ body }</body>`, {
		url: `${ SITE }/?wpcom_view_token=${ TOKEN }`,
		runScripts: 'outside-only',
		virtualConsole: new VirtualConsole(),
	} );
	const posted = [];
	const assigned = [];
	const parent = { postMessage: ( message, to ) => posted.push( { ...message, to } ) };
	// jsdom's own window.parent and location.assign() can't be replaced, so the script gets stand-ins for both.
	const view = new Proxy( window, {
		get: ( target, key ) => {
			if ( key === 'parent' ) {
				return parent;
			}
			return typeof target[ key ] === 'function' ? target[ key ].bind( target ) : target[ key ];
		},
	} );
	const location = {
		get href() {
			return window.location.href;
		},
		get origin() {
			return window.location.origin;
		},
		get pathname() {
			return window.location.pathname;
		},
		get search() {
			return window.location.search;
		},
		assign: href => assigned.push( href ),
	};
	const config = {
		param: 'wpcom_view_token',
		state,
		expires: 1800000000,
		allowedHosts: [ "'self'", 'https://claude.ai', 'https://*.claudemcpcontent.com' ],
	};
	const script = source.replace( '/* wpcom-view-token-config */ {}', JSON.stringify( config ) );
	new window.Function( 'window', 'location', script )( view, location );

	const receive = ( origin, data ) => {
		const event = new window.Event( 'message' );
		Object.defineProperties( event, {
			source: { value: parent },
			origin: { value: origin },
			data: { value: { source: 'wpcom-view-host', ...data } },
		} );
		window.dispatchEvent( event );
	};
	const click = id =>
		window.document
			.getElementById( id )
			.dispatchEvent( new window.MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
	return { window, posted, assigned, receive, click };
}

describe( 'frame.js', () => {
	it( 'takes the token out of the address and never posts it', () => {
		const { window, posted, receive } = frame();
		receive( APP, { type: 'init' } );
		assert.equal( window.location.href, `${ SITE }/` );
		assert.deepEqual(
			posted.map( message => [ message.type, message.to ] ),
			[
				[ 'ready', '*' ],
				[ 'page', APP ],
			]
		);
		assert.ok( ! JSON.stringify( posted ).includes( TOKEN ) );
	} );

	it( 'pins only a host on the list, and only the first', () => {
		const { posted, assigned, receive } = frame();
		receive( 'https://evilclaudemcpcontent.com', { type: 'init' } );
		receive( 'https://claude.ai.evil.example', { type: 'init' } );
		receive( 'http://app.claudemcpcontent.com', { type: 'init' } );
		assert.deepEqual(
			posted.map( message => message.to ),
			[ '*' ]
		);
		receive( APP, { type: 'init' } );
		receive( 'https://claude.ai', { type: 'init' } );
		receive( 'https://claude.ai', { type: 'reload' } );
		assert.deepEqual( assigned, [] );
		assert.deepEqual(
			posted.map( message => message.to ),
			[ '*', APP ]
		);
	} );

	it( 'keeps the token on a link to the site, without writing it into the page', () => {
		const { window, assigned, click } = frame( {
			body: '<a id="link" href="/about/">About</a><a id="index" href="/index.php?p=1">Post</a>',
		} );
		click( 'link' );
		click( 'index' );
		assert.deepEqual( assigned, [
			`${ SITE }/about/?wpcom_view_token=${ TOKEN }`,
			`${ SITE }/index.php?p=1&wpcom_view_token=${ TOKEN }`,
		] );
		assert.ok( ! window.document.documentElement.outerHTML.includes( TOKEN ) );
	} );

	it( 'leaves a jump within the page to the browser, an empty fragment included', () => {
		const { assigned, click } = frame( {
			body: '<a id="empty" href="#">Top</a><a id="named" href="#top">Top</a>',
		} );
		click( 'empty' );
		click( 'named' );
		assert.deepEqual( assigned, [] );
	} );

	it( 'submits a padded method as GET, as the browser does', () => {
		const { window } = frame( {
			body:
				'<form id="padded" method=" post " action="/search/"></form>' +
				'<form id="post" method="POST" action="/search/"></form>',
		} );
		const submit = id => {
			const form = window.document.getElementById( id );
			form.dispatchEvent( new window.Event( 'submit', { bubbles: true, cancelable: true } ) );
			return form;
		};
		const padded = submit( 'padded' );
		assert.equal( padded.querySelector( 'input[name="wpcom_view_token"]' ).value, TOKEN );
		assert.equal( padded.getAttribute( 'action' ), '/search/' );
		const post = submit( 'post' );
		assert.equal( post.querySelector( 'input' ), null );
		assert.equal( post.getAttribute( 'action' ), `${ SITE }/search/?wpcom_view_token=${ TOKEN }` );
	} );

	it( 'puts a renewed token on later links, and ignores one that is not a JWT', () => {
		const { assigned, receive, click } = frame( { body: '<a id="link" href="/about/">About</a>' } );
		receive( APP, { type: 'init' } );
		receive( APP, { type: 'renew', token: 'not-a-jwt' } );
		receive( APP, { type: 'renew', token: 'new.jwt.sig' } );
		receive( APP, { type: 'renew', token: 'two.parts' } );
		click( 'link' );
		assert.deepEqual( assigned, [ `${ SITE }/about/?wpcom_view_token=new.jwt.sig` ] );
	} );

	it( 'hands the app a link to another site, to wp-admin, to a PHP file or to a new tab, without the token', () => {
		const { posted, assigned, receive, click } = frame( {
			body:
				`<a id="out" href="https://other.example/?wpcom_view_token=${ TOKEN }&to=${ TOKEN }">Out</a>` +
				'<a id="admin" href="/wp-admin/">Admin</a>' +
				'<a id="php" href="/wp-content/plugins/x/go.php">Plugin</a>' +
				'<a id="plugin-index" href="/wp-content/plugins/x/index.php">Plugin index</a>' +
				'<a id="tab" href="/about/" target="_blank">Tab</a>',
		} );
		receive( APP, { type: 'init' } );
		[ 'out', 'admin', 'php', 'plugin-index', 'tab' ].forEach( click );
		assert.deepEqual( assigned, [] );
		assert.deepEqual(
			posted.filter( message => message.type === 'open-link' ).map( message => message.url ),
			[
				'https://other.example/',
				`${ SITE }/wp-admin/`,
				`${ SITE }/wp-content/plugins/x/go.php`,
				`${ SITE }/wp-content/plugins/x/index.php`,
				`${ SITE }/about/`,
			]
		);
	} );

	it( "lets the page's own click handlers run first, and respects their cancel", () => {
		const { window, posted, assigned, receive, click } = frame( {
			body:
				'<a id="out" href="https://other.example/">Out</a>' +
				'<a id="box" href="https://cdn.example/photo.jpg">Photo</a>' +
				'<a id="link" href="/about/">About</a>',
		} );
		const seen = [];
		window.document.body.addEventListener( 'click', event => {
			seen.push( event.target.id );
			if ( event.target.id === 'box' ) {
				event.preventDefault();
			}
		} );
		receive( APP, { type: 'init' } );
		[ 'out', 'box', 'link' ].forEach( click );
		assert.deepEqual( seen, [ 'out', 'box', 'link' ] );
		assert.deepEqual(
			posted.filter( message => message.type === 'open-link' ).map( message => message.url ),
			[ 'https://other.example/' ]
		);
		assert.deepEqual( assigned, [ `${ SITE }/about/?wpcom_view_token=${ TOKEN }` ] );
	} );

	it( 'only tells the app about a refused token', () => {
		const { posted, assigned, receive, click } = frame( {
			state: 'expired',
			body: '<a id="link" href="/about/">About</a>',
		} );
		assert.deepEqual( posted, [] );
		receive( APP, { type: 'init' } );
		receive( APP, { type: 'reload' } );
		click( 'link' );
		assert.deepEqual( assigned, [] );
		assert.deepEqual( posted, [
			{
				source: 'wpcom-view',
				type: 'token-invalid',
				reason: 'expired',
				url: `${ SITE }/`,
				to: APP,
			},
		] );
	} );
} );
