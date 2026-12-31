<?php
/**
 * Sends Jetpack's upgrade and plan links on WordPress.com sites to WordPress.com's plans.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Constants;

/**
 * Answers the `jetpack_feature_upgrade` and `jetpack_my_jetpack_plan_urls` filters of My Jetpack and the Monetize page with WordPress.com's plans.
 */
class WPCOM_Feature_Upgrades {

	/**
	 * The hosting feature page behind each My Jetpack feature slug.
	 *
	 * @var array<string, class-string<WPCOM_Hosting_Feature_Page>>
	 */
	const PAGES = array(
		'backup'            => WPCOM_Backup::class,
		'protect-dashboard' => WPCOM_Scan::class,
	);

	/**
	 * The plan feature the upgrade flow filters on, for My Jetpack features without a hosting page.
	 *
	 * The flow offers the plans the site's WordPress.com feature map lists for a value, and reads Calypso's plan definitions for a value that map doesn't define.
	 *
	 * @var array<string, string>
	 */
	const PLAN_FEATURES = array(
		'google-analytics' => 'google-analytics',
		'jetpack-forms'    => 'field-file',
		'monetize'         => self::MONETIZE_PLAN_FEATURE,
		// Calypso lists no podcasting feature, and every plan above Personal grants it, so the flow offers them all.
		'podcast'          => '',
		'social'           => 'social-enhanced-publishing',
		'videopress'       => 'videopress',
	);

	/**
	 * My Jetpack features that WordPress.com sells on their own, outside its plans: the checkout product and its name.
	 *
	 * @var array<string, array{slug: string, name: string}>
	 */
	const PRODUCTS = array(
		'search' => array(
			'slug' => 'jetpack_search',
			'name' => 'Jetpack Search', // Product name, do not translate.
		),
	);

	/**
	 * My Jetpack features that WordPress.com sells neither in a plan nor on its own, so they get no upgrade.
	 *
	 * @var string[]
	 */
	const UNSOLD_FEATURES = array( 'crm' );

	/**
	 * The slug the Monetize page's upgrade links pass to `jetpack_feature_upgrade`.
	 *
	 * @var string
	 */
	const MONETIZE_SLUG = 'monetize-dashboard';

	/**
	 * The plan feature the flow filters Monetize's upgrade on: Calypso's plan lists name ads `wordads-instant`.
	 *
	 * @var string
	 */
	const MONETIZE_PLAN_FEATURE = 'wordads-instant';

	/**
	 * The `source` the plan upgrade flow passes on to checkout for My Jetpack's plan links, so purchases made from them can be attributed.
	 *
	 * @var string
	 */
	const SOURCE = 'my-jetpack';

	/**
	 * Plans with none above them: Commerce, and Woo Hosted Pro, whose stores the upgrade flow keeps on Woo Hosted plans.
	 *
	 * Slugs, because `Current_Plan` gives Commerce the same `business` class as Business.
	 *
	 * @var string[]
	 */
	const TOP_PLANS = array(
		'ecommerce-bundle',
		'ecommerce-bundle-monthly',
		'ecommerce-bundle-2y',
		'ecommerce-bundle-3y',
		'woo_hosted_pro_plan_monthly',
		'woo_hosted_pro_plan_yearly',
	);

