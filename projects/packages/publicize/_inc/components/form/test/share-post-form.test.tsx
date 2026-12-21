import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { RegistryProvider } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { store as socialStore } from '../../../social-store';
import {
	clearMockedScriptData,
	connections,
	createRegistryWithStores,
	mockScriptData,
} from '../../../utils/test-utils';
import { SharePostForm, type SharePostFormProps } from '../share-post-form';

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	...jest.requireActual( '@automattic/jetpack-shared-extension-utils' ),
	useAnalytics: () => ( { recordEvent: jest.fn() } ),
} ) );
jest.mock( '../../media-section-v2', () => () => null );

const siteTemplate = 'New post: {title} {url}';
const savedMessage = 'Read my latest post';
const defaultMessageHelp = 'Leave empty to use the default message for each account.';

/**
 * Render the paid editor form with a saved shared message and one enabled account.
 * @param accountTemplate - The account's optional template.
 * @param props           - The form props.
 * @return The editor registry.
 */
function setupForm( accountTemplate?: string, props?: SharePostFormProps ) {
	mockScriptData( {
		site: { plan: { features: { active: [ 'social-enhanced-publishing' ] } } },
		user: { current_user: { capabilities: { manage_options: false } } },
		social: { settings: { messageTemplate: siteTemplate } },
	} );
	const registry = createRegistryWithStores( {
		meta: { jetpack_publicize_message: savedMessage },
	} );
	const social = registry.dispatch( socialStore );
	social.setConnections( [ { ...connections[ 0 ], enabled: true, template: accountTemplate } ] );
	social.finishResolution( 'getConnections', [] );

	render(
		<RegistryProvider value={ registry }>
			<SharePostForm { ...props } />
		</RegistryProvider>
	);
	return registry;
}

describe( 'SharePostForm', () => {
	afterEach( clearMockedScriptData );

	it.each( [
		[ 'the site template', undefined, siteTemplate, /^Supports placeholders like / ],
		[ 'account defaults', 'Account: {title}', '', defaultMessageHelp ],
	] )(
		'clears the saved message and restores %s on reset',
		async ( _, template, expectedMessage, expectedHelp ) => {
			const registry = setupForm( template );
			const field = screen.getByRole( 'textbox', { name: 'Message' } );
			const reset = screen.getByRole( 'button', { name: 'Reset to template' } );
			expect( field ).toHaveValue( savedMessage );

			await userEvent.click( reset );

			expect( registry.select( editorStore ).getEditedPostAttribute( 'meta' ) ).toEqual( {
				jetpack_publicize_message: '',
			} );
			expect( field ).toHaveValue( expectedMessage );
			expect( field ).toHaveAccessibleDescription( expectedHelp );
			expect(
				screen.queryByRole( 'button', { name: 'Reset to template' } )
			).not.toBeInTheDocument();
		}
	);

	it( 'keeps account-specific help when the account message is empty', () => {
		const accountHelp = 'A template will be used if this is empty.';
		setupForm( 'Account: {title}', { message: '', messageHelp: accountHelp } );

		const field = screen.getByRole( 'textbox', { name: 'Message' } );
		expect( field ).toHaveValue( '' );
		expect( field ).toHaveAccessibleDescription( accountHelp );
		expect( screen.queryByRole( 'button', { name: 'Reset to template' } ) ).not.toBeInTheDocument();
	} );
} );
