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

use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Comments\Comments;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

if ( Comments::is_enabled() ) {
	Comments::init();
} else {
	Assets::add_resource_hint(
		array(
			'//jetpack.wordpress.com',
			'//s0.wp.com',
			'//public-api.wordpress.com',
			'//secure.gravatar.com',
		),
		'dns-prefetch'
	);
}

/*
 * Add the main commenting system.
 */
require __DIR__ . '/comments/comments.php';
// The subscribe-after-commenting modal belongs to the Newsletter, which needs the Jetpack plugin.
if ( class_exists( 'Jetpack', false ) ) {
	require __DIR__ . '/comments/subscription-modal-on-comment/class-jetpack-subscription-modal-on-comment.php';
}

if ( is_admin() ) {
	/**
	 * Add the admin functionality.
	 */
	require __DIR__ . '/comments/admin.php';
}

/**
 * Module loader.
 */
function jetpack_comments_load() {
	if ( class_exists( 'Jetpack', false ) ) {
		Jetpack::enable_module_configurable( __FILE__ );
	}
}

add_action( 'jetpack_modules_loaded', 'jetpack_comments_load' );

// The abilities save through the jetpack/v4/settings route, which WordPress.com Simple sites lack.
if ( class_exists( 'Jetpack', false ) && ! ( new \Automattic\Jetpack\Status\Host() )->is_wpcom_simple() ) {
	require_once __DIR__ . '/comments/abilities/class-comments-abilities.php';
	\Automattic\Jetpack\Plugin\Abilities\Comments_Abilities::init();
}
