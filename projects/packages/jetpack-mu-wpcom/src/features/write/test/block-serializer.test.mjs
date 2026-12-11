import assert from 'node:assert/strict';
import { beforeEach, describe, it } from 'node:test';
import { JSDOM } from 'jsdom';
import {
	cleanupAlignmentDivsIn,
	convertToBlocks,
	escapeHtml,
	isAlignmentDiv,
	parseEmbedIframeSrc,
	serializeBlockAttrs,
	wrapOrphanNodes,
} from '../block-serializer.js';
import { getMediaIdFromImg, IMAGE_SIZE_SLUGS } from '../image-format.js';
import { escapeAttr, rgbToHex } from '../text-helpers.js';

let document;

const helpers = {
	escapeAttr,
	rgbToHex,
	imageSizeSlugs: IMAGE_SIZE_SLUGS,
	getMediaIdFromImg,
};

beforeEach( () => {
	document = new JSDOM( '<!doctype html><div id="content"></div>' ).window.document;
} );

/**
 * Render markup into the editor content element.
 *
 * @param {string} html - Editor markup.
 * @return {HTMLElement} The content element.
 */
function render( html ) {
	const content = document.getElementById( 'content' );
	content.innerHTML = html;
	return content;
}

describe( 'serializer escaping and embed helpers', () => {
	it( 'escapes ampersands and angle brackets in HTML text without double-escaping', () => {
		assert.equal( escapeHtml( '<tag> & "text"' ), '&lt;tag&gt; &amp; "text"' );
		assert.equal( escapeHtml( '&lt;' ), '&amp;lt;' );
	} );

	it( 'escapes block comment JSON delimiters and markup characters', () => {
		assert.equal(
			serializeBlockAttrs( { text: 'a -- <b> & "c" \\"d' } ),
			'{"text":"a \\u002d\\u002d \\u003cb\\u003e \\u0026 \\u0022c\\u0022 \\u005c\\u0022d"}'
		);
	} );

	it( 'validates YouTube and Vimeo embed iframe URLs and rejects all others', () => {
		assert.deepEqual( parseEmbedIframeSrc( 'https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0' ), {
			url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
			provider: 'youtube',
		} );
		assert.deepEqual( parseEmbedIframeSrc( 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ' ), {
			url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
			provider: 'youtube',
		} );
		assert.deepEqual( parseEmbedIframeSrc( 'https://player.vimeo.com/video/123456789?h=abc' ), {
			url: 'https://vimeo.com/123456789',
			provider: 'vimeo',
		} );
		assert.equal( parseEmbedIframeSrc( 'https://untrusted.example/embed/123' ), null );
		assert.equal(
			parseEmbedIframeSrc( 'https://untrusted.example/youtube.com/embed/dQw4w9WgXcQ' ),
			null
		);
		assert.equal(
			parseEmbedIframeSrc( 'https://untrusted.example/?next=player.vimeo.com/video/123' ),
			null
		);
		assert.equal( parseEmbedIframeSrc( 'javascript:void(0)' ), null );
	} );
} );

describe( 'ensureBlockStructure normalization helpers', () => {
	it( 'keeps block-level elements separate from trailing text so entities are not nested inside paragraphs', () => {
		for ( const blockHtml of [
			'<pre>code</pre>',
			'<table><tbody><tr><td>cell</td></tr></tbody></table>',
			'<div class="custom">box</div>',
			'<section><p>part</p></section>',
		] ) {
			const content = render( `<p>intro</p>${ blockHtml }&lt;img src="x" data-probe="1"&gt;` );
			cleanupAlignmentDivsIn( content );
			wrapOrphanNodes( content );

			assert.equal( content.children.length, 3, `Expected 3 top-level blocks for ${ blockHtml }` );
			assert.equal( content.lastElementChild.tagName, 'P' );
			assert.equal( content.lastElementChild.textContent, '<img src="x" data-probe="1">' );
			assert.equal( content.lastElementChild.querySelector( 'img' ), null );
		}
	} );

	it( 'converts classless alignment divs without block descendants into paragraphs', () => {
		const content = render( '<div style="text-align: center;">centered</div>' );
		assert.equal( isAlignmentDiv( content.firstElementChild ), true );

		cleanupAlignmentDivsIn( content );

		assert.equal( content.firstElementChild.tagName, 'P' );
		assert.equal( content.firstElementChild.style.textAlign, 'center' );
		assert.equal( content.firstElementChild.textContent, 'centered' );
	} );

	it( 'does not convert a classless div containing block elements into a paragraph', () => {
		const content = render( '<div><pre>code</pre></div>&lt;img src="x" data-probe="1"&gt;' );
		assert.equal( isAlignmentDiv( content.firstElementChild ), false );

		cleanupAlignmentDivsIn( content );
		wrapOrphanNodes( content );

		assert.equal( content.firstElementChild.tagName, 'DIV' );
		assert.equal( content.lastElementChild.tagName, 'P' );
		assert.equal( content.lastElementChild.querySelector( 'img' ), null );
	} );
} );

