import { getRedirectUrl } from '@automattic/jetpack-components';
import { Notice } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useContext, useMemo, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Button, Link, SwitchControl, Text } from '@wordpress/ui';
import { store as socialStore } from '../../../social-store';
import { KeyringResult } from '../../../social-store/types';
import { useSupportedServices } from '../../services/use-supported-services';
import { FirstShareContext } from '../first-share';
import styles from './style.module.scss';
import type { FormEvent } from 'react';

type ConfirmationFormProps = {
	keyringResult: KeyringResult;
	onComplete: VoidFunction;
	canMarkAsShared?: boolean;
};

type AccountOption = { label: string; value: string; profile_picture?: string };

/**
 * An account's picture, or its initial when it has none.
 *
 * @param props         - Props.
 * @param props.label   - Account name.
 * @param props.picture - Picture URL.
 * @param props.large   - The single-account size.
 * @param props.badge   - Shown at the corner, such as the platform's icon.
 * @return Avatar.
 */
function Avatar( {
	label,
	picture,
	large,
	badge,
}: {
	label: string;
	picture?: string;
	large?: boolean;
	badge?: React.ReactNode;
} ) {
	return (
		<span className={ styles[ large ? 'avatar-large' : 'avatar' ] } aria-hidden="true">
			{ picture ? (
				<img src={ picture } alt="" />
			) : (
				<span className={ styles.initial }>{ label.trim().charAt( 0 ).toUpperCase() }</span>
			) }
			{ badge ? <span className={ styles.badge }>{ badge }</span> : null }
		</span>
	);
}

/**
 * Maps the reason wpcom reported for an empty account list to copy the user can
 * act on. Unknown or absent reasons fall back to the generic message.
 *
 * @param reason - Value of `additional_external_users_empty_reason` on the keyring result.
 *
 * @return The message to show when there are no accounts to connect.
 */
function getNoAccountsFoundMessage(
	reason: KeyringResult[ 'additional_external_users_empty_reason' ]
) {
	switch ( reason ) {
		case 'no_instagram_account':
			return __(
				'None of your Facebook Pages has an Instagram professional account linked. Link one in Meta Business Suite, then try connecting again.',
				'jetpack-publicize-pkg'
			);
		case 'no_pages':
			return __(
				"You don't manage any Facebook Pages. Instagram Business posting requires a Facebook Page linked to an Instagram professional account.",
				'jetpack-publicize-pkg'
			);
		case 'page_access_denied':
			return __(
				"We couldn't access your Facebook Pages. Reconnect and make sure every Page is selected.",
				'jetpack-publicize-pkg'
			);
		case 'account_check_failed':
			return __(
				"We couldn't check your Instagram account just now. Please try again.",
				'jetpack-publicize-pkg'
			);
		case 'service_error':
			return __(
				"Facebook didn't respond. Please try again in a few minutes.",
				'jetpack-publicize-pkg'
			);
		default:
			return __( 'No accounts/pages found.', 'jetpack-publicize-pkg' );
	}
}

/**
 * Connection confirmation component
 *
 * @param {ConfirmationFormProps} props - Component props
 *
 * @return Connection confirmation component
 */
