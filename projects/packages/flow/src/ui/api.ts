import apiFetch from '@wordpress/api-fetch';
import { pickedIds, pickedRecipients, promptText } from './prompt';
import type { Focus } from './focus';
import type { Prompt } from './prompt';
import type {
	Catalog,
	Connection,
	Flow,
	Integration,
	IntegrationStatus,
	Option,
	Preview,
	Run,
	Settings,
	SetupItem,
} from './types';

const BASE = '/jetpack-flow/v1';

export const fetchCatalog = () => apiFetch< Catalog >( { path: `${ BASE }/catalog` } );

export const fetchSettings = () => apiFetch< Settings >( { path: `${ BASE }/settings` } );

export const saveSettings = ( settings: Settings ) =>
	apiFetch< Settings >( { path: `${ BASE }/settings`, method: 'PUT', data: settings } );

export const fetchFlows = () => apiFetch< Flow[] >( { path: `${ BASE }/flows` } );

export const fetchFlow = ( id: number ) => apiFetch< Flow >( { path: `${ BASE }/flows/${ id }` } );

export const saveFlow = ( flow: Flow ) =>
	apiFetch< Flow >( {
		path: flow.id ? `${ BASE }/flows/${ flow.id }` : `${ BASE }/flows`,
		method: flow.id ? 'PUT' : 'POST',
		data: flow,
	} );

/** Keep unfinished changes; a flow that is on goes on as it was last saved. */
export const saveDraft = ( flow: Flow ) =>
	apiFetch< Flow >( {
		path: flow.id ? `${ BASE }/flows/${ flow.id }/draft` : `${ BASE }/flows/draft`,
		method: 'POST',
		data: flow,
	} );

export const discardDraft = ( id: number ) =>
	apiFetch( { path: `${ BASE }/flows/${ id }/draft`, method: 'DELETE' } );

export const deleteFlow = ( id: number ) =>
	apiFetch( { path: `${ BASE }/flows/${ id }`, method: 'DELETE' } );

export const setFlowEnabled = ( id: number, enabled: boolean ) =>
	apiFetch< Flow >( {
		path: `${ BASE }/flows/${ id }/enabled`,
		method: 'POST',
		data: { enabled },
	} );

/** Build a flow as described, or change the given one, in one place or as a whole. */
export const planFlow = (
	prompt: Prompt,
	flow: Flow,
	focus: Focus | null,
	/** What the chat just asked, which the prompt may answer. */
	question: { step: string; field: string } | null,
	signal?: AbortSignal
) =>
	apiFetch< { flows: Flow[]; source: 'ai' | 'keywords'; intent: '' | 'save' | 'help' } >( {
		path: `${ BASE }/plan`,
		method: 'POST',
		data: {
			prompt: promptText( prompt ),
			triggers: pickedIds( prompt, 'trigger' ),
			actions: pickedIds( prompt, 'action' ),
			recipients: pickedRecipients( prompt ).map( ( { id, label, action, connection } ) => ( {
				value: id,
				label,
				action,
				connection,
			} ) ),
			...( flow.triggers.length || flow.steps.length ? { flow } : {} ),
			...( focus ? { focus } : {} ),
			...( question ? { question } : {} ),
		},
		signal,
	} );

/** What a flow, saved or not, still needs before it can run. */
export const fetchSetup = ( flow: Flow ) =>
	apiFetch< SetupItem[] >( { path: `${ BASE }/setup`, method: 'POST', data: { flow } } );

/** What a flow, saved or not, would do. Nothing is sent. */
export const fetchPreview = ( flow: Flow ) =>
	apiFetch< Preview >( { path: `${ BASE }/preview`, method: 'POST', data: { flow } } );

/** Runs that match, without the data they carried. */
export const fetchRuns = ( query: Record< string, string > ) =>
	apiFetch< { runs: Run[]; total: number } >( {
		path: `${ BASE }/runs?${ new URLSearchParams( query ) }`,
	} );

/** Ask the server for a short name for a flow. */
export const suggestName = ( flow: Flow ) =>
	apiFetch< { name: string } >( { path: `${ BASE }/name`, method: 'POST', data: { flow } } );

export const fetchIntegrations = () =>
	apiFetch< Integration[] >( { path: `${ BASE }/integrations` } );

export const fetchIntegrationStatus = ( id: string ) =>
	apiFetch< IntegrationStatus >( { path: `${ BASE }/integrations/${ id }/status` } );

export const disconnectIntegration = ( id: string ) =>
	apiFetch( { path: `${ BASE }/integrations/${ id }/status`, method: 'DELETE' } );

export const fetchConnections = () => apiFetch< Connection[] >( { path: `${ BASE }/connections` } );

export const saveConnection = (
	integration: string,
	fields: Record< string, string >,
	id?: number
) =>
	apiFetch< Connection >( {
		path: id ? `${ BASE }/connections/${ id }` : `${ BASE }/connections`,
		method: id ? 'PUT' : 'POST',
		data: { integration, fields },
	} );

export const deleteConnection = ( id: number ) =>
	apiFetch( { path: `${ BASE }/connections/${ id }`, method: 'DELETE' } );

/** Check a connection with its service, and list who it can send to where the service tells. */
export const testConnection = ( id: number ) =>
	apiFetch< { recipients: Option[]; checked: boolean } >( {
		path: `${ BASE }/connections/${ id }/test`,
		method: 'POST',
	} );

/** People and places a connection can send to. */
export const fetchRecipients = ( id: string ) =>
	apiFetch< Option[] >( { path: `${ BASE }/connections/${ id }/recipients` } );

/** Post types a step can look at. */
export const fetchPostTypes = () => apiFetch< Option[] >( { path: `${ BASE }/content-types` } );

/** Names of the meta fields that posts of a type use. */
export const fetchMetaFields = ( postType: string ) =>
	apiFetch< string[] >( {
		path: `${ BASE }/content-types?post_type=${ encodeURIComponent( postType ) }`,
	} );

/** Names of the categories or tags that posts of a type can have. */
export const fetchTerms = ( postType: string, terms: 'category' | 'tag' ) =>
	apiFetch< Option[] >( {
		path: `${ BASE }/content-types?post_type=${ encodeURIComponent( postType ) }&terms=${ terms }`,
	} );

/** Work out where a plugin keeps what is described. */
export const findSource = ( description: string ) =>
	apiFetch< { config: Record< string, string >; count: number } >( {
		path: `${ BASE }/content-types/find`,
		method: 'POST',
		data: { description },
	} );

/** Add a service from its definition, or let the site's AI write one from a description. */
export const addService = ( service: { description: string } | { definition: object } ) =>
	apiFetch< { id: string } >( {
		path: `${ BASE }/services`,
		method: 'POST',
		data: service,
	} );

export const deleteService = ( id: string ) =>
	apiFetch( { path: `${ BASE }/services/${ id }`, method: 'DELETE' } );

export const activateModule = ( module: string ) =>
	apiFetch( {
		path: `/jetpack/v4/module/${ module }/active`,
		method: 'POST',
		data: { active: true },
	} );

/** Install a missing plugin from WordPress.org, or activate an installed one. */
export async function installAndActivate( file: string, status: string ) {
	if ( status === 'missing' ) {
		return apiFetch( {
			path: '/wp/v2/plugins',
			method: 'POST',
			data: { slug: file.split( '/' )[ 0 ], status: 'active' },
		} );
	}
	return apiFetch( {
		path: `/wp/v2/plugins/${ file.replace( /\.php$/, '' ) }`,
		method: 'POST',
		data: { status: 'active' },
	} );
}
