<?php
/**
 * Jetpack Protect abilities: the firewall.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect\Abilities;

use Automattic\Jetpack\IP\Utils as IP_Utils;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Protect\Dashboard;
use Automattic\Jetpack\Protect\Sections\Firewall;
use Automattic\Jetpack\Protect\Settings;
use Automattic\Jetpack\Waf\Waf_Rules_Manager;
use Automattic\Jetpack\Waf\Waf_Runner;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers the Jetpack Protect firewall abilities with the WordPress Abilities API.
 *
 * They read through the Firewall section of the Protect page and save through its settings route, so agents and the page always agree.
 *
 * @since $$next-version$$
 */
class Firewall_Abilities extends Registrar {

	/**
	 * The most addresses returned per IP list.
	 *
	 * @var int
	 */
	const MAX_LIST_ENTRIES = 200;

	/**
	 * The most entries one call can add to, or remove from, an IP list.
	 *
	 * @var int
	 */
	const MAX_ENTRY_CHANGES = 100;

	/**
	 * Each on/off setting: its field in the input and output, and the key the Protect settings route saves.
	 *
	 * @var array<string, string>
	 */
	const SWITCHES = array(
		'waf_module.active'       => 'waf',
		'automatic_rules.enabled' => Waf_Rules_Manager::AUTOMATIC_RULES_ENABLED_OPTION_NAME,
		'protect_module.active'   => 'protect',
		'ip_allow_list.enabled'   => Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME,
		'ip_block_list.enabled'   => Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME,
	);

	/**
	 * Each IP list and the setting that holds it.
	 *
	 * @var array<string, string>
	 */
	const LISTS = array(
		'ip_allow_list' => Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME,
		'ip_block_list' => Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME,
	);

	/**
	 * Settings only Jetpack's firewall uses; brute force login protection also uses the allow list.
	 *
	 * @var string[]
	 */
	const FIREWALL_ONLY = array(
		'waf',
		Waf_Rules_Manager::AUTOMATIC_RULES_ENABLED_OPTION_NAME,
		Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME,
		Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME,
	);

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Returns the category slug this registrar owns.
	 *
	 * @return string
	 */
	public static function get_category_slug(): string {
		return Protect_Abilities::get_category_slug();
	}

	/**
	 * Returns the category definition, shared with Protect_Abilities.
	 *
	 * @return array
	 */
	public static function get_category_definition(): array {
		return Protect_Abilities::get_category_definition();
	}

	/**
	 * Returns the ability specs this registrar owns as a [ slug => spec ] map.
	 *
	 * @return array<string, array>
	 */
	public static function get_abilities(): array {
		// Protect doesn't require the WAF package, so a plugin can load it without one.
		if ( ! class_exists( Waf_Runner::class ) ) {
			return array();
		}

		$meta = array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);

