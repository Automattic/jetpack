/**
 * Internal dependencies
 */
import { READY_SUMMARY, type ReportPageAdapter } from '../../components';

/**
 * What a reports page needs when its record says it all: no entity to wait on, and the open
 * section heading it, else its own label.
 */
export const recordAdapter: ReportPageAdapter = {
	useSummary: () => READY_SUMMARY,
	headerSlots: ( summary, { label, section } ) => ( {
		title: section?.label ?? section?.section.label ?? label,
	} ),
};
