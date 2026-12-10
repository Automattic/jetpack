<?php
/**
 * THIS FILE EXISTS VERBATIM IN WPCOM AND WPCOMSH.
 *
 * DANGER DANGER DANGER!!!
 * If you make any changes to this file you must MANUALLY update this file in both WPCOM and WPCOMSH.
 *
 * This file provides WPCOM_Features class wrapper functions that make checking for a specific feature easy and uniform
 * across WPCOM and WPCOMSH.
 *
 * @package WPCOM_Features
 */

/**
 * Load `WPCOM_Features` class.
 */
require_once __DIR__ . '/class-wpcom-features.php';
require_once __DIR__ . '/class-wpcom-site-purchase.php';

/**
 * Internal function to retrieve the current WP.com blog ID depending on the environment.
 *
 * @return int The current blog ID.
 */
function _wpcom_get_current_blog_id() {
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return get_current_blog_id();
	}

	/*
	 * Atomic sites have the WP.com blog ID stored as a Jetpack option. `Jetpack_Options` reads it
	 * from the platform's external storage first, then from the `jetpack_options` row. The row
	 * alone is not enough: after a site migration, the row comes from the source site's database
	 * and has no `id`. get_wpcom_blog_id() in jetpack-mu-wpcom returns this value too.
	 */
	if ( class_exists( 'Jetpack_Options' ) ) {
		$blog_id = (int) Jetpack_Options::get_option( 'id' );
		if ( $blog_id > 0 ) {
			return $blog_id;
		}
	}

	// Read the row directly, so that this works when Jetpack is not loaded.
	$jetpack_options = get_option( 'jetpack_options' );
	if ( is_array( $jetpack_options ) && isset( $jetpack_options['id'] ) ) {
		return (int) $jetpack_options['id'];
	}

	return get_current_blog_id();
}

/**
 * Whether a given feature is available to the current (or specified) site.
 *
 * This function pulls the purchases for a given site and uses WPCOM_Features to check if any of those purchases
 * include the requested $feature.
 *
 * @param string $feature A singular feature.
 * @param int    $blog_id Optional. Blog ID. Defaults to current blog.
 *
 * @return bool Does the site have the feature?
 */
function wpcom_site_has_feature( $feature, $blog_id = 0 ) {
	if ( ! $blog_id ) {
		$blog_id = _wpcom_get_current_blog_id();
	}

	$blog = null;
	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		$site_type = 'wpcom';
	} else {
		$blog      = get_blog_details( $blog_id, false );
		$site_type = is_blog_wpcom( $blog ) || is_blog_atomic( $blog ) ? 'wpcom' : 'jetpack';
	}

	// A8C override for certain sites.
	if ( $feature === WPCOM_Features::ADVANCED_SEO && in_array( $blog_id, WPCOM_FEATURES::A8C_SITES_WITH_ADDITIONAL_SEO_FEATURES, true ) ) {
		return true;
	}

	/*
	 * A8C override for internal P2s
	 */
	if ( $feature === WPCOM_Features::AI_ASSISTANT && ( function_exists( 'wpcom_is_automattic_p2_site' ) && wpcom_is_automattic_p2_site( $blog_id ) ) ) {
		return true;
	}

	/*
	 * A8C override for wp.org sites to enable JP search
	 */
	if ( $feature === WPCOM_Features::CLASSIC_SEARCH && ( function_exists( 'wpcom_is_wporg_jp_index' ) && wpcom_is_wporg_jp_index( $blog_id ) ) ) {
		return true;
	}

	/*
	 * Sites carrying the 'wordads-free-access' sticker have WordAds regardless of plan.
	 * The wpcom features list honours that sticker separately, but Jetpack gates module
	 * activation through its plan check, which defers here, so without this the sticker
	 * has no effect on Atomic.
	 */
	if ( in_array( $feature, array( WPCOM_Features::WORDADS, WPCOM_Features::WORDADS_JETPACK ), true ) ) {
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC && function_exists( 'wpcomsh_is_site_sticker_active' ) ) {
			if ( wpcomsh_is_site_sticker_active( 'wordads-free-access' ) ) {
				return true;
			}
		} elseif ( function_exists( 'has_blog_sticker' ) && has_blog_sticker( 'wordads-free-access', $blog_id ) ) {
			return true;
		}
	}

	$purchases = wpcom_get_site_purchases( $blog_id );

	if ( isset( $blog->registered ) ) {
		WPCOM_Features::add_free_plan_purchase( $purchases, $site_type, $blog->registered );
	}

	return WPCOM_Features::has_feature( $feature, $purchases, $site_type, $blog_id );
}

