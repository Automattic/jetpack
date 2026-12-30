/* globals plupload */
window.wp = window.wp || {};

( function ( wp ) {
	/**
	 * The stock settings of each uploader that is currently pointed at VideoPress.
	 * Kept per uploader, since a page can hold more than one.
	 */
	var originalOptions = new WeakMap();

	/**
	 * The uploader settings a VideoPress upload replaces.
	 */
	var replacedOptions = [ 'url', 'multipart_params', 'file_data_name', 'headers' ];

	var VideoPress = {
		/**
		 * Handle response from the WPCOM Rest API.
		 */
		handleRestApiResponse: function ( response ) {
			var media = response.media[ 0 ],
				mimeParts = media.mime_type.split( '/' ),
				data = {
					alt: '',
					author: media.author_ID || 0,
					authorName: '',
					caption: '',
					compat: { item: '', meta: '' },
					date: media.date || '',
					dateFormatted: media.date || '',
					description: media.description || '',
					editLink: '',
					filename: media.file || '',
					filesizeHumanReadable: '',
					filesizeInBytes: '',
					height: media.height,
					icon: media.icon || '',
					id: media.ID || '',
					link: media.URL || '',
					menuOrder: 0,
					meta: false,
					mime: media.mime_type || '',
					modified: 0,
					name: '',
					nonces: { update: '', delete: '', edit: '' },
					orientation: '',
					sizes: undefined,
					status: '',
					subtype: mimeParts[ 1 ] || '',
					title: media.title || '',
					type: mimeParts[ 0 ] || '',
					uploadedTo: 1,
					uploadedToLink: '',
					uploadedToTitle: '',
					url: media.URL || '',
					width: media.width,
					success: '',
					videopress: {
						guid: media.videopress_guid || null,
						processing_done: media.videopress_processing_done || false,
					},
				};

			response.data = data;

			return response;
		},

		/**
		 * Save the uploader's stock settings before pointing it at VideoPress.
		 *
		 * Does nothing when they are already saved: from the second video in a row
		 * on, the current settings are the previous video's.
		 *
		 * @param {plupload.Uploader} up Uploader instance.
		 */
		saveOriginalOptions: function ( up ) {
			if ( originalOptions.has( up ) ) {
				return;
			}

			var options = {};
			replacedOptions.forEach( function ( option ) {
				options[ option ] = up.getOption( option );
			} );
			originalOptions.set( up, options );
		},

		/**
		 * Make sure that all of the original variables have been reset, so the uploader
		 * doesn't try to go to VideoPress again next time.
		 *
		 * @param {plupload.Uploader} up Uploader instance.
		 */
		resetToOriginalOptions: function ( up ) {
			var options = originalOptions.get( up );

			if ( ! options ) {
				return;
			}

			replacedOptions.forEach( function ( option ) {
				up.setOption( option, options[ option ] );
			} );
			originalOptions.delete( up );
		},
	};

	if ( typeof wp.Uploader !== 'undefined' ) {
		var media = wp.media;

		/**
		 * A plupload code specifically for videopress failures.
		 *
		 * @type {string}
		 */
		plupload.VIDEOPRESS_TOKEN_FAILURE = 'VP_TOKEN_FAILURE';

		/**
		 * Adds a filter that checks all files to see if they are videopress files and if they are
		 * it will download extra metadata for them.
		 */
		plupload.addFileFilter( 'videopress_check_uploads', function ( maxSize, file, cb ) {
			var mimeParts = file.type.split( '/' );
			var self = this;

			if ( mimeParts[ 0 ] === 'video' ) {
				media
					.ajax( 'videopress-get-upload-token', { async: false, data: { filename: file.name } } )
					.done( function ( response ) {
						file.videopress = response;
						cb( true );
					} )
					.fail( function ( response ) {
						self.trigger( 'Error', {
							code: plupload.VIDEOPRESS_TOKEN_FAILURE,
							message: plupload.translate(
								'Could not get the VideoPress token needed for uploading'
							),
							file: file,
							response: response,
						} );
						cb( false );
					} );
			} else if ( typeof file.size !== 'undefined' && maxSize && file.size > maxSize ) {
				// Invalid file size
				this.trigger( 'Error', {
					code: plupload.FILE_SIZE_ERROR,
					message: plupload.translate( 'File size error.' ),
					file: file,
				} );
				cb( false );
			} else {
				// Handles the normal max_file_size functionality.
				cb( true );
			}
		} );
	}

	wp.VideoPress = VideoPress;
} )( window.wp );
