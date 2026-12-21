import { __ } from '@wordpress/i18n';
import { chevronDown } from '@wordpress/icons';
import { Button, Icon, Menu } from '@wordpress/ui';
import AgentIcon from './agent-icon';
import { CONNECT_URLS, getConnectPageUrl } from './connect-agents';
import { EXTERNAL_AGENTS } from './external-agents';
import useAgentChoice from './use-agent-choice';
import type { ExternalAgentKey } from './types';
import type { JSX } from 'react';
import './style.scss';

const AGENTS = Object.keys( EXTERNAL_AGENTS ) as ExternalAgentKey[];

/**
 * The "Connect" button: pick an agent to connect. It is also the one the AI buttons then use.
 * A plain menu button, not a split one, because there is no agent for a main action to use yet.
 *
 * @param {object}   props           - Component props.
 * @param {Function} props.onConnect - Called with what was picked, for Tracks.
 * @return {JSX.Element} The button and its menu.
 */
export default function ConnectMenu( {
	onConnect,
}: {
	onConnect: ( agent: ExternalAgentKey | 'other' ) => void;
} ): JSX.Element {
	const { setChoice } = useAgentChoice( false );

	return (
		<Menu.Root>
			<Menu.Trigger
				render={
					<Button className="jetpack-ai-connect-menu__trigger" variant="outline" tone="brand" />
				}
			>
				<span className="jetpack-ai-connect-menu__logos">
					{ AGENTS.map( agent => (
						<span key={ agent } className="jetpack-ai-connect-menu__logo">
							<AgentIcon agent={ agent } />
						</span>
					) ) }
				</span>
				{ __( 'Connect', 'jetpack' ) }
				<Icon icon={ chevronDown } size={ 24 } />
			</Menu.Trigger>
			<Menu.Popup
				positioner={ <Menu.Positioner align="start" collisionAvoidance={ { align: 'shift' } } /> }
				className="jetpack-ai-agent-menu"
			>
				{ AGENTS.map( agent => (
					<Menu.LinkItem
						key={ agent }
						href={ CONNECT_URLS[ agent ] }
						openInNewTab
						closeOnClick
						prefix={ <AgentIcon agent={ agent } /> }
						onClick={ () => {
							setChoice( agent );
							onConnect( agent );
						} }
					>
						<Menu.ItemLabel>{ EXTERNAL_AGENTS[ agent ].name }</Menu.ItemLabel>
					</Menu.LinkItem>
				) ) }
				<Menu.LinkItem
					href={ getConnectPageUrl() }
					openInNewTab
					closeOnClick
					prefix={ <AgentIcon agent="copy" /> }
					onClick={ () => onConnect( 'other' ) }
				>
					<Menu.ItemLabel>{ __( 'Another AI', 'jetpack' ) }</Menu.ItemLabel>
				</Menu.LinkItem>
			</Menu.Popup>
		</Menu.Root>
	);
}
