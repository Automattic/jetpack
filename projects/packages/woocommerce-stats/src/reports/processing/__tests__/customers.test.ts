/**
 * Internal dependencies
 */
import { sanitizeReportCustomersResponse } from '../customers';

const bounds = {
	date_start: '2026-10-01T00:00:00+00:00',
	date_end: '2026-10-31T23:59:59+00:00',
};

describe( 'sanitizeReportCustomersResponse', () => {
	it( 'parses the figures the source sent, leaves the others absent, and keeps the source meta', () => {
		const meta = {
			provider: 'local',
			contract: 'customers.new_returning@1',
			unsupportedFields: [ 'new_customer_refunds' ],
		};

		const { summary, meta: sanitizedMeta } = sanitizeReportCustomersResponse( {
			summary: { ...bounds, new_customer_sales: '150.5', returning_customer_orders: '0' },
			data: [],
			meta,
		} );

		expect( summary ).toEqual( {
			...bounds,
			new_customer_sales: 150.5,
			returning_customer_orders: 0,
		} );
		expect( sanitizedMeta ).toBe( meta );
	} );
} );
