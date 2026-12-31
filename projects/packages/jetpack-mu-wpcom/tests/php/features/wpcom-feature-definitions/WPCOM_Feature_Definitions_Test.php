<?php
/**
 * Tests for WPCOM_Feature_Definitions.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Definitions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Definitions
 */
#[CoversClass( WPCOM_Feature_Definitions::class )]
class WPCOM_Feature_Definitions_Test extends TestCase {

	/**
	 * The fields My Jetpack's self-hosted catalog gives the features WordPress.com describes differently.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_jetpack_catalog() {
		return array(
			'activity-log'      => array(
				'name'            => 'Activity Log',
				'paid_highlights' => array(
					'30 days of history with VaultPress Backup or Jetpack Security, a full year with Jetpack Complete',
					'Filter events by activity type and date range',
				),
				'paid_feature'    => 'full-activity-log',
			),
			'backup'            => array(
				'paid_highlights' => array( 'Real-time backups of your files, database and WooCommerce orders', 'One-click restores, even from the Jetpack mobile app', 'Move your site to any host without a developer' ),
			),
			'boost'             => array(
				'name'         => 'Boost',
				'paid_feature' => '',
			),
			'jetpack-ai'        => array(
				'free_highlights' => array( 'Generate, rewrite and translate in the editor' ),
				'paid_highlights' => array( 'Generate a logo for your site', 'Priority support' ),
			),
			'jetpack-forms'     => array(
				'description'      => 'From quick contact forms to multistep surveys, everything you need is included.',
				'long_description' => 'Break long forms into steps with a progress bar, and get every response by email and in your dashboard, with no limit on responses. Upgrade to add secure file uploads that keep harmful files off your server.',
				'free_highlights'  => array( 'Unlimited responses, by email and in your dashboard', 'Multi-step forms with a progress bar' ),
				'paid_highlights'  => array( 'Secure file uploads that keep harmful files off your server', 'Visitors’ files stay private, visible only to you and your editors', 'Up to 10 files per field, 20 MB each' ),
				'paid_feature'     => 'field-file',
			),
			'monetize'          => array( 'paid_feature' => '' ),
			'newsletter'        => array(
				'free_highlights' => array(
					'No limit on subscribers or email sends',
					'Import up to 100 subscribers',
					'Subscribe forms and pop-ups to collect subscribers on your site',
					'New subscribers from the WordPress.com Reader',
					'Paid newsletter with a 10% fee on subscriptions',
				),
				'paid_highlights' => array( 'Import as many subscribers as you like', 'Paid newsletter with a 2% fee on subscriptions' ),
				'paid_feature'    => '',
			),
			'podcast'           => array( 'paid_feature' => '' ),
			'protect-dashboard' => array(
				'description'      => 'Get warned about vulnerable plugins and stop login attacks on your site.',
				'long_description' => 'Login attacks are blocked automatically, and you can block specific IP addresses yourself.',
				'free_highlights'  => array( 'Daily checks for known vulnerabilities', 'Automatic blocking of login attacks', 'Block IP addresses yourself' ),
				'paid_highlights'  => array( 'Daily malware scanning with one-click fixes for most threats', 'Automatic firewall rules that block harmful requests', 'Instant email alerts when a threat is found' ),
			),
			'search'            => array(
				'paid_highlights'     => array( 'AI Answers' ),
				'included_highlights' => array( 'Results as visitors type', 'AI Answers' ),
			),
			'social'            => array(
				'paid_highlights' => array( 'Tailor the message and media for each network' ),
			),
			'stats'             => array(
				'free_highlights' => array( 'Views, visitors and top posts', 'Referrers and visitor countries' ),
				'paid_highlights' => array( 'UTM tracking to see which campaigns bring you traffic', 'Device stats to see how visitors browse your site', 'Region and city locations, beyond country level' ),
			),
			'videopress'        => array(
				'free_highlights' => array( 'Host one video', 'Ad-free playback up to 4K', 'Match the player to your brand' ),
				'paid_highlights' => array( 'Host unlimited videos', 'Up to 1TB of video storage' ),
			),
		);
	}

	/**
	 * WordPress.com's values for each feature, as My Jetpack sets them on WordPress.com.
	 *
	 * @return array[]
	 */
	public static function provide_wpcom_fields() {
		return array(
			'activity-log'      => array(
				'activity-log',
				array( 'paid_highlights' => array( 'Filter events by activity type and date range' ) ),
			),
			'backup'            => array(
				'backup',
				array(
					'description'         => 'Real-time backups and one-click restores, with the Business and Commerce plans.',
					'long_description'    => 'Business and Commerce plans back up every change as it happens, plus a full daily backup. Restore to any point in one click, or download a backup.',
					'included_highlights' => array(),
					'paid_highlights'     => array( 'Real-time backups of every change, plus a full daily backup', 'Restore to any point in one click, or download a backup' ),
				),
			),
			'jetpack-ai'        => array(
				'jetpack-ai',
				array( 'included_highlights' => array( 'Generate, rewrite and translate in the editor', 'Generate a logo for your site' ) ),
			),
			'jetpack-forms'     => array(
				'jetpack-forms',
				array(
					'description'               => 'Build contact forms and get every response by email and in your dashboard.',
					'long_description'          => 'Get every response by email and in your dashboard, with no limit on responses. Upgrade your plan to add file uploads, multi-step forms, conditional logic and integrations.',
					'included_long_description' => 'Get every response by email and in your dashboard, with no limit on responses. Your plan includes file uploads, multi-step forms and integrations.',
					'included_highlights'       => array(
						'Unlimited responses, by email and in your dashboard',
						'Secure file uploads that keep harmful files off your server',
						'Multi-step forms with a progress bar',
						'Send responses to Google Sheets, Salesforce and other apps',
					),
					'free_highlights'           => array( 'Unlimited responses, by email and in your dashboard' ),
					'paid_highlights'           => array(
						'Secure file uploads that keep harmful files off your server',
						'Multi-step forms with a progress bar',
						'Fields that show or hide based on earlier answers',
						'Send responses to Google Sheets, Salesforce and other apps, or to a webhook',
					),
				),
			),
			'monetize'          => array( 'monetize', array( 'paid_feature' => 'wordads' ) ),
			'newsletter'        => array(
				'newsletter',
				array(
					'free_highlights'     => array(
						'No limit on subscribers or email sends',
						'Import up to 100 subscribers',
						'Subscribe forms and pop-ups to collect subscribers on your site',
						'New subscribers from the WordPress.com Reader',
					),
					'paid_highlights'     => array( 'Import as many subscribers as you like' ),
					'included_highlights' => array(
						'No limit on subscribers or email sends',
						'Subscribe forms and pop-ups to collect subscribers on your site',
						'New subscribers from the WordPress.com Reader',
					),
					'paid_feature'        => 'recurring-payments',
				),
			),
			'podcast'           => array( 'podcast', array( 'paid_feature' => 'podcasting' ) ),
			'protect-dashboard' => array(
				'protect-dashboard',
				array(
					'long_description'          => 'Your WordPress version, plugins and themes are checked daily against a database of known vulnerabilities, with results in your dashboard. Login attacks are blocked automatically, and WordPress.com provides a firewall for your site.',
					'included_long_description' => 'Your WordPress version, plugins and themes are checked daily against a database of known vulnerabilities, with results in your dashboard. Login attacks are blocked automatically, and WordPress.com provides a firewall for your site.',
					'free_highlights'           => array( 'Daily checks for known vulnerabilities', 'Automatic blocking of login attacks' ),
					'paid_highlights'           => array( 'On-demand scans, detailed results, and scan history', 'One-click fixes for most threats', 'Instant email alerts when a threat is found' ),
					'included_highlights'       => array( 'Daily checks for known vulnerabilities', 'Automatic blocking of login attacks', 'Daily malware scanning with one-click fixes for most threats', 'Instant email alerts when a threat is found' ),
				),
			),
			'search'            => array( 'search', array( 'included_highlights' => array() ) ),
			'social'            => array(
				'social',
				array( 'included_highlights' => array( 'Unlimited shares', 'Automatic sharing when you publish', 'Facebook, Instagram, Threads, Bluesky, LinkedIn and more' ) ),
			),
			'stats'             => array(
				'stats',
				array( 'included_highlights' => array( 'Views, visitors and top posts', 'Referrers and visitor countries' ) ),
			),
			'videopress'        => array(
				'videopress',
				array(
					'long_description'          => 'Keep the focus on your videos with ad-free playback that fits your brand. VideoPress comes with the Business and Commerce plans.',
					'included_long_description' => 'Keep the focus on your videos with ad-free playback that fits your brand. Drag and drop videos into the WordPress editor to get started.',
					'included_highlights'       => array( 'Host unlimited videos', 'Ad-free playback up to 4K', 'Match the player to your brand' ),
					'free_highlights'           => array(),
					'paid_highlights'           => array( 'Host unlimited videos', 'Ad-free playback up to 4K', 'Match the player to your brand' ),
				),
			),
			'boost, unchanged'  => array( 'boost', array() ),
		);
	}

