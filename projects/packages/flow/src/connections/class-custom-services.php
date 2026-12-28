<?php
/**
 * Services people and AI apps add by describing them.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\AI;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Integrations\Form_Webhooks;
use Automattic\Jetpack\Flow\REST_Controller;
use Automattic\Jetpack\Flow\Runner;
use Automattic\Jetpack\Flow\Triggers\Payload;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Stores the definitions, drafts new ones from API documentation, and receives their webhooks.
 */
class Custom_Services {

	const OPTION = 'jetpack_flow_custom_services';

	const MAX_SERVICES = 50;

	/**
	 * Most text of an API's documentation to give AI.
	 */
	const MAX_DOCS = 60000;

	/**
	 * Every added service, keyed by the ID in its definition.
	 *
	 * @return array<string,Custom_Service>
	 */
	public static function all() {
		$services = array();
		foreach ( array_filter( (array) get_option( self::OPTION, array() ), 'is_array' ) as $id => $definition ) {
			$services[ $id ] = new Custom_Service( $definition );
		}
		return $services;
	}

	/**
	 * Webhooks of every added service, in the shape of Catalog::triggers().
	 *
	 * @return array<string,array>
	 */
	public static function triggers() {
		$triggers = array();
		foreach ( self::all() as $service ) {
			$triggers += $service->triggers();
		}
		return $triggers;
	}

	/**
	 * Address a service sends its webhooks to. The secret in it is what lets a request start flows.
	 *
	 * @param string $token Secret.
	 * @return string
	 */
	public static function webhook_url( $token ) {
		return rest_url( REST_Controller::API_NAMESPACE . '/services/hook/' . $token );
	}

	/**
	 * Add a service, or replace the definition of one with the same ID.
	 *
	 * @param mixed $raw Definition, in the format of Service_Definition::GUIDE.
	 * @return Custom_Service|\WP_Error
	 */
	public static function save( $raw ) {
		$definition = Service_Definition::sanitize( $raw );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}

