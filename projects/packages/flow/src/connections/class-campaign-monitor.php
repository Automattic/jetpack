<?php
/**
 * Campaign Monitor lists.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Adds and changes subscribers of Campaign Monitor lists, and starts flows when people join or leave them.
 *
 * @link https://www.campaignmonitor.com/api/
 */
class Campaign_Monitor extends Mailing_Service {

	const API_URL = 'https://api.createsend.com/api/v3.3';

	/**
	 * Code of the error for an address that is not on the list.
	 */
	const NOT_ON_LIST = 203;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'campaign_monitor';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Campaign Monitor';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'client_id',
				'label'    => __( 'Client ID', 'jetpack-flow-pkg' ),
				'help'     => __( 'In Campaign Monitor, open Account settings › API keys.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://www.campaignmonitor.com/api/getting-started/',
				'required' => true,
			),
			array(
				'name'     => 'api_key',
				'label'    => __( 'API key', 'jetpack-flow-pkg' ),
				'help'     => __( 'In the same place.', 'jetpack-flow-pkg' ),
				'required' => true,
				'secret'   => true,
			),
		);
	}

	/**
	 * Actions this service adds.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		$email    = self::email_field();
		$list     = self::list_field( __( 'List ID', 'jetpack-flow-pkg' ), __( 'Which Campaign Monitor list should this use?', 'jetpack-flow-pkg' ) );
		$keywords = __( 'newsletter, mailing list, subscriber, email marketing', 'jetpack-flow-pkg' );
		return array(
			'campaign_monitor_subscribe'    => array(
				'label'       => __( 'Add to a Campaign Monitor list', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone to a list, or update them. Only add people who agreed to get your emails.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'subscribe, sign up', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$list,
					$email,
					self::text_field( 'name', __( 'Name', 'jetpack-flow-pkg' ), '{{name}}' ),
					self::choice_field(
						'resubscribe',
						__( 'If they unsubscribed before', 'jetpack-flow-pkg' ),
						array(
							'no'  => __( 'Leave them unsubscribed', 'jetpack-flow-pkg' ),
							'yes' => __( 'Subscribe them again, as they asked for it', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'campaign_monitor_unsubscribe'  => array(
				'label'       => __( 'Unsubscribe from a Campaign Monitor list', 'jetpack-flow-pkg' ),
				'description' => __( 'Stop emails to someone from a list.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'remove, opt out', 'jetpack-flow-pkg' ),
				'fields'      => array( $list, $email ),
			),
			'campaign_monitor_update_field' => array(
				'label'       => __( 'Update a field in Campaign Monitor', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a value to a custom field of someone who is already on the list.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'custom field', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$list,
					$email,
					self::text_field( 'field', __( 'Name of the custom field', 'jetpack-flow-pkg' ), '', true ),
					self::text_field( 'value', __( 'Value', 'jetpack-flow-pkg' ) ),
				),
			),
		);
	}

	/**
	 * Events that start flows.
	 *
	 * @return array<string,array>
	 */
	public function triggers() {
		return array(
			'campaign_monitor_subscribed'   => $this->trigger(
				__( 'New Campaign Monitor subscriber', 'jetpack-flow-pkg' ),
				__( 'Someone subscribes to one of your Campaign Monitor lists. People added by a flow do not start it.', 'jetpack-flow-pkg' ),
				__( 'newsletter, mailing list, signup', 'jetpack-flow-pkg' )
			),
			'campaign_monitor_unsubscribed' => $this->trigger(
				__( 'Campaign Monitor unsubscribe', 'jetpack-flow-pkg' ),
				__( 'Someone unsubscribes from one of your Campaign Monitor lists. People removed by a flow do not start it.', 'jetpack-flow-pkg' ),
				__( 'newsletter, mailing list, opt out, leave', 'jetpack-flow-pkg' )
			),
		);
	}

	/**
	 * Check the key and the client.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$lists = $this->recipients( $credentials );
		return is_wp_error( $lists ) ? $lists : true;
	}

	/**
	 * The client's name.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$client = $this->request( $credentials, 'GET', '/clients/' . rawurlencode( $credentials['client_id'] ) . '.json' );
		return is_wp_error( $client ) ? '' : (string) ( $client['BasicDetails']['CompanyName'] ?? '' );
	}

	/**
	 * What to know about using it.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array(
			array(
				'label' => __( 'List ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type the name of the list in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
			array(
				'label' => __( 'Starting flows', 'jetpack-flow-pkg' ),
				'text'  => __( 'While a flow starts with a Campaign Monitor event, Flow keeps a webhook in each of your lists. Your site must be public for that.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * Lists.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Not used.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$lists = $this->request( $credentials, 'GET', '/clients/' . rawurlencode( $credentials['client_id'] ) . '/lists.json' );
		if ( $lists instanceof \WP_Error ) {
			return $lists;
		}
		return array_map(
			static fn( $item ) => array(
				'value' => (string) $item['ListID'],
				'label' => sanitize_text_field( $item['Name'] ),
			),
			array_values( (array) $lists )
		);
	}

	/**
	 * Add a webhook to a list.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        List ID.
	 * @param string $url         Address for the events.
	 * @return string|\WP_Error
	 */
	public function add_webhook( $credentials, $list, $url ) {
		$added = $this->request(
			$credentials,
			'POST',
			'/lists/' . rawurlencode( $list ) . '/webhooks.json',
			array(
				'Events'        => array( 'Subscribe', 'Deactivate' ),
				'Url'           => $url,
				'PayloadFormat' => 'json',
			)
		);
		return is_wp_error( $added ) ? $added : ( is_string( $added ) ? $added : '' );
	}

	/**
	 * Remove a webhook from a list.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        List ID.
	 * @param string $id          ID of the webhook.
	 * @return true|\WP_Error
	 */
	public function remove_webhook( $credentials, $list, $id ) {
		$removed = $this->request( $credentials, 'DELETE', '/lists/' . rawurlencode( $list ) . '/webhooks/' . rawurlencode( $id ) . '.json' );
		return is_wp_error( $removed ) ? $removed : true;
	}

	/**
	 * What a webhook request tells. One can hold many events.
	 *
	 * @param array $data Request data.
	 * @return array<int,array{0:string,1:array}>
	 */
	public function read_events( $data ) {
		$list   = is_scalar( $data['ListID'] ?? null ) ? (string) $data['ListID'] : '';
		$events = array();
		foreach ( is_array( $data['Events'] ?? null ) ? $data['Events'] : array() as $event ) {
			$type  = is_array( $event ) ? ( $event['Type'] ?? '' ) : '';
			$email = is_scalar( $event['EmailAddress'] ?? null ) ? (string) $event['EmailAddress'] : '';
			// Bounced and deleted addresses are deactivated too, but nobody chose to leave.
			$left = 'Deactivate' === $type && 'Unsubscribed' === ( $event['State'] ?? '' );
			if ( ( 'Subscribe' !== $type && ! $left ) || self::is_own( $type, $list, $email ) ) {
				continue;
			}
			$fields   = is_array( $event['CustomFields'] ?? null ) ? array_column( $event['CustomFields'], 'Value', 'Key' ) : array();
			$events[] = array(
				$left ? 'campaign_monitor_unsubscribed' : 'campaign_monitor_subscribed',
				self::event(
					array(
						'email'   => $email,
						'name'    => $event['Name'] ?? '',
						'list_id' => $list,
					),
					$fields
				),
			);
		}
		return $events;
	}

	/**
	 * Do what an action says.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config.
	 * @param array  $credentials Settings and secrets.
	 * @return mixed|\WP_Error
	 */
	protected function act( $action, $config, $credentials ) {
		$email = $config['email'];
		$path  = '/subscribers/' . rawurlencode( $config['list_id'] );
		$query = '.json?email=' . rawurlencode( $email );
		switch ( $action ) {
			case 'campaign_monitor_subscribe':
				self::mark_own( 'Subscribe', $config['list_id'], $email );
				return $this->request(
					$credentials,
					'POST',
					$path . '.json',
					array(
						'EmailAddress'   => $email,
						'Resubscribe'    => 'yes' === $config['resubscribe'],
						'ConsentToTrack' => 'Unchanged',
					) + ( '' === $config['name'] ? array() : array( 'Name' => $config['name'] ) )
				);

			case 'campaign_monitor_unsubscribe':
				self::mark_own( 'Deactivate', $config['list_id'], $email );
				$saved = $this->request( $credentials, 'POST', $path . '/unsubscribe.json', array( 'EmailAddress' => $email ) );
				// Someone who was never there gets no emails either.
				return self::is_not_on_list( $saved ) ? true : $saved;

			case 'campaign_monitor_update_field':
				$found = $this->request( $credentials, 'GET', $path . $query );
				if ( is_wp_error( $found ) ) {
					return self::is_not_on_list( $found ) ? $this->not_a_contact() : $found;
				}
				return $this->request(
					$credentials,
					'PUT',
					$path . $query,
					array(
						'EmailAddress'   => $email,
						// The API does not say that a name left out is kept.
						'Name'           => (string) ( $found['Name'] ?? '' ),
						'CustomFields'   => array(
							array(
								'Key'   => trim( $config['field'], '[] ' ),
								'Value' => $config['value'],
							),
						),
						'ConsentToTrack' => 'Unchanged',
					)
				);
		}
		return new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Whether an error says that an address is not on the list.
	 *
	 * @param mixed $result Result of a request.
	 * @return bool
	 */
	private static function is_not_on_list( $result ) {
		return is_wp_error( $result ) && self::NOT_ON_LIST === ( $result->get_error_data()['remote_code'] ?? 0 );
	}

	/**
	 * Remember a change made here. Campaign Monitor reports those too, and they could start flows again without end.
	 *
	 * @param string $type  Type of the event to expect.
	 * @param string $list  List ID.
	 * @param string $email Email address.
	 * @return void
	 */
	private static function mark_own( $type, $list, $email ) {
		set_transient( self::own_key( $type, $list, $email ), 1, HOUR_IN_SECONDS );
	}

	/**
	 * Whether an event is about a change made here.
	 *
	 * @param string $type  Type of the event.
	 * @param string $list  List ID.
	 * @param string $email Email address.
	 * @return bool
	 */
	private static function is_own( $type, $list, $email ) {
		return (bool) get_transient( self::own_key( $type, $list, $email ) );
	}

	/**
	 * Name of the transient that remembers a change.
	 *
	 * @param string $type  Type of the event.
	 * @param string $list  List ID.
	 * @param string $email Email address.
	 * @return string
	 */
	private static function own_key( $type, $list, $email ) {
		return 'jetpack_flow_own_' . md5( strtolower( "$type|$list|$email" ) );
	}

	/**
	 * How Campaign Monitor explains an error.
	 *
	 * @param array $data Response.
	 * @return string
	 */
	protected function error_text( $data ) {
		return (string) ( $data['Message'] ?? '' );
	}

	/**
	 * Call the API.
	 *
	 * @param array      $credentials Settings and secrets.
	 * @param string     $method      HTTP method.
	 * @param string     $path        Path.
	 * @param array|null $body        Data to send.
	 * @return mixed|\WP_Error
	 */
	private function request( $credentials, $method, $path, $body = null ) {
		return $this->call(
			$method,
			self::API_URL . $path,
			array( 'Authorization' => 'Basic ' . base64_encode( $credentials['api_key'] . ':x' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP basic authentication.
			$body
		);
	}
}
