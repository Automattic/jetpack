import type { PromoRenderProps } from '@jetpack-premium-analytics/widgets-toolkit';

/**
 * The Traffic card as `register_parsely_promos()` registers it and the server publishes it: the
 * copy, the call to action and the module that draws the content region.
 */
export const parselyTrafficPromo: PromoRenderProps[ 'promo' ] = {
	slug: 'parsely/traffic-upgrade',
	placement: 'section-footer',
	target: 'traffic',
	order: 10,
	eyebrow: 'The next step after Stats',
	title: 'You’ve outgrown counting.',
	description:
		'Grow with Parse.ly, the favorite analytics provider for professional brands and media companies. See which stories hold attention, not just which ones get clicks.',
	cta_label: 'Upgrade to Parse.ly',
	cta_url: 'https://dash.parsely.com/self-serve?utm_source=jetpack',
	cta_variant: 'primary',
	dismissible: true,
	snooze_days: 90,
	render_module: '@jetpack-premium-analytics/parsely-promo-card',
};
