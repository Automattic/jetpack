import { act } from 'react';
import { mountEditor } from '../../src/editor';

describe( 'mountEditor', () => {
	// jsdom, like WebKit, does not move focus to a contenteditable that a selection lands in.
	it( 'focuses the paragraph when opened from a click', async () => {
		( globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean } ).IS_REACT_ACT_ENVIRONMENT = true;
		const container = document.createElement( 'div' );
		document.body.append( container );

		await act( async () => {
			mountEditor( container, {
				initialContent: 'hello world',
				labels: { blockTools: '', addBlock: '', embedUrl: '', images: false, imageError: '' },
				placeholder: '',
				focus: () => 5,
				onChange: () => {},
				onError: error => {
					throw error;
				},
			} );
		} );

		expect( container.querySelector( '[contenteditable="true"]' ) ).toHaveFocus();
		// Gutenberg's own Toolbar deprecation, from the block toolbar.
		expect( console ).toHaveWarned();
	} );
} );
