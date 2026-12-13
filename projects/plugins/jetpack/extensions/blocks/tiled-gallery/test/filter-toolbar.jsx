import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Toolbar } from '@wordpress/components';
import FilterToolbar from '../filter-toolbar';

const renderInBlockToolbar = props =>
	render(
		<Toolbar label="Block tools">
			<FilterToolbar value={ undefined } onChange={ jest.fn() } { ...props } />
		</Toolbar>
	);

test( 'renders the filter button inside the block toolbar, not as a toolbar of its own', async () => {
	renderInBlockToolbar();
	await expect(
		screen.findByRole( 'button', { name: 'Pick an image filter' } )
	).resolves.toBeInTheDocument();
	expect( screen.getAllByRole( 'toolbar' ) ).toHaveLength( 1 );
} );

test( 'marks the active filter and applies the one clicked', async () => {
	const onChange = jest.fn();
	renderInBlockToolbar( { value: 'sepia', onChange } );
	await userEvent.click( screen.getByRole( 'button', { name: 'Pick an image filter' } ) );
	expect( screen.getByRole( 'menuitemradio', { name: 'Sepia' } ) ).toBeChecked();
	await userEvent.click( screen.getByRole( 'menuitemradio', { name: 'Gingham' } ) );
	expect( onChange ).toHaveBeenCalledWith( 'gingham' );
} );
