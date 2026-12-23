<?php
/**
 * Jetpack Sharing Abilities Registration
 *
 * Registers Jetpack Sharing and Likes settings abilities with the WordPress Abilities API.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Plugin\Abilities;

use Automattic\Jetpack\Sharing_Likes\Hooked_Blocks\Template_Placements;
use Automattic\Jetpack\Sharing_Likes\Settings\Environment;
use Automattic\Jetpack\Sharing_Likes\Settings\Placement_Section;
use Automattic\Jetpack\Sharing_Likes\Settings\Section_State;
use Automattic\Jetpack\Sharing_Likes\Settings\Sharing_Options;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads and changes the sharing buttons and Likes settings through the routes Settings › Sharing saves with.
 */
class Sharing_Abilities extends Registrar {

	private const SETTINGS_ROUTE = '/wpcom/v2/sharing-likes/settings';

	private const SERVICES_ROUTE = '/wpcom/v2/sharing-likes/services';

	private const STATUS_ROUTE = '/wpcom/v2/sharing-likes/status';

	/**
	 * Settings the abilities pass to the settings route.
	 */
	private const ROUTE_SETTINGS = array( 'button_style', 'sharing_label', 'show', 'likes_enabled', 'comment_likes_enabled', 'sharing_buttons_auto_add', 'likes_auto_add' );

	/**
	 * Each block placement setting, keyed by the feature the status route reports it under.
	 */
	private const PLACEMENT_SETTINGS = array(
		Template_Placements::FEATURE_SHARING => 'sharing_buttons_auto_add',
		Template_Placements::FEATURE_LIKES   => 'likes_auto_add',
	);

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Returns the category slug this registrar owns.
	 */
	public static function get_category_slug(): string {
		return 'jetpack-sharing';
	}

	/**
	 * Returns the category definition passed to wp_register_ability_category().
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack" is a product name and should not be translated.
			'label'       => 'Jetpack Sharing and Likes',
			'description' => 'Abilities for reading and changing the sharing buttons and Likes settings.',
		);
	}

	/**
	 * Returns the abilities this registrar owns as a [ slug => spec ] map.
	 */
	public static function get_abilities(): array {
		$service_ids = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);

		$button_styles = implode( ', ', Sharing_Options::BUTTON_STYLES );

		$placements = array(
			'type'     => 'array',
			'items'    => array(
				'type' => 'string',
				'enum' => Template_Placements::PLACEMENTS,
			),
			'maxItems' => 1,
		);

