import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { fetchIntegrations, fetchIntegrationStatus, fetchSetup } from './api';
import { actionOf, triggerOf } from './shortcuts';
import type { Catalog, Flow, Integration, PluginInfo, SetupItem } from './types';

/** One thing that a flow needs from the person before it can run. */
export type SetupStep = { key: string } & (
	| { kind: 'half'; field: 'triggers' | 'steps'; question: string }
	| { kind: 'plugin'; plugin: PluginInfo; labels: string[] }
	| Extract< SetupItem, { kind: 'question' | 'note' | 'jetpack' } >
	| ( Extract< SetupItem, { kind: 'connect' } > & { integration: Integration } )
);

const CHECK_DELAY = 300;

/** The trigger or the first action, while the flow has only the other. */
function missingHalf( { triggers, steps }: Flow ): SetupStep[] {
	if ( ! triggers.length === ! steps.length ) {
		return [];
	}
	return [
		triggers.length
			? {
					key: 'half:steps',
					kind: 'half',
					field: 'steps',
					question: __( 'What should be the first action?', 'jetpack-flow-pkg' ),
				}
			: {
					key: 'half:triggers',
					kind: 'half',
					field: 'triggers',
					question: __( 'What should trigger the flow?', 'jetpack-flow-pkg' ),
				},
	];
}

/** Plugins that the flow needs but the site lacks. */
function missingPlugins( flow: Flow, catalog: Catalog ): SetupStep[] {
	const needs = new Map< string, string[] >();
	const used = [
		...flow.triggers.map( id => triggerOf( id, flow, catalog ) ),
		...flow.steps.map( step => actionOf( step, catalog ) ),
	];
	for ( const item of used ) {
		const status = item && catalog.plugins[ item.requires ]?.status;
		// When the plugin is on, the server says what else is wrong.
		if ( item && ! item.available && status && status !== 'active' ) {
			const labels = needs.get( item.requires ) ?? [];
			needs.set( item.requires, [ ...new Set( [ ...labels, item.label ] ) ] );
		}
	}
	return [ ...needs ].map( ( [ slug, labels ] ) => ( {
		key: `plugin:${ catalog.plugins[ slug ].file }`,
		kind: 'plugin',
		plugin: catalog.plugins[ slug ],
		labels,
	} ) );
}

/**
 * What is left to set up in a flow, checked again whenever the flow or the catalog changes.
 *
 * @param flow    - Flow being edited.
 * @param catalog - Catalog, once loaded.
 * @return The steps that were not skipped, and ways to move on.
 */
export function useSetup( flow: Flow, catalog: Catalog | null ) {
	// Which flow and catalog the items are for, as a check takes a moment.
	const [ checked, setChecked ] = useState< {
		flow: Flow;
		catalog: Catalog;
		items: SetupItem[];
	} | null >( null );
	const [ integrations, setIntegrations ] = useState< Integration[] >( [] );
	const [ connected, setConnected ] = useState< Record< string, boolean > >( {} );
	const [ skipped, setSkipped ] = useState< string[] >( [] );
	const requested = useRef( new Set< string >() );

	useEffect( () => {
		if ( ! catalog || ! ( flow.triggers.length || flow.steps.length ) ) {
			setChecked( null );
			return undefined;
		}
		let current = true;
		const timer = setTimeout( () => {
			fetchSetup( flow )
				.then( items => current && setChecked( { flow, catalog, items } ) )
				.catch( () => {} );
		}, CHECK_DELAY );
		return () => {
			current = false;
			clearTimeout( timer );
		};
	}, [ flow, catalog ] );

	const items = checked?.items;

	useEffect( () => {
		const services = ( items ?? [] ).flatMap( item =>
			item.kind === 'connect' ? [ item.service ] : []
		);
		const once = ( key: string, load: () => Promise< void > ) => {
			if ( ! requested.current.has( key ) ) {
				requested.current.add( key );
				load().catch( () => requested.current.delete( key ) );
			}
		};
		if ( services.some( id => ! integrations.some( found => found.id === id ) ) ) {
			once( '', () => fetchIntegrations().then( setIntegrations ) );
		}
		for ( const id of services ) {
			if ( integrations.find( found => found.id === id )?.storage === 'wordpress_com' ) {
				once( id, () =>
					fetchIntegrationStatus( id ).then( status =>
						setConnected( all => ( { ...all, [ id ]: status.connected } ) )
					)
				);
			}
		}
	}, [ items, integrations ] );

	const steps: SetupStep[] = catalog
		? [ ...missingPlugins( flow, catalog ), ...missingHalf( flow ) ]
		: [];
	for ( const item of items ?? [] ) {
		const configIn = ( { steps: list }: Flow ) =>
			list.find( step => step.id === item.step_id )?.config;
		const field = item.kind === 'question' ? item.field : 'connection_id';
		const target = flow.steps.find( ( { id } ) => id === item.step_id );
		// The step was removed, or the value given since the last check.
		if (
			item.step_id &&
			( ! configIn( flow ) ||
				( checked && configIn( flow )?.[ field ] !== configIn( checked.flow )?.[ field ] ) )
		) {
			continue;
		}
		if ( item.kind === 'plugin' ) {
			const pluginKey = `plugin:${ item.plugin.file }`;
			if ( ! steps.some( ( { key: other } ) => other === pluginKey ) ) {
				const label = target && catalog ? actionOf( target, catalog )?.label : '';
				steps.unshift( { ...item, key: pluginKey, labels: label ? [ label ] : [] } );
			}
			continue;
		}
		if ( item.kind === 'jetpack' ) {
			const jetpackKey = `jetpack:${ item.setup }:${ item.module }`;
			if ( ! steps.some( ( { key: other } ) => other === jetpackKey ) ) {
				steps.push( { ...item, key: jetpackKey } );
			}
			continue;
		}
		if ( item.kind !== 'connect' ) {
			const about = item.kind === 'question' ? item.field : item.message;
			steps.push( { ...item, key: `${ item.kind }:${ item.step_id }:${ about }` } );
			continue;
		}
		const key = `connect:${ item.service }`;
		const integration = integrations.find( found => found.id === item.service );
		const isNeeded = integration?.storage === 'site' || connected[ item.service ] === false;
		// Several steps can wait for the same account.
		if ( integration && isNeeded && ! steps.some( step => step.key === key ) ) {
			steps.push( { ...item, key, integration } );
		}
	}

	const left = steps.filter( step => ! skipped.includes( step.key ) );

	return {
		/** What to do now. One at a time, as a conversation. */
		current: left[ 0 ],
		count: left.length,
		/** The open question about the trigger or first action, also while a plugin comes first. */
		half: left.find( step => step.kind === 'half' ),
		/** Whether nothing is left, also nothing that was skipped or is still being looked up. */
		isReady:
			checked?.flow === flow &&
			checked?.catalog === catalog &&
			! steps.length &&
			checked.items.every( item => item.kind === 'connect' && connected[ item.service ] ),
		/** Whether what is left is still being looked up. */
		isChecking: checked?.flow !== flow || checked?.catalog !== catalog,
		skip: ( key: string ) => setSkipped( keys => [ ...keys, key ] ),
		/** Look up again which accounts are connected. */
		recheckAccounts: useCallback( () => {
			requested.current.clear();
			setConnected( {} );
			setIntegrations( [] );
		}, [] ),
	};
}
