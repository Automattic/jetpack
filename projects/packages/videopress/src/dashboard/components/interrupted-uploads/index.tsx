import { useDispatch } from '@wordpress/data';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Notice } from '@wordpress/ui';
import { formatBytes } from '../../utils/format';
import {
	forgetInterruptedUpload,
	getInterruptedUploads,
	isSameFile,
	type InterruptedUpload,
} from '../../utils/interrupted-uploads';
import type { ChangeEvent, ReactElement } from 'react';

// Older ones show up as these are resumed or dismissed.
const MAX_SHOWN = 3;

type Props = {
	/** Files in the upload queue, which already have a row in the library. */
	activeFiles: File[];
	/** Starts the upload of the chosen file; the uploader picks up where it stopped. */
	onResume: ( file: File ) => void;
};

/**
 * One notice per upload that stopped partway in this browser. The browser can't
 * reopen the file by itself, so resuming asks for it again.
 *
 * @param props             - Component props.
 * @param props.activeFiles - Files in the upload queue.
 * @param props.onResume    - Starts the upload of the chosen file.
 * @return The notices, or null when there is nothing to resume.
 */
export default function InterruptedUploads( {
	activeFiles,
	onResume,
}: Props ): ReactElement | null {
	const inputRef = useRef< HTMLInputElement >( null );
	const [ resuming, setResuming ] = useState< InterruptedUpload | null >( null );
	// Dismissing changes localStorage only, so ask React to read it again.
	const [ , setDismissedCount ] = useState( 0 );
	const { createErrorNotice } = useDispatch( noticesStore );

	const siteId =
		typeof JPVIDEOPRESS_INITIAL_STATE !== 'undefined'
			? Number( JPVIDEOPRESS_INITIAL_STATE?.siteData?.id )
			: 0;
	const uploads = siteId ? getInterruptedUploads( siteId, activeFiles ).slice( 0, MAX_SHOWN ) : [];

	const onFileChosen = ( event: ChangeEvent< HTMLInputElement > ) => {
		const file = event.target.files?.[ 0 ];
		event.target.value = '';
		if ( ! file || ! resuming ) {
			return;
		}
		if ( ! isSameFile( resuming, file ) ) {
			createErrorNotice(
				sprintf(
					/* translators: %s: file name. */
					__(
						'That isn’t the file that was uploading. Choose the original “%s” to resume.',
						'jetpack-videopress-pkg'
					),
					resuming.filename
				),
				{ type: 'snackbar' }
			);
			return;
		}
		onResume( file );
	};

	return uploads.length > 0 ? (
		<div className="vp-library__notice vp-library__interrupted">
			<input
				ref={ inputRef }
				type="file"
				accept="video/*"
				aria-label={ __( 'Choose the video to resume', 'jetpack-videopress-pkg' ) }
				style={ { display: 'none' } }
				onChange={ onFileChosen }
			/>
			{ uploads.map( upload => (
				<Notice.Root key={ upload.key } intent="warning">
					<Notice.Title>
						{ sprintf(
							/* translators: %s: file name. */
							__( '“%s” didn’t finish uploading', 'jetpack-videopress-pkg' ),
							upload.filename
						) }
					</Notice.Title>
					<Notice.Description>
						{ sprintf(
							/* translators: %s: file size, e.g. "349 MB". */
							__(
								'Choose the same file (%s) from this device to continue where it stopped.',
								'jetpack-videopress-pkg'
							),
							formatBytes( upload.size )
						) }
					</Notice.Description>
					<Notice.Actions>
						<Notice.ActionButton
							onClick={ () => {
								setResuming( upload );
								inputRef.current?.click();
							} }
						>
							{ __( 'Choose file', 'jetpack-videopress-pkg' ) }
						</Notice.ActionButton>
					</Notice.Actions>
					<Notice.CloseIconButton
						label={ sprintf(
							/* translators: %s: file name. */
							__( 'Forget the upload of “%s”', 'jetpack-videopress-pkg' ),
							upload.filename
						) }
						onClick={ () => {
							forgetInterruptedUpload( upload.key );
							setDismissedCount( count => count + 1 );
						} }
					/>
				</Notice.Root>
			) ) }
		</div>
	) : null;
}
