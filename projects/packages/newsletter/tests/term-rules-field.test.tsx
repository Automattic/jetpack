import { isSimpleSite } from '@automattic/jetpack-script-data';
import { render, screen, act, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { fetchTerms } from '../src/settings/api';
import { CategoriesProvider } from '../src/settings/categories-context';
import TermRulesField from '../src/settings/sections/term-rules-field';
import type { ReactNode } from 'react';

type Item = { value: string; label: string; description?: string };
let mockChipSelect: {
	disabled: boolean;
	searchPlaceholder: string;
	items: Item[];
	chipsContent?: ( value: Item[] ) => ReactNode;
	value: Item[];
	onValueChange: ( items: Item[] ) => void;
};

jest.mock( '@wordpress/ui', () => ( {
	SelectControl: ( { disabled }: { disabled: boolean } ) => <select disabled={ disabled } />,
	SearchableChipSelectControl: Object.assign(
		( props: typeof mockChipSelect ) => {
			mockChipSelect = props;
			return (
				<ul>
					{ props.chipsContent?.( props.value ) ??
						props.value.map( item => <li key={ item.value }>{ item.label }</li> ) }
				</ul>
			);
		},
		{ ChipWithRemove: 'li' }
	),
} ) );

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: () => ( { wpcom: { blog_id: 123 } } ),
	isSimpleSite: jest.fn(),
} ) );

const category = {
	slug: 'category',
	restBase: 'categories',
	hierarchical: true,
	name: 'Categories',
	allItems: 'All categories',
	searchItems: 'Search categories',
};

