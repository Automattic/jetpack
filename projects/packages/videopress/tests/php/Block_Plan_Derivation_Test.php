<?php
/**
 * Tests for server-side derivation of the plan ids that gate a VideoPress guid.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use WorDBless\BaseTestCase;

/**
 * Exercises Access_Control::get_required_plan_id_sets_for_guid(), which reads a video's gating plans from the stored post.
 */
class Block_Plan_Derivation_Test extends BaseTestCase {

	/**
	 * Insert the gated posts as an administrator, or KSES escapes the block-comment JSON.
	 */
	protected function set_up() {
		parent::set_up();
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'derivation_admin',
				'user_pass'  => 'pass',
				'user_email' => 'derivation_admin@test.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );
	}

	/**
	 * Clean up after each test.
	 */
	protected function tear_down() {
		wp_set_current_user( 0 );
		\WorDBless\Posts::init()->clear_all_posts();
	}

	/**
	 * Invoke the private derivation helper via reflection.
	 *
	 * @param int    $post_id The embedding post id.
	 * @param string $guid    The video guid.
	 * @return array
	 */
	private function derive( $post_id, $guid ) {
		$method = new ReflectionMethod( Access_Control::class, 'get_required_plan_id_sets_for_guid' );
		// setAccessible() is a no-op and deprecated as of PHP 8.1; still required on the 7.x CI matrix.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invoke( Access_Control::instance(), $post_id, $guid );
	}

	/**
	 * A video wrapped in a premium-content block resolves to that block's selectedPlanIds.
	 */
	public function test_returns_plan_ids_of_the_wrapping_premium_content_block() {
		$guid    = 'gAtEd123';
		$content = '<!-- wp:premium-content/container {"selectedPlanIds":[50,60]} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Gated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( array( array( 50, 60 ) ), $this->derive( $post_id, $guid ) );
	}

	/**
	 * The legacy single selectedPlanId attribute is honoured too.
	 */
	public function test_returns_legacy_single_plan_id() {
		$guid    = 'lEgAcY12';
		$content = '<!-- wp:premium-content/container {"selectedPlanId":42} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Legacy gated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( array( array( 42 ) ), $this->derive( $post_id, $guid ) );
	}

	/**
	 * A video embedded outside any premium-content block is not block-gated.
	 */
	public function test_returns_null_when_video_is_not_wrapped_in_premium_content() {
		$guid    = 'uNgAtEd1';
		$content = '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Ungated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertNull( $this->derive( $post_id, $guid ) );
	}

	/**
	 * A premium-content block that wraps a DIFFERENT video does not lend its plan ids to
	 * an unrelated guid.
	 */
	public function test_returns_null_when_wrapping_block_gates_a_different_guid() {
		$target  = 'tArGeT12';
		$other   = 'oThEr123';
		$content = '<!-- wp:premium-content/container {"selectedPlanIds":[50]} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<!-- wp:videopress/video {"guid":"' . $other . '"} /-->'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Gates a different video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertNull( $this->derive( $post_id, $target ) );
	}

	/**
	 * A missing / zero post id yields null (not gated).
	 */
	public function test_returns_null_for_missing_post() {
		$this->assertNull( $this->derive( 0, 'wHaTeVer' ) );
	}

	/**
	 * A [videopress] shortcode inside a premium-content block is gated like the block embed.
	 */
	public function test_returns_plan_ids_for_shortcode_embed_inside_premium_content() {
		$guid    = 'sHoRtC01';
		$content = '<!-- wp:premium-content/container {"selectedPlanIds":[50,60]} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '[videopress ' . $guid . ']'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Shortcode-embedded gated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( array( array( 50, 60 ) ), $this->derive( $post_id, $guid ) );
	}

	/**
	 * A video embedded via a canonical VideoPress URL INSIDE a premium-content block is gated too.
	 */
	public function test_returns_plan_ids_for_url_embed_inside_premium_content() {
		$guid    = 'uRlViD01';
		$content = '<!-- wp:premium-content/container {"selectedPlanIds":[70]} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<p>https://videopress.com/v/' . $guid . '</p>'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'URL-embedded gated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( array( array( 70 ) ), $this->derive( $post_id, $guid ) );
	}

	/**
	 * A premium-content block with no plan yields an empty plan set, distinct from null (not gated).
	 */
	public function test_returns_empty_array_when_wrapping_block_configures_no_plan() {
		$guid    = 'nOpLaN01';
		$content = '<!-- wp:premium-content/container -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Plan-less gated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( array( array() ), $this->derive( $post_id, $guid ) );
	}

