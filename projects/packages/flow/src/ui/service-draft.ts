import { __, sprintf } from '@wordpress/i18n';
import { toSlug } from './slug';

/** A service as typed: maps are lines of "name: value", and a JSON body is text. */
export type RequestDraft = {
	method: string;
	url: string;
	headers: string;
	query: string;
	format: string;
	body: string;
};

export type ConnectionFieldDraft = {
	name: string;
	label: string;
	help: string;
	help_url: string;
	required: boolean;
	secret: boolean;
};

export type ActionFieldDraft = {
	name: string;
	label: string;
	type: string;
	options: string;
	default: string;
	required: boolean;
	target: boolean;
};

export type ActionDraft = {
	id: string;
	label: string;
	description: string;
	fields: ActionFieldDraft[];
	request: RequestDraft;
	outputs: string;
};

export type EventDraft = {
	id: string;
	label: string;
	description: string;
	when: string;
	key: string;
	equals: string;
	tokens: string;
};

export type ServiceDraft = {
	id: string;
	label: string;
	description: string;
	docs_url: string;
	fields: ConnectionFieldDraft[];
	headers: string;
	username: string;
	password: string;
	error_path: string;
	actions: ActionDraft[];
	tested: boolean;
	test: { request: RequestDraft; name: string };
	webhooks: EventDraft[];
	challenge: string;
	signed: boolean;
	verify: { header: string; secret: string; algo: string; encoding: string; prefix: string };
};

const newRequest = ( method: string ): RequestDraft => ( {
	method,
	url: '',
	headers: '',
	query: '',
	format: 'json',
	body: '',
} );

export const newConnectionField = (): ConnectionFieldDraft => ( {
	name: '',
	label: '',
	help: '',
	help_url: '',
	required: true,
	secret: true,
} );

export const newActionField = (): ActionFieldDraft => ( {
	name: '',
	label: '',
	type: 'text',
	options: '',
	default: '',
	required: false,
	target: false,
} );

export const newAction = (): ActionDraft => ( {
	id: '',
	label: '',
	description: '',
	fields: [],
	request: newRequest( 'POST' ),
	outputs: '',
} );

export const newEvent = (): EventDraft => ( {
	id: '',
	label: '',
	description: '',
	when: 'always',
	key: '',
	equals: '',
	tokens: '',
} );

export const newService = (): ServiceDraft => ( {
	id: '',
	label: '',
	description: '',
	docs_url: '',
	fields: [],
	headers: '',
	username: '',
	password: '',
	error_path: '',
	actions: [],
	tested: false,
	test: { request: newRequest( 'GET' ), name: '' },
	webhooks: [],
	challenge: '',
	signed: false,
	verify: { header: '', secret: '', algo: 'sha256', encoding: 'hex', prefix: '' },
} );

const toLines = ( text: string ) =>
	text
		.split( '\n' )
		.map( line => line.trim() )
		.filter( Boolean );

const toMap = ( text: string ) =>
	Object.fromEntries(
		toLines( text ).map( line => {
			const colon = line.indexOf( ':' );
			if ( colon < 1 ) {
				throw new Error(
					sprintf(
						/* translators: %s: a line the person typed. */
						__( 'Write “name: value” on each line. This one is different: %s', 'jetpack-flow-pkg' ),
						line
					)
				);
			}
			return [ line.slice( 0, colon ).trim(), line.slice( colon + 1 ).trim() ];
		} )
	);

const toBody = ( { method, format, body }: RequestDraft ) => {
	if ( method === 'GET' || ! body.trim() ) {
		return format === 'json' ? null : '';
	}
	if ( format === 'xml' || format === 'text' ) {
		return body;
	}
	try {
		return JSON.parse( body );
	} catch {
		throw new Error(
			sprintf(
				/* translators: %s: the beginning of what the person typed. */
				__( 'This body is not valid JSON: %s', 'jetpack-flow-pkg' ),
				body.trim().slice( 0, 60 )
			)
		);
	}
};

const toRequest = ( request: RequestDraft ) => {
	const body = toBody( request );
	return {
		method: request.method,
		url: request.url.trim(),
		headers: toMap( request.headers ),
		query: toMap( request.query ),
		format: request.format,
		// A form is always an object, even an empty one.
		body: request.format === 'form' && body === '' ? {} : body,
	};
};

const toWhen = ( { when, key, equals }: EventDraft ) =>
	when === 'always' ? {} : { when: { [ when ]: key.trim(), equals: toLines( equals ) } };

/** The definition the site stores. Throws an error to show when something typed cannot be read. */
export function toDefinition( draft: ServiceDraft ) {
	if ( ! draft.actions.length && ! draft.webhooks.length ) {
		throw new Error( __( 'Add at least one action or event.', 'jetpack-flow-pkg' ) );
	}
	const { label, description, docs_url, error_path, challenge, username, password } = draft;
	return {
		id: toSlug( draft.id ),
		label,
		description,
		docs_url,
		error_path: error_path.trim(),
		challenge: challenge.trim(),
		headers: toMap( draft.headers ),
		fields: draft.fields.map( field => ( { ...field, name: toSlug( field.name ) } ) ),
		...( username || password ? { basic_auth: { username, password } } : {} ),
		...( draft.tested
			? { test: { request: toRequest( draft.test.request ), name: draft.test.name.trim() } }
			: {} ),
		actions: draft.actions.map( action => ( {
			...action,
			id: toSlug( action.id ),
			request: toRequest( action.request ),
			outputs: toMap( action.outputs ),
			fields: action.fields.map( ( { options, ...field } ) => ( {
				...field,
				name: toSlug( field.name ),
				...( field.type === 'select'
					? {
							options: toLines( options ).map( line => {
								const [ value, ...rest ] = line.split( ':' );
								return { value: value.trim(), label: rest.join( ':' ).trim() || value.trim() };
							} ),
						}
					: {} ),
			} ) ),
		} ) ),
		webhooks: draft.webhooks.map( event => ( {
			id: toSlug( event.id ),
			label: event.label,
			description: event.description,
			tokens: toMap( event.tokens ),
			...toWhen( event ),
		} ) ),
		...( draft.signed && draft.webhooks.length
			? { verify: { ...draft.verify, header: draft.verify.header.trim() } }
			: {} ),
	};
}
