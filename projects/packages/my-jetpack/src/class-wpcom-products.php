<?php
/**
 * Fetches and store the list of Jetpack products available in WPCOM
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Status\Visitor;
use Jetpack_Options;
use WP_Error;
/**
 * Stores the list of products available for purchase in WPCOM
 */
class Wpcom_Products {

	/**
	 * The meta name used to store the cache date
	 *
	 * @var string
	 */
	const CACHE_DATE_META_NAME = 'my-jetpack-cache-date';

	/**
	 * The meta name used to store the cache
	 *
	 * @var string
	 */
	const CACHE_META_NAME = 'my-jetpack-cache';

	const CACHE_CHECK_HASH_NAME = 'my-jetpack-wpcom-product-check-hash';

	const MY_JETPACK_PURCHASES_TRANSIENT_KEY = 'my-jetpack-purchases';

	/**
	 * How long, in seconds, a purchases lookup is reused before WPCOM is asked again
	 *
	 * @var int
	 */
	const MY_JETPACK_PURCHASES_CACHE_DURATION = 5;

	/**
	 * The option holding the last purchases fetched from WPCOM, with when and for which site
	 *
	 * @var string
	 */
	const PURCHASES_LAST_FETCHED_OPTION = 'my_jetpack_purchases_last_fetched';

	/**
	 * How long, in seconds, the stored purchases answer before one request refreshes them
	 *
	 * @var int
	 */
	const PURCHASES_LAST_FETCHED_MAX_AGE = HOUR_IN_SECONDS;

	/**
	 * Transient that holds every request off WPCOM for a while after a purchases lookup fails
	 *
	 * @var string
	 */
	const PURCHASES_BACKOFF_TRANSIENT_KEY = 'my-jetpack-purchases-backoff';

	/**
	 * How long, in seconds, requests serve the stored purchases after a failed lookup before asking WPCOM again
	 *
	 * @var int
	 */
	const PURCHASES_BACKOFF_DURATION = 2 * MINUTE_IN_SECONDS;

	/**
	 * How long, in seconds, requests wait after a failed lookup when no stored purchases can answer meanwhile
	 *
	 * @var int
	 */
	const PURCHASES_COLD_BACKOFF_DURATION = 30;

	/**
	 * The key of the lock that lets only one request at a time refresh the stored purchases
	 *
	 * @var string
	 */
	const PURCHASES_REFRESH_LOCK_NAME = 'my_jetpack_purchases_refresh_lock';

	/**
	 * The object cache group of the refresh lock
	 *
	 * @var string
	 */
	const PURCHASES_REFRESH_LOCK_GROUP = 'my_jetpack';

	/**
	 * How long, in seconds, before a refresh lock a request never released can be taken over
	 *
	 * @var int
	 */
	const PURCHASES_REFRESH_LOCK_EXPIRES_AFTER = 30;

	const MY_JETPACK_PLAN_REFRESHED_TRANSIENT_KEY = 'my-jetpack-plan-refreshed';

	/**
	 * How long, in seconds, a plan refresh from WPCOM is reused before a reload asks again
	 *
	 * @var int
	 */
	const MY_JETPACK_PLAN_REFRESH_CACHE_DURATION = 15;

	/**
	 * How long, in seconds, a failed WPCOM request answers later callers before it is retried
	 *
	 * @var int
	 */
	const WPCOM_REQUEST_FAILURE_CACHE_DURATION = 5;

	/**
	 * The request label the site purchases lookup records its failures under
	 *
	 * @var string
	 */
	const PURCHASES_REQUEST_LABEL = 'get_site_current_purchases';

	/**
	 * Store the data on failed WPCOM requests, each with the time it stops answering.
	 *
	 * @var array
	 */
	private static $wpcom_request_failures = array();

	/**
	 * A successful purchases lookup, kept so one WPCOM request serves a whole render
	 * even when the transient write does not retain (e.g. an object cache evicting under load)
	 *
	 * @var mixed
	 */
	private static $site_purchases = null;

	/**
	 * Unix time at which the memo above stops being used
	 *
	 * @var int
	 */
	private static $site_purchases_expires = 0;

