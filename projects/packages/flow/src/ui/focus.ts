import { __, sprintf } from '@wordpress/i18n';
import { actionOf, triggerOf } from './shortcuts';
import type { Catalog, Flow, Product } from './types';

/** The place of a flow that the next request is about. */
export type Focus = {
	kind: 'step' | 'new_step' | 'trigger' | 'new_trigger';
	/** The step or trigger; for a new step, the one before it, if any. */
	id: string;
};

/** A focus as the chat shows it. */
export type FocusLabel = { type: 'trigger' | 'action'; label: string; product?: Product };

export const isSame = ( a: Focus | null, b: Focus | null ) =>
	a?.kind === b?.kind && a?.id === b?.id;

/** What to call a place, or null when the flow no longer has it. */
export function describeFocus( focus: Focus, flow: Flow, catalog: Catalog ): FocusLabel | null {
	const { kind, id } = focus;
	if ( kind === 'new_trigger' ) {
		return { type: 'trigger', label: __( 'New trigger', 'jetpack-flow-pkg' ) };
	}
	if ( kind === 'trigger' ) {
		const trigger = flow.triggers.includes( id ) ? triggerOf( id, flow, catalog ) : undefined;
		return trigger ? { type: 'trigger', label: trigger.label, product: trigger.product } : null;
	}
	if ( kind === 'new_step' && ! id ) {
		return { type: 'action', label: __( 'New first action', 'jetpack-flow-pkg' ) };
	}
	const step = flow.steps.find( item => item.id === id );
	if ( ! step ) {
		return null;
	}
	const action = actionOf( step, catalog );
	const label = action?.label ?? step.type;
	return kind === 'step'
		? { type: 'action', label, product: action?.product }
		: {
				type: 'action',
				/* translators: %s: name of an action, such as "Email a user". */
				label: sprintf( __( 'New action after “%s”', 'jetpack-flow-pkg' ), label ),
			};
}

/** Where to go on after a request: the same place, or what the request made there. */
export function nextFocus( focus: Focus, before: Flow, after: Flow ): Focus | null {
	const isTrigger = focus.kind === 'trigger' || focus.kind === 'new_trigger';
	const ids = ( flow: Flow ) => ( isTrigger ? flow.triggers : flow.steps.map( step => step.id ) );
	if (
		( focus.kind === 'step' || focus.kind === 'trigger' ) &&
		ids( after ).includes( focus.id )
	) {
		return focus;
	}
	const made = ids( after ).find( id => ! ids( before ).includes( id ) );
	return made ? { kind: isTrigger ? 'trigger' : 'step', id: made } : null;
}
