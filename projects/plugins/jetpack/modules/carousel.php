<?php
/**
 * Module Name: Carousel
 * Module Description: Turn your image galleries into immersive, full‑screen slideshows.
 * Sort Order: 22
 * Recommendation Order: 12
 * First Introduced: 1.5
 * Requires Connection: No
 * Auto Activate: No
 * Module Tags: Photos and Videos
 * Feature: Appearance
 * Additional Search Queries: gallery, carousel, diaporama, slideshow, images, lightbox, exif, metadata, image, creator
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Require the jetpack-carousel module code
 */
require __DIR__ . '/carousel/jetpack-carousel.php';

// The abilities save through the jetpack/v4/settings route, which WordPress.com Simple sites lack.
if ( ! ( new \Automattic\Jetpack\Status\Host() )->is_wpcom_simple() ) {
	require_once __DIR__ . '/carousel/abilities/class-carousel-abilities.php';
	\Automattic\Jetpack\Plugin\Abilities\Carousel_Abilities::init();
}
