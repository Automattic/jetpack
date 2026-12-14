import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import ProtectOverviewItem from '../overview';

let mockData: Partial< ProtectData >;

jest.mock( '../../../../hooks/use-my-jetpack-connection', () => () => ( {
	isSiteConnected: true,
} ) );
jest.mock( '../../../../data/products/use-product', () => () => ( {
	detail: {
		status: 'active',
		isPluginActive: true,
		hasPaidPlanForProduct: true,
		manageUrl: 'https://example.org/manage',
	},
	isLoading: false,
} ) );
jest.mock( '../../../../data/utils/get-my-jetpack-window-state', () => ( {
	getMyJetpackWindowInitialState: () => ( { plugins: {} } ),
} ) );
jest.mock( '../../overview-item/use-status-action', () => () => ( { isPending: false } ) );
jest.mock( '../../../../data/use-simple-query', () => () => ( {
	data: mockData,
	isLoading: false,
	isFetching: false,
	isError: false,
} ) );

const threats = [ { id: 1 }, { id: 2 } ] as unknown as ThreatItem[];
const scanned = '2026-07-20 12:00:00';

describe( 'Protect Overview item with Scan', () => {
	it.each( [
		[ "Protect's count, without a threat the site fixed", threats, 1, scanned, '1' ],
		[ 'the threat list when Protect has no count', threats, null, scanned, '2' ],
		[ 'found threats without a scan date', threats, 2, null, '2' ],
		[ 'a zero count once a scan has run', [], 0, scanned, '0' ],
	] )( 'shows %s', ( _, scanThreats, threatCount, lastChecked, shown ) => {
		mockData = {
			scanData: {
				threats: scanThreats,
				last_checked: lastChecked,
			} as ProtectData[ 'scanData' ],
			threatCount,
		};
		render( <ProtectOverviewItem admin /> );

		expect( screen.getByText( 'Threats found' ) ).toBeInTheDocument();
		expect( screen.getByText( shown ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Scan pending' ) ).not.toBeInTheDocument();
	} );

	it( 'shows a pending badge instead of a count before the first scan finishes', () => {
		mockData = {
			scanData: { threats: [], last_checked: null } as unknown as ProtectData[ 'scanData' ],
			threatCount: 0,
		};
		render( <ProtectOverviewItem admin /> );

		expect( screen.getByText( 'Scan pending' ) ).toBeInTheDocument();
		expect( screen.queryByText( '0' ) ).not.toBeInTheDocument();
	} );

	it( 'shows a stored zero count when the response reports a failed status fetch', () => {
		mockData = {
			scanData: {
				threats: [],
				last_checked: null,
				error: true,
			} as unknown as ProtectData[ 'scanData' ],
			threatCount: 0,
		};
		render( <ProtectOverviewItem admin /> );

		expect( screen.getByText( '0' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Scan pending' ) ).not.toBeInTheDocument();
	} );
} );
