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

	/**
	 * The signed-in test user.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Who was signed in before the test.
	 *
	 * @var int
	 */
	private $previous_user_id;

	protected function setUp(): void {
		parent::setUp();
		update_option( 'show_avatars', 1 );
		$this->previous_user_id = get_current_user_id();
		$this->user_id          = wp_insert_user(
			array(
				'user_login' => 'seo-gravatar-' . wp_rand(),
				'user_email' => 'jane-' . wp_rand() . '@example.test',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $this->user_id );
		$this->requests = array();
	}

	protected function tearDown(): void {
		wp_set_current_user( $this->previous_user_id );
		wp_delete_user( $this->user_id );
		delete_option( Schema_Settings::OPTION_NAME );
		remove_all_filters( 'pre_http_request' );
		remove_filter( 'rsm_jetpack_seo', '__return_true' );
		remove_filter( 'jetpack_disable_seo_tools', '__return_true' );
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

	/**
	 * Make the remembered answer look older than a week.
	 */
	private function age_stored_answer() {
		$stored            = get_user_meta( $this->user_id, Gravatar_Identifier::META, true );
		$stored['checked'] = time() - WEEK_IN_SECONDS - 1;
		update_user_meta( $this->user_id, Gravatar_Identifier::META, $stored );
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
	 * @param string $expected Offered address.
	 */
	#[DataProvider( 'api_answers' )]
	public function test_offers_only_a_plain_public_profile_of_the_signed_in_user( $code, $body, $expected ) {
		$this->gravatar_answers( $code, $body );
		$email = get_userdata( $this->user_id )->user_email;

		$this->assertSame( $expected, Gravatar_Identifier::url() );
		$this->assertSame( array( 'https://api.gravatar.com/v3/profiles/' . hash( 'sha256', $email ) ), $this->requests );
	}

	public function test_asks_again_only_after_a_week() {
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Gravatar_Identifier::url();
		Gravatar_Identifier::url();
		$this->assertCount( 1, $this->requests );

		$this->age_stored_answer();
		$this->gravatar_answers( 404 );
		$this->assertSame( '', Gravatar_Identifier::url() );
		$this->assertCount( 2, $this->requests );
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
		Gravatar_Identifier::url();
		$this->age_stored_answer();
		$this->gravatar_answers( $code, $body );

		$this->assertSame( 'https://gravatar.com/janedemo', Gravatar_Identifier::url() );
		$next_check = get_user_meta( $this->user_id, Gravatar_Identifier::META, true )['checked'] + WEEK_IN_SECONDS;
		$this->assertSame( $retries_in_an_hour, $next_check <= time() + HOUR_IN_SECONDS );
	}

	public function test_a_changed_email_never_reuses_the_old_profile() {
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Gravatar_Identifier::url();
		wp_update_user(
			array(
				'ID'         => $this->user_id,
				'user_email' => 'someone-else-' . wp_rand() . '@example.test',
			)
		);
		$this->gravatar_answers( 404 );

		$this->assertSame( '', Gravatar_Identifier::url() );
	}

	public static function never_asks() {
		return array(
			'avatars turned off' => array( false, true ),
			'nobody signed in'   => array( true, false ),
		);
	}

	/**
	 * @dataProvider never_asks
	 * @param bool $avatars   Whether the site shows avatars.
	 * @param bool $signed_in Whether a user is signed in.
	 */
	#[DataProvider( 'never_asks' )]
	public function test_never_asks_gravatar_without_avatars_or_a_user( $avatars, $signed_in ) {
		update_option( 'show_avatars', $avatars ? 1 : 0 );
		wp_set_current_user( $signed_in ? $this->user_id : 0 );
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );

		$this->assertSame( '', Gravatar_Identifier::url() );
		$this->assertSame( array(), $this->requests );
	}

	public static function settings_screens() {
		return array(
			'organization site'                => array( 'organization', '', 'on', false ),
			'person, SEO tools off'            => array( 'person', '', 'off', false ),
			'person, paused by another plugin' => array( 'person', '', 'paused', false ),
			'person, blank identifier'         => array( 'person', '', 'on', true ),
			'person, its own identifier'       => array( 'person', 'https://jane.example/#me', 'on', true ),
		);
	}

	/**
	 * @dataProvider settings_screens
	 * @param string $represents What the site represents.
	 * @param string $identifier The saved Person identifier.
	 * @param string $tools      SEO tools: on, off, or paused by another SEO plugin.
	 * @param bool   $asks       Whether the settings screen asks Gravatar.
	 */
	#[DataProvider( 'settings_screens' )]
	public function test_only_sites_publishing_a_person_ask_from_the_settings_screen( $represents, $identifier, $tools, $asks ) {
		add_filter( 'rsm_jetpack_seo', '__return_true' );
		self::set_seo_tools_active( 'off' !== $tools );
		if ( 'paused' === $tools ) {
			add_filter( 'jetpack_disable_seo_tools', '__return_true' );
		}
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Schema_Settings::update(
			array(
				'siteRepresents' => $represents,
				'person'         => array( 'identifier' => $identifier ),
			)
		);
		delete_user_meta( $this->user_id, Gravatar_Identifier::META );
		$this->requests = array();

		$defaults = Schema_Settings::get_editable()['defaults']['person'];

		$this->assertSame( $asks ? 'https://gravatar.com/janedemo' : '', $defaults['gravatar'] );
		$this->assertSame( home_url( '/' ) . '#person', $defaults['identifier'] );
		$this->assertCount( $asks ? 1 : 0, $this->requests );
	}

	public function test_a_blank_identifier_never_publishes_the_gravatar_profile() {
		add_filter( 'rsm_jetpack_seo', '__return_true' );
		$this->gravatar_answers( 200, '{"profile_url":"https://gravatar.com/janedemo"}' );
		Schema_Settings::update( array( 'siteRepresents' => 'person' ) );
		$this->assertSame( 'https://gravatar.com/janedemo', Gravatar_Identifier::url() );
		$this->requests = array();

		$this->assertSame( home_url( '/' ) . '#person', Schema_Node_Ids::site_person() );
		$this->assertSame( array(), $this->requests );
	}
}
