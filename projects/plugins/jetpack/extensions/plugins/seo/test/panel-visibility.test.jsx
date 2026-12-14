import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { HidePanelLink } from '../panel-visibility';

const mockToggle = jest.fn();
const mockNotice = jest.fn();

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: jest.fn() } } ),
} ) );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );
jest.mock( '@wordpress/data', () => ( {
	useDispatch: store =>
		store === 'core/editor'
			? { toggleEditorPanelEnabled: mockToggle }
			: { createSuccessNotice: mockNotice },
	useSelect: () => true,
} ) );

describe( 'HidePanelLink', () => {
	it( 'turns off the post sidebar panel, and offers to undo it', async () => {
		const user = userEvent.setup();
		render( <HidePanelLink placement="document-settings" /> );

		await user.click( screen.getByRole( 'button', { name: 'Hide from this sidebar' } ) );

		// The id is the registered plugin name, then the panel name; a wrong one fails silently.
		expect( mockToggle ).toHaveBeenCalledWith( 'jetpack-seo/jetpack-seo' );

		mockNotice.mock.calls[ 0 ][ 1 ].actions[ 0 ].onClick();
		expect( mockToggle ).toHaveBeenCalledTimes( 2 );
	} );
} );