describe( 'TermRulesField', () => {
	beforeEach( () => {
		jest.mocked( apiFetch ).mockClear().mockResolvedValue( [] );
	} );

	it.each( [ 'WordPress', 'WordPress.com Simple' ] )(
		'keeps same-name categories distinct in suggestions and saved chips on %s',
		async site => {
			const simple = site === 'WordPress.com Simple';
			jest.mocked( isSimpleSite ).mockReturnValue( simple );
			const onChange = jest.fn();
			const categories = [
				{ id: 1, name: 'News', parent: 0 },
				{ id: 2, name: 'Sport', parent: 1 },
				{ id: 3, name: 'Sport', parent: 4 },
				{ id: 4, name: 'Travel', parent: 0 },
			];
			for ( const page of [ categories.slice( 0, 3 ), categories.slice( 3 ) ] ) {
				jest.mocked( apiFetch ).mockResolvedValueOnce(
					simple
						? {
								terms: page.map( ( { id, ...term } ) => ( { ID: id, ...term } ) ),
								found: categories.length,
							}
						: { json: async () => page, headers: { get: () => '2' } }
				);
			}
			const field = ( ids: number[] ) => (
				<TermRulesField
					taxonomy={ category }
					mode="include"
					ids={ ids }
					readOnly={ false }
					onChange={ onChange }
				/>
			);
			const { rerender } = render( field( [ 2 ] ), { wrapper: CategoriesProvider } );
			expect( mockChipSelect ).toMatchObject( {
				disabled: true,
				searchPlaceholder: 'Loading categories…',
				value: [],
			} );
			expect( screen.getByRole( 'combobox' ) ).toBeDisabled();
			await waitFor( () => expect( mockChipSelect.items ).toHaveLength( 4 ) );
			expect( mockChipSelect.disabled ).toBe( false );
			expect( screen.getByRole( 'combobox' ) ).toBeEnabled();
			expect( screen.getByLabelText( 'Sport (News)' ) ).toBeInTheDocument();
			expect( onChange ).not.toHaveBeenCalled();
			rerender( field( [] ) );
			const sports = mockChipSelect.items.filter( item => item.label.includes( 'Sport' ) );
			expect( sports ).toEqual( [
				{ value: '2', label: 'Sport', description: 'News' },
				{ value: '3', label: 'Sport', description: 'Travel' },
			] );
			act( () => mockChipSelect.onValueChange( [ sports[ 0 ] ] ) );
			expect( onChange ).toHaveBeenCalledWith( 'category', { ids: [ 2 ] } );

			rerender( <></> );
			rerender( field( [ 2, 9 ] ) );
			expect( apiFetch ).toHaveBeenCalledTimes( 2 );
			const chip = screen.getByLabelText( 'Sport (News)' );
			expect( chip ).toHaveTextContent( 'Sport' );
			expect( chip ).toHaveTextContent( 'News' );
			expect( screen.getByText( 'Deleted (#9)' ) ).toBeInTheDocument();
		}
	);

	it( 'preserves saved categories on failure and retries only when reopened', async () => {
		jest.mocked( isSimpleSite ).mockReturnValue( false );
		jest.mocked( apiFetch ).mockRejectedValueOnce( new Error( 'Offline' ) );
		const onChange = jest.fn();
		const field = (
			<TermRulesField
				taxonomy={ category }
				mode="exclude"
				ids={ [ 3, 5 ] }
				readOnly={ false }
				onChange={ onChange }
			/>
		);
		const { rerender } = render( field, { wrapper: CategoriesProvider } );

		await waitFor( () =>
			expect( mockChipSelect ).toMatchObject( {
				disabled: true,
				searchPlaceholder: 'Failed to load categories',
				value: [],
			} )
		);
		expect( screen.getByRole( 'combobox' ) ).toBeDisabled();
		expect( apiFetch ).toHaveBeenCalledTimes( 1 );

		rerender( <></> );
		jest.mocked( apiFetch ).mockResolvedValueOnce( {
			json: async () => [
				{ id: 3, name: 'News' },
				{ id: 5, name: 'Travel' },
			],
			headers: { get: () => '1' },
		} );
		rerender( field );
		expect( mockChipSelect.searchPlaceholder ).toBe( 'Loading categories…' );
		await expect( screen.findByText( 'News' ) ).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Travel' ) ).toBeInTheDocument();
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect( onChange ).not.toHaveBeenCalled();
	} );

	it( 'keeps a deleted tag as a removable chip and saves the chosen IDs', async () => {
		jest
			.mocked( apiFetch )
			.mockResolvedValueOnce( [] )
			.mockResolvedValueOnce( [ { id: 5, name: 'Featured' } ] );
		const onChange = jest.fn();
		render(
			<TermRulesField
				taxonomy={ {
					slug: 'post_tag',
					restBase: 'tags',
					hierarchical: false,
					name: 'Tags',
					allItems: 'All tags',
					searchItems: 'Search tags',
				} }
				mode="include"
				ids={ [ 5, 9 ] }
				readOnly={ false }
				onChange={ onChange }
			/>
		);

		await expect( screen.findByText( 'Deleted (#9)' ) ).resolves.toBeInTheDocument();
		expect( mockChipSelect.value.map( item => item.label ) ).toEqual( [
			'Featured',
			'Deleted (#9)',
		] );

		act( () => mockChipSelect.onValueChange( [ { value: '5', label: 'Featured' } ] ) );
		expect( onChange ).toHaveBeenCalledWith( 'post_tag', { ids: [ 5 ] } );
	} );

	it( 'looks up saved tags beyond the REST API page limit', async () => {
		const ids = Array.from( { length: 101 }, ( _, index ) => index + 1 );
		jest.mocked( apiFetch ).mockImplementation( async ( { path } ) => {
			const included = new URL( path!, 'https://example.com' ).searchParams.get( 'include' );
			return included!
				.split( ',' )
				.slice( 0, 100 )
				.map( id => ( { id: Number( id ), name: id } ) );
		} );
		const terms = await fetchTerms( 'tags', { ids } );
		expect( terms.map( term => term.id ) ).toEqual( ids );
	} );

	it( 'names the row after another taxonomy and describes its terms without that name', async () => {
		jest.mocked( apiFetch ).mockResolvedValue( [ { id: 2, name: 'Drama' } ] );
		render(
			<TermRulesField
				taxonomy={ {
					slug: 'genre',
					restBase: 'genres',
					hierarchical: true,
					name: 'Genres',
					allItems: 'All Genres',
					searchItems: 'Search Genres',
				} }
				mode="exclude"
				ids={ [ 2 ] }
				readOnly={ false }
				onChange={ jest.fn() }
			/>
		);

		expect( screen.getByRole( 'group', { name: 'Genres' } ) ).toBeInTheDocument();
		await expect(
			screen.findByText( 'Posts with any of these terms or their child terms are left out.' )
		).resolves.toBeInTheDocument();
	} );
} );