	/**
	 * Send a feature's upgrade to the WordPress.com plans that include it, or to checkout for a feature in `PRODUCTS`; offer none for a feature in `UNSOLD_FEATURES`.
	 *
	 * A site that has the feature keeps Jetpack's own manage link; a site that can't buy a plan gets an empty `url`, which offers nothing.
	 *
	 * @param array  $upgrade          Where the upgrade goes: `path`, `name`, `back_url`, and optionally `url` and the caller's `source`.
	 * @param string $slug             The My Jetpack feature slug.
	 * @param bool   $site_has_feature Whether the site already has the feature.
	 * @return array
	 */
	public static function filter_feature_upgrade( $upgrade, $slug, $site_has_feature ) {
		if ( $site_has_feature ) {
			return $upgrade;
		}

		if ( in_array( $slug, self::UNSOLD_FEATURES, true ) ) {
			return array( 'url' => '' ) + $upgrade;
		}

		if ( ! isset( self::PAGES[ $slug ] ) && ! isset( self::PLAN_FEATURES[ $slug ] ) && ! self::sells_product( $slug ) ) {
			return $upgrade;
		}

		if ( ! self::can_buy_plans() ) {
			return array( 'url' => '' ) + $upgrade;
		}

		$back_url = (string) ( $upgrade['back_url'] ?? '' );
		$source   = is_string( $upgrade['source'] ?? null ) ? sanitize_key( $upgrade['source'] ) : '';

		if ( isset( self::PAGES[ $slug ] ) ) {
			$page = self::PAGES[ $slug ];

			return array(
				'path' => '',
				'name' => 'WordPress.com', // Product name, do not translate.
				'url'  => self::add_source( $page::get_plan_upgrade_url( $back_url ), $source ),
			);
		}

		if ( isset( self::PRODUCTS[ $slug ] ) ) {
			return array(
				'path' => '',
				'name' => self::PRODUCTS[ $slug ]['name'],
				'url'  => self::add_source( self::get_checkout_url( self::PRODUCTS[ $slug ]['slug'], $back_url ), $source ),
			);
		}

		return array(
			'path' => '',
			'name' => 'WordPress.com', // Product name, do not translate.
			'url'  => self::add_source( self::get_plan_upgrade_url( self::PLAN_FEATURES[ $slug ], $back_url, admin_url( 'admin.php?page=my-jetpack' ) ), $source ),
		);
	}

	/**
	 * Whether WordPress.com sells a feature on its own, and the site's Jetpack still offers the free version beside that.
	 *
	 * @param string $slug The My Jetpack feature slug.
	 * @return bool
	 */
	private static function sells_product( $slug ) {
		// Before 16.6-a.2, My Jetpack hides Start for free once a host sells Search, and these plans offer it nowhere else.
		return isset( self::PRODUCTS[ $slug ] ) && version_compare( (string) Constants::get_constant( 'JETPACK__VERSION' ), '16.6-a.2', '>=' );
	}

	/**
	 * Name the caller's source on an upgrade URL, so checkout can attribute the purchase; no source leaves the URL as is.
	 *
	 * @param string $url    The upgrade URL.
	 * @param string $source The sanitized source the caller named, or ''.
	 * @return string
	 */
	private static function add_source( $url, $source ) {
		return '' === $source ? $url : add_query_arg( 'source', $source, $url );
	}

	/**
	 * Send the Monetize page's upgrade links to the WordPress.com plans with ads, which come back to the page.
	 *
	 * A site that can't buy a plan gets no upgrade link, as in filter_plan_urls().
	 *
	 * @since 6.12.0
	 *
	 * @param array  $upgrade Where the upgrade goes: `path`, `name`, `back_url`, and optionally `url`.
	 * @param string $slug    The feature slug.
	 * @return array
	 */
	public static function filter_monetize_upgrade( $upgrade, $slug ) {
		if ( self::MONETIZE_SLUG !== $slug ) {
			return $upgrade;
		}

		if ( ! self::can_buy_plans() ) {
			return array( 'url' => '' ) + $upgrade;
		}

		return array(
			'path' => '',
			'name' => 'WordPress.com', // Product name, do not translate.
			'url'  => self::get_plan_upgrade_url( self::MONETIZE_PLAN_FEATURE, (string) ( $upgrade['back_url'] ?? '' ), admin_url( 'admin.php?page=jetpack-monetize' ) ),
		);
	}

