import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Button } from '@wordpress/ui';

// The plugin's registered name, then the document panel's own name.
export const SEO_DOCUMENT_PANEL = 'jetpack-seo/jetpack-seo';

const NOTICE_ID = 'jetpack-seo-panel-visibility';

/**
 * The post sidebar panel's on/off preference, the one Preferences › Panels also sets.
 *
 * @param {string} placement - Where the link sits, for Tracks.
 * @return {object} `isEnabled`, and `toggle( action )` to flip it.
 */
function useSeoDocumentPanel( placement ) {
	const { tracks } = useAnalytics();
	const { toggleEditorPanelEnabled } = useDispatch( editorStore );
	const isEnabled = useSelect(
		select => select( editorStore ).isEditorPanelEnabled( SEO_DOCUMENT_PANEL ),
		[]
	);

	const toggle = action => {
		tracks.recordEvent( 'jetpack_seo_panel_visibility', { action, placement } );
		toggleEditorPanelEnabled( SEO_DOCUMENT_PANEL );
	};

	return { isEnabled, toggle };
}

/**
 * Hides the SEO panel from the post sidebar for this user, with a way to undo it.
 *
 * @param {object} props           - Component props.
 * @param {string} props.placement - Where the link sits, for Tracks.
 * @return {object} The link.
 */
export function HidePanelLink( { placement } ) {
	const { toggle } = useSeoDocumentPanel( placement );
	const { createSuccessNotice } = useDispatch( noticesStore );

	const hide = () => {
		toggle( 'hide' );
		createSuccessNotice(
			__( 'SEO & AI Search is hidden here. It is still in the Jetpack sidebar.', 'jetpack' ),
			{
				type: 'snackbar',
				id: NOTICE_ID,
				actions: [ { label: __( 'Undo', 'jetpack' ), onClick: () => toggle( 'undo' ) } ],
			}
		);
	};

	return (
		<Button variant="unstyled" className="jetpack-seo-panel__visibility" onClick={ hide }>
			{ __( 'Hide from this sidebar', 'jetpack' ) }
		</Button>
	);
}

/**
 * Brings the SEO panel back to the post sidebar, shown only while it is hidden there.
 *
 * @param {object} props           - Component props.
 * @param {string} props.placement - Where the link sits, for Tracks.
 * @return {object|null} The link, or nothing while the panel is showing.
 */
export function ShowPanelLink( { placement } ) {
	const { isEnabled, toggle } = useSeoDocumentPanel( placement );
	const { createSuccessNotice } = useDispatch( noticesStore );

	if ( isEnabled ) {
		return null;
	}

	const show = () => {
		toggle( 'show' );
		createSuccessNotice( __( 'SEO & AI Search is back in the post sidebar.', 'jetpack' ), {
			type: 'snackbar',
			id: NOTICE_ID,
		} );
	};

	return (
		<Button variant="unstyled" className="jetpack-seo-panel__visibility" onClick={ show }>
			{ __( 'Show in the post sidebar', 'jetpack' ) }
		</Button>
	);
}
