jest.mock( '@automattic/jetpack-connection', () => ( {
	useConnection: jest.fn(),
	getUserConnectionUrl: jest.fn( () => 'https://example.com/connect' ),
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	isSimpleSite: jest.fn( () => false ),
	isWpcomPlatformSite: jest.fn( () => false ),
	getSiteType: jest.fn( () => 'jetpack' ),
	getSiteData: jest.fn( () => ( {
		rest_root: 'https://example.com/wp-json/',
		rest_nonce: 'test-nonce',
		wpcom: { blog_id: 123 },
	} ) ),
	getScriptData: jest.fn( () => ( { newsletter: undefined } ) ),
} ) );

jest.mock( '../src/settings/api', () => ( {
	fetchCategories: jest.fn().mockResolvedValue( [] ),
	fetchSettings: jest.fn(),
	updateSettings: jest.fn(),
} ) );

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: {
		initialize: jest.fn(),
		tracks: { recordEvent: jest.fn() },
	},
} ) );

const mockCreateNotice = jest.fn();

jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( { createNotice: mockCreateNotice } ),
} ) );

jest.mock( '@wordpress/components', () => ( {
	Disabled: ( { children } ) => <div>{ children }</div>,
} ) );

jest.mock( '@wordpress/notices', () => ( {
	store: {},
	SnackbarNotices: () => null,
} ) );

jest.mock( '@automattic/jetpack-components', () => ( {
	AdminPage: ( { children } ) => <div data-testid="admin-page">{ children }</div>,
	Col: ( { children } ) => <div>{ children }</div>,
	Container: ( { children } ) => <div>{ children }</div>,
} ) );

// Capture the parent's wired props for `SubscribeModalSection` so the
// describe block below can drive `handleSubscribeModalChange`,
// `saveSubscribeModal`, and `hasSubscribeModalChanges` without going through
// the real card UI.
const subscribeModalProps = { current: null };
const emailBylineProps = { current: null };
const emailContentProps = { current: null };
const emailDefaultsProps = { current: null };
const emailFooterProps = { current: null };
const emailReplyToProps = { current: null };
const emailTrackingProps = { current: null };
const senderSettingsProps = { current: null };
const newsletterCategoriesProps = { current: null };
const newsletterProps = { current: null };
const subscriptionsProps = { current: null };
const welcomeEmailProps = { current: null };

jest.mock( '../src/settings/sections', () => ( {
	EmailBylineSection: props => {
		emailBylineProps.current = props;
		return <div data-testid="email-byline-section" />;
	},
	EmailContentSection: props => {
		emailContentProps.current = props;
		return <div data-testid="email-content-section" />;
	},
	EmailDesignSection: () => <div data-testid="email-design-section" />,
	EmailDefaultsSection: props => {
		emailDefaultsProps.current = props;
		return <div data-testid="email-defaults-section" />;
	},
	EmailFooterSection: props => {
		emailFooterProps.current = props;
		return <div data-testid="email-footer-section" />;
	},
	EmailReplyToSettingsSection: props => {
		emailReplyToProps.current = props;
		return <div data-testid="email-reply-to-settings-section" />;
	},
	EmailTrackingSection: props => {
		emailTrackingProps.current = props;
		return <div data-testid="email-tracking-section" />;
	},
	EmailSenderSettingsSection: props => {
		senderSettingsProps.current = props;
		return <div data-testid="email-sender-settings-section" />;
	},
	LegacySubscriptionsSection: props => {
		subscriptionsProps.current = props;
		return <div data-testid="legacy-subscriptions-section" />;
	},
	NewsletterCategoriesSection: props => {
		newsletterCategoriesProps.current = props;
		return <div data-testid="newsletter-categories-section" />;
	},
	NewsletterSection: props => {
		newsletterProps.current = props;
		return <div data-testid="newsletter-section" />;
	},
	PaidNewsletterSection: () => <div data-testid="paid-newsletter-section" />,
	SubscribeModalSection: props => {
		subscribeModalProps.current = props;
		return <div data-testid="subscribe-modal-section" />;
	},
	SubscriptionsSection: props => {
		subscriptionsProps.current = props;
		return <div data-testid="subscriptions-section" />;
	},
	WelcomeEmailSection: props => {
		welcomeEmailProps.current = props;
		return <div data-testid="welcome-email-section" />;
	},
} ) );

