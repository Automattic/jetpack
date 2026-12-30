<?php
/**
 * Sitewide plan-expiry notices: loader, and the helpers every surface shares.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Data;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Notice_Dismiss;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Owner;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Wpcom;

// @codeCoverageIgnoreStart
require_once __DIR__ . '/class-expiry-data.php';
require_once __DIR__ . '/class-expiry-domain.php';
require_once __DIR__ . '/class-expiry-notice-dismiss.php';
require_once __DIR__ . '/class-expiry-owner.php';
require_once __DIR__ . '/class-expiry-wpcom.php';
// @codeCoverageIgnoreEnd

// @codeCoverageIgnoreStart -- shadowed by the test stub in tests/lib/functions-wordpress.php.
if ( ! function_exists( 'wpcom_expiry_get_purchases' ) ) {
	/**
	 * Source of purchase data for the expiry-notices feature. Pre-definable
	 * by a test mu-plugin without redeclaring `wpcom_get_site_purchases()`
	 * (which has no `function_exists` guard upstream and would fatal).
	 *
	 * @return array
	 *
	 * @phan-suppress PhanRedefineFunction -- phan sees both this and the test stub as definitions even though only one loads at runtime.
	 */
	function wpcom_expiry_get_purchases() {
		if ( function_exists( 'wpcom_get_site_purchases' ) ) {
			return wpcom_get_site_purchases();
		}
		return array();
	}
}

if ( ! function_exists( 'wpcom_expiry_get_reverted_transfer' ) ) {
	/**
	 * The site's latest revert, when it was the automatic one that follows an
	 * expired plan: when it happened, and whether it qualifies. Null on a site
	 * that is Atomic, was never reverted, or where the WordPress.com helpers
	 * are not loaded. Pre-definable by a test mu-plugin.
	 *
	 * @return array{reverted_at:int,for_expired_plan:bool}|null
	 *
	 * @phan-suppress PhanRedefineFunction -- phan sees both this and the test stub as definitions even though only one loads at runtime.
	 */
	function wpcom_expiry_get_reverted_transfer(): ?array {
		if ( ! function_exists( 'get_wpcom_blog_id' ) || ! function_exists( 'woa_get_latest_transfer' ) || ! function_exists( 'woa_get_transfer_meta' ) || ! function_exists( 'woa_is_revert_for_expired_plan' ) ) {
			return null;
		}
		$blog_id = get_wpcom_blog_id();
		// A site that was never reverted must never pay for a transient, so the
		// sticker is checked before the cache, not inside its lookup.
		if ( ! $blog_id || ! wpcom_has_blog_sticker( 'blog-transfer-reverted', $blog_id ) ) {
			return null;
		}

		$cached = Expiry_Wpcom::remember(
			'wpcom_expiry_notices_reverted_transfer_' . $blog_id,
			static function () use ( $blog_id ): ?string {
				$transfer = woa_get_latest_transfer( $blog_id );
				if ( ! is_object( $transfer ) || is_wp_error( $transfer ) || 'reverted' !== (string) ( $transfer->status ?? '' ) ) {
					return Expiry_Wpcom::NONE;
				}
				$transfer_id = (int) ( $transfer->atomic_transfer_id ?? 0 );
				$reverted_at = $transfer_id ? woa_get_transfer_meta( $transfer_id, 'reverted_at' ) : null;
				$reverted_ts = is_string( $reverted_at ) ? strtotime( $reverted_at ) : false;
				if ( false === $reverted_ts ) {
					return Expiry_Wpcom::NONE;
				}
				return wp_json_encode(
					array(
						'reverted_at'      => $reverted_ts,
						'for_expired_plan' => (bool) woa_is_revert_for_expired_plan( $transfer_id ),
					),
					JSON_UNESCAPED_SLASHES
				);
			}
		);

		if ( null === $cached || Expiry_Wpcom::NONE === $cached ) {
			return null;
		}
		$decoded = json_decode( $cached, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['reverted_at'] ) || ! isset( $decoded['for_expired_plan'] ) ) {
			return null;
		}
		return array(
			'reverted_at'      => (int) $decoded['reverted_at'],
			'for_expired_plan' => (bool) $decoded['for_expired_plan'],
		);
	}
}
// @codeCoverageIgnoreEnd

