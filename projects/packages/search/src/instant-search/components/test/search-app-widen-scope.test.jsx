jest.mock( '@microsoft/fetch-event-source', () => ( {
	fetchEventSource: jest.fn(),
} ) );
jest.mock( '../../lib/api', () => ( {
	...jest.requireActual( '../../lib/api' ),
	search: () => new Promise( () => {} ),
} ) );

let lastSearchResultsProps = {};
jest.mock( '../search-results', () => props => {
	lastSearchResultsProps = props;
	return null;
} );
jest.mock( '../overlay', () => props => props.children );
jest.mock( '../customizer-event-handler', () => () => null );
jest.mock( '../dom-event-handler', () => () => null );

import { act, render } from '@testing-library/react';
import { Provider } from 'react-redux';
import { SERVER_OBJECT_NAME } from '../../lib/constants';
import store from '../../store';
import { setSearchQuery } from '../../store/actions';
import SearchApp from '../search-app';

beforeEach( () => {
	jest.useFakeTimers();
	window[ SERVER_OBJECT_NAME ] = {
		aiAnswersEnabled: false,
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
	jest.useRealTimers();
	delete window[ SERVER_OBJECT_NAME ];
	delete window._tkq;
} );

it( 'keeps the wider scope in the URL when the button is clicked right after typing', () => {
	render(
		<Provider store={ store }>
			<SearchApp
				enableAnalytics
				shouldIntegrateWithDom={ false }
				shouldCreatePortal={ false }
				initialHref="https://example.com/"
				options={ { siteId: 123, widgets: [], additionalBlogIds: [] } }
				overlayOptions={ { defaultSort: 'relevance' } }
				themeOptions={ { searchInputSelector: '.search-field' } }
			/>
		</Provider>
	);

	act( () => {
		store.dispatch( setSearchQuery( 'roadmap' ) );
		jest.advanceTimersByTime( 300 );
	} );
	act( () => lastSearchResultsProps.onWidenScope( 'group_id', 'hub' ) );
	act( () => jest.advanceTimersByTime( 1000 ) );

	expect( lastSearchResultsProps.staticFilters ).toEqual( { group_id: 'hub' } );
	const query = new URLSearchParams( window.location.search );
	expect( query.get( 's' ) ).toBe( 'roadmap' );
	expect( query.get( 'group_id' ) ).toBe( 'hub' );
	expect( window._tkq ).toContainEqual( [
		'recordEvent',
		'jetpack_instant_search_static_filter_select',
		expect.objectContaining( { filterValue: 'hub', source: 'widen_scope_button' } ),
	] );
} );
