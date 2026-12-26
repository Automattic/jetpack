<?php
/**
 * Triggers for Jetpack events that reach the site, but not as one hook per event.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Social shares and blocked logins.
 */
class Jetpack_Events {

	const SHARED       = 'jetpack_post_shared';
	const SHARE_FAILED = 'jetpack_share_failed';
	const BLOCKED      = 'jetpack_login_blocked';

	const BLOCKED_OPTION = 'jetpack_flow_blocked_logins';

	/**
	 * Where Jetpack Social keeps the results of a post's shares.
	 */
	const SHARES_META = '_publicize_shares';

	/**
	 * Listen.
	 *
	 * @return void
	 */
	public static function init() {
		add_action(
			'added_post_meta',
			static function ( $meta_id, $post_id, $key, $value ) {
				if ( self::SHARES_META === $key ) {
					self::shared( $post_id, $value, array() );
				}
			},
			10,
			4
		);
		// Runs before the change is saved, so the old value is still there to compare with.
		add_action(
			'update_post_meta',
			static function ( $meta_id, $post_id, $key, $value ) {
				if ( self::SHARES_META === $key ) {
					self::shared( $post_id, $value, get_post_meta( $post_id, $key, true ) );
				}
			},
			10,
			4
		);
		add_action( 'jpp_kill_login', array( __CLASS__, 'login_blocked' ) );
	}

	/**
	 * Catalog entries.
	 *
	 * @return array<string,array>
	 */
	public static function catalog() {
		$social = array( 'product' => 'jetpack' ) + Catalog::jetpack_feature( '\Automattic\Jetpack\Publicize\Publicize', 'publicize', __( 'Jetpack Social turned on', 'jetpack-flow-pkg' ) );
		$tokens = array( 'post_id', 'post_title', 'post_url', 'service', 'account' );
		return array(
			self::SHARED       => array(
				'label'       => __( 'Post shared to social media', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack Social shares a post. Runs once for each account.', 'jetpack-flow-pkg' ),
				'tokens'      => array_merge( $tokens, array( 'share_url' ) ),
			) + $social,
			self::SHARE_FAILED => array(
				'label'       => __( 'Sharing to social media failed', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack Social could not share a post. Runs once for each account.', 'jetpack-flow-pkg' ),
				'tokens'      => array_merge( $tokens, array( 'error' ) ),
			) + $social,
			self::BLOCKED      => array(
				'label'       => __( 'Login blocked', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack brute force protection blocks someone from logging in. Runs at most once an hour, with the number of blocks since the last run.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'ip', 'blocked_count' ),
			) + Catalog::jetpack_feature( '\Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection', 'protect', __( 'Brute force protection turned on in Jetpack', 'jetpack-flow-pkg' ) ),
		);
	}

	/**
	 * Fire for each new result among a post's shares. WordPress.com sends all of them every time.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $shares  Results now.
	 * @param mixed $before  Results until now.
	 * @return void
	 */
	private static function shared( $post_id, $shares, $before ) {
		$key  = static fn( $share ) => implode( '|', array( $share['connection_id'] ?? '', $share['timestamp'] ?? '', $share['status'] ?? '' ) );
		$seen = array_map( $key, self::list_shares( $before ) );
		foreach ( self::list_shares( $shares ) as $share ) {
			$status = $share['status'] ?? '';
			// An imported post brings its old shares along.
			$is_old = (int) ( $share['timestamp'] ?? 0 ) < time() - DAY_IN_SECONDS;
			if ( $is_old || ! in_array( $status, array( 'success', 'failure' ), true ) || in_array( $key( $share ), $seen, true ) ) {
				continue;
			}
			$message = (string) ( $share['message'] ?? '' );
			Engine::fire(
				'success' === $status ? self::SHARED : self::SHARE_FAILED,
				array(
					'post_id'    => (int) $post_id,
					'post_title' => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
					'post_url'   => (string) get_permalink( $post_id ),
					'service'    => (string) ( $share['service'] ?? '' ),
					'account'    => (string) ( $share['external_name'] ?? '' ),
				) + ( 'success' === $status ? array( 'share_url' => $message ) : array( 'error' => $message ) )
			);
		}
	}

	/**
	 * Shares as a list. WordPress.com used to save each one on its own.
	 *
	 * @param mixed $value Meta value.
	 * @return array[]
	 */
	private static function list_shares( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_filter( isset( $value['status'] ) ? array( $value ) : $value, 'is_array' );
	}

	/**
	 * Fire for a blocked login, or only count it when a flow ran within the hour. Attacks make thousands.
	 *
	 * @param string $ip Blocked address.
	 * @return void
	 */
	public static function login_blocked( $ip ) {
		if ( ! Flow_Store::enabled_for( self::BLOCKED ) ) {
			return;
		}
		$state = (array) get_option( self::BLOCKED_OPTION, array() );
		$count = (int) ( $state['count'] ?? 0 ) + 1;
		$due   = time() - (int) ( $state['fired'] ?? 0 ) >= HOUR_IN_SECONDS;
		update_option(
			self::BLOCKED_OPTION,
			array(
				'count' => $due ? 0 : $count,
				'fired' => $due ? time() : (int) $state['fired'],
			),
			false
		);
		if ( $due ) {
			Engine::fire(
				self::BLOCKED,
				array(
					'ip'            => (string) $ip,
					'blocked_count' => $count,
				)
			);
		}
	}
}
