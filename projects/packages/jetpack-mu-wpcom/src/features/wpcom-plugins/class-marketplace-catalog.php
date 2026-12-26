<?php
/**
 * The WordPress.com marketplace catalog, shaped for core's plugin browser.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Status\Host;

/**
 * Reads the plugins WordPress.com sells and normalizes them into the array shape
 * `WP_Plugin_Install_List_Table` expects to get back from `plugins_api()`.
 *
 * Descriptions are most of the payload and are only read by the details modal, so
 * they are dropped from the cached list and re-fetched per product when it opens.
 */
class Marketplace_Catalog {

	/**
	 * Bumped whenever the shape of a cached card or description changes, so sites
	 * do not keep serving data built by the previous version until it expires.
	 */
	const CACHE_VERSION = 9;

	/**
	 * Transient holding the normalized product list. See list_cache_key().
	 */
	const LIST_CACHE_KEY = 'wpcom_marketplace_catalog_v' . self::CACHE_VERSION;

	/**
	 * Transient prefix for a single product's full details.
	 */
	const PRODUCT_CACHE_PREFIX = 'wpcom_marketplace_product_v' . self::CACHE_VERSION . '_';

	/**
	 * How long a successful read is cached for.
	 */
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * How long a failed read is cached for. Short, but non-zero, so an outage does
	 * not mean an outbound request per page load.
	 */
	const MISS_CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * The largest yearly saving we will state as fact.
	 *
	 * Paying yearly saves a month or two at most in practice. Anything beyond this is
	 * a sign the two variations are not the same product on two billing terms, so the
	 * comparison is dropped rather than shown. See yearly_saving().
	 */
	const MAX_PLAUSIBLE_SAVING = 50;

	/**
	 * On the page checkout returns to, names the product WordPress.com is installing after a purchase.
	 */
	const PURCHASED_PARAM = 'wpcom-marketplace-purchased';

	/**
	 * Block-level tags, used to work out which stripped tags owe a paragraph break.
	 */
	private const MODAL_BLOCK_TAGS = array(
		'address',
		'article',
		'aside',
		'blockquote',
		'dd',
		'div',
		'dl',
		'dt',
		'fieldset',
		'figcaption',
		'figure',
		'footer',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'header',
		'li',
		'main',
		'nav',
		'ol',
		'p',
		'pre',
		'section',
		'table',
		'tbody',
		'td',
		'tfoot',
		'th',
		'thead',
		'tr',
		'ul',
	);

	/**
	 * The markup a vendor description keeps once it reaches the details modal.
	 *
	 * Headings run to h6 because core's own `$plugins_allowedtags` does, so keeping
	 * them costs nothing downstream. Everything absent from here is stripped, and
	 * `to_modal_html()` derives from this which block tags owe a paragraph break.
	 */
	private const MODAL_TAGS = array(
		'a'          => array(
			'href'  => array(),
			'title' => array(),
		),
		'blockquote' => array(),
		'br'         => array(),
		'code'       => array(),
		'em'         => array(),
		'h1'         => array(),
		'h2'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'h5'         => array(),
		'h6'         => array(),
		'li'         => array(),
		'ol'         => array(),
		'p'          => array(),
		'strong'     => array(),
		'ul'         => array(),
	);

	/**
	 * Every purchasable plugin, keyed by slug, in the order wpcom returns them.
	 *
	 * @return array<string, array> Normalized product data, empty when the catalog cannot be read.
	 */
	public static function get_products() {
		$cache_key = self::list_cache_key();
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = self::request( '/marketplace/products?type=launched' );

		if ( ! is_array( $response ) || ! is_array( $response['results'] ?? null ) ) {
			set_transient( $cache_key, array(), self::MISS_CACHE_TTL );
			return array();
		}

		$products = self::attach_pricing( self::to_catalog( $response['results'] ), self::fetch_store_products() );

		set_transient( $cache_key, $products, self::CACHE_TTL );

		return $products;
	}

	/**
	 * The transient the catalog is cached in for the current viewer.
	 *
	 * One per signed-in user: the prices are in their currency, so one viewer's catalog
	 * would show everyone else theirs.
	 *
	 * @return string
	 */
	public static function list_cache_key() {
		$user_id = get_current_user_id();

		return $user_id > 0 ? self::LIST_CACHE_KEY . '_' . $user_id : self::LIST_CACHE_KEY;
	}

