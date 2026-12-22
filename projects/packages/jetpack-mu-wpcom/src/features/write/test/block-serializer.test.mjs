import assert from 'node:assert/strict';
import { beforeEach, describe, it } from 'node:test';
import { JSDOM } from 'jsdom';
import {
	cleanupAlignmentDivsIn,
	convertToBlocks,
	isAlignmentDiv,
	parseEmbedIframeSrc,
	serializeBlockAttrs,
	wrapOrphanNodes,
} from '../block-serializer.js';
import { getMediaIdFromImg, IMAGE_SIZE_SLUGS } from '../image-format.js';
import { escapeAttr, rgbToHex } from '../text-helpers.js';

const helpers = {
	escapeAttr,
	rgbToHex,
	imageSizeSlugs: IMAGE_SIZE_SLUGS,
	getMediaIdFromImg,
};

describe( 'serializer escaping and embed helpers', () => {
	it( 'escapes block comment JSON delimiters and markup characters', () => {
		assert.equal(
			serializeBlockAttrs( { text: 'a -- <b> & "c" \\"d' } ),
			'{"text":"a \\u002d\\u002d \\u003cb\\u003e \\u0026 \\u0022c\\u0022 \\u005c\\u0022d"}'
		);
	} );

	it( 'normalizes YouTube, youtube-nocookie, and Vimeo embed URLs while stripping query params', () => {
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
	} );

	it( 'rejects embed iframe URLs whose host is not YouTube or Vimeo', () => {
		assert.equal(
			parseEmbedIframeSrc( 'https://untrusted.example/youtube.com/embed/dQw4w9WgXcQ' ),
			null
		);
		assert.equal(
			parseEmbedIframeSrc( 'https://untrusted.example/?next=player.vimeo.com/video/123' ),
			null
		);
	} );
} );

