/**
 * External dependencies
 */
import analytics from '@automattic/jetpack-analytics';
import { getSiteType } from '@automattic/jetpack-script-data';
import { Disabled } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import {
	createInterpolateElement,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Notice, Spinner, Stack } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import { discardedThroughShell } from '../../_inc/hooks/use-admin-shell-leave-guard';
import { getLinkedSectionId, PAYWALL_RULE_ID_PREFIX, scrollToSection } from './anchors';
import { fetchSettings, updateSettings } from './api';
import { CategoriesProvider } from './categories-context';
import { getNewsletterScriptData } from './script-data';
import {
	EmailContentSection,
	EmailDesignSection,
	EmailBylineSection,
	EmailDefaultsSection,
	EmailFooterSection,
	EmailSenderSettingsSection,
	EmailReplyToSettingsSection,
	EmailTrackingSection,
	LegacySubscriptionsSection,
	NewsletterCategoriesSection,
	NewsletterSection,
	PaidNewsletterSection,
	SubscribeModalSection,
	SubscriptionsSection,
	WelcomeEmailSection,
} from './sections';
import PaywallRulesSection from './sections/paywall-rules-section';
import { getRulesSaveProperties } from './sections/placement-rules';
import type { NewsletterSettings } from './types';
import type { Dispatch, JSX, SetStateAction } from 'react';

/**
 * Normalize settings from API response.
 *
 * @param settings - Raw settings from API.
 * @return Normalized settings.
 */
function normalizeSettings( settings: Record< string, unknown > ): NewsletterSettings {
	return {
		...( settings as NewsletterSettings ),
		wpcom_newsletter_categories: ( ( settings.wpcom_newsletter_categories as number[] ) || [] ).map(
			String
		),
		// Ensure wpcom_subscription_emails_use_excerpt is a string ('0' or '1').
		wpcom_subscription_emails_use_excerpt: String(
			Number( settings.wpcom_subscription_emails_use_excerpt ) || 0
		),
	};
}

// Module-level cache of the last resolved settings. The modernized dashboard
// renders this body inside a `Tabs.Panel` that unmounts when the visitor
// switches to the Subscribers tab and remounts on return, so without a cache
// every revisit re-initialized `isLoading` to true and flashed the full-page
// spinner while re-fetching. Seeding initial state from this cache lets repeat
// mounts paint the settings immediately; only the genuine first load (empty
// cache) shows the spinner. The mount effect still re-fetches in the
// background to refresh the cache, so a returning visitor sees current values
// without the flash.
let cachedSettings: NewsletterSettings | null = null;

// Module-level cache of the last *persisted* settings — the saved baseline,
// as opposed to `cachedSettings` above which mirrors the optimistic (possibly
// unsaved) `data`. Kept in sync on fetch and after every successful save, and
// module-cached for the same reason: so a remount on tab-return knows the
// saved state immediately instead of treating it as unknown until the
// background refetch resolves. Consumed by the Subscriptions section to gate
// each placement's "Preview and edit" link on whether that placement is
// enabled *in the saved state* (an unsaved toggle previews nothing).
let cachedSavedSettings: NewsletterSettings | null = null;

// Module-level for the same reason: saves still waiting when the visitor
// switches tabs stay ahead of the ones made after they return.
let lastAutoSave: Promise< unknown > = Promise.resolve();
let autoSaveSeq = 0;
let latestSaveSeqByKey: Record< string, number > = {};
let pendingAutoSaveCount = 0;

type AutoSaveSyncListener = {
	setData: Dispatch< SetStateAction< NewsletterSettings | null > >;
	setSavedData: Dispatch< SetStateAction< NewsletterSettings | null > >;
	setPendingAutoSaves: Dispatch< SetStateAction< number > >;
};
const autoSaveSyncListeners = new Set< AutoSaveSyncListener >();

/**
 * Adjust the count of queued or in-flight auto-saves and notify mounted settings views.
 *
 * @param delta - Amount to add to the pending count.
 */
function setModulePendingAutoSaves( delta: number ): void {
	pendingAutoSaveCount = Math.max( 0, pendingAutoSaveCount + delta );
	for ( const listener of autoSaveSyncListeners ) {
		listener.setPendingAutoSaves( pendingAutoSaveCount );
	}
}

/**
 * Advance the saved baseline in both the module cache and any mounted settings view.
 *
 * @param updates - Settings just persisted by an auto-save.
 */
function commitAutoSaveBaseline( updates: Partial< NewsletterSettings > ): void {
	if ( cachedSavedSettings ) {
		cachedSavedSettings = { ...cachedSavedSettings, ...updates };
	}
	for ( const listener of autoSaveSyncListeners ) {
		listener.setSavedData( prev => ( prev ? { ...prev, ...updates } : prev ) );
	}
}

/**
 * Revert failed auto-save keys unless a newer save supersedes them.
 *
 * @param updates - Settings from the failed auto-save.
 * @param seq     - Sequence number of the failed auto-save.
 */
