import '../css/admin-style.scss';
import { StrictMode } from 'react';
import * as WPElement from '@wordpress/element';
import ModernApp from '$layout/modern/modern-app';
import { waitForSlots } from '$lib/modern/mode';

/**
 * Render the modern app once the chassis has created its slots.
 *
 * The root lives in the Settings slot and portals the sub-page and the top notice
 * into the other chassis mounts, so one provider tree spans them all and Settings is never remounted.
 */
async function renderModern() {
	const slots = await waitForSlots();

	// StrictMode must be the root element to re-run mount effects in development in React 19.
	// See https://react.dev/reference/react/StrictMode#enabling-strict-mode-for-a-part-of-the-app
	WPElement.createRoot( slots.settings ).render(
		<StrictMode>
			<ModernApp subpageSlot={ slots.subpage } topNoticeSlot={ slots.topNotice } />
		</StrictMode>
	);
}

renderModern();
