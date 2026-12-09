import { render, screen, act } from '@testing-library/react';
import TermRulesField from '../src/settings/sections/term-rules-field';

type Item = { value: string; label: string };
const mockChipSelect: { value?: Item[]; onValueChange?: ( items: Item[] ) => void } = {};

jest.mock( '@wordpress/ui', () => ( {
	SelectControl: () => null,
	SearchableChipSelectControl: ( props: {
		value: Item[];
		onValueChange: ( items: Item[] ) => void;
	} ) => {
		mockChipSelect.value = props.value;
		mockChipSelect.onValueChange = props.onValueChange;
		return (
			<ul>
				{ props.value.map( item => (
					<li key={ item.value }>{ item.label }</li>
				) ) }
			</ul>
		);
	},
} ) );

jest.mock( '../src/settings/api', () => ( {
	fetchCategories: jest.fn( () => Promise.resolve( [] ) ),
	fetchTerms: jest.fn( ( restBase: string, query?: { ids?: number[] } ) =>
		Promise.resolve( query?.ids ? [ { id: 5, name: 'Featured' } ] : [] )
	),
} ) );

describe( 'TermRulesField', () => {
	it( 'keeps a deleted tag as a removable chip and saves the chosen IDs', async () => {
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
		expect( mockChipSelect.value?.map( item => item.label ) ).toEqual( [
			'Featured',
			'Deleted (#9)',
		] );

		act( () => mockChipSelect.onValueChange?.( [ { value: '5', label: 'Featured' } ] ) );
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
