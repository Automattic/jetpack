<?php
/**
 * Module Name: Gravatar Hovercards
 * Module Description: Show a user’s Gravatar profile when visitors hover over their name or image.
 * Sort Order: 11
 * Recommendation Order: 13
 * First Introduced: 1.1
 * Requires Connection: No
 * Auto Activate: No
 * Module Tags: Social, Appearance
 * Feature: Appearance
 * Additional Search Queries: gravatar, hovercards
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

// The module's code lives in the jetpack-sharing-likes package, so Jetpack Social can run it too.
\Automattic\Jetpack\Sharing_Likes\Modules::load( 'gravatar-hovercards' );
