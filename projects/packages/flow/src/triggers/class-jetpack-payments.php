<?php
/**
 * Triggers for Jetpack's own payments, donations and paid subscriptions.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Checkout happens on WordPress.com, which tells the site nothing, so compare its list of payments with the last one.
 *
 * @todo Have WordPress.com send these events to the site as they happen, then remove the hourly check.
 */
class Jetpack_Payments {

	const HOOK = 'jetpack_flow_check_payments';

	const OPTION = 'jetpack_flow_seen_payments';

	const PAYMENT  = 'jetpack_payment_received';
	const DONATION = 'jetpack_donation_received';
	const STARTED  = 'jetpack_subscription_started';
	const ENDED    = 'jetpack_subscription_ended';

	/**
	 * WordPress.com's fixed page size.
	 */
	const PER_PAGE = 50;

	/**
	 * Most pages read per check.
	 */
	const MAX_PAGES = 40;

	/**
	 * Pages read at each end of a longer list.
	 */
	const END_PAGES = 20;

	/**
	 * Hook up the check, and make the first one as soon as a flow is turned on.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'check' ) );
		add_action(
			'save_post_' . Flow_Post_Type::POST_TYPE,
			static function ( $id, $post ) {
				if ( 'publish' === $post->post_status && ! get_option( self::OPTION ) && ! wp_next_scheduled( self::HOOK ) ) {
					wp_schedule_single_event( time(), self::HOOK );
				}
			},
			10,
			2
		);
	}

	/**
	 * Catalog entries.
	 *
	 * @return array<string,array>
	 */
	public static function catalog() {
		$shared = array(
			'product'   => 'jetpack',
			'tokens'    => array( 'name', 'email', 'amount', 'currency', 'plan', 'interval', 'total_paid', 'payment_type', 'payment_id' ),
			'available' => class_exists( 'Jetpack_Memberships' ),
			'requires'  => 'jetpack',
		);
		return array(
			self::PAYMENT  => array(
				'label'       => __( 'Jetpack payment received', 'jetpack-flow-pkg' ),
				'description' => __( 'Someone pays through a Jetpack payment button, paywall or paid newsletter, including renewals. Checked hourly. Donations have their own trigger.', 'jetpack-flow-pkg' ),
			) + $shared,
			self::DONATION => array(
				'label'       => __( 'Donation received', 'jetpack-flow-pkg' ),
				'description' => __( 'Someone donates through the Jetpack Donations Form, once or as a repeat donation. Checked hourly.', 'jetpack-flow-pkg' ),
			) + $shared,
			self::STARTED  => array(
				'label'       => __( 'Paid subscription started', 'jetpack-flow-pkg' ),
				'description' => __( 'Someone starts a monthly or yearly Jetpack plan or donation. {{payment_type}} is payment or donation. Checked hourly.', 'jetpack-flow-pkg' ),
			) + $shared,
			self::ENDED    => array(
				'label'       => __( 'Paid subscription ended', 'jetpack-flow-pkg' ),
				'description' => __( 'A monthly or yearly Jetpack plan or donation is no longer active. {{payment_type}} is payment or donation. Checked hourly.', 'jetpack-flow-pkg' ),
			) + $shared,
		);
	}

	/**
	 * Look for changes, if a flow uses them.
	 *
	 * @return void
	 */
	public static function check() {
		$used = false;
		foreach ( array_keys( self::catalog() ) as $trigger ) {
			$used = $used || Flow_Store::enabled_for( $trigger );
		}
		if ( ! $used ) {
			// Otherwise turning a flow on later would run it for everything since.
			delete_option( self::OPTION );
			return;
		}

		$list = self::fetch();
		if ( $list ) {
			self::compare( $list['payments'], $list['complete'] );
		}
	}

	/**
	 * Fire the triggers for what changed since the last list. The first list only sets the starting point.
	 *
	 * @param array[] $rows     Payments as WordPress.com sends them.
	 * @param bool    $complete Whether these are all of them.
	 * @return void
	 */
	public static function compare( $rows, $complete ) {
		$last = get_option( self::OPTION );
		$seen = is_array( $last ) ? $last['payments'] : array();
		$now  = array();
		foreach ( $rows as $row ) {
			$payment = self::read( $row );
			if ( $payment['payment_id'] ) {
				$now[ $payment['payment_id'] ] = $payment;
			}
		}

		// Saved before firing, so a check that is cut off loses events rather than repeating them.
		update_option(
			self::OPTION,
			array(
				'checked'  => time(),
				'payments' => $complete ? $now : $now + $seen,
			),
			false
		);
		if ( ! is_array( $last ) ) {
			return;
		}

		foreach ( $now as $id => $payment ) {
			$repeats = 'one-time' !== $payment['interval'];
			$is_new  = ! isset( $seen[ $id ] );
			// An older one that shows up again, such as after a failed renewal, is not new.
			if ( $is_new && strtotime( $payment['started'] . ' UTC' ) < $last['checked'] - HOUR_IN_SECONDS ) {
				continue;
			}
			if ( $is_new && $repeats ) {
				Engine::fire( self::STARTED, self::payload( $payment, $payment['price'] ) );
			}
			$paid = round( $payment['total_paid'] - ( $is_new ? 0 : $seen[ $id ]['total_paid'] ), 2 );
			if ( $paid > 0 ) {
				Engine::fire( 'donation' === $payment['payment_type'] ? self::DONATION : self::PAYMENT, self::payload( $payment, $paid ) );
			}
		}

		foreach ( $complete ? array_diff_key( $seen, $now ) : array() as $payment ) {
			if ( 'one-time' !== $payment['interval'] ) {
				Engine::fire( self::ENDED, self::payload( $payment, $payment['price'] ) );
			}
		}
	}

