<?php
/**
 * Tests for the Google Analytics settings panel entry.
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Admin_UI\Admin_Shell;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/stubs/class-ga-manager.php';
require_once __DIR__ . '/stubs/wpcom-site-has-feature.php';

/**
 * Tests Google_Analytics_Settings.
 */
class Google_Analytics_Settings_Test extends BaseTestCase {

	const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . Initializer::SETTINGS_CONSOLIDATION_FLAG;

	/**
	 * An administrator on a site whose plan includes Google Analytics, with the flag on.
	 */
	public function set_up() {
		parent::set_up();
		Feature_Flags::reset();
		Initializer::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_true' );
		$GLOBALS['my_jetpack_test_site_features'] = array( 'google-analytics' );
		wp_set_current_user( $this->user( 'administrator' ) );
	}

	/**
	 * Undo the flag, the plan, the host's answer, offline mode and the stored settings.
	 */
	public function tear_down() {
		remove_filter( self::FLAG_FILTER, '__return_true' );
		remove_filter( self::FLAG_FILTER, '__return_false' );
		remove_all_filters( 'jetpack_feature_upgrade' );
		remove_all_filters( 'jetpack_offline_mode' );
		Status_Cache::clear();
		unset( $GLOBALS['my_jetpack_test_site_features'] );
		delete_option( 'jetpack_wga' );
		Feature_Flags::reset();
		parent::tear_down();
	}

	/**
	 * Create a user with a role, or reuse the one an earlier test created.
	 *
	 * @param string $role The role.
	 * @return int The user ID.
	 */
	private function user( $role ) {
		$id = wp_insert_user(
			array(
				'user_login' => "ga_$role",
				'user_pass'  => 'pass',
				'role'       => $role,
			)
		);

		return is_wp_error( $id ) ? username_exists( "ga_$role" ) : $id;
	}

	/**
	 * Answer `jetpack_feature_upgrade` for Google Analytics as a host would.
	 *
	 * @param array $answer What the host merges into the upgrade.
	 */
	private function answer_upgrade( array $answer ) {
		add_filter(
			'jetpack_feature_upgrade',
			static function ( $upgrade, $slug ) use ( $answer ) {
				return Google_Analytics_Settings::SLUG === $slug ? $answer + $upgrade : $upgrade;
			},
			10,
			2
		);
	}

	/**
	 * Each case removes one condition from the panel's row, on a plan with the feature, or the upgrade's, on one without.
	 *
	 * @return array
	 */
	public static function provide_missing_conditions() {
		return array(
			'plan without the feature' => array( 'feature', true ),
			'editor'                   => array( 'role', true ),
			'flag off'                 => array( 'flag', true ),
			'offline'                  => array( 'offline', true ),
			'upgrade row, editor'      => array( 'role', false ),
			'upgrade row, flag off'    => array( 'flag', false ),
			'upgrade row, offline'     => array( 'offline', false ),
		);
	}

	/**
	 * Both rows need the flag, an administrator and an online site; the panel's also needs the plan feature.
	 *
	 * @param string $missing  The condition to remove.
	 * @param bool   $has_plan Whether the plan includes the feature, which makes the row the panel's.
	 * @dataProvider provide_missing_conditions
	 */
	#[DataProvider( 'provide_missing_conditions' )]
	public function test_rows_need_flag_admin_and_online_site( $missing, $has_plan ) {
		if ( ! $has_plan ) {
			$GLOBALS['my_jetpack_test_site_features'] = array();
			$this->answer_upgrade( array( 'url' => 'https://wordpress.com/setup/plan-upgrade' ) );
		}
		$this->assertSame( array( 'google-analytics' ), array_column( Main_Features::get_settings_entries(), 'slug' ) );

		if ( 'feature' === $missing ) {
			$GLOBALS['my_jetpack_test_site_features'] = array();
		} elseif ( 'role' === $missing ) {
			wp_set_current_user( $this->user( 'editor' ) );
		} elseif ( 'flag' === $missing ) {
			remove_filter( self::FLAG_FILTER, '__return_true' );
			add_filter( self::FLAG_FILTER, '__return_false' );
		} else {
			add_filter( 'jetpack_offline_mode', '__return_true' );
			Status_Cache::clear();
		}

		$this->assertFalse( Google_Analytics_Settings::is_available() );
		$this->assertSame( array(), Main_Features::get_settings_entries() );
		$this->assertFalse( Main_Features::offers_google_analytics_upgrade() );
	}

	/**
	 * What the host answers for a plan without Google Analytics, and the upgrade the row carries.
	 *
	 * @return array
	 */
	public static function provide_host_answers() {
		$plans = array(
			'path' => '',
			'name' => 'WordPress.com',
			'url'  => 'https://wordpress.com/setup/plan-upgrade?feature=google-analytics',
		);

		return array(
			'its plans'       => array( $plans, $plans ),
			'nothing to sell' => array( array( 'url' => '' ), null ),
			'no answer'       => array( array(), null ),
		);
	}

