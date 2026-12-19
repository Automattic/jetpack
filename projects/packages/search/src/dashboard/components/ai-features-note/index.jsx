import { useSelect } from '@wordpress/data';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Text } from '@wordpress/ui';
import { Fragment } from 'react';
import { STORE_ID } from 'store';
import './style.scss';

/**
 * Explains what Site Chat or AI Answers does, how it differs from the other, and how both are billed.
 *
 * @param {object} props         - Component properties.
 * @param {string} props.feature - Feature the note describes: 'site-chat' or 'ai-answers'.
 * @return {import('react').ReactElement} AI features note.
 */
export default function AiFeaturesNote( { feature } ) {
	const isSiteChatAvailable = useSelect( select => {
		const store = select( STORE_ID );
		return store.isReaderChatAvailable() && store.supportsSearch();
	}, [] );

	// translators: "Both" means Site Chat and AI Answers.
	const sharedText = __(
		"Both are included in paid Jetpack Search plans. AI responses from either count toward your plan's monthly search request limit, along with regular searches.",
		'jetpack-search-pkg'
	);

	let sentences;
	if ( feature === 'site-chat' ) {
		sentences = [
			__(
				'Site Chat adds a chat box to your site. Visitors ask questions and get answers from your content. It follows your site guidelines.',
				'jetpack-search-pkg'
			),
			createInterpolateElement(
				// translators: "It" means Site Chat. <a> links to the AI Answers tab.
				__(
					'It is separate from <a>AI Answers</a>, which adds an AI answer to search results.',
					'jetpack-search-pkg'
				),
				{ a: <Link href="#/ai-answers" /> }
			),
			sharedText,
		];
	} else {
		sentences = [
			__(
				'AI Answers adds an AI answer to your search results. Its tone comes from the Personality setting.',
				'jetpack-search-pkg'
			),
			...( isSiteChatAvailable
				? [
						createInterpolateElement(
							// translators: "It" means AI Answers. <a> links to the Settings tab, where Site Chat is turned on.
							__(
								'It is separate from <a>Site Chat</a>, a chat box on your site.',
								'jetpack-search-pkg'
							),
							{ a: <Link href="#/settings" /> }
						),
						sharedText,
					]
				: [
						__(
							"AI Answers is included in paid Jetpack Search plans. Each AI response counts toward your plan's search requests.",
							'jetpack-search-pkg'
						),
					] ),
		];
	}

	return (
		<Text variant="body-lg" render={ <p /> } className="jp-search-ai-features-note">
			{ sentences.map( ( sentence, index ) => (
				<Fragment key={ index }>
					{ index > 0 && ' ' }
					{ sentence }
				</Fragment>
			) ) }
		</Text>
	);
}