	/**
	 * Every active subscription and one-time payment on WordPress.com.
	 *
	 * @return array{payments:array[],complete:bool}|null Null when it could not be read.
	 */
	private static function fetch() {
		$owner = ( new Manager() )->get_connection_owner_id();
		if ( ! $owner ) {
			return null;
		}

		$rows     = array();
		$total    = 0;
		$previous = get_current_user_id();
		// WordPress.com shows payments to a connected user, not to the site.
		wp_set_current_user( $owner );
		try {
			$first = self::fetch_page( 0 );
			if ( ! $first ) {
				return null;
			}
			$rows  = $first['ownerships'];
			$total = (int) $first['total'];
			$pages = $total > self::PER_PAGE ? range( 1, (int) ceil( $total / self::PER_PAGE ) - 1 ) : array();
			if ( count( $pages ) >= self::MAX_PAGES ) {
				// The order is WordPress.com's, so look for new payments at both ends.
				$pages = array_merge( array_slice( $pages, 0, self::END_PAGES - 1 ), array_slice( $pages, -self::END_PAGES ) );
			}
			foreach ( $pages as $page ) {
				$next = self::fetch_page( $page );
				if ( ! $next ) {
					return null;
				}
				$rows = array_merge( $rows, $next['ownerships'] );
			}
		} finally {
			wp_set_current_user( $previous );
		}

		return array(
			'payments' => $rows,
			'complete' => count( array_unique( array_column( $rows, 'id' ) ) ) >= $total,
		);
	}

	/**
	 * One page of the list.
	 *
	 * @param int $page Page, from 0.
	 * @return array|null
	 */
	private static function fetch_page( $page ) {
		$response = Client::wpcom_json_api_request_as_user(
			sprintf( '/sites/%d/memberships/subscribers?offset=%d', Manager::get_site_id( true ), $page * self::PER_PAGE ),
			'2',
			array(
				'method'  => 'GET',
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		// Some failures come with a success status, and only a real answer has both.
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $body['ownerships'] ?? null ) && isset( $body['total'] ) ? $body : null;
	}

	/**
	 * Keep what the triggers need from a payment.
	 *
	 * @param array $row Payment as WordPress.com sends it.
	 * @return array
	 */
	private static function read( $row ) {
		$user = (array) ( $row['user'] ?? array() );
		$plan = (array) ( $row['plan'] ?? array() );
		return array(
			'payment_id'   => (int) ( $row['id'] ?? 0 ),
			'name'         => html_entity_decode( (string) ( $user['name'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
			'email'        => (string) ( $user['user_email'] ?? '' ),
			'plan'         => html_entity_decode( (string) ( $plan['title'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
			'price'        => (float) ( $plan['renewal_price'] ?? 0 ),
			'currency'     => (string) ( $plan['currency'] ?? '' ),
			'interval'     => (string) ( $plan['renew_interval'] ?? 'one-time' ),
			'total_paid'   => (float) ( $row['all_time_total'] ?? 0 ),
			'payment_type' => self::is_donation( $plan ) ? 'donation' : 'payment',
			'started'      => (string) ( $row['start_date'] ?? '' ),
		);
	}

	/**
	 * Whether a plan is one of the Donations Form's.
	 *
	 * @param array $plan Plan as WordPress.com sends it.
	 * @return bool
	 */
	private static function is_donation( $plan ) {
		if ( isset( $plan['type'] ) ) {
			return 'donation' === $plan['type'];
		}
		foreach ( self::donation_plans() as $donation ) {
			if ( isset( $plan['connected_account_product_id'] ) ) {
				if ( (int) $plan['connected_account_product_id'] === $donation['product_id'] ) {
					return true;
				}
			} elseif ( array( $plan['title'] ?? '', $plan['currency'] ?? '', $plan['renew_interval'] ?? '' ) === $donation['name'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The Donations Form's plans, which WordPress.com keeps a copy of on the site.
	 *
	 * @return array[]
	 */
	private static function donation_plans() {
		// WP_Query caches the result.
		$posts = get_posts(
			array(
				'post_type'      => 'jp_mem_plan',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'meta_key'       => 'jetpack_memberships_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'donation', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return array_map(
			static function ( $post ) {
				return array(
					'product_id' => (int) get_post_meta( $post->ID, 'jetpack_memberships_product_id', true ),
					'name'       => array( $post->post_title, get_post_meta( $post->ID, 'jetpack_memberships_currency', true ), get_post_meta( $post->ID, 'jetpack_memberships_interval', true ) ),
				);
			},
			$posts
		);
	}

	/**
	 * Values for {{tokens}}.
	 *
	 * @param array $payment Payment.
	 * @param float $amount  Amount this event is about.
	 * @return array
	 */
	private static function payload( $payment, $amount ) {
		unset( $payment['price'], $payment['started'] );
		return array( 'amount' => $amount ) + $payment;
	}
}
