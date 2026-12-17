<?php

namespace Automattic\Jetpack_Boost\Lib;

use Automattic\Jetpack\Boost_Core\Lib\Boost_API;
use Automattic\Jetpack\Boost_Core\Lib\Transient;
use Automattic\Jetpack\My_Jetpack\Product;
use Automattic\Jetpack_Boost\Data_Sync\Modules_State_Entry;
use Automattic\Jetpack_Boost\Modules\Module;
use Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS\Cloud_CSS;

class Premium_Features {

	const CLOUD_CSS             = 'cloud-critical-css';
	const PERFORMANCE_HISTORY   = 'performance-history';
	const IMAGE_CDN_LIAR        = 'image-cdn-liar';
	const IMAGE_CDN_QUALITY     = 'image-cdn-quality';
	const PRIORITY_SUPPORT      = 'support';
	const PAGE_CACHE            = 'page-cache';
	const CORNERSTONE_TEN_PAGES = 'cornerstone-10-pages';

	private const ALL_FEATURES = array(
		self::CLOUD_CSS,
		self::IMAGE_CDN_LIAR,
		self::IMAGE_CDN_QUALITY,
		self::PERFORMANCE_HISTORY,
		self::PRIORITY_SUPPORT,
		self::CORNERSTONE_TEN_PAGES,
	);

	const TRANSIENT_KEY              = 'premium_features';
	const CLOUD_CSS_BASELINE_OPTION  = 'jetpack_boost_cloud_css_plan_baseline';
	const CLOUD_CSS_ACTIVATED_OPTION = 'jetpack_boost_cloud_css_plan_activated';

	/**
	 * Unfiltered features fetched in this request, by site ID.
	 *
	 * @var array<int, string[]>
	 */
	private static $request_features = array();

	/**
	 * Record a verified plan baseline when the site connects, without activating Cloud CSS.
	 *
	 * @since 4.8.2
	 */
	public static function record_cloud_css_baseline() {
		if ( false !== get_option( self::CLOUD_CSS_BASELINE_OPTION ) ) {
			return;
		}
		self::clear_cache();
		$verified = null;
		$features = self::get_features( $verified );
		if ( $verified ) {
			self::remember_cloud_css_baseline( $features );
		}
	}

	private static function has_cloud_css_choice() {
		return null !== get_option( Status::get_option_name( Cloud_CSS::get_slug() ), null );
	}

	private static function remember_cloud_css_baseline( $features ) {
		// A stored Cloud CSS choice survives a plan that lapsed before the first observation.
		$baseline = self::has_cloud_css_choice() || in_array( self::CLOUD_CSS, $features, true ) ? 'premium' : 'free';
		add_option( self::CLOUD_CSS_BASELINE_OPTION, $baseline, '', false );
	}

	/**
	 * Enable Cloud CSS once when an observed free site gains the feature and has no saved Cloud CSS choice.
	 *
	 * @since 4.8.2
	 *
	 * @param bool $cache_confirmed Whether is_cache_confirmed() vouched for the cached features, so they count as fetched.
	 */
	public static function enable_cloud_css_after_upgrade( $cache_confirmed = false ) {
		$verified = null;
		$features = self::get_features( $verified );
		if ( ! $verified && ! $cache_confirmed ) {
			return;
		}
		$has_cloud_css = in_array( self::CLOUD_CSS, $features, true );

		self::remember_cloud_css_baseline( $features );
		if ( ! $has_cloud_css || 'free' !== get_option( self::CLOUD_CSS_BASELINE_OPTION ) ) {
			return;
		}
		if ( self::has_cloud_css_choice() ) {
			return;
		}
		if ( ! ( new Module( new Cloud_CSS() ) )->is_available() ) {
			return;
		}

		// Claim the upgrade before activation can re-enter feature checks or another request can run it.
		if ( ! add_option( self::CLOUD_CSS_ACTIVATED_OPTION, true, '', false ) ) {
			return;
		}

		$entry = new Modules_State_Entry( array( Cloud_CSS::class ) );
		$entry->set( array( Cloud_CSS::get_slug() => array( 'active' => true ) ) );
	}

