/**
 * External dependencies
 */
import {
	datePolicyFromDataPolicy,
	ReportScopeProvider,
	reportScopeFromDatePolicy,
	type ReportDataPolicy,
} from '@jetpack-premium-analytics/data';
import {
	INTERVAL_TYPES,
	reportingTimeZone,
	type IntervalType,
} from '@jetpack-premium-analytics/datetime';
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

// The windows the client reads, by the `period` a consumer would declare for them.
const PERIODS = {
	'No limit': undefined,
	P7D: [ { last: { days: 7 } } ],
	P30D: [ { last: { days: 30 } } ],
	P90D: [ { last: { days: 90 } } ],
	P12M: [ { last: { months: 12 } } ],
	'2026-01-01/..': [ { from: '2026-01-01' } ],
} satisfies Record< string, ReportDataPolicy[ 'period' ] >;

type ReportDataPolicyStoryArgs = {
	period: keyof typeof PERIODS;
	intervals: IntervalType[];
	comparison: boolean;
	upsellDescription: string;
	linkUrl: string;
	actionLabel: string;
	actionUrl: string;
};

/**
 * A report page that reflects the data policy in the story's controls.
 *
 * @param {ReportDataPolicyStoryArgs} props - The policy's values and the upsell copy, one per control.
 * @return The page, with the policy beside the report scope that reflects it.
 */
function ReportDataPolicyStory( {
	period,
	intervals,
	comparison,
	upsellDescription,
	linkUrl,
	actionLabel,
	actionUrl,
}: ReportDataPolicyStoryArgs ) {
	// Storybook has no `wp.components` global, so the menu would open under the pinned header.
	useEnableWpCompatOverlaySlot();

	const timeZone = reportingTimeZone();
	const { data, onChange } = useStoryWindow( { preset: 'last-7-days' } );
	const controls = useMemo( () => buildControlFields( null ), [] );
	const policy = useMemo< ReportDataPolicy >(
		() => ( {
			...( PERIODS[ period ] && { period: PERIODS[ period ] } ),
			...( intervals.length < INTERVAL_TYPES.length && { intervals } ),
			...( ! comparison && { comparison: false as const } ),
		} ),
		[ period, intervals, comparison ]
	);
	const upsell = useMemo(
		() =>
			upsellDescription
				? {
						period: {
							description: upsellDescription,
							linkUrl,
							action: actionLabel && actionUrl ? { label: actionLabel, url: actionUrl } : undefined,
						},
					}
				: {},
		[ upsellDescription, linkUrl, actionLabel, actionUrl ]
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
					'allows: its period, its intervals and its comparison. ' +
					'`datePolicyFromDataPolicy()` turns it into a date policy, ' +
					'`reportScopeFromDatePolicy()` puts that in the report scope, and the controls ' +
					'read it from there. This page draws no interval control, so its locked ' +
					'intervals show in the scope only.',
			},
		},
	},
	args: {
		period: 'P30D',
		intervals: [ ...INTERVAL_TYPES ],
		comparison: false,
		upsellDescription: 'See more than the last 30 days of this report. <link>Learn more</link>',
		linkUrl: 'https://example.com/support',
		actionLabel: 'Get more history',
		actionUrl: 'https://example.com/more-history',
	},
	argTypes: {
		period: {
			control: { type: 'radio' },
			options: Object.keys( PERIODS ),
			description:
				'`period`: the days that can be analyzed, as a consumer declares them in ISO 8601. The policy below shows the windows the client reads.',
		},
		intervals: {
			control: { type: 'inline-check' },
			options: [ ...INTERVAL_TYPES ],
			description:
				'`intervals`: the intervals the data groups by. All of them checked declares no list.',
		},
		comparison: {
			description:
				'`comparison`: off declares `false`, which withholds the comparison. A declared `period` withholds it too.',
		},
		upsellDescription: {
			description:
				'Not part of the policy: the sentence beside the locked periods, where `<link>` wraps its link. Blank renders no notice.',
		},
		linkUrl: {
			description: 'Where the link of the sentence leads. Blank omits the link.',
		},
		actionLabel: {
			description: 'The label of the action under the sentence. Blank omits the action.',
		},
		actionUrl: {
			description: 'Where the action leads. Blank omits the action.',
		},
	},
};
export default meta;

type Story = StoryObj< typeof meta >;

export const ThirtyDays: Story = {};

export const NoLimits: Story = {
	args: { period: 'No limit', comparison: true },
};