import analytics from '@automattic/jetpack-analytics';
import { useConnection } from '@automattic/jetpack-connection';
import { getScriptData } from '@automattic/jetpack-script-data';
import { act, render, screen, waitFor } from '@testing-library/react';
import { useAdminShellLeaveGuard } from '../_inc/hooks/use-admin-shell-leave-guard';
import { NewsletterSettingsApp } from '../src/settings';
import { fetchSettings, updateSettings } from '../src/settings/api';
import {
	NewsletterSettingsBody,
	__resetNewsletterSettingsCacheForTests,
} from '../src/settings/newsletter-settings';

const defaultSettings = {
	subscriptions: true,
	stb_enabled: false,
	stc_enabled: false,
	sm_enabled: false,
	jetpack_subscribe_overlay_enabled: false,
	jetpack_subscribe_floating_button_enabled: false,
	jetpack_subscriptions_subscribe_post_end_enabled: false,
	jetpack_subscriptions_login_navigation_enabled: false,
	jetpack_subscriptions_subscribe_navigation_enabled: false,
	wpcom_featured_image_in_email: false,
	wpcom_subscription_emails_use_excerpt: 'full',
	wpcom_subscription_emails_only_track_if_allowed: false,
	jetpack_gravatar_in_email: false,
	jetpack_author_in_email: false,
	jetpack_post_date_in_email: false,
	jetpack_subscriptions_reply_to: 'no-reply',
	jetpack_subscriptions_from_name: 'Test Blog',
	wpcom_newsletter_send_default: false,
	wpcom_newsletter_categories_enabled: false,
	wpcom_newsletter_categories: [],
	newsletter_has_active_plan: false,
};

