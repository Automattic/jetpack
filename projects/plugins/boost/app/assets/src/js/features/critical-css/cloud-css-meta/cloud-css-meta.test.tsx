/* eslint-disable jest-dom/prefer-in-document -- This Jest project does not load jest-dom. */
import { fireEvent, render, screen } from '@testing-library/react';
import CloudCssMeta from './cloud-css-meta';
import type { CriticalCssState } from '../lib/stores/critical-css-state-types';

const generated: CriticalCssState = {
	status: 'generated',
	providers: [
		{ key: 'front', label: 'Front page', urls: [ '/' ], success_ratio: 1, status: 'success' },
		{ key: 'posts', label: 'Posts', urls: [ '/post' ], success_ratio: 0, status: 'error' },
	],
};
let mockState = generated;
const mockRetry = jest.fn();
jest.mock( '../lib/stores/critical-css-state', () => ( {
	useRegenerateCriticalCssAction: () => ( { mutate: jest.fn() } ),
	useCriticalCssState: () => [ mockState ],
} ) );
jest.mock( '../lib/use-retry-regenerate', () => ( {
	useRetryRegenerate: () => [ false, mockRetry ],
} ) );
jest.mock( '$lib/utils/analytics', () => ( { recordBoostEvent: jest.fn() } ) );

afterEach( () => {
	mockState = generated;
} );

test( 'shows only the automatic generation note', () => {
	render( <CloudCssMeta /> );
	expect(
		screen.getByText(
			'Boost will automatically generate your Critical CSS whenever you make changes.'
		)
	).toBeTruthy();
	expect( screen.queryByRole( 'button', { name: 'Regenerate' } ) ).toBeNull();
	expect( screen.queryByText( /could not be automatically generated/ ) ).toBeNull();
} );

test( 'does not call an unconfirmed request a failure', () => {
	mockState = { status: 'error', status_error: 'http_request_failed', providers: [] };
	render( <CloudCssMeta /> );

	expect(
		screen.getByText( /^Boost couldn't confirm that the optimization started/ )
	).toBeTruthy();
	expect( screen.queryByText( 'Failed to generate Critical CSS' ) ).toBeNull();
	expect( screen.queryByText( /http_request_failed/ ) ).toBeNull();

	// eslint-disable-next-line testing-library/prefer-user-event -- This project does not provide user-event.
	fireEvent.click( screen.getByRole( 'button', { name: 'Try again' } ) );
	expect( mockRetry ).toHaveBeenCalledTimes( 1 );
} );

test( 'shows the text of any other error', () => {
	mockState = { status: 'error', status_error: 'Too Many Requests', providers: [] };
	render( <CloudCssMeta /> );

	expect( screen.getByText( 'Failed to generate Critical CSS' ) ).toBeTruthy();
	expect( screen.getByText( 'Error: Too Many Requests' ) ).toBeTruthy();
} );
