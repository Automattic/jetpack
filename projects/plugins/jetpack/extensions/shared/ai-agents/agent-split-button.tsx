import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { __, sprintf } from '@wordpress/i18n';
import { chevronDown } from '@wordpress/icons';
import { Button, IconButton, Menu, VisuallyHidden } from '@wordpress/ui';
import { useRef, useState } from 'react';
import AgentIcon from './agent-icon';
import ConfirmDialog from './confirm-dialog';
import UnsavedChangesDialog from './unsaved-changes-dialog';
import useAgentAction from './use-agent-action';
import type { Confirmation } from './confirm-dialog';
import type { AgentChoice } from './types';
import type { AgentActionOptions } from './use-agent-action';
import type { JSX } from 'react';
import './style.scss';

type AgentSplitButtonProps = AgentActionOptions & {
	/** The task, e.g. "Review this post". The logo says which agent does it. */
	label: string;
	isBusy?: boolean;
	/** Shown beside Jetpack AI in the menu, on plans that count requests. */
	jetpackAiRequestsLeft?: number;
	/** Asked before the task runs, when it would replace something. */
	confirmation?: Confirmation;
};

/**
 * The agent's name, as shown in the menu and read out on buttons.
 *
 * @param {AgentChoice} agent - The agent.
 * @return {string} The name.
 */
export function getAgentName( agent: AgentChoice ): string {
	switch ( agent ) {
		case 'wordpress-agent':
			/* translators: Product name. */
			return __( 'WordPress Agent', 'jetpack' );
		case 'jetpack-ai':
			/* translators: Product name. */
			return __( 'Jetpack AI', 'jetpack' );
		case 'chatgpt':
			return 'ChatGPT';
		case 'claude':
			return 'Claude';
		case 'copy':
			return __( 'Another AI', 'jetpack' );
	}
}

/**
 * One button with two parts: the label starts the task, the arrow changes the agent
 * for every AI button.
 *
 * @param {AgentSplitButtonProps} props - Component props.
 * @return {JSX.Element} The button.
 */
export default function AgentSplitButton( {
	label,
	isBusy = false,
	jetpackAiRequestsLeft,
	confirmation,
	...options
}: AgentSplitButtonProps ): JSX.Element {
	const { tracks } = useAnalytics();
	const ref = useRef< HTMLDivElement >( null );
	const { choice, choices, setChoice, run, isDisabled, opensNewTab, unsavedChanges } =
		useAgentAction( options );
	const { placement } = options;
	const [ isConfirming, setIsConfirming ] = useState( false );

	const choose = ( agent: AgentChoice ) => {
		tracks.recordEvent( 'jetpack_ai_agent_choice_change', { agent, placement } );
		setChoice( agent );
	};

	return (
		<>
			<div ref={ ref } className="jetpack-ai-agent-split-button" role="group" aria-label={ label }>
				<Button
					className="jetpack-ai-agent-split-button__action"
					variant="outline"
					tone="brand"
					onClick={ confirmation ? () => setIsConfirming( true ) : run }
					disabled={ isDisabled }
					loading={ isBusy }
					loadingAnnouncement={ __( 'Jetpack AI is writing', 'jetpack' ) }
				>
					<AgentIcon agent={ choice } />
					{ label }
					<VisuallyHidden>
						{ opensNewTab
							? sprintf(
									/* translators: %s: an AI agent's name, e.g. "Claude". */
									__( 'with %s (opens in a new tab)', 'jetpack' ),
									getAgentName( choice )
								)
							: sprintf(
									/* translators: %s: an AI agent's name, e.g. "Jetpack AI". */
									__( 'with %s', 'jetpack' ),
									getAgentName( choice )
								) }
					</VisuallyHidden>
				</Button>
				<Menu.Root>
					<Menu.Trigger
						render={
							<IconButton
								className="jetpack-ai-agent-split-button__toggle"
								variant="outline"
								tone="brand"
								icon={ chevronDown }
								label={ __( 'Change AI', 'jetpack' ) }
							/>
						}
					/>
					<Menu.Popup
						positioner={ <Menu.Positioner anchor={ ref } align="start" /> }
						className="jetpack-ai-agent-menu"
					>
						<Menu.RadioGroup value={ choice } onValueChange={ choose }>
							{ choices.map( agent => (
								<Menu.RadioItem
									key={ agent }
									value={ agent }
									closeOnClick
									prefix={ <AgentIcon agent={ agent } /> }
									suffix={
										agent === 'jetpack-ai' && jetpackAiRequestsLeft !== undefined
											? sprintf(
													/* translators: %d: number of Jetpack AI requests the user can still make. */
													__( '%d left', 'jetpack' ),
													jetpackAiRequestsLeft
												)
											: undefined
									}
								>
									<Menu.ItemLabel>{ getAgentName( agent ) }</Menu.ItemLabel>
								</Menu.RadioItem>
							) ) }
						</Menu.RadioGroup>
					</Menu.Popup>
				</Menu.Root>
			</div>
			{ confirmation && (
				<ConfirmDialog
					confirmation={ confirmation }
					agentName={ getAgentName( choice ) }
					isOpen={ isConfirming }
					onClose={ () => setIsConfirming( false ) }
					onConfirm={ run }
				/>
			) }
			<UnsavedChangesDialog unsavedChanges={ unsavedChanges } />
		</>
	);
}
