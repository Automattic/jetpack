import { SelectControl } from '@wordpress/components';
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

	return (
		<div className="jetpack-ai-preview-site-switcher">
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Preview as (review only)', 'jetpack' ) }
				value={ value }
				options={ [
					{ value: 'no-agent', label: __( 'Site without WordPress Agent', 'jetpack' ) },
					{ value: 'agent', label: __( 'Site with WordPress Agent', 'jetpack' ) },
				] }
				onChange={ onChange }
				help={ __( 'Reloads the editor. Save your changes first.', 'jetpack' ) }
			/>
		</div>
	);
}
