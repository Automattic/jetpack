import { getScriptData } from '@automattic/jetpack-script-data';
import { reloadPage } from '../reload-page';
import { reportError, resetErrorReporterForTests } from '../report-error';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);

jest.mock( '../reload-page', () => ( { reloadPage: jest.fn() } ) );

const ORIGIN = 'https://example.com/wp-content/plugins/jetpack/build/';
const START = new Date( '2026-03-01T10:00:00Z' );
const HOUR = 3_600_000;

const BUDGET_KEY = 'jetpack-premium-analytics-error-budget';
const CURRENT_HOUR = Math.floor( START.getTime() / HOUR );

const storedBudget = () => JSON.parse( window.localStorage.getItem( BUDGET_KEY ) as string );

const ERROR_REPORTING = { enabled: true, version: '1.2.3', script_origins: [ ORIGIN ] };

// The endpoint keeps these top-level keys and silently drops every other.
const ENDPOINT_PAYLOAD_KEYS = [
	'message',
	'trace',
	'url',
	'feature',
	'blog_id',
	'site_id',
	'properties',
	'extra',
	'severity',
	'tags',
	'jetpack_version',
];

const scriptData = ( errorReporting = ERROR_REPORTING ) =>
	( {
		site: { wpcom: { blog_id: 42 } },
		premium_analytics: { error_reporting: errorReporting },
	} ) as ReturnType< typeof getScriptData >;

/**
 * Builds an error whose first stack frame is served from the dashboard bundle.
 *
 * @param message - The error message.
 * @param file    - The file the frame points at, below the dashboard origin.
 * @return The error.
 */
function dashboardError( message = 'boom', file = 'widgets/top-posts/render.js:10:5' ) {
	const error = new TypeError( message );
	error.stack = `TypeError: ${ message }\n    at render (${ ORIGIN }${ file })\n    at other (https://other.example/x.js:1:1)`;
	return error;
}

const foreignError = () => {
	const error = new Error( 'other plugin' );
	error.stack = 'Error: other plugin\n    at run (https://other.example/x.js:1:1)';
	return error;
};

/**
 * Builds a fetch rejection as a fetch-wrapping extension raises it: its own frames above ours.
 *
 * @param message - The browser's wording of the network failure.
 * @param scheme  - The extension URL scheme of the browser.
 * @return The error.
 */
function extensionFetchError( message = 'Failed to fetch', scheme = 'chrome-extension' ) {
	const error = new TypeError( message );
	error.stack = [
		`TypeError: ${ message }`,
		`    at o (${ scheme }://abcdefghijklmnop/frame.js:2:17856)`,
		`    at window.fetch (${ scheme }://abcdefghijklmnop/frame.js:2:17921)`,
		`    at queryFn (${ ORIGIN }modules/data/index.min.js:2:4646)`,
	].join( '\n' );
	return error;
}

/**
 * Builds the rejection of an aborted signal as Chrome raises it in a query: our `onCancel` innermost.
 *
 * @param name    - The DOMException name.
 * @param message - The browser's wording of it.
 * @return The error.
 */
function signalRejection( name = 'AbortError', message = 'signal is aborted without reason' ) {
	const error = new DOMException( message, name );
	Object.defineProperty( error, 'stack', {
		value: [
			`${ name }: ${ message }`,
			`    at Object.onCancel (${ ORIGIN }modules/data/index.min.js:2:31207)`,
			`    at Object.cancel (${ ORIGIN }modules/data/index.min.js:2:27011)`,
			`    at removeObserver (${ ORIGIN }modules/data/index.min.js:2:33620)`,
		].join( '\n' ),
	} );
	return error;
}

const fetchMock = jest.fn();

/**
 * The decoded payload of one fetch call.
 *
 * @param call - Index of the call.
 * @return The parsed `error` field.
 */