	/**
	 * @dataProvider provide_wpcom_fields
	 *
	 * @param string $slug   The My Jetpack feature slug.
	 * @param array  $fields WordPress.com's values for the feature.
	 */
	#[DataProvider( 'provide_wpcom_fields' )]
	public function test_sets_wpcom_values_and_keeps_the_rest( $slug, $fields ) {
		$jetpack = self::get_jetpack_catalog();

		$definitions = WPCOM_Feature_Definitions::filter_feature_definitions( $jetpack );

		$this->assertSame( array_replace( $jetpack[ $slug ], $fields ), $definitions[ $slug ] );
	}

	/**
	 * Until My Jetpack drops its own WordPress.com edits, its catalog keeps them, translated.
	 */
	public function test_leaves_a_catalog_my_jetpack_already_edited_alone() {
		$wpcom = self::get_jetpack_catalog();
		foreach ( self::provide_wpcom_fields() as list( $slug, $fields ) ) {
			$wpcom[ $slug ] = array_replace( $wpcom[ $slug ], $fields );
		}
		// Stands in for My Jetpack's translations, which this package's strings may not have yet.
		array_walk_recursive(
			$wpcom,
			static function ( &$value, $key ) {
				if ( 'paid_feature' !== $key ) {
					$value = 'fr: ' . $value;
				}
			}
		);

		$this->assertSame( $wpcom, WPCOM_Feature_Definitions::filter_feature_definitions( $wpcom ) );
	}