	/**
	 * Fetches the list of products from WPCOM
	 *
	 * @return Object|WP_Error
	 */
	private static function get_products_from_wpcom() {
		$connection = new Connection_Manager();
		$blog_id    = \Jetpack_Options::get_option( 'id' );
		$ip         = ( new Visitor() )->get_ip( true );
		$headers    = array(
			'X-Forwarded-For' => $ip,
		);

		if ( $blog_id ) {
			$request_label   = 'get_products_from_wpcom_blog_' . $blog_id;
			$request_failure = static::get_request_failure( $request_label );
			if ( null !== $request_failure ) {
				return $request_failure;
			}

			// If has a blog id, use connected endpoint.
			$endpoint = sprintf( '/sites/%d/products/?_locale=%s&type=jetpack', $blog_id, get_user_locale() );

			// If available in the user data, set the user's currency as one of the params
			if ( $connection->is_user_connected() ) {
				$user_details = $connection->get_connected_user_data();
				if ( ! empty( $user_details['user_currency'] ) && $user_details['user_currency'] !== 'USD' ) {
					$endpoint .= sprintf( '&currency=%s', $user_details['user_currency'] );
				}
			}

			$wpcom_request = Client::wpcom_json_api_request_as_blog(
				$endpoint,
				'1.1',
				array(
					'method'  => 'GET',
					'headers' => $headers,
				)
			);
		} else {
			$request_label   = 'get_products_from_wpcom';
			$request_failure = static::get_request_failure( $request_label );
			if ( null !== $request_failure ) {
				return $request_failure;
			}

			$endpoint = 'https://public-api.wordpress.com/rest/v1.1/products?locale=' . get_user_locale() . '&type=jetpack';

			$wpcom_request = wp_remote_get(
				esc_url_raw( $endpoint ),
				array(
					'headers' => $headers,
				)
			);
		}

		$response_code = wp_remote_retrieve_response_code( $wpcom_request );

		if ( 200 === $response_code ) {
			$products = json_decode( wp_remote_retrieve_body( $wpcom_request ) );
			if ( is_object( $products ) ) {
				return $products;
			}
			$error = new WP_Error( 'invalid_wpcom_products', __( 'Unable to read the products list from WordPress.com', 'jetpack-my-jetpack' ) );
			static::set_request_failure( $request_label, $error );
			return $error;
		} else {
			$error = new WP_Error(
				'failed_to_fetch_wpcom_products',
				esc_html__( 'Unable to fetch the products list from WordPress.com', 'jetpack-my-jetpack' ),
				array( 'status' => $response_code )
			);
			static::set_request_failure( $request_label, $error );
			return $error;
		}
	}

	/**
	 * Super unintelligent hash string that can help us reset the cache after connection changes
	 * This is important because the currency can change after a user connects depending on what is set in their profile
	 *
	 * @return string
	 */
	private static function build_check_hash() {
		static $has_user_data_fetch_error = false;

		$hash_string = 'check_hash_' . Jetpack_Options::get_option( 'id' ) . '_' . get_user_locale();
		$connection  = new Connection_Manager();

		if ( $connection->is_connected() ) {
			$hash_string .= 'site_connected_';
		}

		if ( $connection->is_user_connected() ) {
			$hash_string .= 'user_connected';
			// Add the user's currency
			$user_details = $has_user_data_fetch_error ? false : $connection->get_connected_user_data();

			if ( $user_details === false ) {
				$has_user_data_fetch_error = true;
			} elseif ( ! empty( $user_details['user_currency'] ) ) {
				$hash_string .= '_' . $user_details['user_currency'];
			}
		}

		return md5( $hash_string );
	}

	/**
	 * Update the cache with new information retrieved from WPCOM
	 *
	 * We store one cache for each user, as the information is internationalized based on user preferences
	 * Also, the currency is based on the user IP address
	 *
	 * @param Object $products_list The products list as received from WPCOM.
	 * @return bool
	 */
	private static function update_cache( $products_list ) {
		update_user_meta( get_current_user_id(), self::CACHE_DATE_META_NAME, time() );
		update_user_meta( get_current_user_id(), self::CACHE_CHECK_HASH_NAME, self::build_check_hash() );
		return update_user_meta( get_current_user_id(), self::CACHE_META_NAME, $products_list );
	}

	/**
	 * Checks if the cache is old, meaning we need to fetch new data from WPCOM
	 */
	private static function is_cache_old() {
		if ( empty( self::get_products_from_cache() ) ) {
			return true;
		}

		// This allows the cache to reset after the site or user connects/ disconnects
		$check_hash = get_user_meta( get_current_user_id(), self::CACHE_CHECK_HASH_NAME, true );
		if ( $check_hash !== self::build_check_hash() ) {
			return true;
		}

		$cache_date = get_user_meta( get_current_user_id(), self::CACHE_DATE_META_NAME, true );
		return time() - (int) $cache_date > 5 * MINUTE_IN_SECONDS;
	}

