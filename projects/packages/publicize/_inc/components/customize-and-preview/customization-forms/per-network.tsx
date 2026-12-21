import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { useCallback } from 'react';
import { store as socialStore } from '../../../social-store';
import { Connection } from '../../../social-store/types';
import { hasSocialPaidFeatures } from '../../../utils';
import { ResetToTemplateButton } from '../../form/reset-to-template-button';
import { SharePostForm, SharePostFormProps } from '../../form/share-post-form';

type PerNetworkCustomizationFormProps = {
	connection: Connection;
};

const FALLBACK_TEMPLATE_HELP = __(
	'A template will be used if this is empty.',
	'jetpack-publicize-pkg'
);

/**
 * Per-Network Customization Form component.
 *
 * @param {PerNetworkCustomizationFormProps} props - The component props.
 * @return - Per-Network Customization Form component.
 */
export function PerNetworkCustomizationForm( { connection }: PerNetworkCustomizationFormProps ) {
	const { customizeConnectionById } = useDispatch( socialStore );

	const hasPaidFeatures = hasSocialPaidFeatures();
	const hasOverride = connection.message !== undefined;

	/*
	 * Show the connection template until the author edits the field. Only an edit sets
	 * `connection.message`, so an untouched field keeps following the current template.
	 */
	const template = hasPaidFeatures ? ( connection.template ?? '' ) : '';
	const message = connection.message ?? template;

	/*
	 * Per-network values come strictly from the connection. We don't fall back to global
	 * media here — uncustomized connections leave `media_source` undefined, which
	 * MediaSectionV2 surfaces as the "Default" option (post-level OG drives the link
	 * preview at publish time).
	 */
	const mediaSource = connection.media_source;
	const attachedMedia = connection.attached_media ?? [];

	const handleMessageChange = useCallback(
		( msg: string ) => {
			customizeConnectionById( connection.connection_id, {
				message: msg === template ? undefined : msg,
			} );
		},
		[ connection.connection_id, customizeConnectionById, template ]
	);

	const handleResetMessage = useCallback( () => {
		customizeConnectionById( connection.connection_id, { message: undefined } );
	}, [ connection.connection_id, customizeConnectionById ] );

	const fallbackHelp = hasPaidFeatures ? (
		<>
			{ FALLBACK_TEMPLATE_HELP }
			{ hasOverride && (
				<>
					{ ' ' }
					<ResetToTemplateButton onClick={ handleResetMessage } />
				</>
			) }
		</>
	) : undefined;

	const handleMediaChange = useCallback< SharePostFormProps[ 'onMediaChange' ] >(
		updates => {
			customizeConnectionById( connection.connection_id, {
				attached_media: updates.attached_media,
				media_source: updates.media_source,
			} );
		},
		[ connection.connection_id, customizeConnectionById ]
	);

	return (
		<SharePostForm
			analyticsData={ { location: 'preview-modal' } }
			isInsideNavigatorModal
			disabled={ ! connection.enabled }
			message={ message }
			messageHelp={ fallbackHelp }
			onMessageChange={ handleMessageChange }
			attachedMedia={ attachedMedia }
			onMediaChange={ handleMediaChange }
			mediaSource={ mediaSource }
			attachmentToggleMode="hidden"
		/>
	);
}
