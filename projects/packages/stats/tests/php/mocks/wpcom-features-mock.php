<?php
/**
 * Stands in for the WordPress.com feature functions, answering from `$GLOBALS['jetpack_stats_test_wpcom_features']`.
 *
 * @package jetpack-stats
 */

/**
 * Whether the feature is in the platform's list.
 *
 * @param string $feature Feature slug.
 * @return bool
 */
function wpcom_feature_exists( $feature ) {
	return in_array( $feature, $GLOBALS['jetpack_stats_test_wpcom_features']['exists'] ?? array(), true );
}

/**
 * Whether the site has the feature.
 *
 * @param string $feature Feature slug.
 * @return bool
 */
function wpcom_site_has_feature( $feature ) {
	return in_array( $feature, $GLOBALS['jetpack_stats_test_wpcom_features']['site'] ?? array(), true );
}