	/**
	 * Gets the product list from the user cache
	 */
	private static function get_products_from_cache() {
		return get_user_meta( get_current_user_id(), self::CACHE_META_NAME, true );
	}

	/**
	 * Gets the product list
	 *
	 * Attempts to retrieve the products list from the user cache if cache is not too old.
	 * If cache is old, it will attempt to fetch information from WPCOM. If it fails, we return what we have in cache, if anything, otherwise we return an error.
	 *
	 * @param bool $skip_cache If true it will ignore the cache and attempt to fetch fresh information from WPCOM.
	 *
	 * @return Object|WP_Error
	 */
	public static function get_products( $skip_cache = false ) {
		// This is only available for logged in users.
		if ( ! get_current_user_id() ) {
			return null;
		}
		if ( ! self::is_cache_old() && ! $skip_cache ) {
			return self::get_products_from_cache();
		}

		$products = self::get_products_from_wpcom();
		if ( is_wp_error( $products ) ) {
			// Let's see if we have it cached.
			$cached = self::get_products_from_cache();
			if ( is_object( $cached ) ) {
				// Pro requires confirmed availability; existing offers retain their cached behavior.
				$cached = clone $cached;
				foreach ( $cached as $slug => $product ) {
					if ( str_starts_with( $slug, 'jetpack_pro_' ) && is_object( $product ) ) {
						$cached->$slug            = clone $product;
						$cached->$slug->available = false;
					}
				}
				return $cached;
			} else {
				return $products;
			}
		}

		self::update_cache( $products );
		return $products;
	}

	/**
	 * Get one product
	 *
	 * @param string $product_slug The product slug.
	 * @param bool   $renew_cache A flag to force the cache to be renewed.
	 *
	 * @return ?Object The product details if found
	 */
	public static function get_product( $product_slug, $renew_cache = false ) {
		$products = self::get_products( $renew_cache );
		if ( ! empty( $products->$product_slug ) ) {
			return $products->$product_slug;
		}
	}

	/**
	 * Get only the product currency code and price in an array
	 *
	 * @param string $product_slug The product slug.
	 *
	 * @return array An array with currency_code and full_price. Empty array if product not found.
	 */
	public static function get_product_pricing( $product_slug ) {
		$product = self::get_product( $product_slug );
		if ( empty( $product ) ) {
			return array();
		}

		$cost                  = $product->cost;
		$discount_price        = $cost;
		$is_introductory_offer = false;
		$introductory_offer    = null;

		// Get/compute the discounted price.
		if ( isset( $product->introductory_offer->cost_per_interval ) ) {
			$discount_price        = $product->introductory_offer->cost_per_interval;
			$is_introductory_offer = true;
			$introductory_offer    = $product->introductory_offer;
		}

		$pricing = array(
			'currency_code'         => $product->currency_code,
			'full_price'            => $cost,
			'discount_price'        => $discount_price,
			'is_introductory_offer' => $is_introductory_offer,
			'introductory_offer'    => $introductory_offer,
			'product_term'          => $product->product_term,
		);

		return self::populate_with_discount( $product, $pricing, $discount_price );
	}

	/**
	 * Populate the pricing array with the discount information.
	 *
	 * @param object $product - The product object.
	 * @param array  $pricing - The pricing array.
	 * @param float  $price   - The price to be discounted.
	 * @return array The pricing array with the discount information.
	 */
	public static function populate_with_discount( $product, $pricing, $price ) {
		// Check whether the product has a coupon.
		if ( ! isset( $product->sale_coupon ) ) {
			return $pricing;
		}

		// Check whether it is still valid.
		$coupon            = $product->sale_coupon;
		$coupon_start_date = strtotime( $coupon->start_date );
		$coupon_expires    = strtotime( $coupon->expires );
		if ( $coupon_start_date > time() || $coupon_expires < time() ) {
			return $pricing;
		}

		$coupon_discount = intval( $coupon->discount );

		// Populate response with coupon discount.
		$pricing['coupon_discount'] = $coupon_discount;

		// Apply coupon discount to the price.
		$pricing['discount_price'] = $price * ( 100 - $coupon_discount ) / 100;

		return $pricing;
	}

