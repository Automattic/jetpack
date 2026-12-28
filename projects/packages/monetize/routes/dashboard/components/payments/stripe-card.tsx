import { __, sprintf } from '@wordpress/i18n';
import {
	AlertDialog,
	Badge,
	Button,
	ButtonLink,
	Card,
	Notice,
	Spinner,
	Stack,
	Text,
} from '@wordpress/ui';
import { useCallback, useState } from 'react';
import {
	useDisconnectStripe,
	useMembershipsEarnings,
	useStripeStatus,
} from '../../data/memberships';
import { showSuccessSnackbar } from '../../data/notices';
import { trackPaymentsEvent } from '../../data/tracking';
import { CommissionFees } from '../overview/earnings-card';

/**
 * The site's Stripe connection, with the commission WordPress.com takes.
 *
 * @return The card.
 */
export default function StripeCard() {
	const { data: status, isError, error, isFetching, refetch } = useStripeStatus();
	const { data: earnings } = useMembershipsEarnings();
	const disconnect = useDisconnectStripe();
	const [ confirming, setConfirming ] = useState( false );

	const onConnectClick = useCallback( () => trackPaymentsEvent( 'stripe_connect_click' ), [] );
	const retry = useCallback( () => refetch(), [ refetch ] );
	const onConfirmDisconnect = useCallback( async () => {
		try {
			await disconnect.mutateAsync();
			trackPaymentsEvent( 'stripe_disconnect' );
			showSuccessSnackbar( __( 'Stripe disconnected.', 'jetpack-monetize' ) );
		} catch ( disconnectError ) {
			return {
				close: false,
				error:
					( disconnectError as Error ).message ||
					__( 'Stripe could not be disconnected. Please try again.', 'jetpack-monetize' ),
			};
		}
	}, [ disconnect ] );

	let content;
	let action = null;
	if ( isError ) {
		content = (
			<Notice.Root intent="error">
				<Notice.Description>
					{ error.message ||
						__(
							'Your Stripe connection could not be loaded. Please try again.',
							'jetpack-monetize'
						) }
				</Notice.Description>
				<Notice.Actions>
					<Notice.ActionButton onClick={ retry } loading={ isFetching } disabled={ isFetching }>
						{ __( 'Try again', 'jetpack-monetize' ) }
					</Notice.ActionButton>
				</Notice.Actions>
			</Notice.Root>
		);
	} else if ( ! status ) {
		content = (
			<Stack direction="row" justify="center" className="jp-monetize-loading">
				<Spinner />
			</Stack>
		);
	} else if ( status.isConnected ) {
		content = (
			<Text>
				{ status.accountDescription
					? sprintf(
							/* translators: %s: the Stripe account's name or email address. */
							__( 'Connected to %s.', 'jetpack-monetize' ),
							status.accountDescription
						)
					: __( 'Connected to Stripe.', 'jetpack-monetize' ) }
			</Text>
		);
		action = (
			<AlertDialog.Root
				open={ confirming }
				onOpenChange={ setConfirming }
				onConfirm={ onConfirmDisconnect }
			>
				<AlertDialog.Trigger render={ <Button variant="outline" tone="neutral" size="compact" /> }>
					{ __( 'Disconnect', 'jetpack-monetize' ) }
				</AlertDialog.Trigger>
				<AlertDialog.Popup
					intent="irreversible"
					title={ __( 'Disconnect Stripe?', 'jetpack-monetize' ) }
					description={ __(
						'Once you disconnect payments from Stripe, new subscribers won’t be able to sign up and existing subscriptions will stop working. Paid posts will stay locked. To unlock a post, edit it and remove the Paywall block, or set Audience to Everyone if it doesn’t have one.',
						'jetpack-monetize'
					) }
					confirmButtonText={ __( 'Disconnect', 'jetpack-monetize' ) }
				/>
			</AlertDialog.Root>
		);
	} else {
		content = (
			<Stack direction="column" gap="md" align="start">
				<Text>
					{ __( 'Connect a Stripe account to start collecting payments.', 'jetpack-monetize' ) }
				</Text>
				{ status.accountDescription && (
					<Text variant="body-sm">
						{ sprintf(
							/* translators: %s: the Stripe account's name or email address. */
							__( 'Previously connected to %s.', 'jetpack-monetize' ),
							status.accountDescription
						) }
					</Text>
				) }
				{ ! status.connectUrl && (
					<Text variant="body-sm">
						{ __( 'Ask a site administrator to connect Stripe.', 'jetpack-monetize' ) }
					</Text>
				) }
			</Stack>
		);
		action = status.connectUrl && (
			<ButtonLink size="compact" href={ status.connectUrl } onClick={ onConnectClick }>
				{ __( 'Connect Stripe', 'jetpack-monetize' ) }
			</ButtonLink>
		);
	}

	return (
		<Card.Root>
			<Card.Header>
				<Stack direction="row" gap="md" align="center" justify="space-between">
					<Stack direction="row" gap="sm" align="center">
						<Card.Title render={ <h2 /> }>{ __( 'Stripe', 'jetpack-monetize' ) }</Card.Title>
						{ status?.isSandbox && (
							<Badge intent="medium">{ __( 'Sandbox', 'jetpack-monetize' ) }</Badge>
						) }
					</Stack>
					{ action }
				</Stack>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="lg">
					{ status?.isConnected && ! status.acceptsCharges && (
						<Notice.Root intent="error">
							<Notice.Description>
								{ __(
									'Your Stripe account can’t accept payments right now, so new and renewing subscriptions will fail. Resolve the issue in your Stripe dashboard.',
									'jetpack-monetize'
								) }
							</Notice.Description>
							<Notice.Actions>
								<Notice.ActionLink href="https://dashboard.stripe.com/">
									{ __( 'Open Stripe', 'jetpack-monetize' ) }
								</Notice.ActionLink>
							</Notice.Actions>
						</Notice.Root>
					) }
					{ content }
					{ earnings && earnings.commission !== null && (
						<CommissionFees commission={ earnings.commission } tab="payments" />
					) }
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}
