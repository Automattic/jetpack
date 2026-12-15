/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';
import getApiPath from './get-api-path';

export default function useSubmitQuestion( blogType, blogId ) {
	const [ question, setQuestion ] = useState( '' );

	const [ answer, setAnswer ] = useState( null );
	const [ cacheKey, setCacheKey ] = useState( '' );
	const [ askError, setAskError ] = useState( false );
	const [ references, setReferences ] = useState( [] );
	const [ isLoading, setIsLoading ] = useState( false );

	const submitQuestion = async () => {
		const path = getApiPath( blogType, blogId, 'search', { query: question } );
		if ( ! path ) {
			setAskError( true );
			return;
		}

		setIsLoading( true );
		setAnswer( null );

		apiFetch( {
			path,
			method: 'GET',
		} )
			.then( res => {
				setCacheKey( res.cache_key );
				setAnswer( res.response );
				setReferences( res.urls );
			} )
			.catch( err => {
				setCacheKey( '' );
				setReferences( [] );
				setAskError( err );
			} )
			.finally( () => {
				setIsLoading( false );
			} );
	};

	return {
		question,
		setQuestion,
		answer,
		isLoading,
		submitQuestion,
		references,
		cacheKey,
		askError,
		setAskError,
	};
}
