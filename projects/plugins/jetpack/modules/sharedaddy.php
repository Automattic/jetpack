<?php
/**
 * Module Name: Sharing
 * Module Description: Add customizable share buttons so visitors can spread your content.
 * Sort Order: 7
 * Recommendation Order: 6
 * First Introduced: 1.1
 * Major Changes In: 1.2
 * Requires Connection: No
 * Auto Activate: No
 * Module Tags: Social, Recommended
 * Feature: Engagement
 * Additional Search Queries: share, sharing, sharedaddy, social buttons, buttons, share facebook, share twitter, social media sharing, social media share, social share, icons, email, facebook, twitter, linkedin, pinterest, social widget, social media
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

// The module's code lives in the jetpack-sharing-likes package, so Jetpack Social can run it too.
\Automattic\Jetpack\Sharing_Likes\Modules::load( 'sharedaddy' );
