<?php
/**
 * A Discover tab on the core Add Plugins screen, laid out like Calypso's plugin discovery page.
 *
 * Short sections of plugin cards: premium plugins, collections, WordPress.com's favorites and popular
 * plugins. The cards are core's, drawn by the same list table as every other tab, so they install,
 * upgrade and open their details as they do there. With the tab comes an upgrade banner on every tab,
 * and WordPress.com's favorites at the top of the Featured tab.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Marketplace_Catalog;

/**
 * The tab's slug, which is also its `?tab=` value.
 */
const WPCOM_DISCOVER_TAB = 'wpcom-discover';

/**
 * How many cards a section shows, as Calypso's discovery page does.
 */
const WPCOM_DISCOVER_SECTION_SIZE = 6;

/**
 * Prefix of the transients that keep WordPress.org's and WordPress.com's answers.
 */
const WPCOM_DISCOVER_CACHE_PREFIX = 'wpcom_discover_v2_';

/**
 * The plan the upgrade banner offers: the cheapest that installs plugins.
 */
const WPCOM_DISCOVER_PLAN = 'personal-bundle';

/**
 * Whether to show the tab on this site.
 *
 * Its Premium section and link need the Marketplace tab, so it follows that tab's flag.
 *
 * @return bool
 */
function wpcom_discover_tab_enabled() {
	return wpcom_marketplace_tab_enabled();
}

/**
 * Adds the tab to the Add Plugins screen, first among the browse tabs, which makes it the default view.
 *
 * Runs after wpcom_marketplace_add_tab(), so it lands ahead of the Premium tab.
 *
 * @param string[] $tabs Tabs shown on the Add Plugins screen.
 * @return string[]
 */
function wpcom_discover_add_tab( $tabs ) {
	if ( ! wpcom_discover_tab_enabled() || ! is_array( $tabs ) ) {
		return $tabs;
	}

	$label = _x( 'Discover', 'Plugin Installer', 'jetpack-mu-wpcom' );
	$keys  = array_keys( $tabs );

	$position = array_search( WPCOM_MARKETPLACE_TAB, $keys, true );
	if ( false === $position ) {
		$position = array_search( 'featured', $keys, true );
	}
	if ( false === $position ) {
		return array_merge( array( WPCOM_DISCOVER_TAB => $label ), $tabs );
	}

	return array_merge(
		array_slice( $tabs, 0, $position, true ),
		array( WPCOM_DISCOVER_TAB => $label ),
		array_slice( $tabs, $position, null, true )
	);
}
add_filter( 'install_plugins_tabs', 'wpcom_discover_add_tab', 11 );

/**
 * Keeps core's list table from querying anything for this tab: each section asks for its own plugins.
 *
 * @return false
 */
function wpcom_discover_table_args() {
	return false;
}
add_filter( 'install_plugins_table_api_args_' . WPCOM_DISCOVER_TAB, 'wpcom_discover_table_args' );

/**
 * The tab's sections, in the order Calypso's discovery page shows them, with its titles.
 *
 * Collections have no Browse all link: Calypso's collection pages search several tags at once,
 * and the Plugin Directory searches one.
 *
 * @return array<string, array{title: string, description: string, browse_label?: string, browse_url?: string}>
 */
