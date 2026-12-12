/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { getArchivesFields } from '../fields';
import type { ArchiveRow } from '@jetpack-premium-analytics/widgets-toolkit';

/**
 * Mount one cell of the archives table.
 *
 * @param fieldId        - The field to render.
 * @param item           - The archive row.
 * @param withComparison - Whether comparison deltas are enabled.
 * @return The Testing Library render result.
 */
function renderArchivesField(
	fieldId: 'title' | 'views',
	item: ArchiveRow,
	withComparison = false
) {
	const field = getArchivesFields( withComparison ).find( candidate => candidate.id === fieldId );
	// eslint-disable-next-line testing-library/render-result-naming-convention -- `render` here is the DataViews field render component, not RTL's render result.
	const FieldRender = field?.render;

	if ( ! field || ! FieldRender ) {
		throw new Error( `Archives ${ fieldId } field render callback is unavailable` );
	}

	return render( <FieldRender item={ item } field={ field as never } /> );
}

describe( 'archives table fields', () => {
	it( 'shows the views delta when comparison is enabled', () => {
		renderArchivesField(
			'views',
			{
				id: 'category-news',
				label: '/category/news',
				views: 30,
				previousViews: 20,
				isGroup: false,
			},
			true
		);

		expect( screen.getByText( '30' ) ).toBeInTheDocument();
		expect( screen.getByText( '+50%' ) ).toBeInTheDocument();
	} );

	it( 'renders a group row at the same weight as its children', () => {
		renderArchivesField( 'title', { id: 'tags-0', label: 'Tags', views: 42, isGroup: true } );

		expect( screen.getByText( 'Tags' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'strong' ) ).not.toBeInTheDocument();
	} );

	it( 'renders an archive with an unsafe URL as plain text', () => {
		renderArchivesField( 'title', {
			id: 'search-0',
			label: 'javascript:alert(1)',
			views: 12,
			link: 'javascript:alert(1)',
			isGroup: false,
		} );

		expect( screen.getByText( 'javascript:alert(1)' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );

	it( 'links an archive row out to its URL with an external-link icon', () => {
		renderArchivesField( 'title', {
			id: 'tag-analytics',
			label: 'analytics',
			views: 30,
			link: 'https://example.com/tag/analytics/',
			isGroup: false,
		} );

		const link = screen.getByRole( 'link', { name: /analytics.*opens in a new tab/i } );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/tag/analytics/' );
		expect( link ).toHaveAttribute( 'target', '_blank' );
		expect( screen.getByRole( 'img', { name: '(opens in a new tab)' } ) ).toBeInTheDocument();
	} );
} );
