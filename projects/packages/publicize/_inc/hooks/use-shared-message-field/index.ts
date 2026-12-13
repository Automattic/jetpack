import { useSelect } from '@wordpress/data';
import { useCallback, useState } from '@wordpress/element';
import { store as socialStore } from '../../social-store';
import { hasSocialPaidFeatures } from '../../utils';
import useSocialMediaMessage from '../use-social-media-message';

/**
 * Message field state for "Same for all" sharing.
 *
 * With nothing saved, the site template is shown when every enabled account uses it, and the
 * field is empty otherwise. Only an edit is saved: text matching what was shown saves nothing.
 *
 * @return Field value, change and reset handlers, and whether the post has a saved message.
 */
export function useSharedMessageField() {
	const { message: savedMessage, updateMessage } = useSocialMediaMessage();
	const hasPaidFeatures = hasSocialPaidFeatures();

	const prefill = useSelect(
		select => {
			if ( ! hasPaidFeatures ) {
				return '';
			}
			const store = select( socialStore );
			const anyOwnTemplate = store
				.getEnabledConnections()
				.some( connection => connection.template?.trim() );
			return anyOwnTemplate ? '' : ( store.getSocialSettings().messageTemplate ?? '' );
		},
		[ hasPaidFeatures ]
	);

	// Keeps a field the author just emptied from snapping back to the pre-fill.
	const [ isCleared, setIsCleared ] = useState( false );

	const onChange = useCallback(
		( text: string ) => {
			setIsCleared( text === '' );
			updateMessage( text === prefill ? '' : text );
		},
		[ prefill, updateMessage ]
	);

	const reset = useCallback( () => {
		setIsCleared( false );
		updateMessage( '' );
	}, [ updateMessage ] );

	return {
		message: savedMessage || ( isCleared ? '' : prefill ),
		onChange,
		reset,
		hasSavedMessage: hasPaidFeatures && savedMessage !== '',
	};
}
