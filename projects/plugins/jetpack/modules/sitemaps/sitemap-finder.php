<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * The functions in this class provide an API for handling
 * sitemap related URIs.
 *
 * @package automattic/jetpack
 * @since 4.8.0
 * @author Automattic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * The Jetpack_Sitemap_Finder object deals with constructing
 * sitemap URIs.
 *
 * @since 4.8.0
 */
class Jetpack_Sitemap_Finder {

	/**
	 * Construct the complete URL of a sitemap file. Depends on
	 * permalink settings.
	 *
	 * @access public
	 * @since 4.8.0
	 * @since 4.8.1 Call jetpack_sitemap_uri()
	 *
	 * @param string $filename The filename of the sitemap.
	 *
	 * @return string Complete URI of the given sitemap file.
	 */
	public function construct_sitemap_url( $filename ) {
		$url = jetpack_sitemap_uri( $filename );

		if ( in_array( pathinfo( $filename, PATHINFO_EXTENSION ), array( 'xsl', 'css' ), true ) ) {
			// Strip scheme for sites where sitemap could be access via http or https.
			$url = preg_replace( '/^https?:/', '', $url );
		}

		return $url;
	}

	/**
	 * Path and query prefix of sitemap files. Depends on permalink
	 * settings.
	 *
	 * @access public
	 * @since 4.8.0
	 *
	 * @return string The path+query prefix.
	 */
	public function the_jetpack_sitemap_path_and_query_prefix() {
		global $wp_rewrite;

		// Get path fragment from home_url().
		$home = wp_parse_url( home_url() );
		if ( isset( $home['path'] ) ) {
			$home_path = $home['path'];
		} else {
			$home_path = '';
		}

		// Get additional path fragment from filter.
		$location = Jetpack_Options::get_option_and_ensure_autoload(
			'jetpack_sitemap_location',
			''
		);

		if ( $wp_rewrite->using_index_permalinks() ) {
			return $home_path . '/index.php' . $location . '/';
		} elseif ( $wp_rewrite->using_permalinks() ) {
			return $home_path . $location . '/';
		} else {
			return $home_path . $location . '/?jetpack-sitemap=';
		}
	}

	/**
	 * Examine a path+query URI fragment looking for a sitemap request.
	 *
	 * @access public
	 * @since 4.8.0
	 *
	 * @param string $raw_uri A URI (path+query only) to test for sitemap-ness.
	 *
	 * @return array @args {
	 *   @type string $sitemap_name The recognized sitemap name (or null).
	 * }
	 */
	public function recognize_sitemap_uri( $raw_uri ) {
		global $wp_rewrite;

		$query = array();
		wp_parse_str( (string) wp_parse_url( $raw_uri, PHP_URL_QUERY ), $query );
		if ( isset( $query['jetpack-sitemap'] ) && 'sitemap-labels.css' === $query['jetpack-sitemap'] ) {
			return array( 'sitemap_name' => 'sitemap-labels.css' );
		}

		// Every sitemap filename contains "sitemap", so skip building URLs for other requests.
		if ( ! str_contains( $raw_uri, 'sitemap' ) ) {
			return array( 'sitemap_name' => null );
		}

		$uri      = $wp_rewrite->using_permalinks() ? explode( '?', $raw_uri, 2 )[0] : $raw_uri;
		$prefixes = array( $this->the_jetpack_sitemap_path_and_query_prefix() );

		// Filters can give home_url() a different path from the published URL, so try the published one first.
		$index = wp_make_link_relative( jetpack_sitemap_uri() );
		if ( str_ends_with( $index, 'sitemap.xml' ) ) {
			array_unshift( $prefixes, substr( $index, 0, -strlen( 'sitemap.xml' ) ) );
		}

		foreach ( array_unique( $prefixes ) as $prefix ) {
			if ( ! str_starts_with( $uri, $prefix ) ) {
				continue;
			}

			$filename = rtrim( substr( $uri, strlen( $prefix ) ), '/' );
			if ( preg_match( '/^sitemap|^image-s|^news-s|^video-s/', $filename ) ) {
				return array( 'sitemap_name' => $filename );
			}
		}

		return array( 'sitemap_name' => null );
	}
}
