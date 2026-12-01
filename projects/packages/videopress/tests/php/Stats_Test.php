<?php
/**
 * Tests for VideoPress stats requests.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Error;

/**
 * Tests for VideoPress stats requests.
 */
class Stats_Test extends BaseTestCase {

	/**
	 * Preserve API parameters when PHP uses HTML query separators.
	 */
	public function test_featured_stats_with_html_query_separator() {
		$original_separator = ini_get( 'arg_separator.output' );
		$query              = array();
		$capture_url        = static function ( $url ) use ( &$query ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			return $url;
		};
		$prevent_http       = static function () {
			return new WP_Error( 'test_request_blocked' );
		};

		add_filter( 'jetpack_remote_request_url', $capture_url );
		add_filter( 'pre_http_request', $prevent_http );
		ini_set( 'arg_separator.output', '&amp;' );

		try {
			Stats::get_featured_stats( 60, 'day' );
		} finally {
			ini_set( 'arg_separator.output', $original_separator );
			remove_filter( 'jetpack_remote_request_url', $capture_url );
			remove_filter( 'pre_http_request', $prevent_http );
		}

		$this->assertSame(
			array(
				'check_stats_module' => 'false',
				'period'             => 'day',
				'num'                => '60',
				'complete_stats'     => '1',
			),
			$query
		);
	}

	/**
	 * Read replies that follow Core's `pre_http_request` format, which doesn't require `http_response`.
	 *
	 * @dataProvider provide_video_plays_replies
	 * @param array|WP_Error $reply    Reply returned by the `pre_http_request` filter.
	 * @param array|string   $expected Expected result, or the expected error code.
	 */
	#[DataProvider( 'provide_video_plays_replies' )]
	public function test_fetch_video_plays_without_http_response_object( $reply, $expected ) {
		$paths   = array();
		$result  = null;
		$respond = static function ( $preempt, $args, $url ) use ( $reply, &$paths ) {
			$paths[] = wp_parse_url( $url, PHP_URL_PATH );
			return $reply;
		};

		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'blog_token', 'blog.token' );
		\Jetpack_Options::update_option( 'id', 1234 );
		add_filter( 'pre_http_request', $respond, 10, 3 );

		try {
			$result = Stats::fetch_video_plays();
		} finally {
			remove_filter( 'pre_http_request', $respond );
			\Jetpack_Options::delete_option( array( 'blog_token', 'id' ) );
			Constants::clear_constants();
		}

		$this->assertSame( array( '/rest/v1.1/sites/1234/stats/video-plays' ), $paths );
		$this->assertSame( $expected, is_wp_error( $result ) ? $result->get_error_code() : $result );
	}

	/**
	 * Replies to the video plays request, and what each should return.
	 *
	 * @return array[]
	 */
	public static function provide_video_plays_replies() {
		$data    = array( 'days' => array( '2026-11-30' => array( 'total_plays' => 3 ) ) );
		$reply   = static function ( $code ) use ( $data ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $data, JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => $code,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		$success = array(
			'code' => 200,
			'data' => $data,
		);

		return array(
			'success'                   => array( $reply( 200 ), $success ),
			'success, code is a string' => array( $reply( '200' ), $success ),
			'non-200 status'            => array( $reply( 503 ), 'videopress_stats_error' ),
			'transport error'           => array( new WP_Error( 'http_request_failed' ), 'http_request_failed' ),
		);
	}
}
