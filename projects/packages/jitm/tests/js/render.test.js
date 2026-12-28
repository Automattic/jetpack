let mockEnvelope;

jest.mock( '@wordpress/dom-ready', () => callback => callback(), { virtual: true } );
jest.mock( '@wordpress/url', () => ( { addQueryArgs: path => path } ), { virtual: true } );
jest.mock( '@wordpress/api-fetch', () => () => Promise.resolve( [ mockEnvelope ] ), {
	virtual: true,
} );

const run = "document.title='ran'";
const hostile = {
	id: 'x" onclick="' + run,
	feature_class: 'x" onclick="' + run,
	message_path: 'x" onclick="' + run,
	jitm_stats_url: 'x" onclick="' + run,
	url: 'javascript:' + run,
	activate_module: 'x" onclick="' + run,
	module_settings_link: 'javascript:' + run,
	is_dismissible: true,
	content: {
		classes: 'a" onmouseover="' + run,
		icon: `<img src=x onerror="${ run }"><svg id="jitm-banner__settings" onload="${ run }"><a href="javascript:${ run }"><text>x</text></a><style>@import url(https://example.com/x.css);</style><style>.a{fill:url(x)}</style><style>ur<script>x</script>l(x)</style></svg>`,
		message: `Title<img src=x onerror="${ run }"><script>${ run }</script><constructor>!</constructor>`,
		description: `Desc<iframe srcdoc="<script>${ run }</script>"></iframe><a href=" javascript:${ run }" onclick="${ run }">link</a><a class="thickbox" href="https://example.com/">box</a><span class="thickbox">box</span>`,
		list: [ { item: `Item<img src=x onerror="${ run }">`, url: 'javascript:' + run } ],
	},
	CTA: {
		message: `Go" onfocus="${ run }<img src=x onerror="${ run }">`,
		link: 'JaVaScRiPt:' + run,
	},
};

const loadCard = async envelope => {
	mockEnvelope = envelope;
	document.body.innerHTML =
		'<div class="jetpack-jitm-message" data-message-path="wp:x:admin_notices" data-query="" data-redirect=""></div><div id="jp-admin-notices"></div>';
	jest.isolateModules( () => require( '../../src/js/jetpack-jitm.js' ) );
	await new Promise( resolve => setTimeout( resolve, 0 ) );
	return document.querySelector( '.jitm-card' );
};

beforeEach( () => {
	window.jitm_config = {
		activate_module_text: 'Activate',
		settings_module_text: 'Settings',
	};
} );

it( 'renders markup from the JITM response as inert content', async () => {
	const card = await loadCard( hostile );

	expect( card ).not.toBeNull();
	const elements = [ card, ...card.querySelectorAll( '*' ) ];
	const handlers = elements.flatMap( el =>
		Array.from( el.attributes, a => a.name ).filter( name => name.startsWith( 'on' ) )
	);
	expect( handlers ).toEqual( [] );
	expect( card.querySelectorAll( 'img, script, iframe, style, text' ) ).toHaveLength( 0 );
	const hrefs = elements.map( el => el.getAttribute( 'href' ) ).filter( Boolean );
	expect( hrefs.filter( href => /script:/i.test( href ) ) ).toEqual( [] );
	expect( card.querySelector( '.jitm-banner__title' ) ).toHaveTextContent( 'Title!' );
	expect( card.querySelector( 'svg#jitm-banner__settings' ) ).toBeNull();
	expect( card.querySelectorAll( '.thickbox' ) ).toHaveLength( 0 );
} );

