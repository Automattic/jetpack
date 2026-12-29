<?php
/**
 * Mesh contacts.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Adds people to Mesh, with notes, groups and reminders to keep in touch. Its API is in beta and sends no events.
 *
 * @link https://api.docs.me.sh/
 */
class Mesh extends Contact_Service {

	const API_URL    = 'https://api.me.sh';
	const SEARCH_URL = 'https://search.me.sh';

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mesh';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Mesh';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'      => 'api_key',
				'label'     => __( 'API key', 'jetpack-flow-pkg' ),
				'help'      => __( 'Create a key in the settings of Mesh. The API is in private beta, so your account may not have it yet.', 'jetpack-flow-pkg' ),
				'help_url'  => 'https://app.me.sh/settings/api-keys',
				'help_link' => __( 'Open API keys in Mesh', 'jetpack-flow-pkg' ),
				'required'  => true,
				'secret'    => true,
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
		$group    = self::list_field( __( 'Group ID', 'jetpack-flow-pkg' ), __( 'Which Mesh group should this use?', 'jetpack-flow-pkg' ) );
		$note     = array( 'type' => 'textarea' ) + self::text_field( 'note', __( 'Note', 'jetpack-flow-pkg' ) );
		$keywords = __( 'personal crm, address book, people, relationship, network', 'jetpack-flow-pkg' );
		return array(
			'mesh_add_contact'  => array(
				'label'       => __( 'Add a Mesh contact', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone to your contacts, and to a group or with a note if you like. Someone who is there already keeps their name.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'lead, customer', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$email,
					self::text_field( 'first_name', __( 'First name', 'jetpack-flow-pkg' ), '{{first_name}}' ),
					self::text_field( 'last_name', __( 'Last name', 'jetpack-flow-pkg' ), '{{last_name}}' ),
					array( 'required' => false ) + $group,
					$note,
				),
			),
			'mesh_add_note'     => array(
				'label'       => __( 'Add a note in Mesh', 'jetpack-flow-pkg' ),
				'description' => __( 'Add a note to someone who is already in your contacts.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'log, remember', 'jetpack-flow-pkg' ),
				'fields'      => array( $email, array( 'required' => true ) + $note ),
			),
			'mesh_update_group' => array(
				'label'       => __( 'Change a group in Mesh', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone who is already in your contacts to a group, or remove them from it.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'list, segment', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$group,
					$email,
					self::choice_field(
						'change',
						__( 'What to do', 'jetpack-flow-pkg' ),
						array(
							'add'    => __( 'Add to the group', 'jetpack-flow-pkg' ),
							'remove' => __( 'Remove from the group', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'mesh_set_reminder' => array(
				'label'       => __( 'Set a reminder in Mesh', 'jetpack-flow-pkg' ),
				'description' => __( 'Have Mesh remind you to keep in touch with someone who is already in your contacts.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'reconnect, keep in touch, follow up', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$email,
					self::choice_field(
						'cadence',
						__( 'How often', 'jetpack-flow-pkg' ),
						array(
							'monthly'   => __( 'Every month', 'jetpack-flow-pkg' ),
							'weekly'    => __( 'Every week', 'jetpack-flow-pkg' ),
							'quarterly' => __( 'Every three months', 'jetpack-flow-pkg' ),
							'yearly'    => __( 'Every year', 'jetpack-flow-pkg' ),
							'never'     => __( 'Never', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
		);
	}

	/**
	 * Check the key. Mesh has nothing that says whose key it is.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$groups = $this->recipients( $credentials );
		return is_wp_error( $groups ) ? $groups : true;
	}

	/**
	 * What to know about using it.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array(
			array(
				'label' => __( 'Group ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type the name of the group in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * Groups.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Not used.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$groups = $this->request( $credentials, 'GET', '/api/v2/groups/' );
		if ( $groups instanceof \WP_Error ) {
			return $groups;
		}
		return array_map(
			static fn( $group ) => array(
				'value' => (string) $group['id'],
				'label' => sanitize_text_field( $group['title'] ),
			),
			array_values( (array) $groups )
		);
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
		$contact = $this->find( $credentials, $config['email'] );
		if ( ! $contact && 'mesh_add_contact' === $action ) {
			$contact = $this->create( $credentials, $config );
		}
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}
		if ( ! $contact ) {
			return $this->not_a_contact();
		}
		$path = "/api/v1/network/contacts/$contact";
		switch ( $action ) {
			case 'mesh_add_contact':
				$grouped = '' === $config['list_id'] ? true : $this->group( $credentials, $config['list_id'], 'add', $contact );
				if ( is_wp_error( $grouped ) || '' === $config['note'] ) {
					return $grouped;
				}
				// Last, as a step that is tried again would add it twice.
				return $this->request( $credentials, 'POST', "$path/notes", array( 'content' => $config['note'] ) );
			case 'mesh_add_note':
				return $this->request( $credentials, 'POST', "$path/notes", array( 'content' => $config['note'] ) );
			case 'mesh_update_group':
				return $this->group( $credentials, $config['list_id'], $config['change'], $contact );
			case 'mesh_set_reminder':
				return 'never' === $config['cadence']
					? $this->request( $credentials, 'DELETE', "$path/reconnect/" )
					: $this->request(
						$credentials,
						'POST',
						"$path/reconnect/",
						array(
							'cadence'      => $config['cadence'],
							'is_automatic' => false,
						)
					);
		}
		return new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * ID of the contact with an email address.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $email       Email address.
	 * @return int|\WP_Error 0 when there is none.
	 */
	private function find( $credentials, $email ) {
		$created = (int) get_transient( self::created_key( $credentials, $email ) );
		if ( $created ) {
			return $created;
		}
		$query = array(
			'term'           => $email,
			'limit'          => 50,
			'include_fields' => 'information,lookup',
		);
		$found = $this->request( $credentials, 'GET', '/search?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ), null, self::SEARCH_URL );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		foreach ( $found['hits']['hits'] ?? array() as $hit ) {
			$person    = (array) ( $hit['_source'] ?? array() );
			$addresses = array_column( (array) ( $person['information'] ?? array() ), 'value' );
			// The search looks at names and notes too, so only an exact address counts.
			if ( in_array( strtolower( $email ), array_map( 'strtolower', array_filter( array_merge( $addresses, array( $person['lookup'] ?? '' ) ), 'is_string' ) ), true ) ) {
				return (int) $hit['_id'];
			}
		}
		return 0;
	}

	/**
	 * Create a contact.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $config      Step config.
	 * @return int|\WP_Error
	 */
	private function create( $credentials, $config ) {
		$names = array_filter(
			array(
				'first_name' => $config['first_name'],
				'last_name'  => $config['last_name'],
			),
			'strlen'
		);
		$saved = $this->request(
			$credentials,
			'POST',
			'/api/v1/network/contacts/',
			array(
				'person_lookup' => $config['email'],
				'lookup_type'   => 'email',
			) + $names
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$id = (int) ( $saved['id'] ?? 0 );
		// The search may not know a new contact right away, and the next step could need it.
		set_transient( self::created_key( $credentials, $config['email'] ), $id, 10 * MINUTE_IN_SECONDS );
		return $id;
	}

	/**
	 * Name of the transient that remembers a new contact.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $email       Email address.
	 * @return string
	 */
	private static function created_key( $credentials, $email ) {
		return 'jetpack_flow_mesh_' . md5( $credentials['api_key'] . '|' . strtolower( $email ) );
	}

	/**
	 * Add a contact to a group, or remove them.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $group       Group ID.
	 * @param string $change      add or remove.
	 * @param int    $contact     Contact ID.
	 * @return mixed|\WP_Error
	 */
	private function group( $credentials, $group, $change, $contact ) {
		return $this->request( $credentials, 'PATCH', '/api/v2/groups/' . rawurlencode( $group ), array( 'remove' === $change ? 'remove_contact_ids' : 'add_contact_ids' => array( $contact ) ) );
	}

	/**
	 * How Mesh explains an error, which its documentation does not say.
	 *
	 * @param array $data Response.
	 * @return string
	 */
	protected function error_text( $data ) {
		$text = $data['detail'] ?? $data['message'] ?? $data['error'] ?? '';
		return is_string( $text ) ? $text : '';
	}

	/**
	 * Call the API.
	 *
	 * @param array      $credentials Settings and secrets.
	 * @param string     $method      HTTP method.
	 * @param string     $path        Path.
	 * @param array|null $body        Data to send.
	 * @param string     $host        Start of the address.
	 * @return mixed|\WP_Error
	 */
	private function request( $credentials, $method, $path, $body = null, $host = self::API_URL ) {
		return $this->call( $method, $host . $path, array( 'Authorization' => 'ApiKey ' . $credentials['api_key'] ), $body );
	}
}