/**
 * Whether the new expiry notices are on for this site.
 *
 * The one predicate both halves of the swap read: the notices themselves, and
 * the legacy notices that stand down for them. They must never disagree.
 */
function wpcom_expiry_notices_is_enabled_for_site(): bool {
	/**
	 * Filters whether the new expiry notices are enabled for this site.
	 *
	 * @since 6.11.0
	 *
	 * @param bool $enabled    Whether the site is on the new expiry notices.
	 * @param int  $percentage Always 100 now the rollout is done; kept so two-argument callbacks keep working.
	 */
	return (bool) apply_filters( 'wpcom_expiry_notices_enabled', true, 100 );
}

/**
 * The expiry state this user should be shown something about, or null.
 *
 * The audience test every surface shares, memoized because several hooks ask
 * per request and nothing can change the answer mid-request.
 *
 * @param bool $flush Drop the memo (tests only).
 * @return array<string,mixed>|null
 */
function wpcom_expiry_notices_eligible_state( bool $flush = false ): ?array {
	// Distinct from null, which is a real answer worth remembering.
	static $memo = false;

	if ( $flush ) {
		$memo = false;
		return null;
	}

	if ( false !== $memo ) {
		return $memo;
	}

	$memo = null;

	if ( ! current_user_can( 'manage_options' ) ) {
		return $memo;
	}

	// Excluded to match the Simple notice this replaces.
	if ( function_exists( 'wpcom_is_vip' ) && wpcom_is_vip() ) {
		return $memo;
	}

	if ( wpcom_expiry_notices_store_is_sandboxed() ) {
		return $memo;
	}

	$state = Expiry_Data::get_expiry_state();
	if ( null === $state || Expiry_Data::STATE_ACTIVE === $state['state'] ) {
		return $memo;
	}

	$memo = $state;
	return $memo;
}

/**
 * Whether this Simple request reads the Store Sandbox instead of the store.
 *
 * The sandbox's purchases are test rows nothing renews or expires, so what
 * they say about expiry is noise; the notices stand down for them. Atomic reads
 * synced purchases and never sees the sandbox, so this is false there.
 */
function wpcom_expiry_notices_store_is_sandboxed(): bool {
	if ( ! Constants::is_true( 'IS_WPCOM' ) || ! class_exists( 'Store_Sandbox' ) ) {
		return false;
	}
	// @phan-suppress-next-line PhanUndeclaredClassMethod -- wpcom-only, guarded by class_exists().
	return (bool) \Store_Sandbox::get_instance()->is_sandboxed();
}

/**
 * The current admin screen's id, or '' outside wp-admin.
 */
function wpcom_expiry_notices_current_screen_id(): string {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen ? (string) $screen->id : '';
}

/**
 * Whether the current screen is a block editor: post editor, site editor, or
 * block widgets.
 */
function wpcom_expiry_notices_is_block_editor_screen(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen ? $screen->is_block_editor() : false;
}

/**
 * What a banner surface renders from, or null if none should show.
 *
 * The early reminder is a Dashboard-only nudge; every later stage shows on
 * every wp-admin screen and on the front end. `urls` is null when the viewer
 * cannot renew.
 *
 * @return array{state:array,is_early_warning:bool,is_dismissible:bool,is_owner:bool,urls:array|null}|null
 */
function wpcom_expiry_notices_banner_data(): ?array {
	$state = wpcom_expiry_notices_eligible_state();
	if ( null === $state || ! Expiry_Notice_Dismiss::should_show_banner( $state ) ) {
		return null;
	}

	$is_early_warning = wpcom_expiry_notices_is_early_warning( $state );
	if ( $is_early_warning && 'dashboard' !== wpcom_expiry_notices_current_screen_id() ) {
		return null;
	}

	$is_owner = Expiry_Owner::current_user_is_owner( $state );

	return array(
		'state'            => $state,
		'is_early_warning' => $is_early_warning,
		'is_dismissible'   => Expiry_Notice_Dismiss::is_dismissible( $state ),
		'is_owner'         => $is_owner,
		'urls'             => $is_owner ? wpcom_expiry_notices_banner_urls( $state, wpcom_expiry_notices_current_url() ) : null,
	);
}

