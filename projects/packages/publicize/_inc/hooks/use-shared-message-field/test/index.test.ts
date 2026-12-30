import { siteHasFeature } from '@automattic/jetpack-script-data';
import { act, renderHook } from '@testing-library/react';
import { useSelect } from '@wordpress/data';
import useSocialMediaMessage from '../../use-social-media-message';
import { useSharedMessageField } from '../index';

jest.mock( '@automattic/jetpack-script-data', () => ( {
	...jest.requireActual( '@automattic/jetpack-script-data' ),
	siteHasFeature: jest.fn(),
} ) );

jest.mock( '@wordpress/data', () => {
	const actual = jest.requireActual( '@wordpress/data' );
	const mocks = { useSelect: jest.fn() };
	return new Proxy( actual, {
		get: ( target, property ) =>
			mocks[ property as keyof typeof mocks ] ?? target[ property as keyof typeof target ],
	} );
} );

jest.mock( '../../use-social-media-message', () => jest.fn() );

const SITE = 'New post: {title} {url}';

/**
 * Render the hook for a post's saved message and enabled connection templates.
 *
 * @param savedMessage - The post's saved message.
 * @param templates    - Templates of the enabled connections.
 * @return The rendered hook and the message update mock.
 */
function setup( savedMessage: string, templates: Array< string | undefined > ) {
	let saved = savedMessage;
	const updateMessage = jest.fn( ( text: string ) => {
		saved = text;
	} );
	( useSocialMediaMessage as jest.Mock ).mockImplementation( () => ( {
		message: saved,
		updateMessage,
	} ) );
	( useSelect as jest.Mock ).mockImplementation( selector =>
		selector( () => ( {
			getEnabledConnections: () => templates.map( template => ( { template } ) ),
			getSocialSettings: () => ( { messageTemplate: SITE } ),
		} ) )
	);
	return { ...renderHook( () => useSharedMessageField() ), updateMessage };
}

describe( 'useSharedMessageField', () => {
	beforeEach( () => {
		( siteHasFeature as jest.Mock ).mockImplementation(
			flag => flag === 'social-enhanced-publishing'
		);
	} );

	it.each( [
		[ 'the saved message', 'Typed', [ undefined ], 'Typed', true ],
		[ 'the site template when every account uses it', '', [ undefined, '  ' ], SITE, false ],
		[ 'nothing when an account has its own template', '', [ undefined, 'Own {url}' ], '', false ],
	] )( 'shows %s', ( _label, saved, templates, expected, hasSaved ) => {
		const { result } = setup( saved, templates );

		expect( result.current.message ).toBe( expected );
		expect( result.current.hasSavedMessage ).toBe( hasSaved );
	} );

	it.each( [
		[ 'saves an edit', 'Edited {url}', 'Edited {url}', 'Edited {url}' ],
		[ 'saves nothing for text matching the pre-fill', SITE, '', SITE ],
		[ 'keeps an emptied field empty', '', '', '' ],
	] )( '%s', ( _label, typed, stored, shown ) => {
		const { result, rerender, updateMessage } = setup( '', [ undefined ] );

		act( () => result.current.onChange( typed ) );
		rerender();

		expect( updateMessage ).toHaveBeenCalledWith( stored );
		expect( result.current.message ).toBe( shown );
	} );

	it( 'shows the saved message without a pre-fill on free sites', () => {
		( siteHasFeature as jest.Mock ).mockReturnValue( false );
		const { result } = setup( '', [ undefined ] );

		expect( result.current.message ).toBe( '' );
		expect( result.current.hasSavedMessage ).toBe( false );
	} );
} );