function wpcom_discover_sections() {
	return array(
		'premium'      => array(
			'title'        => __( 'Hand-picked premium plugins', 'jetpack-mu-wpcom' ),
			'description'  => __( 'A selection of paid plugins from the WordPress.com Marketplace.', 'jetpack-mu-wpcom' ),
			'browse_label' => __( 'Browse all premium plugins', 'jetpack-mu-wpcom' ),
			'browse_url'   => wpcom_marketplace_url( array( 'tab' => WPCOM_MARKETPLACE_TAB ) ),
		),
		'monetization' => array(
			'title'       => __( 'Supercharging and monetizing your blog', 'jetpack-mu-wpcom' ),
			'description' => __( 'Building a money-making blog doesn’t have to be as hard as you might think.', 'jetpack-mu-wpcom' ),
		),
		'featured'     => array(
			'title'        => __( 'Our developers’ favorites', 'jetpack-mu-wpcom' ),
			'description'  => __( 'Start fast with these WordPress.com team picks.', 'jetpack-mu-wpcom' ),
			'browse_label' => __( 'Browse all featured plugins', 'jetpack-mu-wpcom' ),
			'browse_url'   => wpcom_marketplace_url( array( 'tab' => 'featured' ) ),
		),
		'business'     => array(
			'title'       => __( 'Setting up your local business', 'jetpack-mu-wpcom' ),
			'description' => __( 'These plugins are here to keep your business on track.', 'jetpack-mu-wpcom' ),
		),
		'popular'      => array(
			'title'        => __( 'Popular plugins', 'jetpack-mu-wpcom' ),
			'description'  => __( 'Add and install the most popular free plugins.', 'jetpack-mu-wpcom' ),
			'browse_label' => __( 'Browse all popular plugins', 'jetpack-mu-wpcom' ),
			'browse_url'   => wpcom_marketplace_url( array( 'tab' => 'popular' ) ),
		),
		'ecommerce'    => array(
			'title'       => __( 'Powering your online store', 'jetpack-mu-wpcom' ),
			'description' => __( 'Tools that will set you up to optimize your online business.', 'jetpack-mu-wpcom' ),
		),
	);
}

/**
 * The first of Calypso's picks for each collection, which its discovery page shows.
 *
 * @return array<string, string[]> Plugin and product slugs, keyed by section.
 */
function wpcom_discover_collections() {
	return array(
		'monetization' => array( 'wordpress-seo-premium', 'give', 'sensei-pro', 'optinmonster', 'easy-digital-downloads', 'elementor' ),
		'business'     => array( 'wordpress-seo-premium', 'woocommerce-bookings', 'mailpoet', 'zero-bs-crm', 'strong-testimonials', 'all-in-one-wp-migration' ),
		'ecommerce'    => array( 'woocommerce-subscriptions', 'woocommerce-xero', 'automatewoo', 'woocommerce-shipment-tracking', 'woocommerce-shipping-usps', 'woocommerce-paypal-payments' ),
	);
}

/**
 * Asks the Plugin Directory's API, as core's plugins_api() does. Simple sites have no plugins_api().
 *
 * @param string $action `query_plugins` or `plugin_information`.
 * @param array  $args   Request arguments.
 * @return array|WP_Error The decoded answer.
 */
function wpcom_discover_plugins_api( $action, array $args ) {
	$response = wp_remote_get(
		add_query_arg(
			array(
				'action'  => $action,
				'request' => $args,
			),
			'https://api.wordpress.org/plugins/info/1.2/'
		),
		array( 'timeout' => 15 )
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return new WP_Error( 'wpcom_discover_plugins_api_failed', 'The Plugin Directory could not be reached.' );
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );

	return is_array( $body ) ? $body : new WP_Error( 'wpcom_discover_plugins_api_failed', 'The Plugin Directory sent no answer.' );
}

/**
 * The fields of a Plugin Directory entry that a card shows, and nothing heavier.
 *
 * @return array<string, bool>
 */
function wpcom_discover_api_fields() {
	return array(
		'short_description' => true,
		'icons'             => true,
		'active_installs'   => true,
		'sections'          => false,
		'versions'          => false,
		'screenshots'       => false,
		'reviews'           => false,
		'banners'           => false,
		'contributors'      => false,
		'tags'              => false,
		'ratings'           => false,
		'donate_link'       => false,
	);
}

/**
 * A Plugin Directory entry cut down to what a card reads, so the cache stays small.
 *
 * @param mixed $plugin Entry as the Plugin Directory returns it.
 * @return array|null The card's data, or null when the entry is an error or has no slug.
 */
