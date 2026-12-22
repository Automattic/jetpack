<?php
/**
 * Tests for the Jetpack SEO Schema_Node_Ids helpers.
 *
 * @package automattic/jetpack-seo
 */

namespace Automattic\Jetpack\SEO;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Automattic\Jetpack\SEO\Schema_Node_Ids
 */
#[CoversClass( Schema_Node_Ids::class )]
class SchemaNodeIdsTest extends TestCase {

	/**
	 * Remove the home_url filter a test added so it doesn't leak across the process.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		remove_all_filters( 'home_url' );
		delete_option( Schema_Settings::OPTION_NAME );
		parent::tearDown();
	}

	/**
	 * The Organization id is the site root plus a stable `#organization` fragment,
	 * so it resolves to the same entity on every page.
	 */
	public function test_organization_id_anchors_to_the_site_root() {
		add_filter(
			'home_url',
			static function () {
				return 'https://example.test/';
			}
		);

		$this->assertSame( 'https://example.test/#organization', Schema_Node_Ids::organization() );
	}

	/**
	 * The WebSite id is the site root plus a stable `#website` fragment.
	 */
	public function test_website_id_anchors_to_the_site_root() {
		add_filter(
			'home_url',
			static function () {
				return 'https://example.test/';
			}
		);

		$this->assertSame( 'https://example.test/#website', Schema_Node_Ids::website() );
	}

	/**
	 * The id is stable across calls — it must not vary per request, or the cross-node
	 * `@id` references (e.g. the Article publisher) would not resolve.
	 */
	public function test_organization_id_is_stable() {
		add_filter(
			'home_url',
			static function () {
				return 'https://example.test/';
			}
		);

		$this->assertSame( Schema_Node_Ids::organization(), Schema_Node_Ids::organization() );
	}

	/**
	 * The site Person uses its saved identifier unless a caller provides an override.
	 */
	public function test_site_person_id_uses_saved_identifier_with_site_root_fallback() {
		add_filter(
			'home_url',
			static function () {
				return 'https://example.test/';
			}
		);

		$this->assertSame( 'https://example.test/#person', Schema_Node_Ids::site_person() );
		$this->assertNotSame(
			Schema_Node_Ids::site_person(),
			Schema_Node_Ids::person( 123, 'jane-doe' )
		);

		Schema_Settings::update( array( 'person' => array( 'identifier' => 'https://jane.example/#person' ) ) );
		$this->assertSame( 'https://jane.example/#person', Schema_Node_Ids::site_person() );
		$this->assertSame( 'https://example.test/#person', Schema_Node_Ids::site_person( '' ) );
		$this->assertSame( 'https://other.example/#person', Schema_Node_Ids::site_person( 'https://other.example/#person' ) );

		Schema_Settings::update( array( 'person' => array( 'identifier' => '' ) ) );
		$this->assertSame( 'https://example.test/#person', Schema_Node_Ids::site_person() );
	}

	/**
	 * A blank identifier publishes the admin email's public Gravatar profile; a saved one wins.
	 */
	public function test_blank_site_person_id_uses_the_admin_gravatar_profile() {
		update_option( 'admin_email', 'jane@example.test' );
		update_option( 'show_avatars', 1 );
		update_option(
			Gravatar_Identifier::OPTION,
			array(
				'hash'    => hash( 'sha256', 'jane@example.test' ),
				'url'     => 'https://gravatar.com/janedemo',
				'checked' => time(),
			)
		);
		try {
			$this->assertSame( 'https://gravatar.com/janedemo', Schema_Node_Ids::site_person( '' ) );
			$this->assertSame( 'https://jane.example/#person', Schema_Node_Ids::site_person( 'https://jane.example/#person' ) );
		} finally {
			delete_option( Gravatar_Identifier::OPTION );
			delete_option( 'show_avatars' );
			update_option( 'admin_email', 'admin@example.com' );
		}
	}

	/**
	 * Author entity ids anchor to the author archive URL.
	 */
	public function test_author_ids_anchor_to_the_author_archive() {
		$this->assertSame(
			get_author_posts_url( 123, 'jane-doe' ) . '#person',
			Schema_Node_Ids::person( 123, 'jane-doe' )
		);
		$this->assertSame(
			get_author_posts_url( 123, 'jane-doe' ) . '#profilepage',
			Schema_Node_Ids::profile_page( 123, 'jane-doe' )
		);
	}
}
