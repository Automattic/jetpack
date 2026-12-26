<?php
/**
 * Makes Marketplace plugins in core's plugin list table into Marketplace cards, with their details modals.
 *
 * The same cards on the Marketplace tab and at the top of matching search results. Follows
 * Jetpack's plugin search hint (`modules/plugin-search.php`), which splices a card into the
 * same results and swaps the same parts of it.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Marketplace_Catalog;
use Automattic\Jetpack\Status\Host;

/**
 * How many of our plugins a search can bring to the top.
 */
const WPCOM_MARKETPLACE_SEARCH_LIMIT = 2;

/**
 * Transient prefix for a dependency's name, as WordPress.org gives it.
 */
const WPCOM_MARKETPLACE_DEPENDENCY_PREFIX = 'wpcom_marketplace_dependency_';

/**
 * Hooks the cards in on the first page of the Add Plugins screen, and their assets on every page.
 *
 * Core's live search runs through admin-ajax.php but sets this same screen first, so one
 * check covers the page and the Ajax results.
 *
 * @param WP_Screen $screen The current screen.
 * @return void
 */
function wpcom_marketplace_cards_start( $screen ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which page of results this is.
	$page = isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1;

	if ( ! isset( $screen->base ) || 'plugin-install' !== $screen->base || ! wpcom_marketplace_tab_enabled() ) {
		return;
	}

	// On every page: the script also keeps checkout's Back working, and any page can lead there.
	add_action( 'admin_enqueue_scripts', 'wpcom_marketplace_card_assets' );

	if ( $page > 1 ) {
		return;
	}

	add_filter( 'plugins_api_result', 'wpcom_marketplace_splice_search_results', 10, 3 );
	add_filter( 'plugin_install_action_links', 'wpcom_marketplace_card_action_links', 10, 2 );
	add_filter( 'plugin_install_description', 'wpcom_marketplace_card_description_markup', 10, 2 );
	add_filter( 'plugins_api', 'wpcom_marketplace_cached_dependency', 11, 3 );
	add_filter( 'plugins_api_result', 'wpcom_marketplace_remember_dependency', 10, 3 );
}
add_action( 'current_screen', 'wpcom_marketplace_cards_start' );

/**
 * Text as search compares it.
 *
 * @param string $text A search term or plugin name.
 * @return string
 */
function wpcom_marketplace_search_key( $text ) {
	return mb_strtolower( trim( wp_strip_all_tags( (string) $text ) ) );
}

/**
 * Whether a plugin's slug or name is exactly what was searched for.
 *
 * @param array|object $plugin Plugin data, from the catalog or WordPress.org.
 * @param string       $needle Search term, from wpcom_marketplace_search_key().
 * @return bool
 */
function wpcom_marketplace_is_exact_match( $plugin, $needle ) {
	$plugin = (array) $plugin;

	return $needle === wpcom_marketplace_search_key( $plugin['slug'] ?? '' )
		|| $needle === wpcom_marketplace_search_key( $plugin['name'] ?? '' );
}

/**
 * Our plugins that match a search term, best matches first.
 *
 * An exact slug or name ranks first, then a name that starts with the term, one that contains
 * it, and a match in the category or description. Within each, the catalog's sales order holds.
 *
 * @param string $term  What was searched for.
 * @param int    $limit How many to return at most.
 * @return array[] Normalized product data.
 */
function wpcom_marketplace_search_matches( $term, $limit ) {
	$needle = wpcom_marketplace_search_key( $term );

	// Anything shorter matches half the catalog.
	if ( mb_strlen( $needle ) < 3 ) {
		return array();
	}

	$exact     = array();
	$prefix    = array();
	$in_name   = array();
	$elsewhere = array();

	foreach ( Marketplace_Catalog::get_products() as $card ) {
		$name  = wpcom_marketplace_search_key( $card['name'] ?? '' );
		$about = ( $card['wpcom_category'] ?? '' ) . ' ' . wp_strip_all_tags( (string) ( $card['short_description'] ?? '' ) );

		if ( wpcom_marketplace_is_exact_match( $card, $needle ) ) {
			$exact[] = $card;
		} elseif ( str_starts_with( $name, $needle ) ) {
			$prefix[] = $card;
		} elseif ( str_contains( $name, $needle ) ) {
			$in_name[] = $card;
		} elseif ( false !== mb_strpos( mb_strtolower( $about ), $needle ) ) {
			$elsewhere[] = $card;
		}
	}

	return array_slice( array_merge( $exact, $prefix, $in_name, $elsewhere ), 0, $limit );
}

