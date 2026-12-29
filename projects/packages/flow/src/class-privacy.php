<?php
/**
 * Answers WordPress's requests to export or erase someone's personal data.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Custom_Triggers;
use Automattic\Jetpack\Flow\Triggers\Jetpack_Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Finds what runs and the list of payments hold about an email address.
 */
class Privacy {

	const PER_PAGE = 100;

	/**
	 * Add Flow to the tools under Tools > Export and Erase Personal Data.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'add_eraser' ) );
	}

	/**
	 * Add the exporter.
	 *
	 * @param array[] $exporters Exporters.
	 * @return array[]
	 */
	public static function add_exporter( $exporters ) {
		$exporters['jetpack-flow'] = array(
			'exporter_friendly_name' => __( 'Jetpack Flow', 'jetpack-flow-pkg' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param array[] $erasers Erasers.
	 * @return array[]
	 */
	public static function add_eraser( $erasers ) {
		$erasers['jetpack-flow'] = array(
			'eraser_friendly_name' => __( 'Jetpack Flow', 'jetpack-flow-pkg' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export runs and payments.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data:array[],done:bool}
	 */
	public static function export( $email, $page = 1 ) {
		$ids  = self::possible_runs( $email );
		$page = max( 1, (int) $page );
		$data = array();
		foreach ( array_slice( $ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $id ) {
			$run = Run_Store::get( $id );
			if ( $run && self::is_about( $run, $email ) ) {
				$messages = array_filter( array_column( $run['data']['log'], 'message' ), static fn( $message ) => self::mentions( $message, $email ) );
				$data[]   = array(
					'group_id'    => 'jetpack-flow-runs',
					'group_label' => __( 'Flow runs', 'jetpack-flow-pkg' ),
					'item_id'     => "jetpack-flow-run-$id",
					'data'        => self::rows(
						array(
							__( 'Flow', 'jetpack-flow-pkg' ) => $run['name'],
							__( 'Date', 'jetpack-flow-pkg' ) => $run['created'],
						) + $run['data']['payload'] + array( __( 'Error', 'jetpack-flow-pkg' ) => implode( "\n", $messages ) )
					),
				);
			}
		}
		foreach ( 1 === $page ? self::payments( $email ) : array() as $id => $payment ) {
			$data[] = array(
				'group_id'    => 'jetpack-flow-payments',
				'group_label' => __( 'Jetpack payments', 'jetpack-flow-pkg' ),
				'item_id'     => "jetpack-flow-payment-$id",
				'data'        => self::rows( $payment ),
			);
		}
		return array(
			'data' => $data,
			'done' => $page * self::PER_PAGE >= count( $ids ),
		);
	}

	/**
	 * Delete runs, waiting ones too, and take the person out of the payments.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( $email ) {
		$deleted  = 0;
		$retained = 0;
		$done     = true;
		// Deleted runs drop out of the list, so every page starts at its beginning.
		foreach ( self::possible_runs( $email ) as $id ) {
			if ( $deleted >= self::PER_PAGE ) {
				$done = false;
				break;
			}
			$run = Run_Store::get( $id );
			if ( ! $run || ! self::is_about( $run, $email ) ) {
				continue;
			}
			// A run that is going saves its data again after each step. Cancelling first keeps a waiting one from starting.
			$pending = in_array( $run['status'], array( Run_Store::QUEUED, Run_Store::WAITING ), true );
			$stopped = Run_Store::RUNNING !== $run['status'] && ( ! $pending || Run_Store::move( $id, $run['status'], Run_Store::CANCELLED ) );
			if ( $stopped && Custom_Triggers::quietly( static fn() => wp_delete_post( $id, true ) ) ) {
				++$deleted;
			} else {
				++$retained;
			}
		}

		$messages = array();
		if ( $done && $retained ) {
			$messages[] = __( 'A flow was still working with this data. Erase it again in an hour.', 'jetpack-flow-pkg' );
		}
		$payments = self::payments( $email );
		if ( $payments ) {
			$state = get_option( Jetpack_Payments::OPTION );
			foreach ( array_keys( $payments ) as $id ) {
				// Without the payment itself, the next check would take it for a new one.
				$state['payments'][ $id ] = array(
					'name'  => '',
					'email' => '',
				) + $state['payments'][ $id ];
			}
			update_option( Jetpack_Payments::OPTION, $state, false );
			$messages[] = __( 'Jetpack Flow no longer has the name and email of this person\'s payments, but reads them again from WordPress.com while a flow about payments is on and WordPress.com still lists them.', 'jetpack-flow-pkg' );
		}
		return array(
			'items_removed'  => $deleted || $payments,
			'items_retained' => $retained > 0,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * IDs of the runs whose data has the address somewhere, perhaps as part of another one. Oldest first.
	 *
	 * @param string $email Email address.
	 * @return int[]
	 */
	private static function possible_runs( $email ) {
		global $wpdb;
		if ( '' === trim( (string) $email ) ) {
			return array();
		}
		// Runs are stored as JSON, which writes some characters differently.
		$text = substr( (string) wp_json_encode( trim( $email ), JSON_UNESCAPED_SLASHES ), 1, -1 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Loading every run to look inside would take too much memory.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM $wpdb->postmeta WHERE meta_key = %s AND meta_value LIKE %s ORDER BY post_id", Run_Store::META_DATA, '%' . $wpdb->esc_like( $text ) . '%' ) );
		$ids = array_map( 'intval', $ids );
		// Runs about a user have only the ID, and perhaps what they logged in from.
		$user = get_user_by( 'email', trim( $email ) );
		if ( $user ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$about = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s AND meta_value = %s", Run_Store::META_ABOUT, 'user:' . $user->ID ) );
			$ids   = array_unique( array_merge( $ids, array_map( 'intval', $about ) ) );
			sort( $ids );
		}
		return $ids;
	}

	/**
	 * Whether a run carried or logged the address. Its steps do not count, as those are the site's own settings.
	 *
	 * @param array  $run   Run.
	 * @param string $email Email address.
	 * @return bool
	 */
	private static function is_about( $run, $email ) {
		$user = get_user_by( 'email', trim( $email ) );
		if ( $user && $run['data']['payload'] && 'user:' . $user->ID === $run['about'] ) {
			return true;
		}
		return self::mentions( array( $run['data']['payload'], $run['data']['log'] ), $email );
	}

	/**
	 * Whether a value has exactly this address in it.
	 *
	 * @param mixed  $value Text, or nested data.
	 * @param string $email Email address.
	 * @return bool
	 */
	private static function mentions( $value, $email ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( self::mentions( (string) $key, $email ) || self::mentions( $item, $email ) ) {
					return true;
				}
			}
			return false;
		}
		return is_string( $value ) && (bool) preg_match( '/(?<![\w.+-])' . preg_quote( trim( $email ), '/' ) . '(?![\w-]|\.\w)/iu', $value );
	}

	/**
	 * Remembered payments of the address, by ID.
	 *
	 * @param string $email Email address.
	 * @return array[]
	 */
	private static function payments( $email ) {
		$state = get_option( Jetpack_Payments::OPTION );
		$email = strtolower( trim( (string) $email ) );
		return '' === $email || ! is_array( $state ) ? array() : array_filter( $state['payments'], static fn( $payment ) => strtolower( $payment['email'] ) === $email );
	}

	/**
	 * Values in the format of an export, which shows them as HTML.
	 *
	 * @param array $values Values by name.
	 * @return array[]
	 */
	private static function rows( $values ) {
		$rows = array();
		foreach ( $values as $name => $value ) {
			$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( '' !== $text ) {
				$rows[] = array(
					'name'  => esc_html( $name ),
					'value' => esc_html( $text ),
				);
			}
		}
		return $rows;
	}
}
