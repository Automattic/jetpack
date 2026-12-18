import apiFetch from '@wordpress/api-fetch';
import { useChaptersStore } from '../../use-chapters-store';
import ChaptersPanel from '../chapters-panel';
import type { ChapterSuggestionsResponse } from '../../suggestions/api';
import type { Meta, StoryObj } from '@storybook/react';

type Method = 'GET' | 'POST' | 'DELETE';
type Answers = Partial< Record< Method, ChapterSuggestionsResponse > >;

// One middleware for every story: each story swaps in its own answers.
let answers: Answers = {};
apiFetch.use( ( options, next ) =>
	options.path?.endsWith( '/chapter-suggestions' )
		? new Promise( resolve =>
				setTimeout( () => resolve( answers[ ( options.method ?? 'GET' ) as Method ] ), 400 )
			)
		: next( options )
);

const SUGGESTED: ChapterSuggestionsResponse = {
	enabled: true,
	status: 'available',
	chapters: [
		{ start: 0, title: 'Why we rebuilt the editor' },
		{ start: 62, title: 'Trimming without re-encoding' },
		{ start: 185, title: 'Chapters on the timeline' },
		{ start: 341, title: 'Captions and auto-subtitles' },
		{ start: 512, title: 'What ships next' },
	],
};

const DISMISSIBLE: Answers = {
	GET: SUGGESTED,
	POST: SUGGESTED,
	DELETE: { enabled: true, status: 'dismissed' },
};

type PanelProps = {
	/** Chapter lines in the video description. */
	description: string;
	/** What the route answers, by method. */
	route: Answers;
};

/**
 * The chapters panel over a real chapters store, as the chapter manager
 * modal hosts it.
 *
 * @param props             - Component props.
 * @param props.description - Chapter lines in the video description.
 * @param props.route       - What the route answers, by method.
 * @return The panel.
 */
function Panel( { description, route }: PanelProps ) {
	answers = route;
	const { session, dispatch } = useChaptersStore( {
		description,
		durationMs: 640_000,
		locked: false,
	} );
	return (
		<div style={ { maxWidth: 420 } }>
			<ChaptersPanel
				session={ session }
				dispatch={ dispatch }
				onSeek={ () => {} }
				locked={ false }
				readOnly={ false }
				guid="aBcD1234"
			/>
		</div>
	);
}

const meta: Meta< typeof Panel > = {
	title: 'Packages/VideoPress/Chapters/Suggestions',
	component: Panel,
};
export default meta;

type Story = StoryObj< typeof Panel >;

export const Waiting: Story = {
	args: { description: '', route: DISMISSIBLE },
};

export const BesideExistingChapters: Story = {
	args: {
		description: '00:00 Welcome\n03:00 My own chapter',
		route: DISMISSIBLE,
	},
};

const ASKABLE: Answers = {
	GET: { enabled: true, status: 'none' },
	POST: { enabled: true, status: 'pending' },
};

export const NotYetSuggested: Story = {
	args: { description: '', route: ASKABLE },
};

export const NotYetSuggestedBesideExistingChapters: Story = {
	args: { description: '00:00 Welcome\n03:00 My own chapter', route: ASKABLE },
};

export const TooShort: Story = {
	args: {
		description: '',
		route: {
			GET: {
				enabled: true,
				status: 'not_available',
				reason: 'videopress_chapters_too_short',
			},
		},
	},
};
