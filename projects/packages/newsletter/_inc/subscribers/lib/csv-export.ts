import { recordTracksEvent } from './tracks';
import type { JetpackBlogId } from './site';
import type { SubscribersExportQuery } from '../data/types';

/**
 * Build the WP.com CSV export URL for a blog, carrying the table's filters, search and sort so the
 * file holds the rows the table shows, in the same order.
 *
 * @param blogId          - WP.com blog id (coerced to a positive integer before injection).
 * @param query           - The table's current filters, search and sort.
 * @param query.filters   - Filter values, combined with AND.
 * @param query.search    - Search term, or an empty string.
 * @param query.sort      - Sort field.
 * @param query.sortOrder - Sort direction.
 * @return Absolute URL, or null when the id can't be coerced to a positive integer.
 */
export function getCsvDownloadUrl(
	blogId: JetpackBlogId,
	{ filters, search, sort, sortOrder }: SubscribersExportQuery
): string | null {
	const safeId = Math.trunc( Number( blogId ) );
	if ( ! Number.isFinite( safeId ) || safeId <= 0 ) {
		return null;
	}
	const params = new URLSearchParams( {
		page: 'subscribers',
		blog: String( safeId ),
		blog_subscribers: 'csv',
		type: 'all',
		sort,
		sort_order: sortOrder,
	} );
	// WP.com reads `filters[]` as an array, the same shape the subscriber list endpoint takes.
	filters.forEach( filter => params.append( 'filters[]', filter ) );
	if ( search ) {
		params.set( 'search', search );
	}
	return `https://dashboard.wordpress.com/wp-admin/index.php?${ params.toString() }`;
}

/**
 * Record a CSV download.
 *
 * @param query         - The filters and search the file was built from.
 * @param query.filters - Filter values.
 * @param query.search  - Search term, or an empty string.
 * @param source        - Where the download started, when not the More menu.
 */
export function recordCsvDownload(
	{ filters, search }: SubscribersExportQuery,
	source?: string
): void {
	recordTracksEvent( 'jetpack_subscribers_export_downloaded', {
		filters: filters.join( ',' ) || 'all',
		has_search: search ? 1 : 0,
		...( source ? { source } : {} ),
	} );
}
