/**
 * External dependencies
 */
import { useMemo } from '@wordpress/element';
import { ReportScopeProvider } from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import { applyFixtureSiteSettings } from '../../../../../../packages/widgets-toolkit/src/stories/fixture-site';
import { buildControlFields } from '../../../controls';
import { SinglePageLayout } from '../single-page-layout';
import { POSTER, UPLOAD_DATE } from './fixtures';
import styles from './single-page-layout.stories.module.scss';
import { useStoryWindow, type StoryWindowArgs } from './story-window';
import type { Meta, StoryObj } from '@storybook/react';

applyFixtureSiteSettings();

type SinglePageLayoutStoryArgs = Pick< StoryWindowArgs, 'preset' > & {
	/*
	 * The header's title.
	 */
	title: string;

	/*
	 * The header's subtitle; blank renders none.
	 */
	subTitle: string;

	/*
	 * The image of the header's visual; blank leaves the layout's empty box.
	 */
	visualUrl: string;

	/*
	 * Where All time starts; blank leaves the preset without an anchor.
	 */
	allTimeStart: string;

	/*
	 * Whether the record declares date controls.
	 */
	withControls: boolean;
};

/**
 * The layout as the page composes it under `Page`: a header from the slots the controls
 * set, the record's controls, and a tall body so the header pins when the frame scrolls.
 *
 * @param {SinglePageLayoutStoryArgs} props - The props.
 * @return The layout in a scrolling frame.
 */
function SinglePageLayoutStory( {
	title,
	subTitle,
	visualUrl,
	allTimeStart,
	withControls,
	preset,
}: SinglePageLayoutStoryArgs ) {
	const { data, onChange } = useStoryWindow( {
		preset,
		allTimeStart: allTimeStart || undefined,
	} );
	const header = {
		visual: visualUrl ? <img src={ visualUrl } alt="" /> : undefined,
		title,
		subTitle: subTitle || undefined,
	};
	const controls = useMemo(
		() => buildControlFields( withControls ? null : [] ),
		[ withControls ]
	);

	return (
		// A single-report page offers no comparison; the stage sets the scope the same way.
		<ReportScopeProvider offersComparison={ false }>
			<div className={ styles.frame }>
				<SinglePageLayout
					header={ header }
					controls={ controls as never }
					data={ data }
					onChange={ onChange }
				>
					<pre className={ styles.item }>{ JSON.stringify( data, null, 2 ) }</pre>
					<div className={ styles.filler } />
				</SinglePageLayout>
			</div>
		</ReportScopeProvider>
	);
}

const meta: Meta< typeof SinglePageLayoutStory > = {
	title: 'Packages/Premium Analytics/Routes/Components/Report Page/SinglePageLayout',
	component: SinglePageLayoutStory,
	tags: [ 'autodocs' ],
	parameters: {
		docs: {
			description: {
				component:
					'The body of a report page under `Page`: a pinned header with the slots the page ' +
					'adapter builds (visual, title, subtitle), the date controls the record declares, ' +
					'and the content scrolling under it. Here the controls set the slots directly.',
			},
		},
	},
	args: {
		title: 'Launch recap',
		subTitle: 'Video uploaded on Jan 10, 2026.',
		visualUrl: POSTER,
		allTimeStart: UPLOAD_DATE,
		withControls: true,
		preset: 'last-30-days',
	},
	argTypes: {
		preset: { control: 'radio', options: [ 'last-7-days', 'last-30-days', 'all-time' ] },
	},
	// The window seeds from the preset, so changing the control remounts the story.
	render: args => <SinglePageLayoutStory key={ args.preset } { ...args } />,
};
export default meta;

type Story = StoryObj< typeof meta >;

export const Default: Story = {};

export const WithoutVisual: Story = {
	args: { visualUrl: '' },
};

export const LongTitle: Story = {
	args: { title: `VID_20260731_${ 'a'.repeat( 80 ) }.mp4` },
};

export const WithoutControls: Story = {
	args: { withControls: false },
};
