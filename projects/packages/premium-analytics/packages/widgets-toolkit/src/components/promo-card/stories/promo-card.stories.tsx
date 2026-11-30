import { Stack, Text } from '@jetpack-premium-analytics/externals';
import { PromoCard } from '../promo-card';
import { PromoCta } from '../promo-cta';
import type { PromoRenderProps } from '../types';
import type { Promo } from '@jetpack-premium-analytics/data';
import type { Meta, StoryObj } from '@storybook/react';
import type { JSX } from 'react';

const basePromo: Promo = {
	slug: 'storybook/offer',
	placement: 'settings',
	target: null,
	order: 10,
	title: 'Grow your audience with Acme',
	description: 'Turn readers into subscribers with tools that work alongside your dashboard.',
	cta_label: 'Try Acme',
	cta_url: 'https://example.com/acme',
	cta_variant: 'primary',
	dismissible: false,
	snooze_days: 90,
	render_module: null,
};

const meta: Meta< typeof PromoCard > = {
	title: 'Packages/Premium Analytics/Widgets Toolkit/Components/PromoCard',
	component: PromoCard,
	tags: [ 'autodocs' ],
	parameters: {
		docs: {
			description: {
				component:
					'A promo drawn as a card: the frame, the title, the close control when it is dismissible, and the registered description and call to action. A promo that names a render module keeps the frame and the close control, and the module draws the content region.',
			},
		},
	},
};

export default meta;

type Story = StoryObj< typeof PromoCard >;

export const Default: Story = {
	args: { promo: basePromo },
};

export const Outlined: Story = {
	args: {
		promo: {
			...basePromo,
			slug: 'storybook/outlined',
			cta_variant: 'secondary',
		},
	},
};

export const Dismissible: Story = {
	args: {
		promo: {
			...basePromo,
			slug: 'storybook/dismissible',
			dismissible: true,
		},
	},
};

/**
 * A module drawing the content region in place of the promo's copy: a reading of its own, with the
 * card's call to action under it.
 *
 * @param props            - The props the card hands the module.
 * @param props.promo      - The promo the card draws.
 * @param props.trackClick - Records a click under the label of what was clicked.
 * @return The content region.
 */
function AudienceModule( { promo, trackClick }: PromoRenderProps ): JSX.Element {
	return (
		<Stack direction="column" gap="md" align="flex-start">
			<Text variant="heading-lg">4,812 readers</Text>
			<Text variant="body-md">1,204 of them came back more than once this month.</Text>
			<PromoCta
				href={ promo.cta_url }
				label={ promo.cta_label }
				variant={ promo.cta_variant }
				trackClick={ () => trackClick( 'module-cta' ) }
			/>
		</Stack>
	);
}

export const WithRenderModule: Story = {
	args: {
		promo: {
			...basePromo,
			slug: 'storybook/render-module',
			dismissible: true,
			render_module: 'storybook/promo-card-module',
		},
		resolveModule: () => Promise.resolve( { default: AudienceModule } ),
	},
};
