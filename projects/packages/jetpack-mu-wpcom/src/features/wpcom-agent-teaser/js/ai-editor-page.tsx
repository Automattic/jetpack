import { createInterpolateElement, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ButtonLink, Stack, Text } from '@wordpress/ui';
import { AgentTeaserUpgradeLink } from './agent-teaser-upgrade-link.tsx';
import { AgentTeaserVideo } from './agent-teaser-video.tsx';
import { recordTeaserEvent } from './tracks.ts';

import './ai-editor-page.scss';

declare global {
	interface Window {
		/** WPCOM_Agent_Teaser_AI_Editor_Page::INITIAL_STATE_VAR. */
		wpcomAgentTeaserAiEditorInitialState: {
			variation: string;
			isA11n: boolean;
			upgradeUrl: string;
			videoUrl: string;
			posterUrl: string;
			tourUrl: string;
		};
	}
}

const SECTION = 'ai-editor-page';

/**
 * The AI Editor page under Appearance, for Free sites in the experiment: what the WordPress Agent
 * does, the upgrade link, the full tour and the demo video.
 *
 * @return The page.
 */
export function AiEditorPage() {
	const { variation, isA11n, upgradeUrl, videoUrl, posterUrl, tourUrl } =
		window.wpcomAgentTeaserAiEditorInitialState;

	useEffect( () => {
		recordTeaserEvent( 'calypso_agents_manager_teaser_view', {
			section: SECTION,
			variation,
			is_a11n: isA11n,
		} );
	}, [ variation, isA11n ] );

	return (
		<Stack
			direction="column"
			align="center"
			gap="2xl"
			className="wpcom-agent-teaser-ai-editor-page"
		>
			<Stack direction="column" align="center" gap="sm">
				{ /* The page's own heading, as WordPress hides the PHP one when the script runs. */ }
				<Text
					variant="heading-2xl"
					render={ <h1 /> }
					className="wpcom-agent-teaser-ai-editor-page__title"
				>
					{ __( 'Meet the WordPress Agent', 'jetpack-mu-wpcom' ) }
				</Text>
				<Text
					variant="body-lg"
					render={ <p /> }
					className="wpcom-agent-teaser-ai-editor-page__description"
				>
					{ createInterpolateElement(
						__(
							/* translators: the span keeps the sentence's last clause on one line. */
							'An AI agent, built right into your site. Ask it to refine your copy, update your design, <span>or handle day-to-day tasks.</span>',
							'jetpack-mu-wpcom'
						),
						{ span: <span /> }
					) }
				</Text>
			</Stack>
			<Stack direction="column" align="center" gap="md">
				<Stack gap="md" justify="center" wrap="wrap">
					<AgentTeaserUpgradeLink
						href={ upgradeUrl }
						section={ SECTION }
						variation={ variation }
						isA11n={ isA11n }
					/>
					<ButtonLink variant="outline" href={ tourUrl } openInNewTab rel="noopener noreferrer">
						{ __( 'Watch the full tour', 'jetpack-mu-wpcom' ) }
					</ButtonLink>
				</Stack>
				<Text
					variant="body-sm"
					render={ <p /> }
					className="wpcom-agent-teaser-ai-editor-page__note"
				>
					{ __( 'Included in every paid plan, with a money-back guarantee.', 'jetpack-mu-wpcom' ) }
				</Text>
			</Stack>
			<AgentTeaserVideo videoUrl={ videoUrl } posterUrl={ posterUrl } />
		</Stack>
	);
}