/**
 * The plan's short name, or '' for the rare purchase whose slug the Plans
 * package can't resolve; every string has a variant without it.
 *
 * Resolved here rather than with the state, so a request that renders nothing
 * never asks for it.
 *
 * @param array<string,mixed> $state Expiry state.
 */
function wpcom_expiry_notices_plan_name( array $state ): string {
	return Expiry_Data::derive_plan_name( (string) ( $state['product_slug'] ?? '' ) ) ?? '';
}

/**
 * The "Your {plan} plan has expired" heading, shared by the banner and the modal.
 *
 * @param array<string,mixed> $state Expiry state.
 */
function wpcom_expiry_notices_expired_heading( array $state ): string {
	$plan = wpcom_expiry_notices_plan_name( $state );
	return '' === $plan
		? __( 'Your plan has expired', 'jetpack-mu-wpcom' )
		/* translators: %s is the plan name (e.g. Business). */
		: sprintf( __( 'Your %s plan has expired', 'jetpack-mu-wpcom' ), $plan );
}

/**
 * Whether the revert this feature describes applies to this site, now.
 *
 * Post-grace is the revert: the state only exists once the site has been
 * reverted for its expired plan. Before that, only an Atomic site has a
 * revert ahead of it.
 *
 * @param array<string,mixed> $state Expiry state.
 */
function wpcom_expiry_notices_revert_applies_to_site( array $state ): bool {
	if ( Expiry_Data::STATE_EXPIRED === ( $state['state'] ?? '' ) ) {
		return true;
	}
	return Constants::is_true( 'IS_ATOMIC' );
}

/**
 * The CTA a reverted site gets, pointing at support rather than checkout.
 *
 * Buying the plan again does not undo the revert, so only support can help with
 * what the notice says was lost. `message` opens the Help Center with it typed
 * in; `url` is the fallback for a click the Help Center could not answer.
 *
 * @param array<string,mixed> $state Expiry state.
 * @return array{label:string,url:string,message:string}
 */
function wpcom_expiry_notices_support_cta( array $state ): array {
	$plan = wpcom_expiry_notices_plan_name( $state );

	return array(
		'label'   => __( 'Contact support', 'jetpack-mu-wpcom' ),
		'url'     => 'https://wordpress.com/help?help-center=home',
		// STATE_EXPIRED carries no plan today, so this branch is unreachable from
		// the revert state; kept for symmetry with the heading and body helpers.
		'message' => '' === $plan
			? __( 'My plan expired and I need your help getting it restored.', 'jetpack-mu-wpcom' )
			/* translators: %s is the plan name (e.g. Business). */
			: sprintf( __( 'My %s plan expired and I need your help getting it restored.', 'jetpack-mu-wpcom' ), $plan ),
	);
}

/**
 * The Tracks props every surface's events carry.
 *
 * Booleans go as the strings 'true'/'false': the PHP and JS Tracks clients
 * encode a real boolean differently, and a funnel has to read both the same.
 *
 * @param array<string,mixed> $state    Expiry state.
 * @param bool                $is_owner Whether the viewer can renew, and so was offered a CTA.
 * @param string              $surface  Where the notice showed.
 * @return array{state:string,days_remaining:int,product_slug:string,is_plan_owner:string,surface:string}
 */
function wpcom_expiry_notices_track_props( array $state, bool $is_owner, string $surface ): array {
	return array(
		'state'          => (string) ( $state['state'] ?? '' ),
		'days_remaining' => isset( $state['days_remaining'] ) ? (int) $state['days_remaining'] : 0,
		'product_slug'   => isset( $state['product_slug'] ) ? (string) $state['product_slug'] : '',
		'is_plan_owner'  => $is_owner ? 'true' : 'false',
		'surface'        => $surface,
	);
}

/**
 * Enqueue a surface's script with its data on `window.$global`, and its stylesheet.
 *
 * Inline JSON: wp_localize_script() would hand the client "" for a false.
 * The Tracks transport rides along because Atomic wp-admin loads none of its own.
 *
 * @param string              $script Build entry of the script.
 * @param string              $global Name of the window property the data lands on.
 * @param array<string,mixed> $data   What the script renders from.
 * @param string|null         $style  Build entry of the stylesheet, if any.
 */