function revertFailedAutoSave( updates: Partial< NewsletterSettings >, seq: number ): void {
	const revert = ( current: NewsletterSettings | null ): NewsletterSettings | null => {
		if ( ! current ) {
			return current;
		}
		const reverted = { ...current };
		for ( const key of Object.keys( updates ) ) {
			if ( latestSaveSeqByKey[ key ] === seq ) {
				reverted[ key ] = cachedSavedSettings?.[ key ];
			}
		}
		return reverted;
	};
	cachedSettings = revert( cachedSettings );
	for ( const listener of autoSaveSyncListeners ) {
		listener.setData( revert );
	}
}

/**
 * Apply refreshed server settings without clobbering keys touched by a newer auto-save.
 *
 * @param refreshed  - Server settings just loaded.
 * @param current    - Previous settings holding any newer auto-save values.
 * @param refreshSeq - Auto-save sequence number when the refresh was scheduled.
 * @return Merged settings.
 */
function mergeRefreshedSettings(
	refreshed: NewsletterSettings,
	current: NewsletterSettings | null,
	refreshSeq: number
): NewsletterSettings {
	if ( ! current ) {
		return refreshed;
	}
	const merged = { ...refreshed };
	for ( const [ key, seq ] of Object.entries( latestSaveSeqByKey ) ) {
		if ( seq > refreshSeq ) {
			merged[ key ] = current[ key ];
		}
	}
	return merged;
}

/**
 * Test-only: clear the module-level settings caches so each test starts cold.
 * The caches deliberately outlive any single component instance (that's the
 * whole point — they survive the tab unmount/remount), which also means they
 * leak across tests in a file. Call this in `beforeEach` to keep cold-cache
 * assertions order-independent.
 */
export function __resetNewsletterSettingsCacheForTests(): void {
	cachedSettings = null;
	cachedSavedSettings = null;
	lastAutoSave = Promise.resolve();
	autoSaveSeq = 0;
	latestSaveSeqByKey = {};
	pendingAutoSaveCount = 0;
	autoSaveSyncListeners.clear();
}

export type NewsletterSettingsBodyProps = {
	/**
	 * Whether the active user has a connected WordPress.com owner account.
	 * When false, the body shows a connect notice and disables the form.
	 * Defaults to true so the new wp-build chassis — which doesn't pull in
	 * the SCSS-laden `@automattic/jetpack-connection` package just to read
	 * this — gets a working form by default.
	 */
	hasConnectedOwner?: boolean;
	/**
	 * URL to send the user to when they need to connect their account. Only
	 * surfaced when `hasConnectedOwner` is false. Optional because the
	 * default-true case never reads it.
	 */
	connectUrl?: string;
	/**
	 * When true, render the modernized IA (Paid first, placement-card grid
	 * inside Subscriptions, split-out Email defaults card, dropped master
	 * toggle). Defaults to false so the legacy
	 * `wp-admin/admin.php?page=jetpack-newsletter` surface — which mounts
	 * this body without the modernization flag — keeps its pre-modernization
	 * composition (master `NewsletterSection`, flat
	 * `LegacySubscriptionsSection`, trunk's section order). Both legacy
	 * branches retire together with the legacy chrome in #48613.
	 */
	isModernized?: boolean;
	onDirtyChange?: ( dirty: boolean ) => void;
};

/**
 * Newsletter settings body — every section, every save handler, no chrome.
 *
 * Lifted out of the legacy `NewsletterSettingsApp` (which still wraps this
 * with `AdminPage` / `Container` / `Col` for the standalone wp-admin route)
 * so the modernized dashboard can mount the same body inside its
 * `Tabs.Panel` without dragging the SCSS-laden chrome packages
 * (`@automattic/jetpack-components`, `@automattic/jetpack-connection`)
 * through the wp-build pipeline. The 9 sections themselves stay
 * byte-for-byte identical.
 *
 * Snackbar dispatch goes straight to `@wordpress/notices`'s
 * `noticesStore` — the wp-build polyfills already render `SnackbarNotices`
 * for us, and the legacy app mounts its own `<SnackbarNotices />`
 * surface, so both paths see the same snackbars without a shared rendering
 * primitive.
 *
 * @param props                   - Component props.
 * @param props.hasConnectedOwner - Whether the active user has a connected WordPress.com owner account.
 * @param props.connectUrl        - URL the user is sent to when they need to connect.
 * @param props.isModernized      - When true, render the modernized IA; defaults to false (legacy layout).
 * @param props.onDirtyChange     - Callback when settings have unsaved changes or pending autosaves.
 * @return The settings body.
 */
