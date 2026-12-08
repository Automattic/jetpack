import { __ } from '@wordpress/i18n';
import { GenerateMenu } from '../../shared/ai-agents';
import { useSeoRequests } from '../ai-assistant-plugin/components/seo-enhancer/use-seo-requests';

// What the agent prompts call each field the enhancer can generate.
const AGENT_TASKS = {
	'seo-title': 'seo-title',
	'seo-meta-description': 'seo-description',
	'images-alt-text': 'alt-text',
};

// Its own component because `useSeoRequests` reaches the AI feature endpoint, and a hook
// cannot be called conditionally.
const JetpackAiGenerateMenu = ( { features, menuProps } ) => {
	const { updateSeoData, isBusy } = useSeoRequests();

	return (
		<GenerateMenu
			{ ...menuProps }
			onGenerateWithJetpackAi={ () => updateSeoData( { trigger: 'manual', features } ) }
			isJetpackAiDisabled={ isBusy }
		/>
	);
};

/**
 * A "Write" menu for one or more SEO fields.
 *
 * @param {object}   props                 - Component props.
 * @param {string[]} props.features        - Enhancer features to generate.
 * @param {boolean}  props.canUseJetpackAi - Whether Jetpack AI can generate them on this site.
 * @return {object} The menu.
 */
export default function SeoGenerateMenu( { features, canUseJetpackAi, ...menuProps } ) {
	const props = {
		label: __( 'Write', 'jetpack' ),
		/* translators: "Jetpack AI" is a product name. */
		jetpackAiLabel: __( 'Write with Jetpack AI', 'jetpack' ),
		...menuProps,
		tasks: features.map( feature => AGENT_TASKS[ feature ] ),
	};

	return canUseJetpackAi ? (
		<JetpackAiGenerateMenu features={ features } menuProps={ props } />
	) : (
		<GenerateMenu { ...props } />
	);
}
