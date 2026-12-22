<?php
/**
 * Tests for the loader and the helpers every expiry-notice surface shares.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Data;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Notice_Dismiss;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Wpcom;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/expiry-notices/expiry-notices.php';
require_once __DIR__ . '/trait-expiry-notices-fixtures.php';

class Expiry_Notices_Test extends \WorDBless\BaseTestCase {
	use Expiry_Notices_Fixtures;

	public function set_up() {
		parent::set_up();
		$this->set_up_expiry_fixtures();
		set_current_screen( 'dashboard' );
	}

	public function tear_down() {
		delete_transient( 'wpcom_expiry_notices_plan_name_business-bundle_' . get_user_locale() );
		remove_all_filters( 'wpcom_expiry_notices_enabled' );
		foreach ( array( Expiry_Notice_Dismiss::META_BANNER, Expiry_Notice_Dismiss::META_MODAL, Expiry_Notice_Dismiss::META_MODAL_GRACE ) as $base ) {
			unregister_meta_key( 'user', Expiry_Notice_Dismiss::meta_key( $base ) );
		}
		$this->tear_down_expiry_fixtures();
		parent::tear_down();
	}

	public function test_the_filter_receives_both_arguments_and_can_hold_a_site_back(): void {
		$received = array();
		add_filter(
			'wpcom_expiry_notices_enabled',
			static function ( $enabled, $percentage ) use ( &$received ) {
				$received = array( $enabled, $percentage );
				return false;
			},
			10,
			2
		);

		$this->assertFalse( wpcom_expiry_notices_is_enabled_for_site() );
		$this->assertSame( array( true, 100 ), $received );
	}

	public function test_the_reverted_transfer_lookup_is_not_called_once_remembered(): void {
		// Same cache-key shape wpcom_expiry_get_reverted_transfer() uses for a blog id.
		$cache_key = 'wpcom_expiry_notices_reverted_transfer_12345';
		set_transient(
			$cache_key,
			wp_json_encode(
				array(
					'reverted_at'      => 111,
					'for_expired_plan' => true,
				),
				JSON_UNESCAPED_SLASHES
			),
			HOUR_IN_SECONDS
		);

		try {
			$lookup_called = false;
			$value         = Expiry_Wpcom::remember(
				$cache_key,
				static function () use ( &$lookup_called ): ?string {
					$lookup_called = true;
					return null;
				}
			);

			$this->assertFalse( $lookup_called, 'a remembered answer must not re-run the lookup' );
			$this->assertSame(
				array(
					'reverted_at'      => 111,
					'for_expired_plan' => true,
				),
				json_decode( (string) $value, true )
			);
		} finally {
			delete_transient( $cache_key );
		}
	}

	public function test_eligible_state_needs_an_admin_on_a_regular_site_with_a_lapsing_plan(): void {
		$this->set_purchase( 5 );
		$this->assertNotNull( wpcom_expiry_notices_eligible_state() );

		$this->set_purchase( 200 );
		$this->assertNull( wpcom_expiry_notices_eligible_state(), 'an active plan has nothing to say' );

		unset( $GLOBALS['wpcom_get_site_purchases_test_value'] );
		$this->flush_expiry_memos();
		$this->assertNull( wpcom_expiry_notices_eligible_state(), 'no purchases, no state' );

		$this->set_purchase( 5 );
		$GLOBALS['wpcom_is_vip_test_value'] = true;
		$this->flush_expiry_memos();
		$this->assertNull( wpcom_expiry_notices_eligible_state(), 'the Simple notice this replaces skipped VIP sites' );

		unset( $GLOBALS['wpcom_is_vip_test_value'] );
		wp_set_current_user( $this->subscriber_id );
		$this->flush_expiry_memos();
		$this->assertNull( wpcom_expiry_notices_eligible_state(), 'only admins are told' );
	}

	public function test_the_store_sandbox_holds_the_notices_back_on_simple(): void {
		$this->set_purchase( 5 );
		Constants::set_constant( 'IS_WPCOM', true );
		$GLOBALS['store_sandbox_test_value'] = true;
		$this->flush_expiry_memos();
		$this->assertNull( wpcom_expiry_notices_eligible_state(), 'the sandbox store has no renewal lifecycle, so its expiry data is noise' );

		Constants::set_constant( 'IS_WPCOM', false );
		$this->flush_expiry_memos();
		$this->assertNotNull( wpcom_expiry_notices_eligible_state(), 'an Atomic site never sees the sandbox' );
	}

	public function test_registers_the_dismiss_meta_in_admin_but_not_on_the_front_end(): void {
		set_current_screen( 'front' );
		wpcom_expiry_notices_register_meta();
		$this->assertArrayNotHasKey( Expiry_Notice_Dismiss::banner_meta_key(), get_registered_meta_keys( 'user' ) );

		set_current_screen( 'dashboard' );
		wpcom_expiry_notices_register_meta();
		$registered = get_registered_meta_keys( 'user' );
		foreach ( array( Expiry_Notice_Dismiss::META_BANNER, Expiry_Notice_Dismiss::META_MODAL, Expiry_Notice_Dismiss::META_MODAL_GRACE ) as $base ) {
			$this->assertArrayHasKey( Expiry_Notice_Dismiss::meta_key( $base ), $registered );
		}
	}

	public function test_registers_meta_on_rest_api_init(): void {
		$this->assertNotFalse(
			has_action( 'rest_api_init', 'wpcom_expiry_notices_register_meta' ),
			'the meta keys must also register on rest_api_init, or dismissals silently no-op'
		);
	}

	public function test_current_url_drops_one_shot_query_args(): void {
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?post_type=page&settings-updated=true';
		$this->assertSame( admin_url( 'edit.php?post_type=page' ), wpcom_expiry_notices_current_url() );

		set_current_screen( 'front' );
		$_SERVER['REQUEST_URI'] = '/about/?utm_source=x&updated=1';
		$this->assertSame( home_url( '/about/?utm_source=x' ), wpcom_expiry_notices_current_url() );
	}

	/**
	 * A state for the copy helpers, with the plan name for its slug already remembered.
	 *
	 * @param array<string,mixed> $overrides State fields to set.
	 */
	private function message_state( array $overrides = array() ): array {
		set_transient( 'wpcom_expiry_notices_plan_name_business-bundle_' . get_user_locale(), 'Business', HOUR_IN_SECONDS );
		return array_merge(
			array(
				'state'          => Expiry_Data::STATE_APPROACHING,
				'expiry_ts'      => time() + ( 45 * DAY_IN_SECONDS ),
				'days_remaining' => 45,
				'product_slug'   => 'business-bundle',
				'auto_renew'     => false,
			),
			$overrides
		);
	}

	public function test_heading_names_the_plan_and_the_time_left(): void {
		$cases = array(
			'Your Business plan expires in 45 days'    => array(),
			'Your Business plan expires in 1 day'      => array( 'days_remaining' => 1 ),
			'Your Business plan expires today'         => array( 'days_remaining' => 0 ),
			'Your Business plan has 45 days remaining' => array( 'auto_renew' => true ),
			'Your Business plan has expired'           => array(
				'state'          => Expiry_Data::STATE_EXPIRED_GRACE,
				'days_remaining' => -5,
			),
			'Your plan expires in 45 days'             => array( 'product_slug' => 'mystery-bundle' ),
		);
		foreach ( $cases as $expected => $overrides ) {
			$this->assertSame( $expected, wpcom_expiry_notices_banner_heading( $this->message_state( $overrides ) ) );
		}

		// West of UTC the displayed date can pass before billing's day ends: still "today".
		$this->assertSame( 'Your Business plan expires today', wpcom_expiry_notices_banner_heading( $this->message_state( array( 'days_remaining' => -1 ) ) ) );

		// The day of expiry is never "expired", and never a neutral countdown either.
		$this->assertSame(
			'Your Business plan expires today',
			wpcom_expiry_notices_banner_heading(
				$this->message_state(
					array(
						'days_remaining' => 0,
						'auto_renew'     => true,
					)
				)
			)
		);
	}

	public function test_body_describes_each_stage(): void {
		$cases = array(
			array(
				array( 'days_remaining' => 5 ),
				'Your site will move to the Free plan and you’ll lose plugins, custom themes, and 50 GB of storage. Renew now to keep everything in place.',
			),
			array(
				array( 'days_remaining' => 0 ),
				'Unless you renew your plan, your site will move to the Free plan, and you’ll lose plugins, custom themes, and 50 GB of storage. Renew now to keep everything in place.',
			),
			array(
				array( 'days_remaining' => -1 ),
				'Unless you renew your plan, your site will move to the Free plan, and you’ll lose plugins, custom themes, and 50 GB of storage. Renew now to keep everything in place.',
			),
			array(
				array( 'auto_renew' => true ),
				'If renewal doesn’t go through, your site will move to the Free plan, and you’ll lose access to plugins, custom themes, and 50 GB of storage.',
			),
			array(
				array(
					'days_remaining' => 5,
					'auto_renew'     => true,
				),
				'If renewal doesn’t go through, your site will move to the Free plan and you’ll lose plugins, custom themes, and 50 GB of storage. Renew now to keep everything in place.',
			),
			array(
				array(
					'days_remaining' => 0,
					'auto_renew'     => true,
				),
				'If renewal doesn’t go through, your site will move to the Free plan and you’ll lose plugins, custom themes, and 50 GB of storage. Renew now to keep everything in place.',
			),
			array(
				array(
					'state'          => Expiry_Data::STATE_EXPIRED_GRACE,
					'days_remaining' => -5,
					'auto_renew'     => true,
				),
				'If renewal doesn’t go through, your site will move to the Free plan. That means losing plugins, custom themes, and 50 GB of storage. But it’s not too late. Renew now to keep your site as it is.',
			),
			array(
				array(
					'state'          => Expiry_Data::STATE_EXPIRED_GRACE,
					'days_remaining' => -5,
				),
				'Your site will move to the Free plan. That means losing plugins, custom themes, and 50 GB of storage. But it’s not too late. Renew now to keep your site as it is.',
			),
			array(
				array(
					'state'          => Expiry_Data::STATE_EXPIRED,
					'days_remaining' => -45,
				),
				'Your site has been moved to the Free plan and set to private. You no longer have access to plugins, custom themes, or 50 GB of storage. Contact support to get help restoring it.',
			),
			array(
				array( 'product_slug' => 'mystery-bundle' ),
				'Your site will move to the Free plan, which means you’ll lose access to plugins, custom themes, and additional storage.',
			),
		);
		update_option( 'date_format', '' );
		foreach ( $cases as list( $overrides, $expected ) ) {
			$this->assertSame( $expected, wpcom_expiry_notices_banner_body( $this->message_state( $overrides ), true ) );
		}

		$this->assertSame(
			'This plan was purchased by a different WordPress.com account. To manage this plan, log in to that account or contact the account owner.',
			wpcom_expiry_notices_banner_body( $this->message_state(), false )
		);
	}

	public function test_the_early_reminder_names_the_expiry_date_when_it_can(): void {
		$state = $this->message_state( array( 'expiry_ts' => 1767225600 ) ); // 2026-01-01.

		update_option( 'date_format', 'F j, Y' );
		$this->assertSame(
			'After January 1, 2026, your site will move to the Free plan, which means you’ll lose access to plugins, custom themes, and 50 GB of storage.',
			wpcom_expiry_notices_banner_body( $state, true )
		);

		update_option( 'date_format', '' );
		$this->assertStringStartsWith( 'Your site will move to the Free plan,', wpcom_expiry_notices_banner_body( $state, true ) );
	}

	public function test_the_early_reminder_dates_the_start_of_billings_day_in_the_site_timezone(): void {
		$state = $this->message_state( array( 'expiry_ts' => 1767311999 ) ); // 2026-01-01 23:59:59 UTC.

		update_option( 'date_format', 'F j, Y' );
		$expected = array(
			'Europe/Rome'     => 'After January 1, 2026,',
			'America/Chicago' => 'After December 31, 2025,',
		);
		$original = get_option( 'timezone_string' );
		try {
			foreach ( $expected as $timezone => $start ) {
				update_option( 'timezone_string', $timezone );
				$this->assertStringStartsWith( $start, wpcom_expiry_notices_banner_body( $state, true ), "wrong date in {$timezone}" );
			}
		} finally {
			update_option( 'timezone_string', $original );
		}
	}

	public function test_after_the_revert_the_body_and_cta_ask_for_support(): void {
		$state = $this->message_state(
			array(
				'state'          => Expiry_Data::STATE_EXPIRED,
				'days_remaining' => -15,
				'product_slug'   => '',
			)
		);

		$this->assertSame(
			'Your site has been moved to the Free plan and set to private. You no longer have access to plugins, custom themes, or additional storage. Contact support to get help restoring it.',
			wpcom_expiry_notices_banner_body( $state, true )
		);
		$this->assertSame( 'Your plan has expired', wpcom_expiry_notices_expired_heading( $state ) );

		$cta = wpcom_expiry_notices_banner_urls( $state, '' )['primary'];
		$this->assertSame( 'Contact support', $cta['label'] );
		$this->assertSame( 'My plan expired and I need your help getting it restored.', $cta['message'] );
		$this->assertStringContainsString( 'wordpress.com/help', $cta['url'] );
	}

	public function test_a_present_purchase_past_its_date_keeps_the_grace_copy_on_atomic(): void {
		Constants::set_constant( 'IS_ATOMIC', true );
		$state = $this->message_state(
			array(
				'state'          => Expiry_Data::STATE_EXPIRED_GRACE,
				'days_remaining' => -45,
			)
		);

		$this->assertStringStartsWith( 'Your site will move to the Free plan.', wpcom_expiry_notices_banner_body( $state, true ) );
		$this->assertSame( 'Renew now', wpcom_expiry_notices_banner_urls( $state, '' )['primary']['label'] );
	}

	public function test_the_keys_are_registered_again_once_the_api_has_switched_to_the_site(): void {
		$this->assertNotFalse( has_filter( 'rest_request_before_callbacks', 'wpcom_expiry_notices_register_meta_for_request' ) );

		$key = Expiry_Notice_Dismiss::banner_meta_key();
		$this->assertFalse( registered_meta_key_exists( 'user', $key ) );

		$response = new \WP_REST_Response();
		$this->assertSame( $response, wpcom_expiry_notices_register_meta_for_request( $response ) );
		$this->assertTrue( registered_meta_key_exists( 'user', $key ) );
	}

	public function test_the_dismiss_request_needs_an_admin_and_a_known_key(): void {
		$key = Expiry_Notice_Dismiss::banner_meta_key();

		$this->assertSame( 403, wpcom_expiry_notices_dismiss( $key, $this->subscriber_id )['status'] );
		$this->assertSame( '', get_user_meta( $this->subscriber_id, $key, true ) );

		$this->assertSame( 400, wpcom_expiry_notices_dismiss( 'description', $this->admin_id )['status'] );

		$this->assertSame( 200, wpcom_expiry_notices_dismiss( $key, $this->admin_id )['status'] );
		$this->assertEqualsWithDelta( time(), (int) get_user_meta( $this->admin_id, $key, true ), 2 );
	}

	public function test_the_sentence_joins_heading_and_body(): void {
		$this->assertSame(
			'Your Business plan expires in 5 days. Your site will move to the Free plan and you’ll lose plugins, custom themes, and 50 GB of storage. Renew now to keep everything in place.',
			wpcom_expiry_notices_banner_sentence( $this->message_state( array( 'days_remaining' => 5 ) ), true )
		);
	}

	public function test_my_jetpack_gets_this_notice_for_the_plan_and_none_when_it_is_not_due(): void {
		set_current_screen( 'jetpack_page_my-jetpack' );
		$alerts = array(
			'business-bundle--plan_expiring_soon'    => array( 'product_slug' => 'business-bundle' ),
			'jetpack_backup_t1_yearly--plan_expired' => array( 'product_slug' => 'jetpack_backup_t1_yearly' ),
		);

		$this->set_purchase( 45 );
		$this->assertSame(
			array( 'jetpack_backup_t1_yearly--plan_expired' ),
			array_keys( wpcom_expiry_notices_my_jetpack_plan_alerts( $alerts ) )
		);

		$this->set_purchase( 5 );
		$filtered = wpcom_expiry_notices_my_jetpack_plan_alerts( $alerts );
		$notice   = $filtered['business-bundle--plan_expiring_soon']['wpcom_plan_notice'];
		$this->assertStringContainsString( '5 days', $notice['title'] );
		$this->assertSame( 'Renew now', $notice['actions'][0]['label'] );
		$this->assertStringContainsString( rawurlencode( 'page=my-jetpack' ), $notice['actions'][0]['url'] );
		$this->assertSame( 'my_jetpack', $notice['track_props']['surface'] );
		$this->assertArrayNotHasKey( 'wpcom_plan_notice', $filtered['jetpack_backup_t1_yearly--plan_expired'] );

		$this->set_purchase( -5 );
		$this->act_as_non_owner();
		$notice = wpcom_expiry_notices_my_jetpack_plan_alerts( $alerts )['business-bundle--plan_expired']['wpcom_plan_notice'];
		$this->assertSame( array(), $notice['actions'] );
	}

	public function test_dismissing_the_banner_changes_my_jetpacks_cache_key(): void {
		$before = wpcom_expiry_notices_my_jetpack_cache_key_state( array() );

		wpcom_expiry_notices_dismiss( Expiry_Notice_Dismiss::banner_meta_key(), $this->admin_id );

		$this->assertNotSame( $before, wpcom_expiry_notices_my_jetpack_cache_key_state( array() ) );
	}
}
