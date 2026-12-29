import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AlertDialog, Button, Card, Link, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import {
	deleteConnection,
	fetchConnections,
	fetchIntegrations,
	testConnection,
} from '../../src/ui/api';
import { ConnectionDialog } from '../../src/ui/components/connection-dialog';
import { FlowPage } from '../../src/ui/components/flow-page';
import { InstructionsDialog } from '../../src/ui/components/instructions-dialog';
import { ProductIcon } from '../../src/ui/components/product-icon';
import { ServiceDetails } from '../../src/ui/components/service-details';
import { ServiceDialog } from '../../src/ui/components/service-dialog';
import { WpcomService } from '../../src/ui/components/wpcom-service';
import type { Connection, Integration, Product } from '../../src/ui/types';
import '../../src/ui/style.scss';

type Result = { ok: boolean; text: string };

const errorText = ( error: unknown ) =>
	( error as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' );

function ConnectionRow( {
	connection,
	integration,
	onChange,
}: {
	connection: Connection;
	integration: Integration;
	onChange: () => Promise< void >;
} ) {
	const [ testing, setTesting ] = useState( false );
	const [ result, setResult ] = useState< Result | null >( null );

	const test = async () => {
		setTesting( true );
		setResult( null );
		try {
			const { recipients, checked } = await testConnection( connection.id );
			const works = checked
				? __( 'The connection works.', 'jetpack-flow-pkg' )
				: __(
						'The details look right. This service can only be fully tested by sending something from a flow.',
						'jetpack-flow-pkg'
					);
			setResult( {
				ok: true,
				text: recipients.length
					? sprintf(
							/* translators: %s: list of names with their chat IDs. */
							__( 'The connection works. It can send to: %s', 'jetpack-flow-pkg' ),
							recipients.map( ( { label, value } ) => `${ label } (${ value })` ).join( ', ' )
						)
					: works,
			} );
		} catch ( error ) {
			setResult( { ok: false, text: errorText( error ) } );
		}
		setTesting( false );
	};

	const remove = async () => {
		try {
			await deleteConnection( connection.id );
			await onChange();
		} catch ( error ) {
			return { error: errorText( error ) };
		}
	};

	return (
		<Stack direction="column" gap="sm">
			<Stack align="center" justify="space-between" gap="sm" wrap="wrap">
				<Text variant="body-md">
					{ connection.url ? (
						<Link href={ connection.url } openInNewTab>
							{ connection.label }
						</Link>
					) : (
						connection.label
					) }
				</Text>
				<Stack gap="sm" wrap="wrap">
					<Button variant="minimal" size="compact" loading={ testing } onClick={ test }>
						{ __( 'Test', 'jetpack-flow-pkg' ) }
					</Button>
					{ !! integration.instructions?.length && (
						<InstructionsDialog instructions={ integration.instructions } />
					) }
					<ConnectionDialog
						integration={ integration }
						connection={ connection }
						onSaved={ onChange }
					/>
					<AlertDialog.Root onConfirm={ remove }>
						<AlertDialog.Trigger render={ <Button variant="minimal" size="compact" /> }>
							{ __( 'Disconnect', 'jetpack-flow-pkg' ) }
						</AlertDialog.Trigger>
						<AlertDialog.Popup
							intent="irreversible"
							title={ sprintf(
								/* translators: %s: name of a connection. */
								__( 'Disconnect “%s”?', 'jetpack-flow-pkg' ),
								connection.label
							) }
							description={
								connection.used_by.length
									? sprintf(
											/* translators: %s: list of flow names. */
											__(
												'Its keys are removed from this site, and these flows will stop working: %s',
												'jetpack-flow-pkg'
											),
											connection.used_by.join( ', ' )
										)
									: __( 'Its keys are removed from this site.', 'jetpack-flow-pkg' )
							}
							confirmButtonText={ __( 'Disconnect', 'jetpack-flow-pkg' ) }
						/>
					</AlertDialog.Root>
				</Stack>
			</Stack>
			{ connection.problem && (
				<Notice.Root intent="warning">
					<Notice.Description>
						{ sprintf(
							/* translators: 1: service name, such as Mailchimp. 2: what went wrong. */
							__(
								'%1$s cannot start flows right now: %2$s Flow tries again every hour.',
								'jetpack-flow-pkg'
							),
							integration.label,
							connection.problem
						) }
					</Notice.Description>
				</Notice.Root>
			) }
			{ result && (
				<Notice.Root intent={ result.ok ? 'success' : 'error' }>
					<Notice.Description>{ result.text }</Notice.Description>
					<Notice.CloseIconButton
						label={ __( 'Dismiss', 'jetpack-flow-pkg' ) }
						onClick={ () => setResult( null ) }
					/>
				</Notice.Root>
			) }
		</Stack>
	);
}

function ConnectionsStage() {
	const [ integrations, setIntegrations ] = useState< Integration[] | null >( null );
	const [ connections, setConnections ] = useState< Connection[] >( [] );
	const [ error, setError ] = useState( '' );

	const reload = useCallback( () => fetchConnections().then( setConnections ), [] );
	const reloadServices = useCallback( () => fetchIntegrations().then( setIntegrations ), [] );

	useEffect( () => {
		Promise.all( [ reloadServices(), reload() ] ).catch( e => setError( errorText( e ) ) );
	}, [ reload, reloadServices ] );

	return (
		<FlowPage tab="connections">
			<Stack direction="column" gap="lg" className="jetpack-flow">
				<Text>
					{ __(
						'Connect the services your flows use. Keys you enter are stored encrypted on this site and are never shown again. WordPress.com keeps your social and Google accounts.',
						'jetpack-flow-pkg'
					) }
				</Text>
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>{ error }</Notice.Description>
					</Notice.Root>
				) }
				{ ! integrations && ! error && <Spinner /> }
				{ integrations?.map( integration => {
					if ( integration.storage === 'wordpress_com' ) {
						return <WpcomService key={ integration.id } integration={ integration } />;
					}
					const own = connections.filter( c => c.integration === integration.id );
					return (
						<Card.Root key={ integration.id }>
							<Card.Header>
								<Stack align="center" justify="space-between" gap="sm">
									<Stack align="center" gap="sm">
										<ProductIcon product={ integration.id as Product } size={ 24 } />
										<Card.Title>{ integration.label }</Card.Title>
									</Stack>
									{ ( ! integration.custom ||
										!! integration.sends_to?.length ||
										integration.fields.length > 0 ) && (
										<ConnectionDialog
											integration={ integration }
											another={ own.length > 0 }
											onSaved={ reload }
										/>
									) }
								</Stack>
							</Card.Header>
							{ ( integration.custom || own.length > 0 ) && (
								<Card.Content>
									<Stack direction="column" gap="md">
										{ integration.custom && (
											<ServiceDetails
												service={ integration }
												connected={ own.length > 0 }
												onDeleted={ reloadServices }
											/>
										) }
										{ own.map( connection => (
											<ConnectionRow
												key={ connection.id }
												connection={ connection }
												integration={ integration }
												onChange={ reload }
											/>
										) ) }
									</Stack>
								</Card.Content>
							) }
						</Card.Root>
					);
				} ) }
				{ integrations && (
					<Card.Root>
						<Card.Header>
							<Stack align="center" justify="space-between" gap="sm">
								<Stack align="center" gap="sm">
									<ProductIcon product="other_" size={ 24 } />
									<Card.Title>{ __( 'Other', 'jetpack-flow-pkg' ) }</Card.Title>
								</Stack>
								<ServiceDialog onAdded={ reloadServices } />
							</Stack>
						</Card.Header>
						<Card.Content>
							<Text>
								{ __(
									'Connect anything else that has an API or webhooks. Describe it here, or ask an AI app connected to your site to add it.',
									'jetpack-flow-pkg'
								) }
							</Text>
						</Card.Content>
					</Card.Root>
				) }
			</Stack>
		</FlowPage>
	);
}

export const stage = ConnectionsStage;