/**
 * Find out if the site can upload video files.
 *
 * This checks if the site has either VideoPress or the general video upload capability.
 * Sites with the UPLOAD_VIDEO_FILES feature can upload videos even without VideoPress
 * (e.g. Premium plans with the gating-business-q1 sticker).
 *
 * @param int $blog_id Blog ID. Defaults to the current blog ID if none is passed.
 * @return bool Whether the site can upload video files.
 */
function wpcom_site_can_upload_videos( $blog_id = 0 ) {
	if ( ! $blog_id ) {
		$blog_id = _wpcom_get_current_blog_id();
	}

	// VideoPress includes video upload capability.
	// On WPCOM, use wpcom_site_has_videopress() to respect the filter.
	// On WPCOMSH/Atomic, that function doesn't exist so use direct feature check.
	if ( function_exists( 'wpcom_site_has_videopress' ) ) {
		if ( wpcom_site_has_videopress( $blog_id ) ) {
			return true;
		}
	} elseif ( wpcom_site_has_feature( WPCOM_Features::VIDEOPRESS, $blog_id ) ) {
		return true;
	}

	// Check for the general video upload feature (Premium+ plans with gating-business-q1 sticker).
	if ( wpcom_site_has_feature( WPCOM_Features::UPLOAD_VIDEO_FILES, $blog_id ) ) {
		return true;
	}

	/**
	 * Filters whether the site can upload video files.
	 *
	 * @param bool $can_upload_videos Whether the site can upload video files.
	 * @param int  $blog_id Blog ID.
	 */
	return apply_filters( 'wpcom_site_can_upload_videos', false, $blog_id );
}

/**
 * Returns a list of purchased products.
 *
 * This function checks if we're on an Atomic (WPCOMSH) or Simple (WPCOM) site, and pulls the purchases for that current
 * site.
 *
 * @throws Error If $blog_id !== current_blog_id on Atomic sites.
 *
 * @param int $blog_id Optional. Blog ID. Defaults to current blog.
 *
 * @return array An array of WPCOM_Site_Purchase objects.
 */
function wpcom_get_site_purchases( $blog_id = 0 ) {
	if ( ! $blog_id ) {
		$blog_id = _wpcom_get_current_blog_id();
	}

	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		/*
		 * The local blog ID can only mean this site. An older jetpack-mu-wpcom reads only the
		 * `jetpack_options` row, which can lack the ID after a site migration, and then passes it.
		 */
		if ( get_current_blog_id() === (int) $blog_id ) {
			$blog_id = _wpcom_get_current_blog_id();
		}

		if ( _wpcom_get_current_blog_id() !== $blog_id ) {
			throw new Error(
				'Atomic sites do not support looking up features for sites other than the current site.'
			);
		}

		// Atomic site (WPCOMSH) purchases are stored in Atomic Persistent Data as a JSON encoded string.
		$persistent_data = wpcomsh_get_atomic_persistent_data();

		if ( ! $persistent_data->WPCOM_PURCHASES ) { // phpcs:ignore WordPress.NamingConventions
			return array();
		}

		// An entry that is not an object cannot be a purchase. Skipping keeps a payload of the
		// wrong shape a degraded answer rather than a fatal on a near-universal code path.
		$entries = array_filter( (array) json_decode( $persistent_data->WPCOM_PURCHASES ), 'is_object' ); // phpcs:ignore WordPress.NamingConventions

		$purchases = array_map(
			static fn ( $entry ) => WPCOM_Site_Purchase::from_synced_payload( $entry, $blog_id ),
			array_values( $entries )
		);

	} else {
		// Allow overriding the blog ID for feature checks.
		$purchase_blog_id = apply_filters( 'wpcom_site_has_feature_blog_id', $blog_id );
		$rows             = _wpcom_features_get_simple_site_purchases( $purchase_blog_id );

		// Callers check whether the lookup finished using the blog ID they requested.
		if ( empty( $rows ) && (int) $blog_id !== (int) $purchase_blog_id
			&& apply_filters( 'wpcom_simple_skip_purchase_lookup', false, $purchase_blog_id )
			&& ! apply_filters( 'wpcom_simple_skip_purchase_lookup', false, $blog_id ) ) {
			_wpcom_features_skip_purchase_lookup_for_request( $blog_id );
		}

		$purchases = array_map(
			static fn ( $row ) => WPCOM_Site_Purchase::from_store_row( $row, $purchase_blog_id ),
			$rows
		);
	}

	return $purchases;
}