describe( 'DOM normalization and serialization', () => {
	let document;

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

	describe( 'ensureBlockStructure normalization helpers', () => {
		for ( const [ tag, blockHtml ] of [
			[ 'PRE', '<pre>code</pre>' ],
			[ 'TABLE', '<table><tbody><tr><td>cell</td></tr></tbody></table>' ],
			[ 'SECTION', '<section><p>part</p></section>' ],
		] ) {
			it( `keeps top-level ${ tag } separate from trailing text so entities stay in their own paragraph`, () => {
				const content = render( `<p>intro</p>${ blockHtml }&lt;img src="x" data-probe="1"&gt;` );
				wrapOrphanNodes( content );

				assert.equal( content.children.length, 3 );
				assert.equal( content.children[ 1 ].tagName, tag );
				assert.equal( content.lastElementChild.tagName, 'P' );
				assert.equal( content.lastElementChild.innerHTML, '&lt;img src="x" data-probe="1"&gt;' );
			} );
		}

		it( 'treats only classless divs as alignment divs', () => {
			const content = render( '<div style="text-align: center;">centered</div><p>paragraph</p>' );

			assert.equal( isAlignmentDiv( content.children[ 0 ] ), true );
			assert.equal( isAlignmentDiv( content.children[ 1 ] ), false );
		} );

		it( 'converts classless alignment divs without block descendants into paragraphs', () => {
			const content = render( '<div style="text-align: center;">centered</div>' );

			cleanupAlignmentDivsIn( content );

			assert.equal( content.firstElementChild.tagName, 'P' );
			assert.equal( content.firstElementChild.style.textAlign, 'center' );
			assert.equal( content.firstElementChild.textContent, 'centered' );
		} );

		it( 'preserves classed divs and divs containing block descendants', () => {
			const content = render( '<div><pre>code</pre></div><div class="custom">box</div>' );

			cleanupAlignmentDivsIn( content );

			assert.equal( content.innerHTML, '<div><pre>code</pre></div><div class="custom">box</div>' );
		} );
	} );

	describe( 'convertToBlocks escaping and DOM serialization', () => {
		it( 'escapes HTML characters and literal entities in top-level text nodes', () => {
			const content = render( '' );
			content.appendChild(
				document.createTextNode( '<img src="x" data-probe="1"> & &lt;literal&gt;' )
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph -->\n<p>&lt;img src="x" data-probe="1"&gt; &amp; &amp;lt;literal&amp;gt;</p>\n<!-- /wp:paragraph -->'
			);
		} );

		it( 'leaves the caller DOM unchanged when stripping non-content elements', () => {
			const content = render( '' );
			const p = document.createElement( 'p' );
			const pre = document.createElement( 'pre' );
			pre.innerHTML = '<b>bold</b>';
			p.appendChild( pre );
			p.appendChild( document.createTextNode( '<img src="x" data-probe="1">' ) );
			const style = document.createElement( 'style' );
			style.textContent = 'body{}';
			content.append( p, style );

			const beforeHtml = content.innerHTML;
			const saved = convertToBlocks( content, helpers );

			assert.equal( content.innerHTML, beforeHtml );
			assert.equal(
				saved,
				'<pre><strong>bold</strong></pre>\n\n' +
					'<!-- wp:paragraph -->\n<p>&lt;img src="x" data-probe="1"&gt;</p>\n<!-- /wp:paragraph -->'
			);
		} );

		it( 'keeps tables and preformatted text as freeform HTML, including inside containers', () => {
			const content = render(
				'<p>intro</p>' +
					'<figure class="wp-block-table"><table><tbody><tr><td>A1</td><td>&lt;b&gt;B1<figure><iframe src="https://untrusted.example/"></iframe></figure></td></tr></tbody></table></figure>' +
					'<div class="x"><pre>line one\nline two</pre><table><tbody><tr><td>C1</td></tr></tbody></table><figure><iframe src="https://untrusted.example/"></iframe></figure></div>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph -->\n<p>intro</p>\n<!-- /wp:paragraph -->\n\n' +
					'<figure class="wp-block-table"><table><tbody><tr><td>A1</td><td>&lt;b&gt;B1<figure></figure></td></tr></tbody></table></figure>\n\n' +
					'<pre>line one\nline two</pre>\n\n<table><tbody><tr><td>C1</td></tr></tbody></table>'
			);
		} );

		it( 'serializes block children of container elements as separate valid blocks', () => {
			const content = render(
				'<div style="text-align: center;"><p>first</p><p>second</p></div>' +
					'<section><p>inside section</p></section>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph {"align":"center"} -->\n<p style="text-align:center">first</p>\n<!-- /wp:paragraph -->\n\n' +
					'<!-- wp:paragraph {"align":"center"} -->\n<p style="text-align:center">second</p>\n<!-- /wp:paragraph -->\n\n' +
					'<!-- wp:paragraph -->\n<p>inside section</p>\n<!-- /wp:paragraph -->'
			);
		} );

		it( 'keeps mixed inline elements and text grouped ahead of block siblings in a container', () => {
			const content = render( '<div>Hello <b>world</b> again<p>next</p></div>' );

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph -->\n<p>Hello <strong>world</strong> again</p>\n<!-- /wp:paragraph -->\n\n' +
					'<!-- wp:paragraph -->\n<p>next</p>\n<!-- /wp:paragraph -->'
			);
		} );

		it( 'preserves inline wrappers such as links around nested blocks', () => {
			const content = render(
				'<a href="https://example.com"><h3>Title</h3>desc<p>more</p><blockquote><p>quoted</p></blockquote><ul><li>item</li></ul></a>'
			);
			wrapOrphanNodes( content );

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:heading {"level":3} -->\n<h3 class="wp-block-heading"><a href="https://example.com">Title</a></h3>\n<!-- /wp:heading -->\n\n' +
					'<!-- wp:paragraph -->\n<p><a href="https://example.com">desc</a></p>\n<!-- /wp:paragraph -->\n\n' +
					'<!-- wp:paragraph -->\n<p><a href="https://example.com">more</a></p>\n<!-- /wp:paragraph -->\n\n' +
					'<!-- wp:quote -->\n<blockquote class="wp-block-quote"><p><a href="https://example.com">quoted</a></p></blockquote>\n<!-- /wp:quote -->\n\n' +
					'<!-- wp:list -->\n<ul class="wp-block-list"><!-- wp:list-item -->\n<li><a href="https://example.com">item</a></li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->'
			);
		} );

		it( 'drops rawtext elements and iframes outside figures', () => {
			const content = render( '<p>safe</p>' );
			const style = document.createElement( 'style' );
			style.textContent = '<img src="x" data-probe="1">';
			const xmp = document.createElement( 'xmp' );
			xmp.textContent = '<img src="x" data-probe="2">';
			const strayIframe = document.createElement( 'iframe' );
			strayIframe.setAttribute( 'src', 'https://untrusted.example/' );
			content.firstElementChild.append( xmp, strayIframe );
			content.append( style );

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph -->\n<p>safe</p>\n<!-- /wp:paragraph -->'
			);
		} );
	} );

	describe( 'convertToBlocks embeds', () => {
		it( 'serializes YouTube and Vimeo iframes as core/embed blocks', () => {
			const content = render(
				'<figure><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe></figure>' +
					'<figure><iframe src="https://player.vimeo.com/video/123456789"></iframe></figure>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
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

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph -->\n<p>keep</p>\n<!-- /wp:paragraph -->'
			);
		} );
	} );

	describe( 'convertToBlocks standard blocks', () => {
		it( 'normalizes inline formatting tags and colors inside aligned paragraphs', () => {
			const content = render(
				'<p style="text-align: center;">Hello <b>world</b> and <u>more</u> <span style="color: rgb(214, 54, 56);">red</span></p>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph {"align":"center"} -->\n<p style="text-align:center">Hello <strong>world</strong> and <span style="text-decoration: underline;">more</span> <mark class="has-inline-color" style="background-color:rgba(0, 0, 0, 0);color:#d63638">red</mark></p>\n<!-- /wp:paragraph -->'
			);
		} );

		it( 'keeps colors nested inside another color as spans instead of unwrapping or nesting marks', () => {
			const content = render(
				'<p><span style="color: rgb(214, 54, 56);">red <span style="color: rgb(26, 26, 26);">default</span> <span style="color: rgb(0, 0, 255);">blue</span></span></p>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:paragraph -->\n<p><mark class="has-inline-color" style="background-color:rgba(0, 0, 0, 0);color:#d63638">red <span style="color: rgb(26, 26, 26);">default</span> <span style="color: rgb(0, 0, 255);">blue</span></mark></p>\n<!-- /wp:paragraph -->'
			);
		} );

		it( 'serializes nested lists as inner core/list blocks', () => {
			const content = render( '<ul><li>One<ul><li>Nested</li></ul></li><li>Two</li></ul>' );

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:list -->\n<ul class="wp-block-list"><!-- wp:list-item -->\n<li>One<!-- wp:list -->\n<ul class="wp-block-list"><!-- wp:list-item -->\n<li>Nested</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>Two</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->'
			);
		} );

		it( 'serializes blockquotes with escaped citation JSON attributes', () => {
			const content = render(
				'<blockquote><p>Quoted</p><cite>Author -- &lt;tag&gt;</cite></blockquote>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:quote {"citation":"Author \\u002d\\u002d \\u0026lt;tag\\u0026gt;"} -->\n<blockquote class="wp-block-quote"><p>Quoted</p><cite>Author -- &lt;tag&gt;</cite></blockquote>\n<!-- /wp:quote -->'
			);
		} );

		it( 'serializes image figures with escaped attributes, dimensions, and captions', () => {
			const content = render(
				'<figure class="size-large alignleft"><img src="https://example.com/a.jpg" alt="a &quot;b&quot; &lt;c&gt;" class="wp-image-42" width="600" height="400"><figcaption>Cap</figcaption></figure>'
			);

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:image {"id":42,"sizeSlug":"large","align":"left"} -->\n<figure class="wp-block-image size-large alignleft"><img src="https://example.com/a.jpg" alt="a &quot;b&quot; &lt;c&gt;" class="wp-image-42" width="600" height="400"/><figcaption class="wp-element-caption">Cap</figcaption></figure>\n<!-- /wp:image -->'
			);
		} );

		it( 'serializes aligned headings and separators', () => {
			const content = render( '<h2 style="text-align: right;">Heading</h2><hr>' );

			assert.equal(
				convertToBlocks( content, helpers ),
				'<!-- wp:heading {"level":2,"align":"right"} -->\n<h2 class="wp-block-heading" style="text-align:right">Heading</h2>\n<!-- /wp:heading -->\n\n' +
					'<!-- wp:separator -->\n<hr class="wp-block-separator has-alpha-channel-opacity"/>\n<!-- /wp:separator -->'
			);
		} );
	} );
} );