function wpcom_expiry_notices_enqueue_surface( string $script, string $global, array $data, ?string $style = null ): void {
	$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS );
	if ( false === $json ) {
		return;
	}
	$handle = jetpack_mu_wpcom_enqueue_assets( $script, array( 'js' ) );
	\Automattic\Jetpack\Jetpack_Mu_Wpcom\Common\wpcom_enqueue_tracking_scripts( $handle );
	$dismiss = wp_json_encode(
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wpcom_expiry_notice_dismiss' ),
		),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS
	);
	wp_add_inline_script( $handle, 'window.wpcomExpiryDismiss = ' . $dismiss . ';', 'before' );
	wp_add_inline_script( $handle, 'window.' . $global . ' = ' . $json . ';', 'before' );
	if ( null !== $style ) {
		jetpack_mu_wpcom_enqueue_assets( $style, array( 'css' ) );
	}
}

/**
 * Print a CTA as a link the banner script tracks, carrying the support
 * message where there is one.
 *
 * @param array<string,string> $cta    Label, url and optional message.
 * @param string               $cta_id Which CTA: primary or secondary.
 * @param string               $class  Class attribute.
 */
function wpcom_expiry_notices_render_cta_link( array $cta, string $cta_id, string $class ): void {
	?>
	<a
		class="<?php echo esc_attr( $class ); ?>"
		href="<?php echo esc_url( $cta['url'] ); ?>"
		data-wpcom-expiry-cta="<?php echo esc_attr( $cta_id ); ?>"
		<?php if ( isset( $cta['message'] ) ) : ?>
			data-support-message="<?php echo esc_attr( $cta['message'] ); ?>"
		<?php endif; ?>
	>
		<?php echo esc_html( $cta['label'] ); ?>
	</a>
	<?php
}

/**
 * CTA URLs for a banner surface: support once the site is reverted.
 *
 * @param array<string,mixed> $state       Expiry state.
 * @param string              $redirect_to Where checkout sends the user back to.
 * @return array<string,array>
 */
function wpcom_expiry_notices_banner_urls( array $state, string $redirect_to ): array {
	$urls = Expiry_Data::get_cta_urls( $state, $redirect_to );
	if ( Expiry_Data::STATE_EXPIRED === ( $state['state'] ?? '' ) ) {
		$urls['primary'] = wpcom_expiry_notices_support_cta( $state );
	}
	return $urls;
}

/**
 * Whether this is the early reminder: approaching expiry with more than the
 * final week to go.
 *
 * @param array<string,mixed> $state Expiry state.
 */
function wpcom_expiry_notices_is_early_warning( array $state ): bool {
	if ( Expiry_Data::STATE_APPROACHING !== ( $state['state'] ?? '' ) ) {
		return false;
	}
	$days = isset( $state['days_remaining'] ) ? (int) $state['days_remaining'] : 0;
	return $days > Expiry_Notice_Dismiss::FINAL_WINDOW_DAYS;
}

/**
 * The banner heading: which plan, and how long it has left.
 *
 * @param array<string,mixed> $state Expiry state.
 */
function wpcom_expiry_notices_banner_heading( array $state ): string {
	$plan = wpcom_expiry_notices_plan_name( $state );
	$days = isset( $state['days_remaining'] ) ? (int) $state['days_remaining'] : 0;

	if ( in_array( $state['state'] ?? '', array( Expiry_Data::STATE_EXPIRED_GRACE, Expiry_Data::STATE_EXPIRED ), true ) ) {
		return wpcom_expiry_notices_expired_heading( $state );
	}

	// Still expected to renew: a neutral countdown, not the language of a
	// deadline someone who just switched auto-renew on has already missed.
	if ( ! empty( $state['auto_renew'] ) && $days > 0 ) {
		return '' === $plan
			/* translators: %d is the number of days remaining. */
			? sprintf( _n( 'Your plan has %d day remaining', 'Your plan has %d days remaining', $days, 'jetpack-mu-wpcom' ), $days )
			/* translators: %1$s is the plan name (e.g. Business). %2$d is the number of days remaining. */
			: sprintf( _n( 'Your %1$s plan has %2$d day remaining', 'Your %1$s plan has %2$d days remaining', $days, 'jetpack-mu-wpcom' ), $plan, $days );
	}

	// Never "expired" while billing's day of expiry is still running, even where
	// the site's calendar has already moved past the date shown.
	if ( $days <= 0 ) {
		return '' === $plan
			? __( 'Your plan expires today', 'jetpack-mu-wpcom' )
			/* translators: %s is the plan name (e.g. Business). */
			: sprintf( __( 'Your %s plan expires today', 'jetpack-mu-wpcom' ), $plan );
	}

	return '' === $plan
		/* translators: %d is the number of days remaining. */
		? sprintf( _n( 'Your plan expires in %d day', 'Your plan expires in %d days', $days, 'jetpack-mu-wpcom' ), $days )
		/* translators: %1$s is the plan name (e.g. Business). %2$d is the number of days remaining. */
		: sprintf( _n( 'Your %1$s plan expires in %2$d day', 'Your %1$s plan expires in %2$d days', $days, 'jetpack-mu-wpcom' ), $plan, $days );
}

