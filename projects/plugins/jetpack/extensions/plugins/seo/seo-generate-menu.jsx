import { useAICheckout } from '@automattic/jetpack-ai-client';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AlertDialog } from '@wordpress/ui';
import { GenerateMenu, previewRequireUpgrade } from '../../shared/ai-agents';
import { store } from '../ai-assistant-plugin/components/seo-enhancer/store';
import { useSeoRequests } from '../ai-assistant-plugin/components/seo-enhancer/use-seo-requests';
import useSeoStatus from './use-seo-status';

// What the agent prompts call each field the enhancer can generate.
const AGENT_TASKS = {
	'seo-title': 'seo-title',
	'seo-meta-description': 'seo-description',
	'images-alt-text': 'alt-text',
};

// Its own component because `useSeoRequests` reaches the AI feature endpoint, and a hook
// cannot be called conditionally.
const JetpackAiGenerateMenu = ( { features, menuProps } ) => {
	const { updateSeoData, isBusy, requireUpgrade: realRequireUpgrade } = useSeoRequests();
	// TEMPORARY, remove before merge: the review switcher can force the plan state.
	const requireUpgrade = previewRequireUpgrade( realRequireUpgrade );
	const { checkoutUrl } = useAICheckout();
	// Only the menu whose fields are being written shows progress.
	const isWriting = useSelect(
		select => {
			const enhancer = select( store );
			return (
				( features.includes( 'seo-title' ) && enhancer.isTitleBusy() ) ||
				( features.includes( 'seo-meta-description' ) && enhancer.isDescriptionBusy() ) ||
				( features.includes( 'images-alt-text' ) && enhancer.isAnyImageBusy() )
			);
		},
		[ features ]
	);

	const { images } = useSeoStatus();
	const [ isConfirming, setIsConfirming ] = useState( false );
	// Alt text is only replaced when no image is missing it, so that is when to ask.
	const wouldReplaceAltText =
		features.includes( 'images-alt-text' ) && images.length > 0 && images.every( Boolean );
	const write = () => {
		updateSeoData( { trigger: 'manual', features } );
	};

	return (
		<>
			<GenerateMenu
				{ ...menuProps }
				onGenerateWithJetpackAi={ wouldReplaceAltText ? () => setIsConfirming( true ) : write }
				isJetpackAiDisabled={ isBusy || requireUpgrade }
				jetpackAiUpgradeUrl={ requireUpgrade ? checkoutUrl : undefined }
				isBusy={ isWriting }
			/>
			<AlertDialog.Root open={ isConfirming } onOpenChange={ setIsConfirming } onConfirm={ write }>
				<AlertDialog.Popup
					title={ __( 'Rewrite all alt text?', 'jetpack' ) }
					description={ __(
						'Every image in this post already has alt text. Jetpack AI will replace all of it with new text.',
						'jetpack'
					) }
					confirmButtonText={ __( 'Rewrite alt text', 'jetpack' ) }
				/>
			</AlertDialog.Root>
		</>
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
