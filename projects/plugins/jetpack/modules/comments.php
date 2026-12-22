<?php
/**
 * Module Name: Comments
 * Module Description: Replace the default comment form with a modern, feature‑rich alternative.
 * First Introduced: 1.4
 * Sort Order: 20
 * Requires Connection: Yes
 * Auto Activate: No
 * Module Tags: Social
 * Feature: Engagement
 * Additional Search Queries: comments, comment, facebook, social
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

// The module's code lives in the jetpack-sharing-likes package, so Jetpack Social can run it too.
\Automattic\Jetpack\Sharing_Likes\Modules::load( 'comments' );
