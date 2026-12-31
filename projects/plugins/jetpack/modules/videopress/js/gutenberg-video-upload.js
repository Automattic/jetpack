var videoPressGuidRegex = /^[a-zA-Z0-9]{8}$/;

window.videoPressUploadPoster = function ( guid, data ) {
	if ( typeof guid !== 'string' || ! videoPressGuidRegex.test( guid ) ) {
		return Promise.reject( new Error( 'Invalid VideoPress GUID.' ) );
	}

	return new Promise( function ( resolve, reject ) {
		wp.media.ajax( 'videopress-get-upload-token', { async: true } ).done( function ( response ) {
			// Set auth header with upload token.
			var headers = {},
				options = {};
			var body = new FormData();
			headers.Authorization =
				'X_UPLOAD_TOKEN token="' +
				response.upload_token +
				'" blog_id="' +
				response.upload_blog_id +
				'"';
			options.headers = headers;
			options.method = 'POST';
			options.url = 'https://public-api.wordpress.com/rest/v1.1/videos/' + guid + '/poster';

			// Handle CORS.
			options.credentials = 'omit';

			Object.keys( data ).forEach( key => {
				body.append( key, data[ key ] );
			} );

			options.body = body;

			wp.apiFetch( options )
				.then( function ( res ) {
					resolve( res );
				} )
				.catch( function ( error ) {
					reject( error );
				} );
		} );
	} );
};

window.videoPressGetPoster = function ( guid ) {
	if ( typeof guid !== 'string' || ! videoPressGuidRegex.test( guid ) ) {
		return Promise.reject( new Error( 'Invalid VideoPress GUID.' ) );
	}

	const getPosterRequest = ( resolve, reject, jwt = null ) => {
		let url = 'https://public-api.wordpress.com/rest/v1.1/videos/' + guid + '/poster';
		if ( jwt && jwt.length ) {
			url += '?metadata_token=' + jwt;
		}

		wp.apiFetch( {
			url: url,
			method: 'GET',
			credentials: 'omit',
		} )
			.then( function ( res ) {
				resolve( res );
			} )
			.catch( function ( error ) {
				reject( error );
			} );
	};

	return new Promise( function ( resolve, reject ) {
		wp.ajax
			.post( 'videopress-get-playback-jwt', {
				async: true,
				guid: guid,
			} )
			.done( function ( response ) {
				getPosterRequest( resolve, reject, response.jwt );
			} )
			.fail( () => {
				// Also try on ajax failure if the video doesn't need a jwt anyway
				getPosterRequest( resolve, reject );
			} );
	} );
};

window.videoPressUploadTrack = function ( guid, kind, srcLang, label, tmpFile ) {
	if ( typeof guid !== 'string' || ! videoPressGuidRegex.test( guid ) ) {
		return Promise.reject( new Error( 'Invalid VideoPress GUID.' ) );
	}

	return new Promise( function ( resolve, reject ) {
		wp.media
			.ajax( 'videopress-get-upload-token', { async: true, data: { filename: tmpFile.name } } ) // todo: maybe remove filename from here (not needed)
			.done( function ( response ) {
				// Set auth header with upload token.
				var headers = {},
					options = {};
				var body = new FormData();
				headers.Authorization =
					'X_UPLOAD_TOKEN token="' +
					response.upload_token +
					'" blog_id="' +
					response.upload_blog_id +
					'"';
				options.headers = headers;
				options.method = 'POST';
				options.url = 'https://public-api.wordpress.com/rest/v1.1/videos/' + guid + '/tracks';

				// Handle CORS.
				options.credentials = 'omit';

				body.append( 'kind', kind );
				body.append( 'srclang', srcLang );
				body.append( 'label', label );
				body.append( 'vtt', tmpFile );

				options.body = body;

				wp.apiFetch( options )
					.then( function ( res ) {
						resolve( res );
					} )
					.catch( function ( error ) {
						reject( error );
					} );
			} );
	} );
};

window.videoPressDeleteTrack = function ( guid, kind, srcLang ) {
	if ( typeof guid !== 'string' || ! videoPressGuidRegex.test( guid ) ) {
		return Promise.reject( new Error( 'Invalid VideoPress GUID.' ) );
	}

	return new Promise( function ( resolve, reject ) {
		wp.media.ajax( 'videopress-get-upload-token', { async: true } ).done( function ( response ) {
			// Set auth header with upload token.
			var headers = {},
				options = {};
			var body = new FormData();
			headers.Authorization =
				'X_UPLOAD_TOKEN token="' +
				response.upload_token +
				'" blog_id="' +
				response.upload_blog_id +
				'"';
			options.headers = headers;
			options.method = 'POST';
			options.url = 'https://public-api.wordpress.com/rest/v1.1/videos/' + guid + '/tracks/delete';

			// Handle CORS.
			options.credentials = 'omit';

			body.append( 'kind', kind );
			body.append( 'srclang', srcLang );
			options.body = body;

			wp.apiFetch( options )
				.then( function ( res ) {
					resolve( res );
				} )
				.catch( function ( error ) {
					reject( error );
				} );
		} );
	} );
};

wp.apiFetch.use( function ( options, next ) {
	if ( window.videoPressGutenbergUploadEnabled === false ) {
		return next( options );
	}

	var path = options.path;
	var method = options.method;
	var body = options.body;

	// Override only the media collection route; sub-routes such as /media/{id}/sideload pass through.
	if ( ! path || ! /\/wp\/v2\/media(\?|$)/.test( path ) ) {
		return next( options );
	}
	if ( ! method || 'post' !== method.toLowerCase() ) {
		return next( options );
	}
	var file = body ? body.get( 'file' ) : null;
	if ( ! file || file.type.indexOf( 'video/' ) !== 0 ) {
		return next( options );
	}

	var isVideoPressUpload = false;

	// Get upload token.
	wp.media
		.ajax( 'videopress-get-upload-token', { async: false, data: { filename: file.name } } )
		.done( function ( response ) {
			if ( ! response.upload_token || ! response.upload_blog_id || ! response.upload_action_url ) {
				return;
			}

			// Set auth header with upload token.
			var headers = options.headers || {};
			headers.Authorization =
				'X_UPLOAD_TOKEN token="' +
				response.upload_token +
				'" blog_id="' +
				response.upload_blog_id +
				'"';
			options.headers = headers;

			// Replace upload URL.
			delete options.path;
			options.url = response.upload_action_url;

			// Handle CORS.
			options.credentials = 'omit';

			// Set data in expected param by WP.com media endpoint.
			body.set( 'media[]', file );
			body.delete( 'file' );
			options.body = body;
			isVideoPressUpload = true;
		} );

	if ( ! isVideoPressUpload ) {
		return next( options );
	}

	var result = next( options );

	return new Promise( function ( resolve, reject ) {
		result
			.then( function ( response ) {
				if ( response instanceof Response && response.ok ) {
					return response.json();
				}

				return response; // if not a response object, then its our parsed body so return that
			} )
			.then( function ( data ) {
				var wpcomMediaObject = data?.media?.[ 0 ];
				var id = wpcomMediaObject?.ID;
				var gutenbergMediaObject = wp.apiFetch( {
					path: '/wp/v2/media/' + id,
				} );
				resolve( gutenbergMediaObject );
			} )
			.catch( function ( error ) {
				if ( 'errors' in error && 'object' === typeof error.errors && error.errors.length > 0 ) {
					error = error.errors.shift();
				}
				reject( error );
			} );
	} );
} );
