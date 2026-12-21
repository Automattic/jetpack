/**
 * External dependencies
 */
import {
	useAICheckout,
	useAiFeature,
	FairUsageNotice,
	FeaturedImage,
} from '@automattic/jetpack-ai-client';
import {
	useAnalytics,
	PLAN_TYPE_FREE,
	PLAN_TYPE_UNLIMITED,
	usePlanType,
} from '@automattic/jetpack-shared-extension-utils';
import { JetpackEditorPanelLogo } from '@automattic/jetpack-shared-extension-utils/components';
import { PanelBody } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect, useDispatch } from '@wordpress/data';
import {
	PluginPrePublishPanel,
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { image, postExcerpt, title as titleIcon } from '@wordpress/icons';
import { Icon, Link, Text } from '@wordpress/ui';
import debugFactory from 'debug';
import { ComponentType, useCallback, useEffect, useMemo, useState } from 'react';
/**
 * Internal dependencies
 */
import useAiProductPage from '../../../../blocks/ai-assistant/hooks/use-ai-product-page';
import { getFeatureAvailability } from '../../../../blocks/ai-assistant/lib/utils/get-feature-availability';
import {
	AgentActionButton,
	AgentSplitButton,
	ConnectAgentBox,
	getPreviewJetpackAi,
	hasWordPressAgent,
	previewRequireUpgrade,
	PreviewSiteSwitcher,
	useIsConnectAgentBoxVisible,
} from '../../../../shared/ai-agents';
import JetpackPluginSidebar from '../../../../shared/jetpack-plugin-sidebar';
import { Breve, registerBreveHighlights, Highlight } from '../breve';
import { getBreveAvailability, canWriteBriefBeEnabled } from '../breve/utils/get-availability';
import Excerpt from '../excerpt';
import Feedback from '../feedback';
import TitleOptimization from '../title-optimization';
import UsagePanel from '../usage-panel';
import {
	PLACEMENT_DOCUMENT_SETTINGS,
	PLACEMENT_JETPACK_SIDEBAR,
	PLACEMENT_PRE_PUBLISH,
} from './constants';
import { useSidebarOpenFromUrl } from './open-sidebar-from-url';
import Upgrade from './upgrade';
import './style.scss';
/**
 * Types
 */
import type { CoreSelect, JetpackSettingsContentProps, PanelProps } from './types';
import type { AgentTask } from '../../../../shared/ai-agents';
import type { JSX, ReactNode } from 'react';

const PrePublishPanel = PluginPrePublishPanel as ComponentType< PanelProps >;
const DocumentPanel = PluginDocumentSettingPanel as ComponentType< PanelProps >;

const debug = debugFactory( 'jetpack-ai-assistant-plugin:sidebar' );
/**
 * Which sections the panel shows. The title, excerpt and feedback rows follow the
 * Writing Assistant switch on the AI settings page, the image row follows
 * the Image Editor switch, and the usage meter follows the AI master switch
 * alone. The panel itself stays while AI is on for the site.
 *
 * @return {object} Availability of each section.
 */
const getSectionAvailability = () => ( {
	usagePanel: getFeatureAvailability( 'ai-assistant-usage-panel' ),
	featuredImage: getFeatureAvailability( 'ai-featured-image-generator' ),
	titleOptimization: getFeatureAvailability( 'ai-title-optimization' ),
	excerpt: getFeatureAvailability( 'ai-content-lens' ),
	// The feedback section has no flag of its own; ai-assistant-support is set
	// exactly when the Writing Assistant is on.
	feedback: getFeatureAvailability( 'ai-assistant-support' ),
} );

const TaskRow = ( {
	icon,
	label,
	children,
}: {
	icon: JSX.Element;
	label: string;
	children: ReactNode;
} ) => (
	<li className="jetpack-ai-sidebar__task">
		<Icon className="jetpack-ai-sidebar__task-icon" icon={ icon } size={ 24 } />
		<Text className="jetpack-ai-sidebar__task-label">{ label }</Text>
		{ children }
	</li>
);

const ImproveWithAiContent = ( {
	placement,
	requireUpgrade,
	upgradeType,
	requestsLeft,
	showUsagePanel,
	showFairUsageNotice,
}: JetpackSettingsContentProps ) => {
	const hasAgent = hasWordPressAgent();
	const { checkoutUrl } = useAICheckout();
	const { productPageUrl } = useAiProductPage();
	const isBreveAvailable = getBreveAvailability();
	const showWriteBrief = canWriteBriefBeEnabled() && isBreveAvailable;
	const {
		usagePanel: isUsagePanelAvailable,
		featuredImage: isAIFeaturedImageAvailable,
		titleOptimization: isAITitleOptimizationAvailable,
		excerpt: isAIExcerptAvailable,
		feedback: isAIFeedbackAvailable,
	} = getSectionAvailability();
	// A post type that has not loaded its supports yet is treated as supporting everything.
	const { supportsTitle, supportsThumbnail, supportsExcerpt } = useSelect( select => {
		const postTypeName = select( editorStore ).getCurrentPostType();
		const supports = ( select( coreStore ) as unknown as CoreSelect ).getPostType(
			postTypeName
		)?.supports;

		return {
			supportsTitle: supports ? !! supports.title : true,
			supportsThumbnail: supports ? !! supports.thumbnail : true,
			supportsExcerpt: supports ? !! supports.excerpt : true,
		};
	}, [] );
	const { editPost } = useDispatch( editorStore );

	const onImageSelect = useCallback(
		( selected: { id: number; url: string; mime?: string } ) => {
			editPost( { featured_media: selected.id } );
		},
		[ editPost ]
	);

	/**
	 * Filters the image generation handler for AI-powered image creation entry points.
	 *
	 * Allows external plugins (e.g. Image Studio) to provide a custom handler that
	 * replaces the default image generation UI. When a handler is returned, it is
	 * called to open the external image generation flow instead of the built-in one.
	 *
	 * @param {Function|null} handler                 - The handler function, or null if no handler is registered.
	 * @param {object}        options                 - Options describing the entry point context.
	 * @param {string}        options.entryPoint      - Identifies the UI location (e.g. 'featured-image').
	 * @param {Function}      options.onImageSelect   - Callback invoked with the selected image ({ id, url, mime? }).
	 * @param {object}        options.extra           - Additional context for the handler.
	 * @param {string}        options.extra.placement - The placement identifier for the entry point.
	 * @param {boolean}       options.extra.disabled  - Whether the handler should be disabled (e.g. upgrade required).
	 * @return {Function|null} A function to invoke the image generation flow, or null to use the default behavior.
	 *
	 * @example
	 * // Register a custom image generation handler from an external plugin.
	 * import { addFilter } from '@wordpress/hooks';
	 *
	 * addFilter( 'jetpack.ai.imageGenerationHandler', 'my-plugin/image-studio', ( handler, options ) => {
	 *     return () => openImageStudio( options.entryPoint, options.onImageSelect );
	 * } );
	 */
	const imageGenerationHandler = useMemo( () => {
		const result = applyFilters( 'jetpack.ai.imageGenerationHandler', null, {
			entryPoint: 'featured-image',
			onImageSelect,
			extra: { placement, disabled: requireUpgrade },
		} );
		return typeof result === 'function' ? ( result as () => void ) : null;
	}, [ onImageSelect, placement, requireUpgrade ] );

	// What every action in the panel tells the shared agent code about Jetpack AI.
	const getActionProps = (
		task: AgentTask,
		onGenerateWithJetpackAi?: () => void,
		isJetpackAiDisabled = requireUpgrade
	) => ( {
		tasks: [ task ],
		placement,
		onGenerateWithJetpackAi,
		isJetpackAiDisabled,
		needsJetpackAiUpgrade: requireUpgrade,
	} );

	const titleLabel = __( 'Title', 'jetpack' );
	const imageLabel = __( 'Featured image', 'jetpack' );
	const excerptLabel = __( 'Excerpt', 'jetpack' );

	const renderImageAction = ( open?: () => void, isDisabled = requireUpgrade ) => (
		<AgentActionButton
			label={ __( 'Create', 'jetpack' ) }
			target={ imageLabel }
			{ ...getActionProps( 'featured-image', open, isDisabled ) }
		/>
	);

	return (
		<div className="jetpack-ai-sidebar">
			<ConnectAgentBox variant="external" placement={ placement } />
			{ showFairUsageNotice && ! hasAgent && <FairUsageNotice variant="muted" /> }
			{ isAIFeedbackAvailable && (
				<Feedback
					placement={ placement }
					disabled={ requireUpgrade }
					renderTrigger={ ( start, isDisabled ) => (
						<AgentSplitButton
							label={ __( 'Review this post', 'jetpack' ) }
							jetpackAiRequestsLeft={ requestsLeft }
							{ ...getActionProps( 'feedback', start, isDisabled ) }
						/>
					) }
				/>
			) }
			<ul className="jetpack-ai-sidebar__tasks">
				{ isAITitleOptimizationAvailable && supportsTitle && (
					<TaskRow icon={ titleIcon } label={ titleLabel }>
						<TitleOptimization
							placement={ placement }
							disabled={ requireUpgrade }
							renderTrigger={ ( start, isDisabled ) => (
								<AgentActionButton
									label={ __( 'Improve', 'jetpack' ) }
									target={ titleLabel }
									{ ...getActionProps( 'title', start, isDisabled ) }
								/>
							) }
						/>
					</TaskRow>
				) }
				{ ( imageGenerationHandler || isAIFeaturedImageAvailable ) && supportsThumbnail && (
					<TaskRow icon={ image } label={ imageLabel }>
						{ imageGenerationHandler || hasAgent ? (
							renderImageAction( imageGenerationHandler ?? undefined )
						) : (
							<FeaturedImage
								busy={ false }
								disabled={ requireUpgrade }
								placement={ placement }
								renderTrigger={ renderImageAction }
							/>
						) }
					</TaskRow>
				) }
				{ isAIExcerptAvailable && supportsExcerpt && (
					<TaskRow icon={ postExcerpt } label={ excerptLabel }>
						<Excerpt
							placement={ placement }
							disabled={ requireUpgrade }
							renderTrigger={ ( start, isDisabled ) => (
								<AgentActionButton
									label={ __( 'Write', 'jetpack' ) }
									target={ excerptLabel }
									{ ...getActionProps( 'excerpt', start, isDisabled ) }
								/>
							) }
						/>
					</TaskRow>
				) }
			</ul>
			{ showWriteBrief && (
				<div className="jetpack-ai-sidebar__write-brief">
					<span className="jetpack-ai-sidebar__section-label">
						{ __( 'Write Brief (Beta)', 'jetpack' ) }
					</span>
					<Breve />
				</div>
			) }
			{ ! hasAgent && requireUpgrade && ! showUsagePanel && (
				<Upgrade placement={ placement } type={ upgradeType } upgradeUrl={ checkoutUrl } />
			) }
			{ ! hasAgent && isUsagePanelAvailable && showUsagePanel && (
				<div className="jetpack-ai-sidebar__usage">
					<UsagePanel placement={ placement } />
				</div>
			) }
			<div className="jetpack-ai-sidebar__links">
				{ ! hasAgent && (
					<Link openInNewTab href={ productPageUrl }>
						{ __( 'Learn more about Jetpack AI', 'jetpack' ) }
					</Link>
				) }
				<Link openInNewTab href="https://jetpack.com/redirect/?source=jetpack-ai-feedback">
					{ __( 'Give us feedback', 'jetpack' ) }
				</Link>
				<Link openInNewTab href="https://jetpack.com/redirect/?source=ai-guidelines">
					{ __( 'AI guidelines', 'jetpack' ) }
				</Link>
			</div>
		</div>
	);
};

export default function AiAssistantPluginSidebar() {
	const {
		requireUpgrade: realRequireUpgrade,
		upgradeType,
		currentTier,
		isOverLimit,
		requestsCount,
		requestsLimit,
	} = useAiFeature();
	const { tracks } = useAnalytics();

	const isViewable = useSelect( select => {
		const postTypeName = select( editorStore ).getCurrentPostType();
		// The coreStore select type lacks the getPostType method, so we need to cast it to the correct type
		const postTypeObject = ( select( coreStore ) as unknown as CoreSelect ).getPostType(
			postTypeName
		);

		return postTypeObject?.viewable;
	}, [] );

	const planType = usePlanType( currentTier );
	const boxVariant = hasWordPressAgent() ? 'agent' : 'external';
	const isBoxVisible = useIsConnectAgentBoxVisible( boxVariant );

	// Plugin panels show in the order they mount, and there is no priority to set.
	// Mounting a tick late puts this one below every panel registered at load.
	const [ canMountDocumentPanel, setCanMountDocumentPanel ] = useState( false );
	useEffect( () => {
		const timer = setTimeout( () => setCanMountDocumentPanel( true ), 0 );
		return () => clearTimeout( timer );
	}, [] );
	const showDocumentPanel = isBoxVisible && canMountDocumentPanel;

	// A post-new.php?openSidebar=jetpack-ai-assistant URL asks for the sidebar to start open.
	const sidebarOpenRequested = useSidebarOpenFromUrl();

	// If the post type is not viewable, do not render my plugin.
	if ( ! isViewable ) {
		return null;
	}

	// TEMPORARY, remove before merge: with AI off for the site this plugin never loads.
	if ( getPreviewJetpackAi() === 'off' ) {
		return <PreviewSiteSwitcher />;
	}

	const isBreveAvailable = getBreveAvailability();
	const title = __( 'Improve with AI', 'jetpack' );

	const panelToggleTracker = placement => {
		debug( placement );
		tracks.recordEvent( 'jetpack_ai_panel_open', { placement } );
	};

	const contentProps = {
		// TEMPORARY, remove before merge: the review switcher can force the plan state.
		requireUpgrade: previewRequireUpgrade( realRequireUpgrade ),
		upgradeType,
		// Only the free plan has a fixed number of requests to count down.
		requestsLeft:
			planType === PLAN_TYPE_FREE ? Math.max( 0, requestsLimit - requestsCount ) : undefined,
		showUsagePanel: planType === PLAN_TYPE_FREE,
		showFairUsageNotice: planType === PLAN_TYPE_UNLIMITED && isOverLimit,
	};

	return (
		<>
			{ isBreveAvailable && <Highlight /> }
			<PreviewSiteSwitcher />
			<JetpackPluginSidebar>
				<PanelBody
					title={ title }
					icon={ <JetpackEditorPanelLogo /> }
					initialOpen={ sidebarOpenRequested }
					onToggle={ isOpen => {
						isOpen && panelToggleTracker( PLACEMENT_JETPACK_SIDEBAR );
					} }
					className="jetpack-ai-assistant-panel"
				>
					<ImproveWithAiContent placement={ PLACEMENT_JETPACK_SIDEBAR } { ...contentProps } />
				</PanelBody>
			</JetpackPluginSidebar>

			{ showDocumentPanel && (
				<DocumentPanel
					title={ title }
					name="jetpack-ai-assistant"
					className="jetpack-ai-improve-panel"
					icon={ <JetpackEditorPanelLogo /> }
				>
					<ConnectAgentBox variant={ boxVariant } placement={ PLACEMENT_DOCUMENT_SETTINGS } />
				</DocumentPanel>
			) }

			<PrePublishPanel
				title={ title }
				icon={ <JetpackEditorPanelLogo /> }
				className="jetpack-ai-improve-panel"
			>
				<ImproveWithAiContent placement={ PLACEMENT_PRE_PUBLISH } { ...contentProps } />
			</PrePublishPanel>
		</>
	);
}

// Register the highlight format type from the Breve component
registerBreveHighlights();
