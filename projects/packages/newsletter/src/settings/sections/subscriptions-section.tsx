/**
 * External dependencies
 */
import analytics from '@automattic/jetpack-analytics';
import CheckboxCard, { CheckboxCardGrid } from '@automattic/jetpack-components/checkbox-card';
import { getAdminUrl, getSiteType, isSimpleSite } from '@automattic/jetpack-script-data';
import { ToggleControl } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Card, Fieldset, Link, Stack, Text } from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
/**
 * Internal dependencies
 */
import { SUBSCRIPTIONS_SECTION_ID } from '../anchors';
import { getNewsletterScriptData } from '../script-data';
import {
	OverlayIllustration,
	PopupIllustration,
	EndOfPostIllustration,
	FloatingIllustration,
} from './placement-illustrations';
import PlacementPreviewLink from './placement-preview-link';
import { RULES_SETTING_BY_PLACEMENT } from './placement-rules';
import PlacementRulesDialog from './placement-rules-dialog';
import { useRuleTaxonomies } from './term-rules-field';
import type { RulesPlacement, RulesSetting, SubscribeFormRules } from './placement-rules';
import type { NewsletterSettings } from '../types';
import type { JSX, MouseEvent, ReactNode } from 'react';

// Static map from setting key -> readable placement slug, used as the
// `placement` field on `jetpack_newsletter_placement_toggle` and
// `jetpack_newsletter_placement_preview_click` Tracks events. Hoisted out of
// render so the analytics callbacks below stay referentially stable across
// renders — building it inline made `handlePlacementChange` /
// `handlePlacementPreviewClick` recompute every render, defeating their
// `useCallback` memoization. Keep in sync with the `placements` array.
const PLACEMENT_SLUG_BY_KEY: Record< string, string > = {
	jetpack_subscribe_overlay_enabled: 'overlay',
	sm_enabled: 'modal',
	jetpack_subscriptions_subscribe_post_end_enabled: 'post_end',
	jetpack_subscribe_floating_button_enabled: 'floating_button',
};

// The forms with an "Edit rules" link, and the setting that holds their rules.
const RULES_BY_KEY: Record< string, { placement: RulesPlacement; setting: RulesSetting } > = {
	jetpack_subscribe_overlay_enabled: {
		placement: 'overlay',
		setting: 'jetpack_subscribe_overlay_rules',
	},
	sm_enabled: {
		placement: 'modal',
		setting: 'jetpack_subscribe_modal_rules',
	},
	jetpack_subscribe_floating_button_enabled: {
		placement: 'floating_button',
		setting: 'jetpack_subscribe_floating_button_rules',
	},
};

// The Action Bar is a WordPress.com Simple feature, so its documentation only
// exists on the WordPress.com support site.
const ACTION_BAR_SUPPORT_URL = 'https://wordpress.com/support/action-bar/';

/**
 * Whether the post-comment subscription modal setting applies to this site.
 *
 * @param {NewsletterSettings} data - Current newsletter settings payload.
 * @return {boolean} True when the post-comment modal toggle should be shown.
 */
export function shouldShowCommentModalSetting( data: NewsletterSettings ): boolean {
	if ( isSimpleSite() ) {
		return data.enable_verbum_commenting !== false;
	}
	return Boolean( data.comments );
}

interface SubscriptionsSectionProps {
	data: NewsletterSettings;
	/**
	 * Last *persisted* settings, for placements whose preview only works once saved.
	 */
	savedData: NewsletterSettings | null;
	onChange: ( updates: Partial< NewsletterSettings > ) => void;
	/** Saves a form's rules at once, together with the section's staged changes. */
	onSaveRules: ( updates: Partial< NewsletterSettings > ) => void;
	onSave: () => void;
	isSaving: boolean;
	hasChanges: boolean;
	/** Setting keys staged in this section's changeset, fed into section_save analytics. */
	changedKeys?: string[];
	isNewsletterEnabled: boolean;
}

/**
 * Subscriptions Section Component
 *
 * Renders the four "Homepage and posts" placements as a 2×2 grid of
 * `CheckboxCard`s, plus inline Navigation / Comments toggle subgroups
 * inside the same card. Per-placement Tracks events fire alongside the
 * state update so we can see toggle activity before any save.
 *
 * @param {SubscriptionsSectionProps} props - Component props.
 * @return {JSX.Element} The subscriptions section.
 */
