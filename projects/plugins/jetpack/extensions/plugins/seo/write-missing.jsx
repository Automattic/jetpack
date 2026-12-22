import { useAICheckout, useAiFeature } from '@automattic/jetpack-ai-client';
import { PLAN_TYPE_FREE, usePlanType } from '@automattic/jetpack-shared-extension-utils';
import { useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link, Stack, Text } from '@wordpress/ui';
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
const WithJetpackAi = ( { features, buttonProps, written, count } ) => {
	const { updateSeoData, isBusy, requireUpgrade: realRequireUpgrade } = useSeoRequests();
	const { requestsCount, requestsLimit, currentTier } = useAiFeature();
	const planType = usePlanType( currentTier );
	// TEMPORARY, remove before merge: the review switcher can force the plan state.
	const requireUpgrade = previewRequireUpgrade( realRequireUpgrade );
	const { checkoutUrl } = useAICheckout();
	const isWriting = useSelect( select => {
		const enhancer = select( store );
		return enhancer.isTitleBusy() || enhancer.isDescriptionBusy() || enhancer.isAnyImageBusy();
	}, [] );

	return (
		<>
			{ requireUpgrade && count }
			{ requireUpgrade && (
				<Text variant="body-sm" className="jetpack-seo-panel__secondary" render={ <p /> }>
					{ __(
						'You’ve used all your Jetpack AI requests. Your own AI can write these.',
						'jetpack'
					) }
				</Text>
			) }
			<AgentSplitButton
				{ ...buttonProps }
				onGenerateWithJetpackAi={ () =>
					written.track( onUndo => updateSeoData( { trigger: 'manual', features, onUndo } ) )
				}
				jetpackAiRequestsLeft={
					planType === PLAN_TYPE_FREE ? Math.max( 0, requestsLimit - requestsCount ) : undefined
				}
				isJetpackAiDisabled={ isBusy }
				needsJetpackAiUpgrade={ requireUpgrade }
				isBusy={ isWriting }
			/>
			{ requireUpgrade && checkoutUrl && (
				<Text render={ <Link openInNewTab href={ checkoutUrl } /> }>
					{ /* translators: "Jetpack AI" is a product name. */ }
					{ __( 'Upgrade Jetpack AI', 'jetpack' ) }
				</Text>
			) }
			{ ! requireUpgrade && count }
		</>
	);
};

/**
 * Writes every SEO field that is still empty, with the agent the user picked. Once they are
 * all filled, it asks before it replaces them.
 *
 * @param {object}  props                 - Component props.
 * @param {string}  props.placement       - Where the panel sits, for Tracks.
 * @param {boolean} props.canUseJetpackAi - Whether Jetpack AI can write them on this site.
 * @param {object}  props.written         - Remembers what Jetpack AI wrote, from `useWrittenSeo`.
 * @return {object} The button, and how many fields are missing.
 */
export default function WriteMissing( { placement, canUseJetpackAi, written } ) {
	const { hasTitle, hasDescription, images } = useSeoStatus();
	const missing = [
		! hasTitle && 'seo-title',
		! hasDescription && 'seo-meta-description',
		images.some( hasAlt => ! hasAlt ) && 'images-alt-text',
	].filter( Boolean );
	const isAllFilled = missing.length === 0;
	const features = isAllFilled
		? [ 'seo-title', 'seo-meta-description', images.length > 0 && 'images-alt-text' ].filter(
				Boolean
			)
		: missing;
	const buttonProps = {
		label: isAllFilled
			? __( 'Rewrite all', 'jetpack' )
			: __( 'Write what’s missing', 'jetpack', /* dummy arg to avoid bad minification */ 0 ),
		tasks: features.map( feature =>
			isAllFilled && feature === 'images-alt-text' ? 'replace-alt-text' : AGENT_TASKS[ feature ]
		),
		placement,
		confirmation: isAllFilled
			? {
					title: __( 'Replace everything?', 'jetpack' ),
					getDescription: agentName =>
						images.length > 0
							? sprintf(
									/* translators: %s: an AI agent's name, e.g. "Jetpack AI". */
									__(
										'%s will write a new SEO title, SEO description and image alt text, in place of what’s there now.',
										'jetpack'
									),
									agentName
								)
							: sprintf(
									/* translators: %s: an AI agent's name, e.g. "Jetpack AI". */
									__(
										'%s will write a new SEO title and SEO description, in place of what’s there now.',
										'jetpack',
										/* dummy arg to avoid bad minification */ 0
									),
									agentName
								),
					confirmButtonText: __( 'Replace all', 'jetpack' ),
				}
			: undefined,
	};
	const count = ! isAllFilled && (
		<Stack direction="row" align="center" gap="sm">
			<MissingDot />
			<Text variant="body-sm" className="jetpack-seo-panel__secondary">
				{ sprintf(
					/* translators: %d: number of SEO fields that are still empty. */
					_n( '%d missing', '%d missing', missing.length, 'jetpack' ),
					missing.length
				) }
			</Text>
		</Stack>
	);

	return (
		<Stack direction="column" gap="lg">
			{ canUseJetpackAi ? (
				<WithJetpackAi
					features={ features }
					buttonProps={ buttonProps }
					written={ written }
					count={ count }
				/>
			) : (
				<>
					<AgentSplitButton { ...buttonProps } />
					{ count }
				</>
			) }
		</Stack>
	);
}
