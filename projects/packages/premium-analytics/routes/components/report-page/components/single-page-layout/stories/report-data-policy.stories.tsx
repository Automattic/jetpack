/**
 * External dependencies
 */
import {
	datePolicyFromDataPolicy,
	ReportScopeProvider,
	reportScopeFromDatePolicy,
	type LockableInterval,
	type ReportDataPolicy,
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
import styles from './report-data-policy.stories.module.scss';
import layoutStyles from './single-page-layout.stories.module.scss';
import { useStoryWindow } from './story-window';
import type { Meta, StoryObj } from '@storybook/react';

applyFixtureSiteSettings();

type ReportDataPolicyStoryArgs = {
	historyDays: number;
	intervalsLocked: LockableInterval[];
	comparison: boolean;
	upsellDescription: string;
	upgradeUrl: string;
	supportUrl: string;
};

/**
 * A report page that reflects the data policy in the story's controls.
 *
 * @param {ReportDataPolicyStoryArgs} props - The policy's values and the upsell copy, one per control.
 * @return The page, with the policy beside the report scope that reflects it.
 */
function ReportDataPolicyStory( {
	historyDays,
	intervalsLocked,
	comparison,
	upsellDescription,
	upgradeUrl,
	supportUrl,
}: ReportDataPolicyStoryArgs ) {
	// Storybook has no `wp.components` global, so the menu would open under the pinned header.
	useEnableWpCompatOverlaySlot();

	const timeZone = reportingTimeZone();
	const { data, onChange } = useStoryWindow( { preset: 'last-7-days' } );
	const controls = useMemo( () => buildControlFields( null ), [] );
	const policy = useMemo< ReportDataPolicy >(
		() => ( {
			...( historyDays > 0 && { history: { days: historyDays } } ),
			...( intervalsLocked.length > 0 && { intervals: { locked: intervalsLocked } } ),
			...( ! comparison && { comparison: false as const } ),
		} ),
		[ historyDays, intervalsLocked, comparison ]
	);
	const upsell = useMemo(
		() =>
			upsellDescription
				? { history: { description: upsellDescription, supportUrl, upgradeUrl } }
				: {},
		[ upsellDescription, supportUrl, upgradeUrl ]
	);
	const reportScope = useMemo(
		() => reportScopeFromDatePolicy( datePolicyFromDataPolicy( policy, timeZone ), upsell ),
		[ policy, timeZone, upsell ]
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
						<pre className={ styles.json }>{ JSON.stringify( { policy, upsell }, null, 2 ) }</pre>
						<pre className={ styles.json }>
							{ JSON.stringify( { reportScope, reportParams: data.reportParams }, null, 2 ) }
						</pre>
					</Stack>
				</SinglePageLayout>
			</div>
		</ReportScopeProvider>
	);
}

const meta: Meta< typeof ReportDataPolicyStory > = {
	title: 'Packages/Premium Analytics/Routes/Components/Report Page/Report data policy',
	component: ReportDataPolicyStory,
	parameters: {
		docs: {
			description: {
				component:
					'A report page that reflects a data policy, which says what the data of a report ' +
					'offers: its history, its intervals and its comparison. ' +
					'`datePolicyFromDataPolicy()` turns it into a date policy, ' +
					'`reportScopeFromDatePolicy()` puts that in the report scope, and the controls ' +
					'read it from there. This page draws no interval control, so its locked ' +
					'intervals show in the scope only.',
			},
		},
	},
	args: {
		historyDays: 30,
		intervalsLocked: [],
		comparison: false,
		upsellDescription: 'See more than the last 30 days of this report. <link>Learn more</link>',
		upgradeUrl: 'https://example.com/plans',
		supportUrl: 'https://example.com/support',
	},
	argTypes: {
		historyDays: {
			control: { type: 'radio', labels: { 0: 'No limit' } },
			options: [ 0, 7, 30, 90, 365 ],
			description: '`history.days`: how many days of data there are, today included.',
		},
		intervalsLocked: {
			control: { type: 'inline-check' },
			options: [ 'week', 'month', 'quarter', 'year' ],
			description: '`intervals.locked`: the intervals withheld.',
		},
		comparison: {
			description: '`comparison`: off declares `false`, which withholds the comparison.',
		},
		upsellDescription: {
			description:
				'Not part of the policy: the sentence beside the locked periods, where `<link>` wraps the support link. Blank renders no notice.',
		},
		upgradeUrl: {
			description: 'Where the Upgrade button leads. Blank omits the button.',
		},
		supportUrl: {
			description: 'Where the support link leads. Blank omits the link.',
		},
	},
};
export default meta;

type Story = StoryObj< typeof meta >;

export const ThirtyDays: Story = {};

export const NoLimits: Story = {
	args: { historyDays: 0, comparison: true },
};
