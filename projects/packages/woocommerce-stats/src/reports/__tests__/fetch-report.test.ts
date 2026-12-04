/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { fetchReport } from '../fetch-report';
import type { ReportRequestParams } from '../fetch-report';

jest.mock( '@wordpress/api-fetch' );

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

// A fetch `Response`, as far as the client reads one.
const response = ( status: number, json: () => Promise< unknown > ) => ( { status, json } );

afterEach( () => {
	jest.resetAllMocks();
} );

describe( 'fetchReport', () => {
	it( 'requests the report through the package proxy, without its empty params', async () => {
		mockApiFetch.mockResolvedValue( response( 200, async () => ( { data: [] } ) ) );

		await fetchReport( '/orders/by-date', {
			from: '2026-06-01',
			to: null,
			date_type: undefined,
			filters: [ { key: 'product_type', value: [ 'booking' ], compare: 'IN' } ],
		} );

		const { path, parse } = mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string; parse: boolean };
		const [ route, query ] = decodeURIComponent( path ).split( '?' );

		expect( route ).toBe(
			'/jetpack/v4/woocommerce-stats/proxy/v2/analytics/reports/orders/by-date'
		);
		expect( query ).toBe(
			'from=2026-06-01&filters[0][key]=product_type&filters[0][value][0]=booking&filters[0][compare]=IN'
		);
		expect( parse ).toBe( false );
	} );

	it( 'parses a successful response', async () => {
		mockApiFetch.mockResolvedValue( response( 200, async () => ( { orders: 42 } ) ) );

		await expect( fetchReport( 'orders/by-date' ) ).resolves.toEqual( { orders: 42 } );
	} );

	it( 'returns the data a middleware already parsed', async () => {
		mockApiFetch.mockResolvedValue( { orders: 42 } );

		await expect( fetchReport( 'orders/by-date' ) ).resolves.toEqual( { orders: 42 } );
	} );

	it( 'returns null for a 204 response, without reading its body', async () => {
		mockApiFetch.mockResolvedValue(
			response( 204, async () => {
				throw new SyntaxError( 'Unexpected end of JSON input' );
			} )
		);

		await expect( fetchReport( 'orders/by-date' ) ).resolves.toBeNull();
	} );

	it( 'keeps the status of an error WordPress.com passed through', async () => {
		mockApiFetch.mockRejectedValue(
			response( 400, async () => ( { error: 'invalid_interval', message: 'Bad interval.' } ) )
		);

		await expect( fetchReport( 'orders/by-date' ) ).rejects.toEqual( {
			error: 'invalid_interval',
			message: 'Bad interval.',
			status: 400,
		} );
	} );

	it( 'keeps a status the error body already carries', async () => {
		mockApiFetch.mockRejectedValue(
			response( 500, async () => ( { code: 'rest_forbidden', status: 403 } ) )
		);

		await expect( fetchReport( 'orders/by-date' ) ).rejects.toEqual( {
			code: 'rest_forbidden',
			status: 403,
		} );
	} );

	it( 'keeps the status of an error whose body is not JSON', async () => {
		mockApiFetch.mockRejectedValue(
			response( 502, async () => {
				throw new SyntaxError( 'Unexpected token <' );
			} )
		);

		await expect( fetchReport( 'orders/by-date' ) ).rejects.toMatchObject( {
			code: 'invalid_json',
			status: 502,
		} );
	} );

	it( 'lets apiFetch refresh a stale nonce and replay the request', async () => {
		mockApiFetch
			.mockRejectedValueOnce(
				response( 403, async () => ( { code: 'rest_cookie_invalid_nonce', message: 'Expired.' } ) )
			)
			.mockResolvedValueOnce( { orders: 42 } );

		await expect( fetchReport( 'orders/by-date' ) ).resolves.toEqual( { orders: 42 } );
		expect( mockApiFetch.mock.calls[ 1 ][ 0 ] ).not.toHaveProperty( 'parse' );
	} );

	it( 'rethrows a bare error body as it is', async () => {
		mockApiFetch.mockRejectedValue( response( 422, async () => [] ) );

		await expect( fetchReport( 'orders/by-date' ) ).rejects.toEqual( [] );
	} );

	it( 'rethrows an error that carries no response', async () => {
		const offline = new TypeError( 'Failed to fetch' );
		mockApiFetch.mockRejectedValue( offline );

		await expect( fetchReport( 'orders/by-date' ) ).rejects.toBe( offline );
	} );
} );

