import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
import { moduleSwitchKey, useRequestedSwitches } from '../../../data/requested-switch-state';
import { getHiddenFeatures } from '../../../data/utils/get-my-jetpack-window-state';
import { getFeatureModuleSlug, useFeaturesNeedsAccount, withAccountNeeded } from './feature-state';
import { MODULE_UPGRADE_FEATURES, PRODUCT_MODULES } from './mappings';
import { getFeatureUnavailableReason, getModuleAvailability } from './module-availability';
import { compareModulesByName, hasSearch, moduleFields, rankBy, searchTerms } from './search';
import { useAllJetpackModules } from './use-all-jetpack-modules';
import { matchesFilter } from './use-feature-filter';
import type { FeatureState } from './feature-state';
import type { FeatureFilter } from './use-feature-filter';
import type { MyJetpackModule } from '../../../types';

export type MoreFeaturesGroup = {
	label: string;
	states: FeatureState[];
};

/**
 * A module as a feature row, so every surface here reads the state the main features do.
 *
 * The synthesized feature carries no plan and is not essential, which is what those filters
 * should answer for a module.
 *
 * @param $module      - The module.
 * @param requested    - Switch key to the value asked of it, for a switch still in flight.
 * @param needsAccount - Whether the site has no connected owner and the current admin is not linked.
 * @param groups       - The filter pills its heading puts it under, such as Security.
 * @param upgrade      - Where the plan that includes the module is sold, when a main feature sells it.
 * @return The module's state.
 */
export function getModuleFeatureState(
	$module: MyJetpackModule,
	requested: Record< string, boolean >,
	needsAccount = false,
	groups: string[] = [],
	upgrade?: MainFeature[ 'upgrade' ]
): FeatureState {
	const asked = requested[ moduleSwitchKey( $module.module ) ];

	const state: FeatureState = {
		feature: {
			slug: $module.module,
			name: $module.name,
			description: $module.description,
			plans: [],
			groups,
			essential: false,
			...( upgrade && { upgrade } ),
		} as MainFeature,
		status: ( asked ?? $module.activated ) ? 'active' : 'inactive',
		isSwitching: asked !== undefined,
		control: { kind: 'module', module: $module },
	};
	if (
		needsAccount &&
		$module.requires_user_connection &&
		$module.override !== 'inactive' &&
		! getModuleAvailability( $module ).isMultisiteBlocked
	) {
		// Keeps the value a switch in flight asked for.
		return { ...withAccountNeeded( state, $module ), status: state.status };
	}
	return getFeatureUnavailableReason( state ) ? { ...state, status: 'inactive' } : state;
}

/**
 * A settings entry as a feature row: no switch, its status from the setting, and Configure to open its
 * panel, disabled beside Upgrade where the plan lacks the setting.
 *
 * @param entry  - The settings entry.
 * @param groups - The filter pills its heading puts it under.
 * @return The entry's state.
 */
export function getSettingsEntryFeatureState(
	entry: MainFeatureSettingsEntry,
	groups: string[] = []
): FeatureState {
	const feature = {
		slug: entry.slug,
		name: entry.name,
		description: entry.description,
		plans: [],
		groups,
		essential: false,
		...( entry.upgrade && { upgrade: entry.upgrade } ),
	} as MainFeature;

	// Sold like a plan-driven feature, and with no panel to open until the plan includes it.
	if ( entry.upgrade ) {
		return { feature, status: 'inactive', control: { kind: 'plan' }, settingsEntry: true };
	}

	return {
		feature,
		status: entry.status === 'inactive' ? 'inactive' : 'active',
		control: { kind: 'none' },
		settingsEntry: true,
		...( entry.status === 'needs-setup' && { needsSetup: true as const } ),
	};
}

/**
 * The module a row was built from, for the rows that have one.
 *
 * @param state - A row from one of these groups.
 * @return The module, or null.
 */
function getStateModule( state: FeatureState ): MyJetpackModule | null {
	return state.control.kind === 'module' ? state.control.module : null;
}

/**
 * Sort the modules the feature list leaves out under their headings.
 *
 * @param features       - The main features, whose modules are already on the tab.
 * @param groups         - The headings, each naming its modules.
 * @param modules        - Every Jetpack module on the site.
 * @param productModules - Product slug to module slug, where the two differ. Ungated, unlike
 *                       the map the cards resolve from: a module a pre-release gate hides on
 *                       its own card is still that card's, and must not surface here instead.
 * @param requested      - Switch key to the value asked of it.
 * @param hidden         - Modules that do not apply to the site, left out entirely.
 * @param needsAccount   - Whether the site has no connected owner and the current admin is not linked.
 * @param entries        - Settings entries the site has, each listed under the heading that names it.
 * @return Non-empty groups by label, each sorted by name, with eligible ungrouped modules under Other, last.
 */
