import { __ } from '@wordpress/i18n';
import {
	Button,
	Card,
	CheckboxControl,
	Field,
	Fieldset,
	InputControl,
	SelectControl,
	Stack,
	TextareaControl,
} from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import { newAction, newActionField, newConnectionField, newEvent } from '../service-draft';
import { toId, toSlug } from '../slug';
import { TokenFields } from './token-fields';
import { TokenInput } from './token-input';
import type { ActionFieldDraft, RequestDraft, ServiceDraft } from '../service-draft';
import type { ComponentProps, ReactNode } from 'react';

type TextProps = Omit< ComponentProps< typeof InputControl >, 'onValueChange' > & {
	onChange: ( value: string ) => void;
};

const TextField = ( { onChange, ...props }: TextProps ) => (
	<InputControl { ...noAutofill } { ...props } onValueChange={ onChange } />
);

type LinesProps = Omit< ComponentProps< typeof TextareaControl >, 'onValueChange' > & {
	onChange: ( value: string ) => void;
};

const Lines = ( { onChange, ...props }: LinesProps ) => (
	<TextareaControl { ...noAutofill } rows={ 3 } { ...props } onValueChange={ onChange } />
);

/** A text that can hold values from the form, which are clicked or dragged in. */
const TokenField = ( {
	label,
	description,
	...props
}: { label: string; description?: string } & ComponentProps< typeof TokenInput > ) => (
	<Field.Root>
		<Field.Label>{ label }</Field.Label>
		<TokenInput { ...props } />
		{ description && <Field.Description>{ description }</Field.Description> }
	</Field.Root>
);

function Choice( {
	label,
	description,
	value,
	options,
	onChange,
}: {
	label: string;
	description?: string;
	value: string;
	options: Record< string, string >;
	onChange: ( value: string ) => void;
} ) {
	const items = Object.entries( options ).map( ( [ id, name ] ) => ( { value: id, label: name } ) );
	return (
		<SelectControl
			label={ label }
			description={ description }
			items={ items }
			value={ items.find( item => item.value === value ) ?? null }
			onValueChange={ item => onChange( item?.value ?? '' ) }
		/>
	);
}

const same = ( values: string[] ) => Object.fromEntries( values.map( value => [ value, value ] ) );

type Named = { label: string };

/** Name shown to people, and the ID that follows it until someone changes the ID. */
function NameAndId< T extends Named >( {
	item,
	idKey,
	idLabel,
	idDescription,
	onChange,
}: {
	item: T;
	idKey: keyof T;
	idLabel: string;
	idDescription?: string;
	onChange: ( change: Partial< T > ) => void;
} ) {
	const id = String( item[ idKey ] );
	return (
		<>
			<TextField
				label={ __( 'Name', 'jetpack-flow-pkg' ) }
				required
				value={ item.label }
				onChange={ label =>
					onChange( {
						label,
						...( id === toSlug( item.label ) ? { [ idKey ]: toSlug( label ) } : {} ),
					} as Partial< T > )
				}
			/>
			<TextField
				label={ idLabel }
				description={ idDescription }
				required
				value={ id }
				onChange={ value => onChange( { [ idKey ]: toId( value ) } as Partial< T > ) }
			/>
		</>
	);
}

/** A list whose items can be added, changed and removed. */
function Items< T >( {
	title,
	description,
	items,
	create,
	addLabel,
	removeLabel,
	onChange,
	children,
}: {
	title: string;
	description?: string;
	items: T[];
	create: () => T;
	addLabel: string;
	removeLabel: string;
	onChange: ( items: T[] ) => void;
	children: ( item: T, change: ( change: Partial< T > ) => void ) => ReactNode;
} ) {
	return (
		<Fieldset.Root>
			<Fieldset.Legend>{ title }</Fieldset.Legend>
			{ description && <Fieldset.Description>{ description }</Fieldset.Description> }
			<Stack direction="column" gap="md" align="stretch">
				{ items.map( ( item, index ) => (
					<Card.Root key={ index }>
						<Card.Content>
							<Stack direction="column" gap="md">
								{ children( item, change =>
									onChange(
										items.map( ( old, i ) => ( i === index ? { ...old, ...change } : old ) )
									)
								) }
								<Stack justify="flex-end">
									<Button
										variant="minimal"
										size="compact"
										onClick={ () => onChange( items.filter( ( _, i ) => i !== index ) ) }
									>
										{ removeLabel }
									</Button>
								</Stack>
							</Stack>
						</Card.Content>
					</Card.Root>
				) ) }
				<Stack>
					<Button
						variant="outline"
						size="compact"
						onClick={ () => onChange( [ ...items, create() ] ) }
					>
						{ addLabel }
					</Button>
				</Stack>
			</Stack>
		</Fieldset.Root>
	);
}

