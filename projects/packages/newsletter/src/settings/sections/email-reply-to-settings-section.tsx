/**
 * External dependencies
 */
import { getSiteData, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { useDispatch } from '@wordpress/data';
import { createInterpolateElement, useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { published } from '@wordpress/icons';
import { store as noticesStore } from '@wordpress/notices';
import {
	Button,
	Card,
	Field,
	Fieldset,
	Icon,
	Input,
	Link,
	Notice,
	Radio,
	RadioGroup,
	Stack,
	ValidityIndicator,
} from '@wordpress/ui';
/**
 * Internal dependencies
 */
import { REPLY_TO_SECTION_ID } from '../anchors';
import { cancelReplyToConfirmation, fetchReplyToStatus, sendReplyToConfirmation } from '../api';
import { getNewsletterScriptData } from '../script-data';
import type { NewsletterSettings, ReplyToOption, ReplyToStatus } from '../types';
import type { ChangeEvent, JSX, KeyboardEvent } from 'react';

interface EmailReplyToSettingsSectionProps {
	data: NewsletterSettings;
	onChange: ( updates: Partial< NewsletterSettings > ) => void;
	isNewsletterEnabled: boolean;
}

interface ApiError {
	code?: string;
	message?: string;
	data?: { resend_available_at?: string };
}

const LEARN_MORE_URL = 'https://wordpress.com/support/newsletter-settings/';

// Set by WordPress.com when it redirects back after the address is confirmed.
const CONFIRMED_QUERY_ARG = 'reply_to_confirmed';

// WordPress.com also refuses quotes and angle brackets, which `is_email()` would allow.
const EMAIL_PATTERN = /^[^\s@"'<>]+@[^\s@"'<>]+\.[^\s@"'<>]+$/;

/**
 * Keep keystrokes in the email field from reaching the radio group, whose arrow keys move between options.
 *
 * @param event - Keyboard event from inside the custom address controls.
 */
function stopRadioGroupKeys( event: KeyboardEvent ) {
	event.stopPropagation();
}

/**
 * Read the one-time "just confirmed" flag from the URL, and drop it so a reload doesn't repeat the notice.
 *
 * @return Whether the visitor just confirmed an address.
 */
function consumeConfirmedQueryArg(): boolean {
	const url = new URL( window.location.href );
	if ( url.searchParams.get( CONFIRMED_QUERY_ARG ) !== '1' ) {
		return false;
	}
	url.searchParams.delete( CONFIRMED_QUERY_ARG );
	window.history.replaceState( window.history.state, '', url.toString() );
	return true;
}

/**
 * Where replies go until a pending address is confirmed.
 *
 * @param saved          - The saved reply-to option.
 * @param confirmedEmail - The previously confirmed address, if any.
 * @return The end of the pending notice's sentence.
 */
function getPendingFallback( saved: ReplyToOption, confirmedEmail: string ): string {
	switch ( saved ) {
		case 'author':
			return __( 'replies go to the post author', 'jetpack-newsletter' );
		case 'no-reply':
			return __( 'replies stay turned off', 'jetpack-newsletter' );
		case 'custom':
			/* translators: %s: the currently confirmed reply-to email address. */
			return sprintf( __( 'replies go to %s', 'jetpack-newsletter' ), confirmedEmail );
		default:
			return __( 'replies are posted as public comments', 'jetpack-newsletter' );
	}
}

/**
 * The WordPress.com upsell under a confirmed address, if WordPress.com suggests one.
 *
 * @param props                - Component props.
 * @param props.nudge          - The nudge WordPress.com suggests.
 * @param props.confirmedEmail - The confirmed reply-to address.
 * @return The nudge, or null.
 */
function ReplyToNudge( {
	nudge,
	confirmedEmail,
}: {
	nudge: ReplyToStatus[ 'nudge' ];
	confirmedEmail: string;
} ): JSX.Element | null {
	const siteSlug = getSiteData()?.suffix;
	if ( ! nudge || ! siteSlug || ! isWpcomPlatformSite() ) {
		return null;
	}

	if ( nudge === 'domain' ) {
		const href = `https://wordpress.com/domains/add/${ siteSlug }?redirect_to=${ encodeURIComponent(
			window.location.href
		) }`;
		return createInterpolateElement(
			__(
				'Want replies at your own address, like hello@yoursite.com? <link>Get a domain</link>',
				'jetpack-newsletter'
			),
			{ link: <Link href={ href } /> }
		);
	}

	// A mailbox nudge means the primary domain is custom, so the site slug is that domain.
	const localPart = confirmedEmail.split( '@' )[ 0 ];
	return createInterpolateElement(
		sprintf(
			/* translators: %s: a suggested email address on the site's own domain, e.g. hello@example.com. */
			__( 'Prefer them at %s? <link>Add a mailbox</link>', 'jetpack-newsletter' ),
			`${ localPart }@${ siteSlug }`
		),
		{ link: <Link href={ `https://wordpress.com/email/${ siteSlug }/purchase/${ siteSlug }` } /> }
	);
}

/**
 * Email Reply-to Settings Section Component
 *
 * Handles the reply-to configuration for newsletter emails.
 *
 * @param {EmailReplyToSettingsSectionProps} props - Component props
 * @return {JSX.Element} The email reply-to settings section
 */
export function EmailReplyToSettingsSection( {
	data,
	onChange,
	isNewsletterEnabled,
}: EmailReplyToSettingsSectionProps ): JSX.Element {
	const isCustomEnabled = getNewsletterScriptData()?.customReplyToEnabled === true;
	const saved = data.jetpack_subscriptions_reply_to;

	const [ status, setStatus ] = useState< ReplyToStatus | null >( null );
	const [ email, setEmail ] = useState( '' );
	const [ isCustomPicked, setIsCustomPicked ] = useState( false );
	const [ isSending, setIsSending ] = useState( false );
	const [ fieldError, setFieldError ] = useState( '' );
	const [ justConfirmed ] = useState( () => isCustomEnabled && consumeConfirmedQueryArg() );

	const { createNotice } = useDispatch( noticesStore );
	const showErrorSnackbar = useCallback(
		( message: string ) =>
			createNotice( 'error', message, { type: 'snackbar', explicitDismiss: true } ),
		[ createNotice ]
	);

	const applyStatus = useCallback( ( next: ReplyToStatus ) => {
		setStatus( next );
		setEmail( next.pending?.email || next.email || '' );
	}, [] );

	useEffect( () => {
		if ( ! isCustomEnabled ) {
			return;
		}
		// Without the status the card still handles the other options, so a failure stays quiet.
		fetchReplyToStatus()
			.then( applyStatus )
			.catch( () => {} );
	}, [ isCustomEnabled, applyStatus ] );

	const pending = status?.pending ?? null;
	const confirmedEmail = status?.email ?? '';
	const selected: ReplyToOption = isCustomPicked || pending ? 'custom' : saved;

	const handleOptionChange = useCallback(
		( value: unknown ) => {
			const option = value as ReplyToOption;
			if ( option === 'custom' ) {
				if ( confirmedEmail && ! pending ) {
					setEmail( confirmedEmail );
					onChange( { jetpack_subscriptions_reply_to: 'custom' } );
				} else {
					setIsCustomPicked( true );
				}
				return;
			}

			setIsCustomPicked( false );
			setFieldError( '' );
			if ( pending ) {
				cancelReplyToConfirmation()
					.then( applyStatus )
					.catch( () =>
						showErrorSnackbar(
							__( 'Couldn’t cancel the pending confirmation. Try again.', 'jetpack-newsletter' )
						)
					);
			}
			if ( option !== saved ) {
				onChange( { jetpack_subscriptions_reply_to: option } );
			}
		},
		[ applyStatus, confirmedEmail, onChange, pending, saved, showErrorSnackbar ]
	);

	const sendConfirmation = useCallback(
		( address: string ) => {
			setIsSending( true );
			setFieldError( '' );
			sendReplyToConfirmation( address )
				.then( next => {
					applyStatus( next );
					setIsCustomPicked( false );
				} )
				.catch( ( error: ApiError ) => {
					switch ( error.code ) {
						case 'already_confirmed':
							setIsCustomPicked( false );
							onChange( { jetpack_subscriptions_reply_to: 'custom' } );
							break;
						case 'invalid_email':
						case 'rest_invalid_param':
							setFieldError( __( 'Enter a valid email address.', 'jetpack-newsletter' ) );
							break;
						case 'undeliverable_email':
							setFieldError(
								__(
									'We can’t deliver email to this address. Check it or try a different one.',
									'jetpack-newsletter'
								)
							);
							break;
						case 'rate_limited':
							setFieldError(
								sprintf(
									/* translators: %s: date and time when another confirmation email can be sent. */
									__(
										'You’ve sent the maximum number of confirmation emails. Try again after %s.',
										'jetpack-newsletter'
									),
									new Date( error.data?.resend_available_at ?? Date.now() ).toLocaleString(
										undefined,
										{ dateStyle: 'medium', timeStyle: 'short' }
									)
								)
							);
							break;
						case 'no_user_tokens':
						case 'no_token_for_user':
							showErrorSnackbar(
								__(
									'Connect your WordPress.com account to send a confirmation email.',
									'jetpack-newsletter'
								)
							);
							break;
						default:
							showErrorSnackbar(
								__( 'Couldn’t send the confirmation email. Try again.', 'jetpack-newsletter' )
							);
					}
				} )
				.finally( () => setIsSending( false ) );
		},
		[ applyStatus, onChange, showErrorSnackbar ]
	);

	const trimmedEmail = email.trim();
	const isValidEmail = EMAIL_PATTERN.test( trimmedEmail );
	const isNewEmail =
		trimmedEmail.toLowerCase() !== confirmedEmail.toLowerCase() &&
		trimmedEmail.toLowerCase() !== ( pending?.email ?? '' ).toLowerCase();
	const canSend = isNewsletterEnabled && isValidEmail && isNewEmail && ! isSending;
	const canResend =
		isNewsletterEnabled &&
		! isSending &&
		( ! pending?.resend_available_at || Date.parse( pending.resend_available_at ) <= Date.now() );

	const handleEmailChange = useCallback( ( event: ChangeEvent< HTMLInputElement > ) => {
		setEmail( event.target.value );
		setFieldError( '' );
	}, [] );

	const handleEmailBlur = useCallback( () => {
		if ( trimmedEmail && ! EMAIL_PATTERN.test( trimmedEmail ) ) {
			setFieldError( __( 'Enter a valid email address.', 'jetpack-newsletter' ) );
		}
	}, [ trimmedEmail ] );

	const handleSend = useCallback(
		() => sendConfirmation( trimmedEmail ),
		[ sendConfirmation, trimmedEmail ]
	);
	const handleResend = useCallback( () => {
		if ( pending ) {
			sendConfirmation( pending.email );
		}
	}, [ pending, sendConfirmation ] );

	const options: Array< { value: ReplyToOption; label: string } > = [
		{
			value: 'comment',
			label: __( 'Replies will be a public comment on the post', 'jetpack-newsletter' ),
		},
		{
			value: 'author',
			label: __(
				"Replies will be sent to the post author's WordPress.com account email",
				'jetpack-newsletter'
			),
		},
		...( isCustomEnabled
			? [
					{
						value: 'custom' as const,
						label: __( 'Replies will be sent to another email address', 'jetpack-newsletter' ),
					},
				]
			: [] ),
		{ value: 'no-reply', label: __( 'Replies are not allowed', 'jetpack-newsletter' ) },
	];

	const customDetails = (
		<Stack
			direction="column"
			gap="sm"
			className="newsletter-reply-to__custom"
			onKeyDown={ stopRadioGroupKeys }
		>
			<Stack direction="row" gap="sm" align="start" className="newsletter-reply-to__email-row">
				<Input
					className="newsletter-reply-to__email-input"
					type="email"
					value={ email }
					onChange={ handleEmailChange }
					onBlur={ handleEmailBlur }
					disabled={ ! isNewsletterEnabled }
					aria-label={ __( 'Reply-to email address', 'jetpack-newsletter' ) }
					aria-invalid={ fieldError ? true : undefined }
				/>
				<Button disabled={ ! canSend } loading={ isSending } onClick={ handleSend }>
					{ __( 'Send confirmation email', 'jetpack-newsletter' ) }
				</Button>
			</Stack>
			{ fieldError && <ValidityIndicator type="invalid" message={ fieldError } /> }
			{ pending && (
				<Notice.Root intent="warning">
					<Notice.Title>
						{ __( 'Confirm this address to start getting replies.', 'jetpack-newsletter' ) }
					</Notice.Title>
					<Notice.Description>
						{ sprintf(
							/* translators: 1: the pending email address, 2: where replies go until then, e.g. "replies go to the post author". */
							__(
								'We sent an email to %1$s. Open it and confirm the address to receive replies here. Until then, %2$s.',
								'jetpack-newsletter'
							),
							pending.email,
							getPendingFallback( saved, confirmedEmail )
						) }
					</Notice.Description>
					<Notice.Actions>
						<Notice.ActionButton disabled={ ! canResend } onClick={ handleResend }>
							{ __( 'Resend email', 'jetpack-newsletter' ) }
						</Notice.ActionButton>
					</Notice.Actions>
				</Notice.Root>
			) }
			{ ! pending && saved === 'custom' && confirmedEmail && (
				<p className="newsletter-reply-to__confirmed">
					<Icon icon={ published } size={ 16 } />
					<span>
						<span>{ __( 'Confirmed. Replies go to this address.', 'jetpack-newsletter' ) }</span>{ ' ' }
						<ReplyToNudge nudge={ status?.nudge ?? null } confirmedEmail={ confirmedEmail } />
					</span>
				</p>
			) }
		</Stack>
	);

	return (
		<Card.Root id={ REPLY_TO_SECTION_ID }>
			<Card.Header>
				<Card.Title>{ __( 'Reply-to settings', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="md">
					{ justConfirmed && confirmedEmail && (
						<Notice.Root intent="success">
							<Notice.Description>
								{ sprintf(
									/* translators: %s: the confirmed reply-to email address. */
									__(
										'Address confirmed. Replies to your newsletter now go to %s.',
										'jetpack-newsletter'
									),
									confirmedEmail
								) }
							</Notice.Description>
						</Notice.Root>
					) }
					<Field.Root>
						<Fieldset.Root
							render={
								<RadioGroup
									value={ selected }
									onValueChange={ handleOptionChange }
									disabled={ ! isNewsletterEnabled }
								/>
							}
						>
							<Fieldset.Legend hideFromVision>
								{ __( 'Reply-to settings', 'jetpack-newsletter' ) }
							</Fieldset.Legend>
							<Fieldset.Details>
								{ createInterpolateElement(
									__(
										'Choose who receives emails when subscribers reply to your newsletter. <link>Learn more</link>',
										'jetpack-newsletter'
									),
									{ link: <Link href={ LEARN_MORE_URL } openInNewTab /> }
								) }
							</Fieldset.Details>
							{ options.map( option => (
								<div key={ option.value } className="newsletter-reply-to__option">
									<Field.Item render={ <Stack gap="sm" align="center" /> }>
										<Radio value={ option.value } />
										<Field.Label variant="plain">{ option.label }</Field.Label>
									</Field.Item>
									{ option.value === 'custom' && selected === 'custom' && customDetails }
								</div>
							) ) }
						</Fieldset.Root>
					</Field.Root>
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}