	/**
	 * Gets the site purchases from WPCOM.
	 *
	 * Outside WordPress.com Simple, the last successful lookup is stored for the site and answers
	 * for up to an hour; after that one request refreshes it while the others keep serving it.
	 *
	 * @return Object|WP_Error
	 */
	public static function get_site_current_purchases() {
		// Read the cache first, so a memo can never outrank a warm lookup.
		$cached_purchases = get_transient( self::MY_JETPACK_PURCHASES_TRANSIENT_KEY );
		if ( $cached_purchases !== false ) {
			return $cached_purchases;
		}

		/*
		 * Checked after the transient so it can never outrank a warm cache, but kept so a
		 * dashboard render still makes a single WPCOM request when the transient write is dropped.
		 */
		if ( self::$site_purchases !== null && time() < self::$site_purchases_expires ) {
			return self::$site_purchases;
		}

		// Simple needs no stored copy or lock for this lookup.
		if ( ( new Host() )->is_wpcom_simple() ) {
			return static::get_request_failure( self::PURCHASES_REQUEST_LABEL ) ?? self::fetch_site_current_purchases();
		}

		$stored = self::get_stored_purchases();
		if ( null !== $stored && time() - $stored['fetched_at'] < self::PURCHASES_LAST_FETCHED_MAX_AGE ) {
			return self::remember_purchases( $stored['data'] );
		}

		$request_failure = static::get_request_failure( self::PURCHASES_REQUEST_LABEL );
		if ( null !== $request_failure || get_transient( self::PURCHASES_BACKOFF_TRANSIENT_KEY ) ) {
			return null !== $stored ? self::remember_purchases( $stored['data'] ) : ( $request_failure ?? new WP_Error( 'purchases_state_fetch_failed' ) );
		}

		// With nothing to serve meanwhile, waiting on another request's refresh would leave this one without purchases.
		if ( null === $stored ) {
			return self::fetch_site_current_purchases( self::PURCHASES_COLD_BACKOFF_DURATION );
		}

		$lock = self::acquire_purchases_refresh_lock();
		if ( null === $lock ) {
			return self::remember_purchases( $stored['data'] );
		}

		try {
			$purchases = self::fetch_site_current_purchases();
			return is_wp_error( $purchases ) ? self::remember_purchases( $stored['data'] ) : $purchases;
		} finally {
			self::release_purchases_refresh_lock( $lock );
		}
	}

	/**
	 * Fetches the site purchases from WPCOM and caches them.
	 *
	 * @param int $backoff How long, in seconds, a failure holds other requests off WPCOM.
	 * @return Object|WP_Error
	 */
	private static function fetch_site_current_purchases( $backoff = self::PURCHASES_BACKOFF_DURATION ) {
		$site_id    = (int) Jetpack_Options::get_option( 'id' );
		$is_simple  = ( new Host() )->is_wpcom_simple();
		$started_at = time();

		// An unregistered site has nothing to ask for, so it neither requests nor backs off.
		if ( ! $site_id && ! $is_simple ) {
			return new WP_Error( 'purchases_state_fetch_failed' );
		}

		$response      = Client::wpcom_json_api_request_as_blog(
			sprintf( '/upgrades?site=%d', $site_id ),
			'1.2',
			array(
				'method' => 'GET',
			)
		);
		$response_code = wp_remote_retrieve_response_code( $response );
		$purchases     = 200 === $response_code ? json_decode( wp_remote_retrieve_body( $response ) ) : null;
		// A 200 whose body is not a purchases list is a failure too, so it is neither cached nor served.
		if ( ! is_array( $purchases ) ) {
			$error = new WP_Error( 'purchases_state_fetch_failed', '', array( 'status' => 200 !== $response_code && $response_code ? $response_code : 400 ) );
			static::set_request_failure( self::PURCHASES_REQUEST_LABEL, $error );
			if ( ! $is_simple ) {
				set_transient( self::PURCHASES_BACKOFF_TRANSIENT_KEY, 1, $backoff );
			}
			return $error;
		}

		// Set short transient to help with repeated lookups on the same page load
		set_transient( self::MY_JETPACK_PURCHASES_TRANSIENT_KEY, $purchases, self::MY_JETPACK_PURCHASES_CACHE_DURATION );

		if ( ! $is_simple ) {
			// Drop what this request cached, row or absence: another request may have invalidated the purchases while it waited.
			wp_cache_delete( self::PURCHASES_LAST_FETCHED_OPTION, 'options' );
			$notoptions = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $notoptions ) && isset( $notoptions[ self::PURCHASES_LAST_FETCHED_OPTION ] ) ) {
				unset( $notoptions[ self::PURCHASES_LAST_FETCHED_OPTION ] );
				wp_cache_set( 'notoptions', $notoptions, 'options' );
			}
			$current        = get_option( self::PURCHASES_LAST_FETCHED_OPTION );
			$invalidated_at = is_array( $current ) && isset( $current['invalidated_at'] ) ? (int) $current['invalidated_at'] : 0;