	/**
	 * Without the plan feature the row stays only where the host sells a plan with it, offering that in place of the panel.
	 *
	 * @param array      $answer   What the host's filter merges into the upgrade.
	 * @param array|null $expected The row's upgrade, or null for no row.
	 * @dataProvider provide_host_answers
	 */
	#[DataProvider( 'provide_host_answers' )]
	public function test_plan_without_the_feature_lists_the_row_with_the_hosts_upgrade( $answer, $expected ) {
		$GLOBALS['my_jetpack_test_site_features'] = array();
		$this->answer_upgrade( $answer );

		$entries = Main_Features::get_settings_entries();

		$this->assertSame( null === $expected ? array() : array( 'inactive' ), array_column( $entries, 'status' ) );
		$this->assertSame( $expected, $entries[0]['upgrade'] ?? null );
		$this->assertSame( null !== $expected, Main_Features::offers_google_analytics_upgrade() );
	}

	/**
	 * Switch and ID combinations, and the row status each gives.
	 *
	 * @return array
	 */
	public static function provide_entry_statuses() {
		return array(
			'off'           => array(
				array(
					'is_active' => false,
					'code'      => 'G-X1',
				),
				'inactive',
			),
			'on with an ID' => array(
				array(
					'is_active' => true,
					'code'      => 'G-X1',
				),
				'active',
			),
			'on without ID' => array( array( 'is_active' => true ), 'needs-setup' ),
		);
	}

	/**
	 * On without a Measurement ID prints no tag, so the row must not say Active.
	 *
	 * @param array  $stored   The stored settings.
	 * @param string $expected The row status.
	 * @dataProvider provide_entry_statuses
	 */
	#[DataProvider( 'provide_entry_statuses' )]
	public function test_entry_status_needs_both_the_switch_and_an_id( $stored, $expected ) {
		update_option( 'jetpack_wga', $stored );

		$this->assertSame( $expected, Google_Analytics_Settings::get_entry()['status'] );
	}

	public function test_script_data_tells_the_settings_page_where_google_analytics_went() {
		$_GET['page'] = 'jetpack';
		$where        = static function () {
			$data = Initializer::add_admin_script_data( array() )['myJetpack'];
			return array( $data['googleAnalyticsPanel'], $data['googleAnalyticsUpgrade'] );
		};
		$translate    = static function ( $translation, $text, $domain ) {
			return 'Google Analytics' === $text && 'jetpack-my-jetpack' === $domain ? 'Google アナリティクス' : $translation;
		};
		try {
			$this->assertSame( array( Initializer::get_settings_panel_url( 'google-analytics' ), false ), $where() );

			$GLOBALS['my_jetpack_test_site_features'] = array();
			$this->assertSame( array( false, false ), $where() );

			$this->answer_upgrade( array( 'url' => 'https://wordpress.com/setup/plan-upgrade' ) );
			add_filter( 'gettext', $translate, 10, 3 );
			$this->assertSame( array( false, admin_url( 'admin.php?page=my-jetpack#/features?search=' . rawurlencode( 'Google アナリティクス' ) ) ), $where() );
		} finally {
			remove_filter( 'gettext', $translate );
			unset( $_GET['page'] );
		}
	}

	public function test_script_data_reaches_settings_opened_in_the_admin_shell() {
		$_REQUEST['action'] = Admin_Shell::GUEST_ACTION;
		add_filter( 'wp_doing_ajax', '__return_true' );
		try {
			$_GET['member'] = 'jetpack-social';
			$this->assertArrayNotHasKey( 'googleAnalyticsPanel', Initializer::add_admin_script_data( array() )['myJetpack'] );

			$_GET['member'] = 'jetpack-settings';
			$this->assertSame( Initializer::get_settings_panel_url( 'google-analytics' ), Initializer::add_admin_script_data( array() )['myJetpack']['googleAnalyticsPanel'] );
		} finally {
			remove_filter( 'wp_doing_ajax', '__return_true' );
			unset( $_REQUEST['action'], $_GET['member'] );
		}
	}

	public function test_save_keeps_the_keys_the_panel_does_not_show_and_rejects_a_bad_id() {
		update_option(
			'jetpack_wga',
			array(
				'code'               => 'G-OLD',
				'is_active'          => true,
				'honor_dnt'          => true,
				'ec_track_purchases' => true,
			)
		);

		$this->assertTrue(
			Google_Analytics_Settings::update(
				array(
					'code'    => ' G-NEW123 ',
					'unknown' => 'x',
				)
			)
		);
		$this->assertSame(
			array(
				'code'               => 'G-NEW123',
				'is_active'          => true,
				'honor_dnt'          => true,
				'ec_track_purchases' => true,
			),
			get_option( 'jetpack_wga' )
		);

		$this->assertInstanceOf( \WP_Error::class, Google_Analytics_Settings::update( array( 'code' => 'G-NEW123 extra' ) ) );
		$this->assertSame( 'G-NEW123', get_option( 'jetpack_wga' )['code'] );
	}
}
