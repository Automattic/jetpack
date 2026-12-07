import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import GenerateAllBox from '../generate-all-box';

let mockStatus;
const mockMenu = jest.fn();

jest.mock( '../use-seo-status', () => () => mockStatus );
jest.mock( '../seo-generate-menu', () => props => {
	mockMenu( props );
	return props.children;
} );
jest.mock( '@wordpress/ui', () => ( {
	Menu: {
		Group: ( { children } ) => children,
		GroupLabel: () => null,
		ItemLabel: ( { children } ) => children,
		CheckboxItem: ( { children, checked, disabled, onCheckedChange, suffix } ) => (
			// eslint-disable-next-line jsx-a11y/label-has-associated-control -- The input is nested in the label.
			<label>
				<input
					type="checkbox"
					checked={ checked }
					disabled={ disabled }
					onChange={ event => onCheckedChange( event.target.checked ) }
				/>
				{ children }
				{ suffix }
			</label>
		),
	},
} ) );

const lastMenuProps = () => mockMenu.mock.calls.at( -1 )[ 0 ];
const renderBox = () => render( <GenerateAllBox placement="jetpack-sidebar" canUseJetpackAi /> );

describe( 'GenerateAllBox', () => {
	beforeEach( () => {
		mockMenu.mockClear();
		mockStatus = { hasTitle: false, hasDescription: true, images: [ true, false, false ] };
	} );

	it( 'starts with the empty fields ticked and the filled ones left alone', () => {
		renderBox();

		expect( lastMenuProps().features ).toEqual( [ 'seo-title', 'images-alt-text' ] );
		expect( screen.getByRole( 'checkbox', { name: /SEO description/ } ) ).not.toBeChecked();
		expect( screen.getByText( '2 of 3 missing' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Write these for me' ) ).toBeInTheDocument();
	} );

	it( 'redoes a filled field once it is ticked', async () => {
		const user = userEvent.setup();
		renderBox();

		await user.click( screen.getByRole( 'checkbox', { name: /SEO description/ } ) );

		expect( lastMenuProps().features ).toContain( 'seo-meta-description' );
	} );

	it( 'has nothing to generate once everything is unticked', async () => {
		const user = userEvent.setup();
		renderBox();

		await user.click( screen.getByRole( 'checkbox', { name: /SEO title/ } ) );
		await user.click( screen.getByRole( 'checkbox', { name: /Image alt text/ } ) );

		expect( lastMenuProps().features ).toEqual( [] );
		expect( lastMenuProps().disabled ).toBe( true );
	} );

	it( 'never asks for alt text on a post without images', () => {
		mockStatus = { hasTitle: false, hasDescription: false, images: [] };
		renderBox();

		expect( screen.getByRole( 'checkbox', { name: /Image alt text/ } ) ).toBeDisabled();
		expect( lastMenuProps().features ).toEqual( [ 'seo-title', 'seo-meta-description' ] );
	} );

	it( 'says so when there is nothing left to fill', () => {
		mockStatus = { hasTitle: true, hasDescription: true, images: [ true ] };
		renderBox();

		expect( screen.getByText( 'All fields filled' ) ).toBeInTheDocument();
		expect( lastMenuProps().disabled ).toBe( true );
	} );
} );