function sentPayload( call = 0 ) {
	const init = fetchMock.mock.calls[ call ][ 1 ] as RequestInit;
	return JSON.parse( ( init.body as URLSearchParams ).get( 'error' ) as string );
}

const flush = async () => {
	for ( let i = 0; i < 5; i++ ) {
		await Promise.resolve();
	}
};

const failStorage = () => {
	const denied = () => {
		throw new Error( 'denied' );
	};
	return [
		jest.spyOn( Storage.prototype, 'getItem' ).mockImplementation( denied ),
		jest.spyOn( Storage.prototype, 'setItem' ).mockImplementation( denied ),
	];
};

describe( 'reportError', () => {
	const originalFetch = window.fetch;
	let spies: jest.SpyInstance[] = [];

	beforeEach( () => {
		jest.useFakeTimers();
		jest.setSystemTime( START );
		window.localStorage.clear();
		window.sessionStorage.clear();
		jest.mocked( reloadPage ).mockReset();
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=jetpack-premium-analytics-wp-admin&p=/posts&secret=1#hash'
		);
		fetchMock.mockReset();
		fetchMock.mockResolvedValue( { ok: true } );
		window.fetch = fetchMock as unknown as typeof window.fetch;
		jest.mocked( getScriptData ).mockReturnValue( scriptData() );
		resetErrorReporterForTests();
	} );

	afterEach( () => {
		spies.forEach( spy => spy.mockRestore() );
		spies = [];
		window.fetch = originalFetch;
		jest.useRealTimers();
	} );

	it( 'posts form-encoded JSON in a single error field, with keepalive and no credentials', () => {
		reportError( dashboardError(), 'error' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		const [ url, init ] = fetchMock.mock.calls[ 0 ];
		expect( url ).toBe( 'https://public-api.wordpress.com/rest/v1.1/js-error' );
		expect( init.method ).toBe( 'POST' );
		expect( init.keepalive ).toBe( true );
		expect( init.credentials ).toBe( 'omit' );
		expect( init.headers ).toBeUndefined();
		expect( init.body ).toBeInstanceOf( URLSearchParams );
		expect( [ ...init.body.keys() ] ).toEqual( [ 'error' ] );
	} );

	it( 'sets feature jetpack_stats and severity error', () => {
		reportError( dashboardError(), 'error' );

		expect( sentPayload() ).toMatchObject( { feature: 'jetpack_stats', severity: 'error' } );
	} );

	it( 'sends message, trace and blog_id, and the package version under properties', () => {
		const error = dashboardError( 'kaput' );

		reportError( error, 'error' );

		const payload = sentPayload();
		expect( payload ).toMatchObject( {
			message: 'kaput',
			trace: error.stack,
			blog_id: 42,
			properties: { version: '1.2.3' },
		} );
		expect( payload ).not.toHaveProperty( 'jetpack_version' );
	} );

	it( 'sends url as origin plus pathname with no query string', () => {
		reportError( dashboardError(), 'error' );

		expect( sentPayload().url ).toBe( 'http://localhost/wp-admin/admin.php' );
	} );

	it( 'sends properties.source, version, route, module, widget, error_name and query', () => {
		reportError( dashboardError(), 'error' );

		expect( sentPayload().properties ).toEqual( {
			source: 'error',
			version: '1.2.3',
			route: '/posts',
			module: 'widgets/top-posts/render.js',
			widget: 'top-posts',
			error_name: 'TypeError',
			query: 'page=jetpack-premium-analytics-wp-admin&p=/posts&secret=[redacted]',
		} );
	} );

	it( 'sends route / when the p parameter is absent', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=jetpack-premium-analytics-wp-admin'
		);

		reportError( dashboardError(), 'error' );

		expect( sentPayload().properties.route ).toBe( '/' );
	} );

	it( 'keeps the query a route path carries out of route and masks it in query', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=jetpack-premium-analytics-wp-admin&p=%2Freports%3Ftoken%3Ds3cret'
		);

		reportError( dashboardError(), 'error' );

		const { route, query } = sentPayload().properties;
		expect( route ).toBe( '/reports' );
		expect( query ).not.toContain( 's3cret' );
		expect( decodeURIComponent( query ) ).toContain( 'p=/reports?token=[redacted]' );
	} );

	it( 'sends properties.component_stack only for a boundary report', () => {
		const componentStack = '\n    at Widget\n    at Dashboard';

		reportError( dashboardError( 'one' ), 'boundary', { componentStack } );
		reportError( dashboardError( 'two' ), 'error', { componentStack } );

		expect( sentPayload( 0 ).properties.component_stack ).toBe( componentStack );
		expect( sentPayload( 1 ).properties ).not.toHaveProperty( 'component_stack' );
	} );

	it( 'strips the page query string from the message, trace and component stack', () => {
		window.history.replaceState( {}, '', '/wp-admin/admin.php?page=x&token=secret' );
		const pageUrl = 'http://localhost/wp-admin/admin.php?page=x&token=secret';
		const error = dashboardError( `failed on ${ pageUrl }` );
		error.stack += `\n    at inline (${ pageUrl }:3:4)`;

		reportError( error, 'boundary', { componentStack: `\n    at Widget (${ pageUrl }:5:6)` } );

		const { message, trace, properties } = sentPayload();
		expect( message ).toBe( 'failed on http://localhost/wp-admin/admin.php?[redacted]' );
		expect( trace ).toContain( 'admin.php?[redacted]:3:4' );
		expect( properties.component_stack ).toContain( 'admin.php?[redacted]:5:6' );
		[ message, trace, properties.component_stack ].forEach( field =>
			expect( field ).not.toContain( 'token=secret' )
		);
	} );

	it( 'strips the page hash from the message, trace and component stack', () => {
		window.history.replaceState( {}, '', '/wp-admin/admin.php#access_token=abc' );
		const error = dashboardError( 'at http://localhost/wp-admin/admin.php#access_token=abc' );
		error.stack += '\n    at inline (http://localhost/wp-admin/admin.php#access_token=abc:3:4)';

		reportError( error, 'boundary', { componentStack: 'in #access_token=abc' } );

		const { message, trace, properties } = sentPayload();
		expect( message ).toBe( 'at http://localhost/wp-admin/admin.php#[redacted]' );
		[ message, trace, properties.component_stack ].forEach( field =>
			expect( field ).not.toContain( 'access_token=abc' )
		);
	} );

	it( 'leaves text alone when the page has no query string or hash', () => {
		window.history.replaceState( {}, '', '/wp-admin/admin.php' );

		reportError( dashboardError( 'what? no #1' ), 'error' );

		const { message, trace } = sentPayload();
		expect( message ).toBe( 'what? no #1' );
		expect( trace ).not.toContain( '[redacted]' );
	} );

	it.each( [
		[ 'a relative admin URL', '/wp-admin/admin.php?page=x&_wpnonce=abc', '/wp-admin/admin.php' ],
		[ 'a protocol-relative URL', '//other.example/a.js?token=s3cret', '//other.example/a.js' ],
		[
			'an uppercase scheme',
			'HTTPS://other.example/a.js?token=s3cret',
			'HTTPS://other.example/a.js',
		],
		[ 'a file with no path in front of it', 'admin.php?page=x&_wpnonce=abc', 'admin.php' ],
	] )( 'redacts the query of %s in the message', ( _label, url, kept ) => {
		reportError( dashboardError( `save failed for ${ url }` ), 'error' );

		expect( sentPayload().message ).toBe( `save failed for ${ kept }?[redacted]` );
	} );

	it( 'redacts an email address in a query value the allowlist keeps whole', () => {
		window.history.replaceState( {}, '', '/wp-admin/admin.php?from=alice@example.com' );

		reportError( dashboardError(), 'error' );

		expect( sentPayload().properties.query ).toBe( 'from=[email]' );
	} );

	it( 'sanitizes and caps properties.error_name, which code can set to anything', () => {
		const error = dashboardError();
		error.name = `Error at https://other.example/a.js?token=s3cret ${ 'x'.repeat( 200 ) }`;

		reportError( error, 'error' );

		const { error_name: errorName } = sentPayload().properties;
		expect( errorName ).toHaveLength( 100 );
		expect( errorName ).toContain( '?[redacted]' );
		expect( errorName ).not.toContain( 's3cret' );
	} );

	it( 'redacts the credentials of a URL whose host no email pattern covers', () => {
		reportError( dashboardError( 'no route to https://user:s3cret@127.0.0.1/wp-json' ), 'error' );

		expect( sentPayload().message ).toBe( 'no route to https://127.0.0.1/wp-json' );
	} );

	it( 'redacts an email address from the message and the trace', () => {
		const error = dashboardError( 'save failed for jane.doe+stats@example.co.uk' );
		error.stack += '\n    at notify (owner@example.com)';

		reportError( error, 'error' );

		const { message, trace } = sentPayload();
		expect( message ).toBe( 'save failed for [email]' );
		expect( trace ).toContain( '[email]' );
		expect( trace ).not.toContain( 'owner@example.com' );
	} );

	it( 'redacts every email address in one message', () => {
		reportError( dashboardError( 'a@example.com told b@example.com' ), 'error' );

		expect( sentPayload().message ).toBe( '[email] told [email]' );
	} );

	it( 'keeps a Firefox stack frame, whose function@url shape looks like an address', () => {
		const error = new TypeError( 'boom' );
		error.stack = `render@${ ORIGIN }widgets/top-posts/render.js:10:5`;

		reportError( error, 'error' );

		expect( sentPayload().trace ).toBe( error.stack );
	} );

	it( 'truncates an oversized message, trace and component stack and still sends', () => {
		const error = dashboardError( 'm'.repeat( 5000 ) );
		error.stack += `\n${ 'x'.repeat( 20000 ) }`;

		reportError( error, 'boundary', { componentStack: 'c'.repeat( 20000 ) } );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		const { message, trace, properties } = sentPayload();
		expect( message ).toHaveLength( 1000 );
		expect( trace ).toHaveLength( 8000 );
		expect( properties.component_stack ).toHaveLength( 8000 );
	} );

	it( 'sends extra.line and extra.column of the first dashboard frame', () => {
		reportError( dashboardError( 'boom', 'widgets/top-posts/render.js:10:5' ), 'error' );

		expect( sentPayload().extra ).toEqual( { line: 10, column: 5 } );
	} );

	it( 'reports a boundary catch whose stack has no dashboard frame', () => {
		reportError( foreignError(), 'boundary' );

		const payload = sentPayload();
		expect( payload.message ).toBe( 'other plugin' );
		expect( payload ).not.toHaveProperty( 'extra' );
		expect( payload.properties ).not.toHaveProperty( 'module' );
		expect( payload.properties ).not.toHaveProperty( 'widget' );
	} );

	it.each( [ 'error', 'unhandledrejection' ] as const )(
		'does not report a %s whose stack has no dashboard frame',
		source => {
			reportError( foreignError(), source );

			expect( fetchMock ).not.toHaveBeenCalled();
		}
	);

	it.each( [
		[ 'disabled', scriptData( { ...ERROR_REPORTING, enabled: false } ) ],
		[ 'absent', { premium_analytics: {} } as ReturnType< typeof getScriptData > ],
	] )( 'does not report when the gate is %s', ( _label, data ) => {
		jest.mocked( getScriptData ).mockReturnValue( data );

		reportError( dashboardError(), 'boundary' );

		expect( fetchMock ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'an object with no message', { code: 7 }, 'Non-error thrown', undefined ],
		[
			'an object with a message and a name',
			{ message: 'plain', name: 'Custom' },
			'plain',
			'Custom',
		],
		[ 'an empty string', '', 'Non-error thrown', undefined ],
		[ 'a blank string', '   ', 'Non-error thrown', undefined ],
		[ 'a string', 'just a string', 'just a string', undefined ],
		[ 'a number', 404, '404', undefined ],
	] )( 'describes %s that was thrown', ( _label, thrown, message, errorName ) => {
		reportError( thrown, 'boundary' );

		const payload = sentPayload();
		expect( payload.message ).toBe( message );
		expect( payload.properties.error_name ).toBe( errorName );
	} );

	it( 'reports the same message and frame only once per page', () => {
		reportError( dashboardError( 'again' ), 'error' );
		reportError( dashboardError( 'again' ), 'unhandledrejection' );
		reportError( dashboardError( 'again', 'widgets/top-posts/render.js:99:1' ), 'error' );

		expect( fetchMock ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'reports the same error once when the page query string changed between reports', () => {
		const page = '/wp-admin/admin.php?page=jetpack-premium-analytics-wp-admin&p=/posts';

		window.history.replaceState( {}, '', `${ page }&from=2026-03-01` );
		reportError( dashboardError( `failed on ${ window.location.href }` ), 'error' );

		window.history.replaceState( {}, '', `${ page }&from=2026-04-01` );
		reportError( dashboardError( `failed on ${ window.location.href }` ), 'error' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	} );

	// The wordings themselves are `isChunkLoadError`'s, covered in chunk-recovery.test.ts.
	it.each( [
		[ 'the message', 'Importing a module script failed.', 'TypeError' ],
		[ 'the error name', 'Loading chunk 7 failed.', 'ChunkLoadError' ],
	] )(
		'tags a failed module load named by %s, so a search can exclude it',
		( _l, message, name ) => {
			const error = dashboardError( message );
			error.name = name;

			reportError( error, 'boundary' );

			expect( sentPayload().tags ).toEqual( [ 'chunk-load' ] );
		}
	);

	// The shapes a browser really raises: the loader owns the failure, so there is no frame of
	// ours in the stack, and Firefox sends no stack at all.
	it.each( [
		[
			'Chrome',
			`Failed to fetch dynamically imported module: ${ ORIGIN }routes/posts/content.js`,
			`TypeError: Failed to fetch dynamically imported module: ${ ORIGIN }routes/posts/content.js`,
		],
		[
			'Firefox',
			`error loading dynamically imported module: ${ ORIGIN }routes/posts/content.js`,
			undefined,
		],
	] )(
		'reports and reloads a %s module load failure that names our build',
		( _b, message, stack ) => {
			const error = new TypeError( message );
			error.stack = stack;

			reportError( error, 'unhandledrejection' );

			expect( fetchMock ).toHaveBeenCalledTimes( 1 );
			expect( sentPayload().tags ).toEqual( [ 'chunk-load' ] );
			expect( reloadPage ).toHaveBeenCalledTimes( 1 );
		}
	);

	it( 'ignores a module load failure that names another script', () => {
		const error = new TypeError(
			'Failed to fetch dynamically imported module: https://other.example/x.js'
		);
		error.stack =
			'TypeError: Failed to fetch dynamically imported module: https://other.example/x.js';

		reportError( error, 'unhandledrejection' );

		expect( fetchMock ).not.toHaveBeenCalled();
		expect( reloadPage ).not.toHaveBeenCalled();
	} );

	it( 'reports a module import failure the resolver vouches for, with no frame of ours', () => {
		const error = new TypeError(
			'Failed to fetch dynamically imported module: https://cdn.example/widgets/a/render.js'
		);
		error.stack = undefined;

		reportError( error, 'module', { module: 'jetpack-wordads/widgets/chart-tabs/render' } );

		expect( sentPayload().properties ).toMatchObject( {
			source: 'module',
			module: 'jetpack-wordads/widgets/chart-tabs/render',
		} );
		expect( sentPayload().tags ).toEqual( [ 'chunk-load' ] );
		expect( reloadPage ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'reloads after a failed module load the budget stopped reporting', () => {
		for ( let i = 0; i < 10; i++ ) {
			reportError( dashboardError( `failure ${ i }` ), 'error' );
		}

		reportError( dashboardError( 'Failed to fetch dynamically imported module' ), 'boundary' );

		expect( fetchMock ).toHaveBeenCalledTimes( 10 );
		expect( reloadPage ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does not reload for an error a reload cannot fix', () => {
		reportError( dashboardError(), 'boundary' );

		expect( reloadPage ).not.toHaveBeenCalled();
	} );

	it( 'tags and names a page-mutating agent, whose React crash is not our bug', () => {
		document.documentElement.classList.add( 'translated-ltr' );

		reportError( dashboardError(), 'boundary' );

		expect( sentPayload().tags ).toEqual( [ 'dom-interference' ] );
		expect( sentPayload().properties?.dom_interference ).toBe( 'google-translate' );

		document.documentElement.className = '';
	} );

	it.each( [
		[ 'Chrome', 'Failed to fetch', 'chrome-extension' ],
		[ 'Firefox', 'NetworkError when attempting to fetch resource.', 'moz-extension' ],
		[ 'Safari', 'Load failed', 'safari-web-extension' ],
	] )(
		'does not report a %s fetch rejection an extension raised above our frames',
		( _browser, message, scheme ) => {
			reportError( extensionFetchError( message, scheme ), 'unhandledrejection' );

			expect( fetchMock ).not.toHaveBeenCalled();
		}
	);

	it( 'reports a fetch rejection of ours that no extension raised', () => {
		reportError( dashboardError( 'Failed to fetch' ), 'unhandledrejection' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		expect( sentPayload() ).not.toHaveProperty( 'tags' );
	} );

	it( 'reports and tags another error an extension raised above our frames', () => {
		reportError( extensionFetchError( 'x is not a function' ), 'unhandledrejection' );

		expect( sentPayload().tags ).toEqual( [ 'browser-extension' ] );
	} );

	it( 'tags an error with the masked frame Safari gives an extension', () => {
		const error = new TypeError( 'x is not a function' );
		error.stack = [
			'extCall@webkit-masked-url://hidden/:10:12',
			`queryFn@${ ORIGIN }modules/data/index.min.js:2:4646`,
		].join( '\n' );

		reportError( error, 'unhandledrejection' );

		expect( sentPayload().tags ).toEqual( [ 'browser-extension' ] );
	} );

	it.each( [ 'error', 'boundary' ] as const )(
		'reports a fetch failure an extension raised when it arrives as %s',
		source => {
			reportError( extensionFetchError(), source );

			expect( sentPayload().tags ).toEqual( [ 'browser-extension' ] );
		}
	);

	it( 'tags a fetch rejection of ours with an extension frame further down the stack', () => {
		const error = dashboardError( 'Failed to fetch' );
		error.stack += '\n    at run (chrome-extension://abcdefghijklmnop/content.js:1:1)';

		reportError( error, 'unhandledrejection' );

		expect( sentPayload().tags ).toEqual( [ 'browser-extension' ] );
	} );

	it( 'does not report the failure of its own request when that comes back as a rejection', async () => {
		const failure = dashboardError( 'Failed to fetch', 'modules/error-reporting/index.min.js:2:1' );
		fetchMock.mockRejectedValueOnce( failure );

		reportError( dashboardError(), 'error' );
		await flush();
		reportError( failure, 'unhandledrejection' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does not report the abort of a cancelled query that comes back as a rejection', () => {
		reportError( signalRejection(), 'unhandledrejection' );

		expect( fetchMock ).not.toHaveBeenCalled();
	} );

	it.each( [ 'error', 'boundary' ] as const )( 'reports an abort that arrives as %s', source => {
		reportError( signalRejection(), source );

		expect( sentPayload().properties?.error_name ).toBe( 'AbortError' );
	} );

	it( 'reports a timed-out signal that comes back as a rejection', () => {
		reportError( signalRejection( 'TimeoutError', 'signal timed out' ), 'unhandledrejection' );

		expect( sentPayload().properties?.error_name ).toBe( 'TimeoutError' );
	} );

	it( 'sends no tags for an ordinary error', () => {
		reportError( dashboardError(), 'boundary' );

		expect( sentPayload() ).not.toHaveProperty( 'tags' );
		expect( sentPayload().properties ).not.toHaveProperty( 'dom_interference' );
	} );

	it( 'posts no top-level key the endpoint would drop', () => {
		reportError( dashboardError(), 'boundary', { componentStack: '\n    at Widget' } );

		expect(
			Object.keys( sentPayload() ).filter( key => ! ENDPOINT_PAYLOAD_KEYS.includes( key ) )
		).toEqual( [] );
	} );

	it( 'stops after 10 reports in the same hour and resumes in the next hour', () => {
		for ( let i = 0; i < 12; i++ ) {
			reportError( dashboardError( `failure ${ i }` ), 'error' );
		}
		expect( fetchMock ).toHaveBeenCalledTimes( 10 );

		resetErrorReporterForTests();
		reportError( dashboardError( 'fresh page' ), 'error' );
		expect( fetchMock ).toHaveBeenCalledTimes( 10 );

		jest.advanceTimersByTime( HOUR );
		reportError( dashboardError( 'next hour' ), 'error' );
		expect( fetchMock ).toHaveBeenCalledTimes( 11 );
	} );

	it( 'allows only 3 reports per page load when localStorage throws', () => {
		spies = failStorage();

		for ( let i = 0; i < 6; i++ ) {
			reportError( dashboardError( `failure ${ i }` ), 'error' );
		}

		expect( fetchMock ).toHaveBeenCalledTimes( 3 );
	} );

	// 400 as well as the rate-limit statuses: any refusal stops the hour.
	it.each( [ 400, 403, 429 ] )(
		'stops reporting for the rest of the hour after a %i',
		async status => {
			fetchMock.mockResolvedValue( { ok: false, status } );

			reportError( dashboardError( 'first' ), 'error' );
			await flush();
			reportError( dashboardError( 'second' ), 'error' );
			expect( fetchMock ).toHaveBeenCalledTimes( 1 );

			resetErrorReporterForTests();
			reportError( dashboardError( 'fresh page' ), 'error' );
			expect( fetchMock ).toHaveBeenCalledTimes( 1 );

			jest.advanceTimersByTime( HOUR );
			reportError( dashboardError( 'next hour' ), 'error' );
			expect( fetchMock ).toHaveBeenCalledTimes( 2 );
			expect( console ).toHaveWarned();
		}
	);

	it( 'stops after a 429 even when localStorage throws', async () => {
		spies = failStorage();
		fetchMock.mockResolvedValue( { ok: false, status: 429 } );

		reportError( dashboardError( 'first' ), 'error' );
		await flush();
		reportError( dashboardError( 'second' ), 'error' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		expect( console ).toHaveWarned();
	} );

	it( 'warns once for each refusal status, so a 400 cannot hide a later 403', async () => {
		fetchMock
			.mockResolvedValueOnce( { ok: false, status: 400 } )
			.mockResolvedValueOnce( { ok: false, status: 400 } )
			.mockResolvedValue( { ok: false, status: 403 } );

		reportError( dashboardError( 'first' ), 'error' );
		await flush();
		jest.advanceTimersByTime( HOUR );
		reportError( dashboardError( 'second' ), 'error' );
		await flush();
		jest.advanceTimersByTime( HOUR );
		reportError( dashboardError( 'third' ), 'error' );
		await flush();

		expect( console ).toHaveWarnedWith(
			'Premium Analytics error reporting: the endpoint answered 400.'
		);
		expect( console ).toHaveWarnedWith(
			'Premium Analytics error reporting: the endpoint answered 403.'
		);
		// eslint-disable-next-line no-console -- No matcher counts warnings, and three refusals warning twice is the point.
		expect( console.warn ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'does not spend a budget slot on a duplicate', () => {
		reportError( dashboardError( 'same' ), 'error' );
		reportError( dashboardError( 'same' ), 'error' );
		for ( let i = 0; i < 9; i++ ) {
			reportError( dashboardError( `distinct ${ i }` ), 'error' );
		}

		expect( fetchMock ).toHaveBeenCalledTimes( 10 );
	} );

	it.each( [
		[ 'truncated JSON', '{"hour":' ],
		[ 'non-JSON text', 'garbage' ],
	] )( 'treats a %s budget record as absent and repairs it', ( _label, raw ) => {
		window.localStorage.setItem( BUDGET_KEY, raw );

		for ( let i = 0; i < 4; i++ ) {
			reportError( dashboardError( `failure ${ i }` ), 'error' );
		}

		expect( fetchMock ).toHaveBeenCalledTimes( 4 );
		expect( storedBudget() ).toEqual( { hour: CURRENT_HOUR, count: 4 } );
	} );

	it.each( [
		[ 'a string count', { hour: CURRENT_HOUR, count: '9' } ],
		[ 'a negative count', { hour: CURRENT_HOUR, count: -3 } ],
		[ 'a fractional count', { hour: CURRENT_HOUR, count: 2.5 } ],
		[ 'a previous hour', { hour: CURRENT_HOUR - 1, count: 9 } ],
	] )( 'overwrites a budget record with %s', ( _label, record ) => {
		window.localStorage.setItem( BUDGET_KEY, JSON.stringify( record ) );

		reportError( dashboardError(), 'error' );

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		expect( storedBudget() ).toEqual( { hour: CURRENT_HOUR, count: 1 } );
	} );

	it( 'strips the query string and hash from other absolute URLs in the message, trace and component stack', () => {
		const restUrl = 'http://localhost/wp-json/jetpack/v4/stats?_wpnonce=abc123&x=1';
		const hashUrl = 'https://example.com/app#access_token=zzz';
		const error = dashboardError( `Request failed: ${ restUrl } (500) and ${ hashUrl }` );
		error.stack += `\n    at fetch (https://example.com/wp-admin/admin-ajax.php?_wpnonce=abc123:7:8)`;

		reportError( error, 'boundary', { componentStack: `in Loader (${ restUrl })` } );

		const { message, trace, properties } = sentPayload();
		expect( message ).toBe(
			'Request failed: http://localhost/wp-json/jetpack/v4/stats?[redacted] (500) and https://example.com/app#[redacted]'
		);
		expect( trace ).toContain( 'https://example.com/wp-admin/admin-ajax.php?[redacted]:7:8' );
		expect( properties.component_stack ).toBe(
			'in Loader (http://localhost/wp-json/jetpack/v4/stats?[redacted])'
		);
		[ message, trace, properties.component_stack ].forEach( field => {
			expect( field ).not.toContain( 'abc123' );
			expect( field ).not.toContain( 'zzz' );
		} );
	} );

	it( 'leaves an absolute URL without a query string or hash untouched', () => {
		reportError( dashboardError( 'GET https://example.com/a/b.js failed' ), 'error' );

		expect( sentPayload().message ).toBe( 'GET https://example.com/a/b.js failed' );
	} );

	it( 'swallows a rejected fetch', async () => {
		fetchMock.mockRejectedValue( new TypeError( 'Failed to fetch' ) );

		expect( () => reportError( dashboardError(), 'error' ) ).not.toThrow();
		await flush();

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'swallows a fetch that throws synchronously', () => {
		fetchMock.mockImplementation( () => {
			throw new Error( 'blocked' );
		} );

		expect( () => reportError( dashboardError(), 'error' ) ).not.toThrow();
	} );
} );