/**
 * Force a direct store DB query for $blog_id, return fresh purchases array.
 *
 * This is code that used to be in _wpcom_features_get_simple_site_purchases(), but
 * this function allows access to the query without the lock / fallback / caching.
 *
 * @param int $blog_id The blog whose purchases to read.
 * @return array
 */
function wpcom_features_get_simple_site_purchases_force_db( $blog_id ) {
	global $wpdb;

	// The function will return an empty array if we're running in an Atomic context.
	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		if ( function_exists( '_doing_it_wrong' ) ) {
			_doing_it_wrong(
				__FUNCTION__,
				'Support for this function is only available in contexts where the WordPress.com Store databases are available.',
				false // No version.
			);
		}
		return array();
	}

	if ( ! $blog_id ) {
		$blog_id = _wpcom_get_current_blog_id();
	}

	// Get $purchases with a direct SQL query.
	// We are intentionally NOT using the Purchases API as this code needs to be runnable
	// in some contexts where the billing code-base is not available.
	// See pdqkMK-18D-p2 for more discussion and context.

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$purchases = $wpdb->get_results(
		$wpdb->prepare(
			"
					SELECT
					    product.product_slug,
					    product.product_id,
					    product.billing_product_id,
					    product.product_type,
					    subscription.subscribed_date,
					    subscription.expiry AS 'expiry_date',
						subscription.id AS subscription_id,
					    subscription.auto_renew AS user_allows_auto_renew
					FROM `$wpdb->store_subscriptions` AS subscription
					LEFT JOIN `$wpdb->store_products` AS product ON subscription.product_id = product.product_id
					WHERE
						subscription.blog_id = %d
						AND subscription.active = 1
					ORDER BY subscription.id DESC
					",
			$blog_id
		)
	);
	if ( ! is_array( $purchases ) || ! empty( $wpdb->last_error ) ) {
		return array();
	}

	static $billing_product_data = array();

	$billing_product_ids          = array_unique( wp_list_pluck( $purchases, 'billing_product_id' ) );
	$billing_product_ids_to_query = array_diff( $billing_product_ids, array_keys( $billing_product_data ) );
	if ( ! empty( $billing_product_ids_to_query ) ) {
		// We need to query the billing_products table via a separate query.

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$billing_products = $wpdb->get_results(
			"
					SELECT
						product_id,
						product_slug
					FROM
						`$wpdb->billing_products`
					WHERE
						" . $wpdb->build_IN_condition( 'product_id', $billing_product_ids_to_query, '%d' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		foreach ( $billing_products as $billing_product ) {
			$billing_product_data[ $billing_product->product_id ] = $billing_product->product_slug;
		}
	}

	// Format the dates to match WPCOMSH data.
	foreach ( $purchases as $purchase ) {
		$purchase->billing_product_slug   = $billing_product_data[ $purchase->billing_product_id ] ?? '';
		$purchase->subscribed_date        = wpcom_datetime_to_iso8601( $purchase->subscribed_date );
		$purchase->expiry_date            = wpcom_datetime_to_iso8601( $purchase->expiry_date );
		$purchase->user_allows_auto_renew = ! empty( $purchase->user_allows_auto_renew );
		// Ensure we remove billing_product_id from the purchase data.
		unset( $purchase->billing_product_id );
	}

	return $purchases;
}

/**
 * Makes `wpcom_simple_skip_purchase_lookup` skip $blog_id for the rest of this request.
 *
 * @param int $blog_id The blog ID to skip.
 */
