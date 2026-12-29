import { speak } from '@wordpress/a11y';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { check, copy, error } from '@wordpress/icons';
import { Button } from '@wordpress/ui';

const FEEDBACK_MS = 2000;

const ICONS = { idle: copy, copied: check, failed: error };

/**
 * Button that copies a text and shows for a moment whether that worked.
 *
 * @param root0      - Props.
 * @param root0.text - What to copy.
 * @return The button.
 */
export function CopyButton( { text }: { text: string } ) {
	// A new object per attempt, so that copying again restarts the timer.
	const [ feedback, setFeedback ] = useState< { result: keyof typeof ICONS } >( {
		result: 'idle',
	} );

	useEffect( () => {
		if ( feedback.result === 'idle' ) {
			return;
		}
		const timer = setTimeout( () => setFeedback( { result: 'idle' } ), FEEDBACK_MS );
		return () => clearTimeout( timer );
	}, [ feedback ] );

	// WordPress 7.2 and older ignore the last callback, so a failure shows nothing there.
	const ref = useCopyToClipboard< HTMLButtonElement >(
		text,
		() => {
			setFeedback( { result: 'copied' } );
			speak( __( 'Copied to clipboard', 'jetpack-flow-pkg' ) );
		},
		() => {
			setFeedback( { result: 'failed' } );
			speak( __( 'Couldn’t copy to clipboard.', 'jetpack-flow-pkg' ) );
		}
	);

	return (
		<Button ref={ ref } variant="minimal" tone="neutral" size="compact">
			<Button.Icon icon={ ICONS[ feedback.result ] } />
			{ __( 'Copy', 'jetpack-flow-pkg' ) }
		</Button>
	);
}
