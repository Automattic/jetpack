const path = require( 'path' );
const csstree = require( 'css-tree' );
const { chromium } = require( 'playwright' );
const dedupe = require( '../../build/deduplicate-css.js' );
const { deduplicateCss } = dedupe;
const { minifyCss } = require( '../../build/minify-css.js' );
const {
	generateCriticalCSS,
	BrowserInterface,
	BrowserInterfacePlaywright,
	HttpError,
} = require( '../../build/playwright.js' );
const { dataDirectory } = require( '../lib/data-directory.js' );
const mockFetch = require( '../lib/mock-fetch.js' );
const TestServer = require( '../lib/test-server.js' );

let testServer = null;

let testPageUrls;
let browser;

class MockedFetchInterface extends BrowserInterfacePlaywright {
	fetch( url, options ) {
		return mockFetch( url, options );
	}
}

const testPages = {};

/**
 * Run a batch of CSS generation test runs, verify the results contain (and do not contain) specific substrings.
 * Verifies no warnings get generated.
 *
 * @param {Object[]} testSets - Sets of tests to run, and strings the result should / should not contain.
 */
async function runTestSet( testSets ) {
	for ( const { urls, viewports, shouldContain, shouldNotContain, shouldMatch } of testSets ) {
		const urlsToGenerateFor = urls || Object.values( testPageUrls );
		const [ css, warnings ] = await generateCriticalCSS( {
			urls: urlsToGenerateFor,
			viewports: viewports || [ { width: 640, height: 480 } ],
			browserInterface: new MockedFetchInterface( browser, urlsToGenerateFor ),
		} );

		expect( warnings ).toHaveLength( 0 );

		for ( const should of shouldContain || [] ) {
			expect( css ).toContain( should );
		}

		for ( const shouldNot of shouldNotContain || [] ) {
			expect( css ).not.toContain( shouldNot );
		}

		for ( const regexp of shouldMatch || [] ) {
			expect( css ).toMatch( regexp );
		}
	}
}

