<?php
/**
 * Jetpack Forms Abilities Registration
 *
 * Registers Jetpack Forms abilities with the WordPress Abilities API.
 *
 * @package automattic/jetpack-forms
 * @since 1.0.0
 */

namespace Automattic\Jetpack\Forms\Abilities;

use Automattic\Jetpack\Forms\ContactForm\Contact_Form;
use Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin;
use Automattic\Jetpack\Forms\ContactForm\Response_Export_Link;
use Automattic\Jetpack\WP_Abilities\Registrar;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Class Forms_Abilities
 *
 * Registers Jetpack Forms abilities with the WordPress Abilities API.
 * Ability callbacks delegate to REST endpoints via rest_do_request()
 * so they inherit endpoint validation, sanitization, and hooks.
 */
class Forms_Abilities extends Registrar {

	const CATEGORY_SLUG = 'jetpack-forms';

	/**
	 * Form post statuses accepted by list-forms.
	 */
	const FORM_STATUSES = array( 'publish', 'draft', 'trash' );

	/**
	 * Form post statuses accepted by create-form.
	 */
	const CREATE_FORM_STATUSES = array( 'publish', 'draft' );

	/**
	 * Response post statuses accepted by get-responses / update-response.
	 */
	const RESPONSE_STATUSES = array( 'publish', 'draft', 'spam', 'trash' );

	/**
	 * Bulk actions accepted by bulk-update-responses.
	 */
	const BULK_ACTIONS = array( 'mark_as_spam', 'mark_as_not_spam' );

	/**
	 * Folders accepted by export-responses.
	 */
	const EXPORT_STATUSES = array( 'inbox', 'spam', 'trash' );

	/**
	 * Most forms export-responses lists by name.
	 */
	const EXPORT_MAX_FORMS = 50;

	/**
	 * Default block content used when create-form is called without `content`.
	 */
	const DEFAULT_FORM_CONTENT = '<!-- wp:jetpack/contact-form --><!-- wp:jetpack/button {"element":"button","text":"Submit","lock":{"remove":true}} /--><!-- /wp:jetpack/contact-form -->';

	/**
	 * Names of the form blocks that build their own output, so print none of the fields inside them.
	 */
	const BLOCKS_DROPPING_FIELDS = array( 'jetpack/button', 'jetpack/form-progress-indicator' );

	/**
	 * Core blocks content may add: CORE_BLOCKS in blocks/shared/util/constants.js, and the blocks those hold.
	 */
	const CONTENT_CORE_BLOCKS = array(
		'core/accordion',
		'core/accordion-heading',
		'core/accordion-item',
		'core/accordion-panel',
		'core/audio',
		'core/button',
		'core/code',
		'core/column',
		'core/columns',
		'core/details',
		'core/group',
		'core/heading',
		'core/html',
		'core/icon',
		'core/image',
		'core/list',
		'core/list-item',
		'core/math',
		'core/paragraph',
		'core/row',
		'core/separator',
		'core/spacer',
		'core/stack',
		'core/subhead',
		'core/video',
	);

	/**
	 * Inputs of update-form that set a contact-form attribute, with the attribute each sets.
	 */
	const ATTRIBUTE_INPUTS = array(
		'subject'            => 'subject',
		'thank_you_heading'  => 'customThankyouHeading',
		'thank_you_message'  => 'customThankyouMessage',
		'notification_email' => 'to',
	);

