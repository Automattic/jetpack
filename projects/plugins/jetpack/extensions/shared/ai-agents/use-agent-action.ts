import useAgentChoice from './use-agent-choice';
import useSendToAgent from './use-send-to-agent';
import { useIsAgentReady } from './wordpress-agent';
import type { AgentTask } from './types';

export type AgentActionOptions = {
	tasks: AgentTask[];
	placement: string;
	/** Runs the tasks with Jetpack AI in the editor. Leave out where Jetpack AI cannot do them. */
	onGenerateWithJetpackAi?: () => void;
	isJetpackAiDisabled?: boolean;
	/** True when Jetpack AI needs an upgrade before it can run. */
	needsJetpackAiUpgrade?: boolean;
	disabled?: boolean;
};

/**
 * Runs tasks with the agent the user picked.
 *
 * @param {AgentActionOptions} options - The tasks, and what Jetpack AI can do with them.
 * @return {object} The choice, `run()`, and how the button that calls it should look.
 */
export default function useAgentAction( {
	tasks,
	placement,
	onGenerateWithJetpackAi,
	isJetpackAiDisabled = false,
	needsJetpackAiUpgrade = false,
	disabled = false,
}: AgentActionOptions ) {
	const canUseJetpackAi = !! onGenerateWithJetpackAi && ! needsJetpackAiUpgrade;
	const { choice, choices, setChoice } = useAgentChoice( canUseJetpackAi );
	const { send, record, unsavedChanges } = useSendToAgent( { placement } );
	const isAgentReady = useIsAgentReady();

	const run = () => {
		if ( choice === 'jetpack-ai' ) {
			record( choice, tasks );
			onGenerateWithJetpackAi?.();
			return;
		}
		send( choice, tasks );
	};

	return {
		choice,
		choices,
		setChoice,
		run,
		unsavedChanges,
		opensNewTab: choice === 'chatgpt' || choice === 'claude',
		isDisabled:
			disabled ||
			( choice === 'jetpack-ai' && isJetpackAiDisabled ) ||
			( choice === 'wordpress-agent' && ! isAgentReady ),
	};
}
