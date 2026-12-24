import { LoadingPlaceholder } from '@automattic/jetpack-components';
import { __, sprintf } from '@wordpress/i18n';
import { Button, ButtonLink, Link, Switch } from '@wordpress/ui';
import { useCallback } from 'react';
import { featuresFrom, getConnectUrl } from '../../../utils/connect-url';
import { getProtectPageUrl } from '../../../utils/protect-page';
import { leavePageFor } from '../../../utils/reload-page';
import { isSettingsConsolidationEnabled } from '../../../utils/settings-consolidation';
import { getProtectLinkLabel } from '../../../utils/settings-link-label';
import { ModuleToggle } from '../../module-toggle';
import { getFeatureConnectReturnUrl, getSwitchLabel } from '../utils';
import {
	CONNECT_INTENT_PARAM,
	isSetupResumeEnabled,
	rememberConnectIntent,
	reloadToTurnOn,
} from './connect-resume';
import { UpgradeButton } from './feature-paid';
import { getFeatureManageUrl, getForcedReason, isPlanLocked, offersConnect } from './feature-state';
import { useFeaturesTracking } from './features-tracking-context';
import { StartForFreeButton } from './start-for-free-button';
import styles from './styles.module.scss';
import { useFeaturePlugin } from './use-main-features';
import type { FeatureState } from './feature-state';
import type { ConnectionStartAction, FeatureActionOrigin } from './features-tracking-context';
import type { Ref } from 'react';

/**
 * Leave to connect a WordPress.com account, coming back to the same Features view.
 *
 * @return Starts the connection for the feature the action was taken on.
 */
export function useAccountConnection() {
	const tracking = useFeaturesTracking();

	return useCallback(
		( state: FeatureState, origin: FeatureActionOrigin, action: ConnectionStartAction ) => {
			const from = featuresFrom( state.feature.slug );
			tracking?.trackConnectionStart( state, origin, action, from );
			// Installing or activating Jetpack from a module's card is the first step of turning that
			// module on, so the return finishes it. Another plugin's Install has already turned it on.
			const remembers = action === 'connect' || state.control.kind === 'install-jetpack';
			const intent = remembers ? rememberConnectIntent( state.feature.slug ) : null;
			const returnUrl = getFeatureConnectReturnUrl(
				undefined,
				intent ? { [ CONNECT_INTENT_PARAM ]: intent } : {}
			);
			leavePageFor( getConnectUrl( from, returnUrl ) );
		},
		[ tracking ]
	);
}

type PluginToggleProps = {
	state: FeatureState;
	origin: FeatureActionOrigin;
	plugin: string;
	isOn: boolean;
	name: string;
	describedby?: string;
};

/**
 * The card switch for a feature switched by its standalone plugin.
 *
 * @param {PluginToggleProps} props             - The component props.
 * @param {FeatureState}      props.state       - Live state for the feature.
 * @param {string}            props.origin      - Which list this control sits in.
 * @param {string}            props.plugin      - The plugin's slug.
 * @param {boolean}           props.isOn        - Whether the plugin is active.
 * @param {string}            props.name        - The feature's name, for the label and notice.
 * @param {string}            props.describedby - Id of the element stating whether it is on.
 * @return The rendered component.
 */
function PluginToggle( { state, origin, plugin, isOn, name, describedby }: PluginToggleProps ) {
	const { run, isBusy } = useFeaturePlugin( plugin, name );
	const tracking = useFeaturesTracking();
	const onChange = useCallback( () => {
		tracking?.trackFeatureAction( {
			state,
			action: isOn ? 'deactivate' : 'activate',
			origin,
		} );
		run( isOn ? 'deactivate' : 'activate' );
	}, [ isOn, origin, run, state, tracking ] );

	return (
		<Switch
			checked={ isOn }
			disabled={ isBusy }
			onCheckedChange={ onChange }
			aria-label={ getSwitchLabel( isOn, name ) }
			aria-describedby={ describedby }
		/>
	);
}

type PlanLockedActionProps = {
	state: FeatureState;
	describedby?: string;
};

/**
 * The control the plan would bring, disabled and off, with the host's Upgrade beside it.
 *
 * A plan-driven feature has no switch of its own, so a switch stands in: it reads like every
 * other card's control, and says the feature is off.
 *
 * @param {PlanLockedActionProps} props             - The component props.
 * @param {FeatureState}          props.state       - Live state for the feature.
 * @param {string}                props.describedby - Id of the element saying why it is disabled.
 * @return The rendered component.
 */
function PlanLockedAction( { state, describedby }: PlanLockedActionProps ) {
	const { name } = state.feature;

	return (
		<>
			{ state.settingsEntry ? (
				<Button
					variant="minimal"
					size="compact"
					disabled
					aria-label={ sprintf(
						/* translators: %s is the feature name. */
						__( 'Configure %s', 'jetpack-my-jetpack' ),
						name
					) }
					aria-describedby={ describedby }
				>
					{ __( 'Configure', 'jetpack-my-jetpack' ) }
				</Button>
			) : (
				<Switch
					checked={ false }
					disabled
					aria-label={ getSwitchLabel( false, name ) }
					aria-describedby={ describedby }
				/>
			) }
			<UpgradeButton state={ state } asLink />
		</>
	);
}