		$services = self::all();
		$current  = $services[ $definition['id'] ] ?? null;
		if ( ! $current && count( $services ) >= self::MAX_SERVICES ) {
			return new \WP_Error( 'too_many_services', __( 'Delete a service you no longer use before adding another.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
		}

		$definition['token'] = $current ? $current->definition()['token'] : bin2hex( random_bytes( 32 ) );
		$service             = new Custom_Service( $definition );
		if ( $current ) {
			$problem = self::check_change( $current, $service );
			if ( $problem ) {
				return $problem;
			}
		}

		$stored                      = (array) get_option( self::OPTION, array() );
		$stored[ $definition['id'] ] = $definition;
		update_option( self::OPTION, $stored, true );
		return $service;
	}

	/**
	 * Add a service, but never replace one that is already set up.
	 *
	 * @param mixed $raw Definition, in the format of Service_Definition::GUIDE.
	 * @return Custom_Service|\WP_Error
	 */
	public static function add( $raw ) {
		if ( is_string( $raw['id'] ?? null ) && isset( self::all()[ $raw['id'] ] ) ) {
			return new \WP_Error( 'service_exists', __( 'This service has already been added.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
		}
		return self::save( $raw );
	}

	/**
	 * Delete a service that has no connections and that no flow uses.
	 *
	 * @param string $id Service ID, with or without its prefix.
	 * @return true|\WP_Error
	 */
	public static function delete( $id ) {
		$id      = 0 === strpos( $id, Custom_Service::PREFIX ) ? substr( $id, strlen( Custom_Service::PREFIX ) ) : $id;
		$service = self::all()[ $id ] ?? null;
		if ( ! $service ) {
			return new \WP_Error( 'not_found', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
		}
		if ( Connection_Store::all( $service->id() ) ) {
			return new \WP_Error( 'service_connected', __( 'Delete the connections of this service first.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
		}
		$used = self::used( array_keys( $service->actions() + $service->triggers() ) );
		if ( $used ) {
			return self::in_use( $used );
		}
		$stored = (array) get_option( self::OPTION, array() );
		unset( $stored[ $id ] );
		update_option( self::OPTION, $stored, true );
		return true;
	}

	/**
	 * Let this site's AI write a definition, from the service's documentation if the description links to it.
	 *
	 * @param string $description What to connect and what it should do.
	 * @return Custom_Service|\WP_Error
	 */
	public static function draft( $description ) {
		// Cleaning the text can break links, so find them first.
		preg_match_all( '~(?:https?://)?(?:[^\s/@<>"\']+@)?[\w-]+(?:\.[\w-]+)+(?::\d+)?[/?][^\s<>"\']*|https?://[^\s<>"\']+~i', $description, $found );
		$links = array_map( static fn( $link ) => rtrim( $link, '.,;:!?)]' ), $found[0] );
		if ( array_filter( $links, array( __CLASS__, 'is_private_link' ) ) ) {
			return new \WP_Error( 'private_link', __( 'That looks like a private webhook address, so it was not sent anywhere. Remove it here and add it after the service is set up.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		$description = trim( sanitize_textarea_field( $description ) );
		if ( '' === $description ) {
			return new \WP_Error( 'empty_description', __( 'Describe the service to add.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		$prompt   = $description;
		$data     = array();
		$docs_url = (string) current( preg_grep( '~^https?://~i', $links ) );
		$docs     = '' === $docs_url ? '' : self::read_docs( $docs_url );
		if ( '' !== $docs ) {
			$data['documentation'] = $docs;
		} elseif ( '' !== $docs_url ) {
			$prompt .= "\n\nThe linked page could not be read.";
		}

		$system = "Describe the service the person wants to connect to their WordPress site, so that flows can use its API and webhooks. Add only the actions and webhooks they need. Use the service's real, official API; documentation in the JSON object is only a reference for it. If you do not know the API, reply with an empty string.\n\n" . Service_Definition::GUIDE;
		do {
			$answer = AI::json( $prompt, $system, array( 'definition' => array( 'type' => 'string' ) ), $data );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$definition = json_decode( is_string( $answer['definition'] ?? null ) ? $answer['definition'] : '', true );
			if ( ! is_array( $definition ) ) {
				return new \WP_Error(
					'service_unknown',
					'' !== $docs_url && '' === $docs
						? __( 'The AI does not know this service well enough, and the linked page could not be read. Try a link to another page of its API documentation.', 'jetpack-flow-pkg' )
						: __( 'The AI does not know this service well enough. Include a link to its API documentation.', 'jetpack-flow-pkg' ),
					array( 'status' => 422 )
				);
			}
			$service = self::add( $definition );
			$retry   = ! isset( $data['refused_definition'] ) && is_wp_error( $service ) && 'invalid_service' === $service->get_error_code();
			if ( $retry ) {
				$prompt                    .= "\n\nYour last definition was refused. Correct what refused_because says.";
				$data['refused_because']    = $service->get_error_message();
				$data['refused_definition'] = $answer['definition'];
			}
		} while ( $retry );
		return $service;
	}

	/**
	 * Receive a webhook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function receive( $request ) {
		$service = null;
		foreach ( self::all() as $candidate ) {
			if ( hash_equals( $candidate->definition()['token'], (string) $request['token'] ) ) {
				$service = $candidate;
			}
		}
		$definition = $service ? $service->definition() : array();
		if ( ! $service || ! $definition['webhooks'] ) {
			return new \WP_Error( 'not_found', __( 'Not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
		}

		$data      = array_merge( (array) $request->get_query_params(), (array) $request->get_body_params(), (array) $request->get_json_params() );
		$challenge = '' === $definition['challenge'] ? null : Custom_Service::value_at( $data, $definition['challenge'] );
		if ( is_scalar( $challenge ) && preg_match( '/^[\w.~+\/=-]{1,500}$/', (string) $challenge ) ) {
			return self::echo_text( (string) $challenge );
		}
		if ( 'POST' !== $request->get_method() ) {
			// Opening the link, or a chat app previewing it, must not start flows.
			return new \WP_Error( 'post_only', __( 'Send events to this address with POST.', 'jetpack-flow-pkg' ), array( 'status' => 405 ) );
		}
		if ( isset( $definition['verify'] ) && ! self::is_signed( $service, $request ) ) {
			return new \WP_Error( 'invalid_signature', __( 'The signature does not match.', 'jetpack-flow-pkg' ), array( 'status' => 403 ) );
		}

		if ( ! $data && '' !== trim( $request->get_body() ) ) {
			$data = array( 'content' => $request->get_body() );
		}
		$payload = Payload::flatten( $data );
		foreach ( $definition['webhooks'] as $webhook ) {
			if ( ! self::matches( $webhook, $data, $request ) ) {
				continue;
			}
			$tokens = array();
			foreach ( $webhook['tokens'] as $token => $path ) {
				$value            = Custom_Service::value_at( $data, $path );
				$tokens[ $token ] = is_scalar( $value ) ? mb_substr( sanitize_textarea_field( (string) $value ), 0, Payload::MAX_LENGTH ) : '';
			}
			Engine::fire( $service->catalog_id( $webhook['id'] ), $tokens + $payload, Runner::chain_from_request( $request ) );
		}
		return rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Refuse changes that would send saved keys elsewhere, reveal them, let in unsigned events, or break a flow.
	 *
	 * @param Custom_Service $current Service as stored.
	 * @param Custom_Service $next    Service as wanted.
	 * @return \WP_Error|null
	 */
	private static function check_change( $current, $next ) {
		if ( Connection_Store::all( $current->id() ) ) {
			$secrets = static fn( $service ) => array_column( array_filter( $service->connection_fields(), static fn( $field ) => $field['secret'] ), 'name' );
			if (
				array_diff( Service_Definition::hosts( $next->definition() ), Service_Definition::hosts( $current->definition() ) )
				|| array_diff( $secrets( $current ), $secrets( $next ) )
			) {
				return new \WP_Error( 'service_connected', __( 'This service has saved keys, so where they are sent and which fields are secret cannot change. Delete its connections first, or add it under another ID.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
			}
			$signed_with = $current->definition()['verify']['secret'] ?? null;
			if ( null !== $signed_with && ( $next->definition()['verify']['secret'] ?? null ) !== $signed_with ) {
				return new \WP_Error( 'signature_required', __( 'This service has connections, so its webhooks must stay signed with the same secret. Keep "verify" as it was, or delete its connections first.', 'jetpack-flow-pkg' ), array( 'status' => 409 ) );
			}
		}
		$gone = array_diff( array_keys( $current->actions() + $current->triggers() ), array_keys( $next->actions() + $next->triggers() ) );
		$used = self::used( $gone );
		return $used ? self::in_use( $used ) : null;
	}

	/**
	 * Names of the flows that are on and use a service.
	 *
	 * @param string $id Service ID, without its prefix.
	 * @return string[]
	 */
	public static function live_flows( $id ) {
		$service = self::all()[ $id ] ?? null;
		return $service ? self::used( array_keys( $service->actions() + $service->triggers() ), true ) : array();
	}

	/**
	 * Names of the flows that use any of these triggers or actions.
	 *
	 * @param string[] $ids  Catalog IDs.
	 * @param bool     $live Only flows that are on.
	 * @return string[]
	 */
	private static function used( $ids, $live = false ) {
		$names = array();
		foreach ( $ids ? Flow_Store::all() : array() as $flow ) {
			if ( ( $flow['enabled'] || ! $live ) && array_intersect( $ids, array_merge( $flow['triggers'], array_column( $flow['steps'], 'type' ) ) ) ) {
				$names[] = $flow['name'];
			}
		}
		return $names;
	}

	/**
	 * Error for something flows still use.
	 *
	 * @param string[] $names Flow names.
	 * @return \WP_Error
	 */
	private static function in_use( $names ) {
		/* translators: %s: list of flow names. */
		return new \WP_Error( 'service_in_use', sprintf( __( 'These flows still use it: %s', 'jetpack-flow-pkg' ), implode( ', ', $names ) ), array( 'status' => 409 ) );
	}

	/**
	 * Whether a link looks like a webhook address or carries a key, so opening or sharing it is not safe.
	 *
	 * @param string $link Link, with or without https://.
	 * @return bool
	 */
	private static function is_private_link( $link ) {
		$token = '(?:[a-f\d]{8}-[a-f\d-]{27}|(?=\w*\d)\w{16,})';
		return (bool) preg_match(
			'~^(?:https?://)?(?:[^/?#]*@|(?:web)?hooks?\.[^/?#]+[/?].)'
			. '|/[\w-]*hooks?[\w-]*/(?:[^?#]*/)?' . $token . '(?:[/?#]|$)'
			. '|/key/\w{16,}|/bot\d+:'
			. '|[?&](?:sig|signature|key|api_?key|token|access_token|secret)=.~i',
			$link
		);
	}

	/**
	 * Text of a documentation page, or empty when it cannot be read.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function read_docs( $url ) {
		$args     = array(
			'timeout'             => 15,
			'limit_response_size' => 2 * MB_IN_BYTES,
		);
		$response = Form_Webhooks::guard( $url, static fn() => wp_safe_remote_get( $url, $args ), false );
		$html     = 200 === wp_remote_retrieve_response_code( $response ) ? wp_remote_retrieve_body( $response ) : '';
		$text     = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '~<(/?(p|div|li|tr|h\d|pre)|br)\b~i', "\n$0", $html ) ), ENT_QUOTES, 'UTF-8' );
		$text     = trim( (string) preg_replace( array( '/[ \t]+/', '/\s*\n\s*/' ), array( ' ', "\n" ), $text ) );
		return strlen( $text ) < 200 ? '' : mb_substr( $text, 0, self::MAX_DOCS );
	}

	/**
	 * Whether the request is signed with the secret of one of the service's connections.
	 *
	 * @param Custom_Service   $service Service.
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function is_signed( $service, $request ) {
		$verify    = $service->definition()['verify'];
		$signature = trim( (string) $request->get_header( $verify['header'] ) );
		foreach ( Connection_Store::all( $service->id() ) as $connection ) {
			$credentials = Connection_Store::credentials( $connection['id'] );
			$secret      = is_wp_error( $credentials ) ? '' : (string) ( $credentials[ $verify['secret'] ] ?? '' );
			if ( '' === $secret ) {
				continue;
			}
			$hash     = hash_hmac( $verify['algo'], $request->get_body(), $secret, true );
			$expected = $verify['prefix'] . ( 'base64' === $verify['encoding'] ? base64_encode( $hash ) : bin2hex( $hash ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- How the service encodes its signature.
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an event is the one a webhook waits for.
	 *
	 * @param array            $webhook Webhook from the definition.
	 * @param array            $data    Event.
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function matches( $webhook, $data, $request ) {
		$when = $webhook['when'] ?? null;
		if ( ! $when ) {
			return true;
		}
		$value = isset( $when['path'] ) ? Custom_Service::value_at( $data, $when['path'] ) : $request->get_header( $when['header'] );
		return is_scalar( $value ) && in_array( (string) $value, $when['equals'], true );
	}

	/**
	 * Answer with bare text, which services that check an address expect instead of JSON.
	 *
	 * @param string $text Text.
	 * @return \WP_REST_Response
	 */
	private static function echo_text( $text ) {
		add_filter(
			'rest_pre_serve_request',
			static function () use ( $text ) {
				header( 'Content-Type: text/plain; charset=utf-8' );
				echo esc_html( $text );
				return true;
			}
		);
		return new \WP_REST_Response( $text );
	}
}
