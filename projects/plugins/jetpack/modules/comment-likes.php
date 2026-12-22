<?php
/**
 * Module Name: Comment Likes
 * Module Description: Enable visitors to like individual comments and boost engagement.
 * Sort Order: 39
 * Recommendation Order: 17
 * First Introduced: 5.1
 * Requires Connection: Yes
 * Auto Activate: No
 * Module Tags: Social
 * Additional Search Queries: like widget, like button, like, likes
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

// The module's code lives in the jetpack-sharing-likes package, so Jetpack Social can run it too.
\Automattic\Jetpack\Sharing_Likes\Modules::load( 'comment-likes' );
