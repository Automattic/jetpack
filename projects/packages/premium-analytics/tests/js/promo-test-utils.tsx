/**
 * Shared promo payloads and the `ButtonLink` replacement the promo suites render links through.
 *
 * Grouped suites share one instance, so each sets in its own `beforeEach` what it reads.
 */
import type { Promo } from '@jetpack-premium-analytics/data';
import type { ComponentProps } from 'react';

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
	description: 'Reach more readers.',
	cta_label: 'Try Acme',
	cta_url: 'https://example.com/acme',
	cta_variant: 'primary',
	dismissible: true,
	snooze_days: 90,
	render_module: null,
	...overrides,
} );

/**
 * The Traffic card as `register_parsely_promos()` registers it and the server publishes it: the
 * copy, the call to action and the module that draws the content region.
 */
export const parselyTrafficPromo = makePromo( {
	slug: 'parsely/traffic-upgrade',
	placement: 'section-footer',
	target: 'traffic',
	title: 'You’ve outgrown counting.',
	description:
		'Grow with Parse.ly, the favorite analytics provider for professional brands and media companies. See which stories hold attention, not just which ones get clicks.',
	cta_label: 'Upgrade to Parse.ly',
	cta_url: 'https://dash.parsely.com/self-serve?utm_source=jetpack',
	render_module: '@jetpack-premium-analytics/parsely-promo-card',
} );

export const mockPromoExternals = {
	ButtonLink: ( {
		variant,
		openInNewTab,
		children,
		...props
	}: ComponentProps< 'a' > & { variant: string; openInNewTab?: boolean } ) => (
		<a
			data-variant={ variant }
			data-opens-in-new-tab={ openInNewTab ? 'true' : undefined }
			target={ openInNewTab ? '_blank' : undefined }
			{ ...props }
		>
			{ children }
		</a>
	),
};
