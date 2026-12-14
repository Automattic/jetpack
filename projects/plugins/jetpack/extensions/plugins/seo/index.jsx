/**
 * External dependencies
 */
import {
	useModuleStatus,
	getJetpackExtensionAvailability,
	getRequiredPlan,
} from '@automattic/jetpack-shared-extension-utils';
import { JetpackEditorPanelLogo } from '@automattic/jetpack-shared-extension-utils/components';
import { PanelBody } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect, select as globalSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	PluginPrePublishPanel,
	PluginPostPublishPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { getPreviewJetpackAi } from '../../shared/ai-agents';
import JetpackPluginSidebar from '../../shared/jetpack-plugin-sidebar';
import '../ai-assistant-plugin/components/seo-enhancer';
import { canAutoEnhanceMetadata } from '../ai-assistant-plugin/components/seo-enhancer/can-auto-enhance-metadata';
import { isAiSeoEnabled } from '../ai-assistant-plugin/components/seo-enhancer/is-ai-seo-enabled';
import { useSeoModuleSettings } from '../ai-assistant-plugin/components/seo-enhancer/use-seo-module-settings';
import { useSeoRequests } from '../ai-assistant-plugin/components/seo-enhancer/use-seo-requests';
import AutoGenerateBox from './auto-generate-box';
import { SeoPlaceholder } from './components/placeholder';
import { SeoSkeletonLoader } from './components/skeleton-loader';
import SeoDescriptionPanel from './description-panel';
import GenerateAllBox from './generate-all-box';
import ImageAltText from './image-alt-text';
import SeoNoindexPanel from './noindex-panel';
import { HidePanelLink, ShowPanelLink } from './panel-visibility';
import SeoSchemaPanel from './schema-panel';
import SeoGenerateMenu from './seo-generate-menu';
import SeoTitlePanel from './title-panel';
import './editor.scss';

export const name = 'seo';

// On P2 this function is not available, causing an error
const supportsPublishSidebar =
	typeof globalSelect( editorStore ).isPublishSidebarOpened === 'function';

const isSeoEnhancerAvailable =
	getJetpackExtensionAvailability( 'ai-seo-enhancer' )?.available === true &&
	supportsPublishSidebar;

const canHaveAutoEnhance = canAutoEnhanceMetadata();

// The AI SEO feature covers manual and automatic generation alike (host and
// master gates folded in server-side); with it off the enhancer is not
// rendered at all.
// TEMPORARY, remove before merge: the review switcher can turn AI off for the site.
const isAiSeoFeatureEnabled = getPreviewJetpackAi() !== 'off' && isAiSeoEnabled();

// Separate component because `useSeoRequests` reaches the AI feature endpoint and a
// hook cannot be called conditionally — rendering it only where it can act keeps that
// request off every other editor load.
const SeoAutoEnhance = () => {
	const isPrePublishPanelOpen = useSelect(
		select => select( editorStore ).isPublishSidebarOpened?.(),
		[]
	);
	const { updateSeoData, isBusy } = useSeoRequests();
	const previousIsOpenRef = useRef( false );
	const { isEnabled: isAutoEnhanceEnabled, isToggling } = useSeoModuleSettings();

	useEffect( () => {
		if (
			isPrePublishPanelOpen &&
			! previousIsOpenRef.current &&
			! isBusy &&
			isAutoEnhanceEnabled &&
			! isToggling
		) {
			updateSeoData( { trigger: 'auto' } );
		}

		previousIsOpenRef.current = isPrePublishPanelOpen;
	}, [ isPrePublishPanelOpen, updateSeoData, isBusy, isAutoEnhanceEnabled, isToggling ] );

	return null;
};

