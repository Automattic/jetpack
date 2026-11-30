/**
 * External dependencies
 */
import { PromoCard } from '@jetpack-premium-analytics/widgets-toolkit';
/**
 * Internal dependencies
 */
import { parselyTrafficPromo as promo } from '../../../../tests/js/promo-test-utils';
import ParselyPromoCard from '../index';
import type { Meta, StoryObj } from '@storybook/react';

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
