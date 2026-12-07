import { render, screen, act } from '@testing-library/react';
import TermRulesField from '../src/settings/sections/term-rules-field';

const mockTokenField: { value?: string[]; onChange?: ( tokens: string[] ) => void } = {};

jest.mock( '@wordpress/components', () => ( {
	FormTokenField: ( props: { value: string[]; onChange: ( tokens: string[] ) => void } ) => {
		mockTokenField.value = props.value;
		mockTokenField.onChange = props.onChange;
		return (
			<ul>
				{ props.value.map( token => (
					<li key={ token }>{ token }</li>
				) ) }
			</ul>
		);
	},
} ) );

jest.mock( '@wordpress/ui', () => ( {
	SelectControl: () => null,
} ) );

jest.mock( '../src/settings/api', () => ( {
	fetchCategories: jest.fn( () => Promise.resolve( [] ) ),
	fetchTags: jest.fn( () => Promise.resolve( [ { id: 5, name: 'Featured' } ] ) ),
} ) );

describe( 'TermRulesField', () => {
	it( 'keeps a deleted tag as a removable token and drops names that match no tag', async () => {
		const onChange = jest.fn();
		render(
			<TermRulesField
				taxonomy="tags"
				mode="include"
				ids={ [ 5, 9 ] }
				readOnly={ false }
				onChange={ onChange }
			/>
		);

		await expect( screen.findByText( 'Deleted (#9)' ) ).resolves.toBeInTheDocument();
		expect( mockTokenField.value ).toEqual( [ 'Featured', 'Deleted (#9)' ] );

		act( () => mockTokenField.onChange?.( [ 'featured', 'Typo' ] ) );
		expect( onChange ).toHaveBeenCalledWith( 'tags', { ids: [ 5 ] } );
	} );
} );