export function SubscriptionsSection( {
	data,
	savedData,
	onChange,
	onSaveRules,
	onSave,
	isSaving,
	hasChanges,
	changedKeys,
	isNewsletterEnabled,
}: SubscriptionsSectionProps ): JSX.Element {
	const siteType = getSiteType();
	const newsletterScriptData = getNewsletterScriptData();
	// Missing data means a Jetpack plugin that can't tell, so fail closed like the server does.
	const rulesReadOnly = ! newsletterScriptData?.subscribeFormRulesSupported;
	const showRules = Boolean( newsletterScriptData?.formRulesEnabled );
	const ruleTaxonomies = useRuleTaxonomies( showRules );
	const [ editingRules, setEditingRules ] = useState< RulesPlacement | null >( null );
	const closeRules = useCallback( () => setEditingRules( null ), [] );
	const handleEditRulesClick = useCallback( ( event: MouseEvent< HTMLAnchorElement > ) => {
		event.preventDefault();
		setEditingRules( event.currentTarget.dataset.placement as RulesPlacement );
	}, [] );
	const saveRules = useCallback(
		( next: SubscribeFormRules ) => {
			if ( editingRules ) {
				onSaveRules( { [ RULES_SETTING_BY_PLACEMENT[ editingRules ] ]: next } );
			}
			setEditingRules( null );
		},
		[ editingRules, onSaveRules ]
	);
	const editingRulesValue = editingRules
		? data[ RULES_SETTING_BY_PLACEMENT[ editingRules ] ]
		: undefined;
	const rulesDialogReady = !! editingRulesValue && !! ruleTaxonomies;
	const trackedForm = rulesDialogReady ? editingRules : null;

	useEffect( () => {
		if ( trackedForm ) {
			analytics.tracks.recordEvent( 'jetpack_newsletter_form_rules_open', {
				site_type: siteType,
				form: trackedForm,
			} );
		}
	}, [ siteType, trackedForm ] );

	const handleRulesUpgradeClick = useCallback( () => {
		if ( trackedForm ) {
			analytics.tracks.recordEvent( 'jetpack_newsletter_form_rules_upgrade_click', {
				site_type: siteType,
				form: trackedForm,
			} );
		}
	}, [ siteType, trackedForm ] );

	// Translation strings for save button.
	const savingText = __( 'Saving…', 'jetpack-newsletter' );
	const saveText = __( 'Save', 'jetpack-newsletter' );

	// Track section save with the keys that changed since the last save so
	// we can see what's actually in each user's batch (which placements
	// flipped, which navigation toggles moved) without firing a per-toggle
	// event on every click.
	const handleSave = useCallback( () => {
		analytics.tracks.recordEvent( 'jetpack_newsletter_section_save', {
			site_type: siteType,
			section: 'subscriptions',
			changed_keys: ( changedKeys ?? [] ).join( ',' ),
			change_count: ( changedKeys ?? [] ).length,
		} );
		onSave();
	}, [ changedKeys, onSave, siteType ] );

	const canShowBlockThemeEditorLinks =
		newsletterScriptData?.isBlockTheme && newsletterScriptData?.themeStylesheet;
	const canShowSubscriptionEditorLinks =
		newsletterScriptData?.isSubscriptionSiteEditSupported && newsletterScriptData?.themeStylesheet;

	// "Homepage and posts" placements rendered as a 2×2 grid of selectable
	// cards. Each entry carries the underlying boolean key + the site-editor
	// template that backs the "Preview and edit" link. The stable analytics
	// slug lives in `PLACEMENT_SLUG_BY_KEY` at module scope.
	const placements: Array< {
		key: keyof NewsletterSettings;
		title: string;
		illustration: ReactNode;
		previewUrl?: string;
		// The template it opens only gains the block once the setting is saved.
		previewNeedsSave?: boolean;
	} > = [
		{
			key: 'jetpack_subscribe_overlay_enabled',
			title: __( 'Subscription overlay on homepage', 'jetpack-newsletter' ),
			illustration: <OverlayIllustration />,
			previewUrl: canShowBlockThemeEditorLinks
				? addQueryArgs( getAdminUrl( 'site-editor.php' ), {
						postType: 'wp_template_part',
						postId: `${ newsletterScriptData.themeStylesheet }//jetpack-subscribe-overlay`,
						canvas: 'edit',
					} )
				: undefined,
		},
		{
			key: 'sm_enabled',
			title: __( 'Subscription pop-up in post', 'jetpack-newsletter' ),
			illustration: <PopupIllustration />,
			previewUrl: canShowBlockThemeEditorLinks
				? addQueryArgs( getAdminUrl( 'site-editor.php' ), {
						postType: 'wp_template_part',
						postId: `${ newsletterScriptData.themeStylesheet }//jetpack-subscribe-modal`,
						canvas: 'edit',
					} )
				: undefined,
		},
		{
			key: 'jetpack_subscriptions_subscribe_post_end_enabled',
			title: __( 'Subscribe block at the end of each post', 'jetpack-newsletter' ),
			illustration: <EndOfPostIllustration />,
			previewNeedsSave: true,
			previewUrl: canShowSubscriptionEditorLinks
				? addQueryArgs( getAdminUrl( 'site-editor.php' ), {
						postType: 'wp_template',
						postId: `${ newsletterScriptData.themeStylesheet }//single`,
						canvas: 'edit',
					} )
				: undefined,
		},
		{
			key: 'jetpack_subscribe_floating_button_enabled',
			title: __( 'Floating button on bottom corner', 'jetpack-newsletter' ),
			illustration: <FloatingIllustration />,
			previewUrl: canShowBlockThemeEditorLinks
				? addQueryArgs( getAdminUrl( 'site-editor.php' ), {
						postType: 'wp_template_part',
						postId: `${ newsletterScriptData.themeStylesheet }//jetpack-subscribe-floating-button`,
						canvas: 'edit',
					} )
				: undefined,
		},
	];

	const handlePlacementChange = useCallback(
		( key: string, next: boolean ) => {
			analytics.tracks.recordEvent( 'jetpack_newsletter_placement_toggle', {
				site_type: siteType,
				placement: PLACEMENT_SLUG_BY_KEY[ key ] ?? key,
				enabled: next,
			} );
			onChange( { [ key ]: next } as Partial< NewsletterSettings > );
		},
		[ onChange, siteType ]
	);

	const previewNeedsSaveReason =
		/* translators: Tooltip on a greyed-out "Preview and edit" link. "Save" is this section's Save button: use the same word as its label. */
		__( "You can preview and edit once you've clicked Save", 'jetpack-newsletter' );

	const handlePlacementPreviewClick = useCallback(
		( key: string ) => {
			analytics.tracks.recordEvent( 'jetpack_newsletter_placement_preview_click', {
				site_type: siteType,
				placement: PLACEMENT_SLUG_BY_KEY[ key ] ?? key,
			} );
		},
		[ siteType ]
	);

	const handleSubscribeNavToggle = useCallback(
		( next: boolean ) => onChange( { jetpack_subscriptions_subscribe_navigation_enabled: next } ),
		[ onChange ]
	);
	const handleLoginNavToggle = useCallback(
		( next: boolean ) => onChange( { jetpack_subscriptions_login_navigation_enabled: next } ),
		[ onChange ]
	);
	const handleSubscribeToSiteToggle = useCallback(
		( next: boolean ) => onChange( { stb_enabled: next } ),
		[ onChange ]
	);
	const handleSubscribeToCommentsToggle = useCallback(
		( next: boolean ) => onChange( { stc_enabled: next } ),
		[ onChange ]
	);
	const handleSubscribeModalOnCommentToggle = useCallback(
		( next: boolean ) => onChange( { jetpack_verbum_subscription_modal: next } ),
		[ onChange ]
	);
	const showCommentModalSetting = shouldShowCommentModalSetting( data );
	// The label reads positively, the option stores "hidden" — hence the negation.
	const handleActionBarToggle = useCallback(
		( next: boolean ) => onChange( { wpcom_hide_action_bar: ! next } ),
		[ onChange ]
	);
	const handleShareInviteToggle = useCallback(
		( next: boolean ) => onChange( { show_share_invite: next } ),
		[ onChange ]
	);

	// Editor link for the navigation block templates. Both Navigation toggles
	// open the same `index` template — the Subscribe block and the Subscriber
	// Login block are inserted side-by-side via the same template part.
	const navTemplateUrl = canShowSubscriptionEditorLinks
		? addQueryArgs( getAdminUrl( 'site-editor.php' ), {
				postType: 'wp_template',
				postId: `${ newsletterScriptData.themeStylesheet }//index`,
				canvas: 'edit',
			} )
		: undefined;

	const handleNavLinkClick = useCallback( () => {
		analytics.tracks.recordEvent( 'jetpack_newsletter_edit_link_click', {
			site_type: siteType,
			template: 'index',
		} );
	}, [ siteType ] );

	return (
		<Card.Root id={ SUBSCRIPTIONS_SECTION_ID }>
			<Card.Header>
				<Card.Title>{ __( 'Subscriptions', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack gap="lg" direction="column">
					<Text>
						{ __(
							'Automatically add subscription forms to your site and turn visitors into subscribers.',
							'jetpack-newsletter'
						) }
					</Text>
					<Fieldset.Root disabled={ ! isNewsletterEnabled }>
						<Stack gap="lg" direction="column">
							<Stack gap="sm" direction="column">
								<Text variant="heading-sm" render={ <h3 /> }>
									{ __( 'Homepage and posts', 'jetpack-newsletter' ) }
								</Text>
								{ ! newsletterScriptData?.isBlockTheme && (
									<Text variant="body-sm">
										{ __(
											'These subscription forms use a default design. You can only edit their text and appearance with a block theme.',
											'jetpack-newsletter'
										) }
									</Text>
								) }
								<CheckboxCardGrid>
									{ placements.map( placement => {
										const isChecked = Boolean( data[ placement.key ] );
										const awaitsSave = placement.previewNeedsSave && ! savedData?.[ placement.key ];
										const rules = RULES_BY_KEY[ placement.key ];
										const showPreview = isChecked && Boolean( placement.previewUrl );
										// Shown while the form is switched on, if the site's Jetpack knows the rules.
										const hasRules = Boolean(
											showRules && rules && isChecked && data[ rules.setting ]
										);
										return (
											<CheckboxCard
												key={ placement.key }
												id={ `placement-${ placement.key }` }
												name={ String( placement.key ) }
												title={ placement.title }
												illustration={ placement.illustration }
												checked={ isChecked }
												onChange={ handlePlacementChange }
												actions={
													showPreview || hasRules ? (
														<>
															{ showPreview && (
																<PlacementPreviewLink
																	href={ placement.previewUrl }
																	name={ String( placement.key ) }
																	// A new tab keeps unsaved changes, and the Save button, on this page.
																	openInNewTab={ hasChanges }
																	disabledReason={ awaitsSave ? previewNeedsSaveReason : undefined }
																	onClick={ handlePlacementPreviewClick }
																/>
															) }
															{ hasRules && (
																<Link
																	href="#"
																	data-placement={ rules.placement }
																	onClick={ handleEditRulesClick }
																>
																	{ __( 'Edit rules', 'jetpack-newsletter' ) }
																</Link>
															) }
														</>
													) : undefined
												}
												disabled={ ! isNewsletterEnabled }
											/>
										);
									} ) }
								</CheckboxCardGrid>
							</Stack>

							<Stack gap="sm" direction="column">
								<Text variant="heading-sm" render={ <h3 /> }>
									{ __( 'Navigation', 'jetpack-newsletter' ) }
								</Text>
								<Stack gap="md" direction="column">
									<ToggleControl
										__nextHasNoMarginBottom
										checked={ Boolean( data.jetpack_subscriptions_subscribe_navigation_enabled ) }
										onChange={ handleSubscribeNavToggle }
										label={
											<span>
												{ __( 'Add the Subscribe block to the navigation', 'jetpack-newsletter' ) }
												{ navTemplateUrl && (
													<>
														{ ' ' }
														<Link href={ navTemplateUrl } onClick={ handleNavLinkClick }>
															{ __( 'Preview and edit', 'jetpack-newsletter' ) }
														</Link>
													</>
												) }
											</span>
										}
									/>
									<ToggleControl
										__nextHasNoMarginBottom
										checked={ Boolean( data.jetpack_subscriptions_login_navigation_enabled ) }
										onChange={ handleLoginNavToggle }
										label={
											<span>
												{ __(
													'Add the Subscriber Login block to the navigation',
													'jetpack-newsletter'
												) }
												{ navTemplateUrl && (
													<>
														{ ' ' }
														<Link href={ navTemplateUrl } onClick={ handleNavLinkClick }>
															{ __( 'Preview and edit', 'jetpack-newsletter' ) }
														</Link>
													</>
												) }
											</span>
										}
									/>
								</Stack>
							</Stack>

							<Stack gap="sm" direction="column">
								<Text variant="heading-sm" render={ <h3 /> }>
									{ __( 'Comments', 'jetpack-newsletter' ) }
								</Text>
								<Stack gap="md" direction="column">
									<ToggleControl
										__nextHasNoMarginBottom
										checked={ Boolean( data.stb_enabled ) }
										onChange={ handleSubscribeToSiteToggle }
										label={ __(
											'Enable the "Subscribe to site" option on your comment form',
											'jetpack-newsletter'
										) }
									/>
									<ToggleControl
										__nextHasNoMarginBottom
										checked={ Boolean( data.stc_enabled ) }
										onChange={ handleSubscribeToCommentsToggle }
										label={ __(
											'Enable the "Subscribe to comments" option on your comment form',
											'jetpack-newsletter'
										) }
									/>
									{ showCommentModalSetting && (
										<ToggleControl
											__nextHasNoMarginBottom
											checked={ Boolean( data.jetpack_verbum_subscription_modal ) }
											onChange={ handleSubscribeModalOnCommentToggle }
											label={ __(
												'Enable subscription pop-up for commenters',
												'jetpack-newsletter'
											) }
										/>
									) }
								</Stack>
							</Stack>

							{ newsletterScriptData?.shareInviteEnabled && (
								<Stack gap="sm" direction="column">
									<Text variant="heading-sm" render={ <h3 /> }>
										{ __( 'Sharing', 'jetpack-newsletter' ) }
									</Text>
									<ToggleControl
										__nextHasNoMarginBottom
										checked={ data.show_share_invite !== false }
										onChange={ handleShareInviteToggle }
										label={ __( 'Show who shared a post', 'jetpack-newsletter' ) }
										help={ __(
											'When someone shares a post from your blog, invite visitors to subscribe to the person who shared it.',
											'jetpack-newsletter'
										) }
									/>
								</Stack>
							) }

							{ isSimpleSite() && (
								<Stack gap="sm" direction="column">
									<Text variant="heading-sm" render={ <h3 /> }>
										{ __( 'Action Bar', 'jetpack-newsletter' ) }
									</Text>
									<ToggleControl
										__nextHasNoMarginBottom
										checked={ ! data.wpcom_hide_action_bar }
										onChange={ handleActionBarToggle }
										label={
											<span>
												{ __(
													'Show the Action Bar on the front end of the site',
													'jetpack-newsletter'
												) }{ ' ' }
												<Link openInNewTab href={ ACTION_BAR_SUPPORT_URL }>
													{ __( 'Learn more', 'jetpack-newsletter' ) }
												</Link>
											</span>
										}
									/>
								</Stack>
							) }
						</Stack>
					</Fieldset.Root>
				</Stack>
				<div className="newsletter-card-footer">
					<Button
						onClick={ handleSave }
						disabled={ ! isNewsletterEnabled || isSaving || ! hasChanges }
						loading={ isSaving }
						loadingAnnouncement={ savingText }
					>
						{ saveText }
					</Button>
				</div>
				{ editingRules && rulesDialogReady && (
					<PlacementRulesDialog
						key={ editingRules }
						placement={ editingRules }
						rules={ editingRulesValue }
						taxonomies={ ruleTaxonomies }
						onSave={ saveRules }
						onClose={ closeRules }
						onUpgradeClick={ handleRulesUpgradeClick }
						readOnly={ rulesReadOnly }
					/>
				) }
			</Card.Content>
		</Card.Root>
	);
}
