import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useCopyToClipboard } from '@wordpress/compose';
import PreviewError from '..';

jest.mock( '@wordpress/compose', () => ( {
	...jest.requireActual( '@wordpress/compose' ),
	useCopyToClipboard: jest.fn( () => null ),
} ) );
jest.mock( '../../../edit', () => ( {
	PlaceholderWrapper: ( { children } ) => <div>{ children }</div>,
} ) );

describe( 'PreviewError', () => {
	it( 'wires each action and puts the video URL in the copied error', async () => {
		const onRetry = jest.fn();
		const onChooseAnother = jest.fn();
		render(
			<PreviewError guid="AbCd1234" onRetry={ onRetry } onChooseAnother={ onChooseAnother } />
		);

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent( 'We couldn’t load a preview' );
		await userEvent.click( screen.getByRole( 'button', { name: 'Try again' } ) );
		await userEvent.click( screen.getByRole( 'button', { name: 'Choose another video' } ) );

		expect( onRetry ).toHaveBeenCalledTimes( 1 );
		expect( onChooseAnother ).toHaveBeenCalledTimes( 1 );
		expect( jest.mocked( useCopyToClipboard ).mock.calls[ 0 ][ 0 ] ).toContain(
			'https://videopress.com/v/AbCd1234'
		);
	} );

	it( 'explains that sharing is off, without a retry that cannot help', () => {
		render( <PreviewError isSharingOff onRetry={ jest.fn() } onChooseAnother={ jest.fn() } /> );

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			/Sharing is turned off for this video.*Show video sharing menu/
		);
		expect( screen.queryByRole( 'button', { name: 'Try again' } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Choose another video' } ) ).toBeInTheDocument();
	} );
} );
