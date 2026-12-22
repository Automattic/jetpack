import { __, sprintf } from '@wordpress/i18n';
import { Button, Icon, VisuallyHidden } from '@wordpress/ui';
import { getAgentName } from './agent-split-button';
import { arrowUpRight } from './icons';
import UnsavedChangesDialog from './unsaved-changes-dialog';
import useAgentAction from './use-agent-action';
import type { AgentActionOptions } from './use-agent-action';
import type { JSX } from 'react';
import './style.scss';

type AgentActionButtonProps = AgentActionOptions & {
	/** What it does, e.g. "Write". */
	label: string;
	/** What it does it to, e.g. "Excerpt". Read out, since the row shows it already. */
	target: string;
};

/**
 * A smaller action that uses the agent picked on the split button.
 *
 * @param {AgentActionButtonProps} props - Component props.
 * @return {JSX.Element} The button. The arrow shows only when it opens a new tab.
 */
export default function AgentActionButton( {
	label,
	target,
	...options
}: AgentActionButtonProps ): JSX.Element {
	const { choice, run, isDisabled, opensNewTab, unsavedChanges } = useAgentAction( options );

	return (
		<>
			<Button
				className="jetpack-ai-agent-action-button"
				variant="minimal"
				tone="brand"
				size="small"
				onClick={ run }
				disabled={ isDisabled }
			>
				{ label }
				<VisuallyHidden>
					{ opensNewTab
						? sprintf(
								/* translators: %1$s: a part of the post, e.g. "Excerpt". %2$s: an AI agent's name, e.g. "Claude". */
								__( '%1$s with %2$s (opens in a new tab)', 'jetpack' ),
								target,
								getAgentName( choice )
							)
						: sprintf(
								/* translators: %1$s: a part of the post, e.g. "Excerpt". %2$s: an AI agent's name, e.g. "Jetpack AI". */
								__( '%1$s with %2$s', 'jetpack' ),
								target,
								getAgentName( choice )
							) }
				</VisuallyHidden>
				{ opensNewTab && <Icon icon={ arrowUpRight } size={ 14 } /> }
			</Button>
			<UnsavedChangesDialog unsavedChanges={ unsavedChanges } />
		</>
	);
}
