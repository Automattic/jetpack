/**
 * External dependencies
 */
import {
	ReportScopeProvider,
	reportScopeFromControlsPolicy,
	type LockableInterval,
	type ReportControlsPolicy,
} from '@jetpack-premium-analytics/data';
import { reportingTimeZone } from '@jetpack-premium-analytics/datetime';
import { Stack } from '@jetpack-premium-analytics/externals';
import { useMemo } from '@wordpress/element';
// eslint-disable-next-line no-restricted-imports -- Story only: no product bundle imports this file.
import { useEnableWpCompatOverlaySlot } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import { applyFixtureSiteSettings } from '../../../../../../packages/widgets-toolkit/src/stories/fixture-site';
import { buildControlFields } from '../../../controls';
import { SinglePageLayout } from '../single-page-layout';
import styles from './report-controls-policy.stories.module.scss';
import layoutStyles from './single-page-layout.stories.module.scss';
import { useStoryWindow } from './story-window';
import type { Meta, StoryObj } from '@storybook/react';

applyFixtureSiteSettings();

type ReportControlsPolicyStoryArgs = {
	periodDays: number;
	periodUpsellDescription: string;
	upgradeUrl: string;
	supportUrl: string;
	intervalLocked: LockableInterval[];
	comparison: boolean;
};

/**
 * A report page whose controls follow the policy in the story's controls.
 *
 * @param {ReportControlsPolicyStoryArgs} props - The policy's values, one per control.
 * @return The page, with the policy beside what the report scope takes from it.
 */
function ReportControlsPolicyStory( {
	periodDays,
	periodUpsellDescription,
	upgradeUrl,
	supportUrl,
	intervalLocked,
	comparison,
}: ReportControlsPolicyStoryArgs ) {
	// Storybook has no `wp.components` global, so the menu would open under the pinned header.
	useEnableWpCompatOverlaySlot();

	const timeZone = reportingTimeZone();
	const { data, onChange } = useStoryWindow( { preset: 'last-7-days' } );
	const controls = useMemo( () => buildControlFields( null ), [] );
	const policy = useMemo< ReportControlsPolicy >(
		() => ( {
			...( periodDays > 0 && {
				period: {
					days: periodDays,
					upsell: periodUpsellDescription
						? { description: periodUpsellDescription, supportUrl, upgradeUrl }
						: undefined,
				},
			} ),
			...( intervalLocked.length > 0 && { interval: { locked: intervalLocked } } ),
			...( ! comparison && { comparison: false as const } ),
		} ),
		[ periodDays, periodUpsellDescription, upgradeUrl, supportUrl, intervalLocked, comparison ]
	);
	const reportScope = useMemo(
		() => reportScopeFromControlsPolicy( policy, timeZone ),
		[ policy, timeZone ]
	);

	return (
		<ReportScopeProvider { ...reportScope }>
			<div className={ layoutStyles.frame }>
				<SinglePageLayout
					header={ { visual: undefined, title: 'Order attribution', subTitle: undefined } }
					controls={ controls as never }
					data={ data }
					onChange={ onChange }
				>
					<Stack direction="row" align="start" gap="lg">
						<pre className={ styles.json }>{ JSON.stringify( { policy }, null, 2 ) }</pre>
						<pre className={ styles.json }>
							{ JSON.stringify( { reportScope, reportParams: data.reportParams }, null, 2 ) }
						</pre>
					</Stack>
				</SinglePageLayout>
			</div>
		</ReportScopeProvider>
	);
}

const meta: Meta< typeof ReportControlsPolicyStory > = {
	title: 'Packages/Premium Analytics/Routes/Components/Report Page/Report controls policy',
	component: ReportControlsPolicyStory,
	parameters: {
		docs: {
			description: {
				component:
					'A report page under a controls policy, which names a limit per control: the ' +
					'period, the interval and the comparison. `reportScopeFromControlsPolicy()` turns ' +
					'it into what the report scope carries, and the controls read it from there. This ' +
					'page draws no interval control, so its locked intervals show in the scope only.',
			},
		},
	},
	args: {
		periodDays: 30,
		periodUpsellDescription:
			'See more than the last 30 days of this report. <link>Learn more</link>',
		upgradeUrl: 'https://example.com/plans',
		supportUrl: 'https://example.com/support',
		intervalLocked: [],
		comparison: false,
	},
	argTypes: {
		periodDays: {
			control: { type: 'radio', labels: { 0: 'No limit' } },
			options: [ 0, 7, 30, 90, 365 ],
			description: '`period.days`: how many days back the page may show, today included.',
		},
		periodUpsellDescription: {
			description:
				'`period.upsell.description`: the sentence beside the locked periods, where `<link>` wraps the support link. Blank renders no notice.',
		},
		upgradeUrl: {
			description:
				'`period.upsell.upgradeUrl`: where the Upgrade button leads. Blank omits the button.',
		},
		supportUrl: {
			description:
				'`period.upsell.supportUrl`: where the support link leads. Blank omits the link.',
		},
		intervalLocked: {
			control: { type: 'inline-check' },
			options: [ 'week', 'month', 'quarter', 'year' ],
			description: '`interval.locked`: the intervals the page locks.',
		},
		comparison: {
			description: '`comparison`: off declares `false`, which withdraws the comparison.',
		},
	},
};
export default meta;

type Story = StoryObj< typeof meta >;

export const ThirtyDays: Story = {};

export const NoLimits: Story = {
	args: { periodDays: 0, comparison: true },
};
