<?php
/**
 * @package automattic/jetpack-seo
 */

namespace Automattic\Jetpack\SEO;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/** @covers \Automattic\Jetpack\SEO\Gravatar_Identifier */
#[CoversClass( Gravatar_Identifier::class )]
class GravatarIdentifierTest extends SeoTestCase {

	/**
	 * Gravatar API requests made during the test.
	 *
	 * @var string[]
	 */
	private $requests = array();

	protected function setUp(): void {
		parent::setUp();
		update_option( 'admin_email', 'jane@example.test' );
		update_option( 'show_avatars', 1 );
		delete_option( Gravatar_Identifier::OPTION );
		wp_clear_scheduled_hook( Gravatar_Identifier::HOOK );
		$this->requests = array();
	}

	protected function tearDown(): void {
		delete_option( Gravatar_Identifier::OPTION );
		delete_option( Schema_Settings::OPTION_NAME );
		wp_clear_scheduled_hook( Gravatar_Identifier::HOOK );
		remove_all_filters( 'pre_http_request' );
		remove_filter( 'rsm_jetpack_seo', '__return_true' );
		self::set_seo_tools_active( true );
		parent::tearDown();
	}

	/**
	 * Answer Gravatar API requests with a fixed status and body.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 */
	private function gravatar_answers( $code, $body = '' ) {
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $code, $body ) {
				$this->requests[] = $url;
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	public static function api_answers() {
		return array(
			'public profile'     => array( 200, '{"profile_url":"https://gravatar.com/janedemo"}', 'https://gravatar.com/janedemo' ),
			'no public profile'  => array( 404, '', '' ),
			'another host'       => array( 200, '{"profile_url":"https://evil.example/janedemo"}', '' ),
			'extra query string' => array( 200, '{"profile_url":"https://gravatar.com/janedemo?x=1"}', '' ),
		);
	}

	/**
	 * @dataProvider api_answers
	 * @param int    $code     HTTP status.
	 * @param string $body     Response body.
	 * @param string $expected Remembered address.
	 */
	#[DataProvider( 'api_answers' )]
	public function test_remembers_only_a_plain_public_profile_address( $code, $body, $expected ) {
		$this->gravatar_answers( $code, $body );
		Gravatar_Identifier::refresh();

		$this->assertSame( array( 'https://api.gravatar.com/v3/profiles/' . hash( 'sha256', 'jane@example.test' ) ), $this->requests );
		$this->assertSame( $expected, Gravatar_Identifier::url() );
	}

	public function test_pages_never_wait_on_gravatar_but_the_settings_screen_can() {
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );

		$this->assertSame( '', Gravatar_Identifier::url() );
		$this->assertSame( array(), $this->requests );
		$this->assertNotFalse( wp_next_scheduled( Gravatar_Identifier::HOOK ) );

		$this->assertSame( 'https://gravatar.com/janedemo', Gravatar_Identifier::url( true ) );
		$this->assertCount( 1, $this->requests );
	}

	public static function failed_answers() {
		return array(
			'rate limited'       => array( 429, '', true ),
			'server error'       => array( 503, '', true ),
			'refused'            => array( 403, '', false ),
			'unexpected address' => array( 200, '{"profile_url":"https://gravatar.com/janedemo/extra"}', false ),
		);
	}

	/**
	 * @dataProvider failed_answers
	 * @param int    $code               HTTP status.
	 * @param string $body               Response body.
	 * @param bool   $retries_in_an_hour Whether the next check comes within the hour.
	 */
	#[DataProvider( 'failed_answers' )]
	public function test_a_failed_check_keeps_the_last_answer( $code, $body, $retries_in_an_hour ) {
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Gravatar_Identifier::refresh();
		$this->gravatar_answers( $code, $body );
		Gravatar_Identifier::refresh();

		$this->assertSame( 'https://gravatar.com/janedemo', Gravatar_Identifier::url() );
		$next_check = get_option( Gravatar_Identifier::OPTION )['checked'] + WEEK_IN_SECONDS;
		$this->assertSame( $retries_in_an_hour, $next_check <= time() + HOUR_IN_SECONDS );
	}

	public function test_a_week_old_answer_is_refreshed_in_the_background() {
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Gravatar_Identifier::refresh();
		Gravatar_Identifier::url();
		$this->assertFalse( wp_next_scheduled( Gravatar_Identifier::HOOK ) );

		$stored            = get_option( Gravatar_Identifier::OPTION );
		$stored['checked'] = time() - WEEK_IN_SECONDS - 1;
		update_option( Gravatar_Identifier::OPTION, $stored );
		$this->assertSame( 'https://gravatar.com/janedemo', Gravatar_Identifier::url() );
		$this->assertNotFalse( wp_next_scheduled( Gravatar_Identifier::HOOK ) );
	}

	public function test_a_changed_admin_email_never_reuses_the_old_profile() {
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Gravatar_Identifier::refresh();
		update_option( 'admin_email', 'someone-else@example.test' );

		$this->assertSame( '', Gravatar_Identifier::url() );
	}

	public function test_sites_with_avatars_off_never_ask_gravatar() {
		update_option( 'show_avatars', 0 );
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );

		$this->assertSame( '', Gravatar_Identifier::url( true ) );
		Gravatar_Identifier::refresh();
		$this->assertSame( array(), $this->requests );
		$this->assertFalse( wp_next_scheduled( Gravatar_Identifier::HOOK ) );
	}

	public static function settings_screens() {
		return array(
			'organization site'     => array( 'organization', true, false ),
			'person, SEO tools off' => array( 'person', false, false ),
			'person, SEO tools on'  => array( 'person', true, true ),
		);
	}

	/**
	 * @dataProvider settings_screens
	 * @param string $represents What the site represents.
	 * @param bool   $tools_on   Whether SEO tools are on.
	 * @param bool   $asks       Whether the settings screen asks Gravatar.
	 */
	#[DataProvider( 'settings_screens' )]
	public function test_only_sites_publishing_a_person_ask_from_the_settings_screen( $represents, $tools_on, $asks ) {
		add_filter( 'rsm_jetpack_seo', '__return_true' );
		self::set_seo_tools_active( $tools_on );
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Schema_Settings::update( array( 'siteRepresents' => $represents ) );
		delete_option( Gravatar_Identifier::OPTION );
		$this->requests = array();

		$identifier = Schema_Settings::get_editable()['defaults']['person']['identifier'];

		$this->assertSame( $asks ? 'https://gravatar.com/janedemo' : home_url( '/' ) . '#person', $identifier );
		$this->assertCount( $asks ? 1 : 0, $this->requests );
		$this->assertFalse( wp_next_scheduled( Gravatar_Identifier::HOOK ) );
	}
}