type InstallButtonProps = {
	state?: FeatureState;
	origin: FeatureActionOrigin;
	plugin: string;
	name: string;
	label: string;
	action: 'install' | 'activate';
};

/**
 * A compact button that installs, or activates, the plugin a feature is waiting on.
 *
 * @param {InstallButtonProps} props        - The component props.
 * @param {FeatureState}       props.state  - Live state for the feature, where it is one feature's.
 * @param {string}             props.origin - Whether the button is the card's or the modal's.
 * @param {string}             props.plugin - The plugin's slug, or `jetpack`.
 * @param {string}             props.name   - What to call it in the notice.
 * @param {string}             props.label  - The button's text.
 * @param {string}             props.action - Install when missing, activate when installed.
 * @return The rendered component.
 */
export function InstallButton( {
	state,
	origin,
	plugin,
	name,
	label,
	action,
}: InstallButtonProps ) {
	const { run, isBusy } = useFeaturePlugin( plugin, name );
	const tracking = useFeaturesTracking();
	const connectAccount = useAccountConnection();
	const onClick = useCallback( () => {
		tracking?.trackFeatureAction( { state, action, origin } );
		const connectAfter = Boolean( state?.accountNeeded );
		// When no account connection follows, Jetpack's reload is the end of the module's setup.
		const reloadsToTurnOn =
			! connectAfter && state?.control.kind === 'install-jetpack' && isSetupResumeEnabled();
		run( action, { leavesPage: connectAfter || reloadsToTurnOn } ).then( done => {
			if ( done && connectAfter ) {
				connectAccount( state, origin, 'install' );
			} else if ( done && reloadsToTurnOn ) {
				reloadToTurnOn( state.feature.slug );
			}
		} );
	}, [ action, connectAccount, origin, run, state, tracking ] );
	const busyLabel =
		action === 'install'
			? __( 'Installing…', 'jetpack-my-jetpack' )
			: __( 'Activating…', 'jetpack-my-jetpack' );

	return (
		<Button
			variant="outline"
			size="compact"
			disabled={ isBusy }
			aria-busy={ isBusy || undefined }
			onClick={ onClick }
		>
			{ isBusy ? busyLabel : label }
		</Button>
	);
}

type FeatureActionProps = {
	state: FeatureState;
	describedby?: string;
	origin?: FeatureActionOrigin;
};

/**
 * The card's control, as the feature map decides it.
 *
 * A switch answers in place, so several features can be flipped in a row; the wp-admin sidebar
 * is refreshed after each (see `use-sidebar-sync.ts`). Installing Jetpack reloads the page, and
 * connecting an account leaves it.
 *
 * @param {FeatureActionProps} props             - The component props.
 * @param {FeatureState}       props.state       - Live state for the feature.
 * @param {string}             props.describedby - Id of the element stating whether it is on.
 * @param {string}             props.origin      - Which list this control sits in.
 * @return The rendered component, or null when nothing here can switch the feature.
 */
