import type { Promo } from '@jetpack-premium-analytics/data';

/**
 * A promo payload as `Promo::to_array()` publishes it, with every field the client reads.
 *
 * @param overrides - The fields to change.
 * @return The payload.
 */
export const makePromo = ( overrides: Partial< Promo > = {} ): Promo => ( {
	slug: 'acme/offer',
	placement: 'settings',
	target: null,
	order: 10,
	title: 'Grow with Acme',
	title_icon: null,
	description: 'Reach more readers.',
	cta_label: 'Try Acme',
	cta_url: 'https://example.com/acme',
	cta_variant: 'primary',
	dismissible: true,
	snooze_days: 90,
	render_module: null,
	...overrides,
} );
