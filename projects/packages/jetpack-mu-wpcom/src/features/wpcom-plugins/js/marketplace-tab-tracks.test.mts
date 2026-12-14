import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
	clickEvent,
	discoverClickEvent,
	trackDetailsModals,
	trackDiscoverTab,
	trackMarketplaceTab,
	trackUpsell,
} from './marketplace-tab-tracks.ts';

describe( 'clickEvent', () => {
	it( 'names each tracked link and sends the props Calypso sends', () => {
		assert.deepEqual(
			clickEvent( 'purchase', { plugin: 'gravityforms', saas: 'false', needsPlan: 'true' } ),
			[
				'wpcom_marketplace_tab_purchase_click',
				{ plugin: 'gravityforms', is_saas_product: false, needs_plan_upgrade: true },
			]
		);
		assert.deepEqual( clickEvent( 'get_started', { plugin: 'mailpoet-business', saas: 'true' } ), [
			'wpcom_marketplace_tab_get_started_click',
			{ plugin: 'mailpoet-business', is_saas_product: true, needs_plan_upgrade: false },
		] );
		assert.equal(
			clickEvent( 'details', { plugin: 'gravityforms' } )?.[ 0 ],
			'wpcom_marketplace_tab_details_click'
		);
	} );

	it( 'ignores a link it does not know', () => {
		assert.equal( clickEvent( 'toString', { plugin: 'gravityforms' } ), null );
		assert.equal( clickEvent( undefined, { plugin: 'gravityforms' } ), null );
	} );

	it( 'ignores a card with no product slug', () => {
		assert.equal( clickEvent( 'purchase', {} ), null );
	} );
} );

describe( 'trackMarketplaceTab', () => {
	const card = { dataset: { plugin: 'mailpoet-business', saas: 'true' } };
	const link = {
		dataset: { wpcomMarketplaceTrack: 'get_started' },
		closest: ( selector: string ) => ( selector === '.wpcom-marketplace-card' ? card : null ),
	};

	/**
	 * A page with a grid of two cards, recording what it is told to track.
	 *
	 * @return The page, the recorded events, and a way to click inside the grid.
	 */
	function page() {
		type OnClick = ( event: { target: unknown } ) => void;

		const events: unknown[] = [];
		let onClick: OnClick | undefined;
		const grid = {
			querySelectorAll: () => ( { length: 2 } ),
			addEventListener: ( _type: string, handler: OnClick ) => ( onClick = handler ),
		};
		const doc = { querySelector: () => grid } as unknown as Document;

		trackMarketplaceTab( doc, ( ...event ) => events.push( event ) );

		return { events, click: ( target: unknown ) => onClick?.( { target } ) };
	}

	it( 'records the view with the number of cards', () => {
		assert.deepEqual( page().events, [ [ 'wpcom_marketplace_tab_view', { plugin_count: 2 } ] ] );
	} );

	it( 'records a click on a tracked link, and nothing for anywhere else', () => {
		const { events, click } = page();

		click( { closest: () => link } );
		click( { closest: () => null } );

		assert.deepEqual( events.slice( 1 ), [
			[
				'wpcom_marketplace_tab_get_started_click',
				{ plugin: 'mailpoet-business', is_saas_product: true, needs_plan_upgrade: false },
			],
		] );
	} );

	it( 'records a click on a tracked button, which the included install control is', () => {
		const { events, click } = page();
		const button = {
			dataset: { wpcomMarketplaceTrack: 'included_install' },
			closest: () => ( {
				dataset: { plugin: 'woocommerce-bookings', saas: 'false', needsPlan: 'false' },
			} ),
		};

		click( {
			closest: ( selector: string ) =>
				selector.split( ', ' ).includes( 'button[data-wpcom-marketplace-track]' ) ? button : null,
		} );

		assert.deepEqual( events.slice( 1 ), [
			[
				'wpcom_marketplace_tab_included_install_click',
				{ plugin: 'woocommerce-bookings', is_saas_product: false, needs_plan_upgrade: false },
			],
		] );
	} );

	it( 'still records the view when the catalog could not be loaded', () => {
		const events: unknown[] = [];
		const doc = { querySelector: () => null } as unknown as Document;

		trackMarketplaceTab( doc, ( ...event ) => events.push( event ) );

		assert.deepEqual( events, [ [ 'wpcom_marketplace_tab_view', { plugin_count: 0 } ] ] );
	} );
} );

describe( 'trackDetailsModals', () => {
	it( "records a click on a modal's button once, as its card would, from wherever the modal is", () => {
		type Listener = ( event: { target: unknown } ) => void;

		const events: unknown[] = [];
		let onLoad: Listener | undefined;
		const doc = {
			addEventListener: ( _type: string, handler: Listener ) => ( onLoad = handler ),
		} as unknown as Document;

		trackDetailsModals( doc, ( ...event ) => events.push( event ), { tab: 'discover' } );

		const clicks: Listener[] = [];
		const modal = {
			addEventListener: ( _type: string, handler: Listener ) => clicks.push( handler ),
		};
		const details = { dataset: { plugin: 'gravityforms', saas: 'false', needsPlan: 'true' } };
		const link = {
			dataset: { wpcomMarketplaceTrack: 'purchase' },
			closest: ( selector: string ) =>
				selector === '.wpcom-marketplace-details' ? details : null,
		};

		onLoad?.( { target: { contentDocument: modal } } );
		// The same modal again, and an image on the page.
		onLoad?.( { target: { contentDocument: modal } } );
		onLoad?.( { target: {} } );

		clicks.forEach( click => click( { target: { closest: () => link } } ) );
		clicks.forEach( click => click( { target: { closest: () => null } } ) );

		assert.deepEqual( events, [
			[
				'wpcom_marketplace_tab_purchase_click',
				{
					plugin: 'gravityforms',
					is_saas_product: false,
					needs_plan_upgrade: true,
					tab: 'discover',
					placement: 'details_modal',
				},
			],
		] );
	} );
} );

