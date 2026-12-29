import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, ButtonLink, Stack, Text } from '@wordpress/ui';
import { actionOf } from '../shortcuts';
import { ConnectionDialog } from './connection-dialog';
import { JetpackConnection } from './jetpack-connection';
import { SetupQuestion } from './setup-question';
import { ErrorNotice, SingleAccount } from './single-account';
import { TokenText } from './token-text';
import type { Catalog, Connection, Flow } from '../types';
import type { SetupStep } from '../use-setup';

type Props = {
	step: SetupStep;
	/** How many steps are left, with this one. */
	count: number;
	flow: Flow;
	catalog: Catalog;
	/** Whether the plugin or module of this step is being turned on, and what went wrong before. */
	installing: boolean;
	installError: string;
	onInstall: () => void;
	onJetpackConnected: () => void;
	/** The connection is only known for a service whose keys are on this site. */
	onConnected: ( service: string, label: string, connection?: Connection ) => void;
	onAnswer: ( stepId: string, field: string, value: string, label: string ) => void;
	onShow: ( stepId: string ) => void;
	/** The person may have changed something in another tab. */
	onReturn: () => void;
	onSkip: () => void;
};

type PluginSetup = Extract< SetupStep, { kind: 'plugin' } >;

/** What the chat can turn on by itself: a plugin, or a module of Jetpack. */
export type TurnOnStep =
	PluginSetup | ( Extract< SetupStep, { kind: 'jetpack' } > & { setup: 'module' } );

export const canTurnOn = ( step?: SetupStep ): step is TurnOnStep =>
	step?.kind === 'plugin' || ( step?.kind === 'jetpack' && step.setup === 'module' );

function Skip( { disabled, onClick }: { disabled?: boolean; onClick: () => void } ) {
	return (
		<Button
			size="compact"
			variant="minimal"
			tone="neutral"
			disabled={ disabled }
			onClick={ onClick }
		>
			{ __( 'Skip for now', 'jetpack-flow-pkg' ) }
		</Button>
	);
}

/** What a flow needs a plugin or module for, and what is offered. */
export function turnOnQuestion( step: TurnOnStep ) {
	if ( step.kind === 'jetpack' ) {
		return step.message;
	}
	const { plugin, labels } = step;
	const message =
		plugin.status === 'inactive'
			? /* translators: 1: list of trigger and action names, 2: plugin name. */
				__(
					'%1$s needs %2$s, which is installed but not active. Want me to activate it now?',
					'jetpack-flow-pkg'
				)
			: /* translators: 1: list of trigger and action names, 2: plugin name. */
				__( '%1$s needs %2$s. Want me to add it now? It only takes a moment.', 'jetpack-flow-pkg' );
	return sprintf( message, labels.join( ', ' ), plugin.name );
}

export function turnOnAnswer( step: TurnOnStep ) {
	return step.kind === 'jetpack' || step.plugin.status === 'inactive'
		? __( 'Activate now', 'jetpack-flow-pkg' )
		: __( 'Install & activate now', 'jetpack-flow-pkg' );
}

/** Offers to install or activate a plugin, or to turn on a module. */
function TurnOn( {
	step,
	busy,
	error,
	onInstall,
	onSkip,
}: {
	step: TurnOnStep;
	busy: boolean;
	error: string;
	onInstall: () => void;
	onSkip: () => void;
} ) {
	return (
		<>
			<Text>{ turnOnQuestion( step ) }</Text>
			{ error && <ErrorNotice>{ error }</ErrorNotice> }
			<Stack gap="sm">
				<Button size="compact" loading={ busy } disabled={ busy } onClick={ onInstall }>
					{ turnOnAnswer( step ) }
				</Button>
				<Skip disabled={ busy } onClick={ onSkip } />
			</Stack>
		</>
	);
}

