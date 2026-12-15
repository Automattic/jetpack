import { Card } from '@wordpress/ui';
import { AgentTeaserVideoSection } from './agent-teaser-video-section.tsx';

declare global {
	interface Window {
		/** WPCOM_Agent_Teaser_AI_Editor_Page::INITIAL_STATE_VAR. */
		wpcomAgentTeaserAiEditorInitialState: {
			upgradeUrl: string;
			videoUrl: string;
			posterUrl: string;
			tourUrl: string;
		};
	}
}

/**
 * The AI Editor page under Appearance, for Free sites in the experiment: the WordPress Agent's video
 * section, as the Site Setup dialog shows it, with the page's own heading and upgrade link.
 *
 * @return The page.
 */
export function AiEditorPage() {
	const { upgradeUrl, videoUrl, posterUrl, tourUrl } = window.wpcomAgentTeaserAiEditorInitialState;

	return (
		<div className="wpcom-agent-teaser-ai-editor-page">
			<Card.Root className="wpcom-agent-teaser-ai-editor-page__card">
				{ /* The page's own heading, as WordPress hides the PHP one when the script runs. */ }
				<AgentTeaserVideoSection
					section="ai-editor-page"
					renderTitle={ <h1 /> }
					upgradeUrl={ upgradeUrl }
					videoUrl={ videoUrl }
					posterUrl={ posterUrl }
					tourUrl={ tourUrl }
				/>
			</Card.Root>
		</div>
	);
}
