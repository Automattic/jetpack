import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import ProtectOverviewItem from '../overview';

let mockData: Partial< ProtectData >;

jest.mock( '../../../../hooks/use-my-jetpack-connection', () => () => ( {
	isSiteConnected: true,
} ) );
const scanPlanDetail = {
	status: 'active',
	isPluginActive: true,
	hasPaidPlanForProduct: true,
	manageUrl: 'https://example.org/manage',
};
let mockDetail: Record< string, unknown > = scanPlanDetail;

jest.mock( '../../../../data/products/use-product', () => () => ( {
	detail: mockDetail,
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

const setData = (
	scanData: Partial< ProtectData[ 'scanData' ] >,
	threatCount: number | null,
	storedLastChecked: string | null
) => {
	mockData = {
		scanData: scanData as ProtectData[ 'scanData' ],
		threatCount,
		storedLastChecked,
	};
};

describe( 'Protect Overview item with Scan', () => {
	it.each( [
		[
			"Protect's count, without a threat the site fixed",
			{ threats, last_checked: scanned },
			1,
			scanned,
			'1',
		],
		[
			'the threat list when Protect has no count',
			{ threats, last_checked: scanned },
			null,
			null,
			'2',
		],
		[ 'found threats without a scan date', { threats, last_checked: null }, 2, null, '2' ],
		[ 'a zero count once a scan has run', { threats: [], last_checked: scanned }, 0, scanned, '0' ],
		[
			'a zero from the threat list when Protect has no count',
			{ threats: [], last_checked: scanned },
			null,
			null,
			'0',
		],
		[
			'the stored zero count when fetching the status fails after a scan',
			{ threats: [], last_checked: null },
			0,
			scanned,
			'0',
		],
	] )( 'shows %s', ( _, scanData, threatCount, storedLastChecked, shown ) => {
		setData( scanData, threatCount, storedLastChecked );
		render( <ProtectOverviewItem admin /> );

		expect( screen.getByText( shown ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Scan pending' ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'the first scan is running', {}, 0 ],
		[
			'a newer scan date arrives with an older stored count',
			{ threats, last_checked: scanned },
			0,
		],
		[ 'fetching the status fails before the first scan finishes', { error: true }, 0 ],
		[ 'fetching the status fails with nothing stored', { error: true }, null ],
	] )( 'shows a pending badge instead of a count when %s', ( _, scanData, threatCount ) => {
		setData( { threats: [], last_checked: null, ...scanData }, threatCount, null );
		render( <ProtectOverviewItem admin /> );

		expect( screen.getByText( 'Scan pending' ) ).toBeInTheDocument();
		expect( screen.queryByText( '0' ) ).not.toBeInTheDocument();
	} );
} );

describe( 'Protect Overview item without Scan', () => {
	afterEach( () => {
		mockDetail = scanPlanDetail;
	} );

	it.each( [
		[ 'links to the Protect page when the site has it', true, 'https://example.org/manage' ],
		[ "doesn't link to the sales page when the site has no Protect page", false, null ],
	] )( '%s', ( _, hasProtectPage, href ) => {
		mockDetail = {
			status: 'can_upgrade',
			hasPaidPlanForProduct: false,
			hasProtectPage,
			manageUrl: 'https://example.org/manage',
			hostPurchaseUrl: 'https://example.org/upgrade',
		};
		mockData = {} as ProtectData;
		render( <ProtectOverviewItem admin /> );

		const manage = screen.queryByRole( 'link', { name: 'Manage Protect' } );
		expect( manage?.getAttribute( 'href' ) ?? null ).toBe( href );
		expect( screen.getByRole( 'link', { name: /Add malware scanning/ } ) ).toBeInTheDocument();
	} );
} );