/**
 * The banner body: what the site loses and what to do about it, or -- for an
 * admin who cannot renew -- whose plan it is instead.
 *
 * The non-owner sentence is the one the Plans page uses, so the two agree.
 *
 * @param array<string,mixed> $state    Expiry state.
 * @param bool                $is_owner Whether the viewer can renew.
 */
function wpcom_expiry_notices_banner_body( array $state, bool $is_owner ): string {
	if ( ! $is_owner ) {
		return __( 'This plan was purchased by a different WordPress.com account. To manage this plan, log in to that account or contact the account owner.', 'jetpack-mu-wpcom' );
	}

	$storage_gb = Expiry_Data::get_plan_storage_gb( isset( $state['product_slug'] ) ? (string) $state['product_slug'] : '' );
	$days       = isset( $state['days_remaining'] ) ? (int) $state['days_remaining'] : 0;
	$auto_renew = ! empty( $state['auto_renew'] );
	$stage      = $state['state'] ?? '';

	if ( Expiry_Data::STATE_EXPIRED === $stage ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'Your site has been moved to the Free plan and set to private. You no longer have access to plugins, custom themes, or %d GB of storage. Contact support to get help restoring it.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'Your site has been moved to the Free plan and set to private. You no longer have access to plugins, custom themes, or additional storage. Contact support to get help restoring it.', 'jetpack-mu-wpcom' );
	} elseif ( Expiry_Data::STATE_EXPIRED_GRACE === $stage && $auto_renew ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'If renewal doesn’t go through, your site will move to the Free plan. That means losing plugins, custom themes, and %d GB of storage. But it’s not too late. Renew now to keep your site as it is.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'If renewal doesn’t go through, your site will move to the Free plan. That means losing plugins, custom themes, and additional storage. But it’s not too late. Renew now to keep your site as it is.', 'jetpack-mu-wpcom' );
	} elseif ( Expiry_Data::STATE_EXPIRED_GRACE === $stage ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'Your site will move to the Free plan. That means losing plugins, custom themes, and %d GB of storage. But it’s not too late. Renew now to keep your site as it is.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'Your site will move to the Free plan. That means losing plugins, custom themes, and additional storage. But it’s not too late. Renew now to keep your site as it is.', 'jetpack-mu-wpcom' );
	} elseif ( $auto_renew && $days <= Expiry_Notice_Dismiss::FINAL_WINDOW_DAYS ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'If renewal doesn’t go through, your site will move to the Free plan and you’ll lose plugins, custom themes, and %d GB of storage. Renew now to keep everything in place.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'If renewal doesn’t go through, your site will move to the Free plan and you’ll lose plugins, custom themes, and additional storage. Renew now to keep everything in place.', 'jetpack-mu-wpcom' );
	} elseif ( $auto_renew ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'If renewal doesn’t go through, your site will move to the Free plan, and you’ll lose access to plugins, custom themes, and %d GB of storage.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'If renewal doesn’t go through, your site will move to the Free plan, and you’ll lose access to plugins, custom themes, and additional storage.', 'jetpack-mu-wpcom' );
	} elseif ( $days <= 0 ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'Unless you renew your plan, your site will move to the Free plan, and you’ll lose plugins, custom themes, and %d GB of storage. Renew now to keep everything in place.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'Unless you renew your plan, your site will move to the Free plan, and you’ll lose plugins, custom themes, and additional storage. Renew now to keep everything in place.', 'jetpack-mu-wpcom' );
	} elseif ( $days <= Expiry_Notice_Dismiss::FINAL_WINDOW_DAYS ) {
		/* translators: %d is a number of gigabytes of storage. */
		$with_storage    = __( 'Your site will move to the Free plan and you’ll lose plugins, custom themes, and %d GB of storage. Renew now to keep everything in place.', 'jetpack-mu-wpcom' );
		$without_storage = __( 'Your site will move to the Free plan and you’ll lose plugins, custom themes, and additional storage. Renew now to keep everything in place.', 'jetpack-mu-wpcom' );
	} else {
		return wpcom_expiry_notices_early_warning_body( $state, $storage_gb );
	}

	return null === $storage_gb ? $without_storage : sprintf( $with_storage, $storage_gb );
}

