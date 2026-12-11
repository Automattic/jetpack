/**
 * Tracks events for the links and buttons on a Marketplace card, keyed by their `data-wpcom-marketplace-track`.
 */
const CLICK_EVENTS = new Map( [
	[ 'details', 'wpcom_marketplace_tab_details_click' ],
	[ 'get_started', 'wpcom_marketplace_tab_get_started_click' ],
	[ 'purchase', 'wpcom_marketplace_tab_purchase_click' ],
	[ 'included_install', 'wpcom_marketplace_tab_included_install_click' ],
] );

const VIEW_EVENT = 'wpcom_marketplace_tab_view';

type Track = ( name: string, props: Record< string, unknown > ) => void;

/**
 * The event a click on a card's link records, with the props Calypso sends for the same click.
 *
 * @param action         - The link's `data-wpcom-marketplace-track` value.
 * @param card           - The card's dataset.
 * @param card.plugin    - Marketplace product slug.
 * @param card.saas      - 'true' for a product sold by the vendor.
 * @param card.needsPlan - 'true' when buying it also buys a plan.
 * @return Event name and props, or null when the click is not one we track.
 */
export function clickEvent(
	action: string | undefined,
	card: { plugin?: string; saas?: string; needsPlan?: string }
): [ string, { plugin: string; is_saas_product: boolean; needs_plan_upgrade: boolean } ] | null {
	const name = action ? CLICK_EVENTS.get( action ) : undefined;

	if ( ! name || ! card.plugin ) {
		return null;
	}

	return [
		name,
		{
			plugin: card.plugin,
			is_saas_product: card.saas === 'true',
			needs_plan_upgrade: card.needsPlan === 'true',
		},
	];
}

/**
 * Records the tab's view, then each tracked click on its cards.
 *
 * @param doc   - The Add Plugins page.
 * @param track - Records one Tracks event.
 */
export function trackMarketplaceTab( doc: Document, track: Track ) {
	const grid = doc.querySelector< HTMLElement >( '#the-list' );

	track( VIEW_EVENT, {
		plugin_count: grid?.querySelectorAll( '.plugin-card' ).length ?? 0,
	} );

	// On the grid, not the document: plugin-install.js stops a Details click at .wrap.
	grid?.addEventListener( 'click', event => {
		const link = ( event.target as Element ).closest< HTMLElement >(
			'a[data-wpcom-marketplace-track], button[data-wpcom-marketplace-track]'
		);
		const card = link?.closest< HTMLElement >( '.wpcom-marketplace-card' );
		const tracked =
			link && card ? clickEvent( link.dataset.wpcomMarketplaceTrack, card.dataset ) : null;

		if ( tracked ) {
			track( ...tracked );
		}
	} );
}

/**
 * Records each click on the button in a Marketplace product's details modal, as its card would.
 *
 * Each modal is a page in an iframe, so its clicks are watched from here as each one loads.
 *
 * @param doc   - The Add Plugins page.
 * @param track - Records one Tracks event.
 * @param props - Props to add to each event, such as the tab.
 */
export function trackDetailsModals(
	doc: Document,
	track: Track,
	props: Record< string, unknown > = {}
) {
	const watched = new WeakSet< Document >();

	// Capturing, since a frame's load event does not bubble.
	doc.addEventListener(
		'load',
		event => {
			const modal = ( event.target as HTMLIFrameElement ).contentDocument;
			if ( ! modal || watched.has( modal ) ) {
				return;
			}
			watched.add( modal );

			modal.addEventListener( 'click', click => {
				const link = ( click.target as Element ).closest< HTMLElement >(
					'a[data-wpcom-marketplace-track]'
				);
				const details = link?.closest< HTMLElement >( '.wpcom-marketplace-details' );
				const tracked =
					link && details
						? clickEvent( link.dataset.wpcomMarketplaceTrack, details.dataset )
						: null;

				if ( tracked ) {
					track( tracked[ 0 ], { ...tracked[ 1 ], ...props, placement: 'details_modal' } );
				}
			} );
		},
		true
	);
}

const DISCOVER_VIEW_EVENT = 'wpcom_plugins_discover_view';
const DISCOVER_PLUGIN_EVENT = 'wpcom_plugins_discover_plugin_click';

