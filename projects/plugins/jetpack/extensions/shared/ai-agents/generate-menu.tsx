import { __ } from '@wordpress/i18n';
import { chevronDown, closeSmall, copy } from '@wordpress/icons';
import { AlertDialog, Button, Icon, IconButton, Menu, VisuallyHidden } from '@wordpress/ui';
import clsx from 'clsx';
import { useRef } from 'react';
import bigSkyIcon from '../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/big-sky-icon';
import { canConnectAgent, getAgentLogoUrl } from './connect-agents';
import { EXTERNAL_AGENTS } from './external-agents';
import { arrowUpRight, sparkleFilled } from './icons';
import { previewAgentSettings } from './preview';
import useSendToAgent from './use-send-to-agent';
import {
	getWordPressAgentSettingsUrl,
	hasWordPressAgent,
	needsWordPressAgentSetup,
	useIsAgentReady,
} from './wordpress-agent';
import type { AgentTask, ExternalAgentKey } from './types';
import type { JSX, ReactNode } from 'react';
import './style.scss';

type GenerateMenuProps = {
	tasks: AgentTask[];
	placement: string;
	label?: string;
	ariaLabel?: string;
	onGenerateWithJetpackAi?: () => void;
	jetpackAiLabel?: string;
	isJetpackAiDisabled?: boolean;
	jetpackAiUpgradeUrl?: string;
	isBusy?: boolean;
	disabled?: boolean;
	isWide?: boolean;
	children?: ReactNode;
};

/**
 * One external agent's menu item.
 *
 * @param {object}           props          - Component props.
 * @param {ExternalAgentKey} props.agent    - The agent.
 * @param {string}           props.label    - Item label.
 * @param {boolean}          props.disabled - Whether the item is disabled.
 * @param {Function}         props.onSend   - Called with the agent key.
 * @return {JSX.Element} The menu item.
 */
function ExternalAgentItem( {
	agent,
	label,
	disabled,
	onSend,
}: {
	agent: ExternalAgentKey;
	label: string;
	disabled: boolean;
	onSend: ( agent: ExternalAgentKey ) => void;
} ): JSX.Element {
	return (
		<Menu.Item
			className="jetpack-ai-generate-menu__item"
			disabled={ disabled }
			onClick={ () => onSend( agent ) }
			prefix={
				<img
					className="jetpack-ai-generate-menu__logo"
					src={ getAgentLogoUrl( EXTERNAL_AGENTS[ agent ].logo ) }
					alt=""
				/>
			}
			suffix={
				<Icon className="jetpack-ai-generate-menu__new-tab" icon={ arrowUpRight } size={ 14 } />
			}
		>
			<Menu.ItemLabel>
				{ label } <VisuallyHidden>{ __( '(opens in a new tab)', 'jetpack' ) }</VisuallyHidden>
			</Menu.ItemLabel>
		</Menu.Item>
	);
}

/**
 * The "Generate" dropdown: the WordPress Agent or Jetpack AI, then external agents.
 *
 * @param {GenerateMenuProps} props - Component props.
 * @return {JSX.Element} The menu.
 */