function _wpcom_features_skip_purchase_lookup_for_request( $blog_id ) {
	$target_blog_id = (int) $blog_id;
	add_filter(
		'wpcom_simple_skip_purchase_lookup',
		function ( $skip, $checked_blog_id ) use ( $target_blog_id ) {
			if ( is_numeric( $checked_blog_id ) && (int) $checked_blog_id === $target_blog_id ) {
				return true; // Skip purchases lookup
			}
			return $skip;
		},
		10,
		2
	);
}

/**
 * INTERNAL function to fetch purchases for a WPCOM Simple site.
 * The function will return an empty array if we're running in an Atomic context.
 *
 * @param int $blog_id The blog ID to fetch purchases for.
 * @return array The currently active purchases on the site.
 */
function _wpcom_features_get_simple_site_purchases( $blog_id ) {
	global $wpdb;

	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		// Make _super_ sure the function is available.
		if ( function_exists( '_doing_it_wrong' ) ) {
			_doing_it_wrong(
				__FUNCTION__,
				'Support for this function is only in available in contexts where the WordPress.com Store databases are available.',
				false // No version.
			);
		}

		return array();
	}

	if ( ! $blog_id ) {
		$blog_id = _wpcom_get_current_blog_id();
	}

	// Optional skip, used for suspended/spam/deleted sites.
	$skip_purchase_lookup = apply_filters( 'wpcom_simple_skip_purchase_lookup', false, $blog_id );
	if ( $skip_purchase_lookup ) {
		return array();
	}

	// 'site_purchases' belong to $global_groups in ./wp-content/object-cache.php
	$wp_cache_group = 'site_purchases';
	$wp_cache_found = false;

	// The DB table is included in $wp_cache_key to avoid cache pollution between the production and test store.
	$wp_cache_key = "$blog_id-{$wpdb->store_subscriptions}";

	// Older writers also cached [] on DB errors. Rebuild those entries before trusting them.
	$purchases = wp_cache_get( $wp_cache_key, $wp_cache_group, false, $wp_cache_found );

	if ( false !== $wp_cache_found && array() !== $purchases ) {
		return (array) $purchases;
	}

	$lock_key   = "{$wp_cache_key}_building";
	$lock_found = false;
	// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
	$lock = wp_cache_get( $lock_key, $wp_cache_group, false, $lock_found );
	if ( $lock_found ) {
		// Another request is already rebuilding the purchases cache.
		// Let's try 2 short sleeps of 200ms to see if that finishes, and if not,
		// return an empty set of purchases. The DB must be backed up and we don't
		// want to contribute to the problem.
		$attempts = 2;
		while ( $attempts > 0 ) {
			// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			$lock = wp_cache_get( $lock_key, $wp_cache_group, true /* force remote recheck */, $lock_found );
			if ( ! $lock_found ) {
				// The lock is no longer in cache, so we can break out of the loop.
				break;
			}
			// Sleep 200ms
			usleep( 200000 );
			--$attempts;
		}

		// Has the first request has populated the cache?
		$purchases = wp_cache_get( $wp_cache_key, $wp_cache_group, true /* force remote recheck */, $wp_cache_found );
		if ( false !== $wp_cache_found && array() !== $purchases ) {
			return (array) $purchases;
		}

		// It's still not there, return [] as a fallback;
		// Also let future checks for this blog for the life of this request fail
		_wpcom_features_skip_purchase_lookup_for_request( $blog_id );
		return array();
	}

	// Let other requests know that we are rebuilding purchases, to stop multiples of the same
	// request from stacking up.
	wp_cache_set( $lock_key, true, $wp_cache_group, 30 ); // (30 second TTL)

	try {
		/**
		 * Direct DB fetch this function with no locks or caching.
		 */
		$purchases = wpcom_features_get_simple_site_purchases_force_db( $blog_id );

		// A failed store_subscriptions read returns [] with $wpdb->last_error set; don't cache it as "no purchases".
		if ( empty( $purchases ) && ! empty( $wpdb->last_error ) ) {
			_wpcom_features_skip_purchase_lookup_for_request( $blog_id );
			return array();
		}

		/*
		* Cache the $purchases for 6-8 hours. Otherwise, the cache is invalidated when a purchase is made, using:
		* add_action( 'subscription_changed', 'clear_wp_cache_site_purchases', 10, 1 );
		* and
		* add_action( 'wpcom_site_purchases_cleared', 'clear_wp_cache_site_purchases', 10, 1 );
		* Found in ./wp-content/mu-plugins/wpcom-features.php
		*/
		// An empty object marks a successful empty read. Older readers also cast it to an empty array.
		$cache_value = array() === $purchases ? new stdClass() : $purchases;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand
		wp_cache_set( $wp_cache_key, $cache_value, $wp_cache_group, ( 6 * HOUR_IN_SECONDS ) + mt_rand( 1, 2 * 60 * MINUTE_IN_SECONDS ) );
	} finally {
		wp_cache_delete( $lock_key, $wp_cache_group ); // Release the lock telling other requests we are building purchases.
	}

	return $purchases;
}