/** A button that connects an account without leaving the flow, where the service allows it. */
function ConnectStep( {
	step,
	onConnected,
	onSkip,
}: {
	step: Extract< SetupStep, { kind: 'connect' } >;
	onConnected: ( connection?: Connection ) => void;
	onSkip: () => void;
} ) {
	const { integration, message } = step;
	// Saved keys that the service refused are corrected, not added again.
	const [ saved, setSaved ] = useState< Connection >();
	/* translators: %s: service name, such as Telegram. */
	const label = sprintf( __( 'Connect %s', 'jetpack-flow-pkg' ), integration.label );

	let button = (
		<ConnectionDialog
			integration={ integration }
			connection={ saved }
			label={ label }
			onSaved={ setSaved }
			onConnected={ onConnected }
		/>
	);
	if ( integration.id === 'social' ) {
		const url = new URL( window.location.href );
		url.searchParams.set( 'p', '/connections' );
		button = (
			<ButtonLink variant="outline" size="compact" href={ url.href } openInNewTab>
				{ label }
			</ButtonLink>
		);
	} else if ( integration.storage === 'wordpress_com' ) {
		button = <SingleAccount integration={ integration } onConnected={ onConnected } />;
	}

	return (
		<>
			<Text>{ message }</Text>
			<Stack align="center" gap="sm" wrap="wrap">
				{ button }
				<Skip onClick={ onSkip } />
			</Stack>
		</>
	);
}

/** The next thing to set up, as a message in the chat with what it takes to do it. */
export function NextStep( {
	step,
	count,
	flow,
	catalog,
	installing,
	installError,
	onInstall,
	onJetpackConnected,
	onConnected,
	onAnswer,
	onShow,
	onReturn,
	onSkip,
}: Props ) {
	const isElsewhere =
		( step.kind === 'note' && !! step.url ) ||
		( step.kind === 'connect' && step.integration.id === 'social' );

	useEffect( () => {
		if ( ! isElsewhere ) {
			return undefined;
		}
		window.addEventListener( 'focus', onReturn );
		return () => window.removeEventListener( 'focus', onReturn );
	}, [ isElsewhere, onReturn ] );

	const content = () => {
		if ( step.kind === 'half' ) {
			return (
				<>
					<Text>{ step.question }</Text>
					<Text variant="body-sm">
						{ step.field === 'triggers'
							? __( 'Tell me below, or pick a trigger in the flow.', 'jetpack-flow-pkg' )
							: __( 'Tell me below, or pick an action in the flow.', 'jetpack-flow-pkg' ) }
					</Text>
					<Stack>
						<Skip onClick={ onSkip } />
					</Stack>
				</>
			);
		}
		if ( canTurnOn( step ) ) {
			return (
				<TurnOn
					step={ step }
					busy={ installing }
					error={ installError }
					onInstall={ onInstall }
					onSkip={ onSkip }
				/>
			);
		}
		if ( step.kind === 'jetpack' ) {
			return (
				<>
					<Text>{ step.message }</Text>
					<JetpackConnection onConnected={ onJetpackConnected }>
						<Skip onClick={ onSkip } />
					</JetpackConnection>
				</>
			);
		}
		if ( step.kind === 'connect' ) {
			return (
				<ConnectStep
					step={ step }
					onConnected={ connection =>
						onConnected( step.service, step.integration.label, connection )
					}
					onSkip={ onSkip }
				/>
			);
		}
		if ( step.kind === 'question' ) {
			const target = flow.steps.find( item => item.id === step.step_id );
			const action = target && actionOf( target, catalog );
			const field = action?.fields.find( item => item.name === step.field );
			return (
				field && (
					<SetupQuestion
						step={ target }
						action={ action }
						field={ field }
						question={ step.question }
						problem={ step.message }
						instructions={ step.instructions }
						catalog={ catalog }
						onAnswer={ ( value, label ) => onAnswer( target.id, field.name, value, label ) }
						onSkip={ onSkip }
					/>
				)
			);
		}
		return (
			<>
				<Text>
					<TokenText text={ step.message } />
				</Text>
				<Stack align="center" gap="sm" wrap="wrap">
					{ step.url && (
						<ButtonLink variant="outline" size="compact" href={ step.url } openInNewTab>
							{ step.link }
						</ButtonLink>
					) }
					{ ! step.url && step.step_id && (
						<Button variant="outline" size="compact" onClick={ () => onShow( step.step_id ) }>
							{ __( 'Show in the flow', 'jetpack-flow-pkg' ) }
						</Button>
					) }
					<Skip onClick={ onSkip } />
				</Stack>
			</>
		);
	};

	return (
		<Stack
			key={ step.key }
			direction="column"
			gap="md"
			className="jetpack-flow-chat__message is-assistant is-step jetpack-flow-enter"
		>
			<Text variant="heading-sm">
				{ count > 1
					? sprintf(
							/* translators: %d: number of things left to set up, always more than one. */
							__( 'Next step (%d left)', 'jetpack-flow-pkg' ),
							count
						)
					: __( 'One last thing', 'jetpack-flow-pkg' ) }
			</Text>
			{ content() }
		</Stack>
	);
}
