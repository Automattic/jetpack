/**
 * External dependencies
 */
import { queryClient } from '@jetpack-premium-analytics/data';
import { QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { setMockRouteSearch } from '../../../tests/js/route-test-utils';
import AiPagesReportPage from './page';

jest.mock(
	'@wordpress/route',
	() => jest.requireActual( '../../../tests/js/route-test-utils' ).mockWordPressRoute
);

describe( 'AiPagesReportPage', () => {
	beforeEach( () => {
		queryClient.clear();
	} );

	it( 'asks for a shorter period, not an empty table, past what the table serves', () => {
		setMockRouteSearch( { from: '2023-11-08', to: '2026-11-07', interval: 'month' } );

		render(
			<QueryClientProvider client={ queryClient }>
				<AiPagesReportPage />
			</QueryClientProvider>
		);

		expect( screen.getByText( 'Choose a shorter period' ) ).toBeInTheDocument();
	} );
} );
