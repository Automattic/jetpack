/**
 * Internal dependencies
 */
import { recordAdapter } from '../record-adapter';
import { postsHeaderActions } from './header-actions';
import type { ReportPageAdapter } from '../../../components';

export const postsAdapter: ReportPageAdapter = {
	...recordAdapter,
	headerActions: postsHeaderActions,
};
