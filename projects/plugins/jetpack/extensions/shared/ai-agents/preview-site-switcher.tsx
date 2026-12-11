import { useAiFeature } from '@automattic/jetpack-ai-client';
import { currentUserCan } from '@automattic/jetpack-script-data';
import { Button, SelectControl } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { createPortal } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as preferencesStore } from '@wordpress/preferences';
import { DISMISSED_PREFERENCE, PREFERENCE_SCOPE } from './connect-agent-box';
import {
	getPreviewJetpackAi,
	getPreviewRole,
	getPreviewSiteType,
	PREVIEW_JETPACK_AI_KEY,
	PREVIEW_ROLE_KEY,
	PREVIEW_SITE_TYPE_KEY,
	setPreview,
} from './preview';
import PreviewAgentChat from './preview-agent-chat';
import { realHasWordPressAgent } from './wordpress-agent';

/**
 * TEMPORARY, remove before merge: lets a design reviewer see the panels in every scenario.
 *
 * @return {object} The switcher.
 */
export default function PreviewSiteSwitcher() {
	const { set } = useDispatch( preferencesStore );
	const siteType = getPreviewSiteType() ?? ( realHasWordPressAgent() ? 'agent' : 'no-agent' );
	const { requireUpgrade } = useAiFeature();
	const jetpackAi = getPreviewJetpackAi() ?? ( requireUpgrade ? 'upgrade' : 'available' );
	const role = getPreviewRole() ?? ( currentUserCan( 'manage_options' ) ? 'admin' : 'editor' );

	// On the body, so it floats over the editor whichever sidebar is open.
	return createPortal(
		<>
			<PreviewAgentChat />
			<div className="jetpack-ai-preview-site-switcher">
				<SelectControl
					size="compact"
					label={ __( 'Preview site (review only)', 'jetpack' ) }
					value={ siteType }
					options={ [
						{ value: 'no-agent', label: __( 'No WordPress Agent', 'jetpack' ) },
						{ value: 'agent', label: __( 'WordPress Agent, ready', 'jetpack' ) },
						{
							value: 'agent-unavailable',
							label: __( 'WordPress Agent, not turned on', 'jetpack' ),
						},
					] }
					onChange={ value => setPreview( PREVIEW_SITE_TYPE_KEY, value ) }
				/>
				{ siteType === 'no-agent' && (
					<SelectControl
						size="compact"
						label={ __( 'Preview Jetpack AI', 'jetpack' ) }
						value={ jetpackAi }
						options={ [
							{ value: 'available', label: __( 'Requests left', 'jetpack' ) },
							{ value: 'upgrade', label: __( 'No plan or out of requests', 'jetpack' ) },
							{ value: 'off', label: __( 'Turned off for the site', 'jetpack' ) },
						] }
						onChange={ value => setPreview( PREVIEW_JETPACK_AI_KEY, value ) }
					/>
				) }
				<SelectControl
					size="compact"
					label={ __( 'Preview user', 'jetpack' ) }
					value={ role }
					options={ [
						{ value: 'admin', label: __( 'Administrator', 'jetpack' ) },
						{ value: 'editor', label: __( 'Editor or author', 'jetpack' ) },
					] }
					onChange={ value => setPreview( PREVIEW_ROLE_KEY, value ) }
				/>
				<Button
					variant="link"
					onClick={ () => set( PREFERENCE_SCOPE, DISMISSED_PREFERENCE, false ) }
				>
					{ __( 'Show the dismissed box again', 'jetpack' ) }
				</Button>
			</div>
		</>,
		document.body
	);
}