function wpcom_discover_card_data( $plugin ) {
	$plugin = (array) $plugin;

	if ( empty( $plugin['slug'] ) || isset( $plugin['error'] ) ) {
		return null;
	}

	// Core disables Install Now on a card without a download_link.
	$keys = array( 'name', 'slug', 'version', 'author', 'author_profile', 'rating', 'num_ratings', 'active_installs', 'last_updated', 'short_description', 'icons', 'requires', 'tested', 'requires_php', 'requires_plugins', 'homepage', 'download_link' );

	return array_intersect_key( $plugin, array_flip( $keys ) );
}

/**
 * Remembers an answer for every site, or a failure for a few minutes for this site alone.
 *
 * The answers depend only on the locale, so a network keeps one copy. A failure stays per site,
 * so one bad moment doesn't empty the tab everywhere.
 *
 * @param string $key   Transient name, without the prefix.
 * @param array  $value What to keep. Empty means the request failed.
 * @return array The value.
 */
function wpcom_discover_remember( $key, array $value ) {
	if ( array() === $value ) {
		set_transient( WPCOM_DISCOVER_CACHE_PREFIX . $key, $value, Marketplace_Catalog::MISS_CACHE_TTL );
	} else {
		set_site_transient( WPCOM_DISCOVER_CACHE_PREFIX . $key, $value, Marketplace_Catalog::CACHE_TTL );
	}

	return $value;
}

/**
 * What wpcom_discover_remember() kept, if anything.
 *
 * @param string $key Transient name, without the prefix.
 * @return array|null The value, or null when nothing is kept.
 */
function wpcom_discover_recall( $key ) {
	$value = get_site_transient( WPCOM_DISCOVER_CACHE_PREFIX . $key );
	if ( ! is_array( $value ) ) {
		$value = get_transient( WPCOM_DISCOVER_CACHE_PREFIX . $key );
	}

	return is_array( $value ) ? $value : null;
}

/**
 * Plugin Directory entries for a set of slugs, in one request.
 *
 * @param string[] $slugs Plugin slugs.
 * @return array<string, array> Card data keyed by slug. Slugs the directory doesn't know are left out.
 */
function wpcom_discover_wporg_plugins( array $slugs ) {
	$slugs = array_values( array_unique( $slugs ) );
	if ( array() === $slugs ) {
		return array();
	}

	$locale = get_user_locale();
	$key    = 'wporg_' . md5( $locale . '|' . implode( ',', $slugs ) );
	$cached = wpcom_discover_recall( $key );
	if ( null !== $cached ) {
		return $cached;
	}

	$response = wpcom_discover_plugins_api(
		'plugin_information',
		array(
			'slugs'  => $slugs,
			'locale' => $locale,
			'fields' => wpcom_discover_api_fields(),
		)
	);

	$plugins = array();
	if ( is_array( $response ) ) {
		foreach ( $response as $plugin ) {
			$card = wpcom_discover_card_data( $plugin );
			if ( null !== $card ) {
				$plugins[ $card['slug'] ] = $card;
			}
		}
	}

	return wpcom_discover_remember( $key, $plugins );
}

/**
 * The Plugin Directory's most popular plugins, in its order.
 *
 * @return array[] Card data.
 */
function wpcom_discover_popular_plugins() {
	$locale = get_user_locale();
	$key    = 'popular_' . $locale;
	$cached = wpcom_discover_recall( $key );
	if ( null !== $cached ) {
		return $cached;
	}

	$response = wpcom_discover_plugins_api(
		'query_plugins',
		array(
			'browse'   => 'popular',
			'per_page' => 3 * WPCOM_DISCOVER_SECTION_SIZE,
			'locale'   => $locale,
			'fields'   => wpcom_discover_api_fields(),
		)
	);

	$plugins = array();
	if ( ! is_wp_error( $response ) && is_array( $response['plugins'] ?? null ) ) {
		foreach ( $response['plugins'] as $plugin ) {
			$card = wpcom_discover_card_data( $plugin );
			if ( null !== $card ) {
				$plugins[] = $card;
			}
		}
	}

	return wpcom_discover_remember( $key, $plugins );
}

/**
 * The slugs of WordPress.com's featured plugins, the list Calypso's discovery page shows.
 *
 * @return string[]
 */
