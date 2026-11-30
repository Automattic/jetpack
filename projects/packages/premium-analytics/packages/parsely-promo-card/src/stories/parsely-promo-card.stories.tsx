/**
 * External dependencies
 */
import { PromoCard } from '@jetpack-premium-analytics/widgets-toolkit';
/**
 * Internal dependencies
 */
import ParselyPromoCard from '../index';
import type { Promo } from '@jetpack-premium-analytics/data';
import type { Meta, StoryObj } from '@storybook/react';

const promo: Promo = {
	slug: 'parsely/section-upgrade',
	placement: 'section-footer',
	target: 'traffic',
	order: 10,
	title: 'Parse.ly',
	description:
		'Grow with Parse.ly, the favorite analytics provider for professional brands and media companies. See which stories hold attention, not just which ones get clicks.',
	cta_label: 'Upgrade to Parse.ly',
	cta_url: 'https://dash.parsely.com/self-serve?utm_source=jetpack',
	cta_variant: 'primary',
	dismissible: true,
	snooze_days: 90,
	render_module: '@jetpack-premium-analytics/parsely-promo-card',
};

const resolveThisModule = () => Promise.resolve( { default: ParselyPromoCard } );

const noop = () => {};

const meta: Meta< typeof ParselyPromoCard > = {
	title: 'Packages/Premium Analytics/Promos/Parsely Promo Card',
	component: ParselyPromoCard,
	tags: [ 'autodocs' ],
	parameters: {
		docs: {
			description: {
				component:
					'The content region of the Upgrade to Parse.ly card: what Parse.ly measures that Stats does not, and where to buy it. The promo slot draws the frame, the title and the dismiss control around it.',
			},
		},
	},
};

export default meta;

type Story = StoryObj< typeof ParselyPromoCard >;

/**
 * The content region on its own, as the promo slot hands it the promo and the click recorder.
 */
export const Default: Story = {
	args: { promo, trackClick: noop },
};

/**
 * The same region inside the promo card, which is how a reader meets it at the foot of a section.
 */
export const InPromoCard: StoryObj< typeof PromoCard > = {
	render: () => <PromoCard promo={ promo } resolveModule={ resolveThisModule } />,
};