/**
 * The early reminder names the date: "in 45 days" is hard to place on a
 * calendar, and there is still time to plan around it.
 *
 * @param array<string,mixed> $state      Expiry state.
 * @param int|null            $storage_gb Storage the plan includes, or null when unknown.
 */
function wpcom_expiry_notices_early_warning_body( array $state, ?int $storage_gb ): string {
	// The start of billing's UTC day in the site's timezone, as the Purchases
	// pages show it: west of UTC that is the day before, never a day too late.
	$expiry_date = (string) wp_date( (string) get_option( 'date_format' ), Expiry_Data::start_of_utc_day( (int) $state['expiry_ts'] ) );

	if ( '' === $expiry_date ) {
		return null === $storage_gb
			? __( 'Your site will move to the Free plan, which means you’ll lose access to plugins, custom themes, and additional storage.', 'jetpack-mu-wpcom' )
			/* translators: %d is a number of gigabytes of storage. */
			: sprintf( __( 'Your site will move to the Free plan, which means you’ll lose access to plugins, custom themes, and %d GB of storage.', 'jetpack-mu-wpcom' ), $storage_gb );
	}

	return null === $storage_gb
		/* translators: %s is the expiration date. */
		? sprintf( __( 'After %s, your site will move to the Free plan, which means you’ll lose access to plugins, custom themes, and additional storage.', 'jetpack-mu-wpcom' ), $expiry_date )
		/* translators: %1$s is the expiration date. %2$d is a number of gigabytes of storage. */
		: sprintf( __( 'After %1$s, your site will move to the Free plan, which means you’ll lose access to plugins, custom themes, and %2$d GB of storage.', 'jetpack-mu-wpcom' ), $expiry_date, $storage_gb );
}

/**
 * Heading and body as one run of text, for surfaces with no heading markup.
 *
 * @param array<string,mixed> $state    Expiry state.
 * @param bool                $is_owner Whether the viewer can renew.
 */
function wpcom_expiry_notices_banner_sentence( array $state, bool $is_owner ): string {
	return sprintf(
		/* translators: %1$s is the notice heading (e.g. "Your plan has expired"), %2$s is the rest of the notice. */
		__( '%1$s. %2$s', 'jetpack-mu-wpcom' ),
		wpcom_expiry_notices_banner_heading( $state ),
		wpcom_expiry_notices_banner_body( $state, $is_owner )
	);
}

/**
 * Load the surfaces for this request, unless something has held this site back.
 *
 * On `init`: every hook a surface registers fires later still, so waiting
 * keeps the requires off the bootstrap at no cost.
 */
function wpcom_expiry_notices_maybe_load_surfaces() {
	if ( ! wpcom_expiry_notices_is_enabled_for_site() ) {
		return;
	}
	if ( is_admin() ) {
		require_once __DIR__ . '/admin-banner.php';
		require_once __DIR__ . '/admin-modal.php';
		require_once __DIR__ . '/editor-notice.php';
	} else {
		require_once __DIR__ . '/frontend-banner.php';
	}
}
add_action( 'init', 'wpcom_expiry_notices_maybe_load_surfaces' ); // @codeCoverageIgnore

/**
 * Give My Jetpack's own alert for the site's plan the content of these notices,
 * or drop it when none of them is due.
 *
 * @param array $alerts My Jetpack's red bubble alerts, keyed `{product_slug}--{alert}`.
 * @return array
 */