	/**
	 * Turns an endpoint response into the catalog we list.
	 *
	 * Order is load-bearing: wpcom ranks the response by active subscriptions, so
	 * the best sellers arrive first. Do not sort or re-key what comes back.
	 *
	 * @param array $results Products as the marketplace endpoint returns them.
	 * @return array<string, array> Normalized products, keyed by slug.
	 */
	public static function to_catalog( array $results ) {
		$products = array();

		foreach ( $results as $product ) {
			if ( ! is_array( $product ) || empty( $product['slug'] ) ) {
				continue;
			}

			// Retired products stay available to existing subscribers but are no longer sold.
			if ( ! empty( $product['is_retired'] ) || ! empty( $product['is_hidden'] ) ) {
				continue;
			}

			$card = self::to_card( $product );

			$products[ $card['slug'] ] = $card;
		}

		return $products;
	}

	/**
	 * One product's card data, as it appears in the browse list.
	 *
	 * @param string $slug Plugin slug.
	 * @return array|null Normalized product data, or null when the slug is not ours.
	 */
	public static function get_product( $slug ) {
		$products = self::get_products();

		return $products[ $slug ] ?? null;
	}

	/**
	 * One product with the long-form fields the details modal renders.
	 *
	 * @param string $slug Plugin slug.
	 * @return array|null Normalized product data, or null when the slug is not ours.
	 */
	public static function get_product_details( $slug ) {
		$card = self::get_product( $slug );
		if ( null === $card ) {
			return null;
		}

		$cache_key = self::PRODUCT_CACHE_PREFIX . $slug;
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$product = self::request( '/marketplace/products/' . rawurlencode( $card['wpcom_product_slug'] ?? $slug ) );

		// The card carries every field the modal needs except the long description.
		if ( ! is_array( $product ) || empty( $product['slug'] ) ) {
			$details = self::to_details( $card );

			set_transient( $cache_key, $details, self::MISS_CACHE_TTL );

			return $details;
		}

		$details = self::to_details( self::to_card( $product ) );

		$raw = is_string( $product['description'] ?? null ) ? $product['description'] : '';

		$description = self::to_modal_html( $raw );
		if ( '' !== $description ) {
			$details['sections']['description'] = $description;
		}

		$screenshots = self::to_screenshots_html( $raw );
		if ( '' !== $screenshots ) {
			$details['sections']['screenshots'] = $screenshots;
		}

		set_transient( $cache_key, $details, self::CACHE_TTL );

		return $details;
	}

	/**
	 * Strips the fields that only exist to satisfy the browse list.
	 *
	 * The list table reads active_installs unguarded, so a card has to carry it, but
	 * the details modal guards on isset() and renders 0 as "Less Than 10", which we
	 * would be stating as fact about a plugin we have no install count for.
	 *
	 * @param array $card Normalized card data.
	 * @return array
	 */
	private static function to_details( array $card ) {
		unset( $card['active_installs'], $card['downloaded'] );

		return $card;
	}

	/**
	 * Moves the vendor's images into a screenshots section.
	 *
	 * Core constrains images in `#section-screenshots` and nowhere else, which is why
	 * WordPress.org plugins put them there rather than in the description. Rebuilt
	 * from the source URLs alone so none of the vendor's own markup comes with them.
	 *
	 * @param string $html Description as the marketplace endpoint returns it.
	 * @return string Section markup, or an empty string when there are no images.
	 */
	public static function to_screenshots_html( $html ) {
		if ( '' === $html || ! preg_match_all( '#<img[^>]*?\s src=[\'"]([^\'"]+)[\'"]#ix', $html, $matches ) ) {
			return '';
		}

		$items = '';
		foreach ( array_unique( $matches[1] ) as $src ) {
			$url = esc_url( $src );
			if ( '' !== $url ) {
				$items .= sprintf( '<li><img src="%s" alt="" /></li>', $url );
			}
		}

		return '' === $items ? '' : '<ol>' . $items . '</ol>';
	}