function RequestFields( {
	request,
	tokens,
	onChange,
}: {
	request: RequestDraft;
	/** IDs of the values that can go in it. */
	tokens: string[];
	onChange: ( request: RequestDraft ) => void;
} ) {
	const set = ( change: Partial< RequestDraft > ) => onChange( { ...request, ...change } );
	const isText = request.format === 'xml' || request.format === 'text';
	return (
		<Fieldset.Root>
			<Fieldset.Legend>{ __( 'Request', 'jetpack-flow-pkg' ) }</Fieldset.Legend>
			<TokenFields tokens={ request.method === 'GET' ? tokens : [ ...tokens, 'payload' ] }>
				<Stack direction="column" gap="md">
					<Choice
						label={ __( 'Method', 'jetpack-flow-pkg' ) }
						value={ request.method }
						options={ same( [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ] ) }
						onChange={ method => set( { method } ) }
					/>
					<TokenField
						label={ __( 'URL', 'jetpack-flow-pkg' ) }
						dir="ltr"
						description={ __(
							'Starts with https://, or with a connection value that holds the whole address.',
							'jetpack-flow-pkg'
						) }
						value={ request.url }
						onChange={ url => set( { url } ) }
					/>
					<TokenField
						rows={ 3 }
						label={ __( 'Query parameters', 'jetpack-flow-pkg' ) }
						description={ __( 'One “name: value” per line.', 'jetpack-flow-pkg' ) }
						value={ request.query }
						onChange={ query => set( { query } ) }
					/>
					<TokenField
						rows={ 3 }
						label={ __( 'Extra headers', 'jetpack-flow-pkg' ) }
						description={ __( 'One “name: value” per line.', 'jetpack-flow-pkg' ) }
						value={ request.headers }
						onChange={ headers => set( { headers } ) }
					/>
					{ request.method !== 'GET' && (
						<>
							<Choice
								label={ __( 'Body format', 'jetpack-flow-pkg' ) }
								value={ request.format }
								options={ {
									json: 'JSON',
									form: __( 'Form', 'jetpack-flow-pkg' ),
									xml: 'XML',
									text: __( 'Plain text', 'jetpack-flow-pkg' ),
								} }
								onChange={ format => set( { format } ) }
							/>
							<TokenField
								label={ __( 'Body', 'jetpack-flow-pkg' ) }
								description={
									isText
										? __( '“Payload” is everything the trigger provided.', 'jetpack-flow-pkg' )
										: __(
												'Written as JSON, with each value in quotes. “Payload” is everything the trigger provided.',
												'jetpack-flow-pkg'
											)
								}
								rows={ 6 }
								value={ request.body }
								onChange={ body => set( { body } ) }
							/>
						</>
					) }
				</Stack>
			</TokenFields>
		</Fieldset.Root>
	);
}

function ActionField( {
	field,
	onChange,
}: {
	field: ActionFieldDraft;
	onChange: ( change: Partial< ActionFieldDraft > ) => void;
} ) {
	return (
		<>
			<NameAndId
				item={ field }
				idKey="name"
				idLabel={ __( 'ID', 'jetpack-flow-pkg' ) }
				onChange={ onChange }
			/>
			<Choice
				label={ __( 'Type', 'jetpack-flow-pkg' ) }
				value={ field.type }
				options={ {
					text: __( 'Short text', 'jetpack-flow-pkg' ),
					textarea: __( 'Long text', 'jetpack-flow-pkg' ),
					number: __( 'Number', 'jetpack-flow-pkg' ),
					list: __( 'List', 'jetpack-flow-pkg' ),
					select: __( 'Choice', 'jetpack-flow-pkg' ),
				} }
				onChange={ type => onChange( { type } ) }
			/>
			{ field.type === 'select' && (
				<Lines
					label={ __( 'Options', 'jetpack-flow-pkg' ) }
					description={ __(
						'One per line, as “value: name” or only the value.',
						'jetpack-flow-pkg'
					) }
					required
					value={ field.options }
					onChange={ options => onChange( { options } ) }
				/>
			) }
			<TextField
				label={ __( 'Default', 'jetpack-flow-pkg' ) }
				value={ field.default }
				onChange={ value => onChange( { default: value } ) }
			/>
			<CheckboxControl
				label={ __( 'Required', 'jetpack-flow-pkg' ) }
				checked={ field.required }
				onCheckedChange={ required => onChange( { required } ) }
			/>
			<CheckboxControl
				label={ __( 'Decides who receives it or what is changed', 'jetpack-flow-pkg' ) }
				description={ __( 'AI answers cannot be used here.', 'jetpack-flow-pkg' ) }
				checked={ field.target }
				onCheckedChange={ target => onChange( { target } ) }
			/>
		</>
	);
}