function wpcom_discover_featured_slugs() {
	$cached = wpcom_discover_recall( 'featured' );
	if ( null !== $cached ) {
		return $cached;
	}

	$slugs = array();
	if ( method_exists( Client::class, 'wpcom_json_api_request_as_blog' ) ) {
		$response = Client::wpcom_json_api_request_as_blog( '/plugins/featured', '2', array(), null, 'wpcom' );

		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$body  = json_decode( wp_remote_retrieve_body( $response ), true );
			$slugs = is_array( $body ) ? array_values( array_filter( array_map( 'strval', array_column( $body, 'slug' ) ) ) ) : array();
		}
	}

	return wpcom_discover_remember( 'featured', $slugs );
}

/**
 * A Marketplace product by its plugin or product slug, which Calypso's lists use.
 *
 * @param string $slug Slug.
 * @return array|null Normalized product data, or null when it isn't one of ours.
 */
function wpcom_discover_marketplace_product( $slug ) {
	$products = Marketplace_Catalog::get_products();

	if ( isset( $products[ $slug ] ) ) {
		return $products[ $slug ];
	}

	foreach ( $products as $product ) {
		if ( ( $product['wpcom_product_slug'] ?? '' ) === $slug ) {
			return $product;
		}
	}

	return null;
}

/**
 * Cards for lists of slugs, in their order. Slugs neither the catalog nor the Plugin Directory knows are left out.
 *
 * Marketplace products are drawn from the catalog, so they get its prices and Purchase buttons,
 * and everything else from the Plugin Directory, in a single request.
 *
 * @param array<string, string[]> $lists Plugin and product slugs, keyed by list.
 * @return array<string, array[]> Card data, keyed as the lists are.
 */
function wpcom_discover_cards( array $lists ) {
	$wporg = array();
	foreach ( $lists as $slugs ) {
		foreach ( $slugs as $slug ) {
			if ( null === wpcom_discover_marketplace_product( $slug ) ) {
				$wporg[] = $slug;
			}
		}
	}
	$wporg = wpcom_discover_wporg_plugins( $wporg );

	$cards = array();
	foreach ( $lists as $key => $slugs ) {
		$cards[ $key ] = array();

		foreach ( $slugs as $slug ) {
			$product = wpcom_discover_marketplace_product( $slug );

			if ( null !== $product ) {
				$cards[ $key ][] = wpcom_marketplace_for_core( $product );
			} elseif ( isset( $wporg[ $slug ] ) ) {
				$cards[ $key ][] = $wporg[ $slug ];
			}
		}
	}

	return $cards;
}

/**
 * The cards each section shows, in order. A section with nothing to show is left out.
 *
 * @return array<string, array[]> Card data, keyed by section.
 */
function wpcom_discover_section_cards() {
	$sections    = wpcom_discover_sections();
	$collections = wpcom_discover_collections();
	$featured    = array_slice( wpcom_discover_featured_slugs(), 0, WPCOM_DISCOVER_SECTION_SIZE );

	$cards = wpcom_discover_cards(
		array(
			'premium'      => array_slice( array_keys( Marketplace_Catalog::get_products() ), 0, WPCOM_DISCOVER_SECTION_SIZE ),
			'monetization' => $collections['monetization'],
			'featured'     => $featured,
			'business'     => $collections['business'],
			'ecommerce'    => $collections['ecommerce'],
		)
	);

	// Calypso keeps the popular plugins already shown among the favorites out of this section.
	$cards['popular'] = array_slice(
		array_values(
			array_filter(
				wpcom_discover_popular_plugins(),
				function ( $plugin ) use ( $featured ) {
					return ! in_array( $plugin['slug'], $featured, true );
				}
			)
		),
		0,
		WPCOM_DISCOVER_SECTION_SIZE
	);

	$ordered = array();
	foreach ( array_keys( $sections ) as $section ) {
		if ( ! empty( $cards[ $section ] ) ) {
			$ordered[ $section ] = $cards[ $section ];
		}
	}

	return $ordered;
}

