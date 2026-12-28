import { __ } from '@wordpress/i18n';
import { newStep } from './components/flow-canvas';
import { actionOf, triggerOf } from './shortcuts';
import type { Catalog, CatalogItem, Example, Flow, Integration, Option } from './types';

/** An example with what it can be found by. */
export type BrowsableExample = {
	id: string;
	flow: Flow;
	triggers: Option[];
	actions: Option[];
	plugins: Option[];
	connectors: Option[];
	/** Everything that a search looks in. */
	text: string;
};

/** A new flow with the content of an example. */
export const flowFrom = ( example: Example, catalog: Catalog ): Flow => ( {
	id: null,
	name: example.name,
	enabled: true,
	triggers: example.triggers,
	trigger_config: example.trigger_config,
	steps: example.steps.map( ( { type, only_if: onlyIf, config } ) => {
		const step = newStep( type, catalog );
		return { ...step, only_if: onlyIf, config: { ...step.config, ...config } };
	} ),
} );

const isItem = ( item?: CatalogItem ): item is CatalogItem => !! item;

const asOption = ( { id, label }: CatalogItem ): Option => ( { value: id, label } );

/** The plugin a trigger or action belongs to, or WordPress itself; none when it is only a service. */
function pluginOf( { requires, product, service }: CatalogItem, { plugins }: Catalog ): Option[] {
	const slug = requires || product;
	if ( plugins[ slug ] ) {
		return [ { value: slug, label: plugins[ slug ].name } ];
	}
	return service ? [] : [ { value: 'wordpress', label: 'WordPress' } ];
}

/** Plugins to suggest even on a site that does not have them. */
const SUGGESTED_PLUGINS = [ 'jetpack', 'jetpack-protect', 'zero-bs-crm' ];

/** Whether the site has the plugin of a trigger or action, active or not, or could use a suggestion. */
const isRelevant = ( { requires, available }: CatalogItem, { plugins }: Catalog ) =>
	available || plugins[ requires ]?.status !== 'missing' || SUGGESTED_PLUGINS.includes( requires );

/** The account that an action needs, if any. */
function connectorOf( { id, service }: CatalogItem, integrations: Integration[] ): Option[] {
	if ( service ) {
		const label = integrations.find( item => item.id === service )?.label ?? service;
		return [ { value: service, label } ];
	}
	return id === 'decide' || id.startsWith( 'ai_' )
		? [ { value: 'ai', label: __( 'AI provider', 'jetpack-flow-pkg' ) } ]
		: [];
}

/** The examples that suit the site, with what to search and filter them by. */
export const browsable = ( catalog: Catalog, integrations: Integration[] ): BrowsableExample[] =>
	catalog.examples.flatMap( example => {
		const flow = flowFrom( example, catalog );
		const triggers = flow.triggers.map( id => triggerOf( id, flow, catalog ) ).filter( isItem );
		const actions = flow.steps.map( step => actionOf( step, catalog ) ).filter( isItem );
		const items = [ ...triggers, ...actions ];
		if ( ! items.every( item => isRelevant( item, catalog ) ) ) {
			return [];
		}
		const plugins = items.flatMap( item => pluginOf( item, catalog ) );
		const connectors = actions.flatMap( item => connectorOf( item, integrations ) );
		return {
			id: example.id,
			flow,
			// Under their plain names, as "Every week on Friday" is one of many schedules.
			triggers: catalog.triggers
				.filter( ( { id } ) => triggers.some( trigger => trigger.id === id ) )
				.map( asOption ),
			actions: actions.map( asOption ),
			plugins,
			connectors,
			text: [
				flow.name,
				...items.flatMap( ( { label, keywords } ) => [ label, keywords ] ),
				...[ ...plugins, ...connectors ].map( ( { label } ) => label ),
			].join( '\n' ),
		};
	} );
