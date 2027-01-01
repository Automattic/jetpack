<?php
/**
 * Star Rating block tests.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/rating-star/rating-meta.php';

/**
 * Star Rating block tests.
 */
class Rating_Star_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Test how many symbols the block renders for a given rating and maximum.
	 *
	 * @dataProvider provide_ratings
	 *
	 * @param array  $attributes    Block attributes, merged over the block.json defaults.
	 * @param int    $hifi_symbols  Expected number of high-fidelity (SVG) symbols.
	 * @param int    $lofi_symbols  Expected number of low-fidelity (emoji) symbols.
	 * @param string $screen_reader Expected screen reader text.
	 */
	#[DataProvider( 'provide_ratings' )]
	public function test_render_block_symbol_count( $attributes, $hifi_symbols, $lofi_symbols, $screen_reader ) {
		$html = jetpack_rating_meta_render_block(
			array_merge(
				array(
					'rating'      => 1,
					'maxRating'   => 5,
					'ratingStyle' => 'star',
				),
				$attributes
			)
		);

		$this->assertSame( $hifi_symbols, substr_count( $html, '<span style="display: none;"' ) );
		$this->assertSame( $lofi_symbols, substr_count( $html, '⭐' ) );
		$this->assertStringContainsString( $screen_reader, $html );
	}

	/**
	 * Provide ratings within and beyond the editor's range.
	 *
	 * @return array
	 */
	public static function provide_ratings() {
		return array(
			'whole rating'           => array( array( 'rating' => 3 ), 5, 3, 'Rating: 3 out of 5.' ),
			'half rating'            => array( array( 'rating' => 3.5 ), 5, 3, 'Rating: 3.5 out of 5.' ),
			'half star only'         => array( array( 'rating' => 0.5 ), 5, 0, 'Rating: 0.5 out of 5.' ),
			'huge maximum'           => array( array( 'maxRating' => 100000000 ), 10, 1, 'Rating: 1 out of 10.' ),
			'huge rating'            => array( array( 'rating' => 100000000 ), 5, 5, 'Rating: 5 out of 5.' ),
			'negative values'        => array(
				array(
					'rating'    => -3,
					'maxRating' => -3,
				),
				1,
				0,
				'Rating: 0 out of 1.',
			),
			'numeric strings'        => array(
				array(
					'rating'    => '2.5',
					'maxRating' => '1e9',
				),
				10,
				2,
				'Rating: 2.5 out of 10.',
			),
			'float beyond int range' => array( array( 'maxRating' => 1e20 ), 10, 1, 'Rating: 1 out of 10.' ),
		);
	}
}
