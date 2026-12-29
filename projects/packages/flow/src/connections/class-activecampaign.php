<?php
/**
 * ActiveCampaign contacts.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Adds and changes ActiveCampaign contacts, and starts flows when they join a list, leave one or get a tag.
 *
 * @link https://developers.activecampaign.com/reference/overview
 */
class ActiveCampaign extends Mailing_Service {

	const PAGE = 100;

	/**
	 * Statuses of a contact on a list.
	 */
	const SUBSCRIBED   = 1;
	const UNSUBSCRIBED = 2;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'activecampaign';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'ActiveCampaign';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'api_url',
				'label'    => __( 'API URL', 'jetpack-flow-pkg' ),
				'help'     => __( 'In ActiveCampaign, open Settings › Developer. It looks like https://youraccount.api-us1.com.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://help.activecampaign.com/hc/en-us/articles/207317590-Getting-started-with-the-API',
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
	 * Fields that decide where requests go.
	 *
	 * @return string[]
	 */
	public function destination_fields() {
		return array( 'api_url' );
	}

	/**
	 * Actions this service adds.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		$email    = self::email_field();
		$keywords = __( 'newsletter, crm, email marketing, automation', 'jetpack-flow-pkg' );
		return array(
			'activecampaign_add_contact'  => array(
				'label'       => __( 'Add an ActiveCampaign contact', 'jetpack-flow-pkg' ),
				'description' => __( 'Create or update a contact, and add them to a list if you choose one. People who unsubscribed from the list stay unsubscribed. Only add people who agreed to get your emails.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'subscribe, mailing list, lead, customer', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$email,
					self::text_field( 'first_name', __( 'First name', 'jetpack-flow-pkg' ), '{{first_name}}' ),
					self::text_field( 'last_name', __( 'Last name', 'jetpack-flow-pkg' ), '{{last_name}}' ),
					self::text_field( 'phone', __( 'Phone', 'jetpack-flow-pkg' ) ),
					self::list_field( __( 'List ID', 'jetpack-flow-pkg' ), __( 'Which ActiveCampaign list should they be added to?', 'jetpack-flow-pkg' ), false ),
					self::text_field( 'tags', __( 'Tags, separated by commas', 'jetpack-flow-pkg' ) ),
				),
			),
			'activecampaign_unsubscribe'  => array(
				'label'       => __( 'Unsubscribe from an ActiveCampaign list', 'jetpack-flow-pkg' ),
				'description' => __( 'Stop emails to someone from one list. They stay a contact.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'remove, opt out', 'jetpack-flow-pkg' ),
				'fields'      => array(
					self::list_field( __( 'List ID', 'jetpack-flow-pkg' ), __( 'Which ActiveCampaign list should they be unsubscribed from?', 'jetpack-flow-pkg' ) ),
					$email,
				),
			),
			'activecampaign_update_tags'  => array(
				'label'       => __( 'Change tags in ActiveCampaign', 'jetpack-flow-pkg' ),
				'description' => __( 'Add or remove tags of a contact, for example to start an automation there.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'segment, label', 'jetpack-flow-pkg' ),
				'fields'      => array( $email, ...self::tag_fields() ),
			),
			'activecampaign_update_field' => array(
				'label'       => __( 'Update a field in ActiveCampaign', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a value to a custom field of a contact.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'custom field', 'jetpack-flow-pkg' ),
				'fields'      => array(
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
		$note = __( 'What an app or another flow changes does not start it.', 'jetpack-flow-pkg' );
		return array(
			'activecampaign_subscribed'   => $this->trigger(
				__( 'New ActiveCampaign subscriber', 'jetpack-flow-pkg' ),
				__( 'A contact subscribes to one of your ActiveCampaign lists.', 'jetpack-flow-pkg' ) . ' ' . $note,
				__( 'newsletter, mailing list, signup', 'jetpack-flow-pkg' ),
				array( 'phone' )
			),
			'activecampaign_unsubscribed' => $this->trigger(
				__( 'ActiveCampaign unsubscribe', 'jetpack-flow-pkg' ),
				__( 'A contact unsubscribes from one of your ActiveCampaign lists.', 'jetpack-flow-pkg' ) . ' ' . $note,
				__( 'newsletter, mailing list, opt out, leave', 'jetpack-flow-pkg' ),
				array( 'phone' )
			),
			'activecampaign_tag_added'    => $this->trigger(
				__( 'Tag added in ActiveCampaign', 'jetpack-flow-pkg' ),
				__( 'A contact gets a tag, for example from an automation there. {{tag}} is its name.', 'jetpack-flow-pkg' ) . ' ' . $note,
				__( 'segment, label, automation, contact', 'jetpack-flow-pkg' ),
				array( 'phone', 'tag' )
			),
		);
	}

	/**
	 * Check the address and the key.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$user = $this->request( $credentials, 'GET', 'users/me' );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		return isset( $user['user'] ) ? true : new \WP_Error( 'invalid_url', __( 'There is no ActiveCampaign account at that address.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
	}

	/**
	 * The account's name, which starts its address.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$host = self::host( $credentials );
		return '' === $host ? '' : 'ActiveCampaign (' . strtok( $host, '.' ) . ')';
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
				'text'  => __( 'While a flow starts with an ActiveCampaign event, Flow keeps a webhook in your account. Your site must be public for that.', 'jetpack-flow-pkg' ),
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
		$lists = $this->pages( $credentials, 'lists' );
		if ( $lists instanceof \WP_Error ) {
			return $lists;
		}
		return array_map(
			static fn( $item ) => array(
				'value' => (string) $item['id'],
				'label' => sanitize_text_field( $item['name'] ),
			),
			$lists
		);
	}

	/**
	 * One webhook covers every list.
	 *
	 * @return bool
	 */
	public function has_webhook_per_list() {
		return false;
	}

	/**
	 * Add a webhook to the account.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        Not used.
	 * @param string $url         Address for the events.
	 * @return string|\WP_Error
	 */
	public function add_webhook( $credentials, $list, $url ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$added = $this->request(
			$credentials,
			'POST',
			'webhooks',
			array(
				'webhook' => array(
					'name'    => 'Jetpack Flow',
					'url'     => $url,
					'events'  => array( 'subscribe', 'unsubscribe', 'contact_tag_added' ),
					// Not `api`: what flows change could start them again without end.
					'sources' => array( 'public', 'admin', 'system' ),
				),
			)
		);
		return is_wp_error( $added ) ? $added : (string) ( $added['webhook']['id'] ?? '' );
	}

	/**
	 * Remove a webhook from the account.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        Not used.
	 * @param string $id          ID of the webhook.
	 * @return true|\WP_Error
	 */
	public function remove_webhook( $credentials, $list, $id ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$removed = $this->request( $credentials, 'DELETE', 'webhooks/' . rawurlencode( $id ) );
		return is_wp_error( $removed ) ? $removed : true;
	}

	/**
	 * What a webhook request tells.
	 *
	 * @param array $data Request data.
	 * @return array<int,array{0:string,1:array}>
	 */
	public function read_events( $data ) {
		$ids     = array(
			'subscribe'         => 'activecampaign_subscribed',
			'unsubscribe'       => 'activecampaign_unsubscribed',
			'contact_tag_added' => 'activecampaign_tag_added',
		);
		$id      = $ids[ (string) ( $data['type'] ?? '' ) ] ?? '';
		$contact = $data['contact'] ?? null;
		if ( '' === $id || ! is_array( $contact ) ) {
			return array();
		}
		// Someone who unsubscribes by a link can leave several lists, which come as an array.
		$list   = $data['list'] ?? '';
		$list   = is_array( $list ) ? ( array_values( $list )[0]['id'] ?? '' ) : $list;
		$values = array(
			'email'      => $contact['email'] ?? '',
			'first_name' => $contact['first_name'] ?? '',
			'last_name'  => $contact['last_name'] ?? '',
			'phone'      => $contact['phone'] ?? '',
			'list_id'    => $list,
		);
		if ( 'activecampaign_tag_added' === $id ) {
			$values['tag'] = $data['tag'] ?? '';
		}
		return array( array( $id, self::event( $values, $contact['fields'] ?? array() ) ) );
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
		if ( 'activecampaign_add_contact' === $action ) {
			return $this->add_contact( $config, $credentials );
		}
		$add    = self::names( $config['add'] ?? '' );
		$remove = self::names( $config['remove'] ?? '' );
		if ( 'activecampaign_update_tags' === $action && ! $add && ! $remove ) {
			return self::no_tags();
		}

		$found = $this->request( $credentials, 'GET', 'contacts?email=' . rawurlencode( $config['email'] ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$contact = (string) ( $found['contacts'][0]['id'] ?? '' );
		if ( '' === $contact ) {
			// Someone who was never there gets no emails either.
			return 'activecampaign_unsubscribe' === $action ? true : $this->not_a_contact();
		}
		switch ( $action ) {
			case 'activecampaign_unsubscribe':
				return $this->set_list( $credentials, $contact, $config['list_id'], self::UNSUBSCRIBED );
			case 'activecampaign_update_tags':
				$added = $this->add_tags( $credentials, $contact, $add );
				return is_wp_error( $added ) ? $added : $this->remove_tags( $credentials, $contact, $remove );
			case 'activecampaign_update_field':
				return $this->update_field( $config, $credentials );
		}
		return new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Create or update a contact, then add them to a list and tag them.
	 *
	 * @param array $config      Step config.
	 * @param array $credentials Settings and secrets.
	 * @return mixed|\WP_Error
	 */
	private function add_contact( $config, $credentials ) {
		$details = array_filter(
			array(
				'firstName' => $config['first_name'],
				'lastName'  => $config['last_name'],
				'phone'     => $config['phone'],
			),
			'strlen'
		);
		$saved   = $this->request( $credentials, 'POST', 'contact/sync', array( 'contact' => array( 'email' => $config['email'] ) + $details ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$contact = (string) ( $saved['contact']['id'] ?? '' );
		if ( '' !== $config['list_id'] ) {
			$lists = $this->request( $credentials, 'GET', 'contacts/' . rawurlencode( $contact ) . '/contactLists' );
			if ( is_wp_error( $lists ) ) {
				return $lists;
			}
			$statuses = array_column( $lists['contactLists'] ?? array(), 'status', 'list' );
			if ( self::UNSUBSCRIBED !== (int) ( $statuses[ $config['list_id'] ] ?? 0 ) ) {
				$listed = $this->set_list( $credentials, $contact, $config['list_id'], self::SUBSCRIBED );
				if ( is_wp_error( $listed ) ) {
					return $listed;
				}
			}
		}
		return $this->add_tags( $credentials, $contact, self::names( $config['tags'] ) );
	}

	/**
	 * Subscribe a contact to a list, or unsubscribe them.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $contact     Contact ID.
	 * @param string $list        List ID.
	 * @param int    $status      SUBSCRIBED or UNSUBSCRIBED.
	 * @return mixed|\WP_Error
	 */
	private function set_list( $credentials, $contact, $list, $status ) {
		return $this->request( $credentials, 'POST', 'contactLists', array( 'contactList' => compact( 'list', 'contact', 'status' ) ) );
	}

	/**
	 * Tag a contact, creating tags that do not exist yet.
	 *
	 * @param array    $credentials Settings and secrets.
	 * @param string   $contact     Contact ID.
	 * @param string[] $names       Names of tags.
	 * @return true|\WP_Error
	 */
	private function add_tags( $credentials, $contact, $names ) {
		foreach ( $names as $name ) {
			$tag = $this->find_tag( $credentials, $name );
			if ( '' === $tag ) {
				$created = $this->request(
					$credentials,
					'POST',
					'tags',
					array(
						'tag' => array(
							'tag'     => $name,
							'tagType' => 'contact',
						),
					)
				);
				$tag     = is_wp_error( $created ) ? $created : (string) ( $created['tag']['id'] ?? '' );
			}
			$added = is_wp_error( $tag ) ? $tag : $this->request( $credentials, 'POST', 'contactTags', array( 'contactTag' => compact( 'contact', 'tag' ) ) );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}
		return true;
	}

	/**
	 * Take tags off a contact.
	 *
	 * @param array    $credentials Settings and secrets.
	 * @param string   $contact     Contact ID.
	 * @param string[] $names       Names of tags.
	 * @return true|\WP_Error
	 */
	private function remove_tags( $credentials, $contact, $names ) {
		$current = $names ? $this->request( $credentials, 'GET', 'contacts/' . rawurlencode( $contact ) . '/contactTags' ) : array();
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$links = array_column( $current['contactTags'] ?? array(), 'id', 'tag' );
		foreach ( $names as $name ) {
			$tag     = $this->find_tag( $credentials, $name );
			$removed = is_string( $tag ) && isset( $links[ $tag ] ) ? $this->request( $credentials, 'DELETE', 'contactTags/' . rawurlencode( $links[ $tag ] ) ) : $tag;
			if ( is_wp_error( $removed ) ) {
				return $removed;
			}
		}
		return true;
	}

	/**
	 * ID of a tag.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $name        Name of the tag.
	 * @return string|\WP_Error Empty when there is no such tag.
	 */
	private function find_tag( $credentials, $name ) {
		$tags = $this->pages( $credentials, 'tags', array( 'search' => $name ) );
		return is_wp_error( $tags ) ? $tags : self::id_of( $tags, 'tag', $name );
	}

	/**
	 * Save the value of a custom field.
	 *
	 * @param array $config      Step config.
	 * @param array $credentials Settings and secrets.
	 * @return mixed|\WP_Error
	 */
	private function update_field( $config, $credentials ) {
		$fields = $this->pages( $credentials, 'fields' );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$name  = trim( $config['field'], '% ' );
		$field = self::id_of( $fields, 'title', $name );
		$field = '' === $field ? self::id_of( $fields, 'perstag', $name ) : $field;
		if ( '' === $field ) {
			/* translators: %s: name of a field. */
			return new \WP_Error( 'unknown_field', sprintf( __( 'ActiveCampaign has no custom field called “%s”.', 'jetpack-flow-pkg' ), $name ) );
		}
		return $this->request(
			$credentials,
			'POST',
			'contact/sync',
			array(
				'contact' => array(
					'email'       => $config['email'],
					'fieldValues' => array(
						array(
							'field' => $field,
							'value' => $config['value'],
						),
					),
				),
			)
		);
	}

	/**
	 * ID of the item with a name.
	 *
	 * @param array[] $items Items.
	 * @param string  $key   Key of the name.
	 * @param string  $name  Name, in any case.
	 * @return string Empty when there is none.
	 */
	private static function id_of( $items, $key, $name ) {
		foreach ( $items as $item ) {
			if ( mb_strtolower( (string) ( $item[ $key ] ?? '' ) ) === mb_strtolower( $name ) ) {
				return (string) $item['id'];
			}
		}
		return '';
	}

	/**
	 * Everything of one kind, over several pages.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $kind        Path, which is also the key in the response.
	 * @param array  $query       Query.
	 * @return array[]|\WP_Error
	 */
	private function pages( $credentials, $kind, $query = array() ) {
		$items = array();
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$query['limit']  = self::PAGE;
			$query['offset'] = $page * self::PAGE;
			$found           = $this->request( $credentials, 'GET', $kind . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$rows  = array_values( (array) ( $found[ $kind ] ?? array() ) );
			$items = array_merge( $items, $rows );
			if ( count( $rows ) < self::PAGE ) {
				break;
			}
		}
		return $items;
	}

	/**
	 * How ActiveCampaign explains an error.
	 *
	 * @param array $data Response.
	 * @return string
	 */
	protected function error_text( $data ) {
		return (string) ( $data['errors'][0]['title'] ?? $data['message'] ?? '' );
	}

	/**
	 * Host of the account.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string Empty when the address is not valid.
	 */
	private static function host( $credentials ) {
		return preg_match( '~^(?:https://)?([a-z0-9-]+(?:\.[a-z0-9-]+)+)(?:/|$)~i', trim( $credentials['api_url'] ), $match ) ? strtolower( $match[1] ) : '';
	}

	/**
	 * Call the API.
	 *
	 * @param array      $credentials Settings and secrets.
	 * @param string     $method      HTTP method.
	 * @param string     $path        Path after the version.
	 * @param array|null $body        Data to send.
	 * @return mixed|\WP_Error
	 */
	private function request( $credentials, $method, $path, $body = null ) {
		$host = self::host( $credentials );
		if ( '' === $host ) {
			/* translators: %s: service name. */
			return new \WP_Error( 'invalid_url', sprintf( __( 'The address for %s is not valid. It must start with https://.', 'jetpack-flow-pkg' ), $this->label() ), array( 'status' => 400 ) );
		}
		return $this->call( $method, 'https://' . $host . '/api/3/' . $path, array( 'Api-Token' => $credentials['api_key'] ), $body );
	}
}