/**
 * Hooks WordPress.com's favorites into the Featured tab, on the Add Plugins screen only.
 *
 * @param WP_Screen $screen The current screen.
 * @return void
 */
function wpcom_discover_featured_start( $screen ) {
	if ( ! isset( $screen->base ) || 'plugin-install' !== $screen->base || ! wpcom_discover_tab_enabled() ) {
		return;
	}

	add_filter( 'plugins_api_result', 'wpcom_discover_splice_featured', 10, 3 );
}
add_action( 'current_screen', 'wpcom_discover_featured_start' );

/**
 * Lists WordPress.com's favorites first on the Featured tab, then WordPress.org's picks that aren't among them.
 *
 * First page only, as Marketplace cards only get their buttons there (see wpcom_marketplace_cards_start()).
 *
 * @param object|WP_Error $result Plugin API response.
 * @param string          $action Plugin API action.
 * @param object          $args   Plugin API arguments.
 * @return object|WP_Error
 */
function wpcom_discover_splice_featured( $result, $action, $args ) {
	if ( 'query_plugins' !== $action || ! is_object( $result ) || is_wp_error( $result ) || ! isset( $result->plugins ) ) {
		return $result;
	}

	if ( ! is_object( $args ) || 'featured' !== ( $args->browse ?? '' ) || (int) ( $args->page ?? 1 ) > 1 ) {
		return $result;
	}

	$ours = wpcom_discover_cards( array( 'featured' => wpcom_discover_featured_slugs() ) )['featured'];
	if ( array() === $ours ) {
		return $result;
	}

	$result->plugins = array_merge( $ours, wpcom_marketplace_without_slugs( $result->plugins, array_column( $ours, 'slug' ) ) );

	return $result;
}

/**
 * Loads the tab's styles and Tracks.
 *
 * @return void
 */