			update_option(
				self::PURCHASES_LAST_FETCHED_OPTION,
				array(
					'data'           => $purchases,
					// An answer that predates an invalidation must not count as fresh.
					'fetched_at'     => $invalidated_at >= $started_at ? 0 : time(),
					'blog_id'        => $site_id,
					'invalidated_at' => $invalidated_at,
				),
				false
			);
		}

		return self::remember_purchases( $purchases );
	}

	/**
	 * Keep purchases in the in-process memo, so the rest of this request reuses them.
	 *
	 * @param mixed $purchases The purchases.
	 * @return mixed The same purchases.
	 */
	private static function remember_purchases( $purchases ) {
		self::$site_purchases         = $purchases;
		self::$site_purchases_expires = time() + self::MY_JETPACK_PURCHASES_CACHE_DURATION;
		return $purchases;
	}

	/**
	 * Gets the purchases last stored for this site.
	 *
	 * @return array|null The `data` and `fetched_at`, or null when none are stored for the site as connected now.
	 */
	private static function get_stored_purchases() {
		$stored = get_option( self::PURCHASES_LAST_FETCHED_OPTION );
		if ( ! is_array( $stored ) || ! isset( $stored['data'] ) || ! isset( $stored['fetched_at'] ) || ! isset( $stored['blog_id'] ) ) {
			return null;
		}

		if ( (int) $stored['blog_id'] !== (int) Jetpack_Options::get_option( 'id' ) ) {
			return null;
		}

		return array(
			'data'       => $stored['data'],
			'fetched_at' => (int) $stored['fetched_at'],
		);
	}

	/**
	 * Take the lock for refreshing the stored purchases.
	 *
	 * @return string|null The lock's value, to release it with, or null when another request holds it.
	 */
	private static function acquire_purchases_refresh_lock() {
		$now = time();
		// The time it was taken, then digits that tell this request's lock from any other.
		$value = sprintf( '%d.%09d', $now, wp_rand( 0, 999999999 ) );

		// An atomic add in the shared cache needs no SQL, and stays off the options rows that cache fronts.
		if ( wp_using_ext_object_cache() ) {
			return wp_cache_add( self::PURCHASES_REFRESH_LOCK_NAME, $value, self::PURCHASES_REFRESH_LOCK_GROUP, self::PURCHASES_REFRESH_LOCK_EXPIRES_AFTER ) ? $value : null;
		}

		global $wpdb;

		// INSERT IGNORE adds the row only when there is none, as WP_Upgrader::create_lock() does.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The Options API cannot add a row only when it is missing.
		$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::PURCHASES_REFRESH_LOCK_NAME, $value ) );

		if ( false === $taken ) {
			// A database error, not a lock held elsewhere: refresh rather than serve old purchases indefinitely.
			return $value;
		}

		if ( ! $taken ) {
			// Take over a lock that a request left behind without releasing it.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See above.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value + 0 < %d", $value, self::PURCHASES_REFRESH_LOCK_NAME, $now - self::PURCHASES_REFRESH_LOCK_EXPIRES_AFTER ) );
		}

		return $taken ? $value : null;
	}

	/**
	 * Release the lock for refreshing the stored purchases.
	 *
	 * @param string $lock The value acquire_purchases_refresh_lock() returned.
	 * @return void
	 */
	private static function release_purchases_refresh_lock( $lock ) {
		// Matching the value leaves the lock alone when another request has since taken it over.
		if ( wp_using_ext_object_cache() ) {
			if ( wp_cache_get( self::PURCHASES_REFRESH_LOCK_NAME, self::PURCHASES_REFRESH_LOCK_GROUP, true ) === $lock ) {
				wp_cache_delete( self::PURCHASES_REFRESH_LOCK_NAME, self::PURCHASES_REFRESH_LOCK_GROUP );
			}
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The lock row is not written through the Options API.
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => self::PURCHASES_REFRESH_LOCK_NAME,
				'option_value' => $lock,
			)
		);
	}

	/**
	 * Hook the events that change the site's purchases or the connection they belong to.
	 *
	 * Initializer::init() calls this before its gate, since these options can change in requests where My Jetpack is off.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public static function register_purchases_cache_invalidation() {
		if ( ( new Host() )->is_wpcom_simple() ) {
			return;
		}

		// Plan and product changes rewrite these options.
		foreach ( array( 'jetpack_active_plan', 'jetpack_site_products' ) as $option ) {
			add_action( "add_option_{$option}", array( __CLASS__, 'expire_stored_purchases' ), 10, 0 );
			add_action( "update_option_{$option}", array( __CLASS__, 'expire_stored_purchases' ), 10, 0 );
		}

		// Stored purchases belong to the site as connected, and must not answer for it registered again.
		add_action( 'jetpack_site_registered', array( __CLASS__, 'reset_purchases_cache' ), 10, 0 );
		add_action( 'jetpack_site_disconnected', array( __CLASS__, 'reset_purchases_cache' ), 10, 0 );
	}

	/**
	 * Mark the stored purchases stale, so the next lookup past the 5-second cache refreshes them.
	 *
	 * Also records when, so a refresh already in flight does not store its older answer as fresh.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public static function expire_stored_purchases() {
		$stored = get_option( self::PURCHASES_LAST_FETCHED_OPTION );
		$stored = is_array( $stored ) ? $stored : array();

		$stored['fetched_at']     = 0;
		$stored['invalidated_at'] = time();
		update_option( self::PURCHASES_LAST_FETCHED_OPTION, $stored, false );
	}

	/**
	 * Gets the site's currently active "plan" (bundle).
	 *
	 * @param bool $reload  Whether to refresh data from wpcom or not.
	 * @return array
	 */
	public static function get_site_current_plan( $reload = false ) {
		static $reloaded_already = false;

		// The page render and the REST requests it fires all reload, so share one refresh between them.
		if ( $reload && ! $reloaded_already ) {
			// Without a site ID nothing can refresh, so don't start the window until one exists.
			if ( ! get_transient( self::MY_JETPACK_PLAN_REFRESHED_TRANSIENT_KEY ) && Connection_Manager::get_site_id( true ) ) {
				Current_Plan::refresh_from_wpcom();
				set_transient( self::MY_JETPACK_PLAN_REFRESHED_TRANSIENT_KEY, 1, self::MY_JETPACK_PLAN_REFRESH_CACHE_DURATION );
			}
			$reloaded_already = true;
		}

		return Current_Plan::get();
	}

	/**
	 * Reset the request failures to retry the API requests.
	 *
	 * @return void
	 */
	public static function reset_request_failures() {
		static::$wpcom_request_failures = array();
	}

	/**
	 * Forget the cached site purchases — the in-process memo, the failure back-off, the
	 * transient and the stored purchases — so the next call asks WPCOM again.
	 *
	 * @return void
	 */
	public static function reset_purchases_cache() {
		self::$site_purchases         = null;
		self::$site_purchases_expires = 0;
		unset( static::$wpcom_request_failures[ self::PURCHASES_REQUEST_LABEL ] );
		delete_transient( self::MY_JETPACK_PURCHASES_TRANSIENT_KEY );
		delete_transient( self::PURCHASES_BACKOFF_TRANSIENT_KEY );
		delete_option( self::PURCHASES_LAST_FETCHED_OPTION );
	}

	/**
	 * Record the request failure to prevent repeated requests.
	 *
	 * @param string   $request_label The request label.
	 * @param WP_Error $error The error.
	 *
	 * @return void
	 */
	private static function set_request_failure( $request_label, WP_Error $error ) {
		static::$wpcom_request_failures[ $request_label ] = array(
			'error'   => $error,
			'expires' => time() + self::WPCOM_REQUEST_FAILURE_CACHE_DURATION,
		);
	}

	/**
	 * Get the pre-saved request failure if exists.
	 *
	 * @param string $request_label The request label.
	 *
	 * @return null|WP_Error
	 */
	private static function get_request_failure( $request_label ) {
		if ( ! isset( static::$wpcom_request_failures[ $request_label ] ) ) {
			return null;
		}

		// Expire rather than answer for the life of the process, which can outlast the outage.
		if ( time() >= static::$wpcom_request_failures[ $request_label ]['expires'] ) {
			unset( static::$wpcom_request_failures[ $request_label ] );
			return null;
		}

		return static::$wpcom_request_failures[ $request_label ]['error'];
	}
}
