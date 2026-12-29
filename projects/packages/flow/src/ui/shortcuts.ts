import { __, _n, sprintf } from '@wordpress/i18n';
import { baseOf, isRepeatable, scheduleLabel } from './schedules';
import { quoteTokens } from './tokens';
import type { Recipients } from './prompt';
import type { Catalog, CatalogItem, Flow, Step } from './types';

/** Actions to pick from, each followed by its shortcuts. */
export const pickableActions = ( { actions, shortcuts }: Catalog ): CatalogItem[] =>
	actions
		.filter( action => ! action.hidden )
		.flatMap( action => [
			action,
			...shortcuts.filter( shortcut => shortcut.action === action.id ),
		] );

/** A trigger of a flow, under the name that the flow gives it, if any. */
export function triggerOf( id: string, flow: Flow, catalog: Catalog ): CatalogItem | undefined {
	const trigger = catalog.triggers.find( item => item.id === baseOf( id ) );
	if ( trigger && isRepeatable( id ) ) {
		return { ...trigger, label: scheduleLabel( trigger, flow.trigger_config?.[ id ] ) };
	}
	const name = id === 'post_type_published' ? flow.trigger_config?.[ id ]?.name?.trim() : '';
	return trigger && name ? { ...trigger, label: name } : trigger;
}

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

/** Who or where a step sends to, in words, when that is known. */
function recipientOf( step: Step, action: CatalogItem, recipients: Recipients ) {
	const field = action.fields.find(
		( { name, suggest } ) => suggest === 'recipients' || name === 'to'
	);
	const value = ( field && step.config[ field.name ]?.trim() ) || '';
	const known = recipients[ step.type ]?.find(
		( { kind, id, ...item } ) =>
			kind === 'recipient' &&
			id === value &&
			'connection' in item &&
			item.connection === step.config.connection_id
	);
	if ( known ) {
		return known.label;
	}
	// Where names can be looked up, a bare ID tells people nothing.
	const isReadable = field?.suggest !== 'recipients' || /^[@#{]/.test( value );
	return isReadable ? quoteTokens( value ) : '';
}

/** How long a wait step waits: "Wait 7 days". */
function waitTitle( { amount, unit }: Step[ 'config' ] ) {
	const count = Number( amount );
	if ( ! ( count > 0 ) ) {
		return '';
	}
	switch ( unit ) {
		case 'minutes':
			/* translators: %d: number of minutes. */
			return sprintf( _n( 'Wait %d minute', 'Wait %d minutes', count, 'jetpack-flow-pkg' ), count );
		case 'hours':
			/* translators: %d: number of hours. */
			return sprintf( _n( 'Wait %d hour', 'Wait %d hours', count, 'jetpack-flow-pkg' ), count );
		default:
			/* translators: %d: number of days. */
			return sprintf( _n( 'Wait %d day', 'Wait %d days', count, 'jetpack-flow-pkg' ), count );
	}
}

/** What a step does and, when it is known, to whom: "Send a Telegram message to Jane". */
export function stepTitle( step: Step, catalog: Catalog, recipients: Recipients ) {
	const action = actionOf( step, catalog );
	if ( ! action ) {
		return step.type;
	}
	if ( step.type === 'wait' ) {
		return waitTitle( step.config ) || action.label;
	}
	const recipient = recipientOf( step, action, recipients );
	return recipient
		? sprintf(
				/* translators: 1: action, such as "Send a Telegram message". 2: person, channel or phone number. */
				__( '%1$s to %2$s', 'jetpack-flow-pkg' ),
				action.label,
				recipient
			)
		: action.label;
}

/** Whether a flow has both halves; without one of them it can only be a draft. */
export const isComplete = ( flow: Flow ) => flow.triggers.length > 0 && flow.steps.length > 0;
