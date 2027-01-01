import { __, _x } from '@wordpress/i18n';

export const GOODREADS_DEFAULT_TITLE = __( 'My Bookshelf', 'jetpack' );

export const GOODREADS_ALLOWED_HOSTS = [ 'goodreads.com' ];

export const GOODREADS_SHELF_OPTIONS = [
	{
		label: _x( 'Read', 'perfect participle - eg. I read a book yesterday.', 'jetpack' ),
		value: 'read',
	},
	{ label: __( 'Currently reading', 'jetpack' ), value: 'currently-reading' },
	{
		label: _x( 'To read', 'future participle - eg. I have this to read tomorrow.', 'jetpack' ),
		value: 'to-read',
	},
];

export const GOODREADS_SORT_OPTIONS = [
	{ label: 'ASIN', value: 'asin' },
	{ label: _x( 'Author', 'noun', 'jetpack' ), value: 'author' },
	{ label: __( 'Average rating', 'jetpack' ), value: 'avg_rating' },
	{ label: _x( 'Comments', 'noun', 'jetpack' ), value: 'comments' },
	{ label: _x( 'Cover', 'noun - ie. book cover', 'jetpack' ), value: 'cover' },
	{ label: __( 'Date added', 'jetpack' ), value: 'date_added' },
	{ label: __( 'Date published', 'jetpack' ), value: 'date_pub' },
	{ label: __( 'Date read', 'jetpack' ), value: 'date_read' },
	{ label: __( 'Date started', 'jetpack' ), value: 'date_started' },
	{ label: __( 'Dated updated', 'jetpack' ), value: 'date_updated' },
	{ label: _x( 'Format', 'noun', 'jetpack' ), value: 'format' },
	{ label: 'ISBN', value: 'isbn' },
	{ label: 'ISBN-13', value: 'isbn13' },
	{ label: _x( 'Notes', 'noun', 'jetpack' ), value: 'notes' },
	{ label: __( 'Number of pages', 'jetpack' ), value: 'num_pages' },
	{ label: __( 'Number of ratings', 'jetpack' ), value: 'num_ratings' },
	{
		label: _x( 'Owned', 'possessive - eg. I owned this book for a year', 'jetpack' ),
		value: 'owned',
	},
	{ label: _x( 'Position', 'noun', 'jetpack' ), value: 'position' },
	{ label: __( 'Random', 'jetpack', 'jetpack' ), value: 'random' },
	{ label: _x( 'Rating', 'noun', 'jetpack' ), value: 'rating' },
	{ label: __( 'Read count', 'jetpack' ), value: 'read_count' },
	{ label: _x( 'Review', 'noun', 'jetpack' ), value: 'review' },
	{ label: _x( 'Shelves', 'noun', 'jetpack' ), value: 'shelves' },
	{ label: _x( 'Title', 'noun', 'jetpack' ), value: 'title' },
	{ label: _x( 'Votes', 'noun', 'jetpack' ), value: 'votes' },
	{ label: __( 'Year published', 'jetpack' ), value: 'year_pub' },
];

export const GOODREADS_ORDER_OPTIONS = [
	{ label: __( 'Ascending', 'jetpack' ), value: 'a' },
	{ label: __( 'Descending', 'jetpack' ), value: 'd' },
];

// The server only enqueues widget script URLs matching exactly what this function
// can produce: host, endpoint path shape, and the per-endpoint query parameters are
// all allowlisted by get_validated_script_url() in render.php. Any change to the
// URLs built here (new query params, different host or path) must update that
// validator in the same change, or the front end will silently stop loading the widget.
export function createGoodreadsEmbedLink( { attributes } ) {
	const {
		bookNumber,
		customTitle = GOODREADS_DEFAULT_TITLE,
		goodreadsId,
		orderOption,
		shelfOption,
		showAuthor,
		showCover,
		showRating,
		showReview,
		showTags,
		showTitle,
		sortOption,
		style,
		widgetId,
	} = attributes;

	if ( ! goodreadsId ) {
		return;
	}

	// Goodreads accepts literal slashes in widget titles, but returns a 404 when
	// they are percent-encoded. Encode each title segment independently so other
	// URL delimiters cannot change the path, query, or fragment.
	const encodedTitle = ( customTitle || GOODREADS_DEFAULT_TITLE )
		.split( '/' )
		.map( titleSegment => encodeURIComponent( titleSegment ) )
		.join( '/' );

	let link = `https://www.goodreads.com/review/custom_widget/${ goodreadsId }.${ encodedTitle }?num_books=${ bookNumber }&order=${ orderOption }&shelf=${ shelfOption }&show_author=${
		showAuthor ? 1 : 0
	}&show_cover=${ showCover ? 1 : 0 }&show_rating=${ showRating ? 1 : 0 }&show_review=${
		showReview ? 1 : 0
	}&show_tags=${ showTags ? 1 : 0 }&show_title=${
		showTitle ? 1 : 0
	}&sort=${ sortOption }&widget_id=${ widgetId }`;

	if ( style === 'grid' ) {
		link = `https://www.goodreads.com/review/grid_widget/${ goodreadsId }.${ encodedTitle }?cover_size=medium&num_books=${ bookNumber }&order=${ orderOption }&shelf=${ shelfOption }&sort=${ sortOption }&widget_id=${ widgetId }`;
	}

	return link;
}

/**
 * Get a link to the shelf represented by a validated widget URL.
 *
 * @param {string} widgetUrl - The Goodreads widget URL.
 * @return {string} The Goodreads shelf link, or an empty string.
 */
export function getGoodreadsShelfLink( widgetUrl ) {
	try {
		const url = new URL( widgetUrl );
		const match = decodeURIComponent( url.pathname ).match(
			/^\/review\/(?:custom|grid)_widget\/(\d+)\./
		);
		if ( url.origin !== 'https://www.goodreads.com' || ! match ) {
			return '';
		}

		const shelf = new URL( `https://www.goodreads.com/review/list/${ match[ 1 ] }` );
		if ( url.searchParams.has( 'shelf' ) ) {
			shelf.searchParams.set( 'shelf', url.searchParams.get( 'shelf' ) );
		}
		return shelf.href;
	} catch {
		return '';
	}
}
