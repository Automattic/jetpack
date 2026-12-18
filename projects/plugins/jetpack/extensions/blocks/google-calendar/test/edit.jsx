import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { GoogleCalendarEdit } from '../edit';

jest.mock( '@wordpress/components', () => {
	const actual = jest.requireActual( '@wordpress/components' );
	const mocks = {
		SandBox: props => <iframe title="Some title" { ...props } />,
	};
	return new Proxy( actual, {
		get( target, property ) {
			return mocks[ property ] ?? target[ property ];
		},
	} );
} );

// Mock @automattic/jetpack-script-data functions to allow isWpcomPlatformSite to be correctly used.
jest.mock( '@automattic/jetpack-script-data', () => {
	return {
		isWpcomPlatformSite: jest.fn().mockReturnValue( false ),
	};
} );

// Get access to the mock function for testing
const { isWpcomPlatformSite } = jest.requireMock( '@automattic/jetpack-script-data' );

describe( 'GoogleCalendarEdit', () => {
	const defaultClassName = 'wp-block-jetpack-google-calendar';
	const defaultAttributes = {
		url: 'https://calendar.google.com/calendar/embed?src=test.user%40a8c.com&ctz=Pacific%2FAuckland',
		height: '600',
		width: '800',
	};

	const emptyAttributes = {
		url: undefined,
		width: undefined,
		height: undefined,
	};

	const createErrorNotice = jest.fn();
	const removeAllNotices = jest.fn();
	const setAttributes = jest.fn();

	const defaultProps = {
		attributes: { ...defaultAttributes },
		setAttributes,
		clientId: 1,
		isMobile: false,
		isSelected: true,
		name: 'jetpack/google-calendar',
		noticeOperations: {
			removeAllNotices,
			createErrorNotice,
		},
	};

	beforeEach( () => {
		createErrorNotice.mockClear();
		removeAllNotices.mockClear();
		setAttributes.mockClear();
	} );

	test( 'displays placeholder when no url', () => {
		const emptyProps = { ...defaultProps, attributes: emptyAttributes };
		const { container } = render( <GoogleCalendarEdit { ...emptyProps } /> );

		expect(
			// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
			container.querySelector( `.${ defaultClassName }-placeholder-instructions` )
		).toBeInTheDocument();
		expect(
			// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
			container.querySelector( `.${ defaultClassName }-embed-form-editor` )
		).toBeInTheDocument();
		expect(
			// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
			container.querySelector( `.${ defaultClassName }-placeholder-links` )
		).toBeInTheDocument();

		// Check placeholder label, instructions and links.
		const label = screen.getByText( 'Google Calendar' );

		expect( label ).toBeInTheDocument();
		// eslint-disable-next-line testing-library/no-node-access
		expect( label.querySelector( 'svg' ) ).toBeInTheDocument();
		expect(
			screen.getByText( 'Enable Permissions for the calendar you want to share' )
		).toBeInTheDocument();
		expect(
			screen.getByText( 'Paste the embed code you copied from your Google Calendar below' )
		).toBeInTheDocument();

		const supportLink = screen.getByRole( 'link', { name: 'Learn more(opens in a new tab)' } );

		expect( supportLink ).toBeInTheDocument();
		expect( supportLink ).toHaveAttribute(
			'href',
			'https://jetpack.com/support/jetpack-blocks/google-calendar/'
		);

		// Check placeholder embed form.
		const textarea = screen.getByPlaceholderText( 'Enter URL or iframe to embed here…' );

		expect( textarea ).toBeInTheDocument();
		expect( textarea ).toHaveClass( 'components-placeholder__input' );
		expect( screen.getByLabelText( 'Google Calendar URL or iframe' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Embed' } ) ).toBeInTheDocument();
	} );

	test( 'renders wpcom support link if simple or atomic site', () => {
		isWpcomPlatformSite.mockImplementationOnce( () => true );

		const emptyProps = { ...defaultProps, attributes: emptyAttributes };
		render( <GoogleCalendarEdit { ...emptyProps } /> );

		const url = 'https://en.support.wordpress.com/wordpress-editor/blocks/google-calendar/';
		const supportLink = screen.getByRole( 'link', { name: 'Learn more(opens in a new tab)' } );
		expect( supportLink ).toBeInTheDocument();
		expect( supportLink ).toHaveAttribute( 'href', url );
	} );

	test( 'handles submitted embed codes', async () => {
		const user = userEvent.setup();
		const emptyProps = { ...defaultProps, attributes: emptyAttributes };
		render( <GoogleCalendarEdit { ...emptyProps } /> );

		const input = screen.getByPlaceholderText( 'Enter URL or iframe to embed here…' );
		const button = screen.getByRole( 'button', { name: 'Embed' } );

		await user.click( input );
		await user.paste( 'invalid-url' );
		await user.click( button );

		const errorMessage =
			"Your calendar couldn't be embedded. Please double check your URL or Embed Code. Please note, you need to use the 'Public URL' or 'Embed Code', the 'Shareable Link' will not work.";

		expect( createErrorNotice ).toHaveBeenCalledWith( errorMessage );
		expect( removeAllNotices ).toHaveBeenCalledTimes( 1 );

		await user.click( input );
		await user.paste( 'https://calendar.google.com/calendar?cid=Z2xlbi5kYXZpZXNAYThjLmNvbQ' );
		await user.click( button );

		const parsedEmbedUrl = 'https://calendar.google.com/calendar/embed?src=glen.davies%40a8c.com';

		expect( setAttributes ).toHaveBeenCalledWith( { url: parsedEmbedUrl } );
		expect( removeAllNotices ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'displays embedded calendar', () => {
		const { container } = render( <GoogleCalendarEdit { ...defaultProps } /> );
		const preview = screen.getByTitle( 'Google Calendar preview' );
		const { body } = preview.contentDocument;
		body.innerHTML = preview.getAttribute( 'html' );

		const iframe = within( body ).getByTitle( 'Google Calendar' );
		expect( iframe.tagName ).toBe( 'IFRAME' );
		expect( iframe ).toHaveAttribute( 'src', defaultAttributes.url );
		expect( iframe ).toHaveAttribute( 'height', defaultAttributes.height );
		expect( iframe ).toHaveAttribute( 'scrolling', 'no' );
		expect( iframe ).toHaveAttribute( 'frameborder', '0' );
		expect( iframe ).toHaveStyle( { borderWidth: '0px' } );

		expect(
			// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
			container.querySelector( '.block-library-embed__interactive-overlay' )
		).toBeInTheDocument();
	} );

	describe( 'does not build a frame for stored urls that are not allowed', () => {
		test.each( [
			[ 'javascript scheme', 'javascript:void(0)' ],
			[ 'data scheme', 'data:text/html,hello' ],
			[ 'non-Google https host', 'https://other.example.com/calendar/embed?src=x' ],
			[
				'longer host with the same prefix',
				'https://calendar.google.com.other.example.com/calendar/embed?src=x',
			],
			[ 'not HTTPS', 'http://calendar.google.com/calendar/embed?src=x' ],
		] )( 'falls back to the placeholder for %s', ( _label, url ) => {
			const props = { ...defaultProps, attributes: { ...defaultAttributes, url } };
			const { container } = render( <GoogleCalendarEdit { ...props } /> );

			// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
			expect( container.querySelector( 'iframe' ) ).not.toBeInTheDocument();
			expect(
				screen.getByPlaceholderText( 'Enter URL or iframe to embed here…' )
			).toBeInTheDocument();
		} );
	} );

	test( 'percent-encodes a quote in an allowed url', () => {
		const url = 'https://calendar.google.com/calendar/embed?src=x"y="z';
		const props = { ...defaultProps, attributes: { ...defaultAttributes, url } };
		const { container } = render( <GoogleCalendarEdit { ...props } /> );

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
		const html = container.querySelector( 'iframe' ).getAttribute( 'html' );

		expect( html ).not.toContain( '"y=' );
		expect( html ).toContain( '%22y=%22z' );
	} );

	test( 'omits overlay once clicked', async () => {
		const user = userEvent.setup();
		const deselectedProps = { ...defaultProps, isSelected: false };
		const { container } = render( <GoogleCalendarEdit { ...deselectedProps } /> );
		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
		const overlay = container.querySelector( '.block-library-embed__interactive-overlay' );

		expect( overlay ).toBeInTheDocument();

		await user.click( overlay );

		expect( overlay ).not.toBeInTheDocument();
	} );
} );
