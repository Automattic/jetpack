<?php
/**
 * Events from connected mailing services.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\REST_Controller;
use Automattic\Jetpack\Flow\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Keeps webhooks in each connected account while an enabled flow needs them, and receives what they send.
 */
class Service_Events {

	const HOOK = 'jetpack_flow_sync_webhooks';

	/**
	 * Connections that can send events, keyed by ID: `integration`, `token`, `hooks` by list, `lists` with names, and `error`.
	 *
	 * Autoloaded, as the catalog of triggers is built on every request.
	 */
	const OPTION = 'jetpack_flow_service_events';

	/**
	 * Seconds that removing webhooks may keep a person waiting.
	 */
	const MAX_WAIT = 10;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'sync' ) );
		add_action( 'save_post_' . Flow_Post_Type::POST_TYPE, array( __CLASS__, 'plan_sync' ), 10, 0 );
	}

	/**
	 * Look at the webhooks soon, away from the current request.
	 *
	 * @return void
	 */
	public static function plan_sync() {
		if ( self::all() && ! Scheduler::next( self::HOOK ) ) {
			Scheduler::once( time(), self::HOOK );
			Scheduler::start_queue();
		}
	}

	/**
	 * Whether a service has a connection that can send events.
	 *
	 * @param string $integration Service ID.
	 * @return bool
	 */
	public static function is_connected( $integration ) {
		return in_array( $integration, array_column( self::all(), 'integration' ), true );
	}

	/**
	 * Why a connection cannot send every event that flows wait for.
	 *
	 * @param int $id Connection ID.
	 * @return string Empty when nothing is wrong.
	 */
	public static function problem( $id ) {
		return self::all()[ $id ]['error'] ?? '';
	}

	/**
	 * Start over with a connection that was added or changed. The new secret address makes events of an old account useless.
	 *
	 * @param Integration $integration Service.
	 * @param int         $id          Connection ID.
	 * @return void
	 */
	public static function connect( $integration, $id ) {
		if ( ! $integration instanceof Mailing_Service ) {
			return;
		}
		$all        = self::all();
		$all[ $id ] = array(
			'integration' => $integration->id(),
			'token'       => bin2hex( random_bytes( 32 ) ),
			'hooks'       => array(),
			'lists'       => array(),
			'error'       => '',
		);
		update_option( self::OPTION, $all, true );
		self::plan_sync();
	}

	/**
	 * Remove a connection's webhooks while its keys are still here, then forget them.
	 *
	 * @param int $id Connection ID.
	 * @return void
	 */
	public static function disconnect( $id ) {
		$entry = self::all()[ $id ] ?? null;
		if ( ! $entry ) {
			return;
		}
		$service     = Integrations::get( $entry['integration'] );
		$credentials = $entry['hooks'] ? Connection_Store::credentials( $id ) : array();
		$until       = time() + self::MAX_WAIT;
		foreach ( $service instanceof Mailing_Service && ! is_wp_error( $credentials ) ? $entry['hooks'] : array() as $list => $hook ) {
			if ( time() >= $until ) {
				break;
			}
			// One that stays behind only gets a 404 from here on.
			$service->remove_webhook( $credentials, (string) $list, $hook );
		}
		$all = self::all();
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, true );
	}

	/**
	 * Add the webhooks that enabled flows need, and remove the others.
	 *
	 * @return void
	 */
	public static function sync() {
		foreach ( self::all() as $id => $entry ) {
			$service = Integrations::get( $entry['integration'] );
			if ( ! $service instanceof Mailing_Service ) {
				continue;
			}
			$needed = (bool) array_filter( array_keys( $service->triggers() ), array( Flow_Store::class, 'enabled_for' ) );
			if ( ! $needed && ! $entry['hooks'] && '' === $entry['error'] ) {
				continue;
			}
			$credentials = Connection_Store::credentials( $id );
			$error       = is_wp_error( $credentials ) ? $credentials : ( $needed ? self::add( $service, $id, $entry, $credentials ) : self::remove( $service, $id, $entry, $credentials ) );
			self::change( $id, $entry['token'], array( 'error' => is_wp_error( $error ) ? $error->get_error_message() : '' ) );
		}
	}

	/**
	 * Add webhooks that are missing, for example to a new list.
	 *
	 * @param Mailing_Service $service     Service.
	 * @param int             $id          Connection ID.
	 * @param array           $entry       What is known of the connection.
	 * @param array           $credentials Settings and secrets.
	 * @return \WP_Error|null The last thing that went wrong.
	 */
	private static function add( $service, $id, $entry, $credentials ) {
		$found = $service->recipients( $credentials );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$lists   = array_column( $found, 'label', 'value' );
		$targets = $service->has_webhook_per_list() ? array_map( 'strval', array_keys( $lists ) ) : array( '' );
		$hooks   = array_intersect_key( $entry['hooks'], array_flip( $targets ) );
		$error   = null;
		self::change( $id, $entry['token'], compact( 'lists', 'hooks' ) );
		foreach ( $targets as $list ) {
			if ( isset( $hooks[ $list ] ) ) {
				continue;
			}
			$hook = $service->add_webhook( $credentials, $list, self::webhook_url( $entry['token'] ) );
			if ( is_wp_error( $hook ) ) {
				$error = $hook;
				continue;
			}
			$hooks[ $list ] = $hook;
			// Saved one by one, so that a job that is cut off adds none twice.
			self::change( $id, $entry['token'], compact( 'hooks' ) );
		}
		return $error;
	}

	/**
	 * Remove every webhook of a connection.
	 *
	 * @param Mailing_Service $service     Service.
	 * @param int             $id          Connection ID.
	 * @param array           $entry       What is known of the connection.
	 * @param array           $credentials Settings and secrets.
	 * @return void
	 */
	private static function remove( $service, $id, $entry, $credentials ) {
		$hooks = $entry['hooks'];
		foreach ( $entry['hooks'] as $list => $hook ) {
			$removed = $service->remove_webhook( $credentials, (string) $list, $hook );
			$status  = is_wp_error( $removed ) ? ( $removed->get_error_data()['remote_status'] ?? 0 ) : 200;
			// Try again later only when the service could not be reached.
			if ( $status && $status < 500 && 429 !== $status ) {
				unset( $hooks[ $list ] );
				self::change( $id, $entry['token'], compact( 'hooks' ) );
			}
		}
	}

	/**
	 * Receive events.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive( $request ) {
		$entry = null;
		foreach ( self::all() as $candidate ) {
			if ( hash_equals( $candidate['token'], (string) $request['token'] ) ) {
				$entry = $candidate;
			}
		}
		$service = $entry ? Integrations::get( $entry['integration'] ) : null;
		if ( ! $service instanceof Mailing_Service ) {
			return new \WP_Error( 'not_found', __( 'Not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
		}
		// Mailchimp checks the address with GET before it accepts it.
		if ( 'POST' === $request->get_method() ) {
			$used = array();
			foreach ( $service->read_events( array_merge( (array) $request->get_body_params(), (array) $request->get_json_params() ) ) as list( $trigger, $values ) ) {
				$used[ $trigger ] ??= (bool) Flow_Store::enabled_for( $trigger );
				if ( $used[ $trigger ] ) {
					Engine::fire( $trigger, array( 'list_name' => $entry['lists'][ $values['list_id'] ] ?? '' ) + $values );
				}
			}
		}
		return rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Address a service sends its events to. The secret in it is what lets a request start flows.
	 *
	 * @param string $token Secret.
	 * @return string
	 */
	public static function webhook_url( $token ) {
		return rest_url( REST_Controller::API_NAMESPACE . '/connections/hook/' . $token );
	}

	/**
	 * What is known of every connection.
	 *
	 * @return array<int,array>
	 */
	private static function all() {
		return array_filter( (array) get_option( self::OPTION, array() ), 'is_array' );
	}

	/**
	 * Change what is known of a connection, unless it was deleted or changed in the meantime.
	 *
	 * @param int    $id      Connection ID.
	 * @param string $token   Its secret when the work began.
	 * @param array  $changes Changes.
	 * @return void
	 */
	private static function change( $id, $token, $changes ) {
		$all = self::all();
		if ( ( $all[ $id ]['token'] ?? '' ) === $token ) {
			$all[ $id ] = array_merge( $all[ $id ], $changes );
			update_option( self::OPTION, $all, true );
		}
	}
}
