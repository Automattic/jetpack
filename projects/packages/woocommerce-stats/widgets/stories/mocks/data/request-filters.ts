/**
 * The values a request filters one key by. `addQueryArgs` flattens `filters` into bracketed keys
 * such as `filters[0][value][1]`, so the filter's key and its values are matched by index.
 * The filter's `compare` operator is not read: a single value and an `IN` list read alike.
 *
 * @param {URLSearchParams} query     - The request's query params.
 * @param {string}          filterKey - The filter key, such as `product_type`.
 * @return {string[]} The requested values, empty when the request has no such filter.
 */
export function requestedFilterValues( query: URLSearchParams, filterKey: string ): string[] {
	const filterIndexes = [ ...query ]
		.filter( ( [ name, value ] ) => /^filters\[\d+\]\[key\]$/.test( name ) && value === filterKey )
		.map( ( [ name ] ) => name.match( /\d+/ )?.[ 0 ] );

	return [ ...query ]
		.filter( ( [ name ] ) =>
			filterIndexes.some( index =>
				new RegExp( `^filters\\[${ index }\\]\\[value\\](\\[\\d+\\])?$` ).test( name )
			)
		)
		.map( ( [ , value ] ) => value );
}
