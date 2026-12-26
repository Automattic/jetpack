/**
 * External dependencies
 */
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import { PlaceholderWrapper } from '../../edit';
/**
 * Types
 */
import type { ReactElement } from 'react';
import './style.scss';

type PreviewErrorProps = {
	/**
	 * The video's GUID, added to the copied error so support can find it.
	 */
	guid?: string;
	/**
	 * Whether the video belongs to another site and has sharing turned off.
	 */
	isSharingOff?: boolean;
	/**
	 * Starts a new round of preview requests.
	 */
	onRetry: () => void;
	/**
	 * Clears the video from the block so another one can be picked.
	 */
	onChooseAnother: () => void;
};

const COPIED_CONFIRMATION_TIMEOUT = 4000;

/**
 * Shown in the VideoPress block when the embed preview never arrives.
 *
 * @param {PreviewErrorProps} props - Component props.
 * @return {ReactElement} The error placeholder.
 */
export default function PreviewError( {
	guid,
	isSharingOff = false,
	onRetry,
	onChooseAnother,
}: PreviewErrorProps ): ReactElement {
	const title = isSharingOff
		? __(
				'Sharing is turned off for this video',
				'jetpack-videopress-pkg',
				// @ts-expect-error Dummy arg to avoid bad minification; ignored at runtime.
				/* dummy arg to avoid bad minification */ 0
			)
		: __( 'We couldn’t load a preview of this video', 'jetpack-videopress-pkg' );
	const description = isSharingOff
		? __(
				'It belongs to another site, so it can’t be embedded here. On that site, turn on “Show video sharing menu” for the video, then reload this page.',
				'jetpack-videopress-pkg',
				// @ts-expect-error Dummy arg to avoid bad minification; ignored at runtime.
				/* dummy arg to avoid bad minification */ 0
			)
		: __(
				'VideoPress didn’t send a preview back after several tries. This usually means the video is still processing or is no longer available. Try again in a minute, or choose another video.',
				'jetpack-videopress-pkg'
			);

	const [ hasCopied, setHasCopied ] = useState( false );
	const videoUrl = guid ? `https://videopress.com/v/${ guid }` : '';
	const copyText = [ title, description, videoUrl ].filter( Boolean ).join( '\n\n' );
	const copyRef = useCopyToClipboard< HTMLButtonElement >( copyText, () => setHasCopied( true ) );

	useEffect( () => {
		if ( ! hasCopied ) {
			return;
		}

		const timeoutId = setTimeout( () => setHasCopied( false ), COPIED_CONFIRMATION_TIMEOUT );
		return () => clearTimeout( timeoutId );
	}, [ hasCopied ] );

	return (
		<PlaceholderWrapper disableInstructions className="videopress-preview-error">
			{ /* An alert is announced as soon as it appears, so screen reader users hear it too. */ }
			<Notice.Root intent="error" role="alert" className="videopress-preview-error__notice">
				<Notice.Title>{ title }</Notice.Title>
				<Notice.Description>{ description }</Notice.Description>
				<Notice.Actions>
					{ ! isSharingOff && (
						<Notice.ActionButton variant="solid" onClick={ onRetry }>
							{ __( 'Try again', 'jetpack-videopress-pkg' ) }
						</Notice.ActionButton>
					) }
					<Notice.ActionButton variant="outline" onClick={ onChooseAnother }>
						{ __( 'Choose another video', 'jetpack-videopress-pkg' ) }
					</Notice.ActionButton>
					<Notice.ActionButton variant="minimal" ref={ copyRef }>
						{ hasCopied
							? _x(
									'Copied!',
									'Button label after the error message was copied',
									'jetpack-videopress-pkg'
								)
							: __( 'Copy error', 'jetpack-videopress-pkg' ) }
					</Notice.ActionButton>
				</Notice.Actions>
			</Notice.Root>
		</PlaceholderWrapper>
	);
}
