import { act, render, screen } from '@testing-library/react';
import { dispatch } from '@wordpress/data';
import { GlobalModals } from '../';
import { store as socialStore } from '../../../social-store';

const mockLoaded = jest.fn();

jest.mock( '../../unified-modal/themed-unified-modal', () => {
	mockLoaded( 'unified' );
	return { __esModule: true, default: () => 'Unified modal' };
} );
jest.mock( '../../manage-connections-modal', () => {
	mockLoaded( 'connections' );
	return { ThemedConnectionsModal: () => 'Connections modal' };
} );

describe( 'GlobalModals', () => {
	it( 'loads each modal only when it opens', async () => {
		render( <GlobalModals /> );
		expect( mockLoaded ).not.toHaveBeenCalled();

		act( () => void dispatch( socialStore ).openUnifiedModal() );
		await expect( screen.findByText( /Unified modal/ ) ).resolves.toBeInTheDocument();
		expect( mockLoaded.mock.calls ).toEqual( [ [ 'unified' ] ] );

		act( () => void dispatch( socialStore ).openConnectionsModal() );
		await expect( screen.findByText( /Connections modal/ ) ).resolves.toBeInTheDocument();
	} );
} );
