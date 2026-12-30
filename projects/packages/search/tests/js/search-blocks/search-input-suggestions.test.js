// jsdom locks `window.location.href`, so a navigation shows up only as its
// "Not implemented: navigation" console error; `toHaveErrored()` acknowledges it.
const mockCaptured = { state: {}, actions: {} };
let mockContext = null;

jest.mock(
	'@wordpress/interactivity',
	() => ( {
		store: ( _namespace, config ) => {
			if ( config ) {
				Object.assign( mockCaptured.state, config.state || {} );
				Object.assign( mockCaptured.actions, config.actions || {} );
			}
			return { state: mockCaptured.state, actions: mockCaptured.actions };
		},
		getContext: () => mockContext,
	} ),
	{ virtual: true }
);

require( '../../../src/search-blocks/blocks/search-input/suggestions' );

describe( 'search-input suggestions — acceptSuggestion navigation', () => {
	beforeEach( () => {
		mockContext = { rows: [], showSuggestions: true, activeIndex: 0, activeOptionId: 'x' };
		mockCaptured.state.filterConfigs = {};
	} );

	// jsdom ignores `javascript:` navigations, so `data:` is the URL that would error here.
	// The taxonomy row has no matching filter, so it takes the navigation fall-through.
	it.each( [ 'post', 'taxonomy' ] )( 'does not navigate a %s row to a non-http(s) URL', type => {
		mockCaptured.actions.acceptSuggestion( {
			type,
			url: 'data:text/html,hi',
			taxonomy: 'category',
			slug: 'news',
		} );

		expect( console ).not.toHaveErrored();
		expect( mockContext.showSuggestions ).toBe( false );
	} );

	it( 'still navigates a post row to an http(s) URL', () => {
		mockCaptured.actions.acceptSuggestion( { type: 'post', url: 'https://example.com/a-post/' } );

		expect( console ).toHaveErrored();
	} );
} );
