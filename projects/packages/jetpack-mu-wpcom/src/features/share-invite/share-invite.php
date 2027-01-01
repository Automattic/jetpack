<?php
/**
 * Invites visitors who open an Atomic post through a shared link to subscribe to the person who shared it.
 * WordPress.com has its own copy of this for Simple sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Feature_Flags\Feature_Flags;

/**
 * The flag that also shows the owner's "Show who shared a post" toggle. The jetpack-newsletter package registers it.
 */
const WPCOM_SHARE_INVITE_FLAG = 'newsletter-share-invite';

/**
 * Removes share codes from the request, and prints the loader on posts and pages.
 */
function wpcom_share_invite_setup(): void {
	if ( ! Feature_Flags::is_enabled( WPCOM_SHARE_INVITE_FLAG ) ) {
		return;
	}

	wpcom_share_invite_clean_request();

	if (
		! is_singular( array( 'post', 'page' ) ) || is_embed() || is_preview()
		|| ! get_option( 'show_share_invite', true )
	) {
		return;
	}

	// Before Jetpack's scripts, which check for the popup hold the loader sets.
	add_action( 'wp_head', 'wpcom_share_invite_print_loader', 0 );
}
// After redirect_canonical(), which has to keep the code when it redirects.
add_action( 'template_redirect', 'wpcom_share_invite_setup', 1000 );

/**
 * Takes share codes out of the request, because they contain the sharer's username and themes and plugins can print
 * the requested address into a cached page.
 */
function wpcom_share_invite_clean_request(): void {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- only removes a parameter.
	if ( isset( $_SERVER['REQUEST_URI'] ) && str_contains( $_SERVER['REQUEST_URI'], '?' ) ) {
		list( $path, $query )   = explode( '?', $_SERVER['REQUEST_URI'], 2 );
		$query                  = wpcom_share_invite_remove_code( $query );
		$_SERVER['REQUEST_URI'] = $path . ( '' === $query ? '' : "?$query" );
	}
	if ( isset( $_SERVER['QUERY_STRING'] ) ) {
		$_SERVER['QUERY_STRING'] = wpcom_share_invite_remove_code( $_SERVER['QUERY_STRING'] );
	}
	if ( wpcom_share_invite_is_code( $_GET['sb'] ?? null ) ) {
		unset( $_GET['sb'], $_REQUEST['sb'] );
	}
	// phpcs:enable
}

/**
 * Removes share codes from a query string. Any other `sb` stays, because it could belong to another plugin.
 *
 * Unlike remove_query_arg(), this leaves the encoding of the other parameters alone.
 *
 * @param string $query The query string.
 * @return string
 */
function wpcom_share_invite_remove_code( string $query ): string {
	$kept = array_filter(
		explode( '&', $query ),
		static function ( string $param ): bool {
			// Decodes names too, such as s%62.
			parse_str( $param, $parsed );
			return ! wpcom_share_invite_is_code( $parsed['sb'] ?? null );
		}
	);
	return implode( '&', $kept );
}

/**
 * Whether a value looks like a share code: `<username>.<blog ID>.<post ID>.<signature>`. Keep in step with loader.js.
 *
 * @param mixed $value The value of an `sb` parameter.
 * @return bool
 */
function wpcom_share_invite_is_code( $value ): bool {
	return is_string( $value ) && 1 === preg_match( '/.\.\d+\.\d+\.[\w-]{22}$/D', $value );
}

/**
 * Prints the loader. The page is cached, so this has to be the same for every visitor.
 */
function wpcom_share_invite_print_loader(): void {
	/* translators: %s: the name of the person who shared the post. */
	$heading = __( '%s shared this post', 'jetpack-mu-wpcom' );
	// English shown because a translation is missing still has to read left to right.
	$is_translated = '%s shared this post' !== $heading;
	$config        = array(
		'blogId'  => (int) get_wpcom_blog_id(),
		'postId'  => get_queried_object_id(),
		'formUrl' => 'https://subscribe.wordpress.com/',
		'lang'    => $is_translated ? get_bloginfo( 'language' ) : 'en',
		'dir'     => $is_translated && is_rtl() ? 'rtl' : 'ltr',
		// The modal comes from WordPress.com and reads these by name.
		'strings' => array(
			'heading'      => $heading,
			/* translators: %s: the name of a site. */
			'subscribe'    => __( 'Subscribe to %s', 'jetpack-mu-wpcom' ),
			/* translators: %s: the name of a site. */
			'subscribed'   => __( 'You\'re now subscribed to %s', 'jetpack-mu-wpcom' ),
			'checkEmail'   => __( 'Check your email to confirm your subscription.', 'jetpack-mu-wpcom' ),
			'verifyEmail'  => __( 'Verify your email address to finish subscribing.', 'jetpack-mu-wpcom' ),
			'close'        => __( 'Close invitation', 'jetpack-mu-wpcom' ),
			'emailLabel'   => __( 'Email address', 'jetpack-mu-wpcom' ),
			'emailHint'    => __( 'Your email address', 'jetpack-mu-wpcom' ),
			'emailEmpty'   => __( 'Enter your email address.', 'jetpack-mu-wpcom' ),
			'emailInvalid' => __( 'Enter a valid email address.', 'jetpack-mu-wpcom' ),
			'failed'       => __( 'Couldn\'t subscribe. Try again.', 'jetpack-mu-wpcom' ),
			'finePrint'    => __( 'Unsubscribe anytime', 'jetpack-mu-wpcom' ),
		),
	);

	wp_print_inline_script_tag(
		str_replace(
			'/* wpcom-share-invite-config */ {}',
			(string) wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ),
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
			(string) file_get_contents( __DIR__ . '/loader.js' )
		)
	);
}
