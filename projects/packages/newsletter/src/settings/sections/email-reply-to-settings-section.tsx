/**
 * External dependencies
 */
import { getSiteData, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { speak } from '@wordpress/a11y';
import { useDispatch } from '@wordpress/data';
import {
	createInterpolateElement,
	useCallback,
	useEffect,
	useId,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import {
	Button,
	Card,
	Field,
	Fieldset,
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
	// Told when the field holds an address that was typed but not sent for confirmation, which leaving the page would lose.
	onUnsentAddressChange?: ( hasUnsentAddress: boolean ) => void;
}

interface ApiError {
	code?: string;
	message?: string;
	data?: { resend_available_at?: string };
}

const LEARN_MORE_URL = 'https://wordpress.com/support/newsletter-settings/';

// Set by WordPress.com when it redirects back after the address is confirmed.
const CONFIRMED_QUERY_ARG = 'reply_to_confirmed';

// ASCII only, like `is_email()`, minus the apostrophe `is_email()` allows but WordPress.com refuses.
const EMAIL_PATTERN = /^[A-Za-z0-9!#$%&*+/=?^_`{|}~.-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/;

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
 * Compare email addresses the way WordPress.com does, ignoring case.
 *
 * @param a - An address.
 * @param b - Another address.
 * @return Whether they're the same address.
 */
function isSameEmail( a: string, b: string ): boolean {
	return a.trim().toLowerCase() === b.trim().toLowerCase();
}

/**
 * Where replies go while a new address waits for confirmation, for the hint under the field.
 *
 * Kept apart from getPendingNoticeFallback(): choosing between two __() calls with a
 * ternary gets merged by the minifier into one call the translation tools can't read.
 *
 * @param saved          - The saved reply-to option.
 * @param confirmedEmail - The confirmed custom address, if any.
 * @return The sentence.
 */
function getPendingFallback( saved: ReplyToOption, confirmedEmail: string ): string {
	switch ( saved ) {
		case 'author':
			return __( 'Until then, replies go to the post author.', 'jetpack-newsletter' );
		case 'no-reply':
			return __( 'Until then, replies stay turned off.', 'jetpack-newsletter' );
		case 'custom':
			if ( ! confirmedEmail ) {
				return __( 'Until then, replies aren’t delivered.', 'jetpack-newsletter' );
			}
			return sprintf(
				/* translators: %s: the currently confirmed reply-to email address. */
				__( 'Until then, replies go to %s.', 'jetpack-newsletter' ),
				confirmedEmail
			);
		default:
			return __( 'Until then, replies are posted as public comments.', 'jetpack-newsletter' );
	}
}

/**
 * Where replies go while a new address waits for confirmation, for the pending notice.
 *
 * @param saved          - The saved reply-to option.
 * @param confirmedEmail - The confirmed custom address, if any.
 * @return The sentence.
 */
function getPendingNoticeFallback( saved: ReplyToOption, confirmedEmail: string ): string {
	switch ( saved ) {
		case 'author':
			return __( 'Until you click it, replies go to the post author.', 'jetpack-newsletter' );
		case 'no-reply':
			return __( 'Until you click it, replies stay turned off.', 'jetpack-newsletter' );
		case 'custom':
			if ( ! confirmedEmail ) {
				return __( 'Until you click it, replies aren’t delivered.', 'jetpack-newsletter' );
			}
			return sprintf(
				/* translators: %s: the currently confirmed reply-to email address. "It" is the link in the confirmation email. */
				__( 'Until you click it, replies go to %s.', 'jetpack-newsletter' ),
				confirmedEmail
			);
		default:
			return __(
				'Until you click it, replies are posted as public comments.',
				'jetpack-newsletter'
			);
	}
}

/**
 * The WordPress.com upsell under a confirmed address, if WordPress.com suggests one.
 *
 * @param props                - Component props.
 * @param props.nudge          - The nudge WordPress.com suggests.
 * @param props.nudgeDomain    - The domain a mailbox nudge refers to, from WordPress.com.
 * @param props.confirmedEmail - The confirmed reply-to address.
 * @return The nudge, or null.
 */
function ReplyToNudge( {
	nudge,
	nudgeDomain,
	confirmedEmail,
}: {
	nudge: ReplyToStatus[ 'nudge' ];
	nudgeDomain: string | null;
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
		return (
			<Field.Details>
				{ createInterpolateElement(
					sprintf(
						/* translators: %s: an example email address on a domain named after the site, e.g. hello@wapuubakery.com. */
						__(
							'Want replies at your own address, like %s? <link>Get a domain</link>',
							'jetpack-newsletter'
						),
						`hello@${ siteSlug.split( '.' )[ 0 ] }.com`
					),
					{ link: <Link href={ href } /> }
				) }
			</Field.Details>
		);
	}

	// Email is sold on the registered domain; until WordPress.com sends it, the custom primary domain is the slug.
	const domain = nudgeDomain || siteSlug;
	// A "+tag" is a filter on the current mailbox, not a name to carry over to a new one.
	const localPart = confirmedEmail.split( '@' )[ 0 ].split( '+' )[ 0 ];
	return (
		<Field.Details>
			{ createInterpolateElement(
				sprintf(
					/* translators: %s: a suggested email address on the site's own domain, e.g. hello@example.com. */
					__(
						'Want replies at an address like %s? <link>Add mailbox</link>',
						'jetpack-newsletter'
					),
					`${ localPart }@${ domain }`
				),
				{
					link: <Link href={ `https://wordpress.com/email/${ domain }/purchase/${ siteSlug }` } />,
				}
			) }
		</Field.Details>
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
	onUnsentAddressChange,
}: EmailReplyToSettingsSectionProps ): JSX.Element {
	const scriptData = getNewsletterScriptData();
	const saved = data.jetpack_subscriptions_reply_to;
	// A site already on `custom` keeps the option visible even if the flag is turned back off.
	const isCustomEnabled = scriptData?.customReplyToEnabled === true || saved === 'custom';

	const [ status, setStatus ] = useState< ReplyToStatus | null >( null );
	const [ email, setEmail ] = useState( () => scriptData?.replyToEmail ?? '' );
	const [ isCustomPicked, setIsCustomPicked ] = useState( false );
	const [ isSending, setIsSending ] = useState( false );
	const [ isCancelling, setIsCancelling ] = useState( false );
	const [ fieldError, setFieldError ] = useState( '' );
	const [ , setNow ] = useState( Date.now );
	const [ justConfirmed ] = useState( () => isCustomEnabled && consumeConfirmedQueryArg() );
	const isEdited = useRef( false );
	const latestRequest = useRef( 0 );
	// Set when the admin leaves `custom` before a request could report a pending confirmation.
	const hasLeftCustom = useRef( false );

	const { createNotice } = useDispatch( noticesStore );
	const showSuccessSnackbar = useCallback(
		( message: string ) => createNotice( 'success', message, { type: 'snackbar' } ),
		[ createNotice ]
	);
	const showErrorSnackbar = useCallback(
		( message: string ) =>
			createNotice( 'error', message, { type: 'snackbar', explicitDismiss: true } ),
		[ createNotice ]
	);

	// Only the newest request may update the card, and never over what the admin is typing.
	const loadStatus = useCallback( ( request: Promise< ReplyToStatus > ) => {
		const requestId = ++latestRequest.current;
		return request.then( next => {
			if ( requestId !== latestRequest.current ) {
				return;
			}
			setStatus( next );
			if ( ! isEdited.current ) {
				setEmail( next.pending?.email || next.email || '' );
			}
		} );
	}, [] );

	useEffect( () => {
		if ( ! isCustomEnabled ) {
			return;
		}
		// Without the status the card still handles the other options, so a failure stays quiet.
		loadStatus( fetchReplyToStatus() ).catch( () => {} );
	}, [ isCustomEnabled, loadStatus ] );

	const pending = status?.pending ?? null;
	const wpcomEmail = status ? status.email : ( scriptData?.replyToEmail ?? '' );
	const siteEmail = status?.site_email ?? wpcomEmail;
	// WordPress.com ignores `custom` unless the site holds the same address it confirmed.
	const confirmedEmail = wpcomEmail && isSameEmail( wpcomEmail, siteEmail ) ? wpcomEmail : '';
	const selected: ReplyToOption = isCustomPicked || pending ? 'custom' : saved;

	const cancelPending = useCallback( () => {
		setIsCancelling( true );
		loadStatus( cancelReplyToConfirmation() )
			.catch( () =>
				showErrorSnackbar(
					__( 'Couldn’t cancel the pending confirmation. Try again.', 'jetpack-newsletter' )
				)
			)
			.finally( () => setIsCancelling( false ) );
	}, [ loadStatus, showErrorSnackbar ] );

	const switchToConfirmedAddress = useCallback( () => {
		isEdited.current = false;
		setEmail( confirmedEmail );
		setIsCustomPicked( false );
		setFieldError( '' );
		if ( pending ) {
			cancelPending();
		}
		if ( saved !== 'custom' ) {
			onChange( { jetpack_subscriptions_reply_to: 'custom' } );
		}
	}, [ cancelPending, confirmedEmail, onChange, pending, saved ] );

	// A confirmation that only shows up after the admin picked another option is cancelled, like one already showing.
	useEffect( () => {
		if ( pending && hasLeftCustom.current ) {
			hasLeftCustom.current = false;
			cancelPending();
		}
	}, [ pending, cancelPending ] );

	// Picking the option before the status loaded still switches straight back to a confirmed address.
	useEffect( () => {
		if ( isCustomPicked && confirmedEmail && ! pending && ! isEdited.current ) {
			switchToConfirmedAddress();
		}
	}, [ isCustomPicked, confirmedEmail, pending, switchToConfirmedAddress ] );

	const resendAt = pending?.resend_available_at ? Date.parse( pending.resend_available_at ) : 0;
	// Re-render once a resend is allowed again.
	useEffect( () => {
		const wait = resendAt - Date.now();
		if ( wait <= 0 ) {
			return;
		}
		const timer = setTimeout( () => setNow( Date.now() ), wait + 100 );
		return () => clearTimeout( timer );
	}, [ resendAt ] );

	const handleOptionChange = useCallback(
		( value: unknown ) => {
			const option = value as ReplyToOption;
			if ( option === 'custom' ) {
				hasLeftCustom.current = false;
				if ( confirmedEmail && ! pending ) {
					switchToConfirmedAddress();
				} else {
					setIsCustomPicked( true );
				}
				return;
			}

			isEdited.current = false;
			setIsCustomPicked( false );
			setFieldError( '' );
			if ( pending ) {
				cancelPending();
			} else {
				hasLeftCustom.current = true;
			}
			if ( option !== saved ) {
				onChange( { jetpack_subscriptions_reply_to: option } );
			}
		},
		[ cancelPending, confirmedEmail, onChange, pending, saved, switchToConfirmedAddress ]
	);

	const sendConfirmation = useCallback(
		( address: string ) => {
			setIsSending( true );
			setFieldError( '' );
			hasLeftCustom.current = false;
			loadStatus( sendReplyToConfirmation( address ) )
				.then( () => {
					isEdited.current = false;
					setIsCustomPicked( false );
					// The only sign of a resend, and what tells a screen reader the first one went out.
					showSuccessSnackbar(
						sprintf(
							/* translators: %s: the email address the confirmation link was sent to. */
							__( 'Confirmation email sent to %s.', 'jetpack-newsletter' ),
							address
						)
					);
				} )
				.catch( ( error: ApiError ) => {
					switch ( error.code ) {
						case 'already_confirmed':
							isEdited.current = false;
							setIsCustomPicked( false );
							if ( saved !== 'custom' ) {
								onChange( { jetpack_subscriptions_reply_to: 'custom' } );
							}
							loadStatus( fetchReplyToStatus() ).catch( () => {} );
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
								error.data?.resend_available_at
									? sprintf(
											/* translators: %s: date and time when another confirmation email can be sent. */
											__(
												'You’ve sent the maximum number of confirmation emails. Try again after %s.',
												'jetpack-newsletter'
											),
											new Date( error.data.resend_available_at ).toLocaleString( undefined, {
												dateStyle: 'medium',
												timeStyle: 'short',
											} )
										)
									: __(
											'You’ve sent the maximum number of confirmation emails. Try again later.',
											'jetpack-newsletter'
										)
							);
							break;
						case 'site_not_updated':
							showErrorSnackbar(
								__(
									'We couldn’t update your site with this address. Try again.',
									'jetpack-newsletter'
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
		[ loadStatus, onChange, saved, showErrorSnackbar, showSuccessSnackbar ]
	);

	const trimmedEmail = email.trim();
	const isValidEmail = EMAIL_PATTERN.test( trimmedEmail );
	const isConfirmedInField = !! confirmedEmail && isSameEmail( trimmedEmail, confirmedEmail );
	// The confirmed address needs no new email; the button just switches back to it.
	const isReuse = isConfirmedInField && ( saved !== 'custom' || !! pending );
	const isBusy = isSending || isCancelling;
	const canSend =
		isNewsletterEnabled &&
		isValidEmail &&
		! isBusy &&
		( isReuse || ( ! isConfirmedInField && ! isSameEmail( trimmedEmail, pending?.email ?? '' ) ) );
	const canResend = isNewsletterEnabled && ! isBusy && resendAt <= Date.now();

	// The address WordPress.com holds is prefilled again on the next load, so leaving doesn't lose it.
	const hasUnsentAddress =
		selected === 'custom' &&
		trimmedEmail !== '' &&
		! isConfirmedInField &&
		! isSameEmail( trimmedEmail, wpcomEmail ) &&
		! isSameEmail( trimmedEmail, pending?.email ?? '' );
	useEffect( () => {
		onUnsentAddressChange?.( hasUnsentAddress );
		return () => onUnsentAddressChange?.( false );
	}, [ hasUnsentAddress, onUnsentAddressChange ] );

	const errorId = useId();
	// The success notice is there from the first render, which a screen reader doesn't announce.
	const showsJustConfirmed = justConfirmed && !! status && ! pending && !! confirmedEmail;
	useEffect( () => {
		if ( showsJustConfirmed ) {
			speak(
				__( 'Address confirmed', 'jetpack-newsletter' ) +
					' ' +
					sprintf(
						/* translators: %s: the confirmed reply-to email address. */
						__( 'Replies to your newsletter go to %s.', 'jetpack-newsletter' ),
						confirmedEmail
					)
			);
		}
	}, [ showsJustConfirmed, confirmedEmail ] );

	const handleEmailChange = useCallback( ( event: ChangeEvent< HTMLInputElement > ) => {
		isEdited.current = true;
		setEmail( event.target.value );
		setFieldError( '' );
	}, [] );

	const handleEmailBlur = useCallback( () => {
		if ( trimmedEmail && ! EMAIL_PATTERN.test( trimmedEmail ) ) {
			setFieldError( __( 'Enter a valid email address.', 'jetpack-newsletter' ) );
		}
	}, [ trimmedEmail ] );

	const handleSend = useCallback(
		() => ( isReuse ? switchToConfirmedAddress() : sendConfirmation( trimmedEmail ) ),
		[ isReuse, sendConfirmation, trimmedEmail, switchToConfirmedAddress ]
	);
	const handleEmailKeyDown = useCallback(
		( event: KeyboardEvent ) => {
			if ( event.key === 'Enter' && canSend ) {
				event.preventDefault();
				handleSend();
			}
		},
		[ canSend, handleSend ]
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

	const isConfirmedShown = ! pending && saved === 'custom' && isConfirmedInField;
	const customDetails = (
		<Field.Root
			render={
				<Stack
					direction="column"
					gap="sm"
					className="newsletter-reply-to__custom"
					onKeyDown={ stopRadioGroupKeys }
				/>
			}
		>
			<Stack
				direction="row"
				gap="sm"
				align="start"
				wrap="wrap"
				className="newsletter-reply-to__email-row"
			>
				<Input
					className="newsletter-reply-to__email-input"
					type="email"
					value={ email }
					onChange={ handleEmailChange }
					onBlur={ handleEmailBlur }
					onKeyDown={ handleEmailKeyDown }
					disabled={ ! isNewsletterEnabled }
					placeholder="hello@example.com"
					aria-label={ __( 'Reply-to email address', 'jetpack-newsletter' ) }
					aria-invalid={ fieldError ? true : undefined }
					aria-describedby={ fieldError ? errorId : undefined }
				/>
				<Button disabled={ ! canSend } loading={ isSending } onClick={ handleSend }>
					{ isReuse
						? _x(
								'Use this address',
								'switches back to the confirmed reply-to address',
								'jetpack-newsletter'
							)
						: _x(
								'Send confirmation email',
								'emails a reply-to confirmation link',
								'jetpack-newsletter'
							) }
				</Button>
			</Stack>
			{ fieldError && (
				// An alert, so a screen reader announces the error when it appears.
				<div role="alert">
					<ValidityIndicator id={ errorId } type="invalid" message={ fieldError } />
				</div>
			) }
			{ ! fieldError && ! pending && ! isConfirmedInField && (
				<Field.Description>
					{ __( 'Click the emailed link to receive replies here.', 'jetpack-newsletter' ) +
						' ' +
						getPendingFallback( saved, confirmedEmail ) }
				</Field.Description>
			) }
			{ pending && (
				<Notice.Root intent="warning">
					<Notice.Title>
						{ __( 'Confirm this address to start getting replies', 'jetpack-newsletter' ) }
					</Notice.Title>
					<Notice.Description>
						{ sprintf(
							/* translators: %s: the pending email address. */
							__( 'We sent a link to %s.', 'jetpack-newsletter' ),
							pending.email
						) }{ ' ' }
						{ getPendingNoticeFallback( saved, confirmedEmail ) }
					</Notice.Description>
					<Notice.Actions>
						<Notice.ActionButton disabled={ ! canResend } onClick={ handleResend }>
							{ __( 'Resend email', 'jetpack-newsletter' ) }
						</Notice.ActionButton>
					</Notice.Actions>
				</Notice.Root>
			) }
			{ isConfirmedShown && (
				<>
					{ justConfirmed ? (
						<Notice.Root intent="success">
							<Notice.Title>{ __( 'Address confirmed', 'jetpack-newsletter' ) }</Notice.Title>
							<Notice.Description>
								{ sprintf(
									/* translators: %s: the confirmed reply-to email address. */
									__( 'Replies to your newsletter go to %s.', 'jetpack-newsletter' ),
									confirmedEmail
								) }
							</Notice.Description>
						</Notice.Root>
					) : (
						<ValidityIndicator
							type="valid"
							message={ __( 'Confirmed. Replies go to this address.', 'jetpack-newsletter' ) }
						/>
					) }
					<ReplyToNudge
						// A saved custom address keeps its controls with the flag off; the upsell doesn't.
						nudge={ ( scriptData?.customReplyToEnabled === true && status?.nudge ) || null }
						nudgeDomain={ status?.nudge_domain ?? null }
						confirmedEmail={ confirmedEmail }
					/>
				</>
			) }
		</Field.Root>
	);

	return (
		<Card.Root id={ REPLY_TO_SECTION_ID }>
			<Card.Header>
				<Card.Title>{ __( 'Reply-to settings', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="md">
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
										<Radio
											value={ option.value }
											disabled={ option.value === 'custom' && isCancelling }
										/>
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