type Props = { service: ServiceDraft; onChange: ( service: ServiceDraft ) => void };

/** Every detail Flow stores about an added service. */
export function ServiceForm( { service, onChange }: Props ) {
	const set = ( change: Partial< ServiceDraft > ) => onChange( { ...service, ...change } );
	const setVerify = ( change: Partial< ServiceDraft[ 'verify' ] > ) =>
		set( { verify: { ...service.verify, ...change } } );
	const values = service.fields.map( field => field.name ).filter( Boolean );
	const secrets = service.fields.filter( field => field.secret && field.name );

	return (
		<Stack direction="column" gap="xl">
			<Stack direction="column" gap="md">
				<NameAndId
					item={ service }
					idKey="id"
					idLabel={ __( 'ID', 'jetpack-flow-pkg' ) }
					onChange={ set }
				/>
				<TextField
					label={ __( 'Description', 'jetpack-flow-pkg' ) }
					value={ service.description }
					onChange={ description => set( { description } ) }
				/>
				<TextField
					label={ __( 'Link to API documentation', 'jetpack-flow-pkg' ) }
					type="url"
					value={ service.docs_url }
					onChange={ docs_url => set( { docs_url } ) }
				/>
			</Stack>

			<Items
				title={ __( 'Connection values', 'jetpack-flow-pkg' ) }
				description={ __(
					'What to enter when connecting, such as an API key. Enter the keys themselves later, not in this form.',
					'jetpack-flow-pkg'
				) }
				items={ service.fields }
				create={ newConnectionField }
				addLabel={ __( 'Add value', 'jetpack-flow-pkg' ) }
				removeLabel={ __( 'Remove value', 'jetpack-flow-pkg' ) }
				onChange={ fields => set( { fields } ) }
			>
				{ ( field, change ) => (
					<>
						<NameAndId
							item={ field }
							idKey="name"
							idLabel={ __( 'ID', 'jetpack-flow-pkg' ) }
							onChange={ change }
						/>
						<TextField
							label={ __( 'Where to find it', 'jetpack-flow-pkg' ) }
							value={ field.help }
							onChange={ help => change( { help } ) }
						/>
						<TextField
							label={ __( 'Link to where to find it', 'jetpack-flow-pkg' ) }
							type="url"
							value={ field.help_url }
							onChange={ help_url => change( { help_url } ) }
						/>
						<CheckboxControl
							label={ __( 'Required', 'jetpack-flow-pkg' ) }
							checked={ field.required }
							onCheckedChange={ required => change( { required } ) }
						/>
						<CheckboxControl
							label={ __( 'Secret', 'jetpack-flow-pkg' ) }
							description={ __(
								'Stored encrypted and never shown again. Use it for keys, passwords and webhook addresses.',
								'jetpack-flow-pkg'
							) }
							checked={ field.secret }
							onCheckedChange={ secret => change( { secret } ) }
						/>
					</>
				) }
			</Items>

			<Fieldset.Root>
				<Fieldset.Legend>{ __( 'Every request', 'jetpack-flow-pkg' ) }</Fieldset.Legend>
				<TokenFields tokens={ values }>
					<Stack direction="column" gap="md">
						<TokenField
							rows={ 3 }
							label={ __( 'Headers', 'jetpack-flow-pkg' ) }
							description={ __(
								'One “name: value” per line, for example “Authorization: Bearer” followed by a connection value.',
								'jetpack-flow-pkg'
							) }
							value={ service.headers }
							onChange={ headers => set( { headers } ) }
						/>
						<TokenField
							label={ __( 'Basic authentication: username', 'jetpack-flow-pkg' ) }
							value={ service.username }
							onChange={ username => set( { username } ) }
						/>
						<TokenField
							label={ __( 'Basic authentication: password', 'jetpack-flow-pkg' ) }
							description={ __(
								'Use a secret connection value here, not the password itself.',
								'jetpack-flow-pkg'
							) }
							value={ service.password }
							onChange={ password => set( { password } ) }
						/>
						<TextField
							label={ __( 'Where errors are in a response', 'jetpack-flow-pkg' ) }
							description={ __(
								'Only for a service that answers failed requests as if they had worked. A path such as error.message.',
								'jetpack-flow-pkg'
							) }
							value={ service.error_path }
							onChange={ error_path => set( { error_path } ) }
						/>
					</Stack>
				</TokenFields>
			</Fieldset.Root>

			<Fieldset.Root>
				<Fieldset.Legend>{ __( 'Connection check', 'jetpack-flow-pkg' ) }</Fieldset.Legend>
				<Stack direction="column" gap="md">
					<CheckboxControl
						label={ __( 'Check the keys with a request when connecting', 'jetpack-flow-pkg' ) }
						description={ __( 'Choose a request that changes nothing.', 'jetpack-flow-pkg' ) }
						checked={ service.tested }
						onCheckedChange={ tested => set( { tested } ) }
					/>
					{ service.tested && (
						<>
							<RequestFields
								tokens={ values }
								request={ service.test.request }
								onChange={ request => set( { test: { ...service.test, request } } ) }
							/>
							<TextField
								label={ __( 'Where the account name is in the response', 'jetpack-flow-pkg' ) }
								description={ __( 'A path such as data.items.0.name.', 'jetpack-flow-pkg' ) }
								value={ service.test.name }
								onChange={ name => set( { test: { ...service.test, name } } ) }
							/>
						</>
					) }
				</Stack>
			</Fieldset.Root>

			<Items
				title={ __( 'Actions', 'jetpack-flow-pkg' ) }
				description={ __( 'What flows can do in the service.', 'jetpack-flow-pkg' ) }
				items={ service.actions }
				create={ newAction }
				addLabel={ __( 'Add action', 'jetpack-flow-pkg' ) }
				removeLabel={ __( 'Remove action', 'jetpack-flow-pkg' ) }
				onChange={ actions => set( { actions } ) }
			>
				{ ( action, change ) => (
					<>
						<NameAndId
							item={ action }
							idKey="id"
							idLabel={ __( 'ID', 'jetpack-flow-pkg' ) }
							onChange={ change }
						/>
						<TextField
							label={ __( 'Description', 'jetpack-flow-pkg' ) }
							value={ action.description }
							onChange={ description => change( { description } ) }
						/>
						<Items
							title={ __( 'Fields', 'jetpack-flow-pkg' ) }
							description={ __( 'What to fill in when adding it to a flow.', 'jetpack-flow-pkg' ) }
							items={ action.fields }
							create={ newActionField }
							addLabel={ __( 'Add field', 'jetpack-flow-pkg' ) }
							removeLabel={ __( 'Remove field', 'jetpack-flow-pkg' ) }
							onChange={ fields => change( { fields } ) }
						>
							{ ( field, changeField ) => <ActionField field={ field } onChange={ changeField } /> }
						</Items>
						<RequestFields
							tokens={ [
								...new Set( [
									...values,
									...action.fields.map( field => field.name ).filter( Boolean ),
								] ),
							] }
							request={ action.request }
							onChange={ request => change( { request } ) }
						/>
						<Lines
							label={ __( 'Values for later steps', 'jetpack-flow-pkg' ) }
							description={ __(
								'One “name: path in the response” per line, for example “item_id: data.items.0.id”.',
								'jetpack-flow-pkg'
							) }
							value={ action.outputs }
							onChange={ outputs => change( { outputs } ) }
						/>
					</>
				) }
			</Items>

			<Items
				title={ __( 'Incoming events', 'jetpack-flow-pkg' ) }
				description={ __(
					'What the service can tell this site, each a trigger. Its address appears once the service is added.',
					'jetpack-flow-pkg'
				) }
				items={ service.webhooks }
				create={ newEvent }
				addLabel={ __( 'Add event', 'jetpack-flow-pkg' ) }
				removeLabel={ __( 'Remove event', 'jetpack-flow-pkg' ) }
				onChange={ webhooks => set( { webhooks } ) }
			>
				{ ( event, change ) => (
					<>
						<NameAndId
							item={ event }
							idKey="id"
							idLabel={ __( 'ID', 'jetpack-flow-pkg' ) }
							onChange={ change }
						/>
						<TextField
							label={ __( 'Description', 'jetpack-flow-pkg' ) }
							value={ event.description }
							onChange={ description => change( { description } ) }
						/>
						<Choice
							label={ __( 'Starts when', 'jetpack-flow-pkg' ) }
							value={ event.when }
							options={ {
								always: __( 'Anything arrives', 'jetpack-flow-pkg' ),
								path: __( 'A value in the event matches', 'jetpack-flow-pkg' ),
								header: __( 'A header matches', 'jetpack-flow-pkg' ),
							} }
							onChange={ when => change( { when } ) }
						/>
						{ event.when !== 'always' && (
							<>
								<TextField
									label={
										event.when === 'path'
											? __( 'Path of the value', 'jetpack-flow-pkg' )
											: __( 'Name of the header', 'jetpack-flow-pkg' )
									}
									required
									value={ event.key }
									onChange={ key => change( { key } ) }
								/>
								<Lines
									label={ __( 'Accepted values', 'jetpack-flow-pkg' ) }
									description={ __( 'One per line.', 'jetpack-flow-pkg' ) }
									required
									value={ event.equals }
									onChange={ equals => change( { equals } ) }
								/>
							</>
						) }
						<Lines
							label={ __( 'Values for the steps', 'jetpack-flow-pkg' ) }
							description={ __(
								'One “name: path in the event” per line, for example “email: person.email”.',
								'jetpack-flow-pkg'
							) }
							value={ event.tokens }
							onChange={ tokens => change( { tokens } ) }
						/>
					</>
				) }
			</Items>

			{ service.webhooks.length > 0 && (
				<Fieldset.Root>
					<Fieldset.Legend>{ __( 'Checks on events', 'jetpack-flow-pkg' ) }</Fieldset.Legend>
					<Stack direction="column" gap="md">
						<TextField
							label={ __( 'Value to send back when the address is checked', 'jetpack-flow-pkg' ) }
							description={ __(
								'Only for a service that checks the address first. A path such as challenge.',
								'jetpack-flow-pkg'
							) }
							value={ service.challenge }
							onChange={ challenge => set( { challenge } ) }
						/>
						<CheckboxControl
							label={ __( 'Accept only signed events', 'jetpack-flow-pkg' ) }
							checked={ service.signed }
							onCheckedChange={ signed => set( { signed } ) }
						/>
						{ service.signed && (
							<>
								<TextField
									label={ __( 'Header with the signature', 'jetpack-flow-pkg' ) }
									required
									value={ service.verify.header }
									onChange={ header => setVerify( { header } ) }
								/>
								<Choice
									label={ __( 'Signing secret', 'jetpack-flow-pkg' ) }
									description={ __( 'One of the secret connection values.', 'jetpack-flow-pkg' ) }
									value={ service.verify.secret }
									options={ Object.fromEntries(
										secrets.map( ( { name, label } ) => [ toSlug( name ), label || name ] )
									) }
									onChange={ secret => setVerify( { secret } ) }
								/>
								<Choice
									label={ __( 'Algorithm', 'jetpack-flow-pkg' ) }
									value={ service.verify.algo }
									options={ { sha256: 'SHA-256', sha1: 'SHA-1', sha512: 'SHA-512' } }
									onChange={ algo => setVerify( { algo } ) }
								/>
								<Choice
									label={ __( 'Encoding', 'jetpack-flow-pkg' ) }
									value={ service.verify.encoding }
									options={ { hex: 'Hex', base64: 'Base64' } }
									onChange={ encoding => setVerify( { encoding } ) }
								/>
								<TextField
									label={ __( 'Text before the signature', 'jetpack-flow-pkg' ) }
									description={ __( 'For example “sha256=”.', 'jetpack-flow-pkg' ) }
									value={ service.verify.prefix }
									onChange={ prefix => setVerify( { prefix } ) }
								/>
							</>
						) }
					</Stack>
				</Fieldset.Root>
			) }
		</Stack>
	);
}