		$fields = array(
			'visible_services'         => $service_ids + array( 'description' => 'Service IDs shown as sharing buttons, in order.' ),
			'hidden_services'          => $service_ids + array( 'description' => 'Service IDs behind the "More" button, in order.' ),
			'button_style'             => array(
				'type'        => 'string',
				'enum'        => Sharing_Options::BUTTON_STYLES,
				'description' => "How the sharing buttons look: one of {$button_styles}. \"official\" uses each service's own button.",
			),
			'sharing_label'            => array(
				'type'        => 'string',
				'maxLength'   => 200,
				'description' => 'Text shown above the sharing buttons.',
			),
			'show'                     => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => 'Where sharing buttons, Like buttons and, on Jetpack and Atomic sites, Comment Likes appear: public post type names, plus "index" for the front page, archives and search results. Any other value returns an error, unless the site already lists it; it is then dropped if it is no longer a public post type.',
			),
			'likes_enabled'            => array(
				'type'        => 'boolean',
				'description' => 'Whether posts show Like buttons by default. Posts that switched Like buttons on or off themselves keep their own choice.',
			),
			'comment_likes_enabled'    => array(
				'type'        => 'boolean',
				'description' => 'Whether readers can like individual comments. On Jetpack and Atomic sites this turns the Comment Likes module on or off.',
			),
			'sharing_buttons_auto_add' => $placements + array(
				'description' => 'Where a block theme adds the Sharing Buttons block to single post and page templates: ["before_content"], ["after_content"], or [] for nowhere. Offered once the site has switched to the Sharing Buttons block; does not turn a module on or off.',
			),
			'likes_auto_add'           => $placements + array(
				'description' => 'Where a block theme adds the Like block to single post and page templates: ["before_content"], ["after_content"], or [] for nowhere. Offered once the site has switched to the Like block; does not turn a module on or off.',
			),
		);

		$read_fields = array();
		foreach ( $fields as $field => $schema ) {
			// A label saved from Settings › Sharing can be longer than the ability accepts.
			unset( $schema['maxLength'] );
			$schema['type'] = array( $schema['type'], 'null' );
			if ( isset( $schema['enum'] ) ) {
				$schema['enum'][] = null;
			}
			$read_fields[ $field ] = $schema;
		}
		$read_fields['available_services'] = array(
			'type'        => array( 'array', 'null' ),
			'description' => 'Every service that can be added, as { id, name }.',
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'   => array( 'type' => 'string' ),
					'name' => array( 'type' => 'string' ),
				),
			),
		);

		$states = array(
			'type' => 'string',
			'enum' => array( Section_State::CONFIGURE, Section_State::CONFIGURE_WITH_BLOCK_NUDGE, Section_State::BLOCK_CALL_TO_ACTION, Section_State::OFF ),
		);

		$read_fields['sharing_state'] = $states + array(
			'description' => 'Which sharing settings this site offers, and why the others are null. See the get-settings description for each value.',
		);
		$read_fields['likes_state']   = $states + array(
			'description' => 'Which Like settings this site offers, and why the others are null. See the get-settings description for each value.',
		);

		$read_fields['likes_supported'] = array(
			'type'        => 'boolean',
			'description' => 'False when the site is not connected to WordPress.com or is in offline mode, so Like buttons cannot work whatever the module or likes_state says.',
		);

		$read_fields['managed_templates'] = array(
			'type'        => 'array',
			'description' => 'Which of the single and page templates were saved in the Site Editor, where a block placement setting no longer adds or removes its block. Change the block at edit_url instead. Other templates are not checked.',
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'setting'  => array( 'type' => 'string' ),
					'template' => array( 'type' => 'string' ),
					'edit_url' => array( 'type' => 'string' ),
				),
			),
		);

		$settings_schema = array(
			'type'       => 'object',
			'properties' => $read_fields,
		);

		$meta = array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);

		return array(
			'jetpack-sharing/get-settings'    => array(
				'label'               => __( 'Get sharing and Likes settings', 'jetpack' ),
				'description'         => 'Read the Settings › Sharing options. A field is null when this site does not offer it, and sharing_state and likes_state say why: "configure" and "configure_with_block_nudge" offer the classic button settings; "block_call_to_action" means the feature has switched to its block, so only its *_auto_add placement is offered; "off" means its module is off, which jetpack/set-module-status can change. When likes_supported is false, the site needs a WordPress.com connection and offers no Like setting, whatever likes_state says. managed_templates lists which of the single and page templates were saved in the Site Editor, so the placements cannot change them; no other template is checked. To change a value, call jetpack-sharing/update-settings.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => $settings_schema,
				'execute_callback'    => array( __CLASS__, 'get_settings' ),
				'permission_callback' => array( __CLASS__, 'can_view_settings' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),

			'jetpack-sharing/update-settings' => array(
				'label'               => __( 'Update sharing and Likes settings', 'jetpack' ),
				'description'         => 'Change any setting jetpack-sharing/get-settings returns; settings you leave out stay the same. Sending one it reports as null returns an error and saves nothing. visible_services and hidden_services each replace the whole list: use IDs from available_services, and keep at least one service. A service in both lists stays visible, and a custom or retired service you leave out cannot be added back. sharing_buttons_auto_add and likes_auto_add place the blocks on block themes; [] removes them. Returns { settings, changed, warnings }, where warnings link to the single or page template when a placement cannot change it. Other templates saved in the Site Editor, such as single-post, are not checked and may keep their block.',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $fields,
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => $settings_schema,
						'changed'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Names of the fields whose saved value this call changed.',
						),
						'warnings' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'One message for each of the single and page templates that a sent block placement cannot change, because it was saved in the Site Editor. Other templates are not checked.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage_settings' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						// Leaving out a custom or retired service removes it, and this ability can't add it back.
						'destructive' => true,
						'idempotent'  => true,
					),
				) + $meta,
			),
		);
	}

	/**
	 * Mirrors the capability the sharing-likes routes check.
	 */
	public static function can_view_settings(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Mirrors the capability the sharing-likes routes check.
	 */
	public static function can_manage_settings(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Execute: return the current settings, with null for any the site does not offer.
	 *
	 * @param array|null $input Unused: the input schema accepts no parameters.
	 * @return array|WP_Error
	 */
	public static function get_settings( $input = null ) {
		unset( $input );

		$settings = self::request( 'GET', self::SETTINGS_ROUTE );
		if ( $settings instanceof WP_Error ) {
			return $settings;
		}

		$services = self::request( 'GET', self::SERVICES_ROUTE );
		if ( $services instanceof WP_Error ) {
			// The services route refuses this one while the screen hides the services list.
			if ( 'rest_sharing_likes_services_unavailable' !== $services->get_error_code() ) {
				return $services;
			}
			$services = null;
		}

		$out = array(
			'visible_services'   => $services ? $services['visible'] : null,
			'hidden_services'    => $services ? $services['hidden'] : null,
			'available_services' => null,
		);

		if ( $services ) {
			$out['available_services'] = array();
			foreach ( $services['services'] as $service ) {
				// The screen offers no retired service, and custom ones carry links an admin wrote.
				if ( empty( $service['deprecated'] ) && empty( $service['legacy'] ) && empty( $service['custom'] ) ) {
					$out['available_services'][] = array(
						'id'   => $service['id'],
						'name' => $service['name'],
					);
				}
			}
		}

		foreach ( self::ROUTE_SETTINGS as $field ) {
			$out[ $field ] = $settings[ $field ] ?? null;
		}

		$status = self::request( 'GET', self::STATUS_ROUTE );
		if ( $status instanceof WP_Error ) {
			return $status;
		}

		$out['sharing_state']   = $status['sharing']['state'];
		$out['likes_state']     = $status['likes']['state'];
		$out['likes_supported'] = (bool) $status['likes']['supported'];

		$edit_urls                = array(
			'single' => $status['site_editor_url'],
			'page'   => $status['page_template_editor_url'],
		);
		$out['managed_templates'] = array();
		foreach ( self::PLACEMENT_SETTINGS as $feature => $setting ) {
			foreach ( $status[ $feature ]['managed_templates'] as $template ) {
				$out['managed_templates'][] = array(
					'setting'  => $setting,
					'template' => $template,
					'edit_url' => $edit_urls[ $template ] ?? '',
				);
			}
		}

		return $out;
	}

	/**
	 * Execute: save the supplied fields through the routes the settings screen uses.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$before = self::get_settings();
		if ( $before instanceof WP_Error ) {
			return $before;
		}

		$stored_before = self::stored_settings();

		$services = null;
		if ( isset( $input['visible_services'] ) || isset( $input['hidden_services'] ) ) {
			$services = self::services_to_save( $input, $before );
			if ( $services instanceof WP_Error ) {
				return $services;
			}
		}

		if ( isset( $input['show'] ) && null !== $before['show'] ) {
			$allowed = Placement_Section::choices();
			// A post type the site already lists may be sent back, even after it stops being public; the route drops it on save.
			$unknown = array_diff( $input['show'], $allowed, $before['show'] );
			if ( $unknown ) {
				return new WP_Error(
					'jetpack_sharing_invalid_show',
					sprintf(
						/* translators: 1: comma-separated values that were sent, 2: comma-separated values that are accepted. */
						__( 'These placements are not recognized: %1$s. Use public post type names or "index": %2$s.', 'jetpack' ),
						implode( ', ', $unknown ),
						implode( ', ', $allowed )
					),
					array( 'status' => 400 )
				);
			}
		}

		// The settings route checks every setting before saving any, so it goes first.
		$params = array_intersect_key( $input, array_flip( self::ROUTE_SETTINGS ) );
		if ( array() !== $params ) {
			$saved = self::request( 'POST', self::SETTINGS_ROUTE, $params );
			if ( $saved instanceof WP_Error ) {
				return $saved;
			}
		}

		if ( null !== $services ) {
			$saved = self::request( 'POST', self::SERVICES_ROUTE, $services );
			if ( $saved instanceof WP_Error ) {
				return $saved;
			}
		}

		$after = self::get_settings();
		if ( $after instanceof WP_Error ) {
			return $after;
		}

		// A field counts only when its stored value changed: saving a sent default pins it, while a shifted default does not.
		$stored_after = self::stored_settings();
		$changed      = array();
		foreach ( $stored_after as $field => $value ) {
			$saved_changed = array_key_exists( $field, $input ) && $value !== $stored_before[ $field ];
			$shown_changed = $value !== $stored_before[ $field ] && null !== $before[ $field ] && null !== $after[ $field ] && $before[ $field ] !== $after[ $field ];
			if ( $saved_changed || $shown_changed ) {
				$changed[] = $field;
			}
		}

		$warnings = array();
		foreach ( $after['managed_templates'] as $managed ) {
			if ( array_key_exists( $managed['setting'], $input ) ) {
				$warnings[] = sprintf(
					/* translators: 1: a setting name, 2: a template name such as "single", 3: a Site Editor URL. */
					__( '%1$s does not change the "%2$s" template, because it was saved in the Site Editor. Add or remove the block there: %3$s', 'jetpack' ),
					$managed['setting'],
					$managed['template'],
					$managed['edit_url']
				);
			}
		}

		return array(
			'settings' => $after,
			'changed'  => $changed,
			'warnings' => $warnings,
		);
	}

	/**
	 * The stored value behind each field, normalized for comparison.
	 *
	 * @return array
	 */
	private static function stored_settings(): array {
		$services = get_option( 'sharing-services' );
		$services = is_array( $services ) ? $services : array();
		$options  = get_option( 'sharing-options' );
		$global   = is_array( $options ) && isset( $options['global'] ) && is_array( $options['global'] ) ? $options['global'] : array();
		$modules  = (array) get_option( 'jetpack_active_modules', array() );
		$label    = $global['sharing_label'] ?? null;

		return array(
			// Re-indexed, because saves that drop a service keep the other keys.
			'visible_services'         => isset( $services['visible'] ) && is_array( $services['visible'] ) ? array_values( $services['visible'] ) : null,
			'hidden_services'          => isset( $services['hidden'] ) && is_array( $services['hidden'] ) ? array_values( $services['hidden'] ) : null,
			'button_style'             => $global['button_style'] ?? null,
			// A missing label, false, "Share this:" and the translated default all save or read as the default.
			'sharing_label'            => in_array( $label, array( null, false, 'Share this:', __( 'Share this:', 'jetpack' ) ), true ) ? false : $label,
			'show'                     => isset( $global['show'] ) ? Placement_Section::normalize_show( $global['show'] ) : null,
			// Booleans, because a stored "0", 0 and a missing option all mean off.
			'likes_enabled'            => (bool) get_option( 'disabled_likes' ),
			'comment_likes_enabled'    => array( in_array( 'comment-likes', $modules, true ), (bool) get_option( 'jetpack_comment_likes_enabled' ) ),
			'sharing_buttons_auto_add' => Template_Placements::get( Template_Placements::FEATURE_SHARING ),
			'likes_auto_add'           => Template_Placements::get( Template_Placements::FEATURE_LIKES ),
		);
	}

	/**
	 * The visible and hidden lists to save, or an error when they cannot be changed, name services that cannot be added, or would remove every service.
	 *
	 * @param array $input  Ability input.
	 * @param array $before Settings before the update.
	 * @return array|WP_Error
	 */
	private static function services_to_save( array $input, array $before ) {
		if ( null === $before['visible_services'] ) {
			return new WP_Error(
				'jetpack_sharing_services_unavailable',
				__( 'Sharing buttons cannot be changed here: the Sharing module is off, or the site has switched to the Sharing Buttons block. Call jetpack-sharing/get-settings to see which settings this site offers.', 'jetpack' ),
				array( 'status' => 409 )
			);
		}

		$visible = array_values( array_unique( $input['visible_services'] ?? $before['visible_services'] ) );
		$hidden  = array_values( array_unique( array_diff( $input['hidden_services'] ?? $before['hidden_services'], $visible ) ) );
		$known   = wp_list_pluck( $before['available_services'], 'id' );
		$listed  = array_merge( $before['visible_services'], $before['hidden_services'] );

		foreach ( array( 'visible_services', 'hidden_services' ) as $field ) {
			// A custom or retired service the site already lists may move between the lists, but not come back once removed.
			$unknown = array_diff( $input[ $field ] ?? array(), $known, $listed );
			if ( $unknown ) {
				return new WP_Error(
					"jetpack_sharing_invalid_{$field}",
					sprintf(
						/* translators: %s: comma-separated list of sharing service IDs. */
						__( 'These sharing services cannot be added here: %s. Use IDs from available_services in jetpack-sharing/get-settings.', 'jetpack' ),
						implode( ', ', $unknown )
					),
					array( 'status' => 400 )
				);
			}
		}

		// On a block theme an empty save hands the section to the block for good, so the screen asks first; refuse it on every theme unless the lists are already empty.
		if ( array() === $visible && array() === $hidden && ! Environment::legacy_sharing_switched_off() ) {
			return new WP_Error(
				'jetpack_sharing_invalid_services',
				__( 'At least one sharing service must stay. To remove them all, use Settings › Sharing.', 'jetpack' ),
				array( 'status' => 400 )
			);
		}

		return array(
			'visible' => $visible,
			'hidden'  => $hidden,
		);
	}

	/**
	 * Dispatch a request to one of the sharing-likes routes.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route.
	 * @param array  $params Body parameters.
	 * @return array|WP_Error Response data.
	 */
	private static function request( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, $route );
		$request->set_body_params( $params );

		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}

		return (array) $response->get_data();
	}
}
