<?php
/**
 * Module Name: Likes
 * Module Description: Let readers like your posts to show appreciation and encourage interaction.
 * First Introduced: 2.2
 * Sort Order: 23
 * Requires Connection: Yes
 * Auto Activate: No
 * Module Tags: Social
 * Feature: Engagement
 * Additional Search Queries: like, likes, wordpress.com
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

// The module's code lives in the jetpack-sharing-likes package, so Jetpack Social can run it too.
\Automattic\Jetpack\Sharing_Likes\Modules::load( 'likes' );
