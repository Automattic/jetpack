/**
 * Write — block serialization and structure normalization helpers.
 *
 * Pure DOM module with no Interactivity API or editor state dependencies.
 */

const ELEMENT_NODE = 1;
const TEXT_NODE = 3;

// Every HTML element that auto-closes <p> on parse so ensureBlockStructure()
// never nests a block element inside a <p> alongside sibling text nodes.
export const BLOCK_TAGS =
	/^(ADDRESS|ARTICLE|ASIDE|BLOCKQUOTE|CENTER|DD|DETAILS|DIALOG|DIR|DIV|DL|DT|FIELDSET|FIGCAPTION|FIGURE|FOOTER|FORM|H[1-6]|HEADER|HGROUP|HR|LI|LISTING|MAIN|MENU|NAV|OL|P|PLAINTEXT|PRE|SEARCH|SECTION|SUMMARY|TABLE|UL|XMP)$/;

// Rawtext and non-content elements whose innerHTML is unescaped or non-body markup.
const NON_CONTENT_SELECTOR =
	'head,link,meta,noembed,noframes,noscript,plaintext,script,style,template,title,xmp';

/**
 * Escape a string for safe interpolation into HTML text content.
 *
 * @param {string} str - Raw text value.
 * @return {string} HTML-safe text string.
 */