/**
 * Adds matching Marketplace plugins to the top of a keyword search's first page.
 *
 * WordPress.org's top result stays first when its slug or name is the term, unless one of
 * ours is an exact match too.
 *
 * @param object|WP_Error $result Plugin API response.
 * @param string          $action Plugin API action.
 * @param object          $args   Plugin API arguments.
 * @return object|WP_Error
 */
function wpcom_marketplace_splice_search_results( $result, $action, $args ) {
	if ( 'query_plugins' !== $action || ! is_object( $result ) || is_wp_error( $result ) || ! isset( $result->plugins ) ) {
		return $result;
	}

	// Tag and author searches, and the browse tabs, name no term to match.
	// Core's live search sends the term URL-encoded and passes it on as is, so "a b" arrives as "a%20b".
	$term = is_object( $args ) && isset( $args->search ) ? urldecode( (string) $args->search ) : '';
	$page = is_object( $args ) && isset( $args->page ) ? (int) $args->page : 1;
	if ( '' === $term || $page > 1 ) {
		return $result;
	}

	$matches = wpcom_marketplace_search_matches( $term, WPCOM_MARKETPLACE_SEARCH_LIMIT );
	if ( empty( $matches ) ) {
		return $result;
	}

	$others = wpcom_marketplace_without_slugs( $result->plugins, array_column( $matches, 'slug' ) );

	$needle = wpcom_marketplace_search_key( $term );
	$first  = array();
	$after  = array();
	foreach ( array_map( 'wpcom_marketplace_for_core', $matches ) as $card ) {
		if ( wpcom_marketplace_is_exact_match( $card, $needle ) ) {
			$first[] = $card;
		} else {
			$after[] = $card;
		}
	}

	if ( $others && wpcom_marketplace_is_exact_match( $others[0], $needle ) ) {
		$first[] = array_shift( $others );
	}

	$result->plugins = array_merge( $first, $after, $others );

	return $result;
}

/**
 * Plugin API results without the plugins that have the given slugs.
 *
 * @param array    $plugins Plugins as the Plugin API lists them, each an array or an object.
 * @param string[] $slugs   Slugs to leave out.
 * @return array The rest, in order and reindexed.
 */
function wpcom_marketplace_without_slugs( $plugins, array $slugs ) {
	return array_values(
		array_filter(
			(array) $plugins,
			function ( $plugin ) use ( $slugs ) {
				$slug = is_array( $plugin ) ? ( $plugin['slug'] ?? '' ) : ( $plugin->slug ?? '' );
				return ! in_array( $slug, $slugs, true );
			}
		)
	);
}

/**
 * Swaps core's Install Now on our cards for the action the Marketplace tab shows.
 *
 * Core's would install the slug from WordPress.org, which has none of these.
 *
 * @param string[] $links  Card action links, the install button first.
 * @param array    $plugin Plugin data.
 * @return string[]
 */
function wpcom_marketplace_card_action_links( $links, $plugin ) {
	if ( empty( $plugin['wpcom_marketplace'] ) || ! is_array( $links ) ) {
		return $links;
	}

	$links[0] = wpcom_marketplace_card_button( $plugin, wpcom_marketplace_back_url() );

	return array_values( array_filter( $links ) );
}

/**
 * Where checkout's Back link should return to: the search being shown, or the tab.
 *
 * Core reads the term from the request for both the page and its Ajax live search.
 *
 * @return string Search results URL, or the tab the card is on when there is no term.
 */
function wpcom_marketplace_back_url() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Core's handler verifies the Ajax search; this only echoes the term back.
	$term = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
	if ( '' === $term ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which tab this is.
		$tab = isset( $_REQUEST['tab'] ) ? sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) : '';

		// Discover is the screen's default view, so no tab means it too.
		if ( function_exists( 'wpcom_discover_tab_enabled' ) && wpcom_discover_tab_enabled() && in_array( $tab, array( '', WPCOM_DISCOVER_TAB ), true ) ) {
			return wpcom_marketplace_url( array( 'tab' => WPCOM_DISCOVER_TAB ) );
		}

		if ( 'featured' === $tab ) {
			return wpcom_marketplace_url( array( 'tab' => 'featured' ) );
		}

		return wpcom_marketplace_tab_url();
	}

	return wpcom_marketplace_url(
		array(
			's'    => $term,
			'tab'  => 'search',
			'type' => 'term',
		)
	);
}

