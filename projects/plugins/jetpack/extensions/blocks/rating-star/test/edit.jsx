import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Rating } from '../edit';

describe( 'Rating', () => {
	const setRatingMock = jest.fn();
	const defaultProps = {
		id: 1,
		setRating: setRatingMock,
		children: [ <p key="yo">Things are just fine!</p> ],
	};

	beforeEach( () => {
		setRatingMock.mockClear();
	} );

	test( 'loads and displays children', () => {
		render( <Rating { ...defaultProps } /> );
		expect( screen.getByText( 'Things are just fine!' ) ).toBeInTheDocument();
	} );

	test( 'fires click event handler callbacks', async () => {
		const user = userEvent.setup();
		render( <Rating { ...defaultProps } /> );
		await user.click( screen.getByRole( 'button' ) );
		expect( setRatingMock ).toHaveBeenCalledTimes( 1 );
		expect( setRatingMock ).toHaveBeenCalledWith( defaultProps.id );
	} );

	test.each( [ '{Enter}', ' ' ] )( 'sets the rating when %p is pressed', async key => {
		const user = userEvent.setup();
		render( <Rating { ...defaultProps } /> );
		await user.tab();
		await user.keyboard( key );
		expect( setRatingMock ).toHaveBeenCalledTimes( 1 );
		expect( setRatingMock ).toHaveBeenCalledWith( defaultProps.id );
	} );

	test( 'ignores other keys', async () => {
		const user = userEvent.setup();
		render( <Rating { ...defaultProps } /> );
		await user.tab();
		await user.keyboard( 'a' );
		expect( setRatingMock ).not.toHaveBeenCalled();
	} );

	test( 'exposes an accessible name with rating position and max rating', () => {
		render( <Rating { ...defaultProps } id={ 3 } maxRating={ 5 } /> );
		expect( screen.getByRole( 'button', { name: 'Rate 3 out of 5' } ) ).toBeInTheDocument();
	} );
} );