describe( 'Stylesheet order', () => {
	const origin = 'https://example.test';
	const firstPage = origin + '/first';
	const secondPage = origin + '/second';
	const base = '.top{font-size:16px}';
	const theme = '.top{font-size:24px}';
	const override = '.top{font-size:32px}';
	const layeredReset = '@layer reset{.top{color:red}}';
	const layeredTheme = '@layer theme{.top{color:#00f}}';
	const layeredOverride = '@layer override{.top{color:green}}';

	let browserInterface;

	beforeEach( () => {
		jest.useFakeTimers();
		browserInterface = new BrowserInterface();
		browserInterface.getInternalStyles = async () => '';
		browserInterface.runInPage = async ( _url, _viewport, _method, selectors, pageSelectors ) =>
			pageSelectors ?? Object.keys( selectors );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	/**
	 * Run the generator with links and fetch responses supplied by the test.
	 *
	 * @param {object} includes    - Stylesheet paths, or links with a media query, keyed by page URL.
	 * @param {object} stylesheets - Delayed fetch responses keyed by stylesheet path.
	 * @return {Promise<Array>} Generated CSS and warnings.
	 */
	function generate( includes, stylesheets ) {
		browserInterface.getCssIncludes = async page =>
			includes[ page ].map( link =>
				typeof link === 'string' ? { url: link, media: '' } : link
			);
		jest.spyOn( browserInterface, 'fetch' ).mockImplementation( async url => {
			const { css, delay, status = 200 } = stylesheets[ new URL( url ).pathname ];
			await new Promise( resolve => setTimeout( resolve, delay ) );
			return { ok: status === 200, status, text: async () => css };
		} );

		return generateCriticalCSS( {
			urls: Object.keys( includes ),
			viewports: [ { width: 640, height: 480 } ],
			browserInterface,
		} );
	}

	it( 'Keeps page order when a later stylesheet finishes downloading first', async () => {
		const result = generate(
			{ [ firstPage ]: [ '/base.css', '/theme.css' ] },
			{
				'/base.css': { css: base, delay: 100 },
				'/theme.css': { css: theme, delay: 10 },
			}
		);

		await jest.advanceTimersByTimeAsync( 0 );
		expect( browserInterface.fetch ).toHaveBeenCalledTimes( 2 );
		await jest.runAllTimersAsync();
		await expect( result ).resolves.toEqual( [ base + theme, [] ] );
	} );

	it( 'Keeps the order of successful stylesheets when one between them fails to load', async () => {
		const result = generate(
			{ [ firstPage ]: [ '/base.css', '/missing.css', '/theme.css', '/missing.css' ] },
			{
				'/base.css': { css: base, delay: 100 },
				'/missing.css': { status: 404, delay: 50 },
				'/theme.css': { css: theme, delay: 10 },
			}
		);

		await jest.runAllTimersAsync();
		await expect( result ).resolves.toEqual( [
			base + theme,
			[ new HttpError( { url: origin + '/missing.css', code: 404 } ) ],
		] );
	} );

	it.each( [
		[ 'puts a stylesheet new to a later page where that page links it', [ 'ac', 'abc' ], 'abc' ],
		[ 'puts a stylesheet new to a later page first if that page does', [ 'b', 'ab' ], 'ab' ],
		[ 'follows a later page that relates two unrelated stylesheets', [ 'ac', 'bc', 'ba' ], 'bac' ],
		[ 'falls back to first-seen order where pages disagree', [ 'ab', 'ba' ], 'ab' ],
		[ 'keeps agreed positions around a disagreement', [ 'ab', 'ba', 'ca' ], 'cab' ],
		[ 'lets agreed pages decide a disputed pair', [ 'ab', 'ba', 'bc', 'ca' ], 'bca' ],
		[ 'survives pages that only disagree as a cycle', [ 'ab', 'bc', 'ca' ], 'abc' ],
	] )( 'Merging page orders %s', async ( _case, pages, expected ) => {
		const cssFor = name => `.top{order:${ name.charCodeAt( 0 ) }}`;
		const names = [ ...expected ];
		const result = generate(
			Object.fromEntries(
				pages.map( ( page, i ) => [
					`${ origin }/${ i }`,
					[ ...page ].map( name => `/${ name }.css` ),
				] )
			),
			Object.fromEntries(
				names.map( name => [ `/${ name }.css`, { css: cssFor( name ), delay: 10 } ] )
			)
		);

		await jest.runAllTimersAsync();
		await expect( result ).resolves.toEqual( [ names.map( cssFor ).join( '' ), [] ] );
		expect( browserInterface.fetch ).toHaveBeenCalledTimes( names.length );
	} );

	it.each( [
		[ 10, 20, 30 ],
		[ 30, 20, 10 ],
	] )(
		'Uses the last link for identical stylesheets with fetch delays of %i, %i and %i ms',
		async ( firstDelay, middleDelay, lastDelay ) => {
			const red = '.top{color:red}';
			const blue = '.top{color:#00f}';
			const result = generate(
				{ [ firstPage ]: [ '/red.css', '/blue.css', '/red-copy.css' ] },
				{
					'/red.css': { css: red, delay: firstDelay },
					'/blue.css': { css: blue, delay: middleDelay },
					'/red-copy.css': { css: red, delay: lastDelay },
				}
			);

			await jest.runAllTimersAsync();
			await expect( result ).resolves.toEqual( [ blue + red, [] ] );
		}
	);

	it.each( [
		[
			'keeps the layer order set by its first copy',
			{ [ firstPage ]: [ '/reset.css', '/theme.css', '/reset-copy.css' ] },
			'@layer reset;@layer theme;' + layeredTheme + layeredReset,
		],
		[
			'lines up with the copies on other pages',
			{
				[ firstPage ]: [ '/base.css', '/plain.css', '/override.css' ],
				[ secondPage ]: [ '/base-copy.css', '/plain-copy.css' ],
			},
			base + theme + override,
		],
		[
			'is kept at each link when the URL is the same',
			{ [ firstPage ]: [ '/base.css', '/plain.css', '/base.css' ] },
			theme + base,
		],
		[
			'keeps the media query of each link when the URL is the same',
			{
				[ firstPage ]: [ { url: '/base.css', media: 'screen' }, '/plain.css', '/base.css' ],
			},
			'@media screen{' + base + '}' + theme + base,
		],
		[
			'keeps the first page right when only a later page repeats it',
			{
				[ firstPage ]: [ '/base.css', '/plain.css' ],
				[ secondPage ]: [ '/base.css', '/plain.css', '/base.css' ],
			},
			base + theme,
		],
		[
			'keeps the first page right when later pages do not repeat it',
			{
				[ firstPage ]: [ '/base.css', '/plain.css', '/base.css' ],
				[ secondPage ]: [ '/base.css', '/plain.css' ],
			},
			theme + base,
		],
		[
			'keeps the media query each page links it with',
			{
				[ firstPage ]: [ { url: '/base.css', media: 'screen' }, '/plain.css' ],
				[ secondPage ]: [ '/base.css', '/plain.css' ],
			},
			'@media screen{' + base + '}' + base + theme,
		],
	] )( 'A repeated stylesheet %s', async ( _case, includes, expected ) => {
		const result = generate( includes, {
			'/reset.css': { css: layeredReset, delay: 10 },
			'/reset-copy.css': { css: layeredReset, delay: 10 },
			'/theme.css': { css: layeredTheme, delay: 10 },
			'/base.css': { css: base, delay: 10 },
			'/base-copy.css': { css: base, delay: 10 },
			'/plain.css': { css: theme, delay: 10 },
			'/plain-copy.css': { css: theme, delay: 10 },
			'/override.css': { css: override, delay: 10 },
		} );

		await jest.runAllTimersAsync();
		await expect( result ).resolves.toEqual( [ expected, [] ] );
	} );

	it( 'Registers a layer new to a later page where that page links it', async () => {
		const result = generate(
			{
				[ firstPage ]: [ '/reset.css', '/override.css' ],
				[ secondPage ]: [ '/reset.css', '/theme.css', '/override.css' ],
			},
			{
				'/reset.css': { css: layeredReset, delay: 10 },
				'/theme.css': { css: layeredTheme, delay: 10 },
				'/override.css': { css: layeredOverride, delay: 10 },
			}
		);

		await jest.runAllTimersAsync();
		await expect( result ).resolves.toEqual( [
			'@layer reset;' +
				layeredReset +
				'@layer theme;' +
				layeredTheme +
				'@layer override;' +
				layeredOverride,
			[],
		] );
	} );

	it( 'Reads every stylesheet link from a page, including repeated ones', () => {
		const link = ( href, media = '', rel = 'stylesheet' ) => ( { href, media, rel } );
		const links = [ link( '/a.css' ), link( '/i.png', '', 'icon' ), link( '/b.css' ) ];
		const innerWindow = {
			document: { getElementsByTagName: () => [ ...links, link( '/a.css', 'print' ) ] },
		};

		expect( BrowserInterface.innerGetCssIncludes( { innerWindow } ) ).toEqual( [
			{ url: '/a.css', media: null },
			{ url: '/b.css', media: null },
			{ url: '/a.css', media: 'print' },
		] );
	} );
} );

describe( 'Generate Critical CSS', () => {
	// Open test pages in tabs ready for tests.
	beforeAll( async () => {
		testServer = new TestServer( {
			'page-a': path.resolve( dataDirectory, 'page-a' ),
		} );
		await testServer.start();

		testPageUrls = {
			pageA: testServer.getUrl() + '/page-a/',
		};

		browser = await chromium.launch();

		for ( const url of Object.values( testPageUrls ) ) {
			testPages[ url ] = await browser.newPage();
			await testPages[ url ].goto( url );
		}
	} );

	// Clean up test pages.
	afterAll( async () => {
		for ( const page of Object.values( testPages ) ) {
			await page.close();
		}
		if ( browser ) {
			await browser.close();
		}
		if ( testServer ) {
			await testServer.stop();
		}
	} );

	describe( 'Inclusions and Exclusions', () => {
		it.each( [
			[ 'ordinary rules', '', '' ],
			[ 'layer block', '', '@layer base{div.top{margin:0}}' ],
			[ 'layer statement', '@layer reset,base;', '' ],
			[ 'container', '', '@container (min-width:400px){div.top{gap:1px}}' ],
			[ 'empty container', '', '@container (min-width:400px){.unused-x{gap:1px}}' ],
			[ 'property', '', "@property --x{syntax:'<length>';inherits:false;initial-value:0}" ],
			[ 'page', '', '@page{margin:1cm}' ],
			[ 'vendor viewport', '@-ms-viewport{width:device-width}', '' ],
			[ 'vendor document', '', '@-moz-document url-prefix(){div.top{color:red}}' ],
			[ 'counter-style', '', '@counter-style x{system:cyclic;symbols:"-"}' ],
			[ 'namespace', '@namespace svg url(http://www.w3.org/2000/svg);', '' ],
			[ 'scope', '', '@scope (div.top){div.top{color:blue}}' ],
			[ 'starting-style', '', '@starting-style{div.top{opacity:0}}' ],
			[ 'nested at-rule', '', 'div.top{color:red;@media (min-width:1px){color:blue}}' ],
			[ 'nested rule', '', 'div.top{color:red;.top{color:blue}}' ],
			[ 'stray brace', '', '}.top{color:green}' ],
			[ 'pruned keyframes', '', '@keyframes spin{from{opacity:0}to{opacity:1}}' ],
			[ 'pruned print media', '', '@media print{div.top{color:#000}}' ],
			[ 'escaped import', '@\\69mport url(x.css);', '' ],
			[ 'pruned import and charset', '@charset "utf-8";@import url(x.css);', '' ],
		] )(
			'Deduplicates overlapping sources containing %s after pruning',
			async ( _name, prefix, suffix ) => {
				const shared =
					prefix +
					'@font-face{font-family:Fixture;src:url(/fixture.woff2)}' +
					'@custom-media --small (width<700px);' +
					'div.top{color:red;background:white;font-family:Fixture}@media screen{div.top{padding:8px}}' +
					'@supports(display:grid){div.top{display:grid}}' +
					suffix;
				class CombinedInterface extends MockedFetchInterface {
					async getCssIncludes( url ) {
						return [
							{
								url: '/combined.css' + new URL( url ).search,
								media: _name === 'escaped import' ? '' : 'all',
							},
						];
					}
					async getInternalStyles() {
						return '';
					}
					async fetch( url ) {
						const page = new URL( url ).searchParams.get( 'copy' );
						return { ok: true, text: async () => shared + `.unused-${ page }{color:blue}` };
					}
				}
				const urls = Array.from(
					{ length: _name === 'ordinary rules' ? 10 : 2 },
					( _, i ) => testPageUrls.pageA + '?copy=' + i
				);
				const generate = pages =>
					generateCriticalCSS( {
						urls: pages,
						viewports: [ { width: 640, height: 480 } ],
						browserInterface: new CombinedInterface( browser, pages ),
					} );
				const [ single, singleWarnings ] = await generate( urls.slice( 0, 1 ) );
				const [ combined, warnings ] = await generate( urls );
				expect( singleWarnings ).toHaveLength( 0 );
				expect( warnings ).toHaveLength( 0 );
				expect( single ).toContain( 'div.top' );
				expect( combined ).toBe( single );
				expect( combined ).not.toContain( '.unused-' );
				expect( combined ).not.toContain( 'x.css' );
			}
		);

		it( 'Preserves the cascade across overrides, conditional contexts and layer registration', async () => {
			const css =
				'@layer alpha{.top{color:red}}@layer beta{.top{color:blue}}' +
				'@layer alpha{.top{color:red}}' +
				'.top{background:red}.top{background:blue}.top{background:red}' +
				'@media(min-width:700px){.top{padding:8px}}' +
				'@media(min-width:700px){.top{padding:16px}}' +
				'@media(min-width:700px){.top{padding:8px}}' +
				'@media(max-width:699px){.top{padding:16px}}';
			const deduplicated = deduplicateCss( css );
			expect( deduplicated.length ).toBeLessThan( css.length );
			expect( deduplicated ).toContain( '@layer alpha;' );

			const page = await browser.newPage();
			try {
				await page.setContent( '<style></style><div class="top">Test</div>' );
				for ( const width of [ 640, 1200 ] ) {
					await page.setViewportSize( { width, height: 800 } );
					const measure = styles =>
						page.evaluate( text => {
							document.querySelector( 'style' ).textContent = text;
							const computed = getComputedStyle( document.querySelector( '.top' ) );
							return [ computed.color, computed.backgroundColor, computed.padding ];
						}, styles );
					for ( const input of [
						css,
						'@media(min-width:700px){.top{padding:8px}}@media(max-width:699px){.top{padding:8px}}',
						'@media(min-width:700px){@layer alpha{.top{color:red}}}@layer beta{.top{color:blue}}@layer alpha{.top{color:red}}',
						'@layer alpha{.top{color:red}}@layer alpha{.top{color:green}}@layer alpha{.top{color:red}}',
						'@layer{.top{color:red!important}}@layer{.top{color:blue!important}}@layer{.top{color:red!important}}',
						'.top{@layer alpha{color:red}}.top{@layer beta{color:blue}}.top{@layer alpha{color:red}}',
						'@layer a\\,b{.top{color:red}}@layer b;@layer c{.top{color:blue}}@layer b{.top{color:green}}',
						'@namespace svg url(http://www.w3.org/2000/svg);@namespace svg url(http://www.w3.org/2000/svg);.top{color:red}',
					] ) {
						const original = await measure( input );
						await expect( measure( deduplicateCss( input ) ) ).resolves.toEqual( original );
					}
				}
			} finally {
				await page.close();
			}
		} );

		it( 'Preserves the valid namespace header in its original order', () => {
			const namespaceHeader =
				'@namespace svg url(http://www.w3.org/2000/svg);@namespace svg url(urn:other);@namespace svg url(http://www.w3.org/2000/svg);';
			expect( deduplicateCss( namespaceHeader + '.top{color:red}' ) ).toBe(
				namespaceHeader + '.top{color:red}'
			);
		} );

		it( 'Keeps the search count steady as nesting increases without layer statements', () => {
			jest.isolateModules( () => {
				const find = jest.spyOn( require( 'css-tree' ), 'find' );
				try {
					const isolatedDedupe = require( '../../build/deduplicate-css.js' );
					const [ shallowSearches, deepSearches ] = [ 16, 32 ].map( depth => {
						const css = '@media screen{'.repeat( depth ) + '.top{color:red}' + '}'.repeat( depth );
						find.mockClear();
						expect( isolatedDedupe.deduplicateCss( css ) ).toBe( css );
						return find.mock.calls.length;
					} );
					expect( find ).toHaveBeenCalled();
					expect( deepSearches ).toBe( shallowSearches );
				} finally {
					find.mockRestore();
				}
			} );
		} );

		it.each( [
			[
				'ahead of ordinary rules in the same group',
				'@media screen{.top{color:red}@layer alpha;.top{color:blue}}',
				'@media screen{@layer alpha;.top{color:red}.top{color:blue}}',
			],
			[
				'ahead of ordinary rules inside a named layer',
				'@layer x{.a{color:red}@layer y;.a{color:blue}}',
				'@layer x;@layer x{@layer y;.a{color:red}.a{color:blue}}',
			],
			[
				'after a group containing a layer statement',
				'@media screen{@layer a;}.x{color:red}@layer c;',
				'@media screen{@layer a;}@layer c;.x{color:red}',
			],
			[
				'after a style rule containing a layer block',
				'.a{@layer x{color:red}}.b{color:red}@layer c;',
				'.a{@layer x{color:red}}@layer c;.b{color:red}',
			],
			[
				'after a group containing an import',
				'@media screen{@import url(x.css);}.b{color:red}@layer c;',
				'@media screen{@import url(x.css);}@layer c;.b{color:red}',
			],
		] )( 'Orders layer registrations %s', ( _case, input, expected ) => {
			expect( deduplicateCss( input ) ).toBe( expected );
		} );

		it( 'Keeps layer order without repeatedly searching nested groups', () => {
			jest.isolateModules( () => {
				const tree = require( 'css-tree' );
				const originalFind = tree.find;
				let visits = 0;
				const find = jest.spyOn( tree, 'find' ).mockImplementation( ( node, predicate ) =>
					originalFind( node, child => {
						++visits;
						return predicate( child );
					} )
				);
				try {
					const isolatedDedupe = require( '../../build/deduplicate-css.js' );
					const red = '.top{color:red}';
					const blueAndTheme = '.top{color:blue}@layer theme{.top{color:green}}';
					const [ shallowVisits, deepVisits ] = [ 32, 64 ].map( depth => {
						const open = '@media screen{'.repeat( depth );
						const close = '}'.repeat( depth );
						const input = `${ open }${ red }@layer base;${ blueAndTheme }${ close }.top{color:black}@layer overrides;`;

						visits = 0;
						expect( isolatedDedupe.deduplicateCss( input ) ).toBe(
							`${ open }@layer base;@layer theme;${ red }${ blueAndTheme }${ close }@layer overrides;.top{color:black}`
						);
						return visits;
					} );
					expect( shallowVisits ).toBeGreaterThan( 0 );
					expect( deepVisits ).toBeLessThan( shallowVisits * 2.5 );
				} finally {
					find.mockRestore();
				}
			} );
		} );

		it( 'Handles long layer names and conditional preludes without repeating context keys per rule', () => {
			const rules = Array.from( { length: 5000 }, ( _, i ) => `.x${ i }{color:red}` ).join( '' );
			for ( const context of [
				'@layer L' + 'x'.repeat( 16400 ),
				'@media (' + 'x'.repeat( 16000 ) + ')',
			] ) {
				const [ input ] = minifyCss( `${ context }{${ rules }}` );
				const start = performance.now();
				const output = deduplicateCss( input );
				expect( performance.now() - start ).toBeLessThan( 3000 );
				expect( output.match( /\.x\d+\{/g ) ).toHaveLength( 5000 );
			}
			const dotted = '@layer ' + Array( 25000 ).fill( 'x' ).join( '.' );
			expect( deduplicateCss( `${ dotted }{.top{color:red}}` ) ).toContain( '.top{color:red}' );
		} );

		it( 'Does not register names from invalid layer preludes', () => {
			for ( const prelude of [ 'a,,b', ',a', '1' ] ) {
				const css = `@layer ${ prelude }{.top{color:red}}`;
				expect( deduplicateCss( css ) ).toBe( csstree.generate( csstree.parse( css ) ) );
			}
			for ( const prelude of [ 'a,,b', '1,b', ',b' ] ) {
				const css = `@layer ${ prelude };@layer b;@layer c;@layer c{.top{color:blue}}@layer b{.top{color:green}}`;
				expect( deduplicateCss( css ) ).toBe( csstree.generate( csstree.parse( css ) ) );
			}
		} );

		it( 'Falls back to the minified join and reports a deduplication failure', async () => {
			const spy = jest.spyOn( dedupe, 'deduplicateCss' ).mockImplementation( () => {
				throw new Error( 'Parser failure' );
			} );
			try {
				const [ css, warnings ] = await generateCriticalCSS( {
					urls: [ testPageUrls.pageA ],
					viewports: [ { width: 640, height: 480 } ],
					browserInterface: new MockedFetchInterface( browser, [ testPageUrls.pageA ] ),
				} );
				expect( css ).toContain( 'div.top' );
				expect( warnings.map( error => error.message ) ).toContain( 'Parser failure' );
			} finally {
				spy.mockRestore();
			}
		} );

		// eslint-disable-next-line jest/expect-expect
		it( 'Excludes elements below the fold', async () => {
			await runTestSet( [
				{
					viewports: [ { width: 640, height: 480 } ],
					shouldContain: [ 'div.top' ],
					shouldNotContain: [ 'div.four_eighty', 'div.six_hundred', 'div.seven_sixty_eight' ],
				},

				{
					viewports: [ { width: 800, height: 600 } ],
					shouldContain: [ 'div.top', 'div.four_eighty' ],
					shouldNotContain: [ 'div.eight_hundred', 'div.seven_sixty_eight' ],
				},
			] );
		} );

		// eslint-disable-next-line jest/expect-expect
		it( 'Excludes irrelevant media queries', async () => {
			await runTestSet( [
				{
					shouldContain: [ '@media screen{', '@media all{' ],
					shouldNotContain: [
						'@media print',
						'@media only print',
						'@media not screen{',
						'@media not all{',
					],
				},
			] );
		} );

		describe( 'Media queries that can match screens', () => {
			let css;

			beforeAll( async () => {
				const urls = [ testPageUrls.pageA ];
				[ css ] = await generateCriticalCSS( {
					urls,
					viewports: [ { width: 390, height: 900 } ],
					browserInterface: new MockedFetchInterface( browser, urls ),
				} );
			} );

			it.each( [
				[ 'the complement of a desktop query', 'not all and (min-width:64em)' ],
				[ 'a negated screen query with a condition', 'not screen and (min-width:64em)' ],
				[
					'the screen-relevant members of a mixed list in their original order',
					'screen and (min-width:80em),not screen and (min-width:64em),not print',
				],
				[
					'a typeless query with a media type word as a feature value',
					'(future-feature:print) or (max-width:64em)',
				],
			] )( 'Keeps %s', ( _description, query ) => {
				expect( css ).toContain( `@media ${ query }{div.top::before{` );
			} );
		} );

		// eslint-disable-next-line jest/expect-expect
		it( 'Excludes Critical CSS from a <link media="print"> tag', async () => {
			await runTestSet( [
				{
					shouldNotContain: [ 'sir_not_appearing_in_this_film' ],
				},
			] );
		} );

		// eslint-disable-next-line jest/expect-expect
		it( 'Includes implicit @media rules inherited from <link> tags', async () => {
			await runTestSet( [
				{
					shouldMatch: [ /@media\s+\(\s*min-width:\s*50px\s*\)\s*{\s*@media\s+screen\s*{/ ],
				},
			] );
		} );

		// eslint-disable-next-line jest/expect-expect
		it( 'Can manage complex implicit @media rules inherited from <link> tags', async () => {
			await runTestSet( [
				{
					shouldContain: [
						'@media only screen and (max-device-width:480px) and (orientation:landscape){div.complex_media_rules{',
					],
				},
			] );
		} );
	} );
} );