	public static function has_feature( $feature ) {
		$features = self::get_features();

		if ( is_array( $features ) ) {
			return in_array( $feature, $features, true );
		}
		return false;
	}

	/**
	 * Get features and report whether a valid response was fetched in this call.
	 *
	 * @param bool|null $verified Receives whether a valid unfiltered response was fetched in this call.
	 * @return string[]
	 */
	public static function get_features( &$verified = null ) {
		$available_features = Transient::get( self::TRANSIENT_KEY, false );
		$verified           = false;
		$site_id            = get_current_blog_id();

		if ( ! is_array( $available_features ) ) {
			// A concurrent cache write can leave this request seeing a cache miss after it fetches.
			$available_features = self::$request_features[ $site_id ] ?? false;
		}

		if ( ! is_array( $available_features ) ) {
			$available_features = Boost_API::get( 'features' );
			$verified           = is_array( $available_features );
			if ( ! $verified ) {
				$available_features = array();
			}
			self::$request_features[ $site_id ] = $available_features;
			Transient::set( self::TRANSIENT_KEY, $available_features, $verified ? 3 * DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		}

		$features = array();
		// Prepare a list of features after applying jetpack_boost_has_feature_* filter for each feature.
		foreach ( self::ALL_FEATURES as $feature ) {
			/**
			 * Filter the availability of a feature
			 *
			 * @param bool $has_feature if the feature is available
			 *
			 * @since   1.0.0
			 */
			if ( apply_filters( "jetpack_boost_has_feature_{$feature}", in_array( $feature, $available_features, true ) ) ) {
				$features[] = $feature;
			}
		}

		return $features;
	}

	/**
	 * Whether the cached features match the site features My Jetpack fetches for the same page.
	 *
	 * A mismatch, or no answer from My Jetpack, means the cache needs a fresh fetch. My Jetpack keeps
	 * its answer for 15 seconds, so a plan change can take that long to show.
	 *
	 * @since 4.10.0
	 *
	 * @return bool
	 */
	public static function is_cache_confirmed() {
		return true === self::compare_cache_with_site_features();
	}

	/**
	 * Refetch the cached features when My Jetpack reports different ones, keeping the cache if either lookup fails.
	 *
	 * A menu hover in another Jetpack dashboard runs this too, so a failed lookup must not make a paid site look free.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public static function refresh_if_contradicted() {
		if ( false !== self::compare_cache_with_site_features() ) {
			return;
		}

		$features = Boost_API::get( 'features' );
		if ( ! is_array( $features ) ) {
			return;
		}

		self::$request_features[ get_current_blog_id() ] = $features;
		Transient::set( self::TRANSIENT_KEY, $features, 3 * DAY_IN_SECONDS );
	}

	/**
	 * Compare the cached features, except priority support, with the site features My Jetpack fetches.
	 *
	 * @return bool|null True when they match, false when they differ, null when there is no cache, no connection or no answer from My Jetpack.
	 */
	private static function compare_cache_with_site_features() {
		$cached = Transient::get( self::TRANSIENT_KEY, false );
		if ( ! is_array( $cached ) || ! is_callable( array( Product::class, 'get_site_features_from_wpcom' ) ) || ! ( new Connection() )->is_connected() ) {
			return null;
		}

		$site_features = Product::get_site_features_from_wpcom();
		if ( ! is_array( $site_features ) || ! isset( $site_features['active'] ) || ! is_array( $site_features['active'] ) ) {
			return null;
		}

		// My Jetpack's site features do not list priority support, so a plan that includes it would never match and would refetch on each check.
		$compared = array_diff( array_unique( array_merge( self::ALL_FEATURES, $cached ) ), array( self::PRIORITY_SUPPORT ) );
		foreach ( $compared as $feature ) {
			if ( in_array( $feature, $cached, true ) !== in_array( $feature, $site_features['active'], true ) ) {
				return false;
			}
		}

		return true;
	}

	public static function has_any() {
		return count( self::get_features() ) > 0;
	}

	public static function clear_cache() {
		unset( self::$request_features[ get_current_blog_id() ] );
		Transient::delete( self::TRANSIENT_KEY );
	}
}
