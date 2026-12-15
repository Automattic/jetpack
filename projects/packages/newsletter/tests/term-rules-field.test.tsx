import { isSimpleSite } from '@automattic/jetpack-script-data';
import { render, screen, act, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import TermRulesField from '../src/settings/sections/term-rules-field';
import type { ReactNode } from 'react';

type Item = { value: string; label: string; description?: string };
let mockChipSelect: {
	items: Item[];
	chipsContent?: ( value: Item[] ) => ReactNode;
	value: Item[];
	onValueChange: ( items: Item[] ) => void;
};

jest.mock( '@wordpress/ui', () => ( {
	SelectControl: () => null,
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

describe( 'TermRulesField', () => {
	beforeEach( () => {
		jest.mocked( apiFetch ).mockResolvedValue( [] );
	} );

	it.each( [ 'WordPress', 'WordPress.com Simple' ] )(
		'keeps same-name categories distinct in suggestions and saved chips on %s',
		async site => {
			const simple = site === 'WordPress.com Simple';
			jest.mocked( isSimpleSite ).mockReturnValue( simple );
			const onChange = jest.fn();
			const open = ( ids: number[] ) => {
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
				return render(
					<TermRulesField
						taxonomy={ {
							slug: 'category',
							restBase: 'categories',
							hierarchical: true,
							name: 'Categories',
							allItems: 'All Categories',
							searchItems: 'Search Categories',
						} }
						mode="include"
						ids={ ids }
						readOnly={ false }
						onChange={ onChange }
					/>
				);
			};

			const { unmount } = open( [] );
			await waitFor( () => expect( mockChipSelect.items ).toHaveLength( 4 ) );
			const sports = mockChipSelect.items.filter( item => item.label.includes( 'Sport' ) );
			expect( sports ).toEqual( [
				{ value: '2', label: 'Sport', description: 'News' },
				{ value: '3', label: 'Sport', description: 'Travel' },
			] );
			act( () => mockChipSelect.onValueChange( [ sports[ 0 ] ] ) );
			expect( onChange ).toHaveBeenCalledWith( 'category', { ids: [ 2 ] } );

			unmount();
			open( [ 2, 9 ] );
			const chip = await screen.findByLabelText( 'Sport (News)' );
			expect( chip ).toHaveTextContent( 'Sport' );
			expect( chip ).toHaveTextContent( 'News' );
			expect( screen.getByText( 'Deleted (#9)' ) ).toBeInTheDocument();
		}
	);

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
					allItems: 'All Tags',
					searchItems: 'Search Tags',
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

	it( 'names the row after another taxonomy and describes its terms without that name', async () => {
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
				ids={ [] }
				readOnly={ false }
				onChange={ jest.fn() }
			/>
		);

		expect( screen.getByRole( 'group', { name: 'Genres' } ) ).toBeInTheDocument();
		await expect(
			screen.findByText(
				'Posts with any of these terms or their child terms are left out. Leave empty to leave none out.'
			)
		).resolves.toBeInTheDocument();
	} );
} );
