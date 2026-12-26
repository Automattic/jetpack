import {
	ErrorBoundary,
	ServicesManagement,
} from '@automattic/jetpack-publicize/connection-management';
import requestExternalAccess from '@automattic/request-external-access';
import { Suspense, useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AlertDialog, Button, Card, Link, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import { SocialLogo } from 'social-logos';
import { disconnectIntegration, fetchIntegrationStatus, installAndActivate } from '../api';
import { ProductIcon } from './product-icon';
import type { Integration, IntegrationStatus, Product } from '../types';

const errorText = ( error: unknown ) =>
	( error as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' );

const ErrorNotice = ( { children }: { children: string } ) => (
	<Notice.Root intent="error">
		<Notice.Description>{ children }</Notice.Description>
	</Notice.Root>
);

/** A service with one account per WordPress.com user, connected in a WordPress.com window. */
function SingleAccount( { integration }: { integration: Integration } ) {
	const [ status, setStatus ] = useState< IntegrationStatus | null >( null );
	const [ connecting, setConnecting ] = useState( false );
	const [ error, setError ] = useState( '' );

	const reload = useCallback(
		() =>
			fetchIntegrationStatus( integration.id )
				.then( setStatus )
				.catch( e => setError( errorText( e ) ) ),
		[ integration.id ]
	);

	useEffect( () => {
		reload();
	}, [ reload ] );

	const connect = () => {
		setError( '' );
		setConnecting( true );
		// The window reports back when it closes, with or without an account.
		requestExternalAccess( status?.connect_url ?? '', async () => {
			await reload();
			setConnecting( false );
		} );
	};

	const disconnect = async () => {
		try {
			await disconnectIntegration( integration.id );
			await reload();
		} catch ( e ) {
			return { error: errorText( e ) };
		}
	};

	if ( ! status ) {
		return error ? <ErrorNotice>{ error }</ErrorNotice> : <Spinner />;
	}

	return (
		<Stack direction="column" gap="md">
			<Stack
				align="center"
				justify={ status.connected ? 'space-between' : 'flex-end' }
				gap="sm"
				wrap="wrap"
			>
				{ status.connected && (
					<Text>{ status.accounts[ 0 ]?.label || __( 'Connected', 'jetpack-flow-pkg' ) }</Text>
				) }
				{ status.connected ? (
					<AlertDialog.Root onConfirm={ disconnect }>
						<AlertDialog.Trigger render={ <Button variant="minimal" size="compact" /> }>
							{ __( 'Disconnect', 'jetpack-flow-pkg' ) }
						</AlertDialog.Trigger>
						<AlertDialog.Popup
							intent="irreversible"
							title={ __( 'Disconnect this account?', 'jetpack-flow-pkg' ) }
							description={ __(
								'It is removed from your WordPress.com account, so your other sites and Jetpack Forms stop using it too.',
								'jetpack-flow-pkg'
							) }
							confirmButtonText={ __( 'Disconnect', 'jetpack-flow-pkg' ) }
						/>
					</AlertDialog.Root>
				) : (
					<Button
						variant="outline"
						size="compact"
						loading={ connecting }
						disabled={ connecting || ! status.connect_url }
						onClick={ connect }
					>
						{ __( 'Connect', 'jetpack-flow-pkg' ) }
					</Button>
				) }
			</Stack>
			{ ! status.connected && ! status.connect_url && (
				<ErrorNotice>
					{ __( 'WordPress.com could not be reached. Reload the page.', 'jetpack-flow-pkg' ) }
				</ErrorNotice>
			) }
			{ status.plan_required && (
				<Text variant="body-sm">
					{ __( 'Using it in a flow needs a paid Jetpack Social plan.', 'jetpack-flow-pkg' ) }
				</Text>
			) }
			{ error && <ErrorNotice>{ error }</ErrorNotice> }
		</Stack>
	);
}

/** Jetpack Social's own list of networks and accounts. */
function SocialAccounts() {
	return (
		<ErrorBoundary
			fallback={
				<ErrorNotice>
					{ __( 'Your social accounts could not be loaded. Reload the page.', 'jetpack-flow-pkg' ) }
				</ErrorNotice>
			}
		>
			<Suspense fallback={ <Spinner /> }>
				<ServicesManagement />
			</Suspense>
		</ErrorBoundary>
	);
}

/** Networks Jetpack Social can connect, shown until its own list is available. */
const NETWORKS = [
	[ 'facebook', 'Facebook' ],
	[ 'instagram', 'Instagram' ],
	[ 'threads', 'Threads' ],
	[ 'linkedin', 'LinkedIn' ],
	[ 'bluesky', 'Bluesky' ],
	[ 'mastodon', 'Mastodon' ],
	[ 'tumblr', 'Tumblr' ],
	[ 'nextdoor', 'Nextdoor' ],
] as const;

const NetworkIcons = () => (
	<Stack gap="md" wrap="wrap">
		{ NETWORKS.map( ( [ icon, name ] ) => (
			<SocialLogo
				key={ icon }
				icon={ icon }
				size={ 32 }
				role="img"
				aria-label={ name }
				style={ { color: `var(--jetpack-social-logo-color-${ icon })`, fill: 'currentColor' } }
			/>
		) ) }
	</Stack>
);

/** What to do before accounts can be connected, with a button when a plugin takes care of it. */
function Setup( { setup }: { setup: NonNullable< Integration[ 'setup' ] > } ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const { plugin } = setup;

	if ( ! plugin ) {
		return (
			<Text>
				{ setup.message } <Link href={ setup.url }>{ setup.label }</Link>
			</Text>
		);
	}

	const activate = async () => {
		setBusy( true );
		setError( '' );
		try {
			await installAndActivate( plugin.file, plugin.status );
			// The plugin's own data only loads with the page.
			window.location.reload();
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};

	const installLabel = __( 'Install Jetpack Social', 'jetpack-flow-pkg' );
	const activateLabel = __( 'Activate Jetpack Social', 'jetpack-flow-pkg' );

	return (
		<Stack direction="column" gap="md">
			<Text>{ setup.message }</Text>
			<Stack>
				<Button loading={ busy } disabled={ busy } onClick={ activate }>
					{ plugin.status === 'missing' ? installLabel : activateLabel }
				</Button>
			</Stack>
			{ error && <ErrorNotice>{ error }</ErrorNotice> }
		</Stack>
	);
}

/** Card of a service whose accounts live with WordPress.com. */
export function WpcomService( { integration }: { integration: Integration } ) {
	const { setup } = integration;
	const accounts =
		integration.id === 'social' ? (
			<SocialAccounts />
		) : (
			<SingleAccount integration={ integration } />
		);

	return (
		<Card.Root>
			<Card.Header>
				<Stack align="center" gap="sm">
					<ProductIcon product={ integration.id as Product } size={ 24 } />
					<Card.Title>{ integration.label }</Card.Title>
				</Stack>
			</Card.Header>
			<Card.Content>
				{ setup ? (
					<Stack direction="column" gap="md">
						{ integration.id === 'social' && <NetworkIcons /> }
						<Setup setup={ setup } />
					</Stack>
				) : (
					accounts
				) }
			</Card.Content>
		</Card.Root>
	);
}
