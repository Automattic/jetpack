/**
 * External dependencies
 */
import { parseSiteDateTime, type DateRange } from '@jetpack-premium-analytics/datetime';
import { formatDate } from '@jetpack-premium-analytics/formatters';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Glyph size of the header's visual slot when the entity has no image to show there.
 */
export const DETAIL_HEADER_GLYPH_SIZE = 28;

/**
 * Formats a resource's publish date for the header, in the site timezone —
 * the one the Stats data below reports in, so the sentence and the date pills
 * agree on the day for every visitor.
 *
 * @param publishedDate - The publish date as the summary carries it.
 * @return The formatted date, or undefined when there is none to format.
 */
export function formatPublishedDate( publishedDate: string | undefined ): string | undefined {
	const parsed = parseSiteDateTime( publishedDate );

	return parsed ? formatDate( parsed, 'compact' ) : undefined;
}

/**
 * States when an entry was published, naming its kind.
 *
 * @param label         - The kind, translated: "Post", "Page", "Product".
 * @param publishedDate - The publish date as the summary carries it.
 * @return The sentence, or undefined without a date to state.
 */
export function publishedSentence(
	label: string,
	publishedDate: string | undefined
): string | undefined {
	const formattedDate = formatPublishedDate( publishedDate );

	return formattedDate
		? sprintf(
				/* translators: %1$s: "Post", "Page" or "Product". %2$s: the publish date, e.g. "Aug 19, 2025". */
				__( '%1$s published on %2$s.', 'jetpack-premium-analytics-pkg' ),
				label,
				formattedDate
			)
		: undefined;
}

/**
 * Both bounds of a range as the header writes them.
 *
 * @param range - The range.
 * @return The two dates, or undefined when either is missing or unparseable.
 */
function formatBounds( range: DateRange | undefined ): [ string, string ] | undefined {
	// Doubles as the validity check: an unparseable bound would otherwise reach
	// `formatDate` and render as "Invalid date".
	const from = parseSiteDateTime( range?.from );
	const to = parseSiteDateTime( range?.to );

	return from && to ? [ formatDate( from, 'compact' ), formatDate( to, 'compact' ) ] : undefined;
}

/**
 * States the window every widget below the header reflects.
 *
 * @param range - The committed report date range. Both bounds render in the
 *              reporting timezone, so a browser-local `Date` names the previous
 *              day west of the site.
 * @return The sentence, or undefined when either bound is missing or unparseable.
 */
export function performanceSentence( range: DateRange | undefined ): string | undefined {
	const bounds = formatBounds( range );

	return (
		bounds &&
		sprintf(
			/* translators: %1$s and %2$s: the report range bounds, e.g. "Jul 9, 2026". */
			__( 'Performance from %1$s to %2$s', 'jetpack-premium-analytics-pkg' ),
			...bounds
		)
	);
}

/**
 * States the window a page's chart draws, apart from the all-time figures around it.
 *
 * @param range - The window the chart covers.
 * @return The sentence, or undefined when either bound is missing or unparseable.
 */
export function chartWindowSentence( range: DateRange | undefined ): string | undefined {
	const bounds = formatBounds( range );
	if ( ! bounds ) {
		return undefined;
	}

	const [ first, last ] = bounds;

	return first === last
		? sprintf(
				/* translators: %s: the one day the chart covers, e.g. "Jul 9, 2026". */
				__( 'The chart covers %s; the totals are all-time.', 'jetpack-premium-analytics-pkg' ),
				first
			)
		: sprintf(
				/* translators: %1$s and %2$s: the first and last day the chart covers, e.g. "Jul 9, 2026". */
				__(
					'The chart covers %1$s to %2$s; the totals are all-time.',
					'jetpack-premium-analytics-pkg'
				),
				first,
				last
			);
}
