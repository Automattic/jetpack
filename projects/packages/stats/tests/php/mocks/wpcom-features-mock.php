<?php
/**
 * Stands in for the WordPress.com feature functions, answering for `stats-full-history` from `$GLOBALS['jetpack_stats_test_wpcom_features']`.
 *
 * @package jetpack-stats
 */

/**
 * Whether WordPress.com knows the feature.
 *
 * @param string $feature Feature slug.
 * @return bool
 */
function wpcom_feature_exists( $feature ) {
	return 'stats-full-history' === $feature && $GLOBALS['jetpack_stats_test_wpcom_features']['exists'];
}

/**
 * Whether the site has the feature.
 *
 * @param string $feature Feature slug.
 * @param int    $blog_id Blog ID.
 * @return bool
 */
function wpcom_site_has_feature( $feature, $blog_id = 0 ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Matches the real signature.
	return 'stats-full-history' === $feature && $GLOBALS['jetpack_stats_test_wpcom_features']['site'];
}