// The same panel in every placement: generation first, then the fields it fills, then
// the settings AI never touches.
const SeoPanelContent = ( { placement } ) => {
	const canUseJetpackAi =
		isSeoEnhancerAvailable && ! getRequiredPlan( 'ai-seo-enhancer' ) && isAiSeoFeatureEnabled;

	const renderMenu = ( feature, label ) =>
		isAiSeoFeatureEnabled && (
			<SeoGenerateMenu
				features={ [ feature ] }
				canUseJetpackAi={ canUseJetpackAi }
				placement={ placement }
				// translators: %s: the field to generate, e.g. "SEO title".
				ariaLabel={ sprintf( __( 'Write: %s', 'jetpack' ), label ) }
			/>
		);

	return (
		<div className="jetpack-seo-panel__content">
			{ isAiSeoFeatureEnabled && (
				<GenerateAllBox placement={ placement } canUseJetpackAi={ canUseJetpackAi } />
			) }
			<SeoTitlePanel action={ renderMenu( 'seo-title', __( 'SEO title', 'jetpack' ) ) } />
			<SeoDescriptionPanel
				action={ renderMenu( 'seo-meta-description', __( 'SEO description', 'jetpack' ) ) }
			/>
			<ImageAltText action={ renderMenu( 'images-alt-text', __( 'Image alt text', 'jetpack' ) ) } />
			{ canUseJetpackAi && canHaveAutoEnhance && <AutoGenerateBox placement={ placement } /> }
			<SeoNoindexPanel />
			<SeoSchemaPanel />
			{ placement === 'document-settings' && <HidePanelLink placement={ placement } /> }
			{ placement === 'jetpack-sidebar' && <ShowPanelLink placement={ placement } /> }
		</div>
	);
};

const Seo = () => {
	const { isLoadingModules, isChangingStatus, isModuleActive, changeStatus } =
		useModuleStatus( 'seo-tools' );
	const isViewable = useSelect( select => {
		const postTypeName = select( editorStore ).getCurrentPostType();
		const postTypeObject = select( coreStore ).getPostType( postTypeName );

		return postTypeObject?.viewable;
	}, [] );

	// If the post type is not viewable, do not render my plugin.
	if ( ! isViewable ) {
		return null;
	}

	if ( ! isModuleActive ) {
		const moduleInactiveContent = isLoadingModules ? (
			<SeoSkeletonLoader />
		) : (
			<SeoPlaceholder
				changeStatus={ changeStatus }
				isModuleActive={ isModuleActive }
				isLoading={ isChangingStatus }
			/>
		);

		return (
			<>
				<JetpackPluginSidebar>
					<PanelBody
						title={ __( 'SEO & AI Search', 'jetpack' ) }
						initialOpen={ false }
						className="jetpack-seo-panel"
					>
						{ moduleInactiveContent }
					</PanelBody>
				</JetpackPluginSidebar>
				<PluginDocumentSettingPanel
					className="jetpack-seo-panel"
					title={ __( 'SEO & AI Search', 'jetpack' ) }
					name="jetpack-seo"
					icon={ <JetpackEditorPanelLogo /> }
				>
					{ moduleInactiveContent }
				</PluginDocumentSettingPanel>
			</>
		);
	}

	const jetpackSeoPublishPanelsProps = {
		icon: <JetpackEditorPanelLogo />,
		title: __( 'SEO', 'jetpack' ),
		initialOpen: isSeoEnhancerAvailable && isAiSeoFeatureEnabled,
	};

	return (
		<>
			<JetpackPluginSidebar>
				<PanelBody
					title={ __( 'SEO & AI Search', 'jetpack' ) }
					icon={ <JetpackEditorPanelLogo /> }
					className="jetpack-seo-panel"
				>
					<SeoPanelContent placement="jetpack-sidebar" />
				</PanelBody>
			</JetpackPluginSidebar>

			<PluginDocumentSettingPanel
				className="jetpack-seo-panel"
				title={ __( 'SEO & AI Search', 'jetpack' ) }
				name="jetpack-seo"
				icon={ <JetpackEditorPanelLogo /> }
			>
				<SeoPanelContent placement="document-settings" />
			</PluginDocumentSettingPanel>

			<PluginPrePublishPanel { ...jetpackSeoPublishPanelsProps }>
				<div className="jetpack-seo-panel">
					<SeoPanelContent placement="jetpack-prepublish-sidebar" />
				</div>
			</PluginPrePublishPanel>

			{ isSeoEnhancerAvailable && isAiSeoFeatureEnabled && (
				<PluginPostPublishPanel { ...jetpackSeoPublishPanelsProps }>
					<div className="jetpack-seo-panel">
						<SeoPanelContent placement="jetpack-postpublish-sidebar" />
					</div>
				</PluginPostPublishPanel>
			) }
		</>
	);
};

export const settings = {
	// Outside Seo, which returns early for non-viewable post types and an inactive
	// module — auto-enhance still has to run on those paths.
	render: () => (
		<>
			{ isSeoEnhancerAvailable && canHaveAutoEnhance && <SeoAutoEnhance /> }
			<Seo />
		</>
	),
};
