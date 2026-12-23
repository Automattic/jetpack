<?php
/**
 * Lists the plugins WordPress.com sells as a tab on the core Add Plugins screen.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Owner;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Marketplace_Catalog;

/**
 * The tab's slug, which is also its `?tab=` value.
 */
const WPCOM_MARKETPLACE_TAB = 'wpcom-marketplace';

/**
 * Feature flag gating the tab.
 */
const WPCOM_MARKETPLACE_TAB_FLAG = 'wpcom-plugins-marketplace-tab';

/**
 * Registers the feature flag.
 *
 * Runs as this file loads, so the flag is listed wherever flags are read or toggled.
 *
 * @return void
 */
function wpcom_marketplace_register_flag() {
	Feature_Flags::register(
		WPCOM_MARKETPLACE_TAB_FLAG,
		array(
			// On for every site. Kept as an off switch, per site or for all, until the tab has settled.
			'default'     => true,
			'description' => 'Show WordPress.com partner and premium plugins as a Marketplace tab on the Add Plugins screen.',
			'owner'       => 'jetpack-mu-wpcom',
		)
	);
}
wpcom_marketplace_register_flag();

/**
 * Whether to show the tab on this site.
 *
 * @return bool
 */
function wpcom_marketplace_tab_enabled() {
	return Feature_Flags::is_enabled( WPCOM_MARKETPLACE_TAB_FLAG );
}

/**
 * Adds the tab to the Add Plugins screen, ahead of Featured.
 *
 * Placed before Featured rather than at the very front, which leaves core's own
 * Search Results and Beta Testing tabs first on the screens that add them. The
 * Discover tab then goes ahead of it, as the screen's default view.
 *
 * @param string[] $tabs Tabs shown on the Add Plugins screen.
 * @return string[]
 */
function wpcom_marketplace_add_tab( $tabs ) {
	if ( ! wpcom_marketplace_tab_enabled() || ! is_array( $tabs ) ) {
		return $tabs;
	}

	$label = _x( 'Premium', 'Plugin Installer', 'jetpack-mu-wpcom' );

	$position = array_search( 'featured', array_keys( $tabs ), true );
	if ( false === $position ) {
		return array_merge( array( WPCOM_MARKETPLACE_TAB => $label ), $tabs );
	}

	return array_merge(
		array_slice( $tabs, 0, $position, true ),
		array( WPCOM_MARKETPLACE_TAB => $label ),
		array_slice( $tabs, $position, null, true )
	);
}
add_filter( 'install_plugins_tabs', 'wpcom_marketplace_add_tab' );

/**
 * Answers the plugin API from the marketplace catalog.
 *
 * Serves the tab's listing, asked for by wpcom_marketplace_table_args(), and the details
 * modal for any of our products.
 *
 * @param false|object|WP_Error $result The result object or array. Default false.
 * @param string                $action The type of information being requested.
 * @param object                $args   Plugin API arguments.
 * @return false|object|WP_Error
 */
function wpcom_marketplace_serve_plugins_api( $result, $action, $args ) {
	if ( false !== $result || ! wpcom_marketplace_tab_enabled() ) {
		return $result;
	}

	if ( 'query_plugins' === $action && ! empty( $args->wpcom_marketplace ) ) {
		$products = Marketplace_Catalog::get_products();

		// Core's list table shows this with a Try Again button.
		if ( empty( $products ) ) {
			return new WP_Error( 'wpcom_marketplace_unavailable', __( 'These plugins could not be loaded right now. Please try again in a few minutes.', 'jetpack-mu-wpcom' ) );
		}

		return (object) array(
			'info'    => array(
				'page'    => 1,
				'pages'   => 1,
				'results' => count( $products ),
			),
			'plugins' => array_map( 'wpcom_marketplace_for_core', array_values( $products ) ),
		);
	}

	// Scoped to the plugin screens: plugins_api( 'plugin_information' ) is called from
	// unrelated admin pages too, and none of those should pay for a catalog fetch.
	if ( 'plugin_information' === $action && ! empty( $args->slug ) && wpcom_marketplace_on_plugin_install_screen() ) {
		$product = Marketplace_Catalog::get_product_details( (string) $args->slug );

		if ( null !== $product ) {
			return (object) $product;
		}
	}

	return $result;
}
add_filter( 'plugins_api', 'wpcom_marketplace_serve_plugins_api', 10, 3 );

