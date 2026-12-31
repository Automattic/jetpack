/* global wpcomGlobalStyles */
import { useDispatch } from '@wordpress/data';
import { useCallback, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { wpcomTrackEvent } from '../../common/tracks';
import { useGlobalStylesConfig } from './use-global-styles-config';

const trackEvent = ( eventName, isSiteEditor = true ) =>
	wpcomTrackEvent( eventName, {
		context: isSiteEditor ? 'site-editor' : 'post-editor',
		blog_id: wpcomGlobalStyles.wpcomBlogId,
	} );

/**
 * Hook for actions used by different notices.
 *
 * @param {object}  options              - Options object.
 * @param {boolean} options.isSiteEditor - Whether the notice is displayed in the site editor.
 * @param {string}  options.context      - The context where the notice is displayed, for tracking purposes.
 * @return {object} The shared notice actions.
 */
export default function useGlobalStyleNoticeActions( { isSiteEditor, context = 'edit_canvas' } ) {
	const { editEntityRecord } = useDispatch( 'core' );
	const { globalStylesId } = useGlobalStylesConfig();
	const helpCenterDispatch = useDispatch( 'automattic/help-center' );
	const setShowHelpCenter = helpCenterDispatch?.setShowHelpCenter;
	const setShowSupportDoc = helpCenterDispatch?.setShowSupportDoc;

	const trackUpgradeClick = useCallback( () => {
		if ( context === 'view_canvas' ) {
			trackEvent( 'calypso_global_styles_notice_view_canvas_upgrade_click', isSiteEditor );
		} else {
			trackEvent( 'calypso_global_styles_gating_notice_upgrade_click', isSiteEditor );
		}
	}, [ context, isSiteEditor ] );

	// Workaround: switch once https://github.com/WordPress/gutenberg/pull/86959 is available.
	const upgradePlan = useCallback( () => {
		window.open( wpcomGlobalStyles.upgradeUrl, '_blank' ).focus();
		trackUpgradeClick();
	}, [ trackUpgradeClick ] );

	const resetGlobalStyles = useCallback( () => {
		if ( ! globalStylesId ) {
			return;
		}

		editEntityRecord( 'root', 'globalStyles', globalStylesId, {
			styles: {},
			settings: {},
		} );

		if ( context === 'view_canvas' ) {
			trackEvent( 'calypso_global_styles_notice_view_canvas_reset_click', isSiteEditor );
		} else {
			trackEvent( 'calypso_global_styles_gating_notice_reset_click', isSiteEditor );
		}
	}, [ context, editEntityRecord, globalStylesId, isSiteEditor ] );

	const openLearnMoreAboutStylesDialog = useCallback( () => {
		if ( setShowHelpCenter && setShowSupportDoc ) {
			setShowHelpCenter( true );
			setShowSupportDoc(
				wpcomGlobalStyles.learnMoreAboutStylesUrl,
				wpcomGlobalStyles.learnMoreAboutStylesPostId
			);
		} else {
			window.open( wpcomGlobalStyles.learnMoreAboutStylesUrl, '_blank' ).focus();
		}

		if ( context === 'view_canvas' ) {
			trackEvent( 'calypso_global_styles_notice_view_canvas_learn_more_click', isSiteEditor );
		} else {
			trackEvent( 'calypso_global_styles_gating_notice_learn_more_click', isSiteEditor );
		}
	}, [ context, isSiteEditor, setShowHelpCenter, setShowSupportDoc ] );

	// Memoized so that callers can list the actions as hook dependencies.
	return useMemo(
		() => ( {
			trackUpgradeClick,
			learnMore: {
				label: __( 'Learn more', 'jetpack-mu-wpcom' ),
				onClick: openLearnMoreAboutStylesDialog,
				variant: 'link',
				noDefaultClasses: true,
			},
			reset: {
				/* translators: Resets the site styles. Site styles are the sitewide changes made in the Styles panel (Global Styles). Visitors only see them on a paid plan. */
				label: __( 'Reset site styles', 'jetpack-mu-wpcom' ),
				onClick: resetGlobalStyles,
				variant: 'secondary',
				noDefaultClasses: true,
			},
			upgrade: {
				label: __( 'Upgrade now', 'jetpack-mu-wpcom' ),
				onClick: upgradePlan,
				variant: 'primary',
				noDefaultClasses: true,
			},
		} ),
		[ openLearnMoreAboutStylesDialog, resetGlobalStyles, trackUpgradeClick, upgradePlan ]
	);
}
