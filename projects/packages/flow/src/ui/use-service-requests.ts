import { speak } from '@wordpress/a11y';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { addService } from './api';

/** A described service that the site's AI is adding, or could not add. */
export type ServiceRequest = { id: number; description: string; error: string };

/** Adds described services in the background, several at a time if need be. */
export function useServiceRequests( onAdded: () => Promise< void > ) {
	const [ requests, setRequests ] = useState< ServiceRequest[] >( [] );
	const lastId = useRef( 0 );

	const update = ( request: ServiceRequest ) =>
		setRequests( current => current.map( r => ( r.id === request.id ? request : r ) ) );
	const remove = ( id: number ) => setRequests( current => current.filter( r => r.id !== id ) );

	const send = async ( id: number, description: string ) => {
		speak( __( 'Adding the service.', 'jetpack-flow-pkg' ) );
		try {
			await addService( { description } );
		} catch ( e ) {
			update( {
				id,
				description,
				error:
					( e as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' ),
			} );
			return;
		}
		// Past this point the service exists, so a failure must not offer to add it again.
		await onAdded();
		remove( id );
		speak( __( 'Service added.', 'jetpack-flow-pkg' ) );
	};

	const add = ( description: string ) => {
		const id = ++lastId.current;
		setRequests( current => [ ...current, { id, description, error: '' } ] );
		send( id, description );
	};
	const retry = ( id: number, description: string ) => {
		update( { id, description, error: '' } );
		send( id, description );
	};

	return { requests, add, retry, remove };
}
