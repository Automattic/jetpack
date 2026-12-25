import { render, screen } from '@testing-library/react';
import lazyEdit from '../lazy-edit';

jest.mock( '@wordpress/block-editor', () => ( {
	useBlockProps: () => ( { 'data-testid': 'block' } ),
} ) );

describe( 'lazyEdit', () => {
	it( 'loads the edit component only when the block is on screen', async () => {
		const load = jest.fn( () =>
			Promise.resolve( { default: ( { attributes } ) => <p>Hello { attributes.name }</p> } )
		);
		const Edit = lazyEdit( load );
		expect( load ).not.toHaveBeenCalled();

		render( <Edit attributes={ { name: 'Ana' } } /> );

		await expect( screen.findByText( 'Hello Ana' ) ).resolves.toBeInTheDocument();
		expect( load ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows a block wrapper while loading, so the block can be selected and removed', () => {
		const Edit = lazyEdit( () => new Promise( () => {} ) );

		render( <Edit /> );

		expect( screen.getByTestId( 'block' ) ).toBeInTheDocument();
	} );
} );