function wpcom_expiry_notices_my_jetpack_plan_alerts( $alerts ) {
	// Non-admins never get these notices, so their alert is left as My Jetpack computed it.
	if ( ! is_array( $alerts ) || ! current_user_can( 'manage_options' ) || ! wpcom_expiry_notices_is_enabled_for_site() ) {
		return $alerts;
	}
	$plan         = Expiry_Data::pick_primary_plan_purchase( wpcom_expiry_get_purchases() );
	$slug         = $plan->product_slug ?? '';
	$expiring_key = "{$slug}--plan_expiring_soon";
	$expired_key  = "{$slug}--plan_expired";
	$alert        = $alerts[ $expired_key ] ?? $alerts[ $expiring_key ] ?? null;
	if ( '' === $slug || null === $alert ) {
		return $alerts;
	}
	unset( $alerts[ $expiring_key ], $alerts[ $expired_key ] );

	$data = wpcom_expiry_notices_banner_data();
	if ( null === $data ) {
		return $alerts;
	}

	$state   = $data['state'];
	$actions = array();
	if ( $data['is_owner'] ) {
		// Built in a REST request, so checkout is pointed back at My Jetpack explicitly.
		$urls      = wpcom_expiry_notices_banner_urls( $state, admin_url( 'admin.php?page=my-jetpack' ) );
		$actions[] = $urls['primary'];
		if ( Expiry_Data::STATE_EXPIRED_GRACE === $state['state'] ) {
			$actions[] = $urls['secondary'];
		}
	}
	$alert['wpcom_plan_notice'] = array(
		'title'          => wpcom_expiry_notices_banner_heading( $state ),
		'message'        => wpcom_expiry_notices_banner_body( $state, $data['is_owner'] ),
		'actions'        => $actions,
		'is_dismissible' => $data['is_dismissible'],
		'level'          => $data['is_early_warning'] ? 'warning' : 'error',
		'track_props'    => wpcom_expiry_notices_track_props( $state, $data['is_owner'], 'my_jetpack' ),
	);
	// Filed under this state, so My Jetpack's notice id and Tracks events match the copy.
	$alerts[ Expiry_Data::STATE_APPROACHING === $state['state'] ? $expiring_key : $expired_key ] = $alert;
	return $alerts;
}
// After My Jetpack adds its alerts at the default priority.
add_filter( 'my_jetpack_red_bubble_notification_slugs', 'wpcom_expiry_notices_my_jetpack_plan_alerts', 20 ); // @codeCoverageIgnore

/**
 * Key My Jetpack's cached alerts on the banner dismissal, which drops the plan alert above.
 *
 * @param array $state What My Jetpack's cached alerts are keyed on.
 * @return array
 */
function wpcom_expiry_notices_my_jetpack_cache_key_state( $state ) {
	if ( ! is_array( $state ) || ! wpcom_expiry_notices_is_enabled_for_site() ) {
		return $state;
	}
	$state[] = get_user_meta( get_current_user_id(), Expiry_Notice_Dismiss::banner_meta_key(), true );
	return $state;
}
add_filter( 'my_jetpack_red_bubble_cache_key_state', 'wpcom_expiry_notices_my_jetpack_cache_key_state' ); // @codeCoverageIgnore

/**
 * Whether the front-end banner will render on this request.
 *
 * The one predicate the other front-end banners read to stand down. Callable
 * from `init`, so it does not ask conditional query tags.
 */
function wpcom_expiry_notices_frontend_banner_is_due(): bool {
	if ( is_admin() || is_customize_preview() || ! wpcom_expiry_notices_is_enabled_for_site() ) {
		return false;
	}
	return null !== wpcom_expiry_notices_banner_data();
}

/**
 * Take the one front-end banner slot on Simple when the expiry banner is due.
 *
 * WordPress.com's resolver shows a single banner per request, picked from a
 * fixed key list; a key it does not know leaves it nothing to show.
 *
 * @param array<string,callable>|mixed $banners Banners registered so far; another callback may have returned a non-array.
 * @return array<string,callable>|mixed
 */
function wpcom_expiry_notices_claim_wpcom_banner_slot( $banners ) {
	if ( ! is_array( $banners ) || ! wpcom_expiry_notices_frontend_banner_is_due() ) {
		return $banners;
	}
	return array( 'wpcom_expiry_banner' => '__return_null' );
}
add_filter( 'wpcom_register_banners', 'wpcom_expiry_notices_claim_wpcom_banner_slot', PHP_INT_MAX ); // @codeCoverageIgnore

