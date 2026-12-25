export type InterruptedUpload = {
	/** The localStorage key tus keeps the upload under. */
	key: string;
	filename: string;
	size: number;
	/** When the upload started, in epoch ms. */
	startedAt: number;
};

// WordPress.com deletes a partial upload after this long. Past it, picking the file starts over.
const RESUMABLE_FOR_MS = 12 * 60 * 60 * 1000;

/**
 * The start of the key tus stores a file's upload under, before the endpoint.
 * Mirrors the default fingerprint of `tus-js-client`.
 *
 * @param file - The video file.
 * @return The key prefix.
 */
const getKeyPrefix = ( file: File ): string =>
	`tus::${ [ 'tus-br', file.name, file.type, file.size, file.lastModified ].join( '-' ) }-`;

/**
 * Whether a file is the one an interrupted upload was sending.
 *
 * @param upload - The interrupted upload.
 * @param file   - The file to compare.
 * @return True when tus would resume the upload with this file.
 */
export function isSameFile( upload: InterruptedUpload, file: File ): boolean {
	return upload.key.startsWith( getKeyPrefix( file ) );
}

/**
 * List this site's uploads that can still be resumed from this browser.
 *
 * @param siteId      - The site's WordPress.com blog ID.
 * @param activeFiles - Files in the upload queue, which have their own rows.
 * @return The uploads, newest first.
 */
export function getInterruptedUploads(
	siteId: number,
	activeFiles: File[] = []
): InterruptedUpload[] {
	const uploads: InterruptedUpload[] = [];
	try {
		for ( const key of Object.keys( window.localStorage ) ) {
			if ( ! key.startsWith( 'tus::tus-br-' ) ) {
				continue;
			}
			try {
				const { size, metadata, creationTime, uploadUrl } = JSON.parse(
					window.localStorage.getItem( key )
				);
				const startedAt = Date.parse( creationTime );
				if (
					metadata?.filename &&
					uploadUrl?.includes( `/video-uploads/${ siteId }/` ) &&
					Date.now() - startedAt < RESUMABLE_FOR_MS
				) {
					uploads.push( { key, filename: metadata.filename, size, startedAt } );
				}
			} catch {
				// Not an entry we can read; tus skips it too.
			}
		}
	} catch {
		// Storage is blocked, so nothing could have been saved.
	}
	return uploads
		.filter( upload => ! activeFiles.some( file => isSameFile( upload, file ) ) )
		.sort( ( a, b ) => b.startedAt - a.startedAt );
}

/**
 * Forget an interrupted upload. Its file starts from zero the next time.
 *
 * @param key - The upload's storage key.
 */
export function forgetInterruptedUpload( key: string ): void {
	try {
		window.localStorage.removeItem( key );
	} catch {
		// Storage is blocked.
	}
}

/**
 * Forget every interrupted upload of a file.
 *
 * @param file - The video file.
 */
export function forgetUploadsOfFile( file: File ): void {
	try {
		Object.keys( window.localStorage )
			.filter( key => key.startsWith( getKeyPrefix( file ) ) )
			.forEach( forgetInterruptedUpload );
	} catch {
		// Storage is blocked.
	}
}