	/**
	 * Register the category and abilities.
	 *
	 * Forms abilities shipped (see #45998) before the
	 * `jetpack_wp_abilities_enabled` rollout filter existed, so this
	 * deliberately bypasses that gate — backing the `get-responses`,
	 * `update-response`, and `get-status-counts` abilities out behind a
	 * default-off filter would silently break consumers that already
	 * dispatch them. The newer admin abilities ride along for parity:
	 * Forms abilities are uniformly available wherever the package is
	 * loaded.
	 *
	 * @return void
	 */
	public static function init() {
		if ( did_action( self::CATEGORIES_INIT_ACTION ) ) {
			static::register_category();
		} else {
			add_action( self::CATEGORIES_INIT_ACTION, array( static::class, 'register_category' ) );
		}

		if ( did_action( self::ABILITIES_INIT_ACTION ) ) {
			static::register_abilities();
		} else {
			add_action( self::ABILITIES_INIT_ACTION, array( static::class, 'register_abilities' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_slug(): string {
		return self::CATEGORY_SLUG;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack Forms" is a product name and should not be translated.
			'label'       => 'Jetpack Forms',
			'description' => 'Abilities for managing Jetpack Forms and their responses.',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_abilities(): array {
		return array(
			'jetpack-forms/list-forms'            => self::spec_list_forms(),
			'jetpack-forms/get-form'              => self::spec_get_form(),
			'jetpack-forms/create-form'           => self::spec_create_form(),
			'jetpack-forms/update-form'           => self::spec_update_form(),
			'jetpack-forms/delete-form'           => self::spec_delete_form(),
			'jetpack-forms/get-responses'         => self::spec_get_responses(),
			'jetpack-forms/update-response'       => self::spec_update_response(),
			'jetpack-forms/bulk-update-responses' => self::spec_bulk_update_responses(),
			'jetpack-forms/get-status-counts'     => self::spec_get_status_counts(),
			'jetpack-forms/export-responses'      => self::spec_export_responses(),
		);
	}

	/*
	---------------------------------------------------------------------
	 * Ability specs
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Spec: jetpack-forms/list-forms.
	 */
	private static function spec_list_forms(): array {
		return array(
			'label'               => __( 'List forms (admin)', 'jetpack-forms' ),
			'description'         => 'List all forms with admin detail including response counts, status, and edit URLs. Supports pagination, search, and status filtering.',
			'input_schema'        => array(
				'type'                 => 'object',
				'default'              => array(),
				'properties'           => array(
					'page'     => array(
						'type'        => 'integer',
						'description' => 'Page number for paginated results.',
						'default'     => 1,
						'minimum'     => 1,
					),
					'per_page' => array(
						'type'        => 'integer',
						'description' => 'Number of forms per page.',
						'default'     => 10,
						'minimum'     => 1,
						'maximum'     => 100,
					),
					'search'   => array(
						'type'        => 'string',
						'description' => 'Search forms by title.',
					),
					'status'   => array(
						'type'        => 'string',
						'description' => 'Filter by form status.',
						'enum'        => self::FORM_STATUSES,
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'list_forms' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/get-form.
	 */
	private static function spec_get_form(): array {
		return array(
			'label'               => __( 'Get form details', 'jetpack-forms' ),
			'description'         => 'Get a single form with its fields, settings, status, and edit URL. Fields lists what visitors see, in order. Content is the form’s block markup, which can be edited and saved. Content and settings are null for a form only the block editor can change.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array(
						'type'        => 'integer',
						'description' => 'The form ID.',
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'get_form' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/create-form.
	 */
	private static function spec_create_form(): array {
		return array(
			'label'               => __( 'Create a form', 'jetpack-forms' ),
			'description'         => 'Create a new form with a title. Optionally provide block content for the form structure. Returns the new form ID and edit URL.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'title' ),
				'properties'           => array(
					'title'   => array(
						'type'        => 'string',
						'description' => 'The form title/name.',
					),
					'content' => array(
						'type'        => 'string',
						'description' => 'Block content for the form structure. If omitted, creates an empty form with a submit button.',
					),
					'status'  => array(
						'type'        => 'string',
						'description' => 'Initial form status.',
						'enum'        => self::CREATE_FORM_STATUSES,
						'default'     => 'publish',
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'create_form' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/update-form.
	 */
	private static function spec_update_form(): array {
		return array(
			'label'               => __( 'Update a form', 'jetpack-forms' ),
			'description'         => 'Change a form’s title, status, fields, messages or notification email. Pass only what should change. Some changes fail until the site owner approves them and you call again with confirm. Pass on any notice in the result.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'id' ),
				'properties'           => array(
					'id'                 => array(
						'type'        => 'integer',
						'description' => 'The form ID.',
						'minimum'     => 1,
					),
					'title'              => array(
						'type'        => 'string',
						'description' => 'The new form title.',
						'minLength'   => 1,
					),
					'status'             => array(
						'type'        => 'string',
						'description' => 'The new form status.',
						'enum'        => self::CREATE_FORM_STATUSES,
					),
					'content'            => array(
						'type'        => 'string',
						'description' => 'The form’s block markup, read from the form and then edited, to change fields or layout. Needs modified. A field is a block such as <!-- wp:jetpack/field-telephone {"label":"Phone","required":true} /-->, and a choice field takes "options":["A","B"]. Put no settings on the form block itself: messages and the notification email have their own inputs.',
						'minLength'   => 1,
					),
					'modified'           => array(
						'type'        => 'string',
						'description' => 'The form’s modified value, read along with its content. Needed with content.',
					),
					'subject'            => array(
						'type'        => 'string',
						'description' => 'The subject of the notification email. Empty uses the default subject.',
					),
					'thank_you_heading'  => array(
						'type'        => 'string',
						'description' => 'The heading visitors see after they submit, unless the form redirects them. Empty uses the default heading.',
					),
					'thank_you_message'  => array(
						'type'        => 'string',
						'description' => 'The message visitors see after they submit, unless the form redirects them. Empty shows no message.',
					),
					'notification_email' => array(
						'type'        => 'string',
						'description' => 'The email addresses that get each response, separated by commas. Empty sends responses to the author of the page showing the form, or else to the site admin email. Has no effect while the form’s email notifications are off. Needs a site administrator and confirm. Anything else about where responses go, such as a redirect, is changed by the site owner in the block editor.',
					),
					'confirm'            => array(
						'type'        => 'boolean',
						'description' => 'Set true once the site owner has agreed to remove, rename or retype fields, unpublish the form, or change the notification email.',
						'default'     => false,
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'update_form' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => false,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/delete-form.
	 */
	private static function spec_delete_form(): array {
		return array(
			'label'               => __( 'Delete a form', 'jetpack-forms' ),
			'description'         => 'Move a form to the trash. Does not permanently delete. Trashed forms can be restored.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array(
						'type'        => 'integer',
						'description' => 'The form ID to delete.',
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'delete_form' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/get-responses.
	 */
	private static function spec_get_responses(): array {
		return array(
			'label'               => __( 'Get form responses', 'jetpack-forms' ),
			'description'         => 'List or search form responses. Returns response data including sender info, form fields, and metadata. Supports filtering by status, date range, read state, and search terms.',
			'input_schema'        => array(
				'type'                 => 'object',
				'default'              => array(),
				'properties'           => array(
					'ids'       => array(
						'type'        => 'array',
						'description' => 'Fetch specific responses by their IDs.',
						'items'       => array( 'type' => 'integer' ),
					),
					'page'      => array(
						'type'        => 'integer',
						'description' => 'Page number for paginated results.',
						'default'     => 1,
						'minimum'     => 1,
					),
					'per_page'  => array(
						'type'        => 'integer',
						'description' => 'Number of responses to return per page.',
						'default'     => 10,
						'minimum'     => 1,
						'maximum'     => 100,
					),
					'parent'    => array(
						'type'        => 'array',
						'description' => 'Filter by the page or post ID where the form is embedded.',
						'items'       => array( 'type' => 'integer' ),
					),
					'status'    => array(
						'type'        => 'string',
						'description' => 'Filter by response status.',
						'enum'        => self::RESPONSE_STATUSES,
					),
					'is_unread' => array(
						'type'        => 'boolean',
						'description' => 'Set true for unread only, false for read only.',
					),
					'search'    => array(
						'type'        => 'string',
						'description' => 'Search within response content and sender info.',
					),
					'before'    => array(
						'type'        => 'string',
						'description' => 'Only responses before this date (ISO8601 format).',
						'format'      => 'date-time',
					),
					'after'     => array(
						'type'        => 'string',
						'description' => 'Only responses after this date (ISO8601 format).',
						'format'      => 'date-time',
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'get_form_responses' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/update-response.
	 */
	private static function spec_update_response(): array {
		return array(
			'label'               => __( 'Update form response', 'jetpack-forms' ),
			'description'         => 'Modify a form response. Use to mark as spam, move to trash, restore from trash, or toggle read/unread state.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'id' ),
				'properties'           => array(
					'id'        => array(
						'type'        => 'integer',
						'description' => 'The response ID to update.',
					),
					'status'    => array(
						'type'        => 'string',
						'description' => 'New status: "publish" (restore), "spam" (mark spam), "trash" (soft delete).',
						'enum'        => self::RESPONSE_STATUSES,
					),
					'is_unread' => array(
						'type'        => 'boolean',
						'description' => 'Set false to mark as read, true to mark as unread.',
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'update_form_response' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/bulk-update-responses.
	 */
	private static function spec_bulk_update_responses(): array {
		return array(
			'label'               => __( 'Bulk update form responses', 'jetpack-forms' ),
			'description'         => 'Mark multiple responses as spam (or restore from spam) in a single call. Each response is processed individually; the result reports per-id success and any per-id failures so callers can see exactly which responses were updated. Also teaches Akismet from the successful updates.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'action', 'ids' ),
				'properties'           => array(
					'action' => array(
						'type'        => 'string',
						'description' => 'The bulk action to perform.',
						'enum'        => self::BULK_ACTIONS,
					),
					'ids'    => array(
						'type'        => 'array',
						'description' => 'Response IDs to update.',
						'items'       => array( 'type' => 'integer' ),
						'minItems'    => 1,
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'bulk_update_responses' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/get-status-counts.
	 */
	private static function spec_get_status_counts(): array {
		return array(
			'label'               => __( 'Get response status counts', 'jetpack-forms' ),
			'description'         => 'Get a summary of form responses grouped by status. Returns counts for inbox (active), spam, and trash. Useful for dashboard stats or checking if there are new responses.',
			'input_schema'        => array(
				'type'                 => 'object',
				'default'              => array(),
				'properties'           => array(
					'search'    => array(
						'type'        => 'string',
						'description' => 'Only count responses matching this search term.',
					),
					'parent'    => array(
						'type'        => 'integer',
						'description' => 'Only count responses from a specific page or post.',
					),
					'before'    => array(
						'type'        => 'string',
						'description' => 'Only count responses before this date (ISO8601 format).',
						'format'      => 'date-time',
					),
					'after'     => array(
						'type'        => 'string',
						'description' => 'Only count responses after this date (ISO8601 format).',
						'format'      => 'date-time',
					),
					'is_unread' => array(
						'type'        => 'boolean',
						'description' => 'Set true to count only unread, false for only read.',
					),
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'get_status_counts' ),
			'permission_callback' => array( __CLASS__, 'can_edit_pages' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool', // default is already "tool", but can be explicit.
				),
			),
		);
	}

	/**
	 * Spec: jetpack-forms/export-responses.
	 */
	private static function spec_export_responses(): array {
		return array(
			'label'               => __( 'Export form responses', 'jetpack-forms' ),
			'description'         => 'Export form responses as a CSV file, with the same columns as the Export button in Jetpack Forms. Returns how many responses match, the forms they came from, and a download link for the user to open. The link works for 15 minutes and only in the signed-in browser of the user who asked, so it is useless to anyone else. Leaves out spam, trash and form preview test responses unless asked. Returns count 0 and no link when nothing matches.',
			'input_schema'        => array(
				'type'                 => 'object',
				'default'              => array(),
				'properties'           => array(
					'form_id'                => array(
						'type'        => 'integer',
						'description' => 'Only export responses to this form, by its ID. For older forms saved inside a post or page, use that post or page ID. Leave out to export every form.',
						'minimum'     => 1,
					),
					'status'                 => array(
						'type'        => 'string',
						'description' => 'Which folder to export: inbox (the default), spam or trash.',
						'enum'        => self::EXPORT_STATUSES,
						'default'     => 'inbox',
					),
					'search'                 => array(
						'type'        => 'string',
						'description' => 'Only export responses matching this search term.',
					),
					'after'                  => array(
						'type'        => 'string',
						'description' => 'Only export responses received after this date (ISO8601 format).',
						'format'      => 'date-time',
					),
					'before'                 => array(
						'type'        => 'string',
						'description' => 'Only export responses received before this date (ISO8601 format).',
						'format'      => 'date-time',
					),
					'include_test_responses' => array(
						'type'        => 'boolean',
						'description' => 'Set true to include test responses sent from the form preview.',
						'default'     => false,
					),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'count'        => array(
						'type'        => 'integer',
						'description' => 'Number of matching responses.',
					),
					'forms'        => array(
						'type'        => 'array',
						'description' => 'Forms the responses came from, up to 50.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'id'    => array( 'type' => 'integer' ),
								'title' => array( 'type' => 'string' ),
							),
						),
					),
					'forms_total'  => array(
						'type'        => 'integer',
						'description' => 'Number of forms the responses came from, including any left out of forms.',
					),
					'download_url' => array(
						'type'        => array( 'string', 'null' ),
						'description' => 'Link that downloads the CSV file. Null when no response matches.',
					),
					'expires_at'   => array(
						'type'        => array( 'string', 'null' ),
						'description' => 'When the link stops working, in UTC (ISO8601 format).',
					),
				),
			),
			'execute_callback'    => array( __CLASS__, 'export_responses' ),
			'permission_callback' => array( __CLASS__, 'can_export' ),
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
			),
		);
	}

	/*
	---------------------------------------------------------------------
	 * Permission callbacks
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Permission callback shared by every Forms ability. The delegated REST
	 * controller re-checks the user's edit permission per-route, so this is
	 * a coarse early-rejection gate, not the authoritative authorization.
	 *
	 * @return bool
	 */
	public static function can_edit_pages() {
		return current_user_can( 'edit_pages' );
	}

	/**
	 * Permission callback for export-responses.
	 *
	 * @return bool
	 */
	public static function can_export() {
		return Contact_Form_Plugin::user_can_export();
	}

	/*
	---------------------------------------------------------------------
	 * Execute callbacks
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Execute: list-forms.
	 *
	 * Delegates to GET /wp/v2/jetpack-forms with dashboard context, then
	 * reshapes to a compact format for AI consumption.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function list_forms( $args = array() ) {
		$args    = is_array( $args ) ? $args : array();
		$request = new \WP_REST_Request( 'GET', '/wp/v2/jetpack-forms' );
		$request->set_param( 'jetpack_forms_context', 'dashboard' );
		self::set_params_from_args( $request, $args, array( 'page', 'per_page', 'search', 'status' ) );

		$data = self::dispatch( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! is_array( $data ) ) {
			return array();
		}

		$result = array();
		foreach ( $data as $form ) {
			$result[] = array(
				'id'            => $form['id'],
				'title'         => $form['title']['rendered'] ?? '',
				'status'        => $form['status'],
				'entries_count' => $form['entries_count'] ?? 0,
				'edit_url'      => $form['edit_url'] ?? '',
				'date'          => $form['date'],
				'modified'      => $form['modified'],
			);
		}

		return $result;
	}

	/**
	 * Execute: get-form.
	 *
	 * Delegates to GET /wp/v2/jetpack-forms/{id} with `context=edit` so the
	 * raw block content comes back in the response — no second `get_post()`
	 * fetch needed.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function get_form( $args ) {
		if ( ! isset( $args['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Form ID is required.', 'jetpack-forms' ) );
		}

		$request = new \WP_REST_Request( 'GET', '/wp/v2/jetpack-forms/' . absint( $args['id'] ) );
		$request->set_param( 'context', 'edit' );

		$data = self::dispatch( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$blocks   = parse_blocks( $data['content']['raw'] ?? '' );
		$index    = self::form_index( $blocks );
		$settings = null;
		$content  = null;
		if ( null !== $index ) {
			$settings = self::form_settings( $blocks[ $index ] );
			if ( ! current_user_can( 'manage_options' ) ) {
				unset( $settings['notification_email'] );
			}
			// The form block's attributes hold where responses go, so they stay out of what agents read and send back.
			$content = serialize_block( array_merge( $blocks[ $index ], array( 'attrs' => array() ) ) );
		}

		return array(
			'id'       => $data['id'],
			'title'    => $data['title']['raw'] ?? $data['title']['rendered'] ?? '',
			'status'   => $data['status'],
			'fields'   => self::extract_fields( $blocks ),
			'settings' => $settings,
			'content'  => $content,
			'date'     => $data['date'],
			'modified' => $data['modified'],
			'edit_url' => get_edit_post_link( $data['id'], 'raw' ),
		);
	}

	/**
	 * Execute: create-form.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function create_form( $args ) {
		if ( empty( $args['title'] ) ) {
			return new \WP_Error( 'missing_title', __( 'Form title is required.', 'jetpack-forms' ) );
		}

		$content = $args['content'] ?? '';
		if ( '' === $content ) {
			$content = self::DEFAULT_FORM_CONTENT;
		}

		$request = new \WP_REST_Request( 'POST', '/wp/v2/jetpack-forms' );
		$request->set_body_params(
			array(
				'title'   => $args['title'],
				'content' => $content,
				'status'  => $args['status'] ?? 'publish',
			)
		);

		$data = self::dispatch( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return array(
			'id'       => $data['id'],
			'title'    => $data['title']['raw'] ?? $data['title']['rendered'] ?? '',
			'status'   => $data['status'],
			'edit_url' => get_edit_post_link( $data['id'], 'raw' ),
		);
	}

	/**
	 * Execute: update-form.
	 *
	 * Reads the form through its REST route first, so the route's own permission
	 * check runs and the update builds on what is stored.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function update_form( $args ) {
		if ( ! isset( $args['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Form ID is required.', 'jetpack-forms' ) );
		}

		$changes     = array_intersect_key( $args, array_flip( array( 'title', 'status' ) ) );
		$attributes  = array_intersect_key( $args, self::ATTRIBUTE_INPUTS );
		$email       = $args['notification_email'] ?? '';
		$has_content = isset( $args['content'] );
		if ( ! $changes && ! $attributes && ! $has_content ) {
			return new \WP_Error( 'missing_changes', __( 'Give a title, status, content, message, or notification email to change.', 'jetpack-forms' ), array( 'status' => 400 ) );
		}

		$error = self::notification_email_error( $email );
		if ( $error ) {
			return $error;
		}

		$sent = null;
		if ( $has_content ) {
			$sent = self::content_form( parse_blocks( (string) $args['content'] ) );
			if ( is_wp_error( $sent ) ) {
				return $sent;
			}
		}

		$route   = '/wp/v2/jetpack-forms/' . (int) $args['id'];
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'id,status,modified,title.raw,content.raw' );

		$current = self::dispatch( $request );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		if ( 'trash' === ( $current['status'] ?? '' ) ) {
			return new \WP_Error( 'form_in_trash', __( 'This form is in the trash, so it cannot change here. The site owner can restore it from the trash in WordPress admin.', 'jetpack-forms' ), array( 'status' => 400 ) );
		}

		$blocks     = parse_blocks( $current['content']['raw'] ?? '' );
		$edits_form = $attributes || $sent;
		$index      = $edits_form ? self::form_index( $blocks ) : null;
		if ( $edits_form && null === $index ) {
			return new \WP_Error(
				'unsupported_form',
				__( 'Only a form made of one form block, holding no other form, pattern, template part or form shortcode, can change here. Change this form in the block editor.', 'jetpack-forms' ),
				array( 'status' => 400 )
			);
		}

		$stored_form = null === $index ? array() : $blocks[ $index ];
		$stored      = self::form_settings( $stored_form );
		// Resending a stored value changes nothing, so needs no administrator, confirm or fresh copy.
		$attributes = array_diff_assoc( $attributes, $stored );
		if ( str_replace( ' ', '', $email ) === str_replace( ' ', '', $stored['notification_email'] ) ) {
			unset( $attributes['notification_email'] );
		}
		$changes       = array_diff_assoc(
			$changes,
			array(
				'title'  => $current['title']['raw'] ?? '',
				'status' => $current['status'] ?? '',
			)
		);
		$email_changed = isset( $attributes['notification_email'] );
		$unpublishing  = isset( $changes['status'] ) && 'publish' === ( $current['status'] ?? '' );

		$kept = $stored_form;
		foreach ( $attributes as $name => $value ) {
			if ( '' === $value ) {
				unset( $kept['attrs'][ self::ATTRIBUTE_INPUTS[ $name ] ] );
			} else {
				$kept['attrs'][ self::ATTRIBUTE_INPUTS[ $name ] ] = $value;
			}
		}

		$form           = $kept;
		$fields_added   = array();
		$fields_removed = array();
		if ( $sent ) {
			$form = array_merge( $sent, array( 'attrs' => $kept['attrs'] ) );
		}
		$content_changed = null !== $sent && serialize_block( $form ) !== serialize_block( $kept );
		if ( $content_changed ) {
			$error = self::content_error( $form, $stored_form );
			if ( $error ) {
				return $error;
			}
			$before         = self::extract_fields( array( $stored_form ) );
			$after          = self::extract_fields( array( $form ) );
			$fields_added   = self::unmatched_field_names( $after, $before );
			$fields_removed = self::unmatched_field_names( $before, $after );
		}
		$writes = $changes || $attributes || $content_changed;

		if ( $email_changed && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'forbidden_setting',
				__( 'Only a site administrator can change where this form emails responses. Ask one to make this change.', 'jetpack-forms' ),
				array( 'status' => 403 )
			);
		}

		// An editor open on a draft autosaves its own copy to the post within a minute, so would undo this change unasked.
		if ( $writes && 'draft' === ( $changes['status'] ?? $current['status'] ?? '' ) && self::is_open_in_editor( $current['id'] ) ) {
			return new \WP_Error(
				'form_locked',
				__( 'This draft form is open in the block editor, or was in the last few minutes, and the editor would undo this change. Try again a few minutes after the site owner has closed the editor.', 'jetpack-forms' ),
				array( 'status' => 409 )
			);
		}

		$modified = $args['modified'] ?? null;
		$is_stale = null === $modified ? $content_changed : $writes && $modified !== $current['modified'];
		if ( $is_stale ) {
			return new \WP_Error(
				'stale_content',
				__( 'The form has changed since you read it, or modified is missing. Call get-form again, reapply your change to what it returns, and send its modified value.', 'jetpack-forms' ),
				array( 'status' => 409 )
			);
		}

		if ( ( $fields_removed || $email_changed || $unpublishing ) && ! rest_sanitize_boolean( $args['confirm'] ?? false ) ) {
			return self::confirmation_required_error( $fields_removed, $unpublishing, $email_changed ? array( $stored['notification_email'], $email ) : null );
		}

		// A call that only resends what is stored has nothing to save.
		if ( null !== $index && ( $attributes || $content_changed ) ) {
			$blocks[ $index ]   = $form;
			$changes['content'] = serialize_blocks( $blocks );
		}

		$data   = $current;
		$notice = array();
		if ( $changes ) {
			$request = new \WP_REST_Request( 'POST', $route );
			$request->set_body_params( $changes );
			$request->set_query_params( array( '_fields' => 'id,title,status,modified' ) );

			$data = self::dispatch( $request );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			// A save from an open editor writes its own copy over this change, even the current user's, which wp_check_post_lock() ignores.
			// The page a form was made on edits the form in place, under the page's own lock.
			$source_id = (int) get_post_meta( $current['id'], Contact_Form::SOURCE_META_KEY, true );
			if ( self::is_open_in_editor( $current['id'] ) || ( $source_id && self::is_open_in_editor( $source_id ) ) ) {
				$notice['notice'] = __( 'This form, or the page it was made on, may be open in the block editor. Tell the site owner to reload the editor before saving there, or that save will undo this change. A reload drops unsaved changes in the editor.', 'jetpack-forms' );
			}
		}

		return $notice + array(
			'id'               => $data['id'],
			'title'            => $data['title']['raw'] ?? $data['title']['rendered'] ?? '',
			'status'           => $data['status'],
			'fields'           => self::extract_fields( $blocks ),
			'fields_added'     => $fields_added,
			'fields_removed'   => $fields_removed,
			'changed_settings' => array_keys( $attributes ),
			'modified'         => $data['modified'],
			'edit_url'         => get_edit_post_link( $data['id'], 'raw' ),
		);
	}

	/**
	 * Execute: delete-form.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function delete_form( $args ) {
		if ( ! isset( $args['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Form ID is required.', 'jetpack-forms' ) );
		}

		$request = new \WP_REST_Request( 'DELETE', '/wp/v2/jetpack-forms/' . absint( $args['id'] ) );

		$data = self::dispatch( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		return array(
			'id'      => $data['id'] ?? absint( $args['id'] ),
			'deleted' => true,
			'status'  => $data['status'] ?? 'trash',
		);
	}

	/**
	 * Execute: get-responses.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function get_form_responses( $args = array() ) {
		$args    = is_array( $args ) ? $args : array();
		$request = new \WP_REST_Request( 'GET', '/wp/v2/feedback' );
		self::set_params_from_args( $request, $args, array( 'page', 'per_page', 'parent', 'status', 'is_unread', 'search', 'before', 'after' ) );

		if ( isset( $args['ids'] ) && is_array( $args['ids'] ) ) {
			$request->set_param( 'include', $args['ids'] );
		}

		return self::dispatch( $request );
	}

	/**
	 * Execute: update-response.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function update_form_response( $args ) {
		if ( ! isset( $args['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Response ID is required.', 'jetpack-forms' ) );
		}

		$id     = absint( $args['id'] );
		$result = array();

		if ( isset( $args['status'] ) ) {
			$request = new \WP_REST_Request( 'POST', '/wp/v2/feedback/' . $id );
			$request->set_body_params( array( 'status' => $args['status'] ) );
			$data = self::dispatch( $request );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$result = $data;
		}

		if ( isset( $args['is_unread'] ) ) {
			$request = new \WP_REST_Request( 'POST', '/wp/v2/feedback/' . $id . '/read' );
			$request->set_body_params( array( 'is_unread' => $args['is_unread'] ) );
			$data = self::dispatch( $request );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$result = array_merge( $result, $data );
		}

		return $result;
	}

	/**
	 * Execute: bulk-update-responses.
	 *
	 * The `/wp/v2/feedback/bulk_actions` REST endpoint only teaches Akismet —
	 * it does not change post status. The dashboard handles bulk spam/not-spam
	 * by issuing per-id status updates first, then calling bulk_actions to
	 * teach Akismet from the successful flips. We mirror that here so callers
	 * get a faithful per-id confirmation: each id either lands in `succeeded`
	 * or in `failed` with the underlying error code/message.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function bulk_update_responses( $args ) {
		if ( empty( $args['action'] ) || empty( $args['ids'] ) || ! is_array( $args['ids'] ) ) {
			return new \WP_Error( 'missing_params', __( 'Action and IDs are required.', 'jetpack-forms' ) );
		}

		$action        = $args['action'];
		$target_status = 'mark_as_spam' === $action ? 'spam' : 'publish';
		$ids           = array_values( array_unique( array_map( 'absint', $args['ids'] ) ) );

		$succeeded = array();
		$failed    = array();
		foreach ( $ids as $id ) {
			if ( $id <= 0 ) {
				$failed[] = array(
					'id'      => $id,
					'code'    => 'invalid_id',
					'message' => __( 'Response IDs must be positive integers.', 'jetpack-forms' ),
				);
				continue;
			}
			$request = new \WP_REST_Request( 'POST', '/wp/v2/feedback/' . $id );
			$request->set_body_params( array( 'status' => $target_status ) );
			$data = self::dispatch( $request );
			if ( is_wp_error( $data ) ) {
				$failed[] = array(
					'id'      => $id,
					'code'    => $data->get_error_code(),
					'message' => $data->get_error_message(),
				);
				continue;
			}
			$succeeded[] = $id;
		}

		// Teach Akismet from the responses whose status actually flipped.
		// Akismet learning is best-effort and independent of the status update,
		// so a failure here doesn't roll back the per-id changes above.
		if ( ! empty( $succeeded ) ) {
			$teach = new \WP_REST_Request( 'POST', '/wp/v2/feedback/bulk_actions' );
			$teach->set_body_params(
				array(
					'action'   => $action,
					'post_ids' => $succeeded,
				)
			);
			self::dispatch( $teach );
		}

		return array(
			'action'    => $action,
			'succeeded' => $succeeded,
			'failed'    => $failed,
		);
	}

	/**
	 * Execute: get-status-counts.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function get_status_counts( $args = array() ) {
		$args    = is_array( $args ) ? $args : array();
		$request = new \WP_REST_Request( 'GET', '/wp/v2/feedback/counts' );
		self::set_params_from_args( $request, $args, array( 'search', 'parent', 'before', 'after', 'is_unread' ) );

		return self::dispatch( $request );
	}

	/**
	 * Execute: export-responses.
	 *
	 * @param array $args Arguments from the ability input.
	 * @return array|\WP_Error
	 */
	public static function export_responses( $args = array() ) {
		$args    = is_array( $args ) ? $args : array();
		$filters = array(
			'status' => isset( $args['status'] ) && 'inbox' !== $args['status'] ? (string) $args['status'] : '',
			'search' => isset( $args['search'] ) ? (string) $args['search'] : '',
		);
		if ( ! empty( $args['form_id'] ) ) {
			$filters['form'] = (int) $args['form_id'];
		}

		$dates = array();
		foreach ( array( 'after', 'before' ) as $bound ) {
			if ( ! isset( $args[ $bound ] ) || '' === $args[ $bound ] ) {
				continue;
			}
			$dates[ $bound ] = Contact_Form_Plugin::parse_export_date( (string) $args[ $bound ] );
			if ( false === $dates[ $bound ] ) {
				return new \WP_Error(
					'jetpack_forms_invalid_date',
					/* translators: %s: name of the date input, "after" or "before". */
					sprintf( __( 'Could not read the "%s" date. Use ISO8601 format, for example 2026-10-01T00:00:00Z.', 'jetpack-forms' ), $bound ),
					array( 'status' => 400 )
				);
			}
			$filters[ $bound ] = (string) $args[ $bound ];
		}

		if ( isset( $dates['after'] ) && isset( $dates['before'] ) && $dates['after'] >= $dates['before'] ) {
			return new \WP_Error(
				'jetpack_forms_invalid_date_range',
				__( 'The "after" date must come before the "before" date.', 'jetpack-forms' ),
				array( 'status' => 400 )
			);
		}

		if ( empty( $args['include_test_responses'] ) ) {
			$filters['exclude_test_responses'] = true;
		}
		$summary = Contact_Form_Plugin::init()->get_export_summary( $filters, self::EXPORT_MAX_FORMS );

		$forms = array();
		foreach ( $summary['form_ids'] as $form_id ) {
			$forms[] = array(
				'id'    => $form_id,
				'title' => (string) get_post_field( 'post_title', $form_id, 'raw' ),
			);
		}

		$link = $summary['count'] > 0 ? Response_Export_Link::create( $filters, get_current_user_id() ) : null;

		return array(
			'count'        => $summary['count'],
			'forms'        => $forms,
			'forms_total'  => $summary['forms_total'],
			'download_url' => $link ? $link['url'] : null,
			'expires_at'   => $link ? gmdate( 'Y-m-d\\TH:i:s\\Z', $link['expires_at'] ) : null,
		);
	}

	/*
	---------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Dispatch an internal REST request and unwrap the response.
	 *
	 * @param \WP_REST_Request $request The REST request to dispatch.
	 * @return array|\WP_Error Response data array, or WP_Error on failure.
	 */
	private static function dispatch( $request ) {
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}
		return $response->get_data();
	}

	/**
	 * Copy a whitelisted subset of `$args` onto a REST request as parameters.
	 *
	 * @param \WP_REST_Request $request Target request.
	 * @param array            $args    Caller-supplied arguments.
	 * @param array            $keys    Allowed keys to forward.
	 */
	private static function set_params_from_args( \WP_REST_Request $request, array $args, array $keys ): void {
		foreach ( $keys as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$request->set_param( $key, $args[ $key ] );
			}
		}
	}

	/**
	 * Whether anyone holds a current block editor lock on a post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_open_in_editor( int $post_id ): bool {
		$locked_at = (int) strtok( (string) get_post_meta( $post_id, '_edit_lock', true ), ':' );
		/** This filter is documented in wp-admin/includes/post.php */
		return $locked_at > time() - apply_filters( 'wp_check_post_lock_window', 150 );
	}

	/**
	 * Why a notification email cannot be saved, if it cannot.
	 *
	 * @param string $email Comma-separated addresses, or '' for the default address.
	 * @return \WP_Error|null
	 */
	private static function notification_email_error( string $email ): ?\WP_Error {
		// Contact_Form skips each address it finds unsafe, so refuse them here rather than lose them.
		foreach ( '' === $email ? array() : explode( ',', str_replace( ' ', '', $email ) ) as $address ) {
			if ( ! is_email( $address ) || ( function_exists( 'is_email_address_unsafe' ) && is_email_address_unsafe( $address ) ) ) {
				return new \WP_Error( 'invalid_notification_email', __( 'notification_email must be email addresses the site can send to, separated by commas, like owner@example.com, or an empty string to use the default address instead.', 'jetpack-forms' ), array( 'status' => 400 ) );
			}
		}
		return null;
	}

	/**
	 * The error that asks the site owner to approve what an update-form call would change.
	 *
	 * MCP clients receive only the message, not the error data, so it names every change.
	 *
	 * @param string[]      $fields_removed Names of the fields the update removes.
	 * @param bool          $unpublishing   Whether the update takes a published form out of publication.
	 * @param string[]|null $email_change   The stored and the new notification email, or null when it stays the same.
	 * @return \WP_Error
	 */
	private static function confirmation_required_error( array $fields_removed, bool $unpublishing, ?array $email_change ): \WP_Error {
		$described = array();
		if ( $fields_removed ) {
			$described[] = sprintf(
				/* translators: %s: list of form field names. */
				__( 'It removes these fields: %s. Responses already received keep their data for them.', 'jetpack-forms' ),
				wp_sprintf_l( '%l', $fields_removed )
			);
		}
		if ( $unpublishing ) {
			$described[] = __( 'It unpublishes the form, so visitors no longer see it on any page that embeds it.', 'jetpack-forms' );
		}
		if ( $email_change ) {
			$described[] = sprintf(
				/* translators: 1: a setting name, such as notification_email, 2: its stored value, 3: the value the call would store. */
				__( 'It changes %1$s from %2$s to %3$s.', 'jetpack-forms' ),
				'notification_email',
				self::describe_email( $email_change[0] ),
				self::describe_email( $email_change[1] )
			);
		}

		return new \WP_Error(
			'confirmation_required',
			sprintf(
				/* translators: %s: sentences describing each change the update makes. */
				__( 'This update needs the site owner’s approval. %s Ask them to approve, then call again with confirm set to true.', 'jetpack-forms' ),
				implode( ' ', $described )
			),
			array(
				'status'           => 400,
				'fields_removed'   => $fields_removed,
				'unpublishing'     => $unpublishing,
				'changed_settings' => $email_change ? array( 'notification_email' ) : array(),
			)
		);
	}

	/**
	 * A notification email as the confirmation message names it.
	 *
	 * @param string $value Comma-separated addresses, or '' for the default address.
	 * @return string
	 */
	private static function describe_email( string $value ): string {
		if ( '' !== $value ) {
			return $value;
		}
		// An empty `to` emails Contact_Form::get_default_to(), not nobody.
		/* translators: stands in for the address a form emails when it sets none of its own. */
		return __( 'the default address: the author of the page showing the form, or else the site admin email', 'jetpack-forms' );
	}

	/**
	 * Give a form block that renders no fields the default fields Contact_Form shows in their place, for listing only.
	 *
	 * @param array $form A parsed jetpack/contact-form block.
	 * @return array
	 */
	private static function with_listed_default_fields( array $form ): array {
		$fields = array();
		self::collect_field_blocks( array( $form ), $fields );
		if ( $fields || ! self::is_self_contained( $form ) ) {
			return $form;
		}
		// Listed after the form's own blocks, so none of them can hide the defaults.
		foreach ( Contact_Form::get_default_fields( 'yes' === strtolower( (string) ( $form['attrs']['show_subject'] ?? '' ) ) ) as $field ) {
			$form['innerBlocks'][] = array(
				// No subject block exists, so that default is listed as the text field it has to be written as.
				'blockName'   => 'jetpack/field-' . ( 'subject' === $field['type'] ? 'text' : $field['type'] ),
				'attrs'       => array_intersect_key( $field, array_flip( array( 'label', 'required' ) ) ),
				'innerBlocks' => array(),
			);
		}
		return $form;
	}

	/**
	 * The form block in content update-form was sent, or why that content cannot be saved.
	 *
	 * @param array $blocks Parsed blocks of the content.
	 * @return array|\WP_Error
	 */
	private static function content_form( array $blocks ) {
		$index = self::form_index( $blocks );
		if ( null === $index || $blocks[ $index ]['attrs'] ) {
			return new \WP_Error( 'invalid_content', __( 'content must be one form block and everything inside it, as get-form returns it: no settings on the form block itself, and no other form, pattern, template part or form shortcode. Change messages and the notification email with their own inputs.', 'jetpack-forms' ), array( 'status' => 400 ) );
		}
		return $blocks[ $index ];
	}

	/**
	 * Why a changed form block cannot be saved, if it cannot.
	 *
	 * @param array $form        The form block to save.
	 * @param array $stored_form The form block it replaces.
	 * @return \WP_Error|null
	 */
	private static function content_error( array $form, array $stored_form ): ?\WP_Error {
		$registry = \WP_Block_Type_Registry::get_instance();
		// A block outside the editor's list can print nothing of the fields inside it, which would hide them with no confirm.
		$unknown = array_filter(
			array_diff( self::block_names( $form['innerBlocks'] ), self::block_names( $stored_form['innerBlocks'] ) ),
			static function ( string $name ) use ( $registry ): bool {
				if ( 0 === strpos( $name, 'jetpack/field-' ) ) {
					return ! $registry->is_registered( $name );
				}
				return ! in_array( $name, self::CONTENT_CORE_BLOCKS, true ) && ! preg_match( '#^jetpack/(input|option|form-step|(label|button|dropzone|phone-input|fieldset-image-options|form-progress-indicator)$)#', $name );
			}
		);
		if ( $unknown ) {
			return new \WP_Error(
				'invalid_content',
				sprintf(
					/* translators: %s: list of block names, such as jetpack/field-phone. */
					__( 'content adds blocks this form cannot take: %s. Add field blocks this site has, such as jetpack/field-text or jetpack/field-telephone, and text or layout blocks, such as core/paragraph or core/group.', 'jetpack-forms' ),
					implode( ', ', array_unique( $unknown ) )
				),
				array( 'status' => 400 )
			);
		}

		$own        = array();
		$stored_own = array();
		self::collect_field_blocks( $form['innerBlocks'], $own, true );
		self::collect_field_blocks( $stored_form['innerBlocks'], $stored_own, true );
		if ( $own ) {
			return null;
		}
		return new \WP_Error(
			'no_fields_left',
			$stored_own
				? __( 'A form needs at least one field. Keep a field in content, or delete the form instead.', 'jetpack-forms' )
				: __( 'This form has no fields of its own, so it shows the fields get-form lists. Write the fields you want to keep into content as blocks.', 'jetpack-forms' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Names of the blocks given and of every block inside them.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return string[]
	 */
	private static function block_names( array $blocks ): array {
		$names = array();
		foreach ( $blocks as $block ) {
			if ( null !== $block['blockName'] ) {
				$names[] = $block['blockName'];
			}
			$names = array_merge( $names, self::block_names( $block['innerBlocks'] ) );
		}
		return $names;
	}

	/**
	 * Names of fields in `$fields` with no match in `$others`, matching on type and label and counting duplicates.
	 *
	 * @param array $fields Fields from extract_fields().
	 * @param array $others Fields to match against.
	 * @return string[] Each field's label, or its type when it has no label.
	 */
	private static function unmatched_field_names( array $fields, array $others ): array {
		$key       = static function ( array $field ): string {
			return $field['type'] . ':' . $field['label'];
		};
		$remaining = array_count_values( array_map( $key, $others ) );
		$unmatched = array();
		foreach ( $fields as $field ) {
			if ( empty( $remaining[ $key( $field ) ] ) ) {
				$unmatched[] = '' === $field['label'] ? $field['type'] : $field['label'];
				continue;
			}
			--$remaining[ $key( $field ) ];
		}
		return $unmatched;
	}

	/**
	 * The messages and notification email a form block stores, keyed by update-form input; empty when unset.
	 *
	 * @param array $form A parsed form block.
	 * @return array<string, string>
	 */
	private static function form_settings( array $form ): array {
		$settings = array();
		foreach ( self::ATTRIBUTE_INPUTS as $input => $attribute ) {
			$value              = $form['attrs'][ $attribute ] ?? '';
			$settings[ $input ] = is_string( $value ) ? $value : '';
		}
		return $settings;
	}

	/**
	 * Where a form's content holds the form block update-form can change, or null when only the block editor can.
	 *
	 * @param array $blocks Parsed blocks of a form's content.
	 * @return int|null
	 */
	private static function form_index( array $blocks ): ?int {
		$found = array_filter(
			$blocks,
			static function ( array $block ): bool {
				return null !== $block['blockName'] || '' !== trim( $block['innerHTML'] );
			}
		);
		$index = array_key_first( $found );
		if ( 1 !== count( $found ) ) {
			return null;
		}
		return self::is_self_contained( $found[ $index ] ) ? $index : null;
	}

	/**
	 * Whether a block is a form block whose fields and settings all come from its own blocks and attributes.
	 *
	 * @param array $form A parsed block.
	 * @return bool
	 */
	private static function is_self_contained( array $form ): bool {
		// A shortcode, or a pattern or template part that may hold one, renders with fields and settings of its own.
		return 'jetpack/contact-form' === $form['blockName']
			&& ! isset( $form['attrs']['ref'] )
			&& ! preg_match( '/' . get_shortcode_regex( array( 'contact-form', 'contact-field' ) ) . '/', serialize_block( array_merge( $form, array( 'attrs' => array() ) ) ) )
			&& ! array_intersect( self::block_names( $form['innerBlocks'] ), array( 'core/block', 'core/template-part', 'core/pattern', 'jetpack/contact-form' ) );
	}

	/**
	 * Replace each jetpack/contact-form block with what the callback returns, searching inner blocks too.
	 *
	 * @param array    $blocks   Parsed blocks.
	 * @param callable $callback Takes a form block and returns its replacement.
	 * @return array
	 */
	private static function map_form_blocks( array $blocks, callable $callback ): array {
		foreach ( $blocks as $i => $block ) {
			if ( 'jetpack/contact-form' === $block['blockName'] ) {
				$blocks[ $i ] = $callback( $block );
			} else {
				$blocks[ $i ]['innerBlocks'] = self::map_form_blocks( $block['innerBlocks'], $callback );
			}
		}
		return $blocks;
	}

	/**
	 * Extract field definitions from parsed blocks.
	 *
	 * Walks `jetpack/field-*` blocks and projects each into a compact
	 * `{ label, type, required, options?, placeholder?, help_text? }` shape. Modern
	 * field blocks store the label/placeholder in `jetpack/label` and
	 * `jetpack/input` sub-blocks; legacy fixtures keep them inline as
	 * top-level attrs. Both layouts are supported.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array
	 */
	private static function extract_fields( array $blocks ): array {
		$fields = array();
		self::collect_field_blocks( self::map_form_blocks( $blocks, array( __CLASS__, 'with_listed_default_fields' ) ), $fields );
		return array_map( array( __CLASS__, 'summarize_field_block' ), $fields );
	}

	/**
	 * Recursively walk parsed blocks and append each field block the form renders to `$fields`.
	 *
	 * Field blocks are not recursed into — their inner blocks are layout
	 * sub-blocks (`jetpack/label`, `jetpack/input`), not nested fields.
	 * Non-field containers (columns, groups, the contact-form block itself)
	 * are recursed so fields nested inside them still get picked up.
	 *
	 * @param array $blocks  Parsed blocks.
	 * @param array $fields  Field blocks found.
	 * @param bool  $in_form Whether `$blocks` sit inside a jetpack/contact-form block.
	 */
	private static function collect_field_blocks( array $blocks, array &$fields, bool $in_form = false ): void {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? '';

			// A block hidden on every device shows visitors nothing, so neither do the fields inside it.
			if ( self::is_hidden_everywhere( $block ) ) {
				continue;
			}

			// A form block with ref renders the referenced form, not its own fields.
			if ( 'jetpack/contact-form' === $name && isset( $block['attrs']['ref'] ) ) {
				continue;
			}

			if ( strpos( $name, 'jetpack/field-' ) === 0 ) {
				if ( $in_form ) {
					$fields[] = $block;
				}
				continue;
			}

			if ( ! empty( $block['innerBlocks'] ) && ! in_array( $name, self::BLOCKS_DROPPING_FIELDS, true ) ) {
				self::collect_field_blocks( $block['innerBlocks'], $fields, $in_form || 'jetpack/contact-form' === $name );
			}
		}
	}

	/**
	 * Whether a block's visibility setting hides it from every visitor.
	 *
	 * @param array $block Parsed block.
	 * @return bool
	 */
	private static function is_hidden_everywhere( array $block ): bool {
		$visibility = $block['attrs']['metadata']['blockVisibility'] ?? null;
		if ( false === $visibility ) {
			return true;
		}
		// Field blocks ignore the per-screen setting, which hides other blocks with CSS on each screen size it names.
		$viewport = is_array( $visibility ) ? ( $visibility['viewport'] ?? null ) : null;
		return is_array( $viewport )
			&& 0 !== strpos( (string) $block['blockName'], 'jetpack/field-' )
			&& ! array_diff( array( 'mobile', 'tablet', 'desktop' ), array_keys( $viewport, false, true ) );
	}

	/**
	 * Project a single `jetpack/field-*` block into the compact field shape.
	 *
	 * A field whose type has no default label, such as a hidden field, has an empty `label` when it sets none.
	 *
	 * @param array $block Parsed block array.
	 * @return array Field summary.
	 */
	private static function summarize_field_block( array $block ): array {
		$attrs       = $block['attrs'] ?? array();
		$input_attrs = array();
		$type        = str_replace( 'jetpack/field-', '', (string) ( $block['blockName'] ?? '' ) );
		// Like the form, a field that sets no label at all takes the default label of its type.
		$label   = $attrs['label'] ?? Contact_Form::get_default_label_from_type( $type );
		$options = $attrs['options'] ?? array();
		foreach ( $block['innerBlocks'] ?? array() as $child ) {
			if ( in_array( $child['blockName'], array( 'jetpack/label', 'jetpack/option' ), true ) ) {
				$label = $child['attrs']['label'] ?? $child['attrs']['defaultLabel'] ?? '';
			} elseif ( 'jetpack/input' === $child['blockName'] ) {
				$input_attrs = $child['attrs'];
			} elseif ( in_array( $child['blockName'], array( 'jetpack/options', 'jetpack/fieldset-image-options' ), true ) ) {
				$options = array();
				foreach ( $child['innerBlocks'] as $option ) {
					$options[] = self::plain_text( $option['attrs']['label'] ?? '' );
				}
				// Like the form, skip options whose label is empty or "0".
				$options = array_values( array_filter( $options ) );
			}
		}

		$field = array(
			'label'    => self::plain_text( $label ),
			'type'     => $type,
			'required' => ! empty( $attrs['required'] ),
		);

		if ( $options ) {
			$field['options'] = $options;
		}

		$placeholder = $input_attrs['placeholder'] ?? $attrs['placeholder'] ?? '';
		if ( '' !== $placeholder ) {
			$field['placeholder'] = $placeholder;
		}

		$help_text = trim( (string) ( $attrs['helpText'] ?? '' ) );
		if ( '' !== $help_text ) {
			$field['help_text'] = $help_text;
		}

		return $field;
	}

	/**
	 * Rich text as plain text, so agents can name it back without its markup.
	 *
	 * @param mixed $text Rich text from a block attribute.
	 * @return string
	 */
	private static function plain_text( $text ): string {
		return is_string( $text ) ? trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) : '';
	}
}