/**
 * Register the dismiss meta keys, off the front end where nothing writes them.
 */
function wpcom_expiry_notices_register_meta() {
	if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	if ( ! wpcom_expiry_notices_is_enabled_for_site() ) {
		return;
	}
	Expiry_Notice_Dismiss::register_user_meta();
}
add_action( 'init', 'wpcom_expiry_notices_register_meta' ); // @codeCoverageIgnore
// `init` alone never registers these on a REST request: REST_REQUEST is defined
// on `parse_request`, after `init`, and a write to an unregistered key is a
// silent 200. Every dismissal arrives over REST.
add_action( 'rest_api_init', 'wpcom_expiry_notices_register_meta' ); // @codeCoverageIgnore

/**
 * Register the keys once more after the centralized API has switched to the
 * site. On WordPress.com the `rest_api_init` registration runs on the API's own
 * blog, before `rest_pre_dispatch` switches to the site a `/sites/{id}/` route
 * is for, so its keys carry that blog's prefix and the site's own key is
 * unregistered when the write arrives; core drops it with a 200.
 *
 * @param mixed $response Response to replace the request with, or null.
 * @return mixed
 */
function wpcom_expiry_notices_register_meta_for_request( $response ) {
	wpcom_expiry_notices_register_meta();
	return $response;
}
add_filter( 'rest_request_before_callbacks', 'wpcom_expiry_notices_register_meta_for_request' ); // @codeCoverageIgnore

/**
 * Stamp a dismissal for a user, as the surfaces ask for it over admin-ajax.
 *
 * The site's own admin-ajax rather than the REST API: on WordPress.com the
 * REST API lives on another origin, and the front end has no proxy to reach
 * it through. The dashboard still writes the same key over REST.
 *
 * @param string $meta_key The key the surface was given.
 * @param int    $user_id  The dismissing user.
 * @return array{status:int,body:array<string,string>}
 */
function wpcom_expiry_notices_dismiss( string $meta_key, int $user_id ): array {
	if ( ! wpcom_expiry_notices_is_enabled_for_site() || ! user_can( $user_id, 'manage_options' ) ) {
		return array(
			'status' => 403,
			'body'   => array( 'message' => 'forbidden' ),
		);
	}
	if ( ! Expiry_Notice_Dismiss::dismiss( $user_id, $meta_key ) ) {
		return array(
			'status' => 400,
			'body'   => array( 'message' => 'unknown notice' ),
		);
	}
	return array(
		'status' => 200,
		'body'   => array(),
	);
}

/**
 * The admin-ajax action behind wpcom_expiry_notices_dismiss().
 */
function wpcom_expiry_notices_ajax_dismiss(): void {
	check_ajax_referer( 'wpcom_expiry_notice_dismiss' );
	$meta_key = isset( $_POST['metaKey'] ) ? sanitize_text_field( wp_unslash( $_POST['metaKey'] ) ) : '';
	$result   = wpcom_expiry_notices_dismiss( $meta_key, get_current_user_id() );
	$flags    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS;
	if ( 200 !== $result['status'] ) {
		wp_send_json_error( $result['body'], $result['status'], $flags );
	}
	wp_send_json_success( $result['body'], $result['status'], $flags );
}
add_action( 'wp_ajax_wpcom_expiry_notice_dismiss', 'wpcom_expiry_notices_ajax_dismiss' ); // @codeCoverageIgnore

/**
 * The URL of the current page, for checkout to send the user back to.
 *
 * One-shot query args (`settings-updated`, `updated`, ...) are dropped so the
 * return trip doesn't replay them.
 */
function wpcom_expiry_notices_current_url(): string {
	$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- isset() is the validation; the sniff wants a second one.
	$request_uri = remove_query_arg( wp_removable_query_args(), $request_uri );

	if ( is_admin() ) {
		$admin_path = (string) wp_parse_url( admin_url(), PHP_URL_PATH );
		return 0 === strpos( $request_uri, $admin_path )
			? admin_url( substr( $request_uri, strlen( $admin_path ) ) )
			: admin_url();
	}
	return home_url( '' === $request_uri ? '/' : $request_uri );
}