	/**
	 * Reduces a vendor description to markup core's details modal can render.
	 *
	 * These are WooCommerce.com product pages: layout divs, full-width figures and
	 * inline styles, with the spacing living in a stylesheet the modal does not load.
	 * Left alone they overflow its ~600px column and the text runs together.
	 *
	 * @param string $html Description as the marketplace endpoint returns it.
	 * @return string
	 */
	public static function to_modal_html( $html ) {
		if ( '' === $html ) {
			return '';
		}

		/*
		 * Core's own modal allowlist has no b or i, so that emphasis would be dropped
		 * one filter later. Normalized first so it survives, and so neither tag is
		 * still around when the block tags are counted below.
		 */
		$html = preg_replace( '#<(/?)b\b([^>]*)>#i', '<$1strong$2>', $html );
		$html = preg_replace( '#<(/?)i\b([^>]*)>#i', '<$1em$2>', $html );

		/*
		 * A block tag that is about to be stripped keeps the break it implied, so the
		 * structure the vendor laid out survives. Taken as the block tags minus the
		 * ones we keep, which is what stops the two lists from disagreeing: before
		 * this, a `</td>` lost both its tag and its break and glued that cell onto the
		 * next one. Inline tags are deliberately not in here. The catalog carries 77
		 * `</span>` and breaking on those would split sentences down the middle.
		 */
		$break = array_diff( self::MODAL_BLOCK_TAGS, array_keys( self::MODAL_TAGS ) );
		$html  = preg_replace( '#</(?:' . implode( '|', $break ) . ')\s*>#i', "\n\n", $html );

		$html = wp_kses( $html, self::MODAL_TAGS );

		return trim( wpautop( trim( $html ) ) );
	}