	/**
	 * Off WordPress.com the bootstrap's init() leaves the catalog alone; init() on Simple or Atomic answers it.
	 *
	 * @dataProvider provide_wpcom_platforms
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $constant The constant that marks the platform.
	 */
	#[DataProvider( 'provide_wpcom_platforms' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_init_answers_the_filter_only_on_wpcom( $constant ) {
		$callback = array( WPCOM_Feature_Definitions::class, 'filter_feature_definitions' );
		$this->assertFalse( has_filter( 'jetpack_my_jetpack_feature_definitions', $callback ) );

		// init() runs once per request, so let it run again on the platform.
		unset( $GLOBALS['wp_actions']['jetpack_mu_wpcom_initialized'] );
		define( $constant, true );
		Jetpack_Mu_Wpcom::init();

		$this->assertSame( 10, has_filter( 'jetpack_my_jetpack_feature_definitions', $callback ) );
	}

	/**
	 * Data provider for test_init_answers_the_filter_only_on_wpcom.
	 *
	 * @return array[]
	 */
	public static function provide_wpcom_platforms() {
		return array(
			'Simple' => array( 'IS_WPCOM' ),
			'Atomic' => array( 'IS_ATOMIC' ),
		);
	}
	public function test_protect_promises_the_daily_scan_only_where_the_protect_page_offers_the_upgrade() {
		add_filter( 'jetpack_protect_dashboard_scan_upgrade_only', '__return_true' );
		$definitions = WPCOM_Feature_Definitions::filter_feature_definitions( self::get_jetpack_catalog() );
		remove_all_filters( 'jetpack_protect_dashboard_scan_upgrade_only' );

		$this->assertSame(
			'WordPress.com scans your site every day, blocks login attacks automatically, and provides a firewall.',
			$definitions['protect-dashboard']['long_description']
		);
	}
}
