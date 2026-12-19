import { isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { getSiteFragment } from '@automattic/jetpack-shared-extension-utils';
import { TextareaControl, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Notice, Stack } from '@wordpress/ui';
import {
	EXPERIENCE,
	buildSearchTemplateUrl,
	getExperienceLabel,
} from 'components/experience-selector/constants';
import useAiAnswersSettings, { DEFAULT_PERSONALITY } from 'hooks/use-ai-answers-settings';
import useProductCheckoutWorkflow from 'hooks/use-product-checkout-workflow';
import useSearchSettings from 'hooks/use-search-settings';
import { STORE_ID } from 'store';
import './style.scss';

/**
 * AiAnswersTab component for configuring AI Answers settings.
 *
 * @return {import('react').ReactElement} AiAnswersTab component.
 */
export default function AiAnswersTab() {
	const supportsInstantSearch = useSelect(
		select => select( STORE_ID ).supportsInstantSearch(),
		[]
	);
	const isFreePlan = useSelect( select => select( STORE_ID ).isFreePlan(), [] );
	const blogID = useSelect( select => select( STORE_ID ).getBlogId(), [] );
	const siteAdminUrl = useSelect( select => select( STORE_ID ).getSiteAdminUrl(), [] );
	const { isBlockTheme, activeThemeStylesheet, searchTemplateEditorUrl, overlayTemplateEditorUrl } =
		useSelect(
			select => ( {
				isBlockTheme: select( STORE_ID ).isBlockTheme(),
				activeThemeStylesheet: select( STORE_ID ).getActiveThemeStylesheet(),
				searchTemplateEditorUrl: select( STORE_ID ).getSearchTemplateConfig().editorUrl,
				overlayTemplateEditorUrl: select( STORE_ID ).getBlockTemplateOverlayConfig().editorUrl,
			} ),
			[]
		);

	const {
		isAiAnswersEnabled,
		activeExperience,
		canShowAiAnswers,
		isSearchBlocksEnabled,
		isAiMasterEnabled,
		isAiAnswersSaved,
		setAiAnswersEnabled,
	} = useSearchSettings();

	// While the master switch is off the reported value is gated to false, so show
	// the saved choice instead of misreporting it back as off.
	const isToggleChecked = isAiMasterEnabled ? isAiAnswersEnabled : isAiAnswersSaved;

	// Locked while the master is off, matching the AI Features view: the saved
	// choice is shown but not editable. With the master on but an experience
	// that can't show answers, the toggle stays usable only to turn it off.
	const isToggleDisabled = ! isAiMasterEnabled || ( ! canShowAiAnswers && ! isAiAnswersEnabled );
	const isAiAnswersActive = isAiMasterEnabled && isAiAnswersEnabled && canShowAiAnswers;

	let templateLink = null;
	if ( activeExperience === EXPERIENCE.OVERLAY_BLOCKS && canShowAiAnswers ) {
		templateLink = {
			label: __( 'Edit the Search overlay', 'jetpack-search-pkg' ),
			href: overlayTemplateEditorUrl,
		};
	} else if ( activeExperience === EXPERIENCE.EMBEDDED && canShowAiAnswers ) {
		templateLink = {
			label: __( 'Edit search template', 'jetpack-search-pkg' ),
			href: isBlockTheme
				? buildSearchTemplateUrl( activeThemeStylesheet )
				: searchTemplateEditorUrl,
		};
	}

	const showBlockGuidance =
		supportsInstantSearch && ! isFreePlan && isAiMasterEnabled && templateLink;

	const { run: sendToCart } = useProductCheckoutWorkflow( {
		productSlug: 'jetpack_search',
		adminUrl: siteAdminUrl,
		redirectUri: 'admin.php?page=jetpack-search&just_upgraded=1',
		from: 'jetpack-search',
		siteSuffix: getSiteFragment(),
		blogID,
		isWpcom: isWpcomPlatformSite(),
	} );

	const { content, setContent, isSaving, isLoading, error, saved, isUnavailable, savePersonality } =
		useAiAnswersSettings();

	const settingsClassName = [
		'jp-search-ai-answers-tab__settings',
		isFreePlan || ! supportsInstantSearch ? 'jp-search-ai-answers-tab__settings--gated' : '',
	]
		.filter( Boolean )
		.join( ' ' );

	const savingLabel = __( 'Saving…', 'jetpack-search-pkg' );
	const saveLabel = __( 'Save', 'jetpack-search-pkg' );

	return (
		<div className="jp-search-ai-answers-tab">
			{ ( isFreePlan || ! supportsInstantSearch ) && (
				<div className="jp-search-ai-answers-tab__upsell">
					<div className="jp-search-dashboard-wrap">
						<div className="jp-search-dashboard-row">
							<div className="jp-search-ai-answers-tab__upsell-inner lg-col-span-8 md-col-span-6 sm-col-span-4">
								<h2 className="jp-search-ai-answers-tab__upsell-heading">
									{ __( 'Upgrade to use AI Answers', 'jetpack-search-pkg' ) }
								</h2>
								<ul className="jp-search-ai-answers-tab__upsell-bullets">
									<li>
										{ __(
											'Give visitors real answers, not just search results.',
											'jetpack-search-pkg'
										) }
									</li>
									<li>
										{ __( "Fills gaps when your content doesn't match.", 'jetpack-search-pkg' ) }
									</li>
									<li>
										{ __(
											'Serious, silly, or snarky — your personality, your search.',
											'jetpack-search-pkg'
										) }
									</li>
								</ul>
								<Button variant="solid" onClick={ sendToCart }>
									{ __( 'Upgrade now', 'jetpack-search-pkg' ) }
								</Button>
							</div>
						</div>
					</div>
				</div>
			) }

			<div className={ settingsClassName } data-testid="ai-answers-settings">
				<div className="jp-search-dashboard-wrap">
					<div className="jp-search-dashboard-row">
						<Stack
							direction="column"
							gap="lg"
							className="jp-search-ai-answers-tab__settings-inner lg-col-span-8 md-col-span-6 sm-col-span-4"
						>
							{ isLoading && <p>{ __( 'Loading…', 'jetpack-search-pkg' ) }</p> }
							{ supportsInstantSearch && ! isAiMasterEnabled && (
								<Notice.Root intent="warning">
									<Notice.Title>
										{ __( 'Jetpack AI is turned off for this site.', 'jetpack-search-pkg' ) }
									</Notice.Title>
									<Notice.Description>
										{ __(
											'Your AI Answers setting is saved and will apply again when AI is turned back on.',
											'jetpack-search-pkg'
										) }
									</Notice.Description>
								</Notice.Root>
							) }
							{ supportsInstantSearch && isAiMasterEnabled && ! canShowAiAnswers && (
								<Notice.Root intent="warning">
									<Notice.Title>
										{ __(
											'AI Answers are unavailable in your current search experience.',
											'jetpack-search-pkg'
										) }
									</Notice.Title>
									<Notice.Description>
										{ isSearchBlocksEnabled
											? sprintf(
													/* translators: %1$s and %2$s are search experience names, e.g. "Embedded search" and "Overlay search". */
													__( 'Select %1$s or %2$s on the Settings tab.', 'jetpack-search-pkg' ),
													getExperienceLabel( EXPERIENCE.EMBEDDED ),
													getExperienceLabel( EXPERIENCE.OVERLAY )
												)
											: __( 'Enable Instant Search on the Settings tab.', 'jetpack-search-pkg' ) }
									</Notice.Description>
								</Notice.Root>
							) }
							{ showBlockGuidance && (
								<Notice.Root intent="info">
									<Notice.Title>
										{ __(
											'Add the AI Answer block to your search template to show answers.',
											'jetpack-search-pkg'
										) }
									</Notice.Title>
									{ ! isAiAnswersEnabled && (
										<Notice.Description>
											{ __(
												'Turn on AI Answers to set the Personality below.',
												'jetpack-search-pkg'
											) }
										</Notice.Description>
									) }
									{ templateLink.href && (
										<Notice.Actions>
											<Notice.ActionLink href={ templateLink.href }>
												{ templateLink.label }
											</Notice.ActionLink>
										</Notice.Actions>
									) }
								</Notice.Root>
							) }
							<ToggleControl
								label={ __( 'Enable AI Answers', 'jetpack-search-pkg' ) }
								help={
									showBlockGuidance
										? __(
												'The AI Answer block shows answers wherever it is placed. Turn this on so the block uses your Personality. To stop answers, remove the block.',
												'jetpack-search-pkg'
											)
										: undefined
								}
								checked={ isToggleChecked }
								onChange={ setAiAnswersEnabled }
								className="jp-search-dashboard-toggle lg-col-span-12 md-col-span-8 sm-col-span-4"
								disabled={ isToggleDisabled }
							/>

							{ ! isLoading && ! isUnavailable && (
								<>
									{ error && <p className="jp-search-ai-answers-tab__error">{ error }</p> }
									<TextareaControl
										label={ __( 'Personality', 'jetpack-search-pkg' ) }
										value={ content }
										onChange={ setContent }
										placeholder={ DEFAULT_PERSONALITY }
										rows={ 10 }
										disabled={ isSaving || ! isAiAnswersActive }
									/>
									<div className="jp-search-ai-answers-tab__actions">
										<Button
											variant="solid"
											onClick={ savePersonality }
											disabled={ isSaving || ! isAiAnswersActive }
										>
											{ isSaving ? savingLabel : saveLabel }
										</Button>
										{ saved && (
											<span className="jp-search-ai-answers-tab__saved">
												{ __( 'Saved.', 'jetpack-search-pkg' ) }
											</span>
										) }
									</div>
								</>
							) }

							{ ! isLoading && isUnavailable && (
								<Notice.Root intent="warning">
									<Notice.Title>
										{ __(
											'Personality instructions are temporarily unavailable.',
											'jetpack-search-pkg'
										) }
									</Notice.Title>
									<Notice.Description>
										{ __( 'Please try again later or contact support.', 'jetpack-search-pkg' ) }
									</Notice.Description>
								</Notice.Root>
							) }
						</Stack>
					</div>
				</div>
			</div>
		</div>
	);
}
