import { jest } from '@jest/globals';

const STOCK_OPTIONS = {
	url: 'async-upload.php',
	file_data_name: 'async-upload',
	multipart_params: { action: 'upload-attachment', _wpnonce: 'nonce' },
	headers: undefined,
};

const photo = { name: 'photo.jpg' };

/**
 * Creates a queued video, with the upload token the file filter fetches for it.
 *
 * @param {string} name - The video's name, used to tell the tokens apart.
 * @return {object} The file.
 */
function makeVideo( name ) {
	return {
		name: `${ name }.mp4`,
		videopress: {
			upload_action_url: `https://example.com/${ name }`,
			upload_token: `${ name }-token`,
			upload_blog_id: 1,
		},
	};
}

describe( 'videopress-plupload', () => {
	let instances;

	beforeEach( () => {
		instances = [];

		/**
		 * Stands in for plupload's uploader: options, and events that can be fired.
		 */
		class PluploadUploader {
			constructor() {
				this.id = `uploader-${ instances.length }`;
				this.settings = { ...STOCK_OPTIONS };
				this.handlers = {};
				instances.push( this );
			}
			bind( event, handler ) {
				( this.handlers[ event ] ??= [] ).push( handler );
			}
			trigger( event, ...args ) {
				( this.handlers[ event ] ?? [] ).forEach( handler => handler( this, ...args ) );
			}
			getOption( option ) {
				return this.settings[ option ];
			}
			setOption( option, value ) {
				this.settings[ option ] = value;
			}
			init() {}
			refresh() {}
			disableBrowse() {}
		}

		global.plupload = { Uploader: PluploadUploader, addFileFilter: () => {} };
		global.pluploadL10n = { default_error: 'An error occurred in the upload.' };
		global._wpPluploadSettings = { browser: { supported: true }, defaults: {} };
		global.Backbone = {
			Collection: class {
				unshift() {}
			},
		};
		window.wp = {
			media: { model: { Attachments: class {} } },
		};

		jest.isolateModules( () => {
			global.jQuery = require( 'jquery' );
			// Dropped in jQuery 4, still there in the jQuery WordPress ships.
			global.jQuery.isFunction = value => typeof value === 'function';
			require( '../videopress-uploader' );
			require( '../videopress-plupload' );
		} );
	} );

	/**
	 * Creates a wp.Uploader and returns the plupload instance under it.
	 *
	 * @return {object} The plupload instance.
	 */
	function createUploader() {
		const button = document.createElement( 'button' );
		document.body.appendChild( button );
		return new window.wp.Uploader( { browser: button } ).uploader;
	}

	it( 'sends a video to VideoPress with its own token', () => {
		const up = createUploader();

		up.trigger( 'BeforeUpload', makeVideo( 'first' ) );

		expect( up.settings.url ).toBe( 'https://example.com/first' );
		expect( up.settings.file_data_name ).toBe( 'media[]' );
		expect( up.settings.headers.Authorization ).toContain( 'token="first-token"' );
	} );

	it( 'sends a photo to the site when it follows a video', () => {
		const up = createUploader();

		up.trigger( 'BeforeUpload', photo );
		up.trigger( 'BeforeUpload', makeVideo( 'first' ) );
		up.trigger( 'BeforeUpload', photo );

		expect( up.settings ).toEqual( STOCK_OPTIONS );
	} );

	it( 'sends a photo to the site when it follows several videos', () => {
		const up = createUploader();

		up.trigger( 'BeforeUpload', makeVideo( 'first' ) );
		up.trigger( 'BeforeUpload', makeVideo( 'second' ) );
		up.trigger( 'BeforeUpload', photo );

		expect( up.settings ).toEqual( STOCK_OPTIONS );
	} );

	it( 'drops the upload token when a video fails', () => {
		const up = createUploader();
		const video = makeVideo( 'first' );

		up.trigger( 'BeforeUpload', video );
		up.trigger( 'Error', { file: video } );

		expect( up.settings ).toEqual( STOCK_OPTIONS );
	} );

	it( 'leaves the settings of another uploader alone', () => {
		const first = createUploader();
		const second = createUploader();
		second.settings.multipart_params = { action: 'upload-attachment', post_id: 2 };

		first.trigger( 'BeforeUpload', makeVideo( 'first' ) );
		second.trigger( 'BeforeUpload', photo );
		first.trigger( 'BeforeUpload', photo );

		expect( first.settings ).toEqual( STOCK_OPTIONS );
		expect( second.settings.multipart_params ).toEqual( {
			action: 'upload-attachment',
			post_id: 2,
		} );
	} );
} );
