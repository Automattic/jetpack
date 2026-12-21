import { formatNumber } from '@automattic/number-formatters';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { SubscribersFilter } from '../data/types';

type FilterField = {
	label: string;
	elements: Array< { label: string; value: SubscribersFilter } >;
};

/**
 * The list's filterable fields, keyed by DataViews field id, with the label of each filter value.
 *
 * @return Field labels and their filter values.
 */
export function getFilterLabels(): Record<
	'plan' | 'subscription_status' | 'source',
	FilterField
> {
	return {
		plan: {
			label: __( 'Subscription type', 'jetpack-newsletter' ),
			elements: [
				{ label: __( 'Paid', 'jetpack-newsletter' ), value: 'paid' },
				{ label: __( 'Comp', 'jetpack-newsletter' ), value: 'comp' },
				{ label: __( 'Free', 'jetpack-newsletter' ), value: 'free' },
			],
		},
		subscription_status: {
			label: __( 'Email subscription', 'jetpack-newsletter' ),
			elements: [
				{ label: __( 'Subscribed', 'jetpack-newsletter' ), value: 'email_subscriber' },
				{ label: __( 'Not subscribed', 'jetpack-newsletter' ), value: 'reader_subscriber' },
				{ label: __( 'Not confirmed', 'jetpack-newsletter' ), value: 'unconfirmed_subscriber' },
				{
					label: __( 'Not sending (any reason)', 'jetpack-newsletter' ),
					value: 'blocked_subscriber',
				},
			],
		},
		source: {
			label: __( 'Source', 'jetpack-newsletter' ),
			elements: [ { label: __( 'Imported', 'jetpack-newsletter' ), value: 'imported' } ],
		},
	};
}

/**
 * Describe one list filter the way the table's filter chip reads, e.g. "Subscription type is
 * Paid".
 *
 * @param filter - Filter value.
 * @return Description, or null for `all` and unknown values.
 */
export function describeFilter( filter: SubscribersFilter | string ): string | null {
	for ( const field of Object.values( getFilterLabels() ) ) {
		const element = field.elements.find( ( { value } ) => value === filter );
		if ( element ) {
			return sprintf(
				// translators: %1$s: field name, e.g. "Subscription type". %2$s: value, e.g. "Paid".
				__( '%1$s is %2$s', 'jetpack-newsletter' ),
				field.label,
				element.label
			);
		}
	}
	return null;
}

/**
 * The lines of the confirm dialog's "Everyone who matches" box: the search, then each filter.
 *
 * @param filters - Active filters.
 * @param search  - Search term, or an empty string.
 * @return One line per condition.
 */
export function describeScope(
	filters: Array< SubscribersFilter | string >,
	search: string
): string[] {
	const parts: string[] = [];
	if ( search.trim() ) {
		parts.push(
			sprintf(
				// translators: %s: the search term.
				__( 'Name or email contains “%s”', 'jetpack-newsletter' ),
				search.trim()
			)
		);
	}
	filters.forEach( filter => {
		const label = describeFilter( filter );
		if ( label ) {
			parts.push( label );
		}
	} );
	return parts;
}

/**
 * The warning shown when "Remove all" is chosen while a search or filter is on. One whole
 * sentence per case, so translators are not handed fragments to splice.
 *
 * @param filters - Active filters.
 * @param search  - Search term, or an empty string.
 * @param count   - Number of subscribers that match.
 * @return Localized sentence.
 */
export function describeNarrowing(
	filters: Array< SubscribersFilter | string >,
	search: string,
	count: number
): string {
	const hasFilter = filters.some( filter => filter !== 'all' );
	const hasSearch = !! search.trim();
	const n = formatNumber( count );
	if ( hasFilter && hasSearch ) {
		return sprintf(
			// translators: %s: number of matching subscribers.
			_n(
				'This removes everyone on your list, not only the %s that matches your search and filter.',
				'This removes everyone on your list, not only the %s that match your search and filter.',
				count,
				'jetpack-newsletter'
			),
			n
		);
	}
	if ( hasSearch ) {
		return sprintf(
			// translators: %s: number of matching subscribers.
			_n(
				'This removes everyone on your list, not only the %s that matches your search.',
				'This removes everyone on your list, not only the %s that match your search.',
				count,
				'jetpack-newsletter'
			),
			n
		);
	}
	return sprintf(
		// translators: %s: number of matching subscribers.
		_n(
			'This removes everyone on your list, not only the %s that matches your filter.',
			'This removes everyone on your list, not only the %s that match your filter.',
			count,
			'jetpack-newsletter'
		),
		n
	);
}

/**
 * Whether a search or filter narrows the list.
 *
 * @param filters - Active filters.
 * @param search  - Search term, or an empty string.
 * @return True when the list shows fewer than everyone.
 */
export function isNarrowed(
	filters: Array< SubscribersFilter | string >,
	search: string
): boolean {
	return !! search.trim() || filters.some( filter => filter !== 'all' );
}

/**
 * Whether every row on the page is selected, which "Select all N" depends on.
 *
 * @param pageIds   - Row ids on this page.
 * @param selection - Selected row ids.
 * @return True when the page has rows and all of them are selected.
 */
export function isPageSelected( pageIds: string[], selection: string[] ): boolean {
	return pageIds.length > 0 && pageIds.every( id => selection.includes( id ) );
}

/**
 * Whether what the user typed in "Type N to confirm" is the count, either plain or the way the
 * dialog displays it (with the locale's thousands separators).
 *
 * @param typed - Raw input.
 * @param total - The count to confirm.
 * @return True when the input matches.
 */
export function isTypedCountConfirmed( typed: string, total: number ): boolean {
	const value = typed.trim();
	return value === String( total ) || value === formatNumber( total );
}
