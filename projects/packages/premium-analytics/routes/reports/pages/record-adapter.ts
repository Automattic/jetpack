/**
 * Internal dependencies
 */
import type { ReportPageAdapter } from '../../components';

/**
 * What a reports page needs when its record says it all: the open section heading it, else its
 * own label.
 */
export const recordAdapter: ReportPageAdapter = {
	headerSlots: ( summary, { label, section } ) => ( {
		title: section?.label ?? section?.section.label ?? label,
	} ),
};
