/**
 * External dependencies
 */
import {
	getSurfaceDatePolicy,
	isStatsFeatureLocked,
	type StatsFeatureKey,
} from '@jetpack-premium-analytics/data';
import {
	pickDashboardOriginParams,
	pickReportNavigationParams,
	pickReportOriginParams,
	pickReportOriginWindowParams,
} from '@jetpack-premium-analytics/routing';
import { redirect } from '@wordpress/route';
/**
 * Internal dependencies
 */
import { dateWindowRedirect } from '../date-window-redirect';
import { isPremiumAnalyticsSiteConnected } from '../site-readiness';
import { seedDetailDateParams } from './detail-date-seed';
import { getSingleReportPage, isValidEntityId, resolveSingleReportSection } from './registry';

type SingleReportParams = {
	/*
	 * The page's `path`.
	 */
	kind?: string;

	/*
	 * The entity id, validated against the page's `id_pattern`.
	 */
	id?: string;
};

type SingleReportSearch = Record< string, string | undefined >;

/** The params that scope a page to its entity; a page keeps only its own. */
const SCOPE_PARAMS = [ 'post_id', 'author_id', 'company' ] as const;

/**
 * `/report/$kind/$id`: one route for every registered single-report page.
 *
 * The guard resolves `$kind` against the pages the server published, applies the
 * page's plan lock and id rule, then seeds the report window and the entity scope and
 * holds the window to the plan, by the policy of the page's dashboard section.
 */
export const route = {
	beforeLoad: async ( {
		params,
		search,
	}: { params?: SingleReportParams; search?: SingleReportSearch } = {} ) => {
		if ( ! isPremiumAnalyticsSiteConnected() ) {
			throw redirect( { to: '/connect' } );
		}

		const page = getSingleReportPage( params?.kind );
		if ( ! page ) {
			throw redirect( { to: '/' } );
		}

		if ( page.feature && isStatsFeatureLocked( page.feature as StatsFeatureKey ) ) {
			// The locked reports page offers the upgrade; a page without one goes home.
			throw redirect(
				page.reports_page
					? {
							to: '/reports/$report',
							params: { report: page.reports_page } as unknown as never,
							search: pickReportNavigationParams( search ) as unknown as never,
						}
					: { to: '/' }
			);
		}

		const id = params?.id;
		if ( ! isValidEntityId( page, id ) ) {
			throw redirect( { to: '/' } );
		}

		const currentSearch = ( search ?? {} ) as SingleReportSearch;
		const needsScopeSeed = currentSearch[ page.scope_param ] !== id;
		const hasForeignScope = SCOPE_PARAMS.some(
			param => param !== page.scope_param && currentSearch[ param ] !== undefined
		);

		// A settled URL always carries an origin window, so one without it is seeded again.
		const needsOriginSeed = ! Object.keys( pickReportOriginWindowParams( currentSearch ) ).length;

		// A page with inner sections keeps a section the URL names only when it exists.
		const section = resolveSingleReportSection( page, currentSearch.section );
		const needsSectionSeed = !! currentSearch.section && section?.slug !== currentSearch.section;

		const { datePolicy } = getSurfaceDatePolicy( { page } );

		const limited = dateWindowRedirect( currentSearch, datePolicy, {
			seed: () => {
				const reportParams = seedDetailDateParams( currentSearch, id, {
					scopeParam: page.scope_param,
					offersComparison: !! page.with_date_comparison && datePolicy.offersComparison,
				} );
				for ( const param of SCOPE_PARAMS ) {
					delete reportParams[ param ];
				}

				return {
					...reportParams,
					...pickReportOriginParams( currentSearch ),
					...pickDashboardOriginParams( currentSearch ),
					...( section ? { section: section.slug } : {} ),
					[ page.scope_param ]: id,
				};
			},
			needsSeed: needsScopeSeed || needsSectionSeed || needsOriginSeed || hasForeignScope,
			// An arrival opens on a window the reader picked elsewhere, not here, so it gets no notice.
			requested: needsScopeSeed ? undefined : currentSearch,
		} );
		if ( limited ) {
			throw redirect( {
				to: '/report/$kind/$id',
				// The router is built dynamically, so the route has no statically typed params or search.
				params: { kind: page.path, id } as unknown as never,
				replace: true,
				viewTransition: needsScopeSeed,
				search: limited.search as unknown as never,
				state: limited.state,
			} );
		}
	},
};
