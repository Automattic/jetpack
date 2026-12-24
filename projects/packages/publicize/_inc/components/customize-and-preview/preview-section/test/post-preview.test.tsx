import { render, screen } from '@testing-library/react';
import { PostPreview } from '../post-preview';
import type { ConnectionPreviewData } from '../../../../hooks/use-connection-preview-data';
import type { Connection } from '../../../../social-store/types';

jest.mock( '@automattic/social-previews', () => {
	const preview = ( { customText }: { customText: string } ) => (
		<pre data-testid="preview-text">{ customText }</pre>
	);
	return { BlueskyPostPreview: preview, FacebookLinkPreview: preview };
} );

jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: jest.fn( () => 'Example Site' ),
} ) );

jest.mock( '../../../form/instagram-no-media-notice', () => ( {
	InstagramNoMediaNotice: () => null,
} ) );

const connection = {
	connection_id: '123',
	display_name: 'Example Account',
	external_handle: '@example',
	profile_picture: 'https://example.com/avatar.jpg',
} as Connection;

const previewData: ConnectionPreviewData = {
	description: 'Description',
	excerpt: 'First paragraph.\n\nSecond paragraph.',
	hyperlinks: [],
	image: '',
	isLoading: false,
	isManualExcerpt: true,
	media: [],
	message: '',
	siteTitle: 'Example Site',
	title: 'Title',
	url: 'https://example.com/post',
};

describe( 'PostPreview', () => {
	it.each< [ Connection[ 'service_name' ], boolean, string ] >( [
		[ 'facebook', true, 'Title\n\nFirst paragraph.\n\nSecond paragraph.' ],
		[ 'facebook', false, 'Title\n\nFirst paragraph. Second paragraph.' ],
		[ 'bluesky', true, 'Title\n\nFirst paragraph.\n\nSecond paragraph.' ],
		[ 'bluesky', false, 'Title\n\nFirst paragraph.  Second paragraph.' ],
	] )(
		'%s keeps paragraph breaks only for a manual excerpt (manual: %s)',
		( serviceName, isManualExcerpt, expected ) => {
			render(
				<PostPreview
					connection={ { ...connection, service_name: serviceName } }
					previewData={ { ...previewData, isManualExcerpt } }
				/>
			);

			expect( screen.getByTestId( 'preview-text' ) ).toHaveTextContent( expected, {
				normalizeWhitespace: false,
			} );
		}
	);
} );
