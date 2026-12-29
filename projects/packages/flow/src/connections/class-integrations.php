<?php
/**
 * Registry of the services Flow can connect to.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Looks up integrations and connects their actions to the catalog and the engine.
 */
class Integrations {

	/**
	 * Every integration, keyed by ID.
	 *
	 * @return array<string,Integration>
	 */
	public static function all() {
		/**
		 * Filters the services Flow can connect to.
		 *
		 * @since $$next-version$$
		 *
		 * @param Integration[] $integrations Integration objects.
		 */
		$integrations = apply_filters( 'jetpack_flow_integrations', array( new WhatsApp(), new Telegram(), new Messenger(), new Instagram(), new Slack(), new Twilio(), new Mailchimp(), new ActiveCampaign(), new Campaign_Monitor(), new Mesh(), new Social(), new Google_Drive() ) );

		$keyed        = array();
		$integrations = array_merge( array_values( (array) $integrations ), array_values( Custom_Services::all() ) );
		foreach ( $integrations as $integration ) {
			if ( $integration instanceof Integration ) {
				$keyed[ $integration->id() ] = $integration;
			}
		}
		return $keyed;
	}

	/**
	 * One integration by ID.
	 *
	 * @param string $id Integration ID.
	 * @return Integration|null
	 */
	public static function get( $id ) {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Triggers from every mailing service, for the catalog.
	 *
	 * @return array<string,array>
	 */
	public static function triggers() {
		$triggers = array();
		foreach ( self::all() as $integration ) {
			$triggers += $integration instanceof Mailing_Service ? $integration->triggers() : array();
		}
		return $triggers;
	}

	/**
	 * Actions from every integration, for the catalog.
	 *
	 * @return array<string,array>
	 */
	public static function actions() {
		$actions = array();
		foreach ( self::all() as $integration ) {
			$own = $integration->actions();
			if ( ! $own ) {
				continue;
			}

			$local    = Integration::STORAGE_SITE === $integration->storage();
			$accounts = $integration->accounts();
			$field    = array(
				'name'     => 'connection_id',
				'label'    => $local ? __( 'Connection', 'jetpack-flow-pkg' ) : __( 'Account', 'jetpack-flow-pkg' ),
				'type'     => 'select',
				'required' => $local,
				'default'  => $local ? ( $accounts[0]['value'] ?? '' ) : '',
				'options'  => $local ? $accounts : array_merge(
					array(
						array(
							'value' => '',
							'label' => __( 'All accounts', 'jetpack-flow-pkg' ),
						),
					),
					$accounts
				),
			);

			foreach ( $own as $id => $action ) {
				$action += array(
					'fields'    => array(),
					'product'   => $integration->id(),
					'service'   => $integration->id(),
					'available' => (bool) $accounts,
				);
				if ( $local || $accounts ) {
					array_unshift( $action['fields'], $field );
				}
				$action['plan_required'] = ! Plan::has( $integration->plan_feature( $id ) );
				if ( $action['available'] && $action['plan_required'] ) {
					// The plugin is there, so the editor must not offer to install it.
					$action['available'] = false;
					$action['requires']  = '';
				}
				$actions[ $id ] = $action;
			}
		}
		return $actions;
	}

	/**
	 * Run an action that belongs to an integration.
	 *
	 * @param string $type    Action ID.
	 * @param array  $config  Step config, tokens not yet replaced.
	 * @param array  $payload Token values.
	 * @return true|\WP_Error|null Null when no integration owns the action.
	 */
	public static function run_action( $type, $config, $payload ) {
		foreach ( self::all() as $integration ) {
			$action = $integration->actions()[ $type ] ?? null;
			if ( ! $action ) {
				continue;
			}

			if ( ! Plan::has_now( $integration->plan_feature( $type ) ) ) {
				/* translators: %s: action name, such as Create a Google Sheet. */
				return new \WP_Error( 'plan_required', sprintf( __( '"%s" needs a paid Jetpack Social plan.', 'jetpack-flow-pkg' ), $action['label'] ) );
			}

			$refused = Engine::check_tokens( $config, $action['fields'] ?? array() );
			if ( $refused ) {
				return $refused;
			}

			$credentials = array();
			if ( Integration::STORAGE_SITE === $integration->storage() ) {
				$connection = Connection_Store::get( (int) ( $config['connection_id'] ?? 0 ) );
				if ( ! $connection || $connection['integration'] !== $integration->id() ) {
					/* translators: %s: service name, such as WhatsApp. */
					return new \WP_Error( 'connection_missing', sprintf( __( 'Choose a %s connection for this step.', 'jetpack-flow-pkg' ), $integration->label() ) );
				}
				$credentials = Connection_Store::credentials( $connection['id'] );
				if ( is_wp_error( $credentials ) ) {
					return $credentials;
				}
			}

			$rendered = self::render( $config, $action['fields'] ?? array(), $payload );
			// Tokens are not replaced here, so a visitor's text can never choose the account.
			$rendered['connection_id'] = (string) ( $config['connection_id'] ?? '' );

			return $integration->run( $type, $rendered, $credentials, $payload );
		}
		return null;
	}

	/**
	 * Replace tokens in a step's config.
	 *
	 * @param array $config  Step config.
	 * @param array $fields  Field definitions.
	 * @param array $payload Token values.
	 * @return array
	 */
	private static function render( $config, $fields, $payload ) {
		$rendered = array();
		foreach ( $fields as $field ) {
			$value = (string) ( $config[ $field['name'] ] ?? '' );
			if ( empty( $field['list'] ) ) {
				$rendered[ $field['name'] ] = Engine::render( $value, $payload );
				continue;
			}
			// Split before rendering, or a line break inside a token's value would add list items.
			$rendered[ $field['name'] ] = array();
			foreach ( '' === trim( $value ) ? array() : explode( "\n", trim( $value ) ) as $line ) {
				$rendered[ $field['name'] ][] = Engine::render( trim( $line ), $payload );
			}
		}
		return $rendered;
	}
}
