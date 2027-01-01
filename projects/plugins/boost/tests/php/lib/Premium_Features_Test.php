<?php

namespace Automattic\Jetpack_Boost\Tests\Lib;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Boost_Core\Lib\Boost_API;
use Automattic\Jetpack\Boost_Core\Lib\Transient;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\My_Jetpack\Product;
use Automattic\Jetpack_Boost\Admin\Admin;
use Automattic\Jetpack_Boost\Data_Sync\Getting_Started_Entry;
use Automattic\Jetpack_Boost\Data_Sync\Modules_State_Entry;
use Automattic\Jetpack_Boost\Data_Sync\Performance_History_Entry;
use Automattic\Jetpack_Boost\Lib\Analytics;
use Automattic\Jetpack_Boost\Lib\Connection;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Regenerate;
use Automattic\Jetpack_Boost\Lib\Premium_Features;
use Automattic\Jetpack_Boost\Lib\Status;
use Automattic\Jetpack_Boost\Modules\Module;
use Automattic\Jetpack_Boost\Modules\Modules_Setup;
use Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS\Cloud_CSS;
use Automattic\Jetpack_Boost\Modules\Optimizations\Critical_CSS\Critical_CSS;
use Automattic\Jetpack_Boost\Modules\Optimizations\Image_CDN\Quality_Settings;
use Automattic\Jetpack_Boost\Modules\Optimizations\Minify\Minify_JS;
use Automattic\Jetpack_Boost\Tests\Base_TestCase;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

class Premium_Features_Test extends Base_TestCase {
	private $options      = array();
	private $api_response = array();
	private $api_calls;
	private $original_get;
	private $site_features;
	private $site_feature_lookups;
	private $option_reads;

