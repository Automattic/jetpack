import { useDispatch } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { FEATURES } from './features';
import type { EngagementUpdate } from './api';

/**
 * What a change did, or failed to do, in words.
 *
 * @param change - Module switch or Comments options.
 * @param failed - Whether the save failed.
 * @return Message.
 */
function messageFor( change: EngagementUpdate, failed: boolean ): string {
	const [ slug, on ] = Object.entries( change.modules ?? {} )[ 0 ] ?? [];
	const feature = FEATURES.find( item => item.slug === slug );
	if ( feature && failed ) {
		return on
			? sprintf(
					/* translators: %s: feature name, such as Likes. */
					__( '%s could not be turned on. Try again.', 'jetpack-publicize-pkg' ),
					feature.title()
				)
			: sprintf(
					/* translators: %s: feature name, such as Likes. */
					__( '%s could not be turned off. Try again.', 'jetpack-publicize-pkg' ),
					feature.title()
				);
	}
	if ( feature ) {
		return on
			? sprintf(
					/* translators: %s: feature name, such as Likes. */
					__( '%s turned on.', 'jetpack-publicize-pkg' ),
					feature.title()
				)
			: sprintf(
					/* translators: %s: feature name, such as Likes. */
					__( '%s turned off.', 'jetpack-publicize-pkg' ),
					feature.title()
				);
	}
	if ( failed ) {
		return __( 'Your Comments settings could not be saved.', 'jetpack-publicize-pkg' );
	}
	if ( change.comments && 'greeting' in change.comments ) {
		return change.comments.greeting
			? __( 'Comment form greeting saved.', 'jetpack-publicize-pkg' )
			: __( 'Comment form greeting removed.', 'jetpack-publicize-pkg' );
	}
	return __( 'Comment form colors changed.', 'jetpack-publicize-pkg' );
}

/**
 * A snackbar for every engagement save: what changed, or that it was put back.
 *
 * @return Callbacks for `useUpdateEngagement`.
 */
export function useSaveNotices() {
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );

	return useMemo( () => {
		// One snackbar per feature, so flipping it twice replaces the first instead of stacking.
		const idOf = ( change: EngagementUpdate ) =>
			`social-engagement-${ Object.keys( change.modules ?? change.comments ?? {} )[ 0 ] }`;
		return {
			onSaved: ( change: EngagementUpdate ) =>
				createSuccessNotice( messageFor( change, false ), {
					type: 'snackbar',
					id: idOf( change ),
				} ),
			onFailed: ( change: EngagementUpdate ) =>
				createErrorNotice( messageFor( change, true ), {
					type: 'snackbar',
					id: idOf( change ),
				} ),
		};
	}, [ createSuccessNotice, createErrorNotice ] );
}