export function groupMoreFeatures(
	features: MainFeature[],
	groups: MainFeatureModuleGroup[],
	modules: Record< string, MyJetpackModule >,
	productModules: Record< string, string >,
	requested: Record< string, boolean >,
	hidden: ReadonlySet< string > = new Set(),
	needsAccount = false,
	entries: MainFeatureSettingsEntry[] = []
): MoreFeaturesGroup[] {
	const groupOf = new Map(
		groups.flatMap( ( group, index ) => group.modules.map( slug => [ slug, index ] as const ) )
	);
	const covered = new Set(
		features.map( feature => getFeatureModuleSlug( feature, productModules ) )
	);
	const grouped = groups.map( group => ( { label: group.label, states: [] as FeatureState[] } ) );
	const other: FeatureState[] = [];

	// One pass over the name-sorted modules, so every group reads A to Z.
	for ( const $module of Object.values( modules ).sort( compareModulesByName ) ) {
		// The Modules screen hides these legacy features too.
		if (
			$module.module === 'vaultpress' ||
			$module.module === 'custom-content-types' ||
			covered.has( $module.module ) ||
			hidden.has( $module.module )
		) {
			continue;
		}

		const index = groupOf.get( $module.module );
		( index === undefined ? other : grouped[ index ].states ).push(
			getModuleFeatureState(
				$module,
				requested,
				needsAccount,
				index === undefined ? undefined : groups[ index ].groups,
				features.find( ( { slug } ) => slug === MODULE_UPGRADE_FEATURES[ $module.module ] )?.upgrade
			)
		);
	}
	for ( const entry of entries ) {
		const index = groups.findIndex( group => group.settings?.includes( entry.slug ) );
		const target = index === -1 ? other : grouped[ index ].states;
		target.push( getSettingsEntryFeatureState( entry, groups[ index ]?.groups ) );
		target.sort( ( a, b ) => a.feature.name.localeCompare( b.feature.name ) );
	}

	// Sorted on the translated label, so the order holds in every locale.
	grouped.sort( ( a, b ) => a.label.localeCompare( b.label ) );

	return [ ...grouped, { label: __( 'Other', 'jetpack-my-jetpack' ), states: other } ].filter(
		group => group.states.length > 0
	);
}

/**
 * Narrow the groups to what the filter or search shows, dropping any left empty.
 *
 * A search replaces the filter and ranks the modules, as it does for the main features.
 *
 * @param groups   - The grouped modules.
 * @param filter   - The active filter.
 * @param search   - The search term.
 * @param migrated - Whether the search came from a classic Modules screen link, which also matches long descriptions and tags.
 * @return The groups still showing something.
 */
export function filterMoreFeatures(
	groups: MoreFeaturesGroup[],
	filter: FeatureFilter,
	search: string,
	migrated = false
): MoreFeaturesGroup[] {
	const terms = hasSearch( search ) ? searchTerms( search ) : null;

	if ( terms ) {
		const states = rankBy(
			groups.flatMap( group => group.states ),
			terms,
			state => {
				const $module = getStateModule( state );

				return $module
					? moduleFields( $module, migrated )
					: [ { value: state.feature.name, weight: 3 } ];
			}
		).map( ( { item } ) => item );

		return states.length ? [ { label: '', states } ] : [];
	}

	return groups
		.map( group => ( {
			...group,
			// A module being switched stays put, for the reason the main list keeps its card.
			states: group.states.filter( state => matchesFilter( state, filter ) || state.isSwitching ),
		} ) )
		.filter( group => group.states.length > 0 );
}

/**
 * Modules on their way out, offered only to a site already running them.
 *
 * @return The slugs.
 */
export function getDeprecatedModules(): string[] {
	return window.myJetpackInitialState?.deprecatedModules ?? [];
}

// Module-scoped so a module switched off here keeps its row, and its switch back on, until a reload.
let deprecatedActiveOnLoad: ReadonlySet< string > | null = null;

/**
 * The deprecated modules to leave out: those that were off when the modules first loaded.
 *
 * @param modules - Every Jetpack module on the site.
 * @return The slugs to leave out.
 */
export function getHiddenModules( modules: Record< string, MyJetpackModule > ): Set< string > {
	// The store starts out as `{}`, not undefined: taking that as the page-load state would hide
	// a module the moment it is switched off.
	const deprecated = getDeprecatedModules();
	if ( ! deprecatedActiveOnLoad && Object.keys( modules ).length ) {
		deprecatedActiveOnLoad = new Set( deprecated.filter( slug => modules[ slug ]?.activated ) );
	}

	return new Set( deprecated.filter( slug => ! deprecatedActiveOnLoad?.has( slug ) ) );
}

/**
 * Jetpack's other modules, grouped for the Features tab.
 *
 * Empty unless Jetpack is active and its modules have loaded: only Jetpack serves the list.
 *
 * @param state - The Features tab's state.
 * @return The grouped modules.
 */
export function useMoreFeatures( state: MainFeaturesState ): MoreFeaturesGroup[] {
	const { modules } = useAllJetpackModules();
	const needsAccount = useFeaturesNeedsAccount();
	// Read here rather than in each row, so a switch in flight is answered once per module.
	const requested = useRequestedSwitches();

	return useMemo(
		() =>
			state.jetpack === 'active' && modules && state.module_groups?.length
				? groupMoreFeatures(
						state.features,
						state.module_groups,
						modules,
						PRODUCT_MODULES,
						requested,
						new Set( [
							...getHiddenModules( modules ),
							...( state.hidden_modules ?? getHiddenFeatures() ),
						] ),
						needsAccount,
						state.settings_entries
					)
				: [],
		[ state, modules, requested, needsAccount ]
	);
}
