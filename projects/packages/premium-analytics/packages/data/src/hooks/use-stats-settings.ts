import { store as coreStore, useEntityRecord } from '@wordpress/core-data';
import { useDispatch, useRegistry } from '@wordpress/data';
import { useCallback, useMemo, useRef } from 'react';

type StatsOptions = {
	admin_bar: boolean;
	roles: string[];
	count_roles: string[];
};

export type StatsSettings = StatsOptions & {
	ai_tab: boolean;
};

// The AI tab setting is an option of its own, beside `stats_options`.
const AI_TAB_OPTION = 'jetpack_premium_analytics_ai_tab';

type SiteSettings = {
	stats_options?: StatsOptions;
	[ AI_TAB_OPTION ]?: boolean;
};

// The site offers `ai_tab` only where it gets the AI tab, so it is never assumed.
const ALL_SETTINGS: readonly ( keyof StatsSettings )[] = [ 'admin_bar', 'roles', 'count_roles' ];

/**
 * The settings the site returned, once it has returned every one it offers.
 *
 * @param site    - The site settings entity.
 * @param offered - The settings the site offers.
 * @return The settings, or undefined while one it offers is missing.
 */
function toSettings(
	site: SiteSettings | null | undefined,
	offered: readonly ( keyof StatsSettings )[]
): Partial< StatsSettings > | undefined {
	const settings: Partial< StatsSettings > = { ...site?.stats_options };
	if ( site?.[ AI_TAB_OPTION ] !== undefined ) {
		settings.ai_tab = site[ AI_TAB_OPTION ];
	}
	return offered.every( key => settings[ key ] !== undefined ) ? settings : undefined;
}

/**
 * Some settings in the shape the site settings entity holds them.
 *
 * @param values - The settings to carry.
 * @param site   - The site settings that supply the rest of `stats_options`.
 * @return The site settings holding `values`.
 */
function toSite( values: Partial< StatsSettings >, site: SiteSettings | undefined ): SiteSettings {
	const { ai_tab: aiTab, ...options } = values;
	return {
		...( Object.keys( options ).length > 0 && {
			stats_options: { ...site?.stats_options, ...options } as StatsOptions,
		} ),
		...( 'ai_tab' in values && { [ AI_TAB_OPTION ]: aiTab } ),
	};
}

/**
 * The Stats settings, read from core's site settings entity and saved as each change is made.
 *
 * @param offered - The settings the site offers, which are the ones the settings must hold.
 * @return The settings, the action that saves a change, and a wait for the queued saves.
 */
export function useStatsSettings( offered: readonly ( keyof StatsSettings )[] = ALL_SETTINGS ) {
	// The site settings entity has no ID.
	const site = useEntityRecord< SiteSettings >( 'root', 'site', undefined as unknown as string );
	const { editedRecord, edit } = site;
	const { saveEntityRecord } = useDispatch( coreStore );
	const registry = useRegistry();
	// The change that last edited each setting; a failed save puts back only the settings it still owns.
	const owners = useRef( new Map< keyof StatsSettings, symbol >() );
	// Saves go one at a time, in the order made: the site does not apply overlapping requests in order.
	const queue = useRef< Promise< unknown > >( Promise.resolve() );

	/**
	 * Save a change, or put back the stored values of what it changed when the site refuses it.
	 *
	 * @param values - The changed settings.
	 * @return Resolves once saved; rejects with the site's error.
	 */
	const saveChange = useCallback(
		async ( values: Partial< StatsSettings > ) => {
			const change = Symbol();
			const keys = Object.keys( values ) as ( keyof StatsSettings )[];
			keys.forEach( key => owners.current.set( key, change ) );
			const ownedKeys = () => keys.filter( key => owners.current.get( key ) === change );
			// Read at call time: another change may have been edited or saved since the last render.
			const read = () => {
				const { getEntityRecord, getEditedEntityRecord } = registry.select( coreStore );
				return {
					stored: getEntityRecord( 'root', 'site' ) as SiteSettings | undefined,
					edited: getEditedEntityRecord( 'root', 'site' ) as SiteSettings,
				};
			};
			const editOwned = ( source: Partial< StatsSettings > | undefined ) =>
				edit(
					toSite(
						Object.fromEntries( ownedKeys().map( key => [ key, source?.[ key ] ] ) ),
						read().edited
					)
				);

			editOwned( values );
			const send = () => {
				// A setting changed back to its stored value holds no edit, so the earlier save's answer replaced it in the form.
				editOwned( values );
				// `saveEditedEntityRecord` sends nothing for a setting changed back to its stored value.
				return saveEntityRecord( 'root', 'site', toSite( values, read().edited ), {
					throwOnError: true,
				} );
			};
			const save = queue.current.then( send, send );
			queue.current = save;
			try {
				await save;
			} catch ( error ) {
				// Editing back to the stored values is how core-data drops an edit.
				editOwned( toSettings( read().stored, offered ) );
				throw error;
			}
		},
		[ edit, offered, registry, saveEntityRecord ]
	);

	/**
	 * Wait until no save is queued, including ones queued while waiting.
	 *
	 * @return Resolves once the last queued save settles, whether or not the site accepted it.
	 */
	const waitForSaves = useCallback( async () => {
		let last: Promise< unknown > | undefined;
		while ( last !== queue.current ) {
			last = queue.current;
			await last.catch( () => undefined );
		}
	}, [] );

	const settings = useMemo( () => toSettings( editedRecord, offered ), [ editedRecord, offered ] );

	return {
		settings,
		// The route answers `null` for a stored value its schema refuses.
		isError: site.status === 'ERROR' || ( site.hasResolved && ! settings ),
		saveChange,
		waitForSaves,
	};
}
