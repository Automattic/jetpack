import { __ } from '@wordpress/i18n';
import { isComplete } from './shortcuts';
import type { Flow } from './types';
import type { Badge } from '@wordpress/ui';
import type { ComponentProps } from 'react';

type Status = 'enabled' | 'disabled' | 'draft' | 'problem';

export const FLOW_STATUSES: Record<
	Status,
	{ label: string; intent: ComponentProps< typeof Badge >[ 'intent' ] }
> = {
	enabled: { label: __( 'Enabled', 'jetpack-flow-pkg' ), intent: 'stable' },
	disabled: { label: __( 'Disabled', 'jetpack-flow-pkg' ), intent: 'draft' },
	draft: { label: __( 'Draft', 'jetpack-flow-pkg' ), intent: 'draft' },
	problem: { label: __( 'Needs attention', 'jetpack-flow-pkg' ), intent: 'high' },
};

/** Whether a flow runs, or what keeps it from running. */
export function statusOf( flow: Flow ): Status {
	if ( flow.problem ) {
		return 'problem';
	}
	if ( ! isComplete( flow ) ) {
		return 'draft';
	}
	return flow.enabled ? 'enabled' : 'disabled';
}

/** Trigger of the flows that act when another flow fails. */
export const FLOW_FAILED = 'flow_failed';

export const isForFailures = ( { triggers }: Flow ) => triggers.includes( FLOW_FAILED );
