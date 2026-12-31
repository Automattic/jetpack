/**
 * Internal dependencies
 */
import { turnSettingOff } from './settings-route';

const ENABLED_SETTING = 'jetpack_premium_analytics_enabled';

/**
 * Switch the dashboard off for the site, the same option the classic Stats invitation switches on.
 * The caller navigates away once it resolves.
 *
 * @return The updated settings.
 */
export function disableDashboard() {
	return turnSettingOff( ENABLED_SETTING );
}