describe( 'convertToBlocks escaping and DOM serialization', () => {
	it( 'escapes HTML characters in top-level text nodes', () => {
		const content = render( '' );
		content.appendChild( document.createTextNode( '<img src="x" data-probe="1"> & "quoted"' ) );

		const markup = convertToBlocks( content, helpers );

		assert.equal(
			markup,
			'<!-- wp:paragraph -->\n<p>&lt;img src="x" data-probe="1"&gt; &amp; "quoted"</p>\n<!-- /wp:paragraph -->'
		);
	} );

	it( 'preserves entity-encoded markup after pre, table, div, and section across normalize and save', () => {
		for ( const blockHtml of [
			'<pre>x</pre>',
			'<table><tbody><tr><td>x</td></tr></tbody></table>',
			'<div class="note">x</div>',
			'<div>x</div>',
			'<section>x</section>',
		] ) {
			const content = render( `<p>intro</p>\n${ blockHtml }&lt;img src="x" data-probe="1"&gt;` );
			cleanupAlignmentDivsIn( content );
			wrapOrphanNodes( content );

			const saved = convertToBlocks( content, helpers );

			assert.ok(
				saved.includes( '&lt;img src="x" data-probe="1"&gt;' ),
				`Expected entity-encoded text for ${ blockHtml }, got:\n${ saved }`
			);
			assert.equal(
				saved.includes( '<img' ),
				false,
				`Unexpected live <img> tag for ${ blockHtml }:\n${ saved }`
			);

			// Re-parsing and saving a second time must keep the text entity-encoded.
			const reloaded = render( saved );
			cleanupAlignmentDivsIn( reloaded );
			wrapOrphanNodes( reloaded );
			const resaved = convertToBlocks( reloaded, helpers );
			assert.equal( resaved.includes( '<img' ), false );
			assert.ok( resaved.includes( '&lt;img src="x" data-probe="1"&gt;' ) );
		}
	} );

	it( 'serializes an Element directly without re-parsing innerHTML or mutating the caller tree', () => {
		const content = render( '' );
		const p = document.createElement( 'p' );
		const pre = document.createElement( 'pre' );
		pre.textContent = 'x';
		p.appendChild( pre );
		p.appendChild( document.createTextNode( '<img src="x" data-probe="1">' ) );
		content.appendChild( p );

		const beforeHtml = content.innerHTML;
		const saved = convertToBlocks( content, helpers );

		assert.equal( content.innerHTML, beforeHtml );
		assert.equal(
			saved,
			'<!-- wp:paragraph -->\n<p>x</p>\n<!-- /wp:paragraph -->\n\n' +
				'<!-- wp:paragraph -->\n<p>&lt;img src="x" data-probe="1"&gt;</p>\n<!-- /wp:paragraph -->'
		);
	} );

	it( 'serializes block children of container elements as separate valid blocks', () => {
		const content = render(
			'<div style="text-align: center;"><p>first</p><p>second</p></div>' +
				'<section><p>inside section</p></section>'
		);
		cleanupAlignmentDivsIn( content );
		wrapOrphanNodes( content );

		const saved = convertToBlocks( content, helpers );

		assert.equal(
			saved,
			'<!-- wp:paragraph {"align":"center"} -->\n<p style="text-align:center">first</p>\n<!-- /wp:paragraph -->\n\n' +
				'<!-- wp:paragraph {"align":"center"} -->\n<p style="text-align:center">second</p>\n<!-- /wp:paragraph -->\n\n' +
				'<!-- wp:paragraph -->\n<p>inside section</p>\n<!-- /wp:paragraph -->'
		);
	} );

	it( 'drops rawtext and non-content elements instead of emitting unescaped innerHTML', () => {
		const content = render( '<p>safe</p>' );
		const style = document.createElement( 'style' );
		style.textContent = '<img src="x" data-probe="1">';
		const xmp = document.createElement( 'xmp' );
		xmp.textContent = '<img src="x" data-probe="2">';
		content.firstElementChild.appendChild( xmp );
		content.append( style );

		const saved = convertToBlocks( content, helpers );

		assert.equal( saved, '<!-- wp:paragraph -->\n<p>safe</p>\n<!-- /wp:paragraph -->' );
	} );
} );

