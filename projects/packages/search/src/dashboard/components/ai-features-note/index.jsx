import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';

/**
 * Explains what Site Chat or AI Answers does, or how they are billed.
 *
 * @param {object} props         - Component properties.
 * @param {string} props.feature - Note to show: 'site-chat', 'ai-answers', 'both-billing', or 'ai-answers-billing'.
 * @return {import('react').ReactElement} AI features note.
 */
export default function AiFeaturesNote( { feature } ) {
	let text;
	if ( feature === 'both-billing' ) {
		// translators: "Both" means Site Chat and AI Answers.
		text = __(
			"Both are included in paid Jetpack Search plans. AI responses from either count toward your plan's monthly search request limit, along with regular searches.",
			'jetpack-search-pkg'
		);
	} else if ( feature === 'ai-answers-billing' ) {
		text = __(
			"AI Answers is included in paid Jetpack Search plans. Each AI response counts toward your plan's search requests.",
			'jetpack-search-pkg'
		);
	} else if ( feature === 'site-chat' ) {
		text = __(
			'Site Chat adds a chat box to your site. Visitors ask questions and get answers from your content. It follows your site guidelines.',
			'jetpack-search-pkg'
		);
	} else {
		text = __(
			'AI Answers adds an AI answer to your search results. Its tone comes from the AI Answers personality setting.',
			'jetpack-search-pkg'
		);
	}

	return (
		<Text variant="body-lg" render={ <p /> } className="jp-search-ai-features-note">
			{ text }
		</Text>
	);
}