/**
 * Parse and format a date string to ISO8601, but fall back to $default if the string is bad or '0000-00-00'.
 *
 * @param string $date A string representing a datetime that we wish to format to ISO8601.
 * @param string $default Use this datetime if $date errors. Useful for predictable unit testing. Defaults to 'now'.
 *
 * @return string A date string in ISO8601 format.
 */
function wpcom_datetime_to_iso8601( $date, $default = 'now' ) {
	/*
	 * Datetimes containing '0000-00-00' convert to '-001-11-30T00:00:00+00:00' which is not useful, so set it or
	 * empty $date to $default.
	 */
	if ( empty( $date ) || false !== strpos( $date, '0000-00-00' ) ) {
		$date = $default;
	}

	try {
		return ( new DateTime( $date ) )->format( 'c' );
	} catch ( Exception $e ) {
		return ( new DateTime( $default ) )->format( 'c' );
	}
}

/**
 * Checks whether the given product contains the passed feature.
 *
 * This function converts atomic supported plan slugs and other product aliases to product objects. It then uses
 * WPCOM_Features to check if product include the requested $feature.
 *
 * Do not pass a Store_Subscription to this function. For that case, use wpcom_purchase_has_feature().
 *
 * @param string|int|Store_Product $product A Store_Product object, a product slug, or ID.
 * @param string                   $feature The name of the feature to check.
 *
 * @return bool
 */
function wpcom_product_has_feature( $product, $feature ) {
	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		_doing_it_wrong(
			__FUNCTION__,
			'Support for this function is only in available in contexts where the store products database is available.',
			'' // No version.
		);
		return false;
	}

	$purchase = _convert_product_to_purchase( $product );
	if ( ! $purchase ) {
		return false;
	}

	return wpcom_purchase_has_feature( $purchase, $feature );
}

/**
 * Checks whether the given purchase (Store_Subscription) contains the passed feature.
 *
 * This function is similar to `wpcom_product_has_feature` with the difference that this function can check for legacy
 * features because purchases contain a `subscribed_date` field whereas products do not.
 *
 * Do not pass a Store_Product to this function. For that case, use wpcom_product_has_feature().
 *
 * @param Store_Subscription|object $purchase A Store_Subscription object or purchase serialized object.
 * @param string                    $feature The name of the feature to check.
 *
 * @return bool
 */
function wpcom_purchase_has_feature( $purchase, $feature ) {
	if ( $purchase instanceof Store_Subscription ) {
		/**
		 * We retrieve the product_slug and product_type directly from the Store_Product_List
		 * cache instead of relying on the internals of Store_Subscription to retrieve it.
		 *
		 * The issue is that simply "->product_slug" or "->product_type" can call a custom __get(),
		 * which can issue SQL queries that take > 10ms for information is not needed. This assignment
		 * grabs the value directly from the cached store_products data avoiding any unnecessary queries.
		 */
		$product = Store_Product_List::get_from_cache()[ $purchase->product_id ];

		$purchase = (object) array(
			'product_slug'    => $product['product_slug'],
			'product_id'      => (string) $purchase->product_id,
			'product_type'    => $product['product_type'],
			'subscribed_date' => wpcom_datetime_to_iso8601( $purchase->subscribed_date ),
			'expiry_date'     => wpcom_datetime_to_iso8601( $purchase->expiry ),
		);
	}

	return WPCOM_Features::has_feature( $feature, array( $purchase ) );
}

