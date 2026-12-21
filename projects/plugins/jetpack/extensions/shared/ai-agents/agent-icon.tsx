import { JetpackLogo } from '@automattic/jetpack-components';
import { copy } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import bigSkyIcon from '../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/big-sky-icon';
import { getAgentLogoUrl } from './connect-agents';
import { EXTERNAL_AGENTS } from './external-agents';
import type { AgentChoice } from './types';
import type { JSX } from 'react';

/**
 * The mark that stands for an agent, on buttons and in the menu.
 *
 * @param {object}      props       - Component props.
 * @param {AgentChoice} props.agent - The agent.
 * @return {JSX.Element} The icon. Decorative: the name is always beside it or in the label.
 */
export default function AgentIcon( { agent }: { agent: AgentChoice } ): JSX.Element {
	if ( agent === 'chatgpt' || agent === 'claude' ) {
		return (
			<img
				className="jetpack-ai-agent-icon"
				src={ getAgentLogoUrl( EXTERNAL_AGENTS[ agent ].logo ) }
				alt=""
			/>
		);
	}
	if ( agent === 'jetpack-ai' ) {
		return (
			<JetpackLogo
				className="jetpack-ai-agent-icon"
				height={ 16 }
				width={ 16 }
				showText={ false }
				aria-hidden="true"
			/>
		);
	}
	return (
		<Icon
			className="jetpack-ai-agent-icon"
			icon={ agent === 'wordpress-agent' ? bigSkyIcon : copy }
			size={ 16 }
		/>
	);
}
