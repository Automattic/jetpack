/**
 * Internal dependencies
 */
import { turnSettingOff } from './settings-route';

export const AI_TAB_OPTION = 'jetpack_premium_analytics_ai_tab';

/**
 * Turn the site's AI tab off.
 *
 * @return The updated settings.
 */
export function turnOffAiTab() {
	return turnSettingOff( AI_TAB_OPTION );
}
