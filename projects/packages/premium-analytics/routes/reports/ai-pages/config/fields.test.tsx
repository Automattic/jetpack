/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { getAiPageFields } from './fields';
import type { AiPageRecord } from '@jetpack-premium-analytics/widgets-toolkit';

/**
 * Render the Page cell for one row.
 *
 * @param item - A page row.
 * @return The Testing Library render result.
 */
function renderPageCell( item: AiPageRecord ) {
	const field = getAiPageFields().find( candidate => candidate.id === 'page' );
	// eslint-disable-next-line testing-library/render-result-naming-convention -- `render` is the DataViews field component.
	const FieldComponent = field?.render;

	if ( ! field || ! FieldComponent ) {
		throw new Error( 'AI pages field page is unavailable' );
	}

	return render( <FieldComponent item={ item } field={ field as never } /> );
}

describe( 'AI pages fields', () => {
	it( 'links the page to where it opens on the site', () => {
		renderPageCell( {
			id: '/caf%C3%A9/',
			label: '/café/',
			path: '/café/',
			href: 'https://example.com/caf%C3%A9/',
			requests: 120,
		} );

		expect( screen.getByRole( 'link', { name: /^\/café\// } ) ).toHaveAttribute(
			'href',
			'https://example.com/caf%C3%A9/'
		);
	} );
} );