function wpcom_discover_render_tab() {
	add_filter( 'admin_body_class', 'wpcom_discover_body_class' );

	wp_enqueue_style(
		'wpcom-discover-tab',
		plugins_url( 'css/discover-tab.css', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/css/discover-tab.css' )
	);

	wpcom_marketplace_tab_scripts();
}
add_action( 'install_plugins_pre_' . WPCOM_DISCOVER_TAB, 'wpcom_discover_render_tab' );

/**
 * Flags the screen so the stylesheet can scope itself to this tab.
 *
 * @param string $classes Space-separated admin body classes.
 * @return string
 */
function wpcom_discover_body_class( $classes ) {
	return $classes . ' wpcom-discover-tab ';
}

/**
 * Whether the site's plan can't install plugins, as on a free Simple site.
 *
 * @return bool
 */
function wpcom_discover_needs_plan() {
	return function_exists( 'wpcom_site_has_feature' ) && ! wpcom_site_has_feature( 'install-plugins' );
}

/**
 * Whether the banner sells WPCOM_DISCOVER_PLAN straight from checkout, instead of on Calypso's plans page.
 *
 * @return bool
 */
function wpcom_discover_upgrades_to_checkout() {
	/**
	 * Filters whether the Add Plugins upgrade banner goes straight to checkout with the Personal plan.
	 *
	 * WordPress.com's Add Plugins screen on Simple sites answers it for an A/B test.
	 *
	 * @since $$next-version$$
	 *
	 * @param bool $to_checkout Whether it does. Default false: Calypso's plans page.
	 */
	return (bool) apply_filters( 'wpcom_plugins_upgrade_to_checkout', false );
}

/**
 * Where the banner sells a plan, coming back once paid to the tab it was clicked on.
 *
 * Checkout only comes back to an address on the host Calypso knows the site by.
 *
 * @return string
 */
function wpcom_discover_upgrade_url() {
	global $tab;

	$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	// The details modal is a tab too, but no page to come back to.
	$from = $tab && 'plugin-information' !== $tab ? (string) $tab : WPCOM_DISCOVER_TAB;
	$back = set_url_scheme( wpcom_marketplace_url( array( 'tab' => $from ) ), 'https' );

	if ( wpcom_discover_upgrades_to_checkout() ) {
		return wpcom_marketplace_url(
			array(
				'redirect_to'     => $back,
				'checkoutBackUrl' => $back,
			),
			sprintf( 'https://wordpress.com/checkout/%s/%s', rawurlencode( $site ), WPCOM_DISCOVER_PLAN )
		);
	}

	return wpcom_marketplace_url(
		array(
			'feature'     => 'install-plugins',
			'plan'        => WPCOM_DISCOVER_PLAN,
			'redirect_to' => $back,
		),
		'https://wordpress.com/plans/' . rawurlencode( $site )
	);
}

/**
 * Whether the upgrade banner shows on this site's Add Plugins tabs.
 *
 * @return bool
 */
function wpcom_discover_banner_enabled() {
	return wpcom_discover_tab_enabled() && wpcom_discover_needs_plan();
}

/**
 * Sets the upgrade banner up on every Add Plugins tab, for sites whose plan can't install plugins.
 *
 * @param WP_Screen $screen The current screen.
 * @return void
 */
function wpcom_discover_banner_start( $screen ) {
	if ( ! isset( $screen->base ) || 'plugin-install' !== $screen->base || ! wpcom_discover_banner_enabled() ) {
		return;
	}

	add_action( 'admin_enqueue_scripts', 'wpcom_discover_banner_assets' );
	add_filter( 'install_plugins_tabs', 'wpcom_discover_banner_hook_tabs', 99 );

	// Simple sites draw their own buttons, which sell the plan already.
	if ( ! ( defined( 'IS_WPCOM' ) && IS_WPCOM ) ) {
		add_filter( 'plugin_install_action_links', 'wpcom_discover_upgrade_action_links', 10, 2 );
		add_filter( 'wpcom_marketplace_checkout_url', 'wpcom_discover_upgrade_url', 10, 0 );
	}
}
add_action( 'current_screen', 'wpcom_discover_banner_start' );

/**
 * Puts an Upgrade button where core has no Install Now for a user who can't install plugins.
 *
 * @param string[] $links  Card action links, the install button first.
 * @param array    $plugin Plugin data.
 * @return string[]
 */
function wpcom_discover_upgrade_action_links( $links, $plugin ) {
	if ( ! is_array( $links ) || ! empty( $plugin['wpcom_marketplace'] ) || wpcom_marketplace_is_installed( $plugin ) ) {
		return $links;
	}

	$links[0] = sprintf(
		'<a class="button button-compact wpcom-plugin-install-upgrade" href="%1$s" data-slug="%2$s" aria-label="%3$s">%4$s</a>',
		esc_url( wpcom_discover_upgrade_url() ),
		esc_attr( (string) ( $plugin['slug'] ?? '' ) ),
		/* translators: %s: Plugin name. */
		esc_attr( sprintf( __( 'Upgrade your plan to install %s', 'jetpack-mu-wpcom' ), wp_strip_all_tags( (string) ( $plugin['name'] ?? '' ) ) ) ),
		esc_html__( 'Upgrade', 'jetpack-mu-wpcom' )
	);

	return $links;
}

/**
 * Has each tab draw the banner first. Core has no hook that every tab fires, only one per tab.
 *
 * @param string[] $tabs Tabs shown on the Add Plugins screen.
 * @return string[]
 */
function wpcom_discover_banner_hook_tabs( $tabs ) {
	foreach ( array_keys( (array) $tabs ) as $tab ) {
		add_action( "install_plugins_{$tab}", 'wpcom_discover_banner', 5 );
	}

	return $tabs;
}

/**
 * Loads the banner's styles, and the script that records its Tracks events.
 *
 * @return void
 */
function wpcom_discover_banner_assets() {
	wp_enqueue_style(
		'wpcom-plugins-upsell',
		plugins_url( 'css/plugins-upsell.css', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/css/plugins-upsell.css' )
	);

	wpcom_marketplace_tab_scripts();
}

/**
 * The upgrade banner, between the tabs and their plugins. Outside #plugin-filter, which live search empties.
 *
 * @return void
 */
function wpcom_discover_banner() {
	global $tab;

	$personal = wpcom_discover_upgrades_to_checkout();

	printf(
		'<div class="wpcom-plugins-upsell" data-tab="%1$s"><img class="wpcom-plugins-upsell__logo" src="%2$s" alt="WordPress.com" width="120" height="18"><h2 class="wpcom-plugins-upsell__title">%3$s</h2><p class="wpcom-plugins-upsell__description">%4$s</p><a class="wpcom-plugins-upsell__button" href="%5$s">%6$s</a></div>',
		esc_attr( (string) $tab ),
		esc_url( plugins_url( 'images/wpcom-logo.svg', __FILE__ ) ),
		$personal ? esc_html__( 'Plugins need a Personal plan', 'jetpack-mu-wpcom' ) : esc_html__( 'Plugins need a paid plan', 'jetpack-mu-wpcom' ),
		$personal
			? esc_html__( 'Add new features or connect your favorite tools with thousands of plugins — available on the WordPress.com Personal plan.', 'jetpack-mu-wpcom' )
			: esc_html__( 'Add new features or connect your favorite tools with thousands of plugins — available on all paid WordPress.com plans.', 'jetpack-mu-wpcom' ),
		esc_url( wpcom_discover_upgrade_url() ),
		$personal ? esc_html__( 'Upgrade now', 'jetpack-mu-wpcom' ) : esc_html__( 'See plans', 'jetpack-mu-wpcom' )
	);
}

/**
 * Draws one section's cards with a copy of core's list table, as core draws a tab's cards.
 *
 * @param array[] $cards Card data.
 * @return void
 */
function wpcom_discover_render_cards( array $cards ) {
	$list_table = $GLOBALS['wp_list_table'] ?? null;

	// Core's list table on Atomic, and the Simple screen's own on Simple sites.
	if ( ! $list_table instanceof WP_List_Table ) {
		return;
	}

	$table        = clone $list_table;
	$table->items = $cards;

	echo '<div class="wp-list-table widefat plugin-install wpcom-discover-section__cards">';
	$table->display_rows();
	echo '</div>';
}

/**
 * Draws the tab: each section with its heading and, for those with a full list, a Browse all link.
 *
 * Everything sits inside #plugin-filter, where core's scripts handle the cards' buttons and
 * its live search puts its results.
 *
 * @return void
 */
function wpcom_discover_render() {
	$sections = wpcom_discover_sections();
	$cards    = wpcom_discover_section_cards();

	echo '<form id="plugin-filter" class="wpcom-discover" method="post" data-wpcom-plugins-tab="discover">';

	if ( array() === $cards ) {
		printf(
			'<div class="notice notice-error inline"><p>%s</p></div>',
			esc_html__( 'These plugins could not be loaded right now. Please try again in a few minutes.', 'jetpack-mu-wpcom' )
		);
	}

	foreach ( $cards as $key => $section_cards ) {
		$section = $sections[ $key ];

		$browse = isset( $section['browse_url'] )
			? sprintf(
				'<a class="wpcom-discover-section__browse" href="%s" aria-label="%s" data-wpcom-discover-track="browse_all">%s</a>',
				esc_url( $section['browse_url'] ),
				esc_attr( $section['browse_label'] ?? '' ),
				esc_html__( 'Browse all', 'jetpack-mu-wpcom' )
			)
			: '';

		printf(
			'<section class="wpcom-discover-section" data-section="%1$s" aria-labelledby="wpcom-discover-%1$s"><div class="wpcom-discover-section__header"><div><h2 id="wpcom-discover-%1$s" class="wpcom-discover-section__title">%2$s</h2><p class="wpcom-discover-section__description">%3$s</p></div>%4$s</div>',
			esc_attr( $key ),
			esc_html( $section['title'] ),
			esc_html( $section['description'] ),
			$browse // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		);
		wpcom_discover_render_cards( $section_cards );
		echo '</section>';
	}

	echo '</form>';
}
add_action( 'install_plugins_' . WPCOM_DISCOVER_TAB, 'wpcom_discover_render' );
