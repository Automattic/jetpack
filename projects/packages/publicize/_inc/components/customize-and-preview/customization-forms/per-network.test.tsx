import { siteHasFeature } from '@automattic/jetpack-script-data';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useDispatch } from '@wordpress/data';
import { PerNetworkCustomizationForm } from './per-network';
import type { Connection } from '../../../social-store/types';

jest.mock( '@automattic/jetpack-script-data', () => {
	const actual = jest.requireActual( '@automattic/jetpack-script-data' );
	return {
		...actual,
		siteHasFeature: jest.fn(),
	};
} );

jest.mock( '@wordpress/data', () => {
	const actual = jest.requireActual( '@wordpress/data' );
	const mocks = {
		useDispatch: jest.fn(),
	};

	return new Proxy( actual, {
		get( target, property ) {
			return mocks[ property as keyof typeof mocks ] ?? target[ property as keyof typeof target ];
		},
	} );
} );

const mockUsePostMeta = jest.fn();
jest.mock( '../../../hooks/use-post-meta', () => ( {
	usePostMeta: () => mockUsePostMeta(),
} ) );

jest.mock( '../../../hooks/use-featured-image', () => jest.fn( () => null ) );
jest.mock( '../../../hooks/use-media-details', () => jest.fn( () => [ null ] ) );

const mockSharePostForm = jest.fn();
jest.mock( '../../form/share-post-form', () => ( {
	SharePostForm: ( props: unknown ) => {
		mockSharePostForm( props );
		return null;
	},
} ) );

const mockUseDispatch = useDispatch as jest.Mock;
const mockSiteHasFeature = siteHasFeature as jest.Mock;

const baseConnection: Connection = {
	connection_id: 'connection-1',
	display_name: 'Example Connection',
	external_handle: '@example',
	external_id: 'external-1',
	profile_link: 'https://example.com/profile',
	profile_picture: 'https://example.com/profile.jpg',
	service_label: 'Facebook',
	service_name: 'facebook',
	shared: false,
	status: 'ok',
	wpcom_user_id: 123,
	enabled: true,
	attached_media: [ { id: 99, url: 'https://example.com/media.jpg', type: 'image/jpeg' } ],
};

/**
 * Render the form and return the props passed to SharePostForm.
 *
 * @param {Partial< Connection >} connectionOverrides - Partial connection values for the test case.
 * @return {Record< string, unknown >} Props passed to SharePostForm.
 */
function getSharePostFormProps( connectionOverrides: Partial< Connection > = {} ) {
	const connection = { ...baseConnection, ...connectionOverrides };
	render( <PerNetworkCustomizationForm connection={ connection } /> );
	return mockSharePostForm.mock.calls[ 0 ][ 0 ];
}

describe( 'PerNetworkCustomizationForm', () => {
	const mockCustomizeConnectionById = jest.fn();
	let globalMessage = '';
	let hasPaidFeatures = true;

	beforeEach( () => {
		jest.clearAllMocks();

		globalMessage = '';
		hasPaidFeatures = true;

		mockUseDispatch.mockReturnValue( {
			customizeConnectionById: mockCustomizeConnectionById,
		} );

		mockUsePostMeta.mockImplementation( () => ( {
			attachedMedia: [],
			shareMessage: globalMessage,
			mediaSource: undefined,
		} ) );

		mockSiteHasFeature.mockImplementation( flag => {
			return flag === 'social-enhanced-publishing' ? hasPaidFeatures : false;
		} );
	} );

	it.each( [
		[
			'a saved override',
			'Manual per-post override',
			'{title} {url}',
			'Manual per-post override',
			true,
		],
		[ 'an explicitly empty override', '', '{title} {url}', '', true ],
		[
			'the connection template when untouched',
			undefined,
			'{title} {url}',
			'{title} {url}',
			false,
		],
		[ 'empty when untouched without a template', undefined, '', '', false ],
	] )( 'shows %s', ( _label, message, template, expected, showsReset ) => {
		globalMessage = 'Global custom message';

		const { messageHelp, message: shown } = getSharePostFormProps( { message, template } );
		render( <>{ messageHelp }</> );

		expect( shown ).toBe( expected );
		expect( screen.getByText( /A template will be used if this is empty\./ ) ).toBeInTheDocument();
		expect( Boolean( screen.queryByRole( 'button', { name: 'Reset to template' } ) ) ).toBe(
			showsReset
		);
	} );

	it( 'removes the override when resetting to the template', async () => {
		const { messageHelp } = getSharePostFormProps( {
			message: 'Manual per-post override',
			template: '{title} {url}',
		} );
		render( <>{ messageHelp }</> );

		await userEvent.click( screen.getByRole( 'button', { name: 'Reset to template' } ) );

		expect( mockCustomizeConnectionById ).toHaveBeenCalledWith( 'connection-1', {
			message: undefined,
		} );
	} );

	it.each( [
		[ 'saves an edit', 'Edited {url}', 'Edited {url}' ],
		[ 'saves nothing for text matching the template', '{title} {url}', undefined ],
	] )( '%s', ( _label, typed, stored ) => {
		const { onMessageChange } = getSharePostFormProps( { template: '{title} {url}' } );

		onMessageChange( typed );

		expect( mockCustomizeConnectionById ).toHaveBeenCalledWith( 'connection-1', {
			message: stored,
		} );
	} );

	it( 'omits the helper text when the site lacks paid features', () => {
		hasPaidFeatures = false;
		globalMessage = 'Global custom message';

		const sharePostFormProps = getSharePostFormProps( {
			message: undefined,
			template: '{title} {url}',
		} );

		expect( sharePostFormProps.message ).toBe( '' );
		expect( sharePostFormProps.messageHelp ).toBeUndefined();
	} );
} );