/**
 * The label that tells our cards from the free plugins around them, which the Premium tab doesn't have.
 *
 * @return string Label markup, built from escaped parts, or an empty string on the Premium tab.
 */
function wpcom_marketplace_card_label() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which tab this is.
	if ( isset( $_REQUEST['tab'] ) && WPCOM_MARKETPLACE_TAB === sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) ) {
		return '';
	}

	return sprintf(
		'<span class="wpcom-marketplace-label"><img src="%s" alt="WordPress.com" width="14" height="14">%s</span>',
		esc_url( plugins_url( 'images/wpcom-symbol.svg', __FILE__ ) ),
		esc_html__( 'Marketplace', 'jetpack-mu-wpcom' ) // Not "Premium", which beside the logo reads as the plan.
	);
}

/**
 * Labels our cards, and carries the bottom strip and data attributes they should have.
 *
 * Core has no filter for the strip and fills it with WordPress.org ratings and install
 * counts, which these plugins do not have. Ours rides in a template, which is valid inside
 * core's <p>, and js/marketplace-cards.js moves it into place.
 *
 * @param string $description Card description.
 * @param array  $plugin      Plugin data.
 * @return string
 */
function wpcom_marketplace_card_description_markup( $description, $plugin ) {
	if ( empty( $plugin['wpcom_marketplace'] ) ) {
		return $description;
	}

	$installed = wpcom_marketplace_is_installed( $plugin );
	$referral  = Marketplace_Catalog::is_referral( $plugin );
	$included  = ! $installed && wpcom_marketplace_is_included( $plugin );

	// One line replaces core's "required" notice. Our checkout installs what a product needs, a vendor's doesn't.
	$needs = '';
	if ( ! $installed && ! empty( $plugin['requires_plugins'] ) ) {
		$needs = sprintf(
			' data-needs="%s"',
			$referral
				/* translators: %s: Plugin names, for example WooCommerce. */
				? esc_attr__( 'Requires %s', 'jetpack-mu-wpcom' )
				/* translators: %s: Plugin names, for example WooCommerce. */
				: esc_attr__( 'Comes with %s', 'jetpack-mu-wpcom' )
		);
	}

	// The data attributes are what the tab's Tracks and kept details modals read off a card.
	return sprintf(
		'%s%s<template class="wpcom-marketplace-strip" data-plugin="%s" data-saas="%s" data-installed="%s" data-included="%s" data-needs-plan="%s"%s>%s</template>',
		wpcom_marketplace_card_label(), // Built from escaped parts.
		esc_html( wpcom_marketplace_card_description( $plugin ) ),
		esc_attr( (string) ( $plugin['wpcom_product_slug'] ?? $plugin['slug'] ?? '' ) ),
		$referral ? 'true' : 'false',
		$installed ? 'true' : 'false',
		$included ? 'true' : 'false',
		! $installed && ! $referral && ! $included && wpcom_marketplace_needs_plan() ? 'true' : 'false',
		$needs,
		wpcom_marketplace_card_strip( $plugin ) // Built from escaped parts.
	);
}

/**
 * The dependency a plugin API call is naming for core's dependency notice, if any.
 *
 * Core's notice asks with the slug alone, once per dependency per card. The details modal
 * asks the same way, so it is told apart by its hook and keeps WordPress.org's full answer.
 * WP_Plugin_Dependencies asks with `fields` set, and keeps its own cache.
 *
 * @param string $action Plugin API action.
 * @param object $args   Plugin API arguments.
 * @return string The dependency's slug, or an empty string when the call is anything else.
 */
function wpcom_marketplace_dependency_lookup( $action, $args ) {
	if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) || isset( $args->fields ) ) {
		return '';
	}

	if ( doing_action( 'install_plugins_pre_plugin-information' ) ) {
		return '';
	}

	$slug = (string) $args->slug;

	return in_array( $slug, Marketplace_Catalog::get_dependency_slugs(), true ) ? $slug : '';
}