describe( 'convertToBlocks embeds', () => {
	it( 'round-trips valid YouTube and Vimeo embeds', () => {
		const content = render(
			'<figure><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe></figure>' +
				'<figure><iframe src="https://player.vimeo.com/video/123456789"></iframe></figure>'
		);

		const saved = convertToBlocks( content, helpers );

		assert.equal(
			saved,
			'<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube","responsive":true} -->\n' +
				'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">\n' +
				'https://www.youtube.com/watch?v=dQw4w9WgXcQ\n' +
				'</div></figure>\n' +
				'<!-- /wp:embed -->\n\n' +
				'<!-- wp:embed {"url":"https://vimeo.com/123456789","type":"video","providerNameSlug":"vimeo","responsive":true} -->\n' +
				'<figure class="wp-block-embed is-type-video is-provider-vimeo wp-block-embed-vimeo"><div class="wp-block-embed__wrapper">\n' +
				'https://vimeo.com/123456789\n' +
				'</div></figure>\n' +
				'<!-- /wp:embed -->'
		);
	} );

	it( 'drops embed figures whose iframe src is not a supported provider URL', () => {
		const content = render(
			'<p>keep</p>' +
				'<figure><iframe src="https://untrusted.example/&quot;}--&gt;&lt;img src=x&gt;"></iframe></figure>' +
				'<figure><iframe src="https://untrusted.example/?next=youtube.com/embed/dQw4w9WgXcQ"></iframe></figure>'
		);

		const saved = convertToBlocks( content, helpers );

		assert.equal( saved, '<!-- wp:paragraph -->\n<p>keep</p>\n<!-- /wp:paragraph -->' );
	} );
} );

describe( 'convertToBlocks standard block round-trips', () => {
	it( 'serializes paragraphs, formatting, colors, headings, lists, quotes, images, and separators', () => {
		const content = render(
			'<p style="text-align: center;">Hello <b>world</b> and <u>more</u> <span style="color: rgb(214, 54, 56);">red</span></p>' +
				'<h2 style="text-align: right;">Heading</h2>' +
				'<ul><li>One<ul><li>Nested</li></ul></li><li>Two</li></ul>' +
				'<blockquote><p>Quoted</p><cite>Author -- &lt;tag&gt;</cite></blockquote>' +
				'<figure class="size-large alignleft"><img src="https://example.com/a.jpg" alt="a &quot;b&quot; &lt;c&gt;" class="wp-image-42" width="600" height="400"><figcaption>Cap</figcaption></figure>' +
				'<hr>'
		);

		const saved = convertToBlocks( content, helpers );

		assert.ok(
			saved.includes(
				'<!-- wp:paragraph {"align":"center"} -->\n<p style="text-align:center">Hello <strong>world</strong> and <span style="text-decoration: underline;">more</span> <mark class="has-inline-color" style="background-color:rgba(0, 0, 0, 0);color:#d63638">red</mark></p>\n<!-- /wp:paragraph -->'
			)
		);
		assert.ok(
			saved.includes(
				'<!-- wp:heading {"level":2,"align":"right"} -->\n<h2 class="wp-block-heading" style="text-align:right">Heading</h2>\n<!-- /wp:heading -->'
			)
		);
		assert.ok( saved.includes( '<!-- wp:list -->' ) );
		assert.ok( saved.includes( '<li>Nested</li>' ) );
		assert.ok(
			saved.includes(
				'<!-- wp:quote {"citation":"Author \\u002d\\u002d \\u0026lt;tag\\u0026gt;"} -->'
			)
		);
		assert.ok(
			saved.includes(
				'<!-- wp:image {"id":42,"sizeSlug":"large","align":"left"} -->\n<figure class="wp-block-image size-large alignleft"><img src="https://example.com/a.jpg" alt="a &quot;b&quot; &lt;c&gt;" class="wp-image-42" width="600" height="400"/><figcaption class="wp-element-caption">Cap</figcaption></figure>\n<!-- /wp:image -->'
			)
		);
		assert.ok(
			saved.includes(
				'<!-- wp:separator -->\n<hr class="wp-block-separator has-alpha-channel-opacity"/>\n<!-- /wp:separator -->'
			)
		);
	} );
} );