/**
 * Has core's plugin list table ask for the whole catalog on this tab, on one page.
 *
 * Core has no query for a tab it does not know and passes false. The marker is what
 * wpcom_marketplace_serve_plugins_api() answers.
 *
 * @param array|false $args Plugin API arguments core built for this tab.
 * @return array|false
 */
function wpcom_marketplace_table_args( $args ) {
	if ( ! wpcom_marketplace_tab_enabled() ) {
		return $args;
	}

	return array(
		'page'              => 1,
		'per_page'          => max( 1, count( Marketplace_Catalog::get_products() ) ),
		'locale'            => get_user_locale(),
		'wpcom_marketplace' => true,
	);
}
add_filter( 'install_plugins_table_api_args_' . WPCOM_MARKETPLACE_TAB, 'wpcom_marketplace_table_args' );

/**
 * Whether this request is the Add Plugins screen, the details modal included.
 *
 * Simple sites draw that screen from their own page, which calls itself core's screen.
 *
 * @return bool
 */
function wpcom_marketplace_on_plugin_install_screen() {
	if ( isset( $GLOBALS['pagenow'] ) && 'plugin-install.php' === $GLOBALS['pagenow'] ) {
		return true;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return null !== $screen && 'plugin-install' === $screen->id;
}

/**
 * Whether a plugin is on this site already.
 *
 * Simple sites draw the Add Plugins screen without core's plugin install functions, and have
 * nothing installed.
 *
 * @param array $plugin Plugin data.
 * @return bool
 */
function wpcom_marketplace_is_installed( array $plugin ) {
	if ( ! function_exists( 'install_plugin_install_status' ) ) {
		return false;
	}

	$slug = (string) ( $plugin['slug'] ?? '' );

	return wpcom_marketplace_has_update( $slug ) || '' !== wpcom_marketplace_installed_version( $slug );
}

/**
 * The version of the plugin installed in a slug's directory, as core finds it.
 *
 * @param string $slug Plugin slug.
 * @return string Installed version, or an empty string when nothing is installed there.
 */
function wpcom_marketplace_installed_version( $slug ) {
	if ( '' === $slug || ! function_exists( 'get_plugins' ) || ! is_dir( WP_PLUGIN_DIR . '/' . $slug ) ) {
		return '';
	}

	$installed = get_plugins( '/' . $slug );

	return $installed ? (string) ( reset( $installed )['Version'] ?? '' ) : '';
}

/**
 * Whether the update_plugins transient has an update waiting for a slug.
 *
 * @param string $slug Plugin slug.
 * @return bool
 */
function wpcom_marketplace_has_update( $slug ) {
	$updates = get_site_transient( 'update_plugins' );

	foreach ( (array) ( $updates->response ?? array() ) as $update ) {
		if ( is_object( $update ) && isset( $update->slug ) && $update->slug === $slug ) {
			return true;
		}
	}

	return false;
}

/**
 * A card as core should see it: no newer than what this site can update to, and needing only what it lacks.
 *
 * Core takes an older installed copy with no update entry as stale update data and reruns
 * wp_update_plugins() on every call, once per card; products updated from elsewhere never get one.
 *
 * @param array $card Normalized product data.
 * @return array
 */
function wpcom_marketplace_for_core( array $card ) {
	$slug      = (string) ( $card['slug'] ?? '' );
	$installed = wpcom_marketplace_installed_version( $slug );

	if ( '' !== $installed && version_compare( (string) ( $card['version'] ?? '' ), $installed, '>' ) && ! wpcom_marketplace_has_update( $slug ) ) {
		$card['version'] = $installed;
	}

	// An installed product keeps them all: core's Activate button checks that each one is active.
	if ( ! empty( $card['requires_plugins'] ) && ! wpcom_marketplace_is_installed( $card ) ) {
		$card['requires_plugins'] = array_values(
			array_filter(
				$card['requires_plugins'],
				function ( $dependency ) {
					return ! wpcom_marketplace_is_installed( array( 'slug' => $dependency ) );
				}
			)
		);
	}

	return $card;
}

/**
 * Whether buying a product here also means buying a plan, as on a free Simple site.
 *
 * @return bool
 */
function wpcom_marketplace_needs_plan() {
	return function_exists( 'wpcom_site_has_feature' ) && ! wpcom_site_has_feature( 'install-purchased-plugins' );
}

/**
 * The software slugs of the products a plan with the Woo bundle includes.
 *
 * @return string[]
 */
function wpcom_marketplace_included_slugs() {
	/**
	 * Filters the Marketplace products a plan with the Woo bundle includes at no extra cost.
	 *
	 * @since 6.12.0
	 *
	 * @param string[] $slugs Software slugs.
	 */
	return (array) apply_filters( 'wpcom_marketplace_included_slugs', array( 'woocommerce-bookings', 'woocommerce-subscriptions' ) );
}

/**
 * Whether this site's plan includes a product, so it installs it rather than buys it.
 *
 * Decided per request, never in the catalog: the catalog transient is shared by every user of the site.
 *
 * @param array $card Normalized product data.
 * @return bool
 */
function wpcom_marketplace_is_included( array $card ) {
	// The slug first, so only the bundle's cards pay for the feature check.
	if ( ! in_array( (string) ( $card['slug'] ?? '' ), wpcom_marketplace_included_slugs(), true ) ) {
		return false;
	}

	// A string, not a WPCOM_Features constant: an older wpcomsh has none, and a missing constant is fatal.
	return function_exists( 'wpcom_site_has_feature' ) && wpcom_site_has_feature( 'woo-bundle-extensions' );
}

/**
 * The billing term the cards price and sell at, when a product has it.
 *
 * Checkout lets people change the term there with the product in front of them.
 */
const WPCOM_MARKETPLACE_TERM = 'monthly';

/**
 * The term a card prices and sells at: WPCOM_MARKETPLACE_TERM when the product has it with a price, or yearly.
 *
 * One answer for both, so the card never shows one term's price over the other term's checkout.
 *
 * @param array $card Normalized product data.
 * @return string 'monthly' or 'yearly'.
 */
function wpcom_marketplace_checkout_term( array $card ) {
	$term = $card['wpcom_pricing'][ WPCOM_MARKETPLACE_TERM ] ?? array();

	return '' !== (string) ( $term['slug'] ?? '' ) && '' !== (string) ( $term['price'] ?? '' ) ? WPCOM_MARKETPLACE_TERM : 'yearly';
}

/**
 * The noun a price is read with, as in "$10.00/month".
 *
 * @param string $term 'yearly' or 'monthly'.
 * @return string
 */
function wpcom_marketplace_term_noun( $term ) {
	return 'monthly' === $term
		? __( 'month', 'jetpack-mu-wpcom' )
		: __( 'year', 'jetpack-mu-wpcom' );
}

/**
 * A card's description, as plain text cut to fit core's card.
 *
 * WordPress.org caps short descriptions at 150 characters, which is what core's card is sized for.
 *
 * @param array $card Normalized product data.
 * @return string
 */
function wpcom_marketplace_card_description( array $card ) {
	$description = wp_strip_all_tags( (string) ( $card['short_description'] ?? '' ) );
	if ( mb_strlen( $description ) <= 150 ) {
		return $description;
	}

	$cut   = mb_substr( $description, 0, 150 );
	$space = mb_strrpos( $cut, ' ' );

	return rtrim( false === $space ? $cut : mb_substr( $cut, 0, $space ), ' .,;:' ) . '…';
}

/**
 * The price as its two rows of markup: the headline, and the line under it.
 *
 * The headline is the monthly price, which is what the button charges. Under it, the yearly
 * price and its saving, or that the site needs a plan upgrade first. Both are prices a buyer
 * can really be charged: neither is the year divided by twelve.
 *
 * @param array $card Normalized product data.
 * @return array{headline: string, note: string} Escaped markup, empty when there is nothing to show.
 */
function wpcom_marketplace_price_rows( array $card ) {
	if ( wpcom_marketplace_is_included( $card ) ) {
		return array(
			'headline' => '<span class="wpcom-marketplace-card__amount">' . esc_html__( 'Included with your plan', 'jetpack-mu-wpcom' ) . '</span>',
			'note'     => '',
		);
	}

	// The vendor sets a referral's price, so it gets Calypso's list-card wording, not the store's figures.
	if ( Marketplace_Catalog::is_referral( $card ) ) {
		return array(
			'headline' => '<span class="wpcom-marketplace-card__amount">' . esc_html__( 'Start for free', 'jetpack-mu-wpcom' ) . '</span>',
			'note'     => '',
		);
	}

	$pricing = $card['wpcom_pricing'] ?? array();
	$yearly  = (string) ( $pricing['yearly']['price'] ?? '' );
	$monthly = (string) ( $pricing['monthly']['price'] ?? '' );
	$saving  = (int) ( $card['wpcom_saving'] ?? 0 );

	if ( '' === $yearly && '' === $monthly ) {
		return array(
			'headline' => '',
			'note'     => '',
		);
	}

	$by_month = 'monthly' === wpcom_marketplace_checkout_term( $card );

	$headline = sprintf(
		'<span class="wpcom-marketplace-card__amount">%s</span> <span class="wpcom-marketplace-card__per">/%s</span>',
		esc_html( $by_month ? $monthly : $yearly ),
		esc_html( wpcom_marketplace_term_noun( $by_month ? 'monthly' : 'yearly' ) )
	);

	$note = '';
	if ( wpcom_marketplace_needs_plan() ) {
		$note = '<span class="wpcom-marketplace-card__requirement">' . esc_html__( 'Requires a plan upgrade', 'jetpack-mu-wpcom' ) . '</span>';
	} elseif ( $by_month && '' !== $yearly ) {
		/* translators: %s: Price per year, for example $118.80. */
		$note = '<span class="wpcom-marketplace-card__note">' . esc_html( sprintf( __( 'or %s/year', 'jetpack-mu-wpcom' ), $yearly ) ) . '</span>';

		if ( $saving >= 5 ) {
			/* translators: %d: Percentage saved, for example 31. */
			$note .= ' <span class="wpcom-marketplace-card__saving">' . esc_html( sprintf( __( 'Save %d%%', 'jetpack-mu-wpcom' ), $saving ) ) . '</span>';
		}
	}

	return array(
		'headline' => $headline,
		'note'     => $note,
	);
}

/**
 * The card's action, which is a purchase unless the plugin is already here or the plan includes it.
 *
 * Installed products keep core's button: Marketplace_Products_Updater already gives
 * core the right package URL, so Activate, Update and Active all behave.
 *
 * @param array  $card     Normalized product data.
 * @param string $back_url Where checkout's Back link returns to. Defaults to the Marketplace tab.
 * @return string Button markup.
 */
function wpcom_marketplace_card_button( array $card, $back_url = '' ) {
	$name = (string) ( $card['name'] ?? $card['slug'] ?? '' );

	if ( wpcom_marketplace_is_installed( $card ) ) {
		return function_exists( 'wp_get_plugin_action_button' )
			? wp_get_plugin_action_button( $name, $card, true, true )
			: '';
	}

	// The plan already pays for it. WordPress.com installs it, so there is no URL to follow.
	if ( wpcom_marketplace_is_included( $card ) ) {
		return sprintf(
			'<button type="button" class="button button-compact wpcom-marketplace-card__include" data-wpcom-marketplace-track="included_install" data-wpcom-marketplace-slug="%s" aria-label="%s">%s</button>',
			esc_attr( (string) $card['slug'] ),
			/* translators: %s: Plugin name. */
			esc_attr( sprintf( __( 'Install %s', 'jetpack-mu-wpcom' ), $name ) ),
			esc_html__( 'Install', 'jetpack-mu-wpcom' )
		);
	}

	/*
	 * Checkout cannot complete a referral: the subscription is the vendor's to sell.
	 * Sending someone there would take payment for the wrong thing.
	 */
	if ( Marketplace_Catalog::is_referral( $card ) ) {
		if ( '' === (string) ( $card['wpcom_referral_url'] ?? '' ) ) {
			return '';
		}

		$referral = Marketplace_Catalog::referral_url( $card, (int) Expiry_Owner::current_user_wpcom_id() );
		/* translators: %s: Plugin name. */
		$label = __( 'Get started with %s on the vendor site', 'jetpack-mu-wpcom' );

		// With no WordPress.com account to refer, Calypso's product page can sign them in first.
		if ( '' === $referral ) {
			$referral = Marketplace_Catalog::product_url( $card['wpcom_product_slug'] ?? $card['slug'] );
			/* translators: %s: Plugin name. */
			$label = __( 'Get started with %s', 'jetpack-mu-wpcom' );
		}

		// No noreferrer: Calypso's link lets the vendor see where the visit came from, and so does this one.
		return sprintf(
			'<a class="button button-compact" href="%s" target="_blank" rel="noopener" data-wpcom-marketplace-track="get_started" aria-label="%s">%s</a>',
			esc_url( $referral ),
			esc_attr( sprintf( $label, $name ) ),
			esc_html__( 'Get started', 'jetpack-mu-wpcom' )
		);
	}

	$checkout = Marketplace_Catalog::checkout_url( $card, wpcom_marketplace_checkout_term( $card ), '' === $back_url ? wpcom_marketplace_tab_url() : $back_url );

	/**
	 * Filters where a Marketplace card's Purchase button leads.
	 *
	 * Simple sites add the plan the purchase needs, or send it through Calypso when the purchase
	 * cannot go ahead.
	 *
	 * @since 6.11.0
	 *
	 * @param string $checkout Checkout URL, or empty when there is no store product.
	 * @param array  $card     The product's card.
	 */
	$checkout = (string) apply_filters( 'wpcom_marketplace_checkout_url', $checkout, $card );

	// Without a store product there is nothing to buy, so fall back to the product page.
	if ( '' === $checkout ) {
		return sprintf(
			'<a class="button button-compact" href="%s" data-wpcom-marketplace-track="get_started" aria-label="%s">%s</a>',
			esc_url( Marketplace_Catalog::product_url( $card['wpcom_product_slug'] ?? $card['slug'] ) ),
			/* translators: %s: Plugin name. */
			esc_attr( sprintf( __( 'Get started with %s', 'jetpack-mu-wpcom' ), $name ) ),
			esc_html__( 'Get started', 'jetpack-mu-wpcom' )
		);
	}

	// A site whose plan does not include it buys one in the same checkout, through the filter above.
	if ( wpcom_marketplace_needs_plan() ) {
		return sprintf(
			'<a class="button button-compact wpcom-marketplace-card__upgrade" href="%s" data-wpcom-marketplace-track="purchase" aria-label="%s">%s</a>',
			esc_url( $checkout ),
			/* translators: %s: Plugin name. */
			esc_attr( sprintf( __( 'Upgrade your plan and purchase %s', 'jetpack-mu-wpcom' ), $name ) ),
			esc_html__( 'Upgrade and purchase', 'jetpack-mu-wpcom' )
		);
	}

	return sprintf(
		'<a class="button button-compact" href="%s" data-wpcom-marketplace-track="purchase" aria-label="%s">%s</a>',
		esc_url( $checkout ),
		/* translators: %s: Plugin name. */
		esc_attr( sprintf( __( 'Purchase and activate %s', 'jetpack-mu-wpcom' ), $name ) ),
		esc_html__( 'Purchase', 'jetpack-mu-wpcom' )
	);
}

/**
 * The tab's own URL, which is where checkout's Back link should return to.
 *
 * @return string
 */
function wpcom_marketplace_tab_url() {
	return wpcom_marketplace_url( array( 'tab' => WPCOM_MARKETPLACE_TAB ) );
}

/**
 * A URL with query args, each one encoded. Simple sites point plugin-install.php at their own screen.
 *
 * @param array  $args Query args.
 * @param string $url  Where to add them: the Add Plugins screen when empty.
 * @return string
 */
function wpcom_marketplace_url( array $args, $url = '' ) {
	// add_query_arg() does not encode values.
	return add_query_arg( array_map( 'rawurlencode', $args ), '' === $url ? self_admin_url( 'plugin-install.php' ) : $url );
}

/**
 * Loads the tab's styles.
 *
 * @return void
 */
function wpcom_marketplace_render_tab() {
	add_filter( 'admin_body_class', 'wpcom_marketplace_body_class' );

	wp_enqueue_style(
		'wpcom-marketplace-tab',
		plugins_url( 'css/marketplace-tab.css', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/css/marketplace-tab.css' )
	);

	wpcom_marketplace_tab_scripts();
}
add_action( 'install_plugins_pre_' . WPCOM_MARKETPLACE_TAB, 'wpcom_marketplace_render_tab' );

/**
 * Loads the Add Plugins script and its Tracks, once: the Discover tab's upgrade banner wants them too.
 *
 * @return void
 */
function wpcom_marketplace_tab_scripts() {
	if ( wp_script_is( 'jetpack-mu-wpcom-wpcom-marketplace-tab' ) ) {
		return;
	}

	\Automattic\Jetpack\Jetpack_Mu_Wpcom\Common\wpcom_enqueue_tracking_scripts(
		jetpack_mu_wpcom_enqueue_assets( 'wpcom-marketplace-tab', array( 'js' ) )
	);
}

/**
 * Flags the screen so the stylesheet can scope itself to this tab.
 *
 * @param string $classes Space-separated admin body classes.
 * @return string
 */
function wpcom_marketplace_body_class( $classes ) {
	return $classes . ' wpcom-marketplace-tab ';
}

/**
 * Says what these plugins are, above the cards.
 *
 * @deprecated 6.12.0 The tab no longer has an intro.
 *
 * @return void
 */
function wpcom_marketplace_intro() {
	_deprecated_function( __FUNCTION__, 'jetpack-mu-wpcom-6.12.0' );

	printf(
		'<p class="wpcom-marketplace-intro">%s</p>',
		esc_html__( 'Premium plugins from WordPress.com and our partners. Each one comes with a subscription, and is installed, updated, and supported for you.', 'jetpack-mu-wpcom' )
	);
}

/**
 * Draws the tab with core's plugin list table, as core draws its own tabs.
 *
 * The cards are core's, shaped by the same filters as search results (see
 * wpcom-marketplace-cards.php). Mirrors display_plugins_table().
 *
 * @return void
 */
function wpcom_marketplace_render_table() {
	global $wp_list_table;

	// Live search empties the form, so its own results keep the count this wrapper hides.
	echo '<form id="plugin-filter" method="post"><div class="wpcom-marketplace-list">';
	if ( is_object( $wp_list_table ) && method_exists( $wp_list_table, 'display' ) ) {
		$wp_list_table->display();
	}
	echo '</div></form>';
}
add_action( 'install_plugins_' . WPCOM_MARKETPLACE_TAB, 'wpcom_marketplace_render_table' );