export function ConfirmationForm( {
	keyringResult,
	onComplete,
	canMarkAsShared,
}: ConfirmationFormProps ) {
	const supportedServices = useSupportedServices();
	const { existingConnections, reconnectingAccount, isSelectingAccount } = useSelect(
		select => {
			const store = select( socialStore );

			return {
				existingConnections: store.getConnections(),
				reconnectingAccount: store.getReconnectingAccount(),
				isSelectingAccount: store.reconnectNeedsAccountSelection( keyringResult ),
			};
		},
		[ keyringResult ]
	);

	const { createErrorNotice } = useDispatch( noticesStore );
	const onFirstConnect = useContext( FirstShareContext );

	const service = supportedServices.find(
		supportedService => supportedService.id === keyringResult.service
	);
	const isAlreadyConnected = useCallback(
		( externalID: string ) => {
			return existingConnections.some(
				connection =>
					connection.service_name === service?.id && connection.external_id === externalID
			);
		},
		[ existingConnections, service?.id ]
	);

	const accounts = useMemo( () => {
		const connected: Array< AccountOption > = [];
		const not_connected: Array< AccountOption > = [];

		// Better safe than sorry
		if ( ! service ) {
			return { connected, not_connected };
		}

		const options: Array< AccountOption > = [];

		// If user account is supported, add it to the list
		if ( ! service.supports.additional_users_only ) {
			options.push( {
				label: keyringResult.external_display || keyringResult.external_name,
				value: keyringResult.external_ID,
				profile_picture: keyringResult.external_profile_picture,
			} );
		}

		if ( service.supports.additional_users && keyringResult.additional_external_users?.length ) {
			for ( const user of keyringResult.additional_external_users ) {
				options.push( {
					label: user.external_name,
					value: user.external_ID,
					profile_picture: user.external_profile_picture,
				} );
			}
		}

		// Split the options into connected and not connected
		for ( const option of options ) {
			if ( isAlreadyConnected( option.value ) ) {
				connected.push( option );
			} else {
				not_connected.push( option );
			}
		}

		return { connected, not_connected };
	}, [ isAlreadyConnected, keyringResult, service ] );

	const { createConnection, setReconnectingAccount, reconnectWithAccount } =
		useDispatch( socialStore );

	const onConfirm = useCallback(
		async ( event: FormEvent ) => {
			event.preventDefault();
			// Prevent Jetpack settings from being submitted
			event.stopPropagation();

			const form = event.target as HTMLFormElement;
			const formData = new FormData( form );

			const external_user_ID = formData.get( 'external_user_ID' );

			if ( ! external_user_ID ) {
				createErrorNotice( __( 'Please select an account to connect.', 'jetpack-publicize-pkg' ), {
					type: 'snackbar',
				} );
				return;
			}

			if ( isSelectingAccount ) {
				// Do not await, to unblock the UI.
				reconnectWithAccount( reconnectingAccount.connection_id, external_user_ID.toString() );
				onComplete();
				return;
			}

			const data = {
				external_user_ID: service.supports.additional_users ? external_user_ID : undefined,
				keyring_connection_ID: keyringResult.ID,
				shared: formData.get( 'shared' ) ? true : undefined,
			};

			const accountInfo = accounts.not_connected.find(
				option => option.value === external_user_ID
			);

			if ( reconnectingAccount ) {
				setReconnectingAccount( undefined );
			}

			const optimistic = {
				display_name: accountInfo?.label,
				profile_picture: accountInfo?.profile_picture,
				service_name: service.id,
				external_id: external_user_ID.toString(),
			};

			// A site's first account ends on the first-share step, which shows its own message.
			if ( onFirstConnect ) {
				onFirstConnect( createConnection( data, optimistic, { silent: true } ), service );
				onComplete();
				return;
			}

			// Do not await the connection creation to unblock the UI
			createConnection( data, optimistic );

			onComplete();
		},
		[
			createConnection,
			isSelectingAccount,
			reconnectWithAccount,
			reconnectingAccount,
			setReconnectingAccount,
			createErrorNotice,
			keyringResult.ID,
			onComplete,
			accounts.not_connected,
			onFirstConnect,
			service,
		]
	);

	const emptyReason = keyringResult.additional_external_users_empty_reason;
	let noAccountsMessage: string = getNoAccountsFoundMessage( emptyReason );

	if ( isSelectingAccount && ! emptyReason ) {
		noAccountsMessage = __(
			'No Page or account is available for this connection. Disconnect it, then connect again and choose the Page or account to share to.',
			'jetpack-publicize-pkg'
		);
	} else if ( accounts.connected.length ) {
		noAccountsMessage = _x(
			'No more accounts/pages found.',
			'Message shown when there are no connections found to connect',
			'jetpack-publicize-pkg'
		);
	}

	const choices = accounts.not_connected;
	const firstChoice =
		choices.find( option =>
			reconnectingAccount && ! isSelectingAccount
				? reconnectingAccount.service_name === service?.id &&
					reconnectingAccount.external_id === option.value
				: true
		) ?? choices[ 0 ];
	const [ selected, setSelected ] = useState( firstChoice?.value );
	const onPick = useCallback(
		( event: React.ChangeEvent< HTMLInputElement > ) => setSelected( event.target.value ),
		[]
	);
	const selectedLabel = choices.find( option => option.value === selected )?.label ?? '';
	const single = choices.length === 1 ? choices[ 0 ] : null;
	const ServiceIcon = service?.icon;
	const signedInAs = keyringResult.external_display || keyringResult.external_name;

	const linkedInWarning = keyringResult?.show_linkedin_warning ? (
		<Notice status="warning" isDismissible={ false }>
			<p>
				{ __(
					'We could not retrieve which company pages you have access to. This is a known issue with the LinkedIn API. If you would like to connect a company page, please retry after 5 minutes.',
					'jetpack-publicize-pkg'
				) }
				&nbsp;
				<Link
					openInNewTab
					key="linkedin-api-documentaion"
					href={ getRedirectUrl( 'jetpack-linkedin-permissions-warning' ) }
				>
					{ __( 'Learn more', 'jetpack-publicize-pkg' ) }
				</Link>
			</p>
		</Notice>
	) : null;

	const sharedSwitch =
		canMarkAsShared && ! isSelectingAccount ? (
			<SwitchControl
				name="shared"
				defaultChecked
				label={ __( 'Other editors can share to it', 'jetpack-publicize-pkg' ) }
				description={ __(
					'Anyone who can publish on this site can use this account. You can change this later.',
					'jetpack-publicize-pkg'
				) }
			/>
		) : null;

	const connectedNote = accounts.connected.length ? (
		<ul className={ styles[ 'already-connected' ] }>
			{ accounts.connected.map( ( connection, i ) => (
				<li key={ connection.label + i }>
					<Avatar label={ connection.label } picture={ connection.profile_picture } />
					<span>
						{ sprintf(
							/* translators: %s: account name. */
							__( '%s is already connected.', 'jetpack-publicize-pkg' ),
							connection.label
						) }
					</span>
				</li>
			) ) }
		</ul>
	) : null;

	let body: React.ReactNode;
	if ( ! choices.length ) {
		body = <Text render={ <p /> }>{ noAccountsMessage }</Text>;
	} else if ( single && ! isSelectingAccount ) {
		// One account to connect: just confirm it.
		body = (
			<div className={ styles.single }>
				<Avatar
					large
					label={ single.label }
					picture={ single.profile_picture }
					badge={ ServiceIcon ? <ServiceIcon iconSize={ 20 } /> : null }
				/>
				<Text variant="heading-lg" render={ <h3 /> }>
					{ sprintf(
						/* translators: %s: account name. */
						__( 'Share new posts to %s?', 'jetpack-publicize-pkg' ),
						single.label
					) }
				</Text>
				<Text variant="body-md" className={ styles.muted }>
					{ [ service?.label, service?.accountType ].filter( Boolean ).join( ' · ' ) }
				</Text>
				<input type="hidden" name="external_user_ID" value={ single.value } />
			</div>
		);
	} else {
		body = (
			<>
				<Text variant="body-md" render={ <p /> } className={ styles.muted }>
					{ isSelectingAccount
						? _x(
								'This connection has no Page or account to share to. Select one to finish reconnecting.',
								'Shown when reconnecting a connection that has no Page or account saved',
								'jetpack-publicize-pkg'
							)
						: __(
								'New posts are shared to the account you pick. You can change this for any post in the editor.',
								'jetpack-publicize-pkg'
							) }
				</Text>
				<div
					className={ styles[ 'account-list' ] }
					role="radiogroup"
					aria-label={ __( 'Account to connect', 'jetpack-publicize-pkg' ) }
				>
					{ choices.map( option => (
						<label
							key={ option.value }
							htmlFor={ `external_user_ID__${ option.value }` }
							className={ styles[ 'account-row' ] }
						>
							<input
								id={ `external_user_ID__${ option.value }` }
								type="radio"
								name="external_user_ID"
								value={ option.value }
								checked={ selected === option.value }
								onChange={ onPick }
								required
							/>
							<Avatar label={ option.label } picture={ option.profile_picture } />
							<span className={ styles[ 'account-name' ] }>{ option.label }</span>
						</label>
					) ) }
				</div>
			</>
		);
	}

	let submitLabel: string = __( 'Connect', 'jetpack-publicize-pkg' );
	if ( selectedLabel ) {
		/* translators: %s: account name. */
		submitLabel = sprintf( __( 'Connect %s', 'jetpack-publicize-pkg' ), selectedLabel );
	}

	return (
		<section className={ styles.confirmation }>
			<form className={ styles.form } onSubmit={ onConfirm } id="connection-confirmation-form">
				{ /* The single-account view names the account itself. */ }
				{ signedInAs && service && ! ( single && ! isSelectingAccount ) ? (
					<div className={ styles[ 'signed-in' ] }>
						{ ServiceIcon ? <ServiceIcon iconSize={ 20 } /> : null }
						<span>
							{ sprintf(
								/* translators: 1: platform, such as Facebook. 2: account name. */
								__( 'Signed in to %1$s as %2$s', 'jetpack-publicize-pkg' ),
								service.label,
								signedInAs
							) }
						</span>
					</div>
				) : null }
				{ linkedInWarning }
				{ body }
				{ connectedNote }
				{ choices.length ? sharedSwitch : null }
				<input type="hidden" name="keyring_connection_ID" value={ keyringResult.ID } />
			</form>
			<div className={ styles[ 'submit-wrap' ] }>
				<Button variant="minimal" onClick={ onComplete }>
					{ __( 'Cancel', 'jetpack-publicize-pkg' ) }
				</Button>
				{ choices.length ? (
					<Button form="connection-confirmation-form" type="submit">
						{ submitLabel }
					</Button>
				) : null }
			</div>
		</section>
	);
}
