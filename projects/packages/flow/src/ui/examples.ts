import { newStep } from './components/flow-canvas';
import type { Catalog, Example, Flow } from './types';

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
