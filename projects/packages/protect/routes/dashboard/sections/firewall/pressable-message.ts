import { __ } from '@wordpress/i18n';

/**
 * Why Jetpack's firewall is off on Pressable, worded as in My Jetpack.
 *
 * @return The message.
 */
export function getPressableFirewallMessage(): string {
	return __(
		'Jetpack’s firewall is off because your hosting provider already includes a built-in firewall with similar rules for your site.',
		'jetpack-protect-pkg'
	);
}
