/**
 * @jest-environment-options {"url": "https://example.org/"}
 */

/**
 * Tests for loading infinity.js on an HTTPS page that has no Infinite Scroll settings.
 */

afterEach( () => {
	delete window.infiniteScroll;
} );

describe( 'Infinite Scroll script on an HTTPS page', () => {
	test( 'loads without errors when the settings are missing', () => {
		// Catches the HTTPS ajaxurl rewrite running before the check that the settings exist.
		expect( () => jest.isolateModules( () => require( '../infinity' ) ) ).not.toThrow();
	} );

	test( 'still switches an HTTP ajaxurl to HTTPS', () => {
		document.body.innerHTML = '<div id="content"></div>';
		window.infiniteScroll = {
			settings: {
				id: 'content',
				ajaxurl: 'http://example.org/?infinity=scrolling',
				type: 'click',
				body_class: '',
			},
		};
		jest.isolateModules( () => require( '../infinity' ) );

		expect( window.infiniteScroll.settings.ajaxurl ).toBe(
			'https://example.org/?infinity=scrolling'
		);
	} );
} );