	/**
	 * With nested premium-content blocks, every enclosing block's plans apply.
	 */
	public function test_returns_every_enclosing_plan_set_for_nested_premium_content_blocks() {
		$guid    = 'nEsTeD01';
		$content = '<!-- wp:premium-content/container {"selectedPlanIds":[10,20]} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<!-- wp:premium-content/container {"selectedPlanIds":[20]} -->'
			. '<!-- wp:premium-content/subscriber-view -->'
			. '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->'
			. '<!-- /wp:premium-content/subscriber-view -->'
			. '<!-- /wp:premium-content/container -->';
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Nested gated video',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( array( array( 10, 20 ), array( 20 ) ), $this->derive( $post_id, $guid ) );
	}

	/**
	 * A paywalled Latest Videos Playlist lends its plans to guids the content does not embed itself.
	 *
	 * @dataProvider provider_latest_videos_content
	 *
	 * @param string       $content  Post content, with %s standing for the pattern's post id.
	 * @param int[][]|null $expected Derived plan sets for the guid.
	 * @param string       $pattern  Content of the synced pattern.
	 */
	#[DataProvider( 'provider_latest_videos_content' )]
	public function test_paywalled_latest_videos_playlist_gates_unembedded_guids( $content, $expected, $pattern = '<!-- wp:videopress/latest-videos-playlist /-->' ) {
		$pattern_id = wp_insert_post(
			array(
				'post_title'   => 'Latest videos pattern',
				'post_type'    => 'wp_block',
				'post_content' => $pattern,
				'post_status'  => 'publish',
			)
		);
		$post_id    = wp_insert_post(
			array(
				'post_title'   => 'Latest videos',
				'post_content' => sprintf( $content, $pattern_id ),
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( $expected, $this->derive( $post_id, 'dYnAmIc1' ) );
	}

	/**
	 * Post content around a Latest Videos Playlist, and the plans it derives for an unembedded guid.
	 *
	 * @return array<string, array{0: string, 1: int[][]|null, 2?: string}>
	 */
	public static function provider_latest_videos_content() {
		$paywall = function ( $inner, $attrs = '{"selectedPlanIds":[50]} ' ) {
			return '<!-- wp:premium-content/container ' . $attrs . '-->'
				. '<!-- wp:premium-content/subscriber-view -->' . $inner . '<!-- /wp:premium-content/subscriber-view -->'
				. '<!-- /wp:premium-content/container -->';
		};
		$latest  = '<!-- wp:videopress/latest-videos-playlist {"count":1,"orderBy":"oldest"} /-->';
		$ref     = '<!-- wp:block {"ref":%s} /-->';
		$video   = '<!-- wp:videopress/video {"guid":"dYnAmIc1"} /-->';
		$outside = function ( $inner ) {
			return '<!-- wp:premium-content/container {"selectedPlanIds":[50]} -->'
				. '<!-- wp:premium-content/subscriber-view --><p>Paid</p><!-- /wp:premium-content/subscriber-view -->'
				. '<!-- wp:premium-content/logged-out-view -->' . $inner . '<!-- /wp:premium-content/logged-out-view -->'
				. '<!-- /wp:premium-content/container -->';
		};
		$teaser  = '<!-- wp:premium-content/container {"selectedPlanIds":[50]} -->'
			. '<!-- wp:premium-content/subscriber-view --><p>Paid</p><!-- /wp:premium-content/subscriber-view -->'
			. '<!-- wp:premium-content/logged-out-view -->' . $latest . '<!-- /wp:premium-content/logged-out-view -->'
			. '<!-- /wp:premium-content/container -->';

		return array(
			'inside the paywall'                       => array( $paywall( $latest ), array( array( 50 ) ) ),
			'inside a plan-less paywall'               => array( $paywall( $latest, '' ), array( array() ) ),
			'in a synced pattern inside the paywall'   => array( $paywall( '<!-- wp:block {"ref":%s} /-->' ), array( array( 50 ) ) ),
			'outside the paywall'                      => array( $latest . $paywall( '<p>Paid</p>' ), null ),
			'guid also embedded outside the paywall'   => array( '<!-- wp:videopress/video {"guid":"dYnAmIc1"} /-->' . $paywall( $latest ), null ),
			'in two paywalls with different plans'     => array( $paywall( $latest ) . $paywall( $latest, '{"selectedPlanIds":[60]} ' ), array( array( 50 ), array( 60 ) ) ),
			'in two paywalls, one plan-less'           => array( $paywall( $latest ) . $paywall( $latest, '' ), array( array( 50 ), array() ) ),
			'in nested paywalls'                       => array( $paywall( $paywall( $latest, '{"selectedPlanIds":[60]} ' ) ), array( array( 50 ), array( 60 ) ) ),
			'in a paywall only a synced pattern holds' => array( $ref, array( array( 50 ) ), $paywall( $latest ) ),
			'in paywalls in the post and in a synced pattern' => array( $paywall( $latest, '{"selectedPlanIds":[60]} ' ) . $ref, array( array( 60 ), array( 50 ) ), $paywall( $latest ) ),
			'embedded in a paywall only a synced pattern holds' => array( $ref, array( array( 50 ) ), $paywall( '<!-- wp:videopress/video {"guid":"dYnAmIc1"} /-->' ) ),
			'only in a paywall\'s logged-out view'     => array( $teaser, null ),
			'embedded in nested paywalls'              => array( $paywall( $paywall( $video, '{"selectedPlanIds":[60]} ' ) ), array( array( 50 ), array( 60 ) ) ),
			'embedded in a paywall a synced pattern inside a paywall holds' => array( $paywall( $ref, '{"selectedPlanIds":[60]} ' ), array( array( 60 ), array( 50 ) ), $paywall( $video ) ),
			'embedded only in a paywall\'s logged-out view' => array( $outside( $video ), null ),
			'embedded only in the logged-out view of a paywall a synced pattern holds' => array( $ref, null, $outside( $video ) ),
			'embedded in a paywall and outside every paywall' => array( $video . $paywall( $video ), null ),
		);
	}

	/**
	 * Synced patterns past the per-scan budget are not read, so a guid they might gate is denied.
	 *
	 * @dataProvider provider_pattern_budget
	 *
	 * @param int          $patterns Published patterns referenced before the paywalled one.
	 * @param int          $broken   Refs that resolve to no readable pattern, referenced before the paywalled one.
	 * @param int[][]|null $expected Derived plan sets for the guid.
	 */
	#[DataProvider( 'provider_pattern_budget' )]
	public function test_pattern_budget_fails_closed( $patterns, $broken, $expected ) {
		$content = '';
		for ( $i = 0; $i < $patterns; $i++ ) {
			$content .= '<!-- wp:block {"ref":' . wp_insert_post(
				array(
					'post_title'   => "Filler pattern $i",
					'post_type'    => 'wp_block',
					'post_content' => '<!-- wp:paragraph --><p>Filler</p><!-- /wp:paragraph -->',
					'post_status'  => 'publish',
				)
			) . '} /-->';
		}
		for ( $i = 0; $i < $broken; $i++ ) {
			$content .= '<!-- wp:block {"ref":' . wp_insert_post(
				array(
					'post_title'   => "Draft pattern $i",
					'post_type'    => 'wp_block',
					'post_content' => '<!-- wp:paragraph --><p>Draft</p><!-- /wp:paragraph -->',
					'post_status'  => 'draft',
				)
			) . '} /-->';
		}
		$paywalled = wp_insert_post(
			array(
				'post_title'   => 'Paywalled pattern',
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:premium-content/container {"selectedPlanIds":[50]} --><!-- wp:premium-content/subscriber-view -->'
					. '<!-- wp:videopress/video {"guid":"bUdGeT01"} /-->'
					. '<!-- /wp:premium-content/subscriber-view --><!-- /wp:premium-content/container -->',
				'post_status'  => 'publish',
			)
		);
		$post_id   = wp_insert_post(
			array(
				'post_title'   => 'Many patterns',
				'post_content' => $content . '<!-- wp:block {"ref":' . $paywalled . '} /-->',
				'post_status'  => 'publish',
			)
		);

		$this->assertSame( $expected, $this->derive( $post_id, 'bUdGeT01' ) );
	}

	/**
	 * Patterns ahead of the paywalled one, and the plans derived for its video.
	 *
	 * @return array<string, array{int, int, int[][]|null}>
	 */
	public static function provider_pattern_budget() {
		return array(
			'within the budget'                     => array( Access_Control::MAX_PATTERN_REFS - 1, 0, array( array( 50 ) ) ),
			'past the budget'                       => array( Access_Control::MAX_PATTERN_REFS, 0, array( array() ) ),
			'after refs that resolve to no pattern' => array( 0, Access_Control::MAX_PATTERN_REFS, array( array( 50 ) ) ),
			'after too many refs to look up'        => array( 0, Access_Control::MAX_PATTERN_LOOKUPS, array( array() ) ),
		);
	}
}
