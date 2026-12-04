import { needsReportDateParamsSeed } from '@jetpack-premium-analytics/data';
import {
	getConnectionlessSectionSlugs,
	isPremiumAnalyticsInitialSyncFinished,
	isPremiumAnalyticsSiteConnected,
} from '../site-readiness';
import { WIDGET_MODULES_QUERY } from '../use-widget-modules';
import { DASHBOARD_SECTIONS_QUERY } from './hooks/use-dashboard-sections';
import { route } from './route';

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	ensureCoreSettingsReady: jest.fn( () => Promise.resolve() ),
	getPolicyDefaultPreset: jest.fn( () => undefined ),
	getSectionDatePolicy: () => ( { lockedIntervals: [] } ),
	isPresetLockedByPolicy: () => true,
	needsReportDateParamsSeed: jest.fn( () => false ),
	normalizeReportParams: jest.fn( ( search: Record< string, string | undefined > ) => ( {
		from: '2026-06-01T00:00:00',
		to: '2026-06-16T23:59:59',
		...search,
	} ) ),
	// Real semantics, without pulling the data barrel: the seed's comparison
	// stripping is under test here.
	hasComparisonEnabled: ( params: {
		comp?: unknown;
		compare_from?: string;
		compare_to?: string;
	} ) => String( params.comp ) === '1' && !! params.compare_from && !! params.compare_to,
	withDefaultComparison: jest.fn( ( params: Record< string, unknown > ) => ( {
		...params,
		comp: '1',
		compare_from: '2026-05-16T00:00:00',
		compare_to: '2026-05-31T23:59:59',
		compare_preset: 'previous-period',
	} ) ),
	withoutComparison: ( params: Record< string, unknown > ) => {
		const next = { ...params };
		delete next.comp;
		delete next.compare_from;
		delete next.compare_to;
		delete next.compare_preset;
		return next;
	},
} ) );

jest.mock( '../site-readiness', () => ( {
	getConnectionlessSectionSlugs: jest.fn( () => [] ),
	isPremiumAnalyticsSiteConnected: jest.fn( () => true ),
	isPremiumAnalyticsInitialSyncFinished: jest.fn( () => true ),
} ) );

jest.mock( '../stats-date-window', () => ( {
	dashboardSectionOf: ( section?: string ) => section,
	limitStatsDateSearch: jest.fn( () => undefined ),
	dateWindowNotice: () => undefined,
	withoutCarriedYearWindow: ( search: object ) => ( { ...search } ),
} ) );

const mockGetEntityRecords = jest.fn( () => Promise.resolve( [] ) );

jest.mock( '@wordpress/data', () => ( {
	resolveSelect: () => ( { getEntityRecords: mockGetEntityRecords } ),
	useSelect: jest.fn(),
} ) );

jest.mock( '@wordpress/core-data', () => ( {
	store: 'core',
	useEntityRecords: jest.fn(),
} ) );

jest.mock( '@wordpress/route', () => ( {
	redirect: jest.fn( ( options: object ) => ( { isRedirect: true, ...options } ) ),
} ) );

// A search that needs no seeding: the seed check is mocked false.
const settledSearch = {
	from: '2026-06-01T00:00:00',
	to: '2026-06-16T23:59:59',
	interval: 'day',
};

const beforeLoad = ( search?: object ) =>
	route.beforeLoad( { search } as Parameters< typeof route.beforeLoad >[ 0 ] );

describe( 'dashboard route.beforeLoad', () => {
	afterEach( () => {
		jest.clearAllMocks();
	} );

	it( 'redirects to /connect when the site is not connected', async () => {
		( isPremiumAnalyticsSiteConnected as jest.Mock ).mockReturnValueOnce( false );

		await expect( beforeLoad( settledSearch ) ).rejects.toMatchObject( { to: '/connect' } );
	} );

	it( 'opens on a disconnected site with a tab that runs without a connection', async () => {
		( isPremiumAnalyticsSiteConnected as jest.Mock ).mockReturnValueOnce( false );
		( getConnectionlessSectionSlugs as jest.Mock ).mockReturnValueOnce( [ 'woocommerce' ] );

		await expect( beforeLoad( settledSearch ) ).resolves.toBeUndefined();
	} );

	it( 'sends a link to the former Settings tab to the Settings page, with the rest of its search', async () => {
		await expect( beforeLoad( { ...settledSearch, section: 'settings' } ) ).rejects.toEqual(
			expect.objectContaining( { to: '/settings', replace: true, search: settledSearch } )
		);
	} );

	it( 'drops a company scope, which only the AI company page owns, keeping the rest of the search', async () => {
		await expect( beforeLoad( { ...settledSearch, company: 'openai' } ) ).rejects.toEqual(
			expect.objectContaining( { to: '/', replace: true, search: settledSearch } )
		);
	} );

	// Only the store section's data waits on the analytics sync, so an unfinished
	// sync must not hold back the site sections.
	it( 'loads the dashboard before the initial sync finishes', async () => {
		( isPremiumAnalyticsInitialSyncFinished as jest.Mock ).mockReturnValueOnce( false );

		await expect( beforeLoad( settledSearch ) ).resolves.toBeUndefined();
	} );

	it( 're-seeds the date params when they are missing', async () => {
		( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );

		await expect( beforeLoad( {} ) ).rejects.toMatchObject( { to: '/', replace: true } );
	} );

	/**
	 * Run the seed for a search and return the search the redirect writes.
	 *
	 * @param search - The URL search params the route loads with.
	 * @return The seeded search params.
	 */
	async function seededSearch( search: object ): Promise< Record< string, unknown > > {
		( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );

		const thrown = ( await beforeLoad( search ).then(
			() => null,
			( redirectResult: unknown ) => redirectResult
		) ) as { search: Record< string, unknown > } | null;

		if ( ! thrown ) {
			throw new Error( 'expected the seed to redirect' );
		}

		return thrown.search;
	}

	// A hand-edited bare `comp=1` (no compare dates) must not ride through the
	// seed into the URL it writes.
	it( 'drops stray comparison params from the seed', async () => {
		const search = await seededSearch( {
			...settledSearch,
			comp: '1',
			compare_preset: 'previous-period',
			section: 'store',
		} );

		expect( search ).toMatchObject( { section: 'store' } );
		expect( search ).not.toHaveProperty( 'comp' );
		expect( search ).not.toHaveProperty( 'compare_preset' );
	} );

	it( 'seeds the previous-period comparison on a fresh load', async () => {
		const search = await seededSearch( { section: 'traffic' } );

		expect( search ).toMatchObject( {
			section: 'traffic',
			comp: '1',
			compare_preset: 'previous-period',
		} );
	} );

	it( 'keeps a complete comparison through the seed', async () => {
		const search = await seededSearch( {
			comp: '1',
			compare_from: '2026-05-01T00:00:00',
			compare_to: '2026-05-16T23:59:59',
			compare_preset: 'previous-period',
		} );

		expect( search ).toMatchObject( { comp: '1', compare_preset: 'previous-period' } );
	} );
} );

describe( 'dashboard route.loader', () => {
	it( 'requests the dashboard sections and widget modules', () => {
		route.loader();

		expect( mockGetEntityRecords ).toHaveBeenCalledWith(
			'root',
			'dashboardSection',
			DASHBOARD_SECTIONS_QUERY
		);
		expect( mockGetEntityRecords ).toHaveBeenCalledWith(
			'root',
			'widgetModule',
			WIDGET_MODULES_QUERY
		);
	} );
} );