/**
 * Answers core's dependency notice from what WordPress.org said last time.
 *
 * Without this, a site without WooCommerce asks WordPress.org about it once for every
 * WooCommerce extension card, while the tab renders.
 *
 * @param false|object|WP_Error $result Result so far.
 * @param string                $action Plugin API action.
 * @param object                $args   Plugin API arguments.
 * @return false|object|WP_Error
 */
function wpcom_marketplace_cached_dependency( $result, $action, $args ) {
	if ( false !== $result ) {
		return $result;
	}

	$slug = wpcom_marketplace_dependency_lookup( $action, $args );
	if ( '' === $slug ) {
		return $result;
	}

	$cached = get_transient( WPCOM_MARKETPLACE_DEPENDENCY_PREFIX . $slug );
	if ( is_array( $cached ) ) {
		return (object) $cached;
	}

	// A lookup that just failed is not retried for every card. Core then shows the bare slug.
	if ( 'unavailable' === $cached ) {
		return new WP_Error( 'wpcom_marketplace_dependency_unavailable', $slug );
	}

	return $result;
}

/**
 * Keeps WordPress.org's name for a dependency, for wpcom_marketplace_cached_dependency().
 *
 * @param object|WP_Error $result Plugin API response.
 * @param string          $action Plugin API action.
 * @param object          $args   Plugin API arguments.
 * @return object|WP_Error
 */
function wpcom_marketplace_remember_dependency( $result, $action, $args ) {
	$slug = wpcom_marketplace_dependency_lookup( $action, $args );
	if ( '' === $slug || false !== get_transient( WPCOM_MARKETPLACE_DEPENDENCY_PREFIX . $slug ) ) {
		return $result;
	}

	if ( is_object( $result ) && ! is_wp_error( $result ) && ! empty( $result->name ) ) {
		$entry = array(
			'name'    => (string) $result->name,
			'slug'    => $slug,
			'version' => (string) ( $result->version ?? '' ),
		);

		set_transient( WPCOM_MARKETPLACE_DEPENDENCY_PREFIX . $slug, $entry, DAY_IN_SECONDS );
	} elseif ( is_wp_error( $result ) ) {
		set_transient( WPCOM_MARKETPLACE_DEPENDENCY_PREFIX . $slug, 'unavailable', Marketplace_Catalog::MISS_CACHE_TTL );
	}

	return $result;
}

/**
 * A card's bottom strip, in core's own columns so it lines up with the cards around it.
 *
 * The price takes the left column, where core shows ratings and installs, as the tab's flex
 * rows so its mixed sizes keep core's row heights. The right keeps core's last updated date
 * and compatibility, which WordPress.com manages for these plugins.
 *
 * @param array $plugin Plugin data.
 * @return string Strip markup, built from escaped parts.
 */
function wpcom_marketplace_card_strip( array $plugin ) {
	// Calypso drops the price once a plugin is installed.
	$rows = ! wpcom_marketplace_is_installed( $plugin )
		? wpcom_marketplace_price_rows( $plugin )
		: array(
			'headline' => '',
			'note'     => '',
		);

	$updated = strtotime( (string) ( $plugin['last_updated'] ?? '' ) );
	$updated = $updated
		? sprintf(
			'<strong>%s</strong> %s',
			esc_html__( 'Last Updated:', 'jetpack-mu-wpcom' ),
			/* translators: %s: Time since the plugin was updated, for example 2 days. */
			esc_html( sprintf( __( '%s ago', 'jetpack-mu-wpcom' ), human_time_diff( $updated ) ) )
		)
		: esc_html__( 'Managed by WordPress.com', 'jetpack-mu-wpcom' );

	return sprintf(
		'<div class="column-rating wpcom-marketplace-card__headline">%s</div><div class="column-updated">%s</div><div class="column-downloaded wpcom-marketplace-card__alternative">%s</div><div class="column-compatibility"><span class="compatibility-compatible">%s</span></div>',
		$rows['headline'],
		$updated,
		$rows['note'],
		wp_kses( __( '<strong>Compatible</strong> with your version of WordPress', 'jetpack-mu-wpcom' ), array( 'strong' => array() ) )
	);
}

