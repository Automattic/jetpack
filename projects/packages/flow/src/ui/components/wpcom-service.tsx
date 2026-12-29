import {
	ErrorBoundary,
	ServicesManagement,
} from '@automattic/jetpack-publicize/connection-management';
import { Suspense, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Card, Link, Spinner, Stack, Text } from '@wordpress/ui';
import { SocialLogo } from 'social-logos';
import { fetchIntegrationStatus, installAndActivate } from '../api';
import { ProductIcon } from './product-icon';
import { ErrorNotice, errorText, SingleAccount } from './single-account';
import type { Integration, Product } from '../types';
import type { OnStatus } from './single-account';

/** Jetpack Social's own list of networks and accounts. */
function SocialAccounts( { onStatus }: { onStatus: OnStatus } ) {
	useEffect( () => {
		fetchIntegrationStatus( 'social' ).then(
			( { connected } ) => onStatus( 'social', connected ),
			() => {} // The list below reports its own errors.
		);
	}, [ onStatus ] );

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
export function WpcomService( {
	integration,
	onStatus,
}: {
	integration: Integration;
	/** Must keep its identity between renders. */
	onStatus: OnStatus;
} ) {
	const { setup } = integration;
	const accounts =
		integration.id === 'social' ? (
			<SocialAccounts onStatus={ onStatus } />
		) : (
			<SingleAccount integration={ integration } onStatus={ onStatus } />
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