		return array(
			'jetpack-protect/get-firewall'    => array(
				'label'               => __( 'Get firewall settings', 'jetpack-protect-pkg' ),
				'description'         => 'Check the Jetpack Protect firewall (web application firewall, or WAF) on the site: whether it is on and can run on this host, whether its automatic rules are on, whether brute force login protection is on, which IP addresses are on the allow and block lists and whether each list is on, and how many requests the firewall blocked in the last 30 days and in total. Changes nothing.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => self::status_schema(),
				'execute_callback'    => array( __CLASS__, 'get_firewall' ),
				'permission_callback' => array( Dashboard::class, 'can_manage' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),
			'jetpack-protect/update-firewall' => array(
				'label'               => __( 'Update firewall settings', 'jetpack-protect-pkg' ),
				'description'         => 'Change the Jetpack Protect firewall settings on the site: turn the firewall (WAF), its automatic rules or brute force login protection on or off, turn the IP allow or block list on or off, and add or remove IP addresses, CIDR blocks or ranges on those lists. A list takes effect only while it is on. Lists change by adding and removing entries, so other entries stay. Refuses entries that cover every IPv4 or IPv6 address, or every public IPv6 address, and changes that would block the address this request came from or put it on the block list, when that address is known. That address can be a WordPress.com or AI provider server, so make sure the person\'s own IP address is not in a blocked range. Settings already as requested are left alone.',
				'input_schema'        => self::update_input_schema(),
				'output_schema'       => self::status_schema(
					array(
						'changed' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'The settings this call changed, such as waf_module.active or ip_block_list.entries. Empty when everything was already as requested.',
						),
					)
				),
				'execute_callback'    => array( __CLASS__, 'update_firewall' ),
				'permission_callback' => array( Dashboard::class, 'can_manage' ),
				'meta'                => array(
					// Destructive, so site owners can let agents read the firewall without letting them weaken it.
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				) + $meta,
			),
		);
	}

	/**
	 * Execute: the firewall's settings and blocks.
	 *
	 * @return array
	 */
	public static function get_firewall() {
		// First, because like the Protect page's settings read, it turns off automatic rules whose file is gone.
		$rules_available = self::automatic_rules_available();

		$state   = ( new Firewall() )->get_state();
		$rules   = (array) $state['ipRules'];
		$updated = $state['rulesUpdatedAt'];

		return array(
			'waf_module'       => array(
				'available' => $state['available'],
				'active'    => $state['active'],
			),
			'provided_by_host' => $state['providedByHost'],
			'automatic_rules'  => array(
				'enabled'      => self::get_saved( Waf_Rules_Manager::AUTOMATIC_RULES_ENABLED_OPTION_NAME ),
				'available'    => $rules_available,
				'last_updated' => null === $updated ? null : gmdate( 'c', $updated ),
			),
			'protect_module'   => Dashboard::get_module_state( 'protect' ),
			'ip_allow_list'    => self::summarize_list( $rules, 'ip_allow_list' ),
			'ip_block_list'    => self::summarize_list( $rules, 'ip_block_list' ),
			// Counts only: a rule block's reason quotes the blocked request, which any visitor can write.
			'blocked_requests' => array(
				'last_30_days' => null === $state['blockedLast30Days'] ? null : (int) $state['blockedLast30Days'],
				'all_time'     => null === $state['blockedCount'] ? null : (int) $state['blockedCount'],
			),
			'settings_url'     => Dashboard::get_settings_url( 'firewall' ),
		);
	}

	/**
	 * Execute: save the requested changes through the Protect settings route, then return the settings.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|WP_Error
	 */
	public static function update_firewall( $input = null ) {
		$input     = (array) $input;
		$saved     = self::get_saved_values();
		$patch     = array();
		$requested = false;

		foreach ( self::SWITCHES as $name => $key ) {
			list( $group, $field ) = explode( '.', $name );
			if ( ! isset( $input[ $group ][ $field ] ) ) {
				continue;
			}
			$requested = true;
			$wanted    = rest_sanitize_boolean( $input[ $group ][ $field ] );
			if ( $saved[ $key ] !== $wanted ) {
				$patch[ $key ] = $wanted;
			}
		}

		foreach ( self::LISTS as $group => $key ) {
			$add    = self::read_entries( $input[ $group ]['add'] ?? array(), true );
			$remove = self::read_entries( $input[ $group ]['remove'] ?? array(), false );
			if ( $add instanceof WP_Error ) {
				return $add;
			}
			if ( $remove instanceof WP_Error ) {
				return $remove;
			}
			if ( array_intersect( $add, $remove ) ) {
				return new WP_Error(
					'jetpack_protect_conflicting_ip_changes',
					__( 'The same entry can’t be added to and removed from a list in one call. Nothing was changed.', 'jetpack-protect-pkg' ),
					array( 'status' => 400 )
				);
			}
			if ( ! $add && ! $remove ) {
				continue;
			}

			$requested = true;
			$entries   = self::split_list( $saved[ $key ] );
			$kept      = array_diff( $entries, $remove );
			$updated   = array_merge( $kept, array_diff( $add, $kept ) );
			if ( $updated !== $entries ) {
				$patch[ $key ] = implode( "\n", $updated );
			}
		}

		if ( ! $requested ) {
			return new WP_Error(
				'jetpack_protect_missing_change',
				__( 'Nothing to change. Send at least one setting to turn on or off, or IP entries to add or remove.', 'jetpack-protect-pkg' ),
				array( 'status' => 400 )
			);
		}

		$refused = self::check_patch( $patch, $saved );
		if ( $refused ) {
			return $refused;
		}

		if ( $patch ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $patch, JSON_UNESCAPED_SLASHES ) );
			$result = Settings::update_settings( $request );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			// The firewall applies other changes only if it was on when the request began, so rebuild it after turning it on here.
			if ( ! empty( $patch['waf'] ) && count( $patch ) > 1 && Waf_Runner::is_supported_environment() ) {
				$rebuilt = Waf_Rules_Manager::reactivate_on_rules_option_change();
				if ( is_wp_error( $rebuilt ) ) {
					return $rebuilt;
				}
			}
		}
		$after = self::get_saved_values();

		$changed = array();
		foreach ( self::SWITCHES as $name => $key ) {
			if ( $saved[ $key ] !== $after[ $key ] ) {
				$changed[] = $name;
			}
		}
		foreach ( self::LISTS as $group => $key ) {
			if ( $saved[ $key ] !== $after[ $key ] ) {
				$changed[] = "$group.entries";
			}
		}

		return self::get_firewall() + array( 'changed' => $changed );
	}

	/**
	 * Refuse a change the site can't make, before anything is saved.
	 *
	 * @param array $patch Settings to save, keyed as the Protect settings route takes them.
	 * @param array $saved Every setting as saved now.
	 * @return WP_Error|null
	 */
	private static function check_patch( $patch, $saved ) {
		$final = $patch + $saved;
		if ( array_intersect_key( $patch, array_flip( self::FIREWALL_ONLY ) ) && ! ( new Modules() )->is_module( 'waf' ) ) {
			return new WP_Error(
				'jetpack_protect_firewall_unavailable',
				__( 'Jetpack’s firewall can’t run on this site’s host, so its settings can’t be changed here. Brute force login protection and the IP allow list still work. Nothing was changed.', 'jetpack-protect-pkg' ),
				array( 'status' => 400 )
			);
		}

		if ( ! empty( $patch[ Waf_Rules_Manager::AUTOMATIC_RULES_ENABLED_OPTION_NAME ] ) && ! self::automatic_rules_available() ) {
			return new WP_Error(
				'jetpack_protect_scan_plan_required',
				__( 'Automatic firewall rules need a Jetpack Scan plan. Without one, the firewall still applies the IP lists. Nothing was changed.', 'jetpack-protect-pkg' ),
				array( 'status' => 403 )
			);
		}

		// The settings route refuses these entries itself, even when the allow list covers the address too.
		$block_list = Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME;
		if ( isset( $patch[ $block_list ] ) && self::covers_request_address( $final[ $block_list ] ) ) {
			return new WP_Error(
				'jetpack_protect_self_lockout',
				__( 'The block list can’t include an entry or range that covers the address this request came from, even one the allow list also covers. Remove that entry or range, or add a narrower one. Nothing was changed.', 'jetpack-protect-pkg' ),
				array( 'status' => 409 )
			);
		}

		// As WordPress.com's firewall tool does, refuse only a change that would start blocking that address.
		if ( self::blocks_request_address( $final ) && ! self::blocks_request_address( $saved ) ) {
			return new WP_Error(
				'jetpack_protect_self_lockout',
				__( 'This change would block the address this request came from and lock the caller out of the site. Keep that address on the allow list and the allow list on, or remove the block list entry or range that covers it first. Nothing was changed.', 'jetpack-protect-pkg' ),
				array( 'status' => 409 )
			);
		}

		return null;
	}

	/**
	 * Whether these settings block the address this request came from, when that address is known.
	 *
	 * @param array $settings Every setting, keyed as the Protect settings route takes them.
	 * @return bool
	 */
	private static function blocks_request_address( $settings ) {
		return $settings['waf']
			&& $settings[ Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME ]
			&& self::covers_request_address( $settings[ Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME ] )
			&& ! ( $settings[ Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME ] && self::covers_request_address( $settings[ Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME ] ) );
	}

	/**
	 * Whether an IP list covers the address this request came from, when that address is known.
	 *
	 * @param string $list The list as stored.
	 * @return bool
	 */
	private static function covers_request_address( $list ) {
		// The Protect page's check fails for any list that covers it.
		return is_wp_error( Firewall::validate_ip_block_list( $list ) );
	}

	/**
	 * Whether automatic rules can be turned on: with Scan, or with rules downloaded earlier, as the Protect page allows.
	 *
	 * @return bool
	 */
	private static function automatic_rules_available() {
		return Dashboard::has_scan_plan() || ( method_exists( Waf_Runner::class, 'automatic_rules_available' ) && Waf_Runner::automatic_rules_available() );
	}

	/**
	 * Check the entries to add to or remove from a list.
	 *
	 * Entries to remove only need to be written as the list holds them, so an entry the firewall ignores can still be removed.
	 *
	 * @param mixed $value    The entries.
	 * @param bool  $is_added Whether they are being added, and so must be valid.
	 * @return string[]|WP_Error
	 */
	private static function read_entries( $value, $is_added ) {
		$entries = array();
		foreach ( (array) $value as $entry ) {
			$entry = is_string( $entry ) ? trim( $entry ) : '';
			$valid = $is_added
				? array( $entry ) === IP_Utils::get_ip_addresses_from_string( $entry )
				: array( $entry ) === self::split_list( $entry );
			if ( ! $valid ) {
				return new WP_Error(
					'jetpack_protect_invalid_ip_entry',
					sprintf(
						/* translators: %s is what was sent as an IP list entry. */
						__( '“%s” isn’t an IP address, a CIDR block (such as 192.0.2.0/24) or a range (such as 192.0.2.1-192.0.2.9). Send one entry per item. Nothing was changed.', 'jetpack-protect-pkg' ),
						$entry
					),
					array( 'status' => 400 )
				);
			}
			if ( $is_added && self::covers_every_visitor( $entry ) ) {
				return new WP_Error(
					'jetpack_protect_ip_entry_too_broad',
					sprintf(
						/* translators: %s is what was sent as an IP list entry. */
						__( '“%s” covers every IPv4 or IPv6 address, or every public IPv6 address, so it would apply to every visitor. Add a smaller CIDR block or range. Nothing was changed.', 'jetpack-protect-pkg' ),
						$entry
					),
					array( 'status' => 400 )
				);
			}
			// The firewall matches a single address only as the same text as the visitor's, which servers report in this form.
			if ( $is_added && false === strpbrk( $entry, '/-' ) ) {
				$entry = (string) inet_ntop( (string) inet_pton( $entry ) );
			}
			$entries[] = $entry;
		}

		return array_unique( $entries );
	}

	/**
	 * Whether a valid entry covers every IPv4 or IPv6 address, or every public IPv6 address (2000::/3).
	 *
	 * @param string $entry An IP address, CIDR block or range.
	 * @return bool
	 */
	private static function covers_every_visitor( $entry ) {
		// A CIDR block or single address stays whole; a block or range holding both ends holds everything between.
		$ends = explode( '-', $entry );
		$low  = $ends[0];
		$high = $ends[1] ?? null;

		$all = array(
			array( '0.0.0.0', '255.255.255.255' ),
			array( '::', 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff' ),
			array( '2000::', '3fff:ffff:ffff:ffff:ffff:ffff:ffff:ffff' ),
		);
		foreach ( $all as list( $first, $last ) ) {
			if ( IP_Utils::ip_address_is_in_range( $first, $low, $high ) && IP_Utils::ip_address_is_in_range( $last, $low, $high ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A list's entries, split the ways the firewall and the Protect page split it.
	 *
	 * @param string $list The stored list.
	 * @return string[]
	 */
	private static function split_list( $list ) {
		$entries = preg_split( '/[\s,;]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * A list's switch, its entries in stored order, and how many there are.
	 *
	 * @param array  $rules The Firewall section's IP lists and switches, keyed by setting.
	 * @param string $group The list's key in the output.
	 * @return array
	 */
	private static function summarize_list( $rules, $group ) {
		$entries = self::split_list( $rules[ self::LISTS[ $group ] ] ?? '' );

		return array(
			'enabled'   => ! empty( $rules[ self::SWITCHES[ "$group.enabled" ] ] ),
			'entries'   => count( $entries ),
			'addresses' => array_slice( $entries, 0, self::MAX_LIST_ENTRIES ),
			'truncated' => count( $entries ) > self::MAX_LIST_ENTRIES,
		);
	}

	/**
	 * A setting's value as saved: whether a module is on, a switch as a boolean, or a list as stored.
	 *
	 * @param string $key The key the Protect settings route takes.
	 * @return bool|string
	 */
	private static function get_saved( $key ) {
		if ( in_array( $key, array( 'waf', 'protect' ), true ) ) {
			return ( new Modules() )->is_active( $key );
		}
		if ( in_array( $key, self::LISTS, true ) ) {
			return (string) get_option( $key, '' );
		}
		return (bool) get_option( $key );
	}

	/**
	 * Every setting the abilities change, as saved.
	 *
	 * @return array<string, bool|string>
	 */
	private static function get_saved_values() {
		$values = array();
		foreach ( array_merge( array_values( self::SWITCHES ), array_values( self::LISTS ) ) as $key ) {
			$values[ $key ] = self::get_saved( $key );
		}
		return $values;
	}

	/**
	 * The update ability's input: changes to make, each optional.
	 *
	 * @return array
	 */
	private static function update_input_schema() {
		$switch = static function ( $field, $description ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					$field => array(
						'type'        => 'boolean',
						'description' => $description,
					),
				),
				'required'             => array( $field ),
				'additionalProperties' => false,
			);
		};

		$list = static function ( $name ) {
			$entries = array(
				'type'     => 'array',
				'maxItems' => self::MAX_ENTRY_CHANGES,
				'items'    => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 100,
				),
			);

			return array(
				'type'                 => 'object',
				'properties'           => array(
					'enabled' => array(
						'type'        => 'boolean',
						'description' => sprintf( 'Turn the %s on or off.', $name ),
					),
					'add'     => $entries + array(
						'description' => 'IP addresses, CIDR blocks (such as 192.0.2.0/24) or ranges (such as 192.0.2.1-192.0.2.9) to add. A single address is saved in its standard form, such as 2001:db8::1, because the firewall matches it as written. Entries already on the list are skipped.',
					),
					'remove'  => $entries + array(
						'description' => 'Entries to remove, written as the list holds them. Entries not on the list are skipped.',
					),
				),
				'additionalProperties' => false,
			);
		};

		return array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(
				'waf_module'      => $switch( 'active', 'Turn the firewall on or off. While it is off, its rules and block list do nothing.' ),
				'automatic_rules' => $switch( 'enabled', 'Turn automatic firewall rules on or off. Turning them on needs a Jetpack Scan plan, unless rules downloaded earlier are still on the site.' ),
				'protect_module'  => $switch( 'active', 'Turn brute force login protection on or off.' ),
				'ip_allow_list'   => $list( 'allow list, whose addresses the firewall and brute force protection never block,' ),
				'ip_block_list'   => $list( 'block list, whose addresses the firewall always blocks,' ),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * The firewall settings both abilities return.
	 *
	 * @param array $extra Properties to add.
	 * @return array
	 */
	private static function status_schema( $extra = array() ) {
		$module = array(
			'type'       => 'object',
			'properties' => array(
				'available' => array(
					'type'        => 'boolean',
					'description' => 'Whether it can run on this site.',
				),
				'active'    => array( 'type' => 'boolean' ),
			),
		);

		$list = array(
			'type'       => 'object',
			'properties' => array(
				'enabled'   => array( 'type' => 'boolean' ),
				'entries'   => array(
					'type'        => 'integer',
					'description' => 'How many entries the list holds.',
				),
				'addresses' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => sprintf( 'The entries as stored, at most the first %d.', self::MAX_LIST_ENTRIES ),
				),
				'truncated' => array( 'type' => 'boolean' ),
			),
		);

		return array(
			'type'       => 'object',
			'properties' => array(
				'waf_module'       => array( 'description' => 'The firewall.' ) + $module,
				'provided_by_host' => array(
					'type'        => 'boolean',
					'description' => 'True when the host runs its own firewall where Jetpack\'s can\'t run.',
				),
				'automatic_rules'  => array(
					'type'       => 'object',
					'properties' => array(
						'enabled'      => array( 'type' => 'boolean' ),
						'available'    => array(
							'type'        => 'boolean',
							'description' => 'Whether they can be turned on. They need a Jetpack Scan plan; without one, rules downloaded earlier still work but don\'t update.',
						),
						'last_updated' => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'When the rules were last downloaded, or null while they are off.',
						),
					),
				),
				'protect_module'   => array( 'description' => 'Brute force login protection.' ) + $module,
				'ip_allow_list'    => $list,
				'ip_block_list'    => $list,
				'blocked_requests' => array(
					'type'       => 'object',
					'properties' => array(
						'last_30_days' => array( 'type' => array( 'integer', 'null' ) ),
						'all_time'     => array( 'type' => array( 'integer', 'null' ) ),
					),
				),
				'settings_url'     => array(
					'type'        => 'string',
					'description' => 'The firewall settings on the Protect page.',
				),
			) + $extra,
		);
	}
}
