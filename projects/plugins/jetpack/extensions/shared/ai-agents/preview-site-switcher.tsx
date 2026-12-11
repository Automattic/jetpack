import { SelectControl } from '@wordpress/components';
import { createPortal } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	getPreviewSiteType,
	PREVIEW_SITE_TYPE_KEY,
	realHasWordPressAgent,
} from './wordpress-agent';

/**
 * TEMPORARY, remove before merge: lets a reviewer see the panels as either kind of site.
 *
 * @return {object} The switcher.
 */
export default function PreviewSiteSwitcher() {
	const value = getPreviewSiteType() ?? ( realHasWordPressAgent() ? 'agent' : 'no-agent' );

	// The panels read the site type as they render, so a reload is the simplest way to apply it.
	const onChange = ( next: string ) => {
		window.localStorage.setItem( PREVIEW_SITE_TYPE_KEY, next );
		window.location.reload();
	};

	// On the body, so it floats over the editor whichever sidebar is open.
	return createPortal(
		<div className="jetpack-ai-preview-site-switcher">
			<SelectControl
				size="compact"
				label={ __( 'Preview as (review only)', 'jetpack' ) }
				value={ value }
				options={ [
					{ value: 'no-agent', label: __( 'Site without WordPress Agent', 'jetpack' ) },
					{ value: 'agent', label: __( 'Site with WordPress Agent', 'jetpack' ) },
				] }
				onChange={ onChange }
			/>
		</div>,
		document.body
	);
}
