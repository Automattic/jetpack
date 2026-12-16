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
		// The P2 shape: `__NO_GROUP__` searches only the current site and sends no group_id.
		window[ SERVER_OBJECT_NAME ] = {
			staticFilters: [
				{
					filter_id: 'group_id',
					type: 'group',
					selected: '__NO_GROUP__',
					values: [
						{ name: 'Team P2', value: '__NO_GROUP__' },
						{ name: 'Whole workspace', value: 'hub' },
					],
					widen_scope: { value: 'hub', label: 'Search the whole workspace' },
				},
			],
		};
	} );

	afterEach( () => {
		searchInput.remove();
		delete window[ SERVER_OBJECT_NAME ];
	} );

	const showEmptyState = onWidenScope => {
		render(
			<SearchResults
				response={ { total: 0, results: [] } }
				searchQuery="roadmap"
				staticFilters={ { group_id: '__NO_GROUP__' } }
				onWidenScope={ onWidenScope }
				highlightColor="#ffffff"
			/>
		);
		return screen.getByRole( 'button', { name: 'Search the whole workspace' } );
	};

	it( 'names the scope, widens it and moves focus to the search box on a keyboard press', async () => {
		const user = userEvent.setup();
		const onWidenScope = jest.fn();
		const widenButton = showEmptyState( onWidenScope );

		expect( screen.getByRole( 'heading' ) ).toHaveTextContent(
			'Nothing in Team P2 matches “roadmap”'
		);
		widenButton.focus();
		await user.keyboard( '{Enter}' );
		expect( onWidenScope ).toHaveBeenCalledWith( 'group_id', 'hub' );
		expect( searchInput ).toHaveFocus();
	} );

	it( 'widens the scope and leaves focus alone on a tap', async () => {
		const user = userEvent.setup();
		const onWidenScope = jest.fn();
		await user.click( showEmptyState( onWidenScope ) );

		expect( onWidenScope ).toHaveBeenCalledWith( 'group_id', 'hub' );
		expect( searchInput ).not.toHaveFocus();
	} );

	it.each( [
		[ 'there are results', { total: 1, results: [ {} ] }, 'roadmap' ],
		[ 'the query is empty', { total: 0, results: [] }, '' ],
	] )( 'does not offer to widen the scope when %s', ( _, response, searchQuery ) => {
		render(
			<SearchResults
				response={ response }
				searchQuery={ searchQuery }
				staticFilters={ { group_id: '__NO_GROUP__' } }
				onWidenScope={ jest.fn() }
				highlightColor="#ffffff"
			/>
		);

		expect(
			screen.queryByRole( 'button', { name: 'Search the whole workspace' } )
		).not.toBeInTheDocument();
	} );
} );
