<?php
/**
 * Threads oEmbed provider.
 *
 * Full links: https://www.threads.com/@meta/post/DDzbnVKx57R
 * https://www.threads.com/t/DDzbnVKx57R
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

wp_oembed_add_provider( '#https?://(www\.)?threads\.(net|com)/(@[^/]+/post|t)/.*#i', 'https://graph.threads.com/v1.0/oembed', true );
