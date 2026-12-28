import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { select } from '@wordpress/data';
import { PluginPreviewMenuItem } from '@wordpress/editor';
import { useState, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { send } from '@wordpress/icons';
import CommandPalette from './command-palette';
import { NewsletterPreviewModal } from './email-preview';
import NewsletterMenu from './menu';
import SubscribePanels from './panel';
import { shouldShowNewsletterMenu } from './should-show-newsletter-menu';

const useNewsletterPreview = () => {
	const [ isPreviewModalOpen, setIsPreviewModalOpen ] = useState( false );
	const postId = select( 'core/editor' ).getCurrentPostId();
	const { tracks } = useAnalytics();

	const openPreviewModal = useCallback(
		source => {
			setIsPreviewModalOpen( true );
			tracks.recordEvent( 'jetpack_newsletter_preview_opened', { source } );
		},
		[ tracks ]
	);

	const closePreviewModal = useCallback( () => {
		setIsPreviewModalOpen( false );
	}, [] );

	return { isPreviewModalOpen, openPreviewModal, closePreviewModal, postId };
};

export default function NewsletterEditor() {
	const { isPreviewModalOpen, openPreviewModal, closePreviewModal, postId } =
		useNewsletterPreview();

	return (
		<>
			<SubscribePanels openPreviewModal={ () => openPreviewModal( 'newsletter_panel' ) } />
			{ shouldShowNewsletterMenu() && (
				<>
					{ PluginPreviewMenuItem ? (
						<PluginPreviewMenuItem
							onClick={ () => openPreviewModal( 'preview_menu' ) }
							icon={ send }
						>
							{ __( 'Email preview', 'jetpack' ) }
						</PluginPreviewMenuItem>
					) : null }
					<NewsletterPreviewModal
						isOpen={ isPreviewModalOpen }
						onClose={ closePreviewModal }
						postId={ postId }
					/>
					<NewsletterMenu openPreviewModal={ () => openPreviewModal( 'newsletter_menu' ) } />
				</>
			) }
			<CommandPalette />
		</>
	);
}