export function escapeHtml( str ) {
	return String( str ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
}

/**
 * Serialize block attributes for a WordPress block comment, matching
 * `@wordpress/blocks`'s `serializeAttributes` escaping.
 *
 * @param {object} attrs - Block attribute object.
 * @return {string} Escaped JSON string.
 */
export function serializeBlockAttrs( attrs ) {
	return JSON.stringify( attrs )
		.replaceAll( '\\\\', '\\u005c' )
		.replaceAll( '--', '\\u002d\\u002d' )
		.replaceAll( '<', '\\u003c' )
		.replaceAll( '>', '\\u003e' )
		.replaceAll( '&', '\\u0026' )
		.replaceAll( '\\"', '\\u0022' );
}

/**
 * Validate a YouTube or Vimeo embed iframe `src` and return its canonical
 * watch URL and provider slug, or null for any other URL.
 *
 * @param {string} src - The iframe `src` attribute value.
 * @return {{ url: string, provider: 'youtube'|'vimeo' }|null} Canonical embed info or null.
 */
export function parseEmbedIframeSrc( src ) {
	if ( typeof src !== 'string' ) return null;
	const trimmed = src.trim();
	const ytMatch = trimmed.match(
		/^https?:\/\/(?:www\.)?youtube(?:-nocookie)?\.com\/embed\/([a-zA-Z0-9_-]{11})(?:[?#].*)?$/
	);
	if ( ytMatch ) {
		return { url: 'https://www.youtube.com/watch?v=' + ytMatch[ 1 ], provider: 'youtube' };
	}
	const vimeoMatch = trimmed.match( /^https?:\/\/player\.vimeo\.com\/video\/(\d+)(?:[?#].*)?$/ );
	return vimeoMatch ? { url: 'https://vimeo.com/' + vimeoMatch[ 1 ], provider: 'vimeo' } : null;
}

const hasBlockDescendant = el =>
	Array.from( el.querySelectorAll( '*' ) ).some( child => BLOCK_TAGS.test( child.tagName ) );

/**
 * Return true if the node is a plain alignment <div> convertible to <p>.
 * Skips divs with classes or block-level descendants so we never nest blocks in <p>.
 *
 * @param {Node} node - The DOM node to check.
 * @return {boolean} True when the node is a convertible alignment <div>.
 */
export function isAlignmentDiv( node ) {
	return (
		node.nodeType === ELEMENT_NODE &&
		node.tagName === 'DIV' &&
		node.classList.length === 0 &&
		! hasBlockDescendant( node )
	);
}

/**
 * Replace top-level alignment <div>s with <p>, moving child nodes directly.
 *
 * @param {HTMLElement} content - The editor content root.
 */
export function cleanupAlignmentDivsIn( content ) {
	if ( ! content ) return;
	const doc = content.ownerDocument;
	content.querySelectorAll( ':scope > div' ).forEach( div => {
		if ( ! isAlignmentDiv( div ) ) return;
		const p = doc.createElement( 'p' );
		if ( div.style.textAlign ) p.style.textAlign = div.style.textAlign;
		p.append( ...div.childNodes );
		div.replaceWith( p );
	} );
}

/**
 * Wrap runs of consecutive non-block nodes in <p>, keeping block elements separate.
 *
 * @param {HTMLElement} content - The editor content root.
 */
export function wrapOrphanNodes( content ) {
	const doc = content.ownerDocument;
	let run = [];
	const flush = before => {
		if ( ! run.length ) return;
		const hasContent = run.some(
			n => n.nodeType === ELEMENT_NODE || ( n.textContent && n.textContent.trim() )
		);
		if ( hasContent ) {
			const p = doc.createElement( 'p' );
			content.insertBefore( p, before );
			run.forEach( n => p.appendChild( n ) );
		} else {
			run.forEach( n => n.remove() );
		}
		run = [];
	};

	[ ...content.childNodes ].forEach( node => {
		if ( node.nodeType === ELEMENT_NODE && BLOCK_TAGS.test( node.tagName ) ) flush( node );
		else run.push( node );
	} );
	flush( null );
}

/**
 * Normalize inline color markup (font/mark/span) to Gutenberg <mark> format. A color nested in another stays a span, so it keeps its own color and no <mark> nests in a <mark> (the load-time mark-to-span regex stops at the first </mark>).
 *
 * @param {HTMLElement} container - Container to normalize in place.
 * @param {Function}    rgbToHex  - RGB-to-hex color converter.
 */
export function normalizeColorMarkup( container, rgbToHex ) {
	const doc = container.ownerDocument;
	container.querySelectorAll( 'font[color]' ).forEach( font => {
		const color = font.getAttribute( 'color' );
		const span = doc.createElement( 'span' );
		if ( color && color.toLowerCase() !== '#1a1a1a' ) span.style.color = color;
		span.append( ...font.childNodes );
		font.replaceWith( span );
	} );
	container.querySelectorAll( 'mark.has-inline-color' ).forEach( mark => {
		const span = doc.createElement( 'span' );
		if ( mark.style.color ) span.style.color = mark.style.color;
		span.append( ...mark.childNodes );
		mark.replaceWith( span );
	} );
	container.querySelectorAll( 'span' ).forEach( span => {
		const color = span.style.color;
		if ( ! color ) return;
		if ( span.parentElement?.closest( 'mark.has-inline-color' ) ) return;
		if ( color === '#1a1a1a' || color === 'rgb(26, 26, 26)' ) {
			span.replaceWith( ...span.childNodes );
			return;
		}
		const mark = doc.createElement( 'mark' );
		mark.className = 'has-inline-color';
		// Raw string avoids CSS OM normalizing hex back to rgb(); rgba(0, 0, 0, 0) is Gutenberg's transparent sentinel.
		mark.setAttribute( 'style', 'background-color:rgba(0, 0, 0, 0);color:' + rgbToHex( color ) );
		mark.append( ...span.childNodes );
		span.style.color = '';
		if ( span.getAttribute( 'style' )?.trim() ) span.appendChild( mark );
		else span.replaceWith( mark );
	} );
}

/**
 * Normalize legacy inline formatting tags (<b>/<i>/<strike>/<u>) to Gutenberg formats.
 *
 * @param {HTMLElement} container - Container to normalize in place.
 */
export function normalizeFormattingTags( container ) {
	const doc = container.ownerDocument;
	for ( const [ from, to ] of [
		[ 'b', 'strong' ],
		[ 'i', 'em' ],
		[ 'strike', 's' ],
	] ) {
		container.querySelectorAll( from ).forEach( oldEl => {
			const newEl = doc.createElement( to );
			newEl.append( ...oldEl.childNodes );
			oldEl.replaceWith( newEl );
		} );
	}
	container.querySelectorAll( 'u' ).forEach( u => {
		const span = doc.createElement( 'span' );
		span.style.textDecoration = 'underline';
		span.append( ...u.childNodes );
		u.replaceWith( span );
	} );
}

/**
 * Serialize a <ul>/<ol> as core/list block markup, recursing into nested and sibling sublists.
 *
 * @param {Element}  listEl   - A <ul> or <ol> element.
 * @param {Function} wrapText - Optional wrapper applied to each item's inline HTML.
 * @return {string} Serialized core/list block markup.
 */
export function serializeList( listEl, wrapText = s => s ) {
	// Attach both nested and sibling-shaped sublists (from execCommand('indent')) to their preceding <li>.
	const items = [];
	const collect = el => {
		for ( const child of el.children ) {
			const childTag = child.tagName.toLowerCase();
			if ( childTag === 'li' ) items.push( { li: child, sublists: [] } );
			else if ( childTag === 'ul' || childTag === 'ol' ) {
				if ( items.length ) items[ items.length - 1 ].sublists.push( child );
				else collect( child );
			}
		}
	};
	collect( listEl );

	const listItems = items.length
		? items
				.map( ( { li, sublists } ) => {
					const clone = li.cloneNode( true );
					const nested = [];
					for ( const child of Array.from( clone.children ) ) {
						const childTag = child.tagName.toLowerCase();
						if ( childTag === 'ul' || childTag === 'ol' ) {
							nested.push( child );
							child.remove();
						}
					}
					const rawText = clone.innerHTML.trim().replace( /^<br\s*\/?>$/, '' );
					const text = rawText ? wrapText( rawText ) : '';
					const inner = [ ...nested, ...sublists ]
						.map( sub => serializeList( sub, wrapText ) )
						.join( '' );
					return `<!-- wp:list-item -->\n<li>${ text }${ inner }</li>\n<!-- /wp:list-item -->`;
				} )
				.join( '\n\n' )
		: '<!-- wp:list-item -->\n<li></li>\n<!-- /wp:list-item -->';

	const ordered = listEl.tagName.toLowerCase() === 'ol';
	const listTag = ordered ? 'ol' : 'ul';
	const attrs = ordered ? ' {"ordered":true}' : '';
	return `<!-- wp:list${ attrs } -->\n<${ listTag } class="wp-block-list">${ listItems }</${ listTag }>\n<!-- /wp:list -->`;
}

/**
 * Convert a DOM container (cloned directly, without re-parsing innerHTML)
 * into WordPress block markup.
 *
 * @param {Element} source  - DOM container from contenteditable.
 * @param {object}  helpers - Shared helper functions.
 * @return {string} Serialized Gutenberg block markup.
 */
export function convertToBlocks( source, helpers ) {
	if ( ! source || typeof source.cloneNode !== 'function' ) return '';

	const { escapeAttr, rgbToHex, imageSizeSlugs, getMediaIdFromImg } = helpers;
	const tmp = source.cloneNode( true );

	tmp.querySelectorAll( NON_CONTENT_SELECTOR ).forEach( el => el.remove() );
	tmp.querySelectorAll( 'iframe' ).forEach( iframe => {
		if ( ! iframe.closest( 'figure' ) || iframe.closest( 'table, pre' ) ) iframe.remove();
	} );

	normalizeColorMarkup( tmp, rgbToHex );
	normalizeFormattingTags( tmp );

	const blocks = [];

	const wrapHtml = ( html, wrappers ) =>
		wrappers.reduceRight( ( acc, wrapper ) => {
			const shell = wrapper.cloneNode( false ).outerHTML;
			const closeIdx = shell.lastIndexOf( '</' );
			return closeIdx === -1 ? acc : shell.slice( 0, closeIdx ) + acc + shell.slice( closeIdx );
		}, html );

	const pushParagraph = ( html, align ) => {
		const isLcrAlign = align && [ 'left', 'center', 'right' ].includes( align );
		let pAlignJson = '';
		let pAttrs = '';
		if ( isLcrAlign ) {
			pAlignJson = ` {"align":"${ align }"}`;
			pAttrs = ` style="text-align:${ align }"`;
		} else if ( align === 'justify' ) {
			pAlignJson =
				' {"align":"justify","className":"has-text-align-justify","style":{"typography":{"textAlign":"justify"}}}';
			pAttrs = ' class="has-text-align-justify" style="text-align:justify"';
		}
		blocks.push(
			`<!-- wp:paragraph${ pAlignJson } -->\n<p${ pAttrs }>${ html }</p>\n<!-- /wp:paragraph -->`
		);
	};

	const serializeChildren = ( container, inheritedAlign, inlineWrappers ) => {
		const inlineParts = [];
		const flushInline = () => {
			if ( ! inlineParts.length ) return;
			const html = inlineParts
				.join( '' )
				.trim()
				.replace( /^<br\s*\/?>$/, '' );
			inlineParts.length = 0;
			if ( html ) pushParagraph( wrapHtml( html, inlineWrappers ), inheritedAlign );
		};

		for ( const node of container.childNodes ) {
			if ( node.nodeType === TEXT_NODE ) {
				if ( inlineParts.length || node.textContent.trim() ) {
					inlineParts.push( escapeHtml( node.textContent ) );
				}
				continue;
			}
			if ( node.nodeType !== ELEMENT_NODE ) continue;

			const tag = node.tagName.toLowerCase();
			const isBlock = BLOCK_TAGS.test( node.tagName );
			if ( ! isBlock && ! hasBlockDescendant( node ) ) {
				inlineParts.push( node.outerHTML );
				continue;
			}

			flushInline();

			const inner = node.innerHTML.trim().replace( /^<br\s*\/?>$/, '' );
			if (
				! inner &&
				! [ 'figure', 'img', 'hr', 'blockquote', 'ul', 'ol' ].includes( tag ) &&
				! /^h[1-6]$/.test( tag )
			) {
				continue;
			}

			const align = ( node.style && node.style.textAlign ) || inheritedAlign;
			const isLcrAlign = align && [ 'left', 'center', 'right' ].includes( align );

			if ( /^h[1-6]$/.test( tag ) ) {
				const level = parseInt( tag.charAt( 1 ), 10 );
				const hAlignAttr = isLcrAlign ? ` style="text-align:${ align }"` : '';
				const hAlignJson = isLcrAlign ? `,"align":"${ align }"` : '';
				blocks.push(
					`<!-- wp:heading {"level":${ level }${ hAlignJson }} -->\n<${ tag } class="wp-block-heading"${ hAlignAttr }>${ wrapHtml(
						inner,
						inlineWrappers
					) }</${ tag }>\n<!-- /wp:heading -->`
				);
			} else if ( tag === 'figure' && node.querySelector( 'iframe' ) ) {
				const embed = parseEmbedIframeSrc(
					node.querySelector( 'iframe' ).getAttribute( 'src' ) || ''
				);
				if ( ! embed ) continue;
				const embedAttrs = serializeBlockAttrs( {
					url: embed.url,
					type: 'video',
					providerNameSlug: embed.provider,
					responsive: true,
				} );
				blocks.push(
					`<!-- wp:embed ${ embedAttrs } -->\n<figure class="wp-block-embed is-type-video is-provider-${ embed.provider } wp-block-embed-${ embed.provider }"><div class="wp-block-embed__wrapper">\n${ escapeHtml(
						embed.url
					) }\n</div></figure>\n<!-- /wp:embed -->`
				);
			} else if ( tag === 'figure' && node.querySelector( 'img' ) ) {
				const img = node.querySelector( 'img' );
				const figcaption = node.querySelector( 'figcaption' );
				const captionHtml = figcaption
					? `<figcaption class="wp-element-caption">${ figcaption.innerHTML }</figcaption>`
					: '';
				const imageSizeSlug = imageSizeSlugs.find( s => node.classList.contains( 'size-' + s ) );
				let imageAlign = 'center';
				if ( node.classList.contains( 'alignleft' ) ) imageAlign = 'left';
				else if ( node.classList.contains( 'alignright' ) ) imageAlign = 'right';
				const mediaId = getMediaIdFromImg( img );
				const imageAttrs = {
					...( mediaId ? { id: mediaId } : {} ),
					...( imageSizeSlug ? { sizeSlug: imageSizeSlug } : {} ),
					align: imageAlign,
				};
				const figureClasses = [
					'wp-block-image',
					...( imageSizeSlug ? [ 'size-' + imageSizeSlug ] : [] ),
					'align' + imageAlign,
				];
				const imgWidth = img.getAttribute( 'width' );
				const imgHeight = img.getAttribute( 'height' );
				const imgAttrs =
					( mediaId ? ` class="wp-image-${ mediaId }"` : '' ) +
					( imgWidth ? ` width="${ escapeAttr( imgWidth ) }"` : '' ) +
					( imgHeight ? ` height="${ escapeAttr( imgHeight ) }"` : '' );
				blocks.push(
					`<!-- wp:image ${ serializeBlockAttrs(
						imageAttrs
					) } -->\n<figure class="${ figureClasses.join( ' ' ) }"><img src="${ escapeAttr(
						img.getAttribute( 'src' ) || ''
					) }" alt="${ escapeAttr( img.getAttribute( 'alt' ) || '' ) }"${ imgAttrs }/>${ captionHtml }</figure>\n<!-- /wp:image -->`
				);
			} else if ( tag === 'blockquote' ) {
				const citeEl = node.querySelector( 'cite' );
				const citationHtml = citeEl ? citeEl.innerHTML.trim().replace( /^<br\s*\/?>$/, '' ) : '';
				if ( citeEl ) citeEl.remove();
				while ( node.lastChild?.nodeType === ELEMENT_NODE && node.lastChild.tagName === 'BR' ) {
					node.lastChild.remove();
				}
				if ( inlineWrappers.length ) {
					node.querySelectorAll( ':scope > p' ).forEach( p => {
						const wrapped = inlineWrappers.reduceRight(
							( nodes, w ) => {
								const el = w.cloneNode( false );
								el.append( ...nodes );
								return [ el ];
							},
							[ ...p.childNodes ]
						);
						p.append( ...wrapped );
					} );
				}
				const bodyInner = node.innerHTML.trim().replace( /^<br\s*\/?>$/, '' );
				const quoteInner = bodyInner.startsWith( '<p' )
					? bodyInner
					: `<p>${ wrapHtml( bodyInner, inlineWrappers ) }</p>`;
				const hasQuoteAlign = align && [ 'center', 'right' ].includes( align );
				const quoteAlignAttr = hasQuoteAlign ? ` style="text-align:${ align }"` : '';
				const attrs = {
					...( hasQuoteAlign ? { align } : {} ),
					...( citationHtml ? { citation: citationHtml } : {} ),
				};
				const jsonAttr = Object.keys( attrs ).length ? ' ' + serializeBlockAttrs( attrs ) : '';
				const citeHtml = citationHtml ? `<cite>${ citationHtml }</cite>` : '';
				blocks.push(
					`<!-- wp:quote${ jsonAttr } -->\n<blockquote class="wp-block-quote"${ quoteAlignAttr }>${ quoteInner }${ citeHtml }</blockquote>\n<!-- /wp:quote -->`
				);
			} else if ( tag === 'ul' || tag === 'ol' ) {
				const wrapItem = inlineWrappers.length ? s => wrapHtml( s, inlineWrappers ) : undefined;
				blocks.push( serializeList( node, wrapItem ) );
			} else if ( tag === 'hr' ) {
				blocks.push(
					'<!-- wp:separator -->\n<hr class="wp-block-separator has-alpha-channel-opacity"/>\n<!-- /wp:separator -->'
				);
			} else if ( tag === 'table' || tag === 'pre' || node.querySelector( ':scope > table' ) ) {
				// No table/pre block in Write: save as freeform HTML (outerHTML re-escapes text, iframes dropped above).
				blocks.push( wrapHtml( node.outerHTML, inlineWrappers ) );
			} else if ( hasBlockDescendant( node ) ) {
				// Emit child blocks separately; carry non-block inline wrappers (e.g. <a>) down into them.
				const nextWrappers = isBlock ? inlineWrappers : [ ...inlineWrappers, node ];
				serializeChildren( node, align, nextWrappers );
			} else {
				pushParagraph( wrapHtml( inner, inlineWrappers ), align );
			}
		}

		flushInline();
	};

	serializeChildren( tmp, '', [] );

	return blocks.join( '\n\n' );
}
