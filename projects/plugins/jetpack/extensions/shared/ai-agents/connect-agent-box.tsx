import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { speak } from '@wordpress/a11y';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { closeSmall, wordpress } from '@wordpress/icons';
import { store as preferencesStore } from '@wordpress/preferences';
import { Button, ButtonLink, Icon, IconButton, Text } from '@wordpress/ui';
import {
	resumeWordPressAgentChat,
	setWordPressAgentChatOpen,
} from '../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/open-agent';
import { canConnectAgent } from './connect-agents';
import ConnectMenu from './connect-menu';
import { previewAgentChat, previewAgentSettings } from './preview';
import {
	getWordPressAgentSettingsUrl,
	needsWordPressAgentSetup,
	useIsAgentReady,
} from './wordpress-agent';
import type { JSX } from 'react';
import './style.scss';

export const PREFERENCE_SCOPE = 'jetpack/ai-assistant';
export const DISMISSED_PREFERENCE = 'connectAgentBoxDismissed';

type ConnectAgentBoxVariant = 'agent' | 'external';

type ConnectAgentBoxProps = {
	variant: ConnectAgentBoxVariant;
	placement: string;
};

type PreferencesSelect = {
	get: ( scope: string, name: string ) => unknown;
};

/**
 * Whether the box has anything to show: not dismissed, and something this user can act on.
 *
 * @param {ConnectAgentBoxVariant} variant - Which box.
 * @return {boolean} True when the box renders.
 */
export function useIsConnectAgentBoxVisible( variant: ConnectAgentBoxVariant ): boolean {
	const isDismissed = useSelect(
		select =>
			!! ( select( preferencesStore ) as unknown as PreferencesSelect ).get(
				PREFERENCE_SCOPE,
				DISMISSED_PREFERENCE
			),
		[]
	);

	// Only people who can change site settings can turn the Agent on or connect another one.
	const hasAgentToOpen = variant === 'agent' && ! needsWordPressAgentSetup();

	return ! isDismissed && ( hasAgentToOpen || canConnectAgent() );
}

/**
 * The dismissible box that points people to the WordPress Agent or to connecting their own.
 *
 * @param {ConnectAgentBoxProps} props - Component props.
 * @return {JSX.Element | null} The box, or nothing once dismissed.
 */
export default function ConnectAgentBox( {
	variant,
	placement,
}: ConnectAgentBoxProps ): JSX.Element | null {
	const { tracks } = useAnalytics();
	const { set } = useDispatch( preferencesStore );
	const isVisible = useIsConnectAgentBoxVisible( variant );
	const isAgentReady = useIsAgentReady();

	if ( ! isVisible ) {
		return null;
	}

	const canConnect = canConnectAgent();
	const needsAgentSetup = needsWordPressAgentSetup();

	const recordClick = ( action: string, agent?: string ) =>
		tracks.recordEvent( 'jetpack_ai_connect_agent_box_click', { action, agent, placement } );

	const openAgent = () => {
		recordClick( 'open_agent' );
		// TEMPORARY, remove before merge: says what would happen, in design review.
		if ( previewAgentChat() ) {
			return;
		}
		resumeWordPressAgentChat();
		setWordPressAgentChatOpen( true );
	};

	const dismiss = () => {
		tracks.recordEvent( 'jetpack_ai_connect_agent_box_dismiss', { variant, placement } );
		set( PREFERENCE_SCOPE, DISMISSED_PREFERENCE, true );
		speak( __( 'Notice dismissed.', 'jetpack' ), 'polite' );
	};

	return (
		<div className="jetpack-ai-connect-agent-box">
			<IconButton
				className="jetpack-ai-connect-agent-box__dismiss"
				variant="minimal"
				tone="neutral"
				size="compact"
				icon={ closeSmall }
				label={ __( 'Dismiss', 'jetpack' ) }
				onClick={ dismiss }
			/>
			{ variant === 'agent' && needsAgentSetup && (
				<>
					<Text
						variant="heading-md"
						className="jetpack-ai-connect-agent-box__title"
						render={ <p /> }
					>
						{ /* translators: "WordPress Agent" is a product name. */ }
						{ __( 'WordPress Agent is off.', 'jetpack' ) }
					</Text>
					<ButtonLink
						className="jetpack-ai-connect-agent-box__open-agent"
						variant="solid"
						tone="brand"
						href={ getWordPressAgentSettingsUrl() }
						openInNewTab
						onClick={ event => {
							recordClick( 'agent_settings' );
							// TEMPORARY, remove before merge: says what would happen, in design review.
							if ( previewAgentSettings() ) {
								event.preventDefault();
							}
						} }
					>
						<Icon icon={ wordpress } size={ 24 } />
						{ /* translators: Link to the settings page that turns the WordPress Agent on. "WordPress Agent" is a product name. */ }
						{ __( 'Turn on WordPress Agent', 'jetpack' ) }
					</ButtonLink>
				</>
			) }
			{ variant === 'agent' && ! needsAgentSetup && (
				<>
					<Text
						variant="heading-md"
						className="jetpack-ai-connect-agent-box__title"
						render={ <p /> }
					>
						{ /* translators: "WordPress Agent" is a product name. */ }
						{ __( 'Use the WordPress Agent here.', 'jetpack' ) }
					</Text>
					<Button
						className="jetpack-ai-connect-agent-box__open-agent"
						variant="solid"
						tone="brand"
						onClick={ openAgent }
						disabled={ ! isAgentReady }
					>
						<Icon icon={ wordpress } size={ 24 } />
						{ /* translators: Button that opens the WordPress Agent chat. "WordPress Agent" is a product name. */ }
						{ __( 'Open WordPress Agent', 'jetpack' ) }
					</Button>
				</>
			) }
			{ canConnect && (
				<>
					{ variant === 'agent' ? (
						<Text variant="body-sm" className="jetpack-ai-connect-agent-box__text" render={ <p /> }>
							{ __( 'Or connect your own AI agent.', 'jetpack' ) }
						</Text>
					) : (
						<>
							<Text
								variant="heading-md"
								className="jetpack-ai-connect-agent-box__title"
								render={ <p /> }
							>
								{ __( 'Use your own AI agent', 'jetpack' ) }
							</Text>
							<Text
								variant="body-sm"
								className="jetpack-ai-connect-agent-box__text"
								render={ <p /> }
							>
								{ __( 'Connect it once, then work on your post there.', 'jetpack' ) }
							</Text>
						</>
					) }
					<ConnectMenu onConnect={ agent => recordClick( 'connect_agent', agent ) } />
				</>
			) }
		</div>
	);
}
