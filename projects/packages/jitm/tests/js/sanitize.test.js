import { ICON_MARKUP, decodeAttributeValue, safeUrl, sanitizeMarkup } from '../../src/js/sanitize';

const toHtml = fragment => {
	const container = document.createElement( 'div' );
	container.append( fragment );
	return container.innerHTML;
};

describe( 'sanitizeMarkup', () => {
	it.each( [
		[
			'keeps allowed formatting',
			'<p><strong>a</strong> <em>b</em> <code>c</code><br></p><ul><li>d</li></ul>',
			'<p><strong>a</strong> <em>b</em> <code>c</code><br></p><ul><li>d</li></ul>',
		],
		[
			'unwraps unknown elements but keeps their text',
			'<blink>Hi</blink> <div><u>there</u></div><constructor>!</constructor>',
			'Hi there!',
		],
		[ 'drops elements whose body is code', 'a<script>x()</script><style>p{}</style>b', 'ab' ],
		[
			'drops elements that load or embed content',
			'a<img src="x" onerror="x()"><iframe srcdoc="<script>x()</script>"></iframe>b',
			'ab',
		],
		[
			'keeps only href and target on links, and adds rel to new-tab links',
			'<a href="https://example.com/" target="_blank" class="thickbox" onclick="x()" style="color:red">l</a>',
			'<a href="https://example.com/" target="_blank" rel="noopener noreferrer">l</a>',
		],
		[
			'keeps relative links',
			'<a href="/wp-admin/admin.php?page=jetpack">l</a>',
			'<a href="/wp-admin/admin.php?page=jetpack">l</a>',
		],
		[ 'drops a target other than _blank', '<a target="_top">l</a>', '<a>l</a>' ],
		[ 'drops all attributes on spans', '<span class="thickbox" id="x">s</span>', '<span>s</span>' ],
	] )( '%s', ( _, html, expected ) => {
		expect( toHtml( sanitizeMarkup( html ) ) ).toBe( expected );
	} );

	it.each( [ 'javascript:x()', ' JaVaScRiPt:x()', 'java&#115;cript:x()', 'data:text/html,x' ] )(
		'drops the link URL %s',
		href => {
			expect( toHtml( sanitizeMarkup( `<a href="${ href }">l</a>` ) ) ).toBe( '<a>l</a>' );
		}
	);

	it( 'allows no SVG in text markup', () => {
		expect( toHtml( sanitizeMarkup( '<svg><path d="M0"></path></svg>t' ) ) ).toBe( 't' );
	} );

	it( 'treats a missing value as empty', () => {
		expect( toHtml( sanitizeMarkup( undefined ) ) ).toBe( '' );
	} );
} );

describe( 'sanitizeMarkup with the icon policy', () => {
	const icon = svg => sanitizeMarkup( `<svg>${ svg }</svg>`, ICON_MARKUP ).firstChild;

	it( 'keeps the SVG shapes, local references and styles the server icons use', () => {
		const svg = icon(
			'<style>.st0{fill:#069e08;clip-path:url(#SVGID_2_);}</style><defs><polygon id="SVGID_1_" points="0,0 1,1"/><clipPath id="SVGID_2_"><use xlink:href="#SVGID_1_" overflow="visible"/></clipPath></defs><path class="st0" d="M16,0z"/>'
		);

		expect( svg.namespaceURI ).toBe( 'http://www.w3.org/2000/svg' );
		expect( svg.querySelector( 'style' ) ).toHaveTextContent(
			'.st0{fill:#069e08;clip-path:url(#SVGID_2_);}'
		);
		expect( svg.querySelector( 'polygon' ) ).toHaveAttribute( 'id', 'SVGID_1_' );
		expect( svg.querySelector( 'clipPath#SVGID_2_ use' ) ).toHaveAttribute(
			'xlink:href',
			'#SVGID_1_'
		);
		expect( svg.querySelector( 'path' ) ).toHaveAttribute( 'class', 'st0' );
	} );

	it.each( [
		[ 'an external stylesheet', '<style>@import url(https://example.com/x.css);</style>' ],
		[ 'an external url() in a style', '<style>.a{fill:url(https://example.com/x)}</style>' ],
		[ 'a style built around a child element', '<style>ur<script>x</script>l(x)</style>' ],
		[ 'text drawn as SVG', '<text>x</text>' ],
	] )( 'drops %s', ( _, svg ) => {
		expect( icon( svg ).children ).toHaveLength( 0 );
	} );

	it.each( [
		[ 'an id outside the icon shape', '<path id="jitm-banner__settings" d="M0"/>', 'id' ],
		[ 'an external reference', '<use href="https://example.com/x.svg#a"/>', 'href' ],
		[ 'an event handler', '<path onclick="x()" d="M0"/>', 'onclick' ],
		[ 'an external url() in an attribute', '<path fill="url(https://example.com/x)"/>', 'fill' ],
	] )( 'drops %s', ( _, svg, attribute ) => {
		expect( icon( svg ).firstChild ).not.toHaveAttribute( attribute );
	} );
} );

describe( 'decodeAttributeValue', () => {
	it.each( [
		[ '?a=1&b=2', '?a=1&b=2' ],
		[ '?a=1&#038;b=2', '?a=1&b=2' ],
		[ '?a=1&amp;b=2', '?a=1&b=2' ],
		[ '?a=1&amp;currency=usd', '?a=1&currency=usd' ],
		[ '?a=1&currency=usd', '?a=1&currency=usd' ],
		[ 'a &quot;b&quot; "c" <d>', 'a "b" "c" <d>' ],
	] )( 'decodes %s as an HTML attribute value', ( value, expected ) => {
		expect( decodeAttributeValue( value ) ).toBe( expected );
	} );
} );

describe( 'safeUrl', () => {
	it.each( [
		'https://jetpack.com/upgrade/?a=1&#038;b=2',
		'http://example.com/',
		'/wp-admin/admin.php?page=jetpack',
	] )( 'keeps %s as given', url => {
		expect( safeUrl( url ) ).toBe( url );
	} );

	it.each( [ 'javascript:x()', 'java&#115;cript:x()', 'data:text/html,x', '', undefined ] )(
		'replaces %s with #',
		url => {
			expect( safeUrl( url ) ).toBe( '#' );
		}
	);
} );
