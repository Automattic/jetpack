import { useAICheckout } from '@automattic/jetpack-ai-client';
import { useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';
import { AgentSplitButton, previewRequireUpgrade } from '../../shared/ai-agents';
import { store } from '../ai-assistant-plugin/components/seo-enhancer/store';
import { useSeoRequests } from '../ai-assistant-plugin/components/seo-enhancer/use-seo-requests';
import MissingDot from './missing-dot';
import useSeoStatus from './use-seo-status';

// What the agent prompts call each field the enhancer can generate.
const AGENT_TASKS = {
	'seo-title': 'seo-title',
	'seo-meta-description': 'seo-description',
	'images-alt-text': 'alt-text',
};

// Its own component because `useSeoRequests` reaches the AI feature endpoint, and a hook
// cannot be called conditionally.
const WithJetpackAi = ( { features, buttonProps } ) => {
	const { updateSeoData, isBusy, requireUpgrade: realRequireUpgrade } = useSeoRequests();
	// TEMPORARY, remove before merge: the review switcher can force the plan state.
	const requireUpgrade = previewRequireUpgrade( realRequireUpgrade );
	const { checkoutUrl } = useAICheckout();
	const isWriting = useSelect( select => {
		const enhancer = select( store );
		return enhancer.isTitleBusy() || enhancer.isDescriptionBusy() || enhancer.isAnyImageBusy();
	}, [] );

	return (
		<>
			{ requireUpgrade && (
				<p className="jetpack-seo-write-missing__note">
					{ __(
						'You’ve used all your Jetpack AI requests. Your own AI can write these.',
						'jetpack'
					) }
				</p>
			) }
			<AgentSplitButton
				{ ...buttonProps }
				onGenerateWithJetpackAi={ () => updateSeoData( { trigger: 'manual', features } ) }
				isJetpackAiDisabled={ isBusy }
				needsJetpackAiUpgrade={ requireUpgrade }
				isBusy={ isWriting }
			/>
			{ requireUpgrade && checkoutUrl && (
				<Link openInNewTab href={ checkoutUrl }>
					{ /* translators: "Jetpack AI" is a product name. */ }
					{ __( 'Upgrade Jetpack AI', 'jetpack' ) }
				</Link>
			) }
		</>
	);
};

/**
 * Writes every SEO field that is still empty, with the agent the user picked.
 *
 * @param {object}  props                 - Component props.
 * @param {string}  props.placement       - Where the panel sits, for Tracks.
 * @param {boolean} props.canUseJetpackAi - Whether Jetpack AI can write them on this site.
 * @return {object} The button, and how many fields are missing.
 */
export default function WriteMissing( { placement, canUseJetpackAi } ) {
	const { hasTitle, hasDescription, images } = useSeoStatus();
	const features = [
		! hasTitle && 'seo-title',
		! hasDescription && 'seo-meta-description',
		images.some( hasAlt => ! hasAlt ) && 'images-alt-text',
	].filter( Boolean );
	const buttonProps = {
		label: __( 'Write what’s missing', 'jetpack' ),
		tasks: features.map( feature => AGENT_TASKS[ feature ] ),
		placement,
		disabled: features.length === 0,
	};

	return (
		<div className="jetpack-seo-write-missing">
			{ canUseJetpackAi ? (
				<WithJetpackAi features={ features } buttonProps={ buttonProps } />
			) : (
				<AgentSplitButton { ...buttonProps } />
			) }
			{ features.length > 0 && (
				<span className="jetpack-seo-write-missing__count">
					<MissingDot />
					{ sprintf(
						/* translators: %d: number of SEO fields that are still empty. */
						_n( '%d missing', '%d missing', features.length, 'jetpack' ),
						features.length
					) }
				</span>
			) }
		</div>
	);
}