it( 'keeps the formatting, links and icon a JITM legitimately carries', async () => {
	const card = await loadCard( {
		id: 'promo',
		feature_class: 'backup',
		message_path: 'wp:x:admin_notices',
		url: 'https://jetpack.com/redirect/?source=jitm-promo',
		activate_module: null,
		is_dismissible: true,
		content: {
			classes: 'promo-one promo-two',
			icon: '<div class="jp-emblem"><svg class="jitm-jp-logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><style>.st0{fill:#069e08;clip-path:url(#SVGID_2_);}</style><defs><polygon id="SVGID_1_" points="0,0 1,1"/><clipPath id="SVGID_2_"><use xlink:href="#SVGID_1_" overflow="visible"/></clipPath></defs><path class="st0" d="M16,0z"/></svg></div>',
			message: 'Back up <strong>everything</strong> &amp; more',
			description:
				'See <a href="https://jetpack.com/support/" target="_blank">the guide</a>.<ul><li>One</li></ul>',
			list: [ { item: 'Daily backups', url: 'https://jetpack.com/backup/' } ],
		},
		CTA: {
			message: 'Upgrade &amp; save',
			link: 'https://jetpack.com/upgrade/?a=1&#038;b=2',
			newWindow: true,
			primary: true,
		},
	} );

	expect( card ).toHaveClass( 'jitm-card', 'has-call-to-action', 'promo-one', 'promo-two' );
	expect( card.querySelector( '.jitm-banner__title' ).innerHTML ).toBe(
		'Back up <strong>everything</strong> &amp; more'
	);
	expect( card.querySelector( '.jitm-banner__description a' ) ).toHaveAttribute(
		'href',
		'https://jetpack.com/support/'
	);
	expect( card.querySelector( '.jitm-banner__description a' ) ).toHaveAttribute(
		'rel',
		'noopener noreferrer'
	);
	expect( card.querySelector( '.jitm-banner__description ul li' ) ).toHaveTextContent( 'One' );
	expect( card.querySelector( '.banner__list a' ) ).toHaveAttribute(
		'href',
		'https://jetpack.com/backup/'
	);
	expect( card.querySelector( '.banner__list a' ) ).toHaveTextContent( 'Daily backups' );
	const cta = card.querySelector( '.jitm-banner__action a' );
	expect( cta ).toHaveAttribute( 'href', 'https://jetpack.com/upgrade/?a=1&b=2' );
	expect( cta ).toHaveAttribute( 'title', 'Upgrade & save' );
	expect( cta ).toHaveAttribute( 'target', '_blank' );
	expect( cta ).toHaveAttribute( 'data-jptracks-prop', 'jitm-promo' );
	const icon = card.querySelector( '.jitm-banner__icon-plan svg.jitm-jp-logo' );
	expect( icon.namespaceURI ).toBe( 'http://www.w3.org/2000/svg' );
	expect( icon.querySelector( 'style' ) ).toHaveTextContent(
		'.st0{fill:#069e08;clip-path:url(#SVGID_2_);}'
	);
	expect( icon.querySelector( 'clipPath#SVGID_2_ use' ) ).toHaveAttribute(
		'xlink:href',
		'#SVGID_1_'
	);
	expect( icon.querySelector( 'path' ) ).toHaveAttribute( 'd', 'M16,0z' );
	expect( icon.querySelector( 'defs polygon' ) ).toHaveAttribute( 'id', 'SVGID_1_' );
	expect( card.querySelector( '.jitm-banner__dismiss' ) ).not.toBeNull();
} );

it( 'decodes the escaped CTA and list link URLs from the JITM response', async () => {
	const card = await loadCard( {
		id: 'promo',
		message_path: 'wp:x:admin_notices',
		activate_module: null,
		content: {
			message: 'Hi',
			description: 'More',
			list: [ { item: 'Item', url: 'https://jetpack.com/item/?a=1&amp;currency=usd' } ],
		},
		CTA: { message: 'Go', link: 'https://jetpack.com/upgrade/?a=1&amp;currency=usd' },
	} );

	expect( card.querySelector( '.jitm-banner__action a' ) ).toHaveAttribute(
		'href',
		'https://jetpack.com/upgrade/?a=1&currency=usd'
	);
	expect( card.querySelector( '.banner__list a' ) ).toHaveAttribute(
		'href',
		'https://jetpack.com/item/?a=1&currency=usd'
	);
} );

it( 'keeps the module slug from the JITM response inside the module activation route', async () => {
	window.jitm_config.api_root = 'https://example.org/wp-json/';
	// jsdom has no fetch to spy on.
	// eslint-disable-next-line jest/prefer-spy-on
	window.fetch = jest.fn( () => new Promise( () => {} ) );
	const card = await loadCard( {
		...hostile,
		activate_module: '../../wp/v2/users/1?x=',
		CTA: {},
	} );

	card.querySelector( '#jitm-banner__activate a' ).click();

	expect( window.fetch.mock.calls[ 0 ][ 0 ] ).toBe(
		'https://example.org/wp-json/jetpack/v4/module/..%2F..%2Fwp%2Fv2%2Fusers%2F1%3Fx%3D/active'
	);
} );