	/**
	 * WordPress.com's plan upgrade flow, which comes back to the page the link was on after checkout or Back.
	 *
	 * @param string $feature  The plan feature to filter plans on, as Calypso names it; '' offers every higher plan.
	 * @param string $back_url The page the link is on.
	 * @param string $fallback Where to come back to when `$back_url` is empty or off this site.
	 * @return string
	 */
	private static function get_plan_upgrade_url( $feature, $back_url, $fallback ) {
		$back = rawurlencode( self::get_back_url( $back_url, $fallback ) );

		return add_query_arg(
			array_filter(
				array(
					'siteSlug'    => rawurlencode( wpcom_get_site_slug() ),
					'feature'     => $feature,
					'back_to'     => $back,
					'redirect_to' => $back,
				)
			),
			'https://wordpress.com/setup/plan-upgrade'
		);
	}

	/**
	 * WordPress.com's checkout for a product, which comes back to the page the link was on after purchase or Back.
	 *
	 * @param string $product  The WordPress.com product slug.
	 * @param string $back_url The page the link is on.
	 * @return string
	 */
	private static function get_checkout_url( $product, $back_url ) {
		$back = rawurlencode( self::get_back_url( $back_url, admin_url( 'admin.php?page=my-jetpack' ) ) );

		return add_query_arg(
			array(
				'redirect_to'     => $back,
				'checkoutBackUrl' => $back,
			),
			'https://wordpress.com/checkout/' . rawurlencode( wpcom_get_site_slug() ) . '/' . $product
		);
	}

	/**
	 * The page a WordPress.com flow comes back to: the linking page when it's on this site, else the fallback.
	 *
	 * @param string $back_url The page the link is on.
	 * @param string $fallback Where to come back to when `$back_url` is empty or off this site.
	 * @return string
	 */
	private static function get_back_url( $back_url, $fallback ) {
		$back = '' === $back_url ? '' : wp_validate_redirect( $back_url, '' );

		return $back ? $back : $fallback;
	}

	/**
	 * Send My Jetpack's plan links to the WordPress.com plan upgrade flow and the site's purchases.
	 *
	 * @param array $urls Where the `purchase` and `manage` links go, or false to hide one.
	 * @return array
	 */
	public static function filter_plan_urls( $urls ) {
		$urls = (array) $urls;

		// As the Simple My Jetpack page and the Upgrades and Purchases menus do, offer these sites no plan links.
		if ( ! self::can_buy_plans() ) {
			$urls['purchase'] = false;
			$urls['manage']   = false;

			return $urls;
		}

		$site_slug  = wpcom_get_site_slug();
		$my_jetpack = rawurlencode( admin_url( 'admin.php?page=my-jetpack' ) );

		// No `feature`, which would narrow the plans the flow offers to those with one feature.
		$upgrade_url = add_query_arg(
			array(
				'siteSlug'    => rawurlencode( $site_slug ),
				'back_to'     => $my_jetpack,
				'redirect_to' => $my_jetpack,
				'source'      => self::SOURCE,
			),
			'https://wordpress.com/setup/plan-upgrade'
		);

		$urls['purchase'] = self::has_top_plan() ? false : $upgrade_url;
		$urls['manage']   = 'https://wordpress.com/purchases/subscriptions/' . $site_slug;

		return $urls;
	}

	/**
	 * Whether the site can buy a plan: staging and fully managed agency sites can't.
	 *
	 * @return bool
	 */
	private static function can_buy_plans() {
		return ! get_option( 'wpcom_is_staging_site' ) && ! is_fully_managed_agency_site();
	}

	/**
	 * Whether the site's plan has none above it for the upgrade flow to offer.
	 *
	 * @return bool
	 */
	private static function has_top_plan() {
		// Tests fill the expiry notices' wrapper; without it, wpcomsh answers directly.
		if ( function_exists( 'wpcom_expiry_get_purchases' ) ) {
			$purchases = wpcom_expiry_get_purchases();
		} elseif ( function_exists( 'wpcom_get_site_purchases' ) ) {
			$purchases = wpcom_get_site_purchases();
		} else {
			$purchases = array();
		}

		foreach ( (array) $purchases as $purchase ) {
			if ( in_array( $purchase->product_slug ?? '', self::TOP_PLANS, true ) ) {
				return true;
			}
		}

		return false;
	}
}