export function FeatureAction( { state, describedby, origin = 'card' }: FeatureActionProps ) {
	const { control, feature } = state;
	const manageUrl = getFeatureManageUrl( state );
	const pluginName = feature.plugin_name || feature.name;
	const tracking = useFeaturesTracking();

	const onModuleSwitch = useCallback(
		( active: boolean ) =>
			tracking?.trackFeatureAction( {
				state,
				action: active ? 'activate' : 'deactivate',
				origin,
			} ),
		[ origin, state, tracking ]
	);
	const onManageClick = useCallback(
		() => tracking?.trackManageClick( state, 'campaigns_warning' ),
		[ state, tracking ]
	);

	if ( state.pending ) {
		return (
			// The size of the switch it stands in for, so the row does not resize.
			<LoadingPlaceholder width={ 32 } height={ 16 } className={ styles[ 'skeleton-switch' ] } />
		);
	}

	if ( offersConnect( state ) ) {
		return <ConnectButton state={ state } origin={ origin } />;
	}

	if ( isPlanLocked( state ) ) {
		return <PlanLockedAction state={ state } describedby={ describedby } />;
	}

	switch ( control.kind ) {
		case 'plan':
			if ( state.status === 'active' ) {
				return null;
			}

			// Paid for, with its plugin off: activating it is all that is left to do.
			if ( control.activatePlugin && state.feature.included ) {
				return (
					<InstallButton
						state={ state }
						origin={ origin }
						plugin={ control.activatePlugin }
						name={ pluginName }
						label={ __( 'Activate', 'jetpack-my-jetpack' ) }
						action="activate"
					/>
				);
			}

			// Otherwise there is a sale to offer instead of a switch; buying it sets the plugin up.
			return <UpgradeButton state={ state } />;

		case 'module': {
			if ( getForcedReason( state ) ) {
				return null;
			}

			const protectPageUrl = getProtectPageUrl( control.module.module );
			if ( protectPageUrl && isSettingsConsolidationEnabled() ) {
				const { text, label } = getProtectLinkLabel( feature.name, state.status === 'active' );
				return (
					<Link href={ protectPageUrl } aria-label={ label } aria-describedby={ describedby }>
						{ text }
					</Link>
				);
			}

			if ( protectPageUrl ) {
				const { text, label } = getProtectLinkLabel( feature.name, true );
				return (
					<ButtonLink
						href={ protectPageUrl }
						variant="outline"
						size="compact"
						aria-label={ label }
						aria-describedby={ describedby }
					>
						{ text }
					</ButtonLink>
				);
			}

			return (
				<ModuleToggle
					module={ control.module }
					reloadAfterToggle={ false }
					describedby={ describedby }
					onSwitch={ onModuleSwitch }
					onManageClick={ onManageClick }
					manageUrl={ manageUrl }
				/>
			);
		}

		case 'plugin':
			if ( control.override ) {
				return null;
			}

			return (
				<PluginToggle
					state={ state }
					origin={ origin }
					plugin={ control.plugin }
					isOn={ state.status === 'active' }
					name={ pluginName }
					describedby={ describedby }
				/>
			);

		case 'install-plugin':
			// Already running on the plan, so the card opens it; Install stays in the modal.
			if ( control.runsWithoutPlugin && manageUrl ) {
				return (
					<ButtonLink href={ manageUrl } variant="outline" size="compact">
						{ __( 'Open', 'jetpack-my-jetpack' ) }
					</ButtonLink>
				);
			}

			// FeatureInstallNotice says why, under the description.
			if ( control.blocked ) {
				return null;
			}

			return (
				<InstallButton
					state={ state }
					origin={ origin }
					plugin={ control.plugin }
					name={ pluginName }
					label={ __( 'Install', 'jetpack-my-jetpack' ) }
					action="install"
				/>
			);

		case 'install-jetpack':
			if ( control.blocked ) {
				return null;
			}

			return <JetpackButton state={ state } origin={ origin } installed={ control.installed } />;

		case 'free-product':
			return (
				<span className={ styles[ 'stacked-actions' ] }>
					<StartForFreeButton state={ state } origin={ origin } />
					<UpgradeButton state={ state } asLink />
				</span>
			);

		default:
			return null;
	}
}

type ConnectButtonProps = {
	state: FeatureState;
	origin: FeatureActionOrigin;
	buttonRef?: Ref< HTMLButtonElement >;
	disabled?: boolean;
};

/**
 * Start connecting the WordPress.com account a feature is waiting for.
 *
 * @param {ConnectButtonProps} props           - The component props.
 * @param {FeatureState}       props.state     - Live state for the feature.
 * @param {string}             props.origin    - Which control this is.
 * @param {Ref}                props.buttonRef - Ref to the button, for a caller that moves focus to it.
 * @param {boolean}            props.disabled  - Whether the button is disabled. It stays focusable, so keyboard focus is not lost.
 * @return The rendered component.
 */
export function ConnectButton( { state, origin, buttonRef, disabled }: ConnectButtonProps ) {
	const connectAccount = useAccountConnection();
	const onClick = useCallback(
		() => connectAccount( state, origin, 'connect' ),
		[ connectAccount, origin, state ]
	);

	return (
		<Button
			ref={ buttonRef }
			variant="outline"
			size="compact"
			disabled={ disabled }
			focusableWhenDisabled
			onClick={ onClick }
			aria-label={ sprintf(
				/* translators: %s is the feature name. */
				__( 'Connect account for %s', 'jetpack-my-jetpack' ),
				state.feature.name
			) }
		>
			{ __( 'Connect', 'jetpack-my-jetpack' ) }
		</Button>
	);
}

type JetpackButtonProps = {
	state?: FeatureState;
	origin?: FeatureActionOrigin;
	installed: boolean;
};

/**
 * Install, or activate, the Jetpack plugin for a feature only Jetpack ships.
 *
 * @param {JetpackButtonProps} props           - The component props.
 * @param {FeatureState}       props.state     - Live state for the feature, where it is one feature's.
 * @param {string}             props.origin    - Which control this is; the More Features section's by default.
 * @param {boolean}            props.installed - Whether Jetpack is installed but inactive.
 * @return The rendered component.
 */
export function JetpackButton( {
	state,
	origin = 'more_features',
	installed,
}: JetpackButtonProps ) {
	const activateLabel = __( 'Activate Jetpack', 'jetpack-my-jetpack' );
	const installLabel = __( 'Install Jetpack', 'jetpack-my-jetpack' );

	return (
		<InstallButton
			state={ state }
			origin={ origin }
			plugin="jetpack"
			name="Jetpack"
			label={ installed ? activateLabel : installLabel }
			action={ installed ? 'activate' : 'install' }
		/>
	);
}