	protected function set_up() {
		parent::set_up();
		$this->options              = array();
		$this->api_calls            = 0;
		$this->original_get         = $_GET;
		$this->api_response         = array();
		$this->site_features        = null;
		$this->site_feature_lookups = 0;
		$this->option_reads         = array();
		if ( ! defined( 'DAY_IN_SECONDS' ) ) {
			define( 'DAY_IN_SECONDS', 86400 );
		}
		if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
			define( 'MINUTE_IN_SECONDS', 60 );
		}
		\Patchwork\redefine(
			Boost_API::class . '::get',
			function () {
				++$this->api_calls;
				return $this->api_response;
			}
		);
		\Patchwork\redefine( Connection::class . '::is_connected', \Patchwork\always( true ) );
		\Patchwork\redefine(
			Product::class . '::get_site_features_from_wpcom',
			function () {
				++$this->site_feature_lookups;
				return $this->site_features;
			}
		);
		Functions\when( 'sanitize_title' )->returnArg();
		Functions\when( 'post_type_exists' )->justReturn( true );
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'get_option' )->alias(
			function ( $name, $fallback = false ) {
				$this->option_reads[] = $name;
				return $this->options[ $name ] ?? $fallback;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				if ( $value === ( $this->options[ $name ] ?? false ) ) {
					return false;
				}
				$changed                = ! isset( $this->options[ $name ] ) || $this->options[ $name ] !== $value;
				$this->options[ $name ] = $value;
				return $changed;
			}
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				if ( isset( $this->options[ $name ] ) ) {
					return false;
				}
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->options[ $name ] );
			}
		);
		Functions\when( 'jetpack_boost_ds_set' )->alias(
			function ( $key, $value ) {
				return update_option( 'jetpack_boost_ds_' . $key, $value );
			}
		);
		Transient::set( Premium_Features::TRANSIENT_KEY, array(), 3600 );
	}

	protected function tear_down() {
		$_GET = $this->original_get;
		$this->start_new_request();
		parent::tear_down();
	}

	private function start_new_request() {
		$features = new \ReflectionProperty( Premium_Features::class, 'request_features' );
		if ( PHP_VERSION_ID < 80100 ) {
			$features->setAccessible( true );
		}
		$features->setValue( null, array() );
	}

	private function observe_plan( $features, $modern = true ) {
		$this->api_response = $features;
		Premium_Features::clear_cache();
		Functions\when( 'current_user_can' )->justReturn( true );
		$this->dashboard_admin( $modern )->admin_init();
	}

	private function dashboard_admin( $modern ) {
		$admin  = new Admin();
		$loaded = new \ReflectionProperty( Admin::class, 'dashboard_build_loaded' );
		if ( PHP_VERSION_ID < 80100 ) {
			$loaded->setAccessible( true );
		}
		$loaded->setValue( $admin, $modern );
		return $admin;
	}

	private function connect_with_plan( $features ) {
		$connected          = false;
		$baseline           = null;
		$this->api_response = false;
		$this->observe_plan( false );
		$this->assertFalse( get_option( Premium_Features::CLOUD_CSS_BASELINE_OPTION ) );
		\Patchwork\redefine(
			Connection::class . '::is_connected',
			function () use ( &$connected ) {
				return $connected;
			}
		);
		\Patchwork\redefine( Connection::class . '::initialize_deactivate_disconnect', \Patchwork\always( null ) );
		\Patchwork\redefine( Analytics::class . '::record_user_event', \Patchwork\always( null ) );
		\Patchwork\redefine( Performance_History_Entry::class . '::clear_cache', \Patchwork\always( null ) );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Actions\expectAdded( 'jetpack_site_registered' )->once()->with(
			Mockery::on(
				function ( $callback ) use ( &$baseline ) {
					$baseline = $callback;
					return is_callable( $callback ); }
			),
			20,
			0
		);
		$connection = new Connection();
		$connection->init();
		$this->assertFalse( $connection->is_connected() );
		\Patchwork\redefine(
			Manager::class . '::register',
			function () use ( &$connected, &$baseline ) {
				if ( ! is_callable( $baseline ) ) {
					throw new \LogicException( 'The connection baseline hook was not registered.' );
				}
				$connected = true;
				$baseline();
				return true;
			}
		);
		$this->api_response = $features;
		$connection->register();
		$this->assertTrue( $connection->is_connected() );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
	}

	public function test_new_site_connects_free_then_upgrades_before_another_boost_page_load() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true );
		$this->connect_with_plan( array() );
		$this->assertSame( 'free', get_option( Premium_Features::CLOUD_CSS_BASELINE_OPTION ) );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertTrue( ( new Status( 'cloud_css' ) )->get() );
		$this->assertTrue( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_site_already_premium_when_it_connects_keeps_its_setting() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->never();
		$this->connect_with_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertSame( 'premium', get_option( Premium_Features::CLOUD_CSS_BASELINE_OPTION ) );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
	}

	public function test_enables_cloud_css_when_feature_first_appears() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true );
		$this->observe_plan( array() );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertTrue( ( new Status( 'cloud_css' ) )->get() );
		$this->assertTrue( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_upgrade_without_dashboard_build_enables_cloud_css_without_queuing_a_confirmation() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true );
		$this->observe_plan( array(), false );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ), false );
		$this->assertTrue( ( new Status( 'cloud_css' ) )->get() );
		$this->assertTrue( get_option( Premium_Features::CLOUD_CSS_ACTIVATED_OPTION ) );
		$this->assertSame( 'free', get_option( Premium_Features::CLOUD_CSS_BASELINE_OPTION ) );
		$this->assertFalse( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertTrue( ( new Status( 'cloud_css' ) )->get() );
		$this->assertFalse( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_cloud_css_disabled_after_upgrade_stays_off_on_reload() {
		$this->observe_plan( array() );
		$this->api_response  = array( Premium_Features::CLOUD_CSS );
		$this->site_features = array( 'active' => $this->api_response );
		Premium_Features::refresh_if_contradicted();

		$status = new Status( Cloud_CSS::get_slug() );
		$status->set( true );
		$status->set( false );

		$this->start_new_request();
		$this->dashboard_admin( true )->admin_init();
		$this->assertFalse( $status->get() );
		$this->assertFalse( get_option( Premium_Features::CLOUD_CSS_ACTIVATED_OPTION ) );
	}

	public function test_manual_disable_survives_refresh_and_plan_lapse_and_return() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true );
		$this->observe_plan( array() );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		( new Status( 'cloud_css' ) )->set( false );
		update_option( 'jetpack_boost_ds_cloud_css_upgrade_notice', false );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->observe_plan( array() );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
		$this->assertFalse( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_free_site_keeps_cloud_css_off_without_confirmation() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->never();
		$this->observe_plan( array() );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
		$this->assertFalse( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_failed_fetch_is_cached_briefly_without_recording_a_baseline() {
		$this->api_response = false;
		Premium_Features::clear_cache();
		Premium_Features::enable_cloud_css_after_upgrade();
		for ( $request = 0; $request < 3; ++$request ) {
			Premium_Features::get_features();
			Premium_Features::enable_cloud_css_after_upgrade();
		}
		$this->assertSame( 1, $this->api_calls );
		$this->assertFalse( get_option( Premium_Features::CLOUD_CSS_BASELINE_OPTION ) );
		$this->api_response = array( Premium_Features::CLOUD_CSS );
		$key                = Transient::key( Premium_Features::TRANSIENT_KEY );
		$this->assertEqualsWithDelta( 5 * MINUTE_IN_SECONDS, $this->options[ $key ]['expire'] - time(), 5 );
		// Expiry uses expire < time(), so step one second past the five-minute lifetime.
		$this->options[ $key ]['expire'] -= 5 * MINUTE_IN_SECONDS + 1;
		$this->start_new_request();
		Premium_Features::enable_cloud_css_after_upgrade();
		$this->assertTrue( Premium_Features::has_feature( Premium_Features::CLOUD_CSS ) );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
		$this->assertEqualsWithDelta( 3 * DAY_IN_SECONDS, $this->options[ $key ]['expire'] - time(), 5 );
	}

	public function test_module_availability_checks_fetch_plan_once_when_the_cache_write_is_not_visible() {
		Premium_Features::clear_cache();
		$this->api_response = Mockery::mock( 'WP_Error' );
		Functions\when( 'update_option' )->justReturn( false );

		$this->assertTrue( Critical_CSS::is_available() );
		$this->assertFalse( Cloud_CSS::is_available() );
		$this->assertFalse( Quality_Settings::is_available() );
		$this->assertSame( 1, $this->api_calls );
	}

	public function test_force_disabled_module_keeps_the_upgrade_unclaimed() {
		$this->observe_plan( array() );
		$_GET[ Module::DISABLE_MODULE_QUERY_VAR ] = 'all';
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertFalse( get_option( Premium_Features::CLOUD_CSS_ACTIVATED_OPTION ) );
	}

	public function test_registered_boost_page_refreshes_stale_plan_before_module_state_and_requests_generation() {
		$modules   = new class() extends Modules_Setup {
			public function get_available_modules() {
				$cloud = new Module( new Cloud_CSS() );
				return $cloud->is_available() ? array( 'cloud_css' => $cloud ) : array();
			}
			public function get_available_submodules() {
				return array();
			}
			public function can_module_run( $module ) {
				return $module->is_available();
			}
		};
		$requested = 0;
		\Patchwork\redefine(
			Regenerate::class . '::start',
			function () use ( &$requested ) {
				++$requested;
			}
		);
		\Patchwork\redefine( Analytics::class . '::record_user_event', \Patchwork\always( null ) );
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true )->whenHappen(
			function ( $slug, $active ) use ( $modules ) {
				$modules->on_module_status_update( $slug, $active );
			}
		);
		\Patchwork\redefine( Admin_Menu::class . '::add_menu', \Patchwork\always( 'boost-test-page' ) );
		Functions\when( '__' )->returnArg();
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( true );
		if ( ! defined( 'JETPACK_BOOST_SLUG' ) ) {
			define( 'JETPACK_BOOST_SLUG', 'jetpack-boost' );
		}
		$callback = null;
		Actions\expectAdded( 'load-boost-test-page' )->once()->with(
			Mockery::on(
				function ( $handler ) use ( &$callback ) {
					$callback = $handler;
					return is_callable( $handler );
				}
			)
		);
		$this->dashboard_admin( true )->handle_admin_menu();
		$this->assertIsCallable( $callback );
		$callback();
		$entry = new Modules_State_Entry( array( Cloud_CSS::class ) );
		$entry->get();
		$this->api_response = array( Premium_Features::CLOUD_CSS );
		$callback();
		$this->assertSame(
			array(
				'active'     => true,
				'available'  => true,
				'can_manage' => true,
			),
			$entry->get()['cloud_css']
		);
		$this->assertTrue( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
		$this->assertSame( 1, $requested );
	}

	public function test_existing_premium_site_keeps_cloud_css_off_even_after_plan_returns() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->never();
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->observe_plan( array() );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
		$this->assertFalse( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_stored_manual_disable_before_free_baseline_survives_plan_return() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->never();
		$status = new Status( Cloud_CSS::get_slug() );
		$status->set( true );
		$status->set( false );
		$this->observe_plan( array() );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertFalse( $status->get() );
		$this->assertFalse( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	public function test_free_site_saves_another_module_before_baseline_then_upgrades() {
		$entry                         = new Modules_State_Entry( array( Cloud_CSS::class, Minify_JS::class ) );
		$states                        = $entry->get();
		$states['minify_js']['active'] = true;
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'minify_js', true );
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true );
		$entry->set( $states );
		$this->assertNull( get_option( Status::get_option_name( Cloud_CSS::get_slug() ), null ) );
		$this->observe_plan( array() );
		$this->observe_plan( array( Premium_Features::CLOUD_CSS ) );
		$this->assertTrue( ( new Status( Cloud_CSS::get_slug() ) )->get() );
		$this->assertTrue( get_option( 'jetpack_boost_ds_cloud_css_upgrade_notice' ) );
	}

	/**
	 * @dataProvider provide_unavailable_cloud_css_saves
	 * @param bool      $stored_active          Saved Cloud CSS setting before the request.
	 * @param bool|null $cloud_css_toggle       New Cloud CSS setting, or null when toggling another module.
	 * @param bool      $plan_available_on_load Whether the plan is available when Settings loads.
	 * @param bool      $plan_available_at_save Whether the plan is available when Settings saves.
	 */
	#[DataProvider( 'provide_unavailable_cloud_css_saves' )]
	public function test_saving_module_state_with_unavailable_cloud_css( $stored_active, $cloud_css_toggle, $plan_available_on_load, $plan_available_at_save ) {
		$status = new Status( Cloud_CSS::get_slug() );
		$status->set( $stored_active );
		Premium_Features::clear_cache();
		$this->api_response = $plan_available_on_load ? array( Premium_Features::CLOUD_CSS ) : false;

		$entry  = new Modules_State_Entry( array( Cloud_CSS::class, Minify_JS::class ) );
		$states = $entry->get();
		if ( null === $cloud_css_toggle ) {
			$states['minify_js']['active'] = true;
		} else {
			$states['cloud_css']['active'] = $cloud_css_toggle;
		}
		if ( $plan_available_on_load !== $plan_available_at_save ) {
			$this->api_response              = $plan_available_at_save ? array( Premium_Features::CLOUD_CSS ) : false;
			$key                             = Transient::key( Premium_Features::TRANSIENT_KEY );
			$this->options[ $key ]['expire'] = time() - 1;
			$this->start_new_request();
			Premium_Features::get_features();
		}
		$entry->set( $states );

		$this->assertSame( $cloud_css_toggle ?? $stored_active, $status->get() );
	}

	public static function provide_unavailable_cloud_css_saves() {
		return array(
			'settings during a failed plan check'    => array( true, null, false, false ),
			'stale settings after plan recovery'     => array( true, null, false, true ),
			'explicit enable after purchase'         => array( false, true, false, false ),
			'explicit disable during a plan failure' => array( true, false, true, false ),
		);
	}

	/**
	 * @dataProvider provide_site_features
	 * @param array      $cached        Features Boost cached.
	 * @param array|null $site_features What My Jetpack reports for the site.
	 * @param bool       $connected     Whether the site is connected.
	 * @param int        $fetches       Expected Boost feature fetches.
	 */
	#[DataProvider( 'provide_site_features' )]
	public function test_boost_page_refetches_only_when_site_features_disagree( $cached, $site_features, $connected, $fetches ) {
		Transient::set( Premium_Features::TRANSIENT_KEY, $cached, 3600 );
		$this->site_features = $site_features;
		$this->api_response  = $cached;
		\Patchwork\redefine( Connection::class . '::is_connected', \Patchwork\always( $connected ) );
		Functions\when( 'current_user_can' )->justReturn( true );
		$this->dashboard_admin( true )->admin_init();
		$this->assertSame( $fetches, $this->api_calls );
	}

	public static function provide_site_features() {
		$cached = array( Premium_Features::CLOUD_CSS, 'image-size-analysis' );
		$same   = array( 'active' => array( 'akismet', Premium_Features::CLOUD_CSS, 'image-size-analysis' ) );
		return array(
			'same plan'            => array( $cached, $same, true, 0 ),
			"same plan, priority support only in Boost's list" => array( array_merge( $cached, array( Premium_Features::PRIORITY_SUPPORT ) ), $same, true, 0 ),
			'plan upgraded'        => array( $cached, array( 'active' => array( Premium_Features::CLOUD_CSS, Premium_Features::PERFORMANCE_HISTORY, 'image-size-analysis' ) ), true, 1 ),
			'plan downgraded'      => array( $cached, array( 'active' => array( 'image-size-analysis' ) ), true, 1 ),
			'site features failed' => array( $cached, null, true, 1 ),
			'site disconnected'    => array( $cached, $same, false, 1 ),
		);
	}

	public function test_refresh_after_upgrade_keeps_critical_css_until_boost_page_turns_cloud_css_on() {
		\Patchwork\redefine( \Automattic\Jetpack\Status::class . '::is_offline_mode', \Patchwork\always( false ) );
		\Patchwork\redefine( \Automattic\Jetpack\Status::class . '::is_private_site', \Patchwork\always( false ) );
		$this->observe_plan( array() );
		$this->options['jb_get_started'] = true;
		$this->assertTrue( ( new Getting_Started_Entry() )->get() );

		$this->start_new_request();
		$this->api_response  = array( Premium_Features::CLOUD_CSS );
		$this->site_features = array( 'active' => array( Premium_Features::CLOUD_CSS ) );
		Premium_Features::refresh_if_contradicted();

		$this->assertFalse( ( new Getting_Started_Entry() )->get() );
		$this->assertFalse( ( new Status( 'cloud_css' ) )->get() );
		$this->assertTrue( Critical_CSS::is_available() );

		$this->dashboard_admin( true )->admin_init();
		$this->assertTrue( ( new Status( 'cloud_css' ) )->get() );
		$this->assertFalse( Critical_CSS::is_available() );
	}

	/**
	 * @dataProvider provide_critical_css_availability
	 * @param string[]  $cached       Cached plan features.
	 * @param string    $baseline     Plan Boost first saw: 'free' or 'premium'.
	 * @param bool|null $cloud_status Saved Cloud CSS status, or null for no saved choice.
	 * @param bool      $available    Whether manual Critical CSS is available.
	 */
	#[DataProvider( 'provide_critical_css_availability' )]
	public function test_critical_css_availability( $cached, $baseline, $cloud_status, $available ) {
		Transient::set( Premium_Features::TRANSIENT_KEY, $cached, 3600 );
		$this->options[ Premium_Features::CLOUD_CSS_BASELINE_OPTION ] = $baseline;
		if ( null !== $cloud_status ) {
			$this->options[ Status::get_option_name( 'cloud_css' ) ] = $cloud_status;
		}

		$this->assertSame( $available, Critical_CSS::is_available() );
	}

	public function test_critical_css_availability_skips_baseline_when_cloud_css_choice_is_saved() {
		Transient::set( Premium_Features::TRANSIENT_KEY, array( Premium_Features::CLOUD_CSS ), 3600 );
		$this->options[ Premium_Features::CLOUD_CSS_BASELINE_OPTION ] = 'free';
		$this->options[ Status::get_option_name( 'cloud_css' ) ]      = false;

		Critical_CSS::is_available();

		$this->assertNotContains( Premium_Features::CLOUD_CSS_BASELINE_OPTION, $this->option_reads );
	}

	public static function provide_critical_css_availability() {
		$paid = array( Premium_Features::CLOUD_CSS );
		return array(
			'upgraded from free, no Cloud CSS choice' => array( $paid, 'free', null, true ),
			'first seen as paid'                      => array( $paid, 'premium', null, false ),
			'Cloud CSS saved off'                     => array( $paid, 'free', false, false ),
			'plan lapsed with Cloud CSS saved on'     => array( array(), 'free', true, true ),
		);
	}

	/**
	 * @dataProvider provide_guest_endpoint_refreshes
	 * @param bool       $connected     Whether the site is connected.
	 * @param array|null $site_features What My Jetpack reports for the site.
	 * @param array|bool $api_response  What the Boost API returns.
	 * @param bool       $replaced      Whether the cache is replaced with the Boost API answer.
	 */
	#[DataProvider( 'provide_guest_endpoint_refreshes' )]
	public function test_guest_endpoint_replaces_cache_only_when_plan_changed_and_boost_api_answers( $connected, $site_features, $api_response, $replaced ) {
		\Patchwork\redefine( Connection::class . '::is_connected', \Patchwork\always( $connected ) );
		$this->site_features = $site_features;
		$this->api_response  = $api_response;
		$options             = $this->options;

		Premium_Features::refresh_if_contradicted();

		$this->assertSame( (int) $connected, $this->site_feature_lookups );
		if ( $replaced ) {
			$this->assertSame( $api_response, Transient::get( Premium_Features::TRANSIENT_KEY, false ) );
		} else {
			$this->assertSame( $options, $this->options );
		}
	}

	public static function provide_guest_endpoint_refreshes() {
		$paid = array( 'active' => array( Premium_Features::CLOUD_CSS ) );
		$api  = array( Premium_Features::CLOUD_CSS );
		return array(
			'plan changed'                   => array( true, $paid, $api, true ),
			'plan changed, Boost API failed' => array( true, $paid, false, false ),
			'same plan'                      => array( true, array( 'active' => array() ), $api, false ),
			'site features failed'           => array( true, null, $api, false ),
			'site disconnected'              => array( false, $paid, $api, false ),
		);
	}

	public function test_upgrade_cached_by_another_request_still_enables_cloud_css() {
		Actions\expectDone( 'jetpack_boost_module_status_updated' )->once()->with( 'cloud_css', true );
		$this->observe_plan( array() );
		$fetches = $this->api_calls;
		Transient::set( Premium_Features::TRANSIENT_KEY, array( Premium_Features::CLOUD_CSS ), 3600 );
		$this->site_features = array( 'active' => array( Premium_Features::CLOUD_CSS ) );
		$this->dashboard_admin( true )->admin_init();
		$this->assertSame( $fetches, $this->api_calls );
		$this->assertTrue( ( new Status( 'cloud_css' ) )->get() );
	}
}