describe( 'fetchReport options', () => {
	const NO_RETRY = Symbol.for( 'jetpack-premium-analytics.no-retry' );

	const requestedQuery = () => {
		const { path } = mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string };
		return decodeURIComponent( path ).split( '?' )[ 1 ];
	};

	it.each( [
		[ 'none', undefined, 'from=2026-06-01' ],
		[ 'an empty field list', { reportFields: [] }, 'from=2026-06-01' ],
		[ 'a provider', { provider: 'auto' }, 'from=2026-06-01&provider=auto' ],
		[
			'fields',
			{ reportFields: [ 'total_sales', 'orders_no' ] },
			'from=2026-06-01&report_fields=orders_no,total_sales',
		],
		[
			'both',
			{ provider: 'local', reportFields: [ 'orders_no' ] },
			'from=2026-06-01&provider=local&report_fields=orders_no',
		],
		[
			'fields to normalize',
			{ reportFields: [ ' total_sales', 'orders_no,total_sales', '' ] },
			'from=2026-06-01&report_fields=orders_no,total_sales',
		],
		[
			'fields beside a provider in the params',
			{ reportFields: [ 'orders_no' ] },
			'from=2026-06-01&provider=local&report_fields=orders_no',
			{ from: '2026-06-01', provider: 'local' },
		],
		[
			'a provider beside fields in the params',
			{ provider: 'local' },
			'from=2026-06-01&report_fields=orders_no&provider=local',
			{ from: '2026-06-01', report_fields: 'orders_no' },
		],
	] )(
		'sends %s',
		async ( _, options, query, params: ReportRequestParams = { from: '2026-06-01' } ) => {
			mockApiFetch.mockResolvedValue( response( 200, async () => ( { data: [] } ) ) );

			await fetchReport( 'orders/by-date', params, options );

			expect( requestedQuery() ).toBe( query );
		}
	);

	// The server's errors are `WP_Error` bodies, which `toError` gives the response status.
	const wpError = ( status: number, code: string ) =>
		response( status, async () => ( { code, message: code, data: { status } } ) );

	it.each( [
		[ 'missing_parameter', wpError( 400, 'missing_parameter' ), false ],
		[ 'invalid_parameter', wpError( 400, 'invalid_parameter' ), false ],
		[ 'rest_invalid_param', wpError( 400, 'rest_invalid_param' ), false ],
		[ 'no_connection', wpError( 403, 'no_connection' ), false ],
		[ 'unknown_report', wpError( 404, 'unknown_report' ), false ],
		[ 'unsupported_provider', wpError( 422, 'unsupported_provider' ), false ],
		[ 'fields_not_described', wpError( 422, 'fields_not_described' ), false ],
		[ 'unknown_field', wpError( 422, 'unknown_field' ), false ],
		[ 'unsupported_parameter', wpError( 422, 'unsupported_parameter' ), false ],
		[ 'unsupported_fields', wpError( 422, 'unsupported_fields' ), false ],
		[ 'too_many_intervals', wpError( 422, 'too_many_intervals' ), false ],
		[ 'contract_violation', wpError( 502, 'contract_violation' ), false ],
		[ 'local_unavailable', wpError( 503, 'local_unavailable' ), false ],
		[ 'needs_connection', wpError( 503, 'needs_connection' ), false ],
		[ 'a timeout', wpError( 408, 'request_timeout' ), true ],
		[ 'a rate limit', wpError( 429, 'too_many_requests' ), true ],
		[ 'a core 500', wpError( 500, 'internal_server_error' ), true ],
		[ 'a core 503', wpError( 503, 'service_unavailable' ), true ],
		[
			'a WordPress.com 503',
			response( 503, async () => ( { error: 'woocommerce_analytics_tables_not_ready' } ) ),
			true,
		],
		[ 'a gateway 502', response( 502, async () => ( { error: 'http_request_failed' } ) ), true ],
		[ 'a 422 with a bare body', response( 422, async () => [] ), false ],
		[ 'a middleware 422', { code: 'unknown_field', response: { status: 422 } }, false ],
		[ 'a network error', new TypeError( 'Failed to fetch' ), true ],
	] )( 'leaves %s to the retry rule: %s', async ( _, thrown, retryable ) => {
		mockApiFetch.mockRejectedValue( thrown );

		const error = await fetchReport< object >( 'orders/by-date', {}, { provider: 'auto' } ).catch(
			( e: unknown ) => e as object
		);

		expect( NO_RETRY in error ).toBe( ! retryable );
	} );

	it( 'keeps the message of a final error a middleware throws', async () => {
		mockApiFetch.mockRejectedValue(
			Object.assign( new Error( 'Unknown field' ), { status: 422 } )
		);

		const error = await fetchReport< object >( 'orders/by-date', {}, { provider: 'auto' } ).catch(
			( e: unknown ) => e as object
		);

		expect( error ).toBeInstanceOf( Error );
		expect( error ).toMatchObject( { message: 'Unknown field', [ NO_RETRY ]: true } );
	} );

	it( 'marks a final error that a nonce replay throws', async () => {
		mockApiFetch
			.mockRejectedValueOnce(
				response( 403, async () => ( { code: 'rest_cookie_invalid_nonce', message: 'Expired.' } ) )
			)
			.mockRejectedValueOnce( { code: 'unknown_field', data: { status: 422 } } );

		const error = await fetchReport< object >( 'orders/by-date', {}, { provider: 'local' } ).catch(
			( e: unknown ) => e as object
		);

		expect( error ).toMatchObject( { code: 'unknown_field', [ NO_RETRY ]: true } );
	} );

	it.each( [
		[ 'without options', undefined, false ],
		[ 'with fields alone', { reportFields: [ 'orders_no' ] }, true ],
	] )( 'marks a request error %s: %s', async ( _, options, marked ) => {
		mockApiFetch.mockRejectedValue( wpError( 422, 'unknown_field' ) );

		const error = await fetchReport< object >( 'orders/by-date', {}, options ).catch(
			( e: unknown ) => e as object
		);

		expect( NO_RETRY in error ).toBe( marked );
	} );
} );
