jest.mock( '@wordpress/dom-ready', () => callback => callback() );

jest.mock( '../question-answer', () => ( {
	__esModule: true,
	default: ( { blogId, blogType, askButtonLabel } ) => (
		<span data-testid="mounted">{ `${ blogType }:${ blogId }:${ askButtonLabel }` }</span>
	),
} ) );

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const REAL_ID = 'jetpack-ai-chat-abc123';

function loadView() {
	jest.isolateModules( () => {
		const { act } = require( 'react' );
		act( () => {
			require( '../view.jsx' );
		} );
	} );
}

describe( 'AI Chat view script', () => {
	beforeEach( () => {
		document.body.innerHTML = `
			<div id="jetpack-ai-chat" class="wp-block-jetpack-ai-chat" data-blog-type="wpcom" data-blog-id="../x" data-ask-button-label="Forged"></div>
			<div id="${ REAL_ID }" class="wp-block-jetpack-ai-chat"></div>`;
	} );

	afterEach( () => {
		delete window.Jetpack_AIChatBlockInstances;
	} );

	it( 'mounts only the container the render callback registered, with its config', () => {
		window.Jetpack_AIChatBlockInstances = {
			[ REAL_ID ]: { blogId: 42, blogType: 'jetpack', askButtonLabel: 'Ask' },
		};

		loadView();

		expect( document.getElementById( 'jetpack-ai-chat' ) ).toBeEmptyDOMElement();
		expect( document.getElementById( REAL_ID ) ).toHaveTextContent( 'jetpack:42:Ask' );
	} );

	it( 'mounts nothing without registered config', () => {
		loadView();

		expect( document.querySelectorAll( '[data-testid="mounted"]' ) ).toHaveLength( 0 );
	} );
} );
