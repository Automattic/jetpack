import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import MediaBrowser from '../index';

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: jest.fn() } } ),
} ) );
jest.mock( '../use-page-source', () => () => 'editor' );

const LIMIT_MESSAGE = 'You can select up to 50 items at a time.';

const media = Array.from( { length: 51 }, ( _, i ) => ( {
	ID: `id-${ i }`,
	type: 'image',
	title: `Photo ${ i }`,
	thumbnails: {},
} ) );

const renderBrowser = ( props = {} ) =>
	render(
		<MediaBrowser
			media={ media }
			mediaSource="google_photos"
			multiple
			setPath={ jest.fn() }
			nextPage={ jest.fn() }
			onCopy={ jest.fn() }
			{ ...props }
		/>
	);

describe( 'MediaBrowser selection limit', () => {
	it( 'keeps the selected items at the limit and allows a new selection after deselecting', async () => {
		const user = userEvent.setup( { delay: null } );
		const onCopy = jest.fn();
		renderBrowser( { onCopy } );
		for ( let i = 0; i < 49; i++ ) {
			await user.click( screen.getByRole( 'option', { name: `Select item: Photo ${ i }` } ) );
		}
		expect( screen.queryByText( LIMIT_MESSAGE ) ).not.toBeInTheDocument();

		await user.click( screen.getByRole( 'option', { name: 'Select item: Photo 49' } ) );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( LIMIT_MESSAGE );

		await user.click( screen.getByRole( 'option', { name: 'Select item: Photo 50' } ) );
		expect( screen.getByRole( 'option', { name: 'Select item: Photo 50' } ) ).not.toBeChecked();
		expect( screen.getByRole( 'option', { name: 'Deselect item: Photo 0' } ) ).toBeChecked();

		await user.click( screen.getByRole( 'option', { name: 'Deselect item: Photo 0' } ) );
		expect( screen.getByRole( 'option', { name: 'Select item: Photo 0' } ) ).not.toBeChecked();
		expect( screen.queryByText( LIMIT_MESSAGE ) ).not.toBeInTheDocument();

		await user.click( screen.getByRole( 'option', { name: 'Select item: Photo 50' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Select' } ) );
		expect( onCopy ).toHaveBeenCalledWith( media.slice( 1 ) );
	}, 30000 );

	it( 'preserves single selection behavior', async () => {
		const user = userEvent.setup();
		const onCopy = jest.fn();
		renderBrowser( { multiple: false, onCopy } );
		await user.click( screen.getByRole( 'option', { name: 'Select item: Photo 0' } ) );
		await user.click( screen.getByRole( 'option', { name: 'Select item: Photo 1' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Select' } ) );
		expect( onCopy ).toHaveBeenCalledWith( [ media[ 1 ] ] );
	} );
} );
