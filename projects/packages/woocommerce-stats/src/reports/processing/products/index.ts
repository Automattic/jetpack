/**
 * Internal dependencies
 */
import { fetchReportProducts } from '../../api/report-products-fetch';
import { safeParseFloat, safeParseInt } from '../../utils/parsing';
import type { ReportMeta } from '../../fetch-report';
import type { Override } from '../../utils/types';

type ReportProductsResponse = Awaited< ReturnType< typeof fetchReportProducts > >;

// The summary and the rows share `total_quantity`.
const COUNT_FIELDS = [
	'orders_count',
	'product_id',
	'total_orders',
	'total_products',
	'total_quantity',
] as const;
const AMOUNT_FIELDS = [ 'product_net_revenue', 'total_revenue' ] as const;

type ProductsField = ( typeof COUNT_FIELDS )[ number ] | ( typeof AMOUNT_FIELDS )[ number ];

/** A field the serving source does not produce stays absent, so it never reads as 0. */
type Sanitized< TRow > = Override<
	TRow,
	{ [ Field in keyof TRow as Field extends ProductsField ? Field : never ]: number }
>;

function sanitizeProductsRow< TRow extends object >( row: TRow ): Sanitized< TRow > {
	const raw = row as Partial< Record< ProductsField, string > >;
	const figures: Partial< Record< ProductsField, number > > = {};

	for ( const field of COUNT_FIELDS ) {
		if ( raw[ field ] !== undefined ) {
			figures[ field ] = safeParseInt( raw[ field ] );
		}
	}
	for ( const field of AMOUNT_FIELDS ) {
		if ( raw[ field ] !== undefined ) {
			figures[ field ] = safeParseFloat( raw[ field ] );
		}
	}

	// Every figure the raw row carries is replaced by its parsed value.
	return { ...row, ...figures } as Sanitized< TRow >;
}

type SanitizedProductsResponse = {
	summary: Sanitized< ReportProductsResponse[ 'summary' ] >;
	data: Sanitized< ReportProductsResponse[ 'data' ][ number ] >[];
	meta?: ReportMeta;
};

export const sanitizeReportProductsResponse = (
	response: ReportProductsResponse
): SanitizedProductsResponse => {
	return {
		summary: sanitizeProductsRow( response.summary ),
		data: ( response.data || [] ).map( item => sanitizeProductsRow( item ) ),
		meta: response.meta,
	};
};
