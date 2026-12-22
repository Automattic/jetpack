const SVG_NS = 'http://www.w3.org/2000/svg';

// Copy policies for markup from the JITM response: element name => attributes kept on it.
export const TEXT_MARKUP = {
	html: {
		a: [ 'href', 'target' ],
		b: [],
		br: [],
		code: [],
		em: [],
		i: [],
		li: [],
		ol: [],
		p: [],
		span: [],
		strong: [],
		ul: [],
	},
	svg: {},
};
const SVG_PRESENTATION = [
	'class',
	'clip-path',
	'clip-rule',
	'd',
	'enable-background',
	'fill',
	'fill-rule',
	'id',
	'opacity',
	'overflow',
	'stroke',
	'stroke-width',
	'style',
	'transform',
];
export const ICON_MARKUP = {
	html: { div: [ 'class' ], span: [ 'class' ] },
	svg: {
		circle: [ ...SVG_PRESENTATION, 'cx', 'cy', 'r' ],
		clipPath: [ 'id' ],
		defs: [],
		ellipse: [ ...SVG_PRESENTATION, 'cx', 'cy', 'rx', 'ry' ],
		g: SVG_PRESENTATION,
		line: [ ...SVG_PRESENTATION, 'x1', 'x2', 'y1', 'y2' ],
		path: SVG_PRESENTATION,
		polygon: [ ...SVG_PRESENTATION, 'points' ],
		polyline: [ ...SVG_PRESENTATION, 'points' ],
		rect: [ ...SVG_PRESENTATION, 'height', 'rx', 'ry', 'width', 'x', 'y' ],
		style: [],
		svg: [ ...SVG_PRESENTATION, 'height', 'version', 'viewBox', 'width', 'x', 'y' ],
		use: [ 'href', 'overflow', 'xlink:href' ],
	},
};

const isSafeUrl = function ( url ) {
	try {
		return [ 'http:', 'https:' ].includes( new URL( url, window.location.href ).protocol );
	} catch {
		return false;
	}
};

// Plain declarations only: no quotes, escapes, at-rules or url() other than a local #fragment.
const isSafeCss = function ( css ) {
	return /^[\w\s.#{}:;,%()-]*$/.test( css ) && ! /url\(\s*[^\s#]/i.test( css );
};

// SVG references stay inside the icon, ids keep the logos' SVGID_<n>_ shape, the rest gets the CSS check.
const isSafeAttribute = function ( name, value, isSvg ) {
	if ( isSvg ) {
		if ( 'id' === name ) {
			return /^SVGID_\d+_$/.test( value );
		}
		return name.endsWith( 'href' ) ? value.startsWith( '#' ) : isSafeCss( value );
	}
	if ( 'href' === name ) {
		return isSafeUrl( value );
	}
	return 'target' !== name || '_blank' === value;
};

// Rebuilds parsed nodes as new elements, so nothing outside the policy reaches the page.
const copyNodes = function ( from, to, policy ) {
	from.childNodes.forEach( function ( node ) {
		if ( node.nodeType === Node.TEXT_NODE ) {
			to.append( node.data );
			return;
		}
		if ( node.nodeType !== Node.ELEMENT_NODE ) {
			return;
		}
		const isSvg = node.namespaceURI === SVG_NS;
		const tags = isSvg ? policy.svg : policy.html;
		const allowed =
			Object.prototype.hasOwnProperty.call( tags, node.localName ) && tags[ node.localName ];
		if ( ! allowed ) {
			// Unknown wrappers keep their text; script and style bodies are code, not text.
			if ( ! [ 'script', 'style' ].includes( node.localName ) ) {
				copyNodes( node, to, policy );
			}
			return;
		}
		// Only a style made of text alone is checked as written; elements inside could splice it.
		if (
			'style' === node.localName &&
			( node.children.length || ! isSafeCss( node.textContent ) )
		) {
			return;
		}
		const copy = isSvg
			? document.createElementNS( SVG_NS, node.localName )
			: document.createElement( node.localName );
		allowed.forEach( function ( name ) {
			const value = node.getAttribute( name )?.trim();
			if ( undefined === value || ! isSafeAttribute( name, value, isSvg ) ) {
				return;
			}
			if ( 'xlink:href' === name ) {
				copy.setAttributeNS( 'http://www.w3.org/1999/xlink', name, value );
			} else {
				copy.setAttribute( name, value );
			}
		} );
		if ( copy.getAttribute( 'target' ) ) {
			copy.setAttribute( 'rel', 'noopener noreferrer' );
		}
		copyNodes( node, copy, policy );
		to.append( copy );
	} );
	return to;
};

/**
 * Parses markup in an inert document, where nothing loads or runs, then copies what the policy allows.
 *
 * @param {string} html   - Markup from the JITM response.
 * @param {object} policy - TEXT_MARKUP or ICON_MARKUP.
 * @return {DocumentFragment} New nodes, safe to insert.
 */
export const sanitizeMarkup = function ( html, policy = TEXT_MARKUP ) {
	const parsed = new DOMParser().parseFromString( '<body>' + ( html ?? '' ), 'text/html' );
	return copyNodes( parsed.body, document.createDocumentFragment(), policy );
};

/**
 * Decodes a value the way an HTML attribute value is decoded, since esc_url() and esc_attr() escape them.
 *
 * @param {string} text - Escaped value.
 * @return {string} Decoded value.
 */
export const decodeAttributeValue = function ( text ) {
	if ( ! text.includes( '&' ) ) {
		return text;
	}
	const html = '<a title="' + text.replace( /"/g, '&quot;' ) + '">';
	return new DOMParser()
		.parseFromString( html, 'text/html' )
		.querySelector( 'a' )
		.getAttribute( 'title' );
};

/**
 * Keeps http(s) and relative URLs.
 *
 * @param {string} url - URL as the JITM response gives it.
 * @return {string} The URL, or '#' when it is not http(s) or relative.
 */
export const safeUrl = function ( url ) {
	return url && isSafeUrl( decodeAttributeValue( String( url ) ) ) ? url : '#';
};
