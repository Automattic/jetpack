import requestExternalAccess from '@automattic/request-external-access';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AlertDialog, Button, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import { disconnectIntegration, fetchIntegrationStatus } from '../api';
import type { Integration, IntegrationStatus } from '../types';
import type { ReactNode } from 'react';

/** Told whether a service has an account, each time that is known. */
export type OnStatus = ( id: string, connected: boolean ) => void;

export const errorText = ( error: unknown ) =>
	( error as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' );

export const ErrorNotice = ( { children }: { children: ReactNode } ) => (
	<Notice.Root intent="error">
		<Notice.Description>{ children }</Notice.Description>
	</Notice.Root>
);

/** A service with one account per WordPress.com user, connected in a WordPress.com window. */
export function SingleAccount( {
	integration,
	onConnected,
	onStatus,
}: {
	integration: Integration;
	onConnected?: () => void;
	/** Must keep its identity between renders. */
	onStatus?: OnStatus;
} ) {
	const [ status, setStatus ] = useState< IntegrationStatus | null >( null );
	const [ connecting, setConnecting ] = useState( false );
	const [ error, setError ] = useState( '' );

	const reload = useCallback(
		() =>
			fetchIntegrationStatus( integration.id )
				.then( next => {
					setStatus( next );
					onStatus?.( integration.id, next.connected );
					return next.connected;
				} )
				.catch( e => {
					setError( errorText( e ) );
					return false;
				} ),
		[ integration.id, onStatus ]
	);

	useEffect( () => {
		reload();
	}, [ reload ] );

	const connect = () => {
		setError( '' );
		setConnecting( true );
		// The window reports back when it closes, with or without an account.
		requestExternalAccess( status?.connect_url ?? '', async () => {
			const isConnected = await reload();
			setConnecting( false );
			if ( isConnected ) {
				onConnected?.();
			}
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