describe( 'discoverClickEvent', () => {
	/**
	 * Something clicked on the Discover tab, which finds its ancestors by the selectors the tab uses.
	 *
	 * @param ancestors - Each ancestor `closest()` should find, keyed by selector.
	 * @return The clicked element.
	 */
	function clicked( ancestors: Record< string, object > ) {
		return { closest: ( selector: string ) => ancestors[ selector ] ?? null } as unknown as Element;
	}

	const section = { dataset: { section: 'popular' } };
	const classes = ( ...names: string[] ) => ( {
		contains: ( name: string ) => names.includes( name ),
	} );
	const card = { classList: classes(), dataset: {} };
	const marketplaceCard = {
		classList: classes( 'wpcom-marketplace-card' ),
		dataset: { plugin: 'gravityforms', needsPlan: 'true' },
	};
	const button = ( slug: string, className: string ) => ( {
		dataset: { slug },
		classList: classes( className ),
	} );

	const cases: [ string, Record< string, object >, unknown ][] = [
		[
			'a Browse all link, with its section',
			{
				'.wpcom-discover-section': section,
				'a[data-wpcom-discover-track]': { dataset: { wpcomDiscoverTrack: 'browse_all' } },
			},
			[ 'wpcom_plugins_discover_browse_all_click', { section: 'popular' } ],
		],
		[
			"a Marketplace card's purchase, as the Premium tab records it plus where it was",
			{
				'.wpcom-discover-section': section,
				'.plugin-card': marketplaceCard,
				'a[data-wpcom-marketplace-track]': { dataset: { wpcomMarketplaceTrack: 'purchase' } },
			},
			[
				'wpcom_marketplace_tab_purchase_click',
				{
					plugin: 'gravityforms',
					is_saas_product: false,
					needs_plan_upgrade: true,
					tab: 'discover',
					section: 'popular',
				},
			],
		],
		[
			"a free plugin's Install Now",
			{
				'.wpcom-discover-section': section,
				'.plugin-card': card,
				'.plugin-action-buttons .button': button( 'akismet', 'install-now' ),
			},
			[
				'wpcom_plugins_discover_plugin_click',
				{ plugin: 'akismet', action: 'install', section: 'popular' },
			],
		],
		[
			"a free plugin's Upgrade, on a Simple site",
			{
				'.wpcom-discover-section': section,
				'.plugin-card': card,
				'.plugin-action-buttons .button': button( 'akismet', 'wpcom-plugin-install-upgrade' ),
			},
			[
				'wpcom_plugins_discover_plugin_click',
				{ plugin: 'akismet', action: 'upgrade', section: 'popular' },
			],
		],
		[
			"a free plugin's Install Now on a Simple site",
			{
				'.wpcom-discover-section': section,
				'.plugin-card': card,
				'.plugin-action-buttons .button': button( 'akismet', 'wpcom-plugin-install-now' ),
			},
			[
				'wpcom_plugins_discover_plugin_click',
				{ plugin: 'akismet', action: 'install', section: 'popular' },
			],
		],
		[
			'a button with no known class as other',
			{
				'.wpcom-discover-section': section,
				'.plugin-card': card,
				'.plugin-action-buttons .button': button( 'akismet', 'button' ),
			},
			[
				'wpcom_plugins_discover_plugin_click',
				{ plugin: 'akismet', action: 'other', section: 'popular' },
			],
		],
	];

	for ( const [ name, ancestors, expected ] of cases ) {
		it( `records ${ name }`, () => {
			assert.deepEqual( discoverClickEvent( clicked( ancestors ) ), expected );
		} );
	}

	it( 'ignores clicks on cards in search results, which belong to no section', () => {
		assert.equal(
			discoverClickEvent(
				clicked( {
					'.plugin-card': card,
					'.plugin-action-buttons .button': button( 'akismet', 'install-now' ),
				} )
			),
			null
		);
	} );
} );

describe( 'trackDiscoverTab', () => {
	it( 'records nothing and says so on any other tab, so the Premium tab is tracked instead', () => {
		const events: unknown[] = [];
		const doc = { querySelector: () => null } as unknown as Document;

		assert.equal(
			trackDiscoverTab( doc, ( ...event ) => events.push( event ) ),
			false
		);
		assert.deepEqual( events, [] );
	} );
} );

describe( 'trackUpsell', () => {
	it( 'records the banner and its click with the tab, and nothing on a page without it', () => {
		const events: unknown[] = [];
		let onClick: ( () => void ) | undefined;
		const button = {
			addEventListener: ( _type: string, handler: () => void ) => ( onClick = handler ),
		};
		const banner = { dataset: { tab: 'popular' }, querySelector: () => button };

		trackUpsell( { querySelector: () => null } as unknown as Document, ( ...event ) =>
			events.push( event )
		);
		trackUpsell( { querySelector: () => banner } as unknown as Document, ( ...event ) =>
			events.push( event )
		);
		onClick?.();

		assert.deepEqual( events, [
			[ 'wpcom_plugins_upsell_view', { tab: 'popular' } ],
			[ 'wpcom_plugins_upsell_click', { tab: 'popular' } ],
		] );
	} );
} );