export default function GenerateMenu( {
	tasks,
	placement,
	label,
	ariaLabel,
	onGenerateWithJetpackAi,
	jetpackAiLabel,
	isJetpackAiDisabled = false,
	jetpackAiUpgradeUrl,
	isBusy = false,
	disabled = false,
	isWide = false,
	children,
}: GenerateMenuProps ): JSX.Element {
	const hasAgent = hasWordPressAgent();
	const isAgentReady = useIsAgentReady();
	const needsAgentSetup = needsWordPressAgentSetup();
	const { send, record, unsavedChanges } = useSendToAgent( { placement } );
	const dialogRef = useRef< HTMLDivElement >( null );

	const generateWithJetpackAi = () => {
		record( 'jetpack-ai', tasks );
		onGenerateWithJetpackAi?.();
	};

	return (
		<>
			<Menu.Root>
				<Menu.Trigger
					render={
						<Button
							variant="minimal"
							tone="brand"
							size="small"
							className="jetpack-ai-generate-menu__trigger"
							aria-label={ ariaLabel }
							loading={ isBusy }
							loadingAnnouncement={ __( 'Jetpack AI is writing', 'jetpack' ) }
						/>
					}
				>
					<Icon icon={ sparkleFilled } size={ 14 } />
					{ label ?? __( 'Generate', 'jetpack' ) }
					<Icon icon={ chevronDown } size={ 12 } />
				</Menu.Trigger>
				<Menu.Popup
					className={ clsx( 'jetpack-ai-generate-menu__popup', {
						'jetpack-ai-generate-menu__popup--wide': isWide,
					} ) }
				>
					{ children }
					{ children && <Menu.Separator /> }
					{ hasAgent && ! needsAgentSetup && (
						<Menu.Item
							className="jetpack-ai-generate-menu__item"
							disabled={ disabled || ! isAgentReady }
							onClick={ () => send( 'wordpress-agent', tasks ) }
							prefix={
								<Menu.PrefixIcon
									className="jetpack-ai-generate-menu__icon jetpack-ai-generate-menu__brand-icon"
									icon={ bigSkyIcon }
								/>
							}
						>
							<Menu.ItemLabel>
								{ /* translators: "WordPress Agent" is a product name. */ }
								{ __( 'Open in WordPress Agent', 'jetpack' ) }
							</Menu.ItemLabel>
						</Menu.Item>
					) }
					{ ! hasAgent && onGenerateWithJetpackAi && ! jetpackAiUpgradeUrl && (
						<Menu.Item
							className="jetpack-ai-generate-menu__item"
							disabled={ disabled || isJetpackAiDisabled }
							onClick={ generateWithJetpackAi }
							prefix={
								<Menu.PrefixIcon
									className="jetpack-ai-generate-menu__icon jetpack-ai-generate-menu__brand-icon"
									icon={ sparkleFilled }
								/>
							}
						>
							<Menu.ItemLabel>
								{ jetpackAiLabel ??
									/* translators: "Jetpack AI" is a product name. */
									__( 'Generate with Jetpack AI', 'jetpack' ) }
							</Menu.ItemLabel>
						</Menu.Item>
					) }
					<ExternalAgentItem
						agent="chatgpt"
						label={ __( 'Open in ChatGPT', 'jetpack' ) }
						disabled={ disabled }
						onSend={ agent => send( agent, tasks ) }
					/>
					<ExternalAgentItem
						agent="claude"
						label={ __( 'Open in Claude', 'jetpack' ) }
						disabled={ disabled }
						onSend={ agent => send( agent, tasks ) }
					/>
					<Menu.Separator />
					<Menu.Item
						className="jetpack-ai-generate-menu__item"
						disabled={ disabled }
						onClick={ () => send( 'copy', tasks ) }
						prefix={ <Menu.PrefixIcon className="jetpack-ai-generate-menu__icon" icon={ copy } /> }
					>
						<Menu.ItemLabel>{ __( 'Copy for another agent', 'jetpack' ) }</Menu.ItemLabel>
					</Menu.Item>
					{ hasAgent && needsAgentSetup && canConnectAgent() && (
						<>
							<Menu.Separator />
							<Menu.Item
								className="jetpack-ai-generate-menu__item jetpack-ai-generate-menu__setup"
								onClick={ () => {
									record( 'agent-settings', tasks );
									// TEMPORARY, remove before merge: says what would happen, in design review.
									if ( previewAgentSettings() ) {
										return;
									}
									window.open( getWordPressAgentSettingsUrl(), '_blank', 'noopener,noreferrer' );
								} }
								prefix={
									<Menu.PrefixIcon className="jetpack-ai-generate-menu__icon" icon={ bigSkyIcon } />
								}
								suffix={
									<Icon
										className="jetpack-ai-generate-menu__new-tab"
										icon={ arrowUpRight }
										size={ 14 }
									/>
								}
							>
								<Menu.ItemLabel>
									{ /* translators: "WordPress Agent" is a product name. */ }
									{ __( 'Turn on WordPress Agent', 'jetpack' ) }{ ' ' }
									<VisuallyHidden>{ __( '(opens in a new tab)', 'jetpack' ) }</VisuallyHidden>
								</Menu.ItemLabel>
							</Menu.Item>
						</>
					) }
					{ ! hasAgent && onGenerateWithJetpackAi && jetpackAiUpgradeUrl && (
						<>
							<Menu.Separator />
							<Menu.Item
								className="jetpack-ai-generate-menu__item jetpack-ai-generate-menu__setup"
								onClick={ () => {
									record( 'jetpack-ai-upgrade', tasks );
									window.open( jetpackAiUpgradeUrl, '_blank', 'noopener,noreferrer' );
								} }
								prefix={
									<Menu.PrefixIcon
										className="jetpack-ai-generate-menu__icon"
										icon={ sparkleFilled }
									/>
								}
								suffix={
									<Icon
										className="jetpack-ai-generate-menu__new-tab"
										icon={ arrowUpRight }
										size={ 14 }
									/>
								}
							>
								<Menu.ItemLabel>
									{ /* translators: "Jetpack AI" is a product name. */ }
									{ __( 'Upgrade Jetpack AI', 'jetpack' ) }{ ' ' }
									<VisuallyHidden>{ __( '(opens in a new tab)', 'jetpack' ) }</VisuallyHidden>
								</Menu.ItemLabel>
							</Menu.Item>
						</>
					) }
				</Menu.Popup>
			</Menu.Root>
			<AlertDialog.Root
				open={ !! unsavedChanges }
				onOpenChange={ ( isOpen, details ) => {
					if ( isOpen ) {
						return;
					}
					// The dialog's second button closes it; Escape closes it too, and only cancels.
					if ( details?.reason === 'close-press' ) {
						unsavedChanges?.continue( false );
					} else {
						unsavedChanges?.cancel();
					}
				} }
				onConfirm={ () => {
					unsavedChanges?.continue( true );
				} }
			>
				<AlertDialog.Popup
					ref={ dialogRef }
					// The close button comes first in the dialog, so focus would land there.
					initialFocus={ () =>
						dialogRef.current?.querySelector< HTMLElement >(
							'button:not(.jetpack-ai-generate-menu__dialog-close)'
						) ?? true
					}
					title={ __( 'Update the post first?', 'jetpack' ) }
					description={ __(
						'Your agent reads the saved post, so it won’t see the changes you haven’t saved. Updating makes them live.',
						'jetpack'
					) }
					confirmButtonText={ __( 'Update and continue', 'jetpack' ) }
					cancelButtonText={ __( 'Continue without updating', 'jetpack' ) }
				>
					<IconButton
						className="jetpack-ai-generate-menu__dialog-close"
						variant="minimal"
						tone="neutral"
						size="compact"
						icon={ closeSmall }
						label={ __( 'Close', 'jetpack' ) }
						onClick={ () => unsavedChanges?.cancel() }
					/>
				</AlertDialog.Popup>
			</AlertDialog.Root>
		</>
	);
}
