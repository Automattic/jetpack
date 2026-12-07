import useMediaDetails from '../../hooks/use-media-details';
import useMediaRestrictions from '../../hooks/use-media-restrictions';
import { NO_MEDIA_ERROR } from '../../hooks/use-media-restrictions/constants';
import useSocialMediaConnections from '../../hooks/use-social-media-connections';
import useValidatedMediaId from '../../hooks/use-validated-media-id';
import { InstagramNoMediaNotice } from './instagram-no-media-notice';
import { MediaRequirementsNotice } from './media-requirements-notice';
import type { FC } from 'react';

export const MediaValidationNotices: FC = () => {
	const { connections } = useSocialMediaConnections();
	const { validationErrors, isConvertible } = useMediaRestrictions(
		connections,
		useMediaDetails( useValidatedMediaId() )[ 0 ]
	);

	const invalidIds = Object.keys( validationErrors );

	if ( ! invalidIds.length ) {
		return null;
	}

	if ( Object.values( validationErrors ).includes( NO_MEDIA_ERROR ) ) {
		return <InstagramNoMediaNotice />;
	}

	if ( ! isConvertible ) {
		return <MediaRequirementsNotice validationErrors={ validationErrors } />;
	}

	return null;
};
