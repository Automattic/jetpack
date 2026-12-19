import { render } from '@testing-library/react';
import MarkdownRenderer from '../renderer';
import { source } from './fixtures/source';

describe( 'MarkdownRenderer', () => {
	test( 'renders markdown to HTML as expected', () => {
		const { container } = render( <MarkdownRenderer className="markdown" source={ source } /> );
		expect( container ).toMatchSnapshot( 'source' );
	} );

	test( 'gives each source its own footnote ids', () => {
		const ids = [ 'First.[^1]\n\n[^1]: One.', 'Second.[^1]\n\n[^1]: Two.' ].map( text => {
			const { container } = render( <MarkdownRenderer source={ text } /> );
			const ref = container.querySelector( '.footnote-ref a' );
			expect( container.querySelector( ref.getAttribute( 'href' ) ) ).not.toBeNull();
			return ref.getAttribute( 'href' );
		} );
		expect( ids[ 0 ] ).not.toBe( ids[ 1 ] );
	} );
} );