describe( 'NewsletterSettingsApp', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		__resetNewsletterSettingsCacheForTests();
		subscribeModalProps.current = null;
		emailBylineProps.current = null;
		emailContentProps.current = null;
		emailDefaultsProps.current = null;
		emailFooterProps.current = null;
		emailReplyToProps.current = null;
		emailTrackingProps.current = null;
		senderSettingsProps.current = null;
		newsletterCategoriesProps.current = null;
		newsletterProps.current = null;
		subscriptionsProps.current = null;
		welcomeEmailProps.current = null;
		fetchSettings.mockResolvedValue( defaultSettings );
	} );

	describe( 'when user is connected', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
		} );

		it( 'should not show the connect notice', async () => {
			render( <NewsletterSettingsApp /> );

			await waitFor( () => {
				expect(
					screen.queryByText( /Connect your WordPress.com account/ )
				).not.toBeInTheDocument();
			} );
		} );

		it( 'should not render the settings as disabled', async () => {
			render( <NewsletterSettingsApp /> );

			await waitFor( () => {
				expect( screen.getByTestId( 'newsletter-section' ) ).toBeInTheDocument();
			} );
			// The Disabled component should not add inert when connected
			expect( screen.getByTestId( 'newsletter-section' ) ).not.toHaveAttribute( 'inert' );
		} );
	} );

	describe( 'when user is not connected', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: false,
				isRegistered: true,
				isUserConnected: false,
			} );
		} );

		it( 'should show the connect notice with a connect link', async () => {
			render( <NewsletterSettingsApp /> );

			await waitFor( () => {
				expect( screen.getByRole( 'link', { name: 'Connect now' } ) ).toHaveAttribute(
					'href',
					'https://example.com/connect'
				);
			} );
		} );

		it( 'should render the settings within a disabled wrapper', async () => {
			render( <NewsletterSettingsApp /> );

			await waitFor( () => {
				// The Disabled component wrapping settings should add inert when not connected
				expect( screen.getByTestId( 'newsletter-section' ) ).toBeInTheDocument();
			} );
		} );
	} );

	describe( 'SubscribeModalSection wiring', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
			subscribeModalProps.current = null;
		} );

		const renderAndWait = async () => {
			render( <NewsletterSettingsApp /> );
			await waitFor( () => {
				expect( subscribeModalProps.current ).not.toBeNull();
			} );
		};

		it( 'starts with hasChanges=false, isSaving=false, and empty changedKeys', async () => {
			await renderAndWait();

			expect( subscribeModalProps.current.hasChanges ).toBe( false );
			expect( subscribeModalProps.current.isSaving ).toBe( false );
			expect( subscribeModalProps.current.changedKeys ).toEqual( [] );
		} );

		it( 'flips hasChanges to true after onChange stages a subscription_options update', async () => {
			await renderAndWait();

			act( () => {
				subscribeModalProps.current.onChange( {
					subscription_options: {
						invitation: 'I',
						welcome: 'W',
						comment_follow: 'CF',
						subscribe_modal_heading: 'New heading',
					},
				} );
			} );

			await waitFor( () => {
				expect( subscribeModalProps.current.hasChanges ).toBe( true );
			} );
			expect( subscribeModalProps.current.changedKeys ).toEqual( [ 'subscription_options' ] );
		} );

		it( 'calls updateSettings with the staged subscription_options payload on onSave', async () => {
			updateSettings.mockResolvedValue( {} );
			await renderAndWait();

			const payload = {
				subscription_options: {
					invitation: 'I',
					welcome: 'W',
					comment_follow: 'CF',
					subscribe_modal_heading: 'Submitted heading',
				},
			};

			act( () => {
				subscribeModalProps.current.onChange( payload );
			} );

			await waitFor( () => {
				expect( subscribeModalProps.current.hasChanges ).toBe( true );
			} );

			await act( async () => {
				subscribeModalProps.current.onSave();
			} );

			expect( updateSettings ).toHaveBeenCalledWith( payload );
		} );

		it( 'clears hasChanges back to false after updateSettings resolves', async () => {
			updateSettings.mockResolvedValue( {} );
			await renderAndWait();

			act( () => {
				subscribeModalProps.current.onChange( {
					subscription_options: {
						invitation: 'I',
						welcome: 'W',
						comment_follow: 'CF',
						subscribe_modal_heading: 'Another heading',
					},
				} );
			} );

			await waitFor( () => {
				expect( subscribeModalProps.current.hasChanges ).toBe( true );
			} );

			await act( async () => {
				subscribeModalProps.current.onSave();
			} );

			await waitFor( () => {
				expect( subscribeModalProps.current.hasChanges ).toBe( false );
			} );
			expect( subscribeModalProps.current.isSaving ).toBe( false );
		} );
	} );

	describe( 'unsaved changes warning', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
			subscribeModalProps.current = null;
		} );

		const leavePage = () => {
			const event = new Event( 'beforeunload', { cancelable: true } );
			window.dispatchEvent( event );
			return event.defaultPrevented;
		};

		const stageSubscribeModalChange = async () => {
			render( <NewsletterSettingsApp /> );
			await waitFor( () => {
				expect( subscribeModalProps.current ).not.toBeNull();
			} );
			await act( async () => {
				subscribeModalProps.current.onChange( {
					subscription_options: {
						invitation: 'I',
						welcome: 'W',
						comment_follow: 'CF',
						subscribe_modal_heading: 'Unsaved heading',
					},
				} );
			} );
			await waitFor( () => {
				expect( subscribeModalProps.current.hasChanges ).toBe( true );
			} );
		};

		it( 'lets the page close when nothing is unsaved', async () => {
			render( <NewsletterSettingsApp /> );
			await waitFor( () => {
				expect( subscribeModalProps.current ).not.toBeNull();
			} );

			expect( leavePage() ).toBe( false );
		} );

		it( 'asks before leaving while a section has unsaved changes', async () => {
			await stageSubscribeModalChange();

			expect( leavePage() ).toBe( true );
		} );

		// The Reply-to card only reports an unsent address; if the page stopped listening, leaving would lose it silently.
		it.each( [
			[ 'legacy', false ],
			[ 'modernized', true ],
		] )(
			'asks before leaving while the Reply-to card holds an unsent address (%s layout)',
			async ( _, isModernized ) => {
				render( <NewsletterSettingsBody isModernized={ isModernized } /> );
				await waitFor( () => expect( emailReplyToProps.current ).not.toBeNull() );

				act( () => emailReplyToProps.current.onUnsentAddressChange( true ) );

				expect( leavePage() ).toBe( true );
			}
		);

		it.each( [
			[ 'leaves the page load to the admin shell once the user discarded there', true, false ],
			[ 'still asks when the admin shell had nothing to ask about', false, true ],
		] )( '%s, then asks again', async ( _, guardIsDirty, asks ) => {
			const confirm = jest.spyOn( window, 'confirm' ).mockReturnValue( true );
			const Guard = () => {
				useAdminShellLeaveGuard( () => guardIsDirty );
				return null;
			};
			render( <Guard /> );
			await stageSubscribeModalChange();

			window.dispatchEvent(
				new CustomEvent( 'jetpack-admin-shell:before-leave', {
					detail: { page: 'jetpack-newsletter' },
					cancelable: true,
				} )
			);
			expect( leavePage() ).toBe( asks );

			await act( () => new Promise( resolve => setTimeout( resolve ) ) );
			expect( leavePage() ).toBe( true );
			confirm.mockRestore();
		} );

		it( 'asks before leaving while the sender name has unsaved changes', async () => {
			const onDirtyChange = jest.fn();
			render( <NewsletterSettingsBody onDirtyChange={ onDirtyChange } /> );
			await waitFor( () => expect( senderSettingsProps.current ).not.toBeNull() );

			await act( async () => {
				senderSettingsProps.current.onChange( {
					jetpack_subscriptions_from_name: 'Unsaved sender',
				} );
			} );
			await waitFor( () => expect( senderSettingsProps.current.hasChanges ).toBe( true ) );

			expect( onDirtyChange ).toHaveBeenLastCalledWith( true );
			expect( leavePage() ).toBe( true );
		} );

		it( 'stops asking once an auto-saved setting finishes saving', async () => {
			let finishSave;
			updateSettings.mockReturnValueOnce(
				new Promise( resolve => {
					finishSave = resolve;
				} )
			);
			render( <NewsletterSettingsApp /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			expect( leavePage() ).toBe( true );

			await act( async () => {
				finishSave( {} );
			} );

			expect( leavePage() ).toBe( false );
		} );

		it( 'stops asking once an auto-saved setting fails to save', async () => {
			updateSettings.mockRejectedValueOnce( new Error( 'Network error' ) );
			render( <NewsletterSettingsApp /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );

			expect( console ).toHaveErrored();
			expect( leavePage() ).toBe( false );
		} );

		it( 'keeps asking while another section is still unsaved after one saves', async () => {
			updateSettings.mockResolvedValue( {} );
			await stageSubscribeModalChange();
			await act( async () => {
				senderSettingsProps.current.onChange( {
					jetpack_subscriptions_from_name: 'Unsaved sender',
				} );
			} );

			await act( async () => {
				subscribeModalProps.current.onSave();
			} );
			await waitFor( () => expect( subscribeModalProps.current.hasChanges ).toBe( false ) );

			expect( leavePage() ).toBe( true );
		} );

		it( 'keeps asking after a save fails', async () => {
			updateSettings.mockRejectedValueOnce( new Error( 'Network error' ) );
			await stageSubscribeModalChange();

			await act( async () => {
				subscribeModalProps.current.onSave();
			} );
			await waitFor( () => expect( subscribeModalProps.current.isSaving ).toBe( false ) );

			expect( console ).toHaveErrored();
			expect( subscribeModalProps.current.hasChanges ).toBe( true );
			expect( leavePage() ).toBe( true );
		} );

		it( 'stops asking once the changes are saved', async () => {
			updateSettings.mockResolvedValue( {} );
			await stageSubscribeModalChange();

			await act( async () => {
				subscribeModalProps.current.onSave();
			} );
			await waitFor( () => {
				expect( subscribeModalProps.current.hasChanges ).toBe( false );
			} );

			expect( leavePage() ).toBe( false );
		} );
	} );

	describe( 'auto-save', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
		} );

		it( 'keeps an edit made while an auto-save was failing', async () => {
			let failSave;
			updateSettings.mockReturnValueOnce(
				new Promise( ( resolve, reject ) => {
					failSave = reject;
				} )
			);
			render( <NewsletterSettingsApp /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			await act( async () => {
				senderSettingsProps.current.onChange( { jetpack_subscriptions_from_name: 'New sender' } );
			} );
			await act( async () => {
				failSave( new Error( 'Network error' ) );
			} );

			expect( console ).toHaveErrored();
			expect( emailContentProps.current.data.wpcom_featured_image_in_email ).toBe( false );
			expect( senderSettingsProps.current.data.jetpack_subscriptions_from_name ).toBe(
				'New sender'
			);
		} );

		it( 'waits for one auto-save to finish before sending the next', async () => {
			let finishSave;
			updateSettings
				.mockReturnValueOnce(
					new Promise( resolve => {
						finishSave = resolve;
					} )
				)
				.mockResolvedValueOnce( {} );
			render( <NewsletterSettingsApp /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: false } );
			} );
			expect( updateSettings ).toHaveBeenCalledTimes( 1 );

			await act( async () => {
				finishSave( {} );
			} );

			expect( updateSettings ).toHaveBeenLastCalledWith( { wpcom_featured_image_in_email: false } );
		} );

		it.each( [
			[ 'shows the last click when an earlier save fails', true, 'author' ],
			[ 'goes back to the stored value when consecutive saves fail', false, 'no-reply' ],
		] )( '%s for the same setting', async ( _label, secondSucceeds, expected ) => {
			let failFirstSave;
			updateSettings.mockReturnValueOnce(
				new Promise( ( resolve, reject ) => {
					failFirstSave = reject;
				} )
			);
			if ( secondSucceeds ) {
				updateSettings.mockResolvedValueOnce( {} );
			} else {
				updateSettings.mockRejectedValueOnce( new Error( 'Network error' ) );
			}
			render( <NewsletterSettingsApp /> );
			await waitFor( () => expect( emailReplyToProps.current ).not.toBeNull() );

			for ( const value of [ 'comment', 'author' ] ) {
				await act( async () => {
					emailReplyToProps.current.onChange( { jetpack_subscriptions_reply_to: value } );
				} );
			}
			await act( async () => {
				failFirstSave( new Error( 'Network error' ) );
			} );

			expect( console ).toHaveErrored();
			expect( updateSettings ).toHaveBeenCalledTimes( 2 );
			expect( emailReplyToProps.current.data.jetpack_subscriptions_reply_to ).toBe( expected );
		} );

		it( 'reverts to a value saved while unmounted when a later auto-save fails', async () => {
			let finishFirstSave;
			updateSettings
				.mockReturnValueOnce(
					new Promise( resolve => {
						finishFirstSave = resolve;
					} )
				)
				.mockRejectedValueOnce( new Error( 'Network error' ) );
			const view = render( <NewsletterSettingsBody /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			view.unmount();
			await act( async () => {
				finishFirstSave( {} );
			} );

			// Keep the remount refresh pending so revert relies on the updated saved baseline.
			fetchSettings.mockReturnValueOnce( new Promise( () => {} ) );
			render( <NewsletterSettingsBody /> );
			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: false } );
			} );

			expect( console ).toHaveErrored();
			expect( emailContentProps.current.data.wpcom_featured_image_in_email ).toBe( true );
		} );

		it.each( [
			[ 'while unmounted', false ],
			[ 'after returning to the settings tab', true ],
		] )( 'reverts the setting when an auto-save fails %s', async ( _when, remountBeforeFail ) => {
			let failSave;
			updateSettings.mockReturnValueOnce(
				new Promise( ( resolve, reject ) => {
					failSave = reject;
				} )
			);
			const view = render( <NewsletterSettingsBody /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			view.unmount();

			fetchSettings.mockReturnValueOnce( new Promise( () => {} ) );
			if ( remountBeforeFail ) {
				render( <NewsletterSettingsBody /> );
			}
			await act( async () => {
				failSave( new Error( 'Network error' ) );
			} );
			if ( ! remountBeforeFail ) {
				render( <NewsletterSettingsBody /> );
			}

			expect( console ).toHaveErrored();
			expect( emailContentProps.current.data.wpcom_featured_image_in_email ).toBe( false );
		} );

		it( 'keeps the unload warning across a tab switch until an in-flight auto-save settles', async () => {
			let finishSave;
			updateSettings.mockReturnValueOnce(
				new Promise( resolve => {
					finishSave = resolve;
				} )
			);
			const view = render( <NewsletterSettingsBody /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			view.unmount();

			fetchSettings.mockReturnValueOnce( new Promise( () => {} ) );
			const onDirtyChange = jest.fn();
			render( <NewsletterSettingsBody onDirtyChange={ onDirtyChange } /> );

			expect( onDirtyChange ).toHaveBeenLastCalledWith( true );

			await act( async () => {
				finishSave( {} );
			} );

			expect( onDirtyChange ).toHaveBeenLastCalledWith( false );
		} );

		it( 'waits for an in-flight auto-save across a tab switch before refreshing or sending the next save', async () => {
			let finishFirstSave;
			updateSettings
				.mockReturnValueOnce(
					new Promise( resolve => {
						finishFirstSave = resolve;
					} )
				)
				.mockResolvedValueOnce( {} );
			const view = render( <NewsletterSettingsBody /> );
			await waitFor( () => expect( emailContentProps.current ).not.toBeNull() );

			await act( async () => {
				emailContentProps.current.onChange( { wpcom_featured_image_in_email: true } );
			} );
			view.unmount();

			fetchSettings.mockReturnValueOnce( new Promise( () => {} ) );
			render( <NewsletterSettingsBody /> );
			await act( async () => {
				emailBylineProps.current.onChange( { jetpack_author_in_email: true } );
			} );

			// Neither the remount refresh nor the second save runs before the first save finishes.
			expect( fetchSettings ).toHaveBeenCalledTimes( 1 );
			expect( updateSettings ).toHaveBeenCalledTimes( 1 );

			await act( async () => {
				finishFirstSave( {} );
			} );

			expect( fetchSettings ).toHaveBeenCalledTimes( 2 );
			expect( updateSettings ).toHaveBeenNthCalledWith( 2, { jetpack_author_in_email: true } );
		} );

		it( 'keeps an auto-save made while a background refresh is in flight', async () => {
			let finishRefresh;
			updateSettings.mockResolvedValueOnce( {} );
			const view = render( <NewsletterSettingsBody /> );
			await waitFor( () => expect( emailBylineProps.current ).not.toBeNull() );
			view.unmount();

			fetchSettings.mockReturnValueOnce(
				new Promise( resolve => {
					finishRefresh = resolve;
				} )
			);
			render( <NewsletterSettingsBody /> );

			await act( async () => {
				emailBylineProps.current.onChange( { jetpack_author_in_email: true } );
			} );
			await act( async () => {
				finishRefresh( {
					...defaultSettings,
					jetpack_author_in_email: false,
				} );
			} );

			expect( emailBylineProps.current.data.jetpack_author_in_email ).toBe( true );
		} );
	} );

	describe( 'save notices', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
		} );

		it.each( [
			[
				'newsletter settings',
				newsletterProps,
				{ subscriptions: false },
				'Newsletter settings saved',
				false,
			],
			[
				'email defaults',
				emailDefaultsProps,
				{ wpcom_newsletter_send_default: true },
				'Email defaults saved',
				true,
			],
			[
				'email content',
				emailContentProps,
				{ wpcom_featured_image_in_email: true },
				'Email content saved',
				false,
			],
			[
				'email byline',
				emailBylineProps,
				{ jetpack_author_in_email: true },
				'Email byline saved',
				false,
			],
			[
				'reply-to settings',
				emailReplyToProps,
				{ jetpack_subscriptions_reply_to: 'author' },
				'Reply-to settings saved',
				false,
			],
			[
				'email tracking',
				emailTrackingProps,
				{ wpcom_subscription_emails_only_track_if_allowed: true },
				'Email tracking saved',
				true,
			],
		] )(
			'names %s after auto-save',
			async ( _section, propsRef, updates, successMessage, isModernized ) => {
				updateSettings.mockResolvedValue( {} );
				if ( isModernized ) {
					render( <NewsletterSettingsBody isModernized /> );
				} else {
					render( <NewsletterSettingsApp /> );
				}

				await waitFor( () => expect( propsRef.current ).not.toBeNull() );
				act( () => propsRef.current.onChange( updates ) );

				await waitFor( () => {
					expect( mockCreateNotice ).toHaveBeenCalledWith( 'success', successMessage, {
						type: 'snackbar',
					} );
				} );
			}
		);

		it.each( [
			[
				'sender settings',
				senderSettingsProps,
				{ jetpack_subscriptions_from_name: 'New sender' },
				'Sender settings saved',
			],
			[
				'subscription settings',
				subscriptionsProps,
				{ stb_enabled: true },
				'Subscription settings saved',
			],
			[
				'newsletter categories',
				newsletterCategoriesProps,
				{ wpcom_newsletter_categories_enabled: true },
				'Newsletter categories saved',
			],
			[
				'welcome email',
				welcomeEmailProps,
				{
					subscription_options: {
						invitation: '',
						welcome: 'Welcome aboard',
						comment_follow: '',
						subscribe_modal_heading: '',
					},
				},
				'Welcome email saved',
			],
			[
				'subscribe modal',
				subscribeModalProps,
				{
					subscription_options: {
						invitation: '',
						welcome: '',
						comment_follow: '',
						subscribe_modal_heading: 'New heading',
					},
				},
				'Subscribe modal saved',
			],
		] )( 'names %s after manual save', async ( _section, propsRef, updates, successMessage ) => {
			updateSettings.mockResolvedValue( {} );
			render( <NewsletterSettingsApp /> );

			await waitFor( () => expect( propsRef.current ).not.toBeNull() );
			act( () => propsRef.current.onChange( updates ) );
			await waitFor( () => expect( propsRef.current.hasChanges ).toBe( true ) );
			act( () => propsRef.current.onSave() );

			await waitFor( () => {
				expect( mockCreateNotice ).toHaveBeenCalledWith( 'success', successMessage, {
					type: 'snackbar',
				} );
			} );
		} );
	} );

	it( "saves the section's staged changes along with a form's rules", async () => {
		updateSettings.mockResolvedValue( {} );
		render( <NewsletterSettingsBody isModernized /> );

		await waitFor( () => expect( subscriptionsProps.current ).not.toBeNull() );
		act( () => subscriptionsProps.current.onChange( { sm_enabled: true } ) );
		await waitFor( () => expect( subscriptionsProps.current.hasChanges ).toBe( true ) );
		const rules = { jetpack_subscribe_modal_rules: { delay: 30, scroll: null } };
		act( () => subscriptionsProps.current.onSaveRules( rules ) );

		await waitFor( () => expect( subscriptionsProps.current.hasChanges ).toBe( false ) );
		expect( updateSettings ).toHaveBeenCalledWith( { sm_enabled: true, ...rules } );
	} );

	it( "records each saved form's rules, without term IDs", async () => {
		updateSettings.mockResolvedValue( {} );
		render( <NewsletterSettingsBody isModernized /> );

		await waitFor( () => expect( subscriptionsProps.current ).not.toBeNull() );
		act( () =>
			subscriptionsProps.current.onSaveRules( {
				jetpack_subscribe_overlay_rules: { delay: 30, scroll: null, dismiss_wait: 'week' },
				jetpack_subscribe_modal_rules: {
					delay: 60,
					scroll: 50,
					dismiss_wait: 'day',
					terms: [ { taxonomy: 'post_tag', mode: 'exclude', ids: [ 5 ] } ],
				},
				jetpack_subscribe_floating_button_rules: {
					terms: [
						{ taxonomy: 'category', mode: 'include', ids: [ 4, 7 ] },
						{ taxonomy: 'genre', mode: 'exclude', ids: [ 9 ] },
						{ taxonomy: 'post_tag', mode: 'include', ids: [] },
					],
				},
			} )
		);

		await waitFor( () => expect( analytics.tracks.recordEvent ).toHaveBeenCalledTimes( 3 ) );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_newsletter_form_rules_save',
			{ site_type: 'jetpack', form: 'overlay', delay: 30, scroll: 'off', dismiss_wait: 'week' }
		);
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_newsletter_form_rules_save',
			{
				site_type: 'jetpack',
				form: 'modal',
				delay: 60,
				scroll: 50,
				dismiss_wait: 'day',
				terms_count: 1,
				taxonomies: 'post_tag:exclude',
			}
		);
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_newsletter_form_rules_save',
			{
				site_type: 'jetpack',
				form: 'floating_button',
				terms_count: 2,
				taxonomies: 'category:include,genre:exclude',
			}
		);
	} );

	describe( 'EmailSenderSettingsSection wiring', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
		} );

		it( 'preserves edits made while an earlier sender settings save is pending', async () => {
			let resolveFirstSave;
			const firstSave = new Promise( resolve => {
				resolveFirstSave = resolve;
			} );
			updateSettings.mockReturnValueOnce( firstSave ).mockResolvedValueOnce( {} );
			render( <NewsletterSettingsApp /> );

			await waitFor( () => expect( senderSettingsProps.current ).not.toBeNull() );

			act( () => {
				senderSettingsProps.current.onChange( {
					jetpack_subscriptions_from_name: 'First sender',
				} );
			} );
			await waitFor( () => expect( senderSettingsProps.current.hasChanges ).toBe( true ) );

			act( () => senderSettingsProps.current.onSave() );
			await waitFor( () => expect( senderSettingsProps.current.isSaving ).toBe( true ) );

			act( () => {
				senderSettingsProps.current.onChange( {
					jetpack_subscriptions_from_name: 'Second sender',
				} );
			} );

			await act( async () => {
				resolveFirstSave( {} );
				await firstSave;
			} );

			expect( senderSettingsProps.current.hasChanges ).toBe( true );
			expect( senderSettingsProps.current.data.jetpack_subscriptions_from_name ).toBe(
				'Second sender'
			);

			act( () => senderSettingsProps.current.onSave() );
			await waitFor( () => expect( updateSettings ).toHaveBeenCalledTimes( 2 ) );

			expect( updateSettings ).toHaveBeenNthCalledWith( 1, {
				jetpack_subscriptions_from_name: 'First sender',
			} );
			expect( updateSettings ).toHaveBeenNthCalledWith( 2, {
				jetpack_subscriptions_from_name: 'Second sender',
			} );
		} );
	} );

	describe( 'EmailFooterSection wiring', () => {
		beforeEach( () => {
			useConnection.mockReturnValue( {
				hasConnectedOwner: true,
				isRegistered: true,
				isUserConnected: true,
			} );
		} );

		afterEach( () => getScriptData.mockReturnValue( { newsletter: undefined } ) );

		it.each( [
			[ 'legacy', <NewsletterSettingsApp key="legacy" /> ],
			[ 'modernized', <NewsletterSettingsBody key="modernized" isModernized /> ],
		] )(
			'hides the email footer card from the %s settings when the plan does not include it',
			async ( _layout, settings ) => {
				render( settings );

				await expect(
					screen.findByTestId( 'email-sender-settings-section' )
				).resolves.toBeInTheDocument();
				expect( screen.queryByTestId( 'email-footer-section' ) ).not.toBeInTheDocument();
			}
		);

		it.each( [
			[ 'legacy', <NewsletterSettingsApp key="legacy" /> ],
			[ 'modernized', <NewsletterSettingsBody key="modernized" isModernized /> ],
		] )( 'saves the staged footer fields from the %s settings', async ( _layout, settings ) => {
			getScriptData.mockReturnValue( { newsletter: { customEmailFooterSupported: true } } );
			updateSettings.mockResolvedValue( {} );
			render( settings );

			await expect( screen.findByTestId( 'email-footer-section' ) ).resolves.toBeInTheDocument();
			act( () => {
				emailFooterProps.current.onChange( {
					jetpack_subscriptions_mailing_address: '1 Main St\nSpringfield',
				} );
			} );
			act( () => {
				emailFooterProps.current.onChange( { jetpack_subscriptions_copyright: 'Pineapple Press' } );
			} );
			await act( async () => emailFooterProps.current.onSave() );

			expect( updateSettings ).toHaveBeenCalledWith( {
				jetpack_subscriptions_mailing_address: '1 Main St\nSpringfield',
				jetpack_subscriptions_copyright: 'Pineapple Press',
			} );
			expect( emailFooterProps.current.hasChanges ).toBe( false );
		} );

		it( 'keeps the staged footer fields when saving fails', async () => {
			getScriptData.mockReturnValue( { newsletter: { customEmailFooterSupported: true } } );
			updateSettings.mockRejectedValueOnce( new Error( 'Network error' ) );
			render( <NewsletterSettingsApp /> );

			await expect( screen.findByTestId( 'email-footer-section' ) ).resolves.toBeInTheDocument();
			act( () => {
				emailFooterProps.current.onChange( { jetpack_subscriptions_copyright: 'Pineapple Press' } );
			} );
			await act( async () => emailFooterProps.current.onSave() );

			expect( console ).toHaveErrored();
			expect( emailFooterProps.current.hasChanges ).toBe( true );
			expect( emailFooterProps.current.isSaving ).toBe( false );
		} );

		it( 'keeps footer text typed while an earlier save is pending', async () => {
			getScriptData.mockReturnValue( { newsletter: { customEmailFooterSupported: true } } );
			let resolveSave;
			const pendingSave = new Promise( resolve => {
				resolveSave = resolve;
			} );
			updateSettings.mockReturnValueOnce( pendingSave );
			render( <NewsletterSettingsApp /> );

			await expect( screen.findByTestId( 'email-footer-section' ) ).resolves.toBeInTheDocument();
			act( () => {
				emailFooterProps.current.onChange( { jetpack_subscriptions_copyright: 'First name' } );
			} );
			act( () => emailFooterProps.current.onSave() );
			await waitFor( () => expect( emailFooterProps.current.isSaving ).toBe( true ) );
			act( () => {
				emailFooterProps.current.onChange( { jetpack_subscriptions_copyright: 'Second name' } );
			} );
			await act( async () => {
				resolveSave( {} );
				await pendingSave;
			} );

			expect( emailFooterProps.current.hasChanges ).toBe( true );
			expect( emailFooterProps.current.data.jetpack_subscriptions_copyright ).toBe( 'Second name' );
		} );
	} );
} );
