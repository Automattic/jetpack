import { useAICheckout, useAiFeature } from '@automattic/jetpack-ai-client';
import { PLAN_TYPE_FREE, usePlanType } from '@automattic/jetpack-shared-extension-utils';
import { useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Badge, Button, Link, Stack, Text } from '@wordpress/ui';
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
	const isFree = usePlanType( currentTier ) === PLAN_TYPE_FREE;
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
					written.track( () => updateSeoData( { trigger: 'manual', features } ) )
				}
				jetpackAiRequestsLeft={ isFree ? Math.max( 0, requestsLimit - requestsCount ) : undefined }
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
 * Writes every SEO field that is still empty, with the agent the user picked.
 *
 * @param {object}  props                 - Component props.
 * @param {string}  props.placement       - Where the panel sits, for Tracks.
 * @param {boolean} props.canUseJetpackAi - Whether Jetpack AI can write them on this site.
 * @param {object}  props.written         - What Jetpack AI added, from `useWrittenSeo`.
 * @return {object} The button, and how many fields are missing or were added.
 */
export default function WriteMissing( { placement, canUseJetpackAi, written } ) {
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
	const count = features.length > 0 && (
		<Stack direction="row" align="center" gap="sm">
			<MissingDot />
			<Text variant="body-sm" className="jetpack-seo-panel__secondary">
				{ sprintf(
					/* translators: %d: number of SEO fields that are still empty. */
					_n( '%d missing', '%d missing', features.length, 'jetpack' ),
					features.length
				) }
			</Text>
		</Stack>
	);

	return (
		<Stack direction="column" align="flex-start" gap="lg">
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
			{ written.count > 0 && (
				<Stack direction="row" align="center" gap="sm" role="status">
					<Badge intent="stable">
						{ sprintf(
							/* translators: %d: number of SEO fields Jetpack AI filled in. */
							_n( '✓ %d added', '✓ %d added', written.count, 'jetpack' ),
							written.count
						) }
					</Badge>
					<Text
						render={
							<Link
								render={
									<Button
										variant="unstyled"
										className="jetpack-seo-panel__undo"
										onClick={ written.undo }
									/>
								}
							/>
						}
					>
						{ __( 'Undo', 'jetpack' ) }
					</Text>
				</Stack>
			) }
		</Stack>
	);
}