export function NewsletterSettingsBody( {
	hasConnectedOwner = true,
	connectUrl,
	isModernized = false,
	onDirtyChange,
}: NewsletterSettingsBodyProps ): JSX.Element | null {
	// Seed from the module cache so a remount (e.g. returning to the Settings
	// tab) paints immediately instead of flashing the full-page spinner.
	const [ data, setData ] = useState< NewsletterSettings | null >( () => cachedSettings );
	// Last persisted settings (saved baseline), seeded from the module cache so a
	// remount knows the saved state without waiting on the background refetch.
	const [ savedData, setSavedData ] = useState< NewsletterSettings | null >(
		() => cachedSavedSettings
	);
	const [ paywall, setPaywall ] = useState< NewsletterSettings[ 'jetpack_paywall_rules' ] >();
	const [ isLoading, setIsLoading ] = useState( () => ! cachedSettings );
	const [ error, setError ] = useState< string | null >( null );

	// Subscription settings state (for manual save).
	const [ subscriptionChanges, setSubscriptionChanges ] = useState< Partial< NewsletterSettings > >(
		{}
	);
	const [ isSavingSubscriptions, setIsSavingSubscriptions ] = useState( false );

	// Sender name state (for manual save).
	const [ senderNameChanges, setSenderNameChanges ] = useState< Partial< NewsletterSettings > >(
		{}
	);
	const [ isSavingSenderName, setIsSavingSenderName ] = useState( false );

	// Email footer state (for manual save).
	const [ footerChanges, setFooterChanges ] = useState< Partial< NewsletterSettings > >( {} );
	const [ isSavingFooter, setIsSavingFooter ] = useState( false );

	// Newsletter categories state (for manual save).
	const [ newsletterCategoriesChanges, setNewsletterCategoriesChanges ] = useState<
		Partial< NewsletterSettings >
	>( {} );
	const [ isSavingNewsletterCategories, setIsSavingNewsletterCategories ] = useState( false );

	// Welcome email state (for manual save).
	const [ welcomeEmailChanges, setWelcomeEmailChanges ] = useState< Partial< NewsletterSettings > >(
		{}
	);
	const [ isSavingWelcomeEmail, setIsSavingWelcomeEmail ] = useState( false );

	// Subscribe modal heading state (for manual save).
	const [ subscribeModalChanges, setSubscribeModalChanges ] = useState<
		Partial< NewsletterSettings >
	>( {} );
	const [ isSavingSubscribeModal, setIsSavingSubscribeModal ] = useState( false );

	// Auto-saved sections stage nothing, so count their requests that are still in flight.
	const [ pendingAutoSaves, setPendingAutoSaves ] = useState( () => pendingAutoSaveCount );
	// A reply-to address typed but not yet sent for confirmation.
	const [ hasUnsentReplyTo, setHasUnsentReplyTo ] = useState( false );

	useEffect( () => {
		const listener: AutoSaveSyncListener = { setData, setSavedData, setPendingAutoSaves };
		setPendingAutoSaves( pendingAutoSaveCount );
		autoSaveSyncListeners.add( listener );
		return () => {
			autoSaveSyncListeners.delete( listener );
		};
	}, [] );

	const hasSubscriptionChanges = Object.keys( subscriptionChanges ).length > 0;
	const hasSenderNameChanges = Object.keys( senderNameChanges ).length > 0;
	const hasFooterChanges = Object.keys( footerChanges ).length > 0;
	const hasNewsletterCategoriesChanges = Object.keys( newsletterCategoriesChanges ).length > 0;
	const hasWelcomeEmailChanges = Object.keys( welcomeEmailChanges ).length > 0;
	const hasSubscribeModalChanges = Object.keys( subscribeModalChanges ).length > 0;

	const mayLoseChanges =
		hasSubscriptionChanges ||
		hasSenderNameChanges ||
		hasFooterChanges ||
		hasNewsletterCategoriesChanges ||
		hasWelcomeEmailChanges ||
		hasSubscribeModalChanges ||
		hasUnsentReplyTo ||
		pendingAutoSaves > 0;

	useEffect( () => {
		onDirtyChange?.( mayLoseChanges );
		return () => onDirtyChange?.( false );
	}, [ mayLoseChanges, onDirtyChange ] );

	// Ask the browser to confirm leaving the page while an edit is unsaved or still saving.
	useEffect( () => {
		if ( ! mayLoseChanges ) {
			return;
		}

		const warn = ( event: BeforeUnloadEvent ) => {
			if ( discardedThroughShell() ) {
				return;
			}
			event.preventDefault();
			// Older browsers only prompt when this is set.
			event.returnValue = '';
		};

		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ mayLoseChanges ] );

	// Get newsletter script data.
	const newsletterScriptData = useMemo( () => getNewsletterScriptData(), [] );
	const customEmailFooterSupported = !! newsletterScriptData?.customEmailFooterSupported;

	// Snackbar notices via core data — `type: 'snackbar'` is required so
	// both legacy and modernized surfaces render them in SnackbarNotices.
	const { createNotice } = useDispatch( noticesStore );
	const createSuccessNotice = useCallback(
		( content: string ) => createNotice( 'success', content, { type: 'snackbar' } ),
		[ createNotice ]
	);
	const createErrorNotice = useCallback(
		( content: string ) =>
			createNotice( 'error', content, { type: 'snackbar', explicitDismiss: true } ),
		[ createNotice ]
	);

	// Get site type for analytics.
	const siteType = useMemo( () => getSiteType(), [] );

	// Initialize analytics with user data.
	useEffect( () => {
		const tracksUserData = newsletterScriptData?.tracksUserData;
		if ( tracksUserData && typeof tracksUserData === 'object' ) {
			analytics.initialize( tracksUserData.userid, tracksUserData.username );
		}
	}, [ newsletterScriptData ] );

	// Load settings on mount. When the cache is already populated (a remount)
	// this refetch runs in the background to refresh values without a spinner —
	// `isLoading` is only true on the genuine first load.
	useEffect( () => {
		let cancelled = false;
		const refreshSeq = autoSaveSeq;
		lastAutoSave
			.then( () => {
				if ( cancelled ) {
					return null;
				}
				return fetchSettings();
			} )
			.then( ( settings: Record< string, unknown > | null ) => {
				if ( cancelled || ! settings ) {
					return;
				}
				const normalized = normalizeSettings( settings );
				cachedSavedSettings = mergeRefreshedSettings( normalized, cachedSavedSettings, refreshSeq );
				cachedSettings = mergeRefreshedSettings( normalized, cachedSettings, refreshSeq );
				setData( prev => mergeRefreshedSettings( normalized, prev, refreshSeq ) );
				setPaywall( normalized.jetpack_paywall_rules );
				// Server truth on load is both the optimistic value and the saved baseline.
				setSavedData( prev => mergeRefreshedSettings( normalized, prev, refreshSeq ) );
				setIsLoading( false );
			} )
			.catch( ( err: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Newsletter settings load error:', err );
				if ( cancelled ) {
					return;
				}
				// Only surface a blocking error when there's no cached data to
				// fall back on; a background refresh failure shouldn't blank a
				// page that's already rendering.
				if ( ! cachedSettings ) {
					setError( err.message || __( 'Failed to load settings', 'jetpack-newsletter' ) );
				}
				setIsLoading( false );
			} );
		return () => {
			cancelled = true;
		};
	}, [] );

	// The sections only exist once settings have loaded, after the router's own
	// hash scroll has run, so jump to a linked section (e.g. `#subscriptions`) here.
	const hasScrolledToHash = useRef( false );
	useEffect( () => {
		if ( isLoading || ! data || hasScrolledToHash.current ) {
			return;
		}
		const sectionId = getLinkedSectionId();
		// On a cached tab, the rules arrive after the rest of the settings.
		if ( sectionId.startsWith( PAYWALL_RULE_ID_PREFIX ) && ! paywall ) {
			return;
		}
		hasScrolledToHash.current = true;
		if ( sectionId ) {
			scrollToSection( sectionId );
		}
	}, [ isLoading, data, paywall ] );

	// Keep the module cache in sync with local state so optimistic edits,
	// saves, and reverts all carry over to the next mount — a returning visitor
	// sees their latest values, not a pre-save snapshot.
	//
	// Known caveat (low severity): this mirrors the *optimistic* `data`, so a
	// staged-but-unsaved edit briefly survives a tab switch — on remount the
	// visitor sees the un-persisted value while the per-section `*Changes` state
	// has reset to `{}` (no "unsaved changes" affordance), until the background
	// refetch overwrites it with the server value. The end state is correct
	// (server wins) and unsaved edits were already discarded on unmount pre-cache,
	// so this isn't a regression. The structural fix is a persisted saved-baseline
	// to reconcile against on remount (see the stacked preview-link PR's
	// `savedData`); tracked as a follow-up.
	useEffect( () => {
		if ( data ) {
			cachedSettings = data;
		}
	}, [ data ] );

	// Mirror the saved baseline to the module cache so it, too, survives a
	// remount (parallel to `cachedSettings` above, but for persisted values).
	useEffect( () => {
		if ( savedData ) {
			cachedSavedSettings = savedData;
		}
	}, [ savedData ] );

	// Handle auto-save for newsletter toggle and email settings.
	const handleAutoSave = useCallback(
		( updates: Partial< NewsletterSettings >, successMessage: string ) => {
			if ( ! data ) {
				return;
			}

			// Track setting changes for analytics.
			for ( const key of Object.keys( updates ) as Array< keyof NewsletterSettings > ) {
				const newValue = updates[ key ];
				const oldValue = data[ key ];

				// Skip if value hasn't changed.
				if ( newValue === oldValue ) {
					continue;
				}

				// Track based on value type — no manual lists to maintain.
				if ( typeof newValue === 'boolean' ) {
					analytics.tracks.recordEvent( 'jetpack_newsletter_setting_toggle', {
						site_type: siteType,
						setting: String( key ),
						enabled: newValue,
					} );
				} else if ( typeof newValue === 'string' ) {
					analytics.tracks.recordEvent( 'jetpack_newsletter_setting_change', {
						site_type: siteType,
						setting: String( key ),
						value: newValue,
					} );
				}
			}

			// Update local state optimistically.
			if ( cachedSettings ) {
				cachedSettings = { ...cachedSettings, ...updates };
			}
			setData( prev => ( { ...prev, ...updates } ) );

			// Save to backend.
			setModulePendingAutoSaves( 1 );
			// Send one save at a time, so the last click is the last one stored.
			const seq = ++autoSaveSeq;
			const save = lastAutoSave.then( () => updateSettings( updates ) );
			lastAutoSave = save.catch( () => {} );
			for ( const key of Object.keys( updates ) ) {
				latestSaveSeqByKey[ key ] = seq;
			}
			save
				.then( () => {
					// Advance the saved baseline now that these values are persisted.
					commitAutoSaveBaseline( updates );
					createSuccessNotice( successMessage );
				} )
				.catch( ( err: Error ) => {
					// eslint-disable-next-line no-console
					console.error( 'Newsletter settings auto-save error:', err );
					createErrorNotice( err.message || __( 'Failed to save settings', 'jetpack-newsletter' ) );
					// Put back only what this save changed, unless a newer save covers it.
					revertFailedAutoSave( updates, seq );
				} )
				.finally( () => {
					setModulePendingAutoSaves( -1 );
				} );
		},
		[ createErrorNotice, createSuccessNotice, data, siteType ]
	);

	const autoSaveNewsletterSettings = useCallback(
		( updates: Partial< NewsletterSettings > ) =>
			handleAutoSave( updates, __( 'Newsletter settings saved', 'jetpack-newsletter' ) ),
		[ handleAutoSave ]
	);
	const autoSaveEmailDefaults = useCallback(
		( updates: Partial< NewsletterSettings > ) =>
			handleAutoSave( updates, __( 'Email defaults saved', 'jetpack-newsletter' ) ),
		[ handleAutoSave ]
	);
	const autoSaveEmailContent = useCallback(
		( updates: Partial< NewsletterSettings > ) =>
			handleAutoSave( updates, __( 'Email content saved', 'jetpack-newsletter' ) ),
		[ handleAutoSave ]
	);
	const autoSaveEmailByline = useCallback(
		( updates: Partial< NewsletterSettings > ) =>
			handleAutoSave( updates, __( 'Email byline saved', 'jetpack-newsletter' ) ),
		[ handleAutoSave ]
	);
	const autoSaveReplyToSettings = useCallback(
		( updates: Partial< NewsletterSettings > ) =>
			handleAutoSave( updates, __( 'Reply-to settings saved', 'jetpack-newsletter' ) ),
		[ handleAutoSave ]
	);
	const autoSaveEmailTracking = useCallback(
		( updates: Partial< NewsletterSettings > ) =>
			handleAutoSave( updates, __( 'Email tracking saved', 'jetpack-newsletter' ) ),
		[ handleAutoSave ]
	);

	// Handle sender name changes (staged, not auto-saved).
	const handleSenderNameChange = useCallback( ( updates: Partial< NewsletterSettings > ) => {
		// Update local state immediately (like auto-save).
		setData( prev => ( { ...prev, ...updates } ) );
		// Track changes for save button state.
		setSenderNameChanges( prev => ( { ...prev, ...updates } ) );
	}, [] );

	// Save sender name.
	const saveSenderName = useCallback( () => {
		if ( ! data ) {
			return;
		}

		const submittedSenderNameChanges = senderNameChanges;
		setIsSavingSenderName( true );

		updateSettings( submittedSenderNameChanges )
			.then( () => {
				setSavedData( prev => ( { ...prev, ...submittedSenderNameChanges } ) );
				setSenderNameChanges( currentChanges => {
					const pendingChanges = { ...currentChanges };
					for ( const key of Object.keys( submittedSenderNameChanges ) as Array<
						keyof NewsletterSettings
					> ) {
						if ( currentChanges[ key ] === submittedSenderNameChanges[ key ] ) {
							delete pendingChanges[ key ];
						}
					}
					return pendingChanges;
				} );
				createSuccessNotice( __( 'Sender settings saved', 'jetpack-newsletter' ) );
			} )
			.catch( ( err: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Newsletter sender name save error:', err );
				createErrorNotice(
					err.message || __( 'Failed to save sender name', 'jetpack-newsletter' )
				);
			} )
			.finally( () => {
				setIsSavingSenderName( false );
			} );
	}, [ createErrorNotice, createSuccessNotice, senderNameChanges, data ] );

	// Handle email footer changes (staged, not auto-saved).
	const handleFooterChange = useCallback( ( updates: Partial< NewsletterSettings > ) => {
		setData( prev => ( { ...prev, ...updates } ) );
		setFooterChanges( prev => ( { ...prev, ...updates } ) );
	}, [] );

	// Save the email footer.
	const saveFooter = useCallback( () => {
		const submittedFooterChanges = footerChanges;
		setIsSavingFooter( true );

		updateSettings( submittedFooterChanges )
			.then( () => {
				setSavedData( prev => ( { ...prev, ...submittedFooterChanges } ) );
				// Keep anything typed while the save was in flight.
				setFooterChanges(
					currentChanges =>
						Object.fromEntries(
							Object.entries( currentChanges ).filter(
								( [ key, value ] ) => submittedFooterChanges[ key ] !== value
							)
						) as Partial< NewsletterSettings >
				);
				createSuccessNotice( __( 'Email footer saved', 'jetpack-newsletter' ) );
			} )
			.catch( ( err: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Newsletter email footer save error:', err );
				createErrorNotice(
					err.message || __( 'Failed to save email footer', 'jetpack-newsletter' )
				);
			} )
			.finally( () => {
				setIsSavingFooter( false );
			} );
	}, [ createErrorNotice, createSuccessNotice, footerChanges ] );

	// Handle subscription settings changes (staged, not auto-saved).
	const handleSubscriptionChange = useCallback( ( updates: Partial< NewsletterSettings > ) => {
		// Update local state immediately (like auto-save).
		setData( prev => ( { ...prev, ...updates } ) );
		// Track changes for save button state.
		setSubscriptionChanges( prev => ( { ...prev, ...updates } ) );
	}, [] );

	// Save subscription settings, with any updates staged alongside them.
	const saveSubscriptions = useCallback(
		( updates: Partial< NewsletterSettings > = {} ) => {
			if ( ! data ) {
				return;
			}

			const submitted = { ...subscriptionChanges, ...updates };
			setData( prev => ( { ...prev, ...updates } ) );
			setSubscriptionChanges( submitted );
			setIsSavingSubscriptions( true );

			updateSettings( submitted )
				.then( () => {
					// Advance the saved baseline so each placement's "Preview and edit"
					// link reflects the just-saved enabled state.
					setSavedData( prev => ( { ...prev, ...submitted } ) );
					for ( const properties of getRulesSaveProperties( updates ) ) {
						analytics.tracks.recordEvent( 'jetpack_newsletter_form_rules_save', {
							site_type: siteType,
							...properties,
						} );
					}
					// Keep changes made while the request was out.
					setSubscriptionChanges( current => {
						const pending = { ...current };
						for ( const key of Object.keys( submitted ) as Array< keyof NewsletterSettings > ) {
							if ( current[ key ] === submitted[ key ] ) {
								delete pending[ key ];
							}
						}
						return pending;
					} );
					createSuccessNotice( __( 'Subscription settings saved', 'jetpack-newsletter' ) );
				} )
				.catch( ( err: Error ) => {
					// eslint-disable-next-line no-console
					console.error( 'Newsletter subscription settings save error:', err );
					createErrorNotice(
						err.message || __( 'Failed to save subscription settings', 'jetpack-newsletter' )
					);
				} )
				.finally( () => {
					setIsSavingSubscriptions( false );
				} );
		},
		[ createErrorNotice, createSuccessNotice, subscriptionChanges, data, siteType ]
	);
	const saveSubscriptionSettings = useCallback( () => saveSubscriptions(), [ saveSubscriptions ] );

	// Handle newsletter categories changes (staged, not auto-saved).
	const handleNewsletterCategoriesChange = useCallback(
		( updates: Partial< NewsletterSettings > ) => {
			// Update local state immediately (like auto-save).
			setData( prev => ( { ...prev, ...updates } ) );
			// Track changes for save button state.
			setNewsletterCategoriesChanges( prev => ( { ...prev, ...updates } ) );
		},
		[]
	);

	// Save newsletter categories settings.
	const saveNewsletterCategories = useCallback( () => {
		if ( ! data ) {
			return;
		}

		setIsSavingNewsletterCategories( true );

		// Convert categories from strings to numbers for API.
		const apiUpdates: Record< string, unknown > = { ...newsletterCategoriesChanges };

		// Only include categories if they exist AND are not empty.
		if (
			apiUpdates.wpcom_newsletter_categories &&
			Array.isArray( apiUpdates.wpcom_newsletter_categories )
		) {
			if ( ( apiUpdates.wpcom_newsletter_categories as string[] ).length > 0 ) {
				apiUpdates.wpcom_newsletter_categories = (
					apiUpdates.wpcom_newsletter_categories as string[]
				 ).map( Number );
			} else {
				// Remove empty categories from the update payload to avoid API error.
				delete apiUpdates.wpcom_newsletter_categories;
			}
		}

		updateSettings( apiUpdates )
			.then( () => {
				// Merge the staged (string) values so the baseline mirrors `data`'s shape.
				setSavedData( prev => ( { ...prev, ...newsletterCategoriesChanges } ) );
				setNewsletterCategoriesChanges( {} );
				createSuccessNotice( __( 'Newsletter categories saved', 'jetpack-newsletter' ) );
			} )
			.catch( ( err: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Newsletter categories save error:', err );
				createErrorNotice(
					err.message || __( 'Failed to save newsletter categories', 'jetpack-newsletter' )
				);
			} )
			.finally( () => {
				setIsSavingNewsletterCategories( false );
			} );
	}, [ createErrorNotice, createSuccessNotice, newsletterCategoriesChanges, data ] );

	// Handle welcome email changes (staged, not auto-saved).
	const handleWelcomeEmailChange = useCallback( ( updates: Partial< NewsletterSettings > ) => {
		// Update local state immediately (like auto-save).
		setData( prev => ( { ...prev, ...updates } ) );
		// Track changes for save button state.
		setWelcomeEmailChanges( prev => ( { ...prev, ...updates } ) );
	}, [] );

	// Save welcome email settings.
	const saveWelcomeEmail = useCallback( () => {
		if ( ! data ) {
			return;
		}

		setIsSavingWelcomeEmail( true );

		updateSettings( welcomeEmailChanges )
			.then( () => {
				setSavedData( prev => ( { ...prev, ...welcomeEmailChanges } ) );
				setWelcomeEmailChanges( {} );
				createSuccessNotice( __( 'Welcome email saved', 'jetpack-newsletter' ) );
			} )
			.catch( ( err: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Newsletter welcome email save error:', err );
				createErrorNotice(
					err.message || __( 'Failed to save welcome email message', 'jetpack-newsletter' )
				);
			} )
			.finally( () => {
				setIsSavingWelcomeEmail( false );
			} );
	}, [ createErrorNotice, createSuccessNotice, welcomeEmailChanges, data ] );

	// Handle subscribe modal heading changes (staged, not auto-saved).
	const handleSubscribeModalChange = useCallback( ( updates: Partial< NewsletterSettings > ) => {
		setData( prev => ( { ...prev, ...updates } ) );
		setSubscribeModalChanges( prev => ( { ...prev, ...updates } ) );
	}, [] );

	// Save subscribe modal heading.
	const saveSubscribeModal = useCallback( () => {
		if ( ! data ) {
			return;
		}

		setIsSavingSubscribeModal( true );

		updateSettings( subscribeModalChanges )
			.then( () => {
				setSavedData( prev => ( { ...prev, ...subscribeModalChanges } ) );
				setSubscribeModalChanges( {} );
				createSuccessNotice( __( 'Subscribe modal saved', 'jetpack-newsletter' ) );
			} )
			.catch( ( err: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Newsletter subscribe modal save error:', err );
				createErrorNotice(
					err.message || __( 'Failed to save subscribe modal heading', 'jetpack-newsletter' )
				);
			} )
			.finally( () => {
				setIsSavingSubscribeModal( false );
			} );
	}, [ createErrorNotice, createSuccessNotice, subscribeModalChanges, data ] );

	if ( isLoading ) {
		return (
			<div className="newsletter-settings">
				<Spinner />
			</div>
		);
	}

	if ( error ) {
		return (
			<div className="newsletter-settings newsletter-settings--error">
				<Notice.Root intent="error">
					<Notice.Description>{ error }</Notice.Description>
				</Notice.Root>
			</div>
		);
	}

	if ( ! data ) {
		return null;
	}

	const paywallCard = paywall && newsletterScriptData?.paywallRules && (
		<PaywallRulesSection
			state={ paywall }
			options={ {
				...newsletterScriptData.paywallRules,
				hasActivePlan: data.newsletter_has_active_plan,
			} }
			onChange={ setPaywall }
			onSuccess={ createSuccessNotice }
			plansUrl={ newsletterScriptData.setupPaymentPlansUrl }
		/>
	);

	return (
		<CategoriesProvider>
			{ ! hasConnectedOwner && (
				<div className="newsletter-settings-connect-notice">
					<Notice.Root intent="warning">
						<Notice.Description>
							{ createInterpolateElement(
								__(
									'Connect your WordPress.com account to enable and set up your newsletter. <a>Connect now</a>',
									'jetpack-newsletter'
								),
								{
									a: connectUrl ? <a href={ connectUrl } /> : <span />,
								}
							) }
						</Notice.Description>
					</Notice.Root>
				</div>
			) }
			<Disabled
				isDisabled={ ! hasConnectedOwner }
				className={ ! hasConnectedOwner ? 'newsletter-settings-disabled' : undefined }
			>
				<Stack gap="lg" direction="column" className="newsletter-settings">
					{ isModernized ? (
						<Disabled isDisabled={ ! data.subscriptions }>
							<Stack gap="lg" direction="column">
								<PaidNewsletterSection
									isNewsletterEnabled={ data.subscriptions }
									hasActivePlan={ data.newsletter_has_active_plan }
								/>
								{ paywallCard }

								<EmailDefaultsSection
									data={ data }
									onChange={ autoSaveEmailDefaults }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<SubscriptionsSection
									data={ data }
									savedData={ savedData }
									onChange={ handleSubscriptionChange }
									onSaveRules={ saveSubscriptions }
									onSave={ saveSubscriptionSettings }
									isSaving={ isSavingSubscriptions }
									hasChanges={ hasSubscriptionChanges }
									changedKeys={ Object.keys( subscriptionChanges ) }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<EmailContentSection
									data={ data }
									onChange={ autoSaveEmailContent }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<EmailDesignSection isNewsletterEnabled={ data.subscriptions } />

								<EmailBylineSection
									data={ data }
									onChange={ autoSaveEmailByline }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<EmailSenderSettingsSection
									data={ data }
									onChange={ handleSenderNameChange }
									onSave={ saveSenderName }
									isSaving={ isSavingSenderName }
									hasChanges={ hasSenderNameChanges }
									changedKeys={ Object.keys( senderNameChanges ) }
									isNewsletterEnabled={ data.subscriptions }
								/>

								{ customEmailFooterSupported && (
									<EmailFooterSection
										data={ data }
										onChange={ handleFooterChange }
										onSave={ saveFooter }
										isSaving={ isSavingFooter }
										hasChanges={ hasFooterChanges }
										changedKeys={ Object.keys( footerChanges ) }
										isNewsletterEnabled={ data.subscriptions }
									/>
								) }

								<EmailReplyToSettingsSection
									data={ data }
									onChange={ autoSaveReplyToSettings }
									onUnsentAddressChange={ setHasUnsentReplyTo }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<EmailTrackingSection
									data={ data }
									onChange={ autoSaveEmailTracking }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<WelcomeEmailSection
									data={ data }
									onChange={ handleWelcomeEmailChange }
									onSave={ saveWelcomeEmail }
									isSaving={ isSavingWelcomeEmail }
									hasChanges={ hasWelcomeEmailChanges }
									changedKeys={ Object.keys( welcomeEmailChanges ) }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<SubscribeModalSection
									data={ data }
									onChange={ handleSubscribeModalChange }
									onSave={ saveSubscribeModal }
									isSaving={ isSavingSubscribeModal }
									hasChanges={ hasSubscribeModalChanges }
									changedKeys={ Object.keys( subscribeModalChanges ) }
									isNewsletterEnabled={ data.subscriptions }
								/>

								<NewsletterCategoriesSection
									data={ data }
									onChange={ handleNewsletterCategoriesChange }
									onSave={ saveNewsletterCategories }
									isSaving={ isSavingNewsletterCategories }
									hasChanges={ hasNewsletterCategoriesChanges }
									changedKeys={ Object.keys( newsletterCategoriesChanges ) }
									isNewsletterEnabled={ data.subscriptions }
								/>
							</Stack>
						</Disabled>
					) : (
						<>
							<NewsletterSection data={ data } onChange={ autoSaveNewsletterSettings } />

							<Disabled isDisabled={ ! data.subscriptions }>
								<Stack gap="lg" direction="column">
									<LegacySubscriptionsSection
										data={ data }
										onChange={ handleSubscriptionChange }
										onSave={ saveSubscriptionSettings }
										isSaving={ isSavingSubscriptions }
										hasChanges={ hasSubscriptionChanges }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<PaidNewsletterSection
										isNewsletterEnabled={ data.subscriptions }
										hasActivePlan={ data.newsletter_has_active_plan }
									/>
									{ paywallCard }

									<NewsletterCategoriesSection
										data={ data }
										onChange={ handleNewsletterCategoriesChange }
										onSave={ saveNewsletterCategories }
										isSaving={ isSavingNewsletterCategories }
										hasChanges={ hasNewsletterCategoriesChanges }
										changedKeys={ Object.keys( newsletterCategoriesChanges ) }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<EmailContentSection
										data={ data }
										onChange={ autoSaveEmailContent }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<EmailDesignSection isNewsletterEnabled={ data.subscriptions } />

									<EmailBylineSection
										data={ data }
										onChange={ autoSaveEmailByline }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<EmailSenderSettingsSection
										data={ data }
										onChange={ handleSenderNameChange }
										onSave={ saveSenderName }
										isSaving={ isSavingSenderName }
										hasChanges={ hasSenderNameChanges }
										changedKeys={ Object.keys( senderNameChanges ) }
										isNewsletterEnabled={ data.subscriptions }
									/>

									{ customEmailFooterSupported && (
										<EmailFooterSection
											data={ data }
											onChange={ handleFooterChange }
											onSave={ saveFooter }
											isSaving={ isSavingFooter }
											hasChanges={ hasFooterChanges }
											changedKeys={ Object.keys( footerChanges ) }
											isNewsletterEnabled={ data.subscriptions }
										/>
									) }

									<EmailReplyToSettingsSection
										data={ data }
										onChange={ autoSaveReplyToSettings }
										onUnsentAddressChange={ setHasUnsentReplyTo }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<EmailTrackingSection
										data={ data }
										onChange={ autoSaveEmailTracking }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<WelcomeEmailSection
										data={ data }
										onChange={ handleWelcomeEmailChange }
										onSave={ saveWelcomeEmail }
										isSaving={ isSavingWelcomeEmail }
										hasChanges={ hasWelcomeEmailChanges }
										changedKeys={ Object.keys( welcomeEmailChanges ) }
										isNewsletterEnabled={ data.subscriptions }
									/>

									<SubscribeModalSection
										data={ data }
										onChange={ handleSubscribeModalChange }
										onSave={ saveSubscribeModal }
										isSaving={ isSavingSubscribeModal }
										hasChanges={ hasSubscribeModalChanges }
										changedKeys={ Object.keys( subscribeModalChanges ) }
										isNewsletterEnabled={ data.subscriptions }
									/>
								</Stack>
							</Disabled>
						</>
					) }
				</Stack>
			</Disabled>
		</CategoriesProvider>
	);
}
