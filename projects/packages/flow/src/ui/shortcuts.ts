import type { Catalog, CatalogItem, Step } from './types';

/** Actions to pick from, each followed by its shortcuts. */
export const pickableActions = ( { actions, shortcuts }: Catalog ): CatalogItem[] =>
	actions.flatMap( action => [
		action,
		...shortcuts.filter( shortcut => shortcut.action === action.id ),
	] );

/** The action of a step, named after the shortcut its settings match, if any. */
export function actionOf( step: Step, catalog: Catalog ): CatalogItem | undefined {
	const action = catalog.actions.find( item => item.id === step.type );
	const shortcut = catalog.shortcuts.find(
		item =>
			item.action === step.type &&
			Object.entries( item.config ).every( ( [ name, value ] ) => step.config[ name ] === value )
	);
	if ( ! action || ! shortcut ) {
		return action;
	}
	return {
		...shortcut,
		outputs: action.outputs,
		// A choice whose plugin is off is not among the options, and the select would show another one.
		fields: action.fields.map( field => {
			const value = shortcut.config[ field.name ];
			return ! value || ! field.options || field.options.some( option => option.value === value )
				? field
				: { ...field, options: [ ...field.options, { value, label: shortcut.label } ] };
		} ),
	};
}
