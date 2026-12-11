/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';
import getApiPath from './get-api-path';

export default function useSubmitFeedback( blogType, blogId ) {
	const [ isSubmittingFeedback, setIsSubmittingFeedback ] = useState( false );
	const [ feedbackError, setFeedbackError ] = useState( false );
	const submitFeedback = async ( feedbackData, cacheKey ) => {
		const path = getApiPath( blogType, blogId, 'rank', { cache_key: cacheKey } );
		if ( ! path ) {
			setFeedbackError( true );
			return;
		}

		setIsSubmittingFeedback( true );
		await apiFetch( {
			path,
			method: 'POST',
			data: {
				rank: feedbackData.rank,
				comment: feedbackData.comment,
			},
		} )
			.then( () => {
				setFeedbackError( false );
			} )
			.catch( err => {
				setFeedbackError( err );
			} )
			.finally( () => {
				setIsSubmittingFeedback( false );
			} );
	};

	return {
		isSubmittingFeedback,
		submitFeedback,
		feedbackError,
		setFeedbackError,
	};
}
