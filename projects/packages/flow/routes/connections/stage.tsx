import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AlertDialog, Button, Card, Link, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import {
	deleteConnection,
	fetchConnections,
	fetchIntegrations,
	testConnection,
} from '../../src/ui/api';
import { AgentInstructions } from '../../src/ui/components/agent-instructions';
import { ConnectionDialog } from '../../src/ui/components/connection-dialog';
import { DescribeServiceForm } from '../../src/ui/components/describe-service-form';
import { FlowPage } from '../../src/ui/components/flow-page';
import { InstructionsDialog } from '../../src/ui/components/instructions-dialog';
import { ProductIcon } from '../../src/ui/components/product-icon';
import { ServiceDetails } from '../../src/ui/components/service-details';
import { ServiceDialog } from '../../src/ui/components/service-dialog';
import { ServiceRequestCard } from '../../src/ui/components/service-request-card';
import { WpcomService } from '../../src/ui/components/wpcom-service';
import { useServiceRequests } from '../../src/ui/use-service-requests';
import type { OnStatus } from '../../src/ui/components/single-account';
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

function ServiceCard( {
	integration,
	connections,
	reload,
	reloadServices,
	onStatus,
}: {
	integration: Integration;
	/** Its own saved connections. */
	connections: Connection[];
	reload: () => Promise< void >;
	reloadServices: () => Promise< void >;
	onStatus: OnStatus;
} ) {
	if ( integration.storage === 'wordpress_com' ) {
		return <WpcomService integration={ integration } onStatus={ onStatus } />;
	}
	const connected = connections.length > 0;
	return (
		<Card.Root>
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
							another={ connected }
							onSaved={ reload }
						/>
					) }
				</Stack>
			</Card.Header>
			{ ( integration.custom || connected ) && (
				<Card.Content>
					<Stack direction="column" gap="md">
						{ integration.custom && (
							<ServiceDetails
								service={ integration }
								connected={ connected }
								onDeleted={ reloadServices }
							/>
						) }
						{ connections.map( connection => (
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
}

const heading = ( key: string, text: string ) => (
	<Text key={ key } variant="heading-lg" render={ <h2 /> }>
		{ text }
	</Text>
);

function ConnectionsStage() {
	const [ integrations, setIntegrations ] = useState< Integration[] | null >( null );
	const [ connections, setConnections ] = useState< Connection[] | null >( null );
	// Accounts that WordPress.com keeps are looked up one service at a time.
	const [ statuses, setStatuses ] = useState< Record< string, boolean > >( {} );
	const [ error, setError ] = useState( '' );

	const onStatus = useCallback< OnStatus >(
		( id, isConnected ) => setStatuses( current => ( { ...current, [ id ]: isConnected } ) ),
		[]
	);
	const reload = useCallback( () => fetchConnections().then( setConnections ), [] );
	const reloadServices = useCallback( () => fetchIntegrations().then( setIntegrations ), [] );

	const describeInput = useRef< HTMLTextAreaElement >( null );
	const { requests, add, retry, remove } = useServiceRequests( () =>
		reloadServices().catch( e => setError( errorText( e ) ) )
	);

	useEffect( () => {
		Promise.all( [ reloadServices(), reload() ] ).catch( e => setError( errorText( e ) ) );
	}, [ reload, reloadServices ] );

	// An AI app may have added a service, or a connection link a key, while this page was in the background.
	useEffect( () => {
		const refresh = () => {
			Promise.all( [ reloadServices(), reload() ] ).catch( () => {} ); // Keep what is shown.
		};
		window.addEventListener( 'focus', refresh );
		return () => window.removeEventListener( 'focus', refresh );
	}, [ reload, reloadServices ] );

	const connectionsOf = ( { id }: Integration ) =>
		connections?.filter( c => c.integration === id ) ?? [];
	const isConnected = ( integration: Integration ) =>
		statuses[ integration.id ] || connectionsOf( integration ).length > 0;
	const card = ( integration: Integration ) => (
		<ServiceCard
			key={ integration.id }
			integration={ integration }
			connections={ connectionsOf( integration ) }
			reload={ reload }
			reloadServices={ reloadServices }
			onStatus={ onStatus }
		/>
	);
	// Cards would jump if they were shown before it is known which are connected.
	const services = connections || error ? integrations : null;
	const connected = services?.filter( isConnected ) ?? [];
	const others = services?.filter( integration => ! isConnected( integration ) ) ?? [];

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
				{ ! services && ! error && <Spinner /> }
				{ /* One list, as a card that moves to another parent loses its state. */ }
				{ [
					...( connected.length
						? [
								heading( '_connected', __( 'Connected', 'jetpack-flow-pkg' ) ),
								...connected.map( card ),
								heading( '_others', __( 'More services', 'jetpack-flow-pkg' ) ),
							]
						: [] ),
					...others.map( card ),
					...requests.map( request => (
						<ServiceRequestCard
							key={ `_request-${ request.id }` }
							request={ request }
							onRetry={ description => {
								retry( request.id, description );
								describeInput.current?.focus(); // The button that had focus is gone.
							} }
							onRemove={ () => {
								remove( request.id );
								describeInput.current?.focus();
							} }
						/>
					) ),
				] }
				{ services && (
					<Card.Root>
						<Card.Header>
							<Stack align="center" gap="sm">
								<ProductIcon product="other_" size={ 24 } />
								<Card.Title>{ __( 'Other', 'jetpack-flow-pkg' ) }</Card.Title>
							</Stack>
						</Card.Header>
						<Card.Content>
							<Stack direction="column" gap="lg">
								<Text>
									{ __(
										'Connect anything else that has an API or webhooks. AI works out how to talk to the service, then you enter any keys it needs.',
										'jetpack-flow-pkg'
									) }
								</Text>
								<DescribeServiceForm
									inputRef={ describeInput }
									submitLabel={ __( 'Add', 'jetpack-flow-pkg' ) }
									onSubmit={ add }
								>
									<ServiceDialog onAdded={ reloadServices } />
								</DescribeServiceForm>
								<AgentInstructions />
							</Stack>
						</Card.Content>
					</Card.Root>
				) }
			</Stack>
		</FlowPage>
	);
}

export const stage = ConnectionsStage;