/**
 * Tracks events for the Discover tab's own links, keyed by their `data-wpcom-discover-track`.
 */
const DISCOVER_CLICK_EVENTS = new Map( [
	[ 'browse_all', 'wpcom_plugins_discover_browse_all_click' ],
] );

/**
 * What a card's button does, from the classes core and the Simple screen give it.
 *
 * @param button - The card's button.
 * @return 'install', 'upgrade', 'activate', 'update' or 'other'.
 */
function buttonAction( button: HTMLElement ): string {
	if (
		button.classList.contains( 'install-now' ) ||
		button.classList.contains( 'wpcom-plugin-install-now' )
	) {
		return 'install';
	}
	if ( button.classList.contains( 'wpcom-plugin-install-upgrade' ) ) {
		return 'upgrade';
	}
	if ( button.classList.contains( 'activate-now' ) ) {
		return 'activate';
	}
	if ( button.classList.contains( 'update-now' ) ) {
		return 'update';
	}
	return 'other';
}

/**
 * The event a click on the Discover tab records, if any.
 *
 * Its own links, the Marketplace card links the Premium tab tracks, and every other card's
 * button, each with the section it was in.
 *
 * @param target - What was clicked.
 * @return Event name and props, or null when the click is not one we track.
 */
export function discoverClickEvent(
	target: Element
): [ string, Record< string, unknown > ] | null {
	const section = target.closest< HTMLElement >( '.wpcom-discover-section' )?.dataset.section;

	const own = target.closest< HTMLElement >( 'a[data-wpcom-discover-track]' );
	if ( own ) {
		const name = DISCOVER_CLICK_EVENTS.get( own.dataset.wpcomDiscoverTrack ?? '' );
		return name ? [ name, section ? { section } : {} ] : null;
	}

	const card = target.closest< HTMLElement >( '.plugin-card' );
	if ( ! card || ! section ) {
		return null;
	}

	if ( card.classList.contains( 'wpcom-marketplace-card' ) ) {
		const link = target.closest< HTMLElement >( 'a[data-wpcom-marketplace-track]' );
		const tracked = link ? clickEvent( link.dataset.wpcomMarketplaceTrack, card.dataset ) : null;
		return tracked ? [ tracked[ 0 ], { ...tracked[ 1 ], tab: 'discover', section } ] : null;
	}

	const button = target.closest< HTMLElement >( '.plugin-action-buttons .button' );
	if ( ! button?.dataset.slug ) {
		return null;
	}

	return [
		DISCOVER_PLUGIN_EVENT,
		{ plugin: button.dataset.slug, action: buttonAction( button ), section },
	];
}

/**
 * Records the Discover tab's view, then each tracked click on it.
 *
 * @param doc   - The Add Plugins page.
 * @param track - Records one Tracks event.
 * @return Whether this page is the Discover tab.
 */
export function trackDiscoverTab( doc: Document, track: Track ): boolean {
	const tab = doc.querySelector< HTMLElement >( '[data-wpcom-plugins-tab="discover"]' );
	if ( ! tab ) {
		return false;
	}

	track( DISCOVER_VIEW_EVENT, {
		section_count: tab.querySelectorAll( '.wpcom-discover-section' ).length,
		plugin_count: tab.querySelectorAll( '.plugin-card' ).length,
		needs_plan_upgrade: doc.querySelector( '.wpcom-plugins-upsell' ) !== null,
	} );

	tab.addEventListener( 'click', event => {
		const tracked = discoverClickEvent( event.target as Element );
		if ( tracked ) {
			track( ...tracked );
		}
	} );

	return true;
}

/**
 * Records the upgrade banner's view and its button's click, with the tab it is on.
 *
 * @param doc   - The Add Plugins page.
 * @param track - Records one Tracks event.
 */
export function trackUpsell( doc: Document, track: Track ) {
	const banner = doc.querySelector< HTMLElement >( '.wpcom-plugins-upsell' );
	if ( ! banner ) {
		return;
	}

	const props = { tab: banner.dataset.tab ?? '' };

	track( 'wpcom_plugins_upsell_view', props );
	banner
		.querySelector( '.wpcom-plugins-upsell__button' )
		?.addEventListener( 'click', () => track( 'wpcom_plugins_upsell_click', props ) );
}