	/**
	 * Reads a wpcom marketplace endpoint.
	 *
	 * @param string $path    Path below the namespace, query string included.
	 * @param string $version API version.
	 * @param string $base    API base, `wpcom` or `rest`.
	 * @return array|null Decoded response body, or null on any failure.
	 */
	private static function request( $path, $version = '2', $base = 'wpcom' ) {
		if ( ! method_exists( Client::class, 'wpcom_json_api_request_as_blog' ) ) {
			return null;
		}

		$response = Client::wpcom_json_api_request_as_blog( $path, $version, array(), null, $base );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $body ) ? $body : null;
	}

	/**
	 * Turns one wpcom product into the array a plugin card is rendered from.
	 *
	 * Core reads several of these keys without checking they exist, so every one it
	 * touches is set here even when we have nothing to put in it.
	 *
	 * @param array $product Product data from the marketplace endpoint.
	 * @return array
	 */
	public static function to_card( array $product ) {
		$product_slug = (string) ( $product['slug'] ?? '' );
		$icon         = is_string( $product['icons'] ?? null ) ? $product['icons'] : '';

		// Core resolves installed state from the plugin directory name, and
		// Marketplace_Products_Updater keys its updates the same way, so the card has
		// to carry the software slug. The two differ for a handful of products.
		$slug = (string) ( $product['software_slug'] ?? '' );
		if ( '' === $slug ) {
			$slug = $product_slug;
		}

		return array(
			'name'               => (string) ( $product['name'] ?? '' ),
			'slug'               => $slug,
			'version'            => (string) ( $product['version'] ?? '' ),
			// wpcom wraps the author name in a placeholder link that goes nowhere.
			'author'             => wp_strip_all_tags( (string) ( $product['author'] ?? '' ) ),
			'author_profile'     => '',
			'contributors'       => array(),
			'short_description'  => (string) ( $product['short_description'] ?? '' ),
			'sections'           => array( 'description' => (string) ( $product['short_description'] ?? '' ) ),
			'icons'              => array(
				'1x'      => $icon,
				'2x'      => $icon,
				'default' => $icon,
			),
			'banners'            => is_array( $product['banners'] ?? null ) ? $product['banners'] : array(),
			// The payload has an average but no count, and core renders stars from the
			// average alone, so showing one would mean "(based on 0 ratings)".
			'rating'             => 0,
			'num_ratings'        => 0,
			'ratings'            => array(),
			'active_installs'    => 0,
			'downloaded'         => 0,
			'last_updated'       => (string) ( $product['last_updated'] ?? '' ),
			'added'              => '',
			'homepage'           => self::product_url( $product_slug ),
			'donate_link'        => '',
			// No download link: these install through a purchase, and its absence is also
			// what keeps core from offering an Install button in the details modal.
			'download_link'      => '',
			'requires'           => false,
			'requires_php'       => false,
			// Core names these in the card's dependency notice. WordPress.com installs them on purchase.
			'requires_plugins'   => self::to_requires_plugins( $product['requirements'] ?? null, array( $slug, $product_slug ) ),
			'tested'             => '',
			'upgrade_notice'     => '',
			// Suppresses core's "WordPress.org Plugin Page" link. These are not on .org.
			'external'           => true,
			'wpcom_marketplace'  => true,
			'wpcom_product_slug' => $product_slug,
			'wpcom_category'     => self::to_category( $product['tags'] ?? null ),
			// Where a referral product is actually bought. See is_referral().
			'wpcom_referral_url' => is_string( $product['saas_landing_page'] ?? null ) ? $product['saas_landing_page'] : '',
			'wpcom_variations'   => self::to_variation_ids( $product['variations'] ?? null ),
			'wpcom_pricing'      => array(),
			'wpcom_saving'       => 0,
		);
	}

	/**
	 * Reads the store catalog, which is where a variation's slug and price live.
	 *
	 * The marketplace endpoint gives only a numeric product id, and checkout is
	 * addressed by slug, so this is needed for the button as much as for the price.
	 *
	 * @return array<int, array> Keyed by product id.
	 */
	private static function fetch_store_products() {
		/**
		 * Filters the store catalog before it is requested from WordPress.com.
		 *
		 * Simple sites answer it from the store itself: their in-process API client cannot
		 * reach the v1.1 products endpoint.
		 *
		 * @since 6.11.0
		 *
		 * @param array|null $response Products keyed by store slug, as /rest/v1.1/products returns them, or null to request them.
		 */
		$response = apply_filters( 'wpcom_marketplace_store_products', null );

		if ( ! is_array( $response ) ) {
			// The site asks with no user, so WordPress.com would price it for the server's location.
			// Naming the viewer's currency gets what Calypso shows them. Site-scoped first, as Calypso reads it.
			$currency = self::viewer_currency();
			$query    = '' === $currency ? '' : '?currency=' . $currency;
			$blog_id  = self::blog_id();

			$response = $blog_id > 0 ? self::request( '/sites/' . $blog_id . '/products' . $query, '1.1', 'rest' ) : null;

			if ( ! is_array( $response ) ) {
				$response = self::request( '/products' . $query, '1.1', 'rest' );
			}
		}

		if ( ! is_array( $response ) ) {
			return array();
		}

		$store = array();
		foreach ( $response as $slug => $product ) {
			if ( ! is_array( $product ) || empty( $product['product_id'] ) ) {
				continue;
			}

			$store[ (int) $product['product_id'] ] = array(
				'slug'  => (string) $slug,
				'price' => (string) ( $product['cost_display'] ?? '' ),
				'cost'  => isset( $product['cost'] ) ? (float) $product['cost'] : 0.0,
				// Some of what the marketplace lists is not sold here at all. See is_referral().
				'type'  => (string) ( $product['product_type'] ?? '' ),
			);
		}

		return $store;
	}

	/**
	 * The currency the current user's WordPress.com account pays in, as the connection caches it.
	 *
	 * @return string ISO 4217 code, or an empty string when the user isn't connected or it's unknown.
	 */
	private static function viewer_currency() {
		if ( ! class_exists( Connection_Manager::class ) ) {
			return '';
		}

		$user     = ( new Connection_Manager() )->get_connected_user_data();
		$currency = is_array( $user ) && is_string( $user['user_currency'] ?? null ) ? strtoupper( $user['user_currency'] ) : '';

		return 1 === preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : '';
	}

	/**
	 * This site's WordPress.com blog id.
	 *
	 * `get_wpcom_blog_id()` only answers when IS_WPCOM or IS_ATOMIC is defined, which
	 * a test cannot set without it leaking into every other test in the process. The
	 * connection stores the same id, so falling back to it both covers a connected
	 * site the helper says nothing about and leaves the site-scoped read testable.
	 *
	 * @return int Blog id, or 0 when this site does not have one.
	 */
	private static function blog_id() {
		if ( function_exists( 'get_wpcom_blog_id' ) ) {
			$blog_id = (int) get_wpcom_blog_id();

			if ( $blog_id > 0 ) {
				return $blog_id;
			}
		}

		return class_exists( 'Jetpack_Options' ) ? (int) \Jetpack_Options::get_option( 'id' ) : 0;
	}

	/**
	 * Resolves each product's variations against the store catalog.
	 *
	 * @param array<string, array> $products Normalized products, keyed by slug.
	 * @param array<int, array>    $store    Store products, keyed by product id.
	 * @return array<string, array>
	 */
	public static function attach_pricing( array $products, array $store ) {
		foreach ( $products as $slug => $product ) {
			$pricing = array();

			foreach ( $product['wpcom_variations'] ?? array() as $term => $product_id ) {
				if ( isset( $store[ $product_id ] ) ) {
					$pricing[ $term ] = $store[ $product_id ];
				}
			}

			$products[ $slug ]['wpcom_pricing'] = $pricing;
			$products[ $slug ]['wpcom_saving']  = self::yearly_saving( $pricing );
		}

		return $products;
	}

	/**
	 * Whether WordPress.com only refers this product rather than selling it.
	 *
	 * A handful of marketplace listings are SaaS: the subscription is bought from the
	 * vendor, and wpcom takes the referral. They still carry variations and prices,
	 * so nothing about the shape of the payload says not to sell them. What says so
	 * is `product_type`, which Calypso's own `isSaasProduct` reads for the same
	 * decision. Its `has_marketplace_product` counts `saas_plugin` as a marketplace
	 * product too, so asking whether something is from the marketplace does not
	 * answer this and never will.
	 *
	 * @param array $card Normalized product data.
	 * @return bool
	 */
	public static function is_referral( array $card ) {
		foreach ( $card['wpcom_pricing'] ?? array() as $variation ) {
			if ( 'saas_plugin' === ( $variation['type'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * How much cheaper a year is than twelve months, as a whole percentage.
	 *
	 * Worth showing because it is not a flat discount: across the catalog it runs from
	 * nothing at all to a third off, so the number is the only honest way to say it.
	 *
	 * @param array $pricing Resolved pricing, keyed by term.
	 * @return int Percentage saved, or 0 when there is nothing to compare or nothing saved.
	 */
	public static function yearly_saving( array $pricing ) {
		$yearly  = (float) ( $pricing['yearly']['cost'] ?? 0 );
		$monthly = (float) ( $pricing['monthly']['cost'] ?? 0 );

		if ( $yearly <= 0 || $monthly <= 0 ) {
			return 0;
		}

		$saving = (int) round( ( 1 - $yearly / ( $monthly * 12 ) ) * 100 );

		/*
		 * Two variations of the same product are not always two ways to buy the same
		 * thing: a SaaS listing's year and month can be separate plans, so comparing
		 * them produces a number that means nothing. MailPoet's $312 year against its
		 * $140 month reads as 81% off, and Nelio's year costs more than twelve of its
		 * months. Clamping the negative one to zero hid that rather than catching it,
		 * so a saving outside what a billing term can plausibly be is refused.
		 */
		if ( $saving <= 0 || $saving > self::MAX_PLAUSIBLE_SAVING ) {
			return 0;
		}

		return $saving;
	}

	/**
	 * The product's category, as something short enough to sit on a card.
	 *
	 * Tags arrive as slug => label. Nearly every product carries "Plugins", which
	 * says nothing on a screen that only lists plugins, so the first tag after that
	 * is the one worth showing.
	 *
	 * @param mixed $tags Tags as the marketplace endpoint returns them.
	 * @return string Category label, or an empty string when there is nothing useful.
	 */
	private static function to_category( $tags ) {
		foreach ( is_array( $tags ) ? $tags : array() as $slug => $label ) {
			if ( 'plugins' !== $slug && is_string( $label ) && '' !== trim( $label ) ) {
				return trim( $label );
			}
		}

		return '';
	}

	/**
	 * The plugins a product needs, as the slugs core's dependency notice reads.
	 *
	 * @param mixed    $requirements Requirements as the marketplace endpoint returns them.
	 * @param string[] $own          The product's own slugs, which some products list as a requirement.
	 * @return string[]
	 */
	private static function to_requires_plugins( $requirements, array $own ) {
		$plugins = is_array( $requirements ) && is_array( $requirements['plugins'] ?? null ) ? $requirements['plugins'] : array();
		$slugs   = array();

		foreach ( $plugins as $plugin ) {
			if ( is_string( $plugin ) && '' !== $plugin && ! in_array( $plugin, $own, true ) ) {
				$slugs[] = $plugin;
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Every plugin some product in the catalog needs.
	 *
	 * @return string[]
	 */
	public static function get_dependency_slugs() {
		$slugs = array();
		foreach ( self::get_products() as $card ) {
			foreach ( $card['requires_plugins'] ?? array() as $slug ) {
				$slugs[ $slug ] = true;
			}
		}

		return array_keys( $slugs );
	}

	/**
	 * Flattens the endpoint's variations into term => product id.
	 *
	 * @param mixed $variations Variations as the marketplace endpoint returns them.
	 * @return array<string, int>
	 */
	private static function to_variation_ids( $variations ) {
		$ids = array();

		foreach ( is_array( $variations ) ? $variations : array() as $term => $variation ) {
			$product_id = is_array( $variation ) ? (int) ( $variation['product_id'] ?? 0 ) : 0;
			if ( $product_id > 0 ) {
				$ids[ (string) $term ] = $product_id;
			}
		}

		return $ids;
	}

	/**
	 * The checkout URL for one variation, which both buys and activates the plugin.
	 *
	 * @param array  $card     Normalized product data.
	 * @param string $term     'yearly' or 'monthly'.
	 * @param string $back_url Where checkout's Back link should return to, and where it returns
	 *                         once paid. Must be on this site's own host, or checkout ignores it.
	 * @return string Checkout URL, or an empty string when there is no such variation.
	 */
	public static function checkout_url( array $card, $term, $back_url = '' ) {
		$store_slug = $card['wpcom_pricing'][ $term ]['slug'] ?? '';
		if ( '' === $store_slug ) {
			return '';
		}

		$site_slug = wp_parse_url( home_url(), PHP_URL_HOST );

		$url = sprintf(
			'https://wordpress.com/checkout/%s/%s',
			rawurlencode( (string) $site_slug ),
			rawurlencode( $store_slug )
		);

		/*
		 * Without this, Back leaves for whichever Calypso page the reader came from,
		 * and for someone arriving straight from wp-admin that is the plan picker.
		 * Checkout allows a back URL on the site's own host, which is where we are.
		 * `add_query_arg()` does not encode values, so the URL is encoded here.
		 */
		if ( '' !== $back_url ) {
			$url = add_query_arg( 'checkoutBackUrl', rawurlencode( $back_url ), $url );

			// Checkout follows a redirect on the site's host ahead of its Marketplace thank-you page, so the wait happens here.
			$return = add_query_arg( self::PURCHASED_PARAM, rawurlencode( (string) ( $card['slug'] ?? '' ) ), $back_url );
			$url    = add_query_arg( 'redirect_to', rawurlencode( $return ), $url );
		} elseif ( ( new Host() )->is_wpcom_simple() ) {
			// Left to itself, checkout returns a Simple site to wp-admin without showing its move to Atomic.
			$product   = (string) ( $card['wpcom_product_slug'] ?? $card['slug'] ?? '' );
			$thank_you = add_query_arg( 'plugins', rawurlencode( $product ), '/marketplace/thank-you/' . rawurlencode( (string) $site_slug ) );
			$url       = add_query_arg( 'redirect_to', rawurlencode( $thank_you ), $url );
		}

		// Jumps past the plan step, which a marketplace purchase does not have.
		return $url . '#step2';
	}

	/**
	 * The vendor URL a referral is bought from, naming the account and site referred.
	 *
	 * Vendors tie the order to a WordPress.com site through `uuid`, appended as Calypso's
	 * `getSaasRedirectUrl()` does. It names the viewer, so it is never cached with the card.
	 *
	 * @param array $card          Normalized product data.
	 * @param int   $wpcom_user_id The viewer's WordPress.com user id.
	 * @return string Referral URL, or an empty string when there is no landing page or no one to refer.
	 */
	public static function referral_url( array $card, $wpcom_user_id ) {
		$landing = (string) ( $card['wpcom_referral_url'] ?? '' );
		$user_id = (int) $wpcom_user_id;
		$blog_id = self::blog_id();

		if ( '' === $landing || $user_id <= 0 || $blog_id <= 0 ) {
			return '';
		}

		// Encoded here because add_query_arg() does not, and a bare + would arrive as a space.
		return add_query_arg( 'uuid', rawurlencode( $user_id . '+' . $blog_id ), $landing );
	}

	/**
	 * The WordPress.com page a product is bought from.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	public static function product_url( $slug ) {
		$site_slug = wp_parse_url( home_url(), PHP_URL_HOST );

		return sprintf(
			'https://wordpress.com/plugins/%s/%s?ref=wpcom-marketplace-tab',
			rawurlencode( $slug ),
			rawurlencode( (string) $site_slug )
		);
	}
}