/**
 * Returns a list of features that are associated with the passed product.
 *
 * @param string|int|Store_Product $product A Store_Product object, a product slug, or ID.
 *
 * @return string[]
 */
function wpcom_get_product_features( $product ) {
	if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
		_doing_it_wrong(
			__FUNCTION__,
			'Support for this function is only in available in contexts where the store products database is available.',
			'' // No version.
		);
		return array();
	}
	// @codeCoverageIgnoreStart
	$purchase = _convert_product_to_purchase( $product );
	if ( ! $purchase ) {
		return array();
	}

	$cache_group = 'site_purchases';
	$cache_found = false;

	/*
	Adjust the cache key to include site legacy/gating_2026 status. Applying it to all plans
	 * and not just Personal/Premium to make it future-proof and avoid issue like
	 * WPCOM_Store::get_wpcom_personal_plans() not returning the Personal trial plan.
	 *
	 * The cohort is not the only per-site input: `required_sticker` branches read stickers too, and
	 * `site_purchases` is a global cache group. WPCOM_Features builds the whole suffix because it
	 * owns the map that decides what varies.
	 *
	 * method_exists() covers the deploy window, when this file can land before the class does. The
	 * class that lacks the method still carries the pre-2026 map, which varies only on
	 * `gating-business-q1`, so the fallback keys on that rather than dropping the cohort from the
	 * key entirely -- an empty suffix would let two Personal/Premium sites in different cohorts
	 * share one entry. Drop the guard once the class change is fully deployed.
	 */
	$blog_id_for_gating = _wpcom_get_current_blog_id();
	if ( method_exists( 'WPCOM_Features', 'get_site_gating_cache_suffix' ) ) {
		$gating_cache_suffix = WPCOM_Features::get_site_gating_cache_suffix( $blog_id_for_gating );
	} elseif ( function_exists( 'has_blog_sticker' ) && has_blog_sticker( 'gating-business-q1', $blog_id_for_gating ) ) {
		$gating_cache_suffix = '_gatingbq1';
	} else {
		$gating_cache_suffix = '';
	}

	$cache_key = $purchase->product_slug
		. $gating_cache_suffix
		. filemtime( __DIR__ . '/class-wpcom-features.php' );
	$features  = wp_cache_get( $cache_key, $cache_group, false, $cache_found );

	if ( false === $cache_found ) {
		$features = array();

		foreach ( WPCOM_Features::get_feature_slugs() as $feature ) {
			if ( wpcom_purchase_has_feature( $purchase, $feature ) ) {
				$features[] = $feature;
			}
		}

		wp_cache_set( $cache_key, $features, $cache_group, DAY_IN_SECONDS );
	}

	return $features;
	// @codeCoverageIgnoreEnd
}

/**
 * Converts a store product to a purchase object compatible with `WPCOM_Features::has_feature`.
 *
 * @param string|int|Store_Product $product A Store_Product object, a product slug, or ID.
 *
 * @return null|object
 */
function _convert_product_to_purchase( $product ) {
	if ( ! is_numeric( $product ) && ! is_string( $product ) && ! ( $product instanceof Store_Product ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			'The $purchase parameter should be of type string|int|Store_Product.',
			false // No version.
		);
		return null;
	}

	if ( is_string( $product ) && ! is_numeric( $product ) ) {
		require_once WP_CONTENT_DIR . '/admin-plugins/wpcom-billing/class.wpcom-billingdaddy.php';
		$product = WPCOM_Billingdaddy::store_product_slug_to_product_id( $product );
	}

	if ( is_numeric( $product ) ) {
		$product_cache = Store_Product_List::get_from_cache();
		if ( ! array_key_exists( $product, $product_cache ) ) {
			return null;
		}
		$product = (object) $product_cache[ $product ];
	}

	return (object) array(
		'product_slug'    => $product->product_slug,
		'product_id'      => (string) $product->product_id,
		'product_type'    => $product->product_type,
		'subscribed_date' => null,
		'expiry_date'     => null,
	);
}

/**
 * Checks whether the given feature exists in WordPress.com.
 *
 * @param string $feature The name of the feature to check.
 *
 * @return bool Whether the feature exists.
 */
function wpcom_feature_exists( $feature ) {
	return WPCOM_Features::feature_exists( $feature );
}
