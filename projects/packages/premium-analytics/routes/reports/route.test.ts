import {
	ensureCoreSettingsReady,
	needsReportDateParamsSeed,
	normalizeReportParams,
} from '@jetpack-premium-analytics/data';
import { isPremiumAnalyticsSiteConnected } from '../site-readiness';
import { limitStatsDateSearch } from '../stats-date-window';
import { getReportDefinition } from './registry';
import { route } from './route';

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	ensureCoreSettingsReady: jest.fn( () => Promise.resolve() ),
	getPolicyDefaultPreset: jest.fn( () => undefined ),
	getSectionDatePolicy: ( section?: string ) => ( { lockedIntervals: [], section } ),
	isStatsFeatureLocked: () => false,
	needsReportDateParamsSeed: jest.fn( () => false ),
	// Carries incoming params through, as the real normalizer keeps the detail scopes.
	normalizeReportParams: jest.fn( ( search: Record< string, string | undefined > ) => ( {
		from: '2026-06-01T00:00:00',
		to: '2026-06-16T23:59:59',
		...search,
	} ) ),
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
} ) );

jest.mock( '../site-readiness', () => ( {
	isPremiumAnalyticsSiteConnected: jest.fn( () => true ),
} ) );

jest.mock( './registry', () => ( {
	getReportDefinition: jest.fn( ( report?: string ) => {
		const definitions: Record< string, object > = {
			authors: {},
			posts: { dashboardSection: 'traffic' },
			earnings: { dashboardSection: 'ads' },
		};
		return report ? definitions[ report ] : undefined;
	} ),
} ) );

jest.mock( '../stats-date-window', () => ( {
	limitStatsDateSearch: jest.fn( () => undefined ),
	dateWindowNotice: () => undefined,
	withoutCarriedYearWindow: ( search: object ) => ( { ...search } ),
} ) );

jest.mock( '@wordpress/route', () => ( {
	redirect: jest.fn( ( options: object ) => ( { isRedirect: true, ...options } ) ),
} ) );

const beforeLoad = ( params?: object, search?: object ) =>
	route.beforeLoad( { params, search } as Parameters< typeof route.beforeLoad >[ 0 ] );

describe( 'report route.beforeLoad', () => {
	afterEach( () => {
		jest.clearAllMocks();
	} );

	it( 'redirects to /connect when the site is not connected', async () => {
		( isPremiumAnalyticsSiteConnected as jest.Mock ).mockReturnValueOnce( false );

		await expect( beforeLoad( { report: 'authors' } ) ).rejects.toMatchObject( {
			to: '/connect',
		} );
	} );

	it( 'redirects home for an unknown report', async () => {
		await expect( beforeLoad( { report: 'unknown' } ) ).rejects.toMatchObject( { to: '/' } );
	} );

	it( 'starts loading the site settings on a URL that already carries its dates', async () => {
		await beforeLoad( { report: 'posts' }, { from: '2026-06-01', to: '2026-06-16' } );

		expect( ensureCoreSettingsReady ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'passes through a settled URL without redirecting', async () => {
		await expect(
			beforeLoad( { report: 'authors' }, { from: '2026-06-01', to: '2026-06-16' } )
		).resolves.toBeUndefined();
	} );

	describe( 'on a report with sections', () => {
		beforeEach( () => {
			( getReportDefinition as jest.Mock ).mockReturnValueOnce( {
				resolveSection: ( value?: string ) => ( value === 'b' ? 'b' : 'a' ),
			} );
		} );

		it( 'replaces a section the report does not own with its default', async () => {
			await expect(
				beforeLoad( { report: 'authors' }, { section: 'bogus' } )
			).rejects.toMatchObject( { search: { section: 'a' }, replace: true } );
		} );

		it( 'passes through a section the report owns', async () => {
			await expect(
				beforeLoad( { report: 'authors' }, { section: 'b' } )
			).resolves.toBeUndefined();
		} );
	} );

	it( 'seeds the previous-period comparison on a fresh load', async () => {
		( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );

		await expect( beforeLoad( { report: 'authors' }, {} ) ).rejects.toMatchObject( {
			search: { comp: '1', compare_preset: 'previous-period' },
		} );
	} );

	it( 'seeds the URL while the site settings are still loading', async () => {
		( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );
		( ensureCoreSettingsReady as jest.Mock ).mockImplementationOnce(
			() => new Promise< void >( () => {} )
		);
		const stalled = new Promise( resolve => setTimeout( resolve, 0, 'stalled' ) );

		await expect(
			Promise.race( [ beforeLoad( { report: 'authors' } ), stalled ] )
		).rejects.toMatchObject( { to: '/reports/$report', search: expect.any( Object ) } );
		expect( ensureCoreSettingsReady ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'drops the detail-page scopes that arrived on the URL while seeding', async () => {
		( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );
		let thrown: { search?: Record< string, unknown > } | undefined;
		try {
			await beforeLoad( { report: 'authors' }, { post_id: '42', author_id: '7' } );
		} catch ( error ) {
			thrown = error as { search?: Record< string, unknown > };
		}

		expect( thrown?.search ).toMatchObject( { from: expect.any( String ) } );
		expect( thrown?.search ).not.toHaveProperty( 'post_id' );
		expect( thrown?.search ).not.toHaveProperty( 'author_id' );
	} );

	it.each( [
		[ 'post_id', '42' ],
		[ 'company', 'openai' ],
	] )(
		'drops the detail-page scope %s from a URL that already carries its dates',
		async ( param, value ) => {
			const redirect = beforeLoad(
				{ report: 'authors' },
				{ from: '2026-06-01', to: '2026-06-07', [ param ]: value }
			);

			await expect( redirect ).rejects.toMatchObject( { search: { from: '2026-06-01' } } );
			await expect( redirect ).rejects.not.toHaveProperty( `search.${ param }` );
		}
	);

	it( 'keeps the dashboard origin through the seeding redirect', async () => {
		( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );
		// The real normalizer drops params it does not own, so the seed has to add `ds` back.
		( normalizeReportParams as jest.Mock ).mockImplementationOnce( () => ( {
			from: '2026-06-01',
		} ) );

		await expect( beforeLoad( { report: 'authors' }, { ds: 'insights' } ) ).rejects.toMatchObject( {
			search: { ds: 'insights' },
		} );
	} );

	const longPreset = { preset: 'last-90-days' };

	it.each( [
		[ 'posts', 'traffic' ],
		[ 'earnings', 'ads' ],
	] )(
		'limits the seed of the %s report by the policy of its %s section',
		async ( report, section ) => {
			( needsReportDateParamsSeed as jest.Mock ).mockReturnValueOnce( true );

			await expect( beforeLoad( { report }, longPreset ) ).rejects.toMatchObject( {
				to: '/reports/$report',
				viewTransition: false,
			} );
			expect( ( limitStatsDateSearch as jest.Mock ).mock.calls ).toEqual( [
				[ expect.any( Object ), { lockedIntervals: [], section }, { requested: longPreset } ],
			] );
		}
	);
} );
