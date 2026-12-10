<?php
/**
 * View token tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-view-token/class-view-token.php';

/**
 * Class View_Token_Test
 */
class View_Token_Test extends \WorDBless\BaseTestCase {
	const BLOG_ID    = 1234;
	const BLOG_TOKEN = 'blogkey.blogsecret0123456789';
	const NOW        = 1800000000;

	/**
	 * Gives the site a stored Jetpack blog token, as an Atomic site has.
	 */
	public function set_up() {
		parent::set_up();
		Constants::set_constant( 'IS_ATOMIC', true );
		Jetpack_Options::update_option( 'blog_token', self::BLOG_TOKEN );
	}

	/**
	 * Clears the constants and the token.
	 */
	public function tear_down() {
		Constants::clear_constants();
		Jetpack_Options::delete_option( 'blog_token' );
		unset( $GLOBALS['wpcom_view_token_test_secret'] );
		parent::tear_down();
	}

	/**
	 * Mints a token the way WordPress.com does for an Atomic site.
	 *
	 * @param array  $claims Claims to override.
	 * @param string $secret Secret the key is derived from.
	 * @param mixed  $alg    Header algorithm.
	 * @return string
	 */
	private static function mint( array $claims = array(), string $secret = self::BLOG_TOKEN, $alg = 'HS256' ): string {
		$claims = array_merge(
			array(
				'v'     => 1,
				'site'  => self::BLOG_ID,
				'scope' => 'view',
				'iat'   => self::NOW,
				'exp'   => self::NOW + 300,
				'jti'   => 'abc',
			),
			$claims
		);
		$b64    = function ( $raw ) {
			return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
		};
		$signed = $b64( wp_json_encode( array( 'alg' => $alg ), JSON_UNESCAPED_SLASHES ) ) . '.' . $b64( wp_json_encode( $claims, JSON_UNESCAPED_SLASHES ) );
		$key    = hash_hmac( 'sha256', 'wpcom-view-token:v1', $secret, true );
		return $signed . '.' . $b64( hash_hmac( 'sha256', $signed, $key, true ) );
	}

	/**
	 * Tokens and the error each one gets ('' for valid).
	 *
	 * @return array
	 */
	public static function provide_tokens(): array {
		$valid = explode( '.', self::mint() );
		return array(
			'valid'              => array( self::mint(), '' ),
			'signed by another'  => array( self::mint( array(), 'other.secret' ), 'bad_signature' ),
			'tampered claims'    => array( $valid[0] . '.' . explode( '.', self::mint( array( 'site' => 99 ) ) )[1] . '.' . $valid[2], 'bad_signature' ),
			'unsigned'           => array( self::mint( array(), self::BLOG_TOKEN, 'none' ), 'malformed' ),
			'another algorithm'  => array( self::mint( array(), self::BLOG_TOKEN, 'HS512' ), 'malformed' ),
			'algorithm as array' => array( self::mint( array(), self::BLOG_TOKEN, array( 'HS256' ) ), 'malformed' ),
			'another site'       => array( self::mint( array( 'site' => 99 ) ), 'wrong_site' ),
			'site as a string'   => array( self::mint( array( 'site' => (string) self::BLOG_ID ) ), 'wrong_site' ),
			'other scope'        => array( self::mint( array( 'scope' => 'edit' ) ), 'wrong_scope' ),
			'expired'            => array( self::mint( array( 'exp' => self::NOW - 31 ) ), 'expired' ),
			'issued in a minute' => array( self::mint( array( 'iat' => self::NOW + 60 ) ), 'not_yet_valid' ),
			'lives an hour'      => array( self::mint( array( 'exp' => self::NOW + 3600 ) ), 'too_long' ),
			'no issue time'      => array( self::mint( array( 'iat' => null ) ), 'malformed' ),
			'expiry as a string' => array( self::mint( array( 'exp' => (string) ( self::NOW + 900 ) ) ), 'malformed' ),
			'other version'      => array( self::mint( array( 'v' => 2 ) ), 'malformed' ),
			'no signature'       => array( 'abc', 'malformed' ),
			'too long'           => array( str_repeat( 'a', 600 ) . '.b.c', 'malformed' ),
		);
	}

	/**
	 * Validation result for each token.
	 *
	 * @param string $token    Token.
	 * @param string $expected Error code, or '' for valid.
	 * @dataProvider provide_tokens
	 */
	#[DataProvider( 'provide_tokens' )]
	public function test_validate( string $token, string $expected ) {
		$result = View_Token::validate( $token, self::BLOG_ID, self::NOW );
		$this->assertSame( $expected, is_wp_error( $result ) ? $result->get_error_code() : '' );
	}

	/**
	 * A site without a blog token accepts nothing.
	 */
	public function test_no_key_without_blog_token() {
		Jetpack_Options::delete_option( 'blog_token' );
		$this->assertSame( 'no_key', View_Token::validate( self::mint(), self::BLOG_ID, self::NOW )->get_error_code() );
	}

	/**
	 * On Simple, the key comes from WordPress.com, never from a Jetpack blog token.
	 */
	public function test_simple_uses_wpcom_key() {
		require_once __DIR__ . '/wpcom-view-token-key-stub.php';
		Constants::set_constant( 'IS_WPCOM', true );
		$this->assertSame( 'no_key', View_Token::validate( self::mint(), self::BLOG_ID, self::NOW )->get_error_code() );

		$GLOBALS['wpcom_view_token_test_secret'] = 'simple-secret';
		$this->assertIsArray( View_Token::validate( self::mint( array(), 'simple-secret' ), self::BLOG_ID, self::NOW ) );
		$this->assertSame( 'bad_signature', View_Token::validate( self::mint(), self::BLOG_ID, self::NOW )->get_error_code() );
	}
}
