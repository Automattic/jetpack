import { useDispatch, useSelect } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import { useCallback } from 'react';
import { PREFERENCE_SCOPE } from './connect-agent-box';
import { hasWordPressAgent, needsWordPressAgentSetup } from './wordpress-agent';
import type { AgentChoice } from './types';

export const AGENT_CHOICE_PREFERENCE = 'agentChoice';

type PreferencesSelect = {
	get: ( scope: string, name: string ) => unknown;
};

/**
 * The agents this user can pick from, in menu order.
 *
 * @param {boolean} canUseJetpackAi - Whether Jetpack AI can run the task here.
 * @return {AgentChoice[]} The choices.
 */
export function getAgentChoices( canUseJetpackAi: boolean ): AgentChoice[] {
	const choices: AgentChoice[] = [ 'chatgpt', 'claude', 'copy' ];

	// A site has one agent of its own: the WordPress Agent replaces Jetpack AI.
	if ( hasWordPressAgent() ) {
		return needsWordPressAgentSetup() ? choices : [ 'wordpress-agent', ...choices ];
	}
	return canUseJetpackAi ? [ 'jetpack-ai', ...choices ] : choices;
}

/**
 * The agent every AI button uses. Picked once, remembered for the user.
 *
 * @param {boolean} canUseJetpackAi - Whether Jetpack AI can run the task here.
 * @return {object} `choice`, the `choices` to pick from, and `setChoice( choice )`.
 */
export default function useAgentChoice( canUseJetpackAi: boolean ) {
	const { set } = useDispatch( preferencesStore );
	const saved = useSelect(
		select =>
			( select( preferencesStore ) as unknown as PreferencesSelect ).get(
				PREFERENCE_SCOPE,
				AGENT_CHOICE_PREFERENCE
			),
		[]
	);

	const choices = getAgentChoices( canUseJetpackAi );
	// ChatGPT until the user picks one, and whenever the saved agent cannot be used here,
	// e.g. Jetpack AI with no requests left. That one stays saved, so it comes back.
	const choice = choices.find( key => key === saved ) ?? 'chatgpt';

	const setChoice = useCallback(
		( next: AgentChoice ) => {
			set( PREFERENCE_SCOPE, AGENT_CHOICE_PREFERENCE, next );
		},
		[ set ]
	);

	return { choice, choices, setChoice };
}
