import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { fetchRecipients } from './api';
import type { Recipients } from './prompt';
import type { Catalog, Option } from './types';

type Listener = ( connection: string, found: Option[] ) => void;
const listeners = new Set< Listener >();

/** Asks a service who a connection can send to, and tells everyone who shows names. */
export const loadRecipients = async ( connection: string ) => {
	const found = await fetchRecipients( connection );
	listeners.forEach( listener => listener( connection, found ) );
	return found;
};

/**
 * Who the given actions can send to, loaded once per connection.
 *
 * @param catalog - Catalog, once loaded.
 * @param actions - IDs of the actions in the prompt and the flow.
 * @return Recipients by action, for those that have loaded.
 */
export function useRecipients( catalog: Catalog | null, actions: string[] ): Recipients {
	const [ loaded, setLoaded ] = useState< Record< string, Option[] > >( {} );
	const requested = useRef( new Set< string >() );

	useEffect( () => {
		const listener: Listener = ( id, found ) => setLoaded( all => ( { ...all, [ id ]: found } ) );
		listeners.add( listener );
		return () => {
			listeners.delete( listener );
		};
	}, [] );

	const messaging = useMemo(
		() =>
			( catalog?.actions ?? [] )
				.filter( action => action.fields.some( field => field.suggest === 'recipients' ) )
				.map( action => ( {
					action,
					connections: action.fields.find( field => field.name === 'connection_id' )?.options ?? [],
				} ) ),
		[ catalog ]
	);

	const needed = messaging
		.filter( ( { action } ) => actions.includes( action.id ) )
		.flatMap( ( { connections } ) => connections.map( connection => connection.value ) )
		.join();

	useEffect( () => {
		for ( const id of needed.split( ',' ) ) {
			if ( id && ! requested.current.has( id ) ) {
				requested.current.add( id );
				// Typing a name works without suggestions.
				loadRecipients( id ).catch( () => {} );
			}
		}
	}, [ needed ] );

	return useMemo(
		() =>
			Object.fromEntries(
				messaging.map( ( { action, connections } ) => [
					action.id,
					connections.flatMap( connection =>
						( loaded[ connection.value ] ?? [] ).map( ( { value, label } ) => ( {
							kind: 'recipient' as const,
							id: value,
							label: label || value,
							action: action.id,
							connection: connection.value,
							product: action.product,
							// "general" finds "#general".
							keywords: label.replace( /[#@,]/g, ' ' ),
							hint: connections.length > 1 ? connection.label : undefined,
						} ) )
					),
				] )
			),
		[ messaging, loaded ]
	);
}
