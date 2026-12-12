import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { OVERLAY_SEARCH_BOX_INPUT_CLASS_NAME, SERVER_OBJECT_NAME } from '../../lib/constants';
import SearchResults from '../search-results';

jest.mock( '../answers-panel', () => () => null );
jest.mock( '../jetpack-colophon', () => () => null );
jest.mock( '../search-form', () => () => null );
jest.mock( '../sidebar', () => () => (
	<label htmlFor="test-article-filter">
		<input id="test-article-filter" type="checkbox" />
		Articles
	</label>
) );
jest.mock( '../search-result', () => () => (
	<li>
		<a href="https://example.com/result">Example result</a>
	</li>
) );
jest.mock( '../tabbed-search-filters', () => () => null );

it.each( [ 'click', 'Enter', ' ' ] )(
	'updates the filters disclosure state using %s',
	async input => {
		const user = userEvent.setup();
		render(
			<SearchResults response={ {} } searchQuery="" widgets={ [ {} ] } highlightColor="#ffffff" />
		);
		const toggle = screen.getByRole( 'button', { name: 'Filters' } );
		expect( screen.getByTestId( 'search-results-secondary' ) ).toHaveAttribute(
			'id',
			toggle.getAttribute( 'aria-controls' )
		);
		expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );

		const activate = async () => {
			if ( input === 'click' ) {
				await user.click( toggle );
			} else {
				toggle.focus();
				await user.keyboard( input === 'Enter' ? '{Enter}' : ' ' );
			}
		};

		await activate();
		expect( toggle ).toHaveAttribute( 'aria-expanded', 'true' );
		await activate();
		expect( toggle ).toHaveAttribute( 'aria-expanded', 'false' );
	}
);

it( 'tabs through filters before search results when the panel is opened', async () => {
	const user = userEvent.setup();
	render(
		<SearchResults
			response={ { total: 1, results: [ {} ] } }
			searchQuery="example"
			widgets={ [ {} ] }
			highlightColor="#ffffff"
		/>
	);

	await user.tab();
	expect( screen.getByRole( 'button', { name: 'Close search results' } ) ).toHaveFocus();
	await user.tab();
	expect( screen.getByRole( 'button', { name: 'Filters' } ) ).toHaveFocus();
	await user.keyboard( '{Enter}' );
	await user.tab();
	expect( screen.getByRole( 'checkbox', { name: 'Articles' } ) ).toHaveFocus();
	await user.tab();
	expect( screen.getByRole( 'link', { name: 'Example result' } ) ).toHaveFocus();
} );

describe( 'widen-scope empty state', () => {
	let searchInput;

	beforeEach( () => {
		searchInput = document.createElement( 'input' );
		searchInput.className = OVERLAY_SEARCH_BOX_INPUT_CLASS_NAME;
		document.body.appendChild( searchInput );
		window[ SERVER_OBJECT_NAME ] = {
			staticFilters: [
				{
					filter_id: 'group_id',
					selected: 'team',
					values: [
						{ name: 'Team site', value: 'team' },
						{ name: 'Everywhere', value: '__NO_GROUP__' },
					],
					widen_scope: { value: '__NO_GROUP__', label: 'Search everywhere' },
				},
			],
		};
	} );

	afterEach( () => {
		searchInput.remove();
		delete window[ SERVER_OBJECT_NAME ];
	} );

	it( 'names the scope, switches the scoped filter and keeps focus in the overlay on a zero-result search', async () => {
		const user = userEvent.setup();
		const onWidenScope = jest.fn();
		render(
			<SearchResults
				response={ { total: 0, results: [] } }
				searchQuery="roadmap"
				staticFilters={ { group_id: 'team' } }
				onWidenScope={ onWidenScope }
				highlightColor="#ffffff"
			/>
		);

		expect( screen.getByRole( 'heading' ) ).toHaveTextContent(
			'Nothing in Team site matches “roadmap”'
		);
		await user.click( screen.getByRole( 'button', { name: 'Search everywhere' } ) );
		expect( onWidenScope ).toHaveBeenCalledWith( 'group_id', '__NO_GROUP__' );
		expect( searchInput ).toHaveFocus();
	} );

	it.each( [
		[ 'there are results', { total: 1, results: [ {} ] }, 'roadmap' ],
		[ 'the query is empty', { total: 0, results: [] }, '' ],
	] )( 'does not offer to widen the scope when %s', ( _, response, searchQuery ) => {
		render(
			<SearchResults
				response={ response }
				searchQuery={ searchQuery }
				staticFilters={ { group_id: 'team' } }
				onWidenScope={ jest.fn() }
				highlightColor="#ffffff"
			/>
		);

		expect( screen.queryByRole( 'button', { name: 'Search everywhere' } ) ).not.toBeInTheDocument();
	} );
} );
