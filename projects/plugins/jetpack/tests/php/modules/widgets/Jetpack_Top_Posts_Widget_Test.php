<?php

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../../../modules/widgets/top-posts.php';

#[AllowMockObjectsWithoutExpectations /* getStubBuilder() (for partial stubs) doesn't exist until PHPUnit 12.5. */]
class Jetpack_Top_Posts_Widget_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Register a non-public post type, like the one Jetpack Forms stores responses in.
	 */
	public function set_up() {
		parent::set_up();
		register_post_type( 'jp_private_type', array( 'public' => false ) );
	}

	/**
	 * Remove the non-public post type.
	 */
	public function tear_down() {
		unregister_post_type( 'jp_private_type' );
		parent::tear_down();
	}

	/**
	 * Post types to request, with and without a public one left after filtering.
	 */
	public static function provide_types() {
		return array(
			'mixed types'       => array( array( 'jp_private_type', 'post' ) ),
			'only private type' => array( array( 'jp_private_type' ) ),
		);
	}

	/**
	 * @dataProvider provide_types
	 *
	 * @param string[] $types Post types to request.
	 */
	#[DataProvider( 'provide_types' )]
	public function test_widget_lists_only_public_post_types( $types ) {
		self::factory()->post->create( array( 'post_title' => 'Public post' ) );
		self::factory()->post->create(
			array(
				'post_title' => 'Private type entry',
				'post_type'  => 'jp_private_type',
			)
		);

		$widget = $this->getMockBuilder( Jetpack_Top_Posts_Widget::class )
			->onlyMethods( array( 'get_by_views' ) )
			->getMock();
		$widget->method( 'get_by_views' )->willReturn( array() );

		ob_start();
		$widget->widget(
			array(
				'before_widget' => '',
				'after_widget'  => '',
				'before_title'  => '',
				'after_title'   => '',
			),
			array( 'types' => $types )
		);
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Public post', $output );
		$this->assertStringNotContainsString( 'Private type entry', $output );
	}

	public function test_update_drops_non_public_post_types() {
		$instance = ( new Jetpack_Top_Posts_Widget() )->update( array( 'types' => array( 'jp_private_type', 'post' ) ), array() );

		$this->assertSame( array( 'post' ), $instance['types'] );
	}
}