/**
 * Gives a Marketplace product's details modal the price and button its card has.
 *
 * Core, and Simple's copy of the modal, fill its footer only for a plugin with a download link,
 * which these never have. Runs ahead of them, since both draw the modal and exit.
 *
 * @return void
 */
function wpcom_marketplace_details_start() {
	add_action( 'admin_footer', 'wpcom_marketplace_details_print_footer' );
}
add_action( 'install_plugins_pre_plugin-information', 'wpcom_marketplace_details_start', 9 );

/**
 * The Marketplace product the details modal is for, unless it is installed.
 *
 * @return array|null Normalized product data, or null when the modal is for anything else.
 */
function wpcom_marketplace_details_product() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which plugin the modal is for, as core does.
	$slug = isset( $_REQUEST['plugin'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) : '';

	if ( '' === $slug || ! wpcom_marketplace_tab_enabled() ) {
		return null;
	}

	$card = Marketplace_Catalog::get_product( $slug );

	// An installed product has nothing to buy, so its footer stays empty, as core leaves it.
	return null === $card || wpcom_marketplace_is_installed( $card ) ? null : $card;
}

/**
 * Prints the modal's footer in a template, which js/marketplace-cards.js moves into place.
 *
 * @return void
 */
function wpcom_marketplace_details_print_footer() {
	$card = wpcom_marketplace_details_product();

	if ( null !== $card ) {
		echo wpcom_marketplace_details_footer( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}
}

/**
 * A product's details modal footer: its card's price, and its card's button, for the page under the modal.
 *
 * The data attributes are the card's, for the tab's Tracks.
 *
 * @param array $card Normalized product data.
 * @return string Template markup, built from escaped parts, or an empty string when there is no link to show.
 */
function wpcom_marketplace_details_footer( array $card ) {
	$button = wpcom_marketplace_card_button( $card, wpcom_marketplace_details_back_url() );
	if ( '' === $button ) {
		return '';
	}

	// Only a link works here: any other button needs the card's own script.
	$tags = new WP_HTML_Tag_Processor( $button );
	if ( ! $tags->next_tag( 'a' ) ) {
		return '';
	}

	// Checkout and Calypso refuse to load inside the modal's frame. A referral keeps its new tab.
	if ( null === $tags->get_attribute( 'target' ) ) {
		$tags->set_attribute( 'target', '_parent' );
	}
	$tags->remove_class( 'button-compact' );
	$tags->add_class( 'button-primary' );

	$referral = Marketplace_Catalog::is_referral( $card );
	$rows     = wpcom_marketplace_price_rows( $card );

	return sprintf(
		'<template id="wpcom-marketplace-details-footer"><div class="wpcom-marketplace-details" data-plugin="%s" data-saas="%s" data-needs-plan="%s"><div class="wpcom-marketplace-details__price">%s %s</div>%s</div></template>',
		esc_attr( (string) ( $card['wpcom_product_slug'] ?? $card['slug'] ?? '' ) ),
		$referral ? 'true' : 'false',
		! $referral && wpcom_marketplace_needs_plan() ? 'true' : 'false',
		$rows['headline'],
		$rows['note'],
		$tags->get_updated_html()
	);
}

/**
 * Where checkout's Back link should return to from a details modal: the page the modal is on.
 *
 * @return string That page's URL, or the tab when the request does not say.
 */
function wpcom_marketplace_details_back_url() {
	$referer = wp_validate_redirect( (string) wp_get_raw_referer(), '' );

	return '' === $referer ? wpcom_marketplace_back_url() : $referer;
}

/**
 * Loads the card styles, the script that places each card's strip, and the one behind an
 * included product's Install button and the wait after a purchase, on every Add Plugins tab.
 *
 * Search can start from any of them. The details modal is this screen too, and its footer uses the styles and the card script.
 *
 * @return void
 */
function wpcom_marketplace_card_assets() {
	wp_enqueue_style(
		'wpcom-marketplace-tab',
		plugins_url( 'css/marketplace-tab.css', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/css/marketplace-tab.css' )
	);

	wp_enqueue_script(
		'wpcom-marketplace-cards',
		plugins_url( 'js/marketplace-cards.js', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/js/marketplace-cards.js' ),
		true
	);

	/**
	 * Filters the admin URL this site has once it has moved to Atomic.
	 *
	 * WordPress.com supplies it for a Simple site, because the move changes the address of a site
	 * without a custom domain, and the old address does not lead to the new Add Plugins screen.
	 *
	 * @since 6.12.0
	 *
	 * @param string $admin_url Admin URL, with a trailing slash.
	 */
	$atomic_admin_url = (string) apply_filters( 'wpcom_marketplace_atomic_admin_url', site_url( 'wp-admin/', 'admin' ) );

	/**
	 * Filters the settings of the "One more step" modal, which WordPress.com shows before it moves a Simple site to Atomic.
	 *
	 * With them, an included product's Install button starts the move through that modal. Without
	 * them, it starts the move at once.
	 *
	 * @since 6.12.0
	 *
	 * @param array|null $move Settings for window.wpcomTransferModal, with `blogId` and `showModal`. Null for no modal.
	 */
	$move = apply_filters( 'wpcom_marketplace_transfer_modal', null );

	// An included product's Install button can show up in any search, not only on the tab.
	$handle = jetpack_mu_wpcom_enqueue_assets( 'wpcom-marketplace-included-install', array( 'js' ) );
	wp_localize_script(
		$handle,
		'wpcomMarketplaceIncluded',
		array(
			// Not admin_url(): Simple rewrites this page's admin URLs to its own screen, and after the transfer the site has core's.
			'atomicTabUrl' => add_query_arg( 'tab', WPCOM_MARKETPLACE_TAB, esc_url_raw( trailingslashit( $atomic_admin_url ) . 'plugin-install.php' ) ),
			'move'         => is_array( $move ) ? $move : null,
			'purchased'    => wpcom_marketplace_purchased(),
			'strings'      => array(
				'installing'     => __( 'Installing…', 'jetpack-mu-wpcom' ),
				'transferring'   => __( 'Setting up your site for this plugin. This can take a few minutes.', 'jetpack-mu-wpcom' ),
				'error'          => __( 'The plugin could not be installed. Please try again.', 'jetpack-mu-wpcom' ),
				'reload'         => __( 'The plugin is still being installed. Reload the page in a minute to see it.', 'jetpack-mu-wpcom' ),
				'transferFailed' => __( 'Your site could not be set up for this plugin. Please try again.', 'jetpack-mu-wpcom' ),
				'transferSlow'   => __( 'This is taking longer than expected. Check your Plugins page in a few minutes.', 'jetpack-mu-wpcom' ),
				'progressTitle'  => __( 'Installing plugin', 'jetpack-mu-wpcom' ),
				'purchaseFailed' => __( 'Your purchase is complete, but your site could not be set up for this plugin. Please contact support.', 'jetpack-mu-wpcom' ),
			),
		)
	);
}

/**
 * The product checkout returned here for, for the script that waits for WordPress.com to install it.
 *
 * The wait only reads, so a link made elsewhere shows a wait and nothing more. On Simple it follows
 * the move to Atomic first, which the purchase started.
 *
 * @return array|null Settings for the wait, or null when the page names none of our products.
 */
function wpcom_marketplace_purchased() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which product to wait for.
	$slug = isset( $_GET[ Marketplace_Catalog::PURCHASED_PARAM ] ) && is_string( $_GET[ Marketplace_Catalog::PURCHASED_PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ Marketplace_Catalog::PURCHASED_PARAM ] ) ) : '';
	$card = '' === $slug ? null : Marketplace_Catalog::get_product( $slug );

	if ( null === $card ) {
		return null;
	}

	$simple = ( new Host() )->is_wpcom_simple();

	return array(
		'slug'       => $slug,
		'moving'     => $simple,
		'blogId'     => $simple ? get_current_blog_id() : 0,
		// Where Calypso's thank-you page sent people, and where core says the plugin was activated.
		'activeUrl'  => admin_url( 'plugins.php?activate=true&plugin_status=active' ),
		/* translators: %s: Plugin name. */
		'installing' => sprintf( __( 'Installing %s. This can take a few minutes.', 'jetpack-mu-wpcom' ), (string) ( $card['name'] ?? $slug ) ),
	);
}
