/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { fetchReport, fetchReportWithMeta, getReportRefusal } from '../fetch-report';
import type { ReportRequestOptions, ReportRequestParams } from '../fetch-report';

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

	it.each< [ string, ReportRequestOptions, string, ReportRequestParams? ] >( [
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
	] )( 'sends %s', async ( _, options, query, params = { from: '2026-06-01' } ) => {
		mockApiFetch.mockResolvedValue( response( 200, async () => ( { data: [] } ) ) );

		await fetchReport( 'orders/by-date', params, options );

		expect( requestedQuery() ).toBe( query );
	} );

	// The server's errors are `WP_Error` bodies, which `toError` gives the response status.
	const wpError = ( status: number, code: string ) =>
		response( status, async () => ( { code, message: code, data: { status } } ) );

	it.each( [
		{ label: 'a request error', thrown: wpError( 422, 'unknown_field' ), retried: false },
		{ label: 'contract_violation', thrown: wpError( 502, 'contract_violation' ), retried: false },
		{ label: 'local_unavailable', thrown: wpError( 503, 'local_unavailable' ), retried: false },
		{ label: 'needs_connection', thrown: wpError( 503, 'needs_connection' ), retried: false },
		{ label: 'a timeout', thrown: wpError( 408, 'request_timeout' ), retried: true },
		{ label: 'a rate limit', thrown: wpError( 429, 'too_many_requests' ), retried: true },
		{ label: 'a core 503', thrown: wpError( 503, 'service_unavailable' ), retried: true },
		{
			label: 'a WordPress.com 503',
			thrown: wpError( 503, 'woocommerce_analytics_tables_not_ready' ),
			retried: true,
		},
		{ label: 'a 422 with a bare body', thrown: response( 422, async () => [] ), retried: false },
		{
			label: 'a middleware 422',
			thrown: { code: 'unknown_field', response: { status: 422 } },
			retried: false,
		},
		{ label: 'a network error', thrown: new TypeError( 'Failed to fetch' ), retried: true },
	] )( 'retries $label: $retried', async ( { thrown, retried } ) => {
		mockApiFetch.mockRejectedValue( thrown );

		const error = await fetchReport< object >( 'orders/by-date', {}, { provider: 'auto' } ).catch(
			( e: unknown ) => e as object
		);

		expect( NO_RETRY in error ).toBe( ! retried );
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
		[ 'without options', false, undefined ],
		[ 'with fields alone', true, { reportFields: [ 'orders_no' ] } ],
	] )( 'marks a request error %s: %s', async ( _, marked, options ) => {
		mockApiFetch.mockRejectedValue( wpError( 422, 'unknown_field' ) );

		const error = await fetchReport< object >( 'orders/by-date', {}, options ).catch(
			( e: unknown ) => e as object
		);

		expect( NO_RETRY in error ).toBe( marked );
	} );
} );

describe( 'fetchReportWithMeta', () => {
	it( 'reads the provider and contract headers, and the fields the source does not serve', async () => {
		mockApiFetch.mockResolvedValue( {
			...response( 200, async () => ( { summary: {}, unsupported_fields: [ 'total_items', 3 ] } ) ),
			headers: {
				get: ( name: string ) =>
					( {
						'X-Jetpack-Report-Provider': 'local',
						'X-Jetpack-Report-Contract': 'orders.by_date@1',
					} )[ name ] ?? null,
			},
		} );

		await expect( fetchReportWithMeta( 'orders/by-date' ) ).resolves.toEqual( {
			body: { summary: {}, unsupported_fields: [ 'total_items', 3 ] },
			meta: {
				provider: 'local',
				contract: 'orders.by_date@1',
				unsupportedFields: [ 'total_items' ],
			},
		} );
	} );

	it( 'reads no source from data a middleware already parsed', async () => {
		mockApiFetch.mockResolvedValue( { summary: {} } );

		await expect( fetchReportWithMeta( 'orders/by-date' ) ).resolves.toEqual( {
			body: { summary: {} },
			meta: { provider: null, contract: null, unsupportedFields: [] },
		} );
	} );
} );

describe( 'getReportRefusal', () => {
	it.each( [
		[ 'needs_connection', undefined, 'needs-connection' ],
		[ 'no_connection', 'connection', 'needs-connection' ],
		[ 'unsupported_fields', undefined, 'unsupported' ],
		[ 'unsupported_parameter', undefined, 'unsupported' ],
		[ 'unsupported_provider', undefined, 'unsupported' ],
		[ 'local_unavailable', undefined, null ],
		[ 'unknown_field', undefined, null ],
		[ 'contract_violation', undefined, null ],
	] )( '%s, refusal %s: %s', ( code, refusal, expected ) => {
		expect( getReportRefusal( { code, data: { status: 422, refusal } } ) ).toBe( expected );
	} );
} );
