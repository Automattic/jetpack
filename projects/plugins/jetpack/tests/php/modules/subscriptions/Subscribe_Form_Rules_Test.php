<?php

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions/class-subscribe-form-rules.php';

use Automattic\Jetpack\Modules\Subscriptions\Subscribe_Form_Rules;
use PHPUnit\Framework\Attributes\DataProvider;

class Subscribe_Form_Rules_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const OVERLAY_TODAY = array(
		'delay'        => 0,
		'scroll'       => null,
		'dismiss_wait' => 'session',
	);

	const MODAL_TODAY = array(
		'delay'        => 60,
		'scroll'       => 50,
		'dismiss_wait' => 'day',
	) + Subscribe_Form_Rules::WHERE_DEFAULTS;

	public function tear_down() {
		delete_option( 'jetpack_subscribe_overlay_rules' );
		delete_option( 'jetpack_subscribe_floating_button_rules' );
		delete_option( 'jetpack_subscribe_modal_rules' );
		remove_all_filters( 'jetpack_subscribe_form_rules_supported' );
		remove_all_filters( 'jetpack_subscribe_modal_load_time' );
		remove_all_filters( 'jetpack_subscribe_modal_scroll_threshold' );
		remove_all_filters( 'jetpack_subscribe_modal_interval' );
		wp_dequeue_script( 'subscribe-modal-js' );
		wp_deregister_script( 'subscribe-modal-js' );
		Jetpack_Options::delete_option( 'tos_agreed' );
		parent::tear_down();
	}

	/**
	 * The gate lives in the comments package and fails silently behind method_exists(), so this catches it moving.
	 */
	public function test_reader_events_are_on_once_the_owner_agreed_to_the_terms() {
		Jetpack_Options::update_option( 'tos_agreed', true );

		$this->assertSame(
			array(
				'blog_id'  => 0,
				'platform' => 'self_hosted',
			),
			Subscribe_Form_Rules::get_tracks_properties()
		);
	}

	/**
	 * The Newsletter package replaces its whole `newsletter` entry at the default priority.
	 */
	public function test_the_settings_page_learns_the_plan_after_the_newsletter_data_is_set() {
		$set_newsletter_data = function ( $data ) {
			$data['newsletter'] = array( 'isBlockTheme' => true );
			return $data;
		};
		add_filter( 'jetpack_admin_js_script_data', $set_newsletter_data );
		add_filter( 'jetpack_subscribe_form_rules_supported', '__return_false' );

		$data = apply_filters( 'jetpack_admin_js_script_data', array() );
		remove_filter( 'jetpack_admin_js_script_data', $set_newsletter_data );

		$this->assertFalse( $data['newsletter']['subscribeFormRulesSupported'] );
	}

	public function test_a_site_that_never_saved_rules_gets_todays_overlay() {
		$this->assertSame( self::OVERLAY_TODAY, Subscribe_Form_Rules::get_effective( 'overlay' ) );
	}

	public function test_a_site_that_never_saved_rules_gets_todays_pop_up() {
		$this->assertSame( self::MODAL_TODAY, Subscribe_Form_Rules::get_effective( 'modal' ) );
	}

	public function test_the_pop_up_has_no_once_per_session_wait() {
		$this->assertWPError( Subscribe_Form_Rules::sanitize( 'modal', array( 'dismiss_wait' => 'session' ) ) );
	}

	public function test_the_pop_up_filters_from_before_the_rules_still_set_its_defaults_but_not_saved_rules() {
		add_filter( 'jetpack_subscribe_modal_load_time', fn() => 10500 );
		add_filter( 'jetpack_subscribe_modal_scroll_threshold', fn() => 150 );

		$this->assertSame(
			array(
				'delay'        => 11,
				'scroll'       => 100,
				'dismiss_wait' => 'day',
			) + Subscribe_Form_Rules::WHERE_DEFAULTS,
			Subscribe_Form_Rules::get_effective( 'modal' )
		);

		$saved = array(
			'delay'        => null,
			'scroll'       => 30,
			'dismiss_wait' => 'week',
		);
		update_option( 'jetpack_subscribe_modal_rules', $saved );
		$this->assertSame( $saved + Subscribe_Form_Rules::WHERE_DEFAULTS, Subscribe_Form_Rules::get_effective( 'modal' ) );
	}

	/**
	 * DOTCOM-20091's "Done when": rules saved first still cover posts published afterwards.
	 */
	public function test_a_pop_up_limited_to_a_category_or_tag_shows_on_those_posts_and_nowhere_else_including_new_posts() {
		$news = self::factory()->category->create( array( 'slug' => 'news' ) );
		$tag  = self::factory()->tag->create( array( 'slug' => 'featured' ) );

		foreach ( array(
			'category' => $news,
			'post_tag' => $tag,
		) as $field => $term_id ) {
			$rule = array(
				'taxonomy' => $field,
				'mode'     => 'include',
				'ids'      => array( $term_id ),
			);
			update_option(
				'jetpack_subscribe_modal_rules',
				array(
					'terms'               => array( $rule ),
					'show_on_other_pages' => true,
				)
			);

			$in_term = self::factory()->post->create(
				'category' === $field ? array( 'post_category' => array( $news ) ) : array( 'tags_input' => array( 'featured' ) )
			);
			$other   = self::factory()->post->create();
			$page    = self::factory()->post->create( array( 'post_type' => 'page' ) );

			$this->go_to( get_permalink( $in_term ) );
			$this->assertTrue( Subscribe_Form_Rules::shows_on_current_page( 'modal' ), "$field: a new post in the term" );
			$this->go_to( get_permalink( $other ) );
			$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( 'modal' ), "$field: a new post outside it" );
			$this->go_to( get_permalink( $page ) );
			$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( 'modal' ), "$field: a page" );
		}
	}

	/**
	 * @dataProvider provide_pop_up_waits
	 *
	 * @param string   $wait     Saved dismiss_wait.
	 * @param int|null $expected The `waitMs` the script gets.
	 */
	#[DataProvider( 'provide_pop_up_waits' )]
	public function test_the_pop_up_interval_filter_sets_the_length_of_its_day_wait( $wait, $expected ) {
		update_option( 'jetpack_subscribe_modal_rules', array( 'dismiss_wait' => $wait ) );
		add_filter( 'jetpack_subscribe_modal_interval', fn() => 2 );
		wp_register_script( 'subscribe-modal-js', 'https://example.com/modal.js', array(), '1', true );

		Subscribe_Form_Rules::enqueue_script_data( 'modal', 'subscribe-modal-js', 'JetpackSubscribeModal' );

		$inline = implode( '', wp_scripts()->get_data( 'subscribe-modal-js', 'before' ) );
		$data   = json_decode( substr( $inline, strlen( 'window.JetpackSubscribeModal = ' ), -1 ), true );
		$this->assertSame( $expected, $data['waitMs'] ?? null );
	}

	public static function provide_pop_up_waits() {
		return array(
			'day'  => array( 'day', 2 * HOUR_IN_SECONDS * 1000 ),
			'week' => array( 'week', null ),
		);
	}

	public function test_self_hosted_sites_get_the_rules_free() {
		$this->assertTrue( Subscribe_Form_Rules::is_supported() );
	}

	public function test_below_the_plan_the_overlay_follows_todays_rules_and_keeps_the_saved_ones() {
		$saved = array(
			'delay'        => 10,
			'scroll'       => 30,
			'dismiss_wait' => 'week',
		);
		update_option( 'jetpack_subscribe_overlay_rules', $saved );
		add_filter( 'jetpack_subscribe_form_rules_supported', '__return_false' );

		$this->assertSame( self::OVERLAY_TODAY, Subscribe_Form_Rules::get_effective( 'overlay' ) );

		remove_all_filters( 'jetpack_subscribe_form_rules_supported' );
		$this->assertSame( $saved, Subscribe_Form_Rules::get_effective( 'overlay' ) );
	}

	public function test_a_change_merges_into_the_saved_rules() {
		update_option(
			'jetpack_subscribe_overlay_rules',
			array(
				'delay'        => 10,
				'scroll'       => 30,
				'dismiss_wait' => 'week',
			)
		);

		$this->assertSame(
			array(
				'delay'        => null,
				'scroll'       => 30,
				'dismiss_wait' => 'forever',
			),
			Subscribe_Form_Rules::sanitize(
				'overlay',
				array(
					'delay'        => '',
					'dismiss_wait' => 'forever',
					'unknown'      => 'dropped',
				)
			)
		);
	}

	/**
	 * @dataProvider provide_invalid_changes
	 *
	 * @param mixed $change Rules sent by the client.
	 */
	#[DataProvider( 'provide_invalid_changes' )]
	public function test_invalid_rules_are_refused( $change ) {
		$this->assertWPError( Subscribe_Form_Rules::sanitize( 'overlay', $change ) );
	}

	public static function provide_invalid_changes() {
		return array(
			'not an object'     => array( 'delay=5' ),
			'both triggers off' => array(
				array(
					'delay'  => null,
					'scroll' => '',
				),
			),
			'negative delay'    => array( array( 'delay' => -1 ) ),
			'fractional scroll' => array( array( 'scroll' => '12.5' ) ),
			'scroll past 100'   => array( array( 'scroll' => 101 ) ),
			'unknown wait'      => array( array( 'dismiss_wait' => 'year' ) ),
		);
	}

	/**
	 * @dataProvider provide_incomplete_saved_rules
	 *
	 * @param array $saved    Value in the database.
	 * @param array $expected Value every get_option() reader gets.
	 */
	#[DataProvider( 'provide_incomplete_saved_rules' )]
	public function test_every_reader_gets_complete_rules( $saved, $expected ) {
		update_option( 'jetpack_subscribe_overlay_rules', $saved );

		$this->assertSame( $expected, get_option( 'jetpack_subscribe_overlay_rules' ) );
	}

	public static function provide_incomplete_saved_rules() {
		return array(
			'a field from a later version is missing' => array(
				array(
					'delay'        => 5,
					'dismiss_wait' => 'week',
				),
				array(
					'delay'        => 5,
					'scroll'       => null,
					'dismiss_wait' => 'week',
				),
			),
			'a value is corrupt'                      => array(
				array( 'dismiss_wait' => 'year' ),
				self::OVERLAY_TODAY,
			),
		);
	}

	/**
	 * @dataProvider provide_where_rules
	 *
	 * @param array  $where    Term rules as `taxonomy => [ mode, term slugs ]`.
	 * @param string $post     `news`, `news-local`, `tagged`, `uncategorized` or `none` for a page that is not a post.
	 * @param bool   $expected Whether the form shows.
	 */
	#[DataProvider( 'provide_where_rules' )]
	public function test_category_and_tag_rules( $where, $post, $expected ) {
		$news  = self::factory()->category->create( array( 'slug' => 'news' ) );
		$local = self::factory()->category->create(
			array(
				'slug'   => 'news-local',
				'parent' => $news,
			)
		);
		$tag   = self::factory()->tag->create( array( 'slug' => 'featured' ) );
		$gone  = self::factory()->category->create( array( 'slug' => 'deleted' ) );
		wp_delete_term( $gone, 'category' );
		$ids = array(
			'news'          => $news,
			'news-local'    => $local,
			'uncategorized' => (int) get_option( 'default_category' ),
			'featured'      => $tag,
			'deleted'       => $gone,
		);

		$posts = array(
			'news'          => self::factory()->post->create( array( 'post_category' => array( $news ) ) ),
			'news-local'    => self::factory()->post->create( array( 'post_category' => array( $local ) ) ),
			'tagged'        => self::factory()->post->create( array( 'tags_input' => array( 'featured' ) ) ),
			'uncategorized' => self::factory()->post->create(),
			'none'          => 0,
		);

		$rules = array( 'terms' => array() );
		foreach ( $where as $taxonomy => list( $mode, $slugs ) ) {
			$rules['terms'][] = array(
				'taxonomy' => $taxonomy,
				'mode'     => $mode,
				'ids'      => array_map( fn( $slug ) => $ids[ $slug ], $slugs ),
			);
		}

		$this->assertSame( $expected, Subscribe_Form_Rules::post_matches( $rules, $posts[ $post ] ) );
	}

	public static function provide_where_rules() {
		$only_news     = array( 'category' => array( 'include', array( 'news' ) ) );
		$except_news   = array( 'category' => array( 'exclude', array( 'news' ) ) );
		$news_featured = array(
			'category' => array( 'include', array( 'news' ) ),
			'post_tag' => array( 'include', array( 'featured' ) ),
		);
		$except_both   = array(
			'category' => array( 'exclude', array( 'news' ) ),
			'post_tag' => array( 'exclude', array( 'featured' ) ),
		);

		return array(
			'no rules, any post'                        => array( array(), 'news', true ),
			'no rules, not a post'                      => array( array(), 'none', true ),
			'only a category, in it'                    => array( $only_news, 'news', true ),
			'only a category, in a sub-category'        => array( $only_news, 'news-local', true ),
			'only a category, outside it'               => array( $only_news, 'tagged', false ),
			'only a category, not a post'               => array( $only_news, 'none', false ),
			'only Uncategorized, a post with none'      => array( array( 'category' => array( 'include', array( 'uncategorized' ) ) ), 'uncategorized', true ),
			'except a category, in a sub-category'      => array( $except_news, 'news-local', false ),
			'except a category, outside it'             => array( $except_news, 'tagged', true ),
			'except a category, not a post'             => array( $except_news, 'none', true ),
			'only a category and a tag, has just one'   => array( $news_featured, 'news', false ),
			'except a category and a tag, has just one' => array( $except_both, 'tagged', false ),
			'a taxonomy no longer registered'           => array( array( 'gone' => array( 'include', array( 'news' ) ) ), 'tagged', true ),
			'empty selection'                           => array( array( 'category' => array( 'include', array() ) ), 'tagged', true ),
			'only a deleted category'                   => array( array( 'category' => array( 'include', array( 'deleted' ) ) ), 'tagged', false ),
			'except a deleted category'                 => array( array( 'category' => array( 'exclude', array( 'deleted' ) ) ), 'tagged', true ),
			'a surviving category covers children'      => array( array( 'category' => array( 'include', array( 'deleted', 'news' ) ) ), 'news-local', true ),
			'outside the surviving category'            => array( array( 'category' => array( 'include', array( 'deleted', 'news' ) ) ), 'tagged', false ),
			'matching tag and deleted category'         => array( array( 'category' => array( 'include', array( 'deleted' ) ) ) + $news_featured, 'tagged', false ),
		);
	}

	/**
	 * @dataProvider provide_forms_with_term_rules
	 *
	 * @param string $form Form key.
	 */
	#[DataProvider( 'provide_forms_with_term_rules' )]
	public function test_deleting_the_last_included_tag_matches_no_posts_until_cleared( $form ) {
		$tag    = self::factory()->tag->create( array( 'slug' => 'featured' ) );
		$tagged = self::factory()->post->create( array( 'tags_input' => array( 'featured' ) ) );
		$other  = self::factory()->post->create( array( 'tags_input' => array( 'other' ) ) );
		$option = Subscribe_Form_Rules::get_option_name( $form );
		$terms  = array(
			array(
				'taxonomy' => 'post_tag',
				'mode'     => 'include',
				'ids'      => array( $tag ),
			),
		);
		update_option( $option, Subscribe_Form_Rules::sanitize( $form, array( 'terms' => $terms ) ) );
		$this->go_to( get_permalink( $tagged ) );
		$this->assertTrue( Subscribe_Form_Rules::shows_on_current_page( $form ) );
		$this->go_to( get_permalink( $other ) );
		$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( $form ) );

		wp_delete_term( $tag, 'post_tag' );
		$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( $form ) );
		$this->go_to( get_permalink( $tagged ) );
		$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( $form ) );

		$rules = Subscribe_Form_Rules::get_saved( $form );
		update_option( $option, Subscribe_Form_Rules::sanitize( $form, $rules ) );
		$this->assertSame( $terms, Subscribe_Form_Rules::get_saved( $form )['terms'] );
		$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( $form ) );

		update_option( $option, Subscribe_Form_Rules::sanitize( $form, array( 'terms' => array() ) ) );
		$this->assertTrue( Subscribe_Form_Rules::shows_on_current_page( $form ) );
	}

	public static function provide_forms_with_term_rules() {
		return array( array( 'modal' ), array( 'floating_button' ) );
	}

	/**
	 * @dataProvider provide_other_page_rules
	 *
	 * @param array $options  Saved visibility settings.
	 * @param bool  $expected Visibility outside posts.
	 */
	#[DataProvider( 'provide_other_page_rules' )]
	public function test_floating_button_include_rules_on_posts_and_other_pages( $options, $expected ) {
		$news = self::factory()->category->create();
		$rule = array(
			'taxonomy' => 'category',
			'mode'     => 'include',
			'ids'      => array( $news ),
		);
		update_option( 'jetpack_subscribe_floating_button_rules', array( 'terms' => array( $rule ) ) + $options );

		$match = self::factory()->post->create( array( 'post_category' => array( $news ) ) );
		$other = self::factory()->post->create();

		list( $front, $index, $page ) = self::factory()->post->create_many( 3, array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $index );

		foreach ( array( home_url( '/' ), get_permalink( $index ), get_permalink( $page ), get_category_link( $news ) ) as $url ) {
			$this->go_to( $url );
			$this->assertSame( $expected, Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ), $url );
		}

		$this->go_to( get_permalink( $match ) );
		$this->assertTrue( Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ) );
		foreach ( array( get_permalink( $other ), home_url( '/?s=news&cat=' . $news ), home_url( '/?p=99999999' ) ) as $url ) {
			$this->go_to( $url );
			$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ), $url );
		}
		wp_delete_term( $news, 'category' );
		$this->go_to( get_permalink( $match ) );
		$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ) );
		$this->go_to( get_permalink( $page ) );
		$this->assertSame( $expected, Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ) );
	}

	public static function provide_other_page_rules() {
		return array(
			'legacy'    => array( array(), false ),
			'checked'   => array( array( 'show_on_other_pages' => true ), true ),
			'unchecked' => array( array( 'show_on_other_pages' => false ), false ),
			'malformed' => array( array( 'show_on_other_pages' => 'invalid' ), false ),
		);
	}

	public function test_the_floating_button_leaves_excluded_posts_only_on_the_plan() {
		$news = self::factory()->category->create();
		$post = self::factory()->post->create( array( 'post_category' => array( $news ) ) );
		update_option(
			'jetpack_subscribe_floating_button_rules',
			array(
				'terms' => array(
					array(
						'taxonomy' => 'category',
						'mode'     => 'exclude',
						'ids'      => array( $news ),
					),
				),
			)
		);

		$this->go_to( home_url( '/' ) );
		$this->assertTrue( Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ) );
		$this->go_to( get_permalink( $post ) );
		$this->assertFalse( Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ) );

		add_filter( 'jetpack_subscribe_form_rules_supported', '__return_false' );
		$this->assertTrue( Subscribe_Form_Rules::shows_on_current_page( 'floating_button' ) );
	}

	public function test_floating_button_rules_take_existing_term_ids_and_ignore_timing() {
		list( $news, $sport, $deleted ) = self::factory()->category->create_many( 3 );
		wp_delete_term( $deleted, 'category' );

		$this->assertSame(
			array(
				'terms'               => array(
					array(
						'taxonomy' => 'category',
						'mode'     => 'include',
						'ids'      => array( $news, $sport ),
					),
					array(
						'taxonomy' => 'post_tag',
						'mode'     => 'exclude',
						'ids'      => array(),
					),
				),
				'show_on_other_pages' => false,
			),
			Subscribe_Form_Rules::sanitize(
				'floating_button',
				array(
					'terms' => array(
						array(
							'taxonomy' => 'category',
							'mode'     => 'include',
							'ids'      => array( (string) $news, $news, $sport, $deleted ),
						),
						array(
							'taxonomy' => 'post_tag',
							'mode'     => 'exclude',
							'ids'      => array(),
						),
					),
					'delay' => 10,
				)
			)
		);
	}

	public function test_a_saved_rule_on_a_taxonomy_since_gone_does_not_block_saving() {
		$news = self::factory()->category->create();
		$gone = array(
			'taxonomy' => 'gone',
			'mode'     => 'include',
			'ids'      => array( 4 ),
		);
		update_option( 'jetpack_subscribe_floating_button_rules', array( 'terms' => array( $gone ) ) );

		$change = array(
			'terms' => array(
				$gone,
				array(
					'taxonomy' => 'category',
					'mode'     => 'exclude',
					'ids'      => array( $news ),
				),
			),
		);
		$this->assertSame( $change + array( 'show_on_other_pages' => false ), Subscribe_Form_Rules::sanitize( 'floating_button', $change ) );
	}

	/**
	 * @dataProvider provide_invalid_where_changes
	 *
	 * @param array $change Rules sent by the client.
	 */
	#[DataProvider( 'provide_invalid_where_changes' )]
	public function test_invalid_where_rules_are_refused( $change ) {
		$this->assertWPError( Subscribe_Form_Rules::sanitize( 'floating_button', $change ) );
	}

	public static function provide_invalid_where_changes() {
		$rule = fn( $change ) => array(
			'terms' => array(
				array_merge(
					array(
						'taxonomy' => 'category',
						'mode'     => 'include',
						'ids'      => array( 4 ),
					),
					$change
				),
			),
		);

		return array(
			'terms not a list'       => array( array( 'terms' => array( 'category' => array() ) ) ),
			'unknown mode'           => array( $rule( array( 'mode' => 'only' ) ) ),
			'IDs not a list'         => array( $rule( array( 'ids' => '4,5' ) ) ),
			'term ID not whole'      => array( $rule( array( 'ids' => array( 0 ) ) ) ),
			'term by name'           => array( $rule( array( 'ids' => array( 'news' ) ) ) ),
			'unregistered taxonomy'  => array( $rule( array( 'taxonomy' => 'gone' ) ) ),
			'taxonomy not for posts' => array( $rule( array( 'taxonomy' => 'nav_menu' ) ) ),
			'taxonomy twice'         => array( array( 'terms' => array_merge( $rule( array() )['terms'], $rule( array() )['terms'] ) ) ),
		);
	}
}
