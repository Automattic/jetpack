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
	 * Field types update-form can add. Each has an editor migration for a field block without inner blocks.
	 */
	const FIELD_TYPES = array( 'text', 'name', 'email', 'url', 'telephone', 'textarea', 'number', 'date', 'checkbox', 'radio', 'checkbox-multiple', 'select' );

	/**
	 * Blocks besides field blocks that update-form understands inside a form.
	 */
	const SIMPLE_FORM_BLOCKS = array( 'jetpack/button', 'core/buttons', 'core/button', 'core/paragraph', 'core/heading', 'core/group', 'core/columns', 'core/column', 'core/separator', 'core/spacer' );

	/**
	 * Field types that need options.
	 */
	const OPTION_FIELD_TYPES = array( 'radio', 'checkbox-multiple', 'select' );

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
			'description'         => 'Get a single form with its fields, messages, status, and edit URL. Settings holds the messages and, for site administrators, the notification email, as update-form takes them; null for a form only the block editor can change. Fields lists what the form block itself renders, in order, as plain text: no fields hidden on every device or outside the form block, and none for a form that shows another form (ref). A field with no label is named by its type.',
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
			'description'         => 'Change the title, status, fields, messages, or notification email of an existing form. Pass only what should change. Removing a field, unpublishing the form, or changing the notification email fails and asks for the site owner’s approval until they agree and you call again with confirm set to true. The notification email also needs a site administrator. Unpublishing matters because visitors no longer see the form on any page that embeds it. Anything else, such as the layout, a redirect after submitting, or other places responses go, is changed by the site owner in the block editor, as are the fields of forms holding more than fields, a submit button, and text or layout blocks.',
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
					'add_fields'         => array(
						'type'        => 'array',
						'description' => 'Fields to add before the submit button.',
						'items'       => array(
							'type'                 => 'object',
							'required'             => array( 'type', 'label' ),
							'properties'           => array(
								'type'     => array(
									'type'        => 'string',
									'description' => 'The field type.',
									'enum'        => self::FIELD_TYPES,
								),
								'label'    => array(
									'type'        => 'string',
									'description' => 'The field label. Cannot contain [ or ].',
								),
								'required' => array(
									'type'        => 'boolean',
									'description' => 'Whether visitors must fill in the field.',
								),
								'options'  => array(
									'type'        => 'array',
									'description' => 'The choices of a radio, checkbox-multiple or select field. Cannot contain [ or ].',
									'items'       => array( 'type' => 'string' ),
								),
							),
							'additionalProperties' => false,
						),
					),
					'remove_fields'      => array(
						'type'        => 'array',
						'description' => 'Names of the fields to remove: each field’s label, or its type when it has no label. Needs confirm.',
						'items'       => array( 'type' => 'string' ),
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
						'description' => 'The message visitors see after they submit, unless the form redirects them. Empty uses the default message.',
					),
					'notification_email' => array(
						'type'        => 'string',
						'description' => 'The email addresses that get each response, separated by commas. Empty sends responses to the author of the page showing the form, or else to the site admin email. Has no effect while the form’s email notifications are off. Needs a site administrator and confirm.',
					),
					'confirm'            => array(
						'type'        => 'boolean',
						'description' => 'Set true once the site owner has agreed to remove fields, unpublish the form, or change the notification email.',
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
		$index    = self::form_index( $blocks, false );
		$settings = null === $index ? null : self::form_settings( $blocks[ $index ] );
		if ( $settings && ! current_user_can( 'manage_options' ) ) {
			unset( $settings['notification_email'] );
		}

		return array(
			'id'       => $data['id'],
			'title'    => $data['title']['raw'] ?? $data['title']['rendered'] ?? '',
			'status'   => $data['status'],
			'fields'   => self::extract_fields( $blocks ),
			'settings' => $settings,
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

		$changes      = array_intersect_key( $args, array_flip( array( 'title', 'status' ) ) );
		$attributes   = array_intersect_key( $args, self::ATTRIBUTE_INPUTS );
		$email        = $attributes['notification_email'] ?? null;
		$remove_names = array_values( array_unique( (array) ( $args['remove_fields'] ?? array() ) ) );
		$adding       = self::new_field_blocks( (array) ( $args['add_fields'] ?? array() ) );
		if ( is_wp_error( $adding ) ) {
			return $adding;
		}

		$edits_form = $attributes || $remove_names || $adding;
		if ( ! $changes && ! $edits_form ) {
			return new \WP_Error( 'missing_changes', __( 'Give a title, status, fields, message, or notification email to change.', 'jetpack-forms' ), array( 'status' => 400 ) );
		}

		$error = self::notification_email_error( $email ?? '' );
		if ( $error ) {
			return $error;
		}

		$route   = '/wp/v2/jetpack-forms/' . (int) $args['id'];
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'id,status,title.raw,content.raw' );

		$current = self::dispatch( $request );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$raw          = $current['content']['raw'] ?? '';
		$blocks       = parse_blocks( $raw );
		$edits_fields = $remove_names || $adding;
		$index        = $edits_form ? self::form_index( $blocks, $edits_fields ) : null;
		if ( $edits_form && null === $index ) {
			return new \WP_Error(
				'unsupported_form',
				$edits_fields
					? __( 'Fields can only be added or removed here in a form made of one form block holding fields, a submit button, and text or layout blocks. Change this form’s fields in the block editor.', 'jetpack-forms' )
					: __( 'Only a form made of one form block, holding no other form, pattern, template part or form shortcode, can change here. Change this form in the block editor.', 'jetpack-forms' ),
				array( 'status' => 400 )
			);
		}

		$form = null === $index ? null : $blocks[ $index ];
		if ( $form && $edits_fields ) {
			$form = self::with_default_fields( $form );
		}
		$fields = array();
		self::collect_field_blocks( $form['innerBlocks'] ?? array(), $fields, true );
		$names = array_map(
			static function ( array $field ): string {
				return self::field_name( $field['block'] );
			},
			$fields
		);
		// Names, not positions, so a confirmed call cannot remove a field the form has since moved into that place.
		$remove_positions = array();
		foreach ( $remove_names as $name ) {
			$matches = array_keys( $names, $name, true );
			if ( 1 !== count( $matches ) ) {
				return new \WP_Error(
					'invalid_remove_fields',
					__( 'remove_fields must name fields that get-form lists for this form. Fields that share a name can only be removed in the block editor.', 'jetpack-forms' ),
					array( 'status' => 400 )
				);
			}
			$remove_positions[] = $matches[0];
		}
		$fields_added = array_map( array( __CLASS__, 'field_name' ), $adding );
		// remove_fields can only name a field whose name no other field shares.
		$kept_names = array_diff_key( $names, array_flip( $remove_positions ) );
		if ( array_intersect( $fields_added, $kept_names ) || count( array_unique( $fields_added ) ) !== count( $fields_added ) ) {
			return new \WP_Error(
				'duplicate_field_name',
				__( 'Each field in add_fields needs a label that no other field in the form uses.', 'jetpack-forms' ),
				array( 'status' => 400 )
			);
		}
		// A form with no fields renders Contact_Form's default fields instead.
		if ( $remove_positions && count( $remove_positions ) === count( $fields ) && ! $adding ) {
			return new \WP_Error(
				'no_fields_left',
				__( 'A form needs at least one field. Add a field in the same call, or delete the form instead.', 'jetpack-forms' ),
				array( 'status' => 400 )
			);
		}

		$stored = self::form_settings( $form ?? array() );
		// Resending a stored value changes nothing, so needs no administrator or confirm.
		$attributes    = array_diff_assoc( $attributes, $stored );
		$email_changed = isset( $attributes['notification_email'] );
		$unpublishing  = isset( $changes['status'] ) && 'publish' === ( $current['status'] ?? '' ) && 'publish' !== $changes['status'];

		if ( $email_changed && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'forbidden_setting',
				__( 'Only a site administrator can change where this form emails responses. Ask one to make this change.', 'jetpack-forms' ),
				array( 'status' => 403 )
			);
		}

		// An open editor would save over this change, even the current user's own, which wp_check_post_lock() ignores.
		// The page a form was made on edits the form in place, under the page's own lock.
		$source_id = (int) get_post_meta( $current['id'], Contact_Form::SOURCE_META_KEY, true );
		if ( self::is_open_in_editor( $current['id'] ) || ( $source_id && self::is_open_in_editor( $source_id ) ) ) {
			return new \WP_Error(
				'form_locked',
				__( 'Someone has this form, or the page it was made on, open in the block editor. Try again once they have closed it.', 'jetpack-forms' ),
				array( 'status' => 409 )
			);
		}

		if ( ( $remove_names || $email_changed || $unpublishing ) && ! rest_sanitize_boolean( $args['confirm'] ?? false ) ) {
			return self::confirmation_required_error( $remove_names, $unpublishing, $email_changed ? array( $stored['notification_email'], $email ) : null );
		}

		if ( $form && null !== $index ) {
			// Remove later fields first, so the paths of earlier ones stay valid.
			rsort( $remove_positions );
			foreach ( $remove_positions as $field ) {
				$form = self::remove_inner_block( $form, $fields[ $field ]['path'] );
			}
			$form = self::add_fields( $form, $adding );
			foreach ( $attributes as $name => $value ) {
				if ( '' === $value ) {
					unset( $form['attrs'][ self::ATTRIBUTE_INPUTS[ $name ] ] );
				} else {
					$form['attrs'][ self::ATTRIBUTE_INPUTS[ $name ] ] = $value;
				}
			}
			$blocks[ $index ] = $form;
		}

		// A call that only resends stored settings has nothing to save.
		if ( $remove_positions || $adding || $attributes ) {
			$changes['content'] = serialize_blocks( $blocks );
		}

		$data = $current;
		if ( $changes ) {
			$request = new \WP_REST_Request( 'POST', $route );
			$request->set_body_params( $changes );
			$request->set_query_params( array( '_fields' => 'id,title,status' ) );

			$data = self::dispatch( $request );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		}

		return array(
			'id'               => $data['id'],
			'title'            => $data['title']['raw'] ?? $data['title']['rendered'] ?? '',
			'status'           => $data['status'],
			'fields'           => self::extract_fields( $blocks ),
			'fields_added'     => $fields_added,
			'fields_removed'   => $remove_names,
			'changed_settings' => array_keys( $attributes ),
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
	 * Field blocks for the fields update-form was asked to add, or why one cannot be added.
	 *
	 * @param array $fields Fields from the add_fields input.
	 * @return array[]|\WP_Error
	 */
	private static function new_field_blocks( array $fields ) {
		$blocks = array();
		foreach ( $fields as $field ) {
			$type    = $field['type'] ?? '';
			$label   = $field['label'] ?? '';
			$options = $field['options'] ?? array();
			$texts   = array_merge( array( $label ), (array) $options );
			// The form takes a [contact-form] shortcode in its rendered fields as its own settings.
			$valid = in_array( $type, self::FIELD_TYPES, true )
				&& ! in_array( '', array_map( array( __CLASS__, 'plain_text' ), $texts ), true )
				&& ! preg_match( '/[\[\]]/', implode( '', $texts ) )
				&& in_array( $type, self::OPTION_FIELD_TYPES, true ) === (bool) $options;
			if ( ! $valid ) {
				return new \WP_Error(
					'invalid_add_fields',
					__( 'Each field in add_fields needs a type from the list and a label. Radio, checkbox-multiple and select fields need options, and other types take none. Labels and options cannot be empty or contain [ or ].', 'jetpack-forms' ),
					array( 'status' => 400 )
				);
			}

			$attrs = array( 'label' => $label );
			if ( rest_sanitize_boolean( $field['required'] ?? false ) ) {
				$attrs['required'] = true;
			}
			if ( $options ) {
				$attrs['options'] = array_values( $options );
			}
			$blocks[] = self::field_block( $type, $attrs );
		}
		return $blocks;
	}

	/**
	 * A parsed field block with no inner blocks.
	 *
	 * @param string $type  Field type, like `email`.
	 * @param array  $attrs Block attributes.
	 * @return array
	 */
	private static function field_block( string $type, array $attrs ): array {
		return array(
			'blockName'    => 'jetpack/field-' . $type,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
	}

	/**
	 * Give a form block update-form can change the default fields it shows when it has none of its own.
	 *
	 * @param array $form A jetpack/contact-form block is_simple_form() accepts.
	 * @return array
	 */
	private static function with_default_fields( array $form ): array {
		$fields = array();
		self::collect_field_blocks( array( $form ), $fields );
		return $fields ? $form : self::add_fields( $form, self::default_field_blocks( $form ) );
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
		$form['innerBlocks'] = array_merge( $form['innerBlocks'], self::default_field_blocks( $form ) );
		return $form;
	}

	/**
	 * Field blocks for the default fields a form block shows when it has none of its own.
	 *
	 * @param array $form A parsed jetpack/contact-form block.
	 * @return array[]
	 */
	private static function default_field_blocks( array $form ): array {
		$show_subject = 'yes' === strtolower( (string) ( $form['attrs']['show_subject'] ?? '' ) );
		$blocks       = array();
		foreach ( Contact_Form::get_default_fields( $show_subject ) as $field ) {
			$attrs = array( 'label' => $field['label'] );
			if ( $field['required'] ) {
				$attrs['required'] = true;
			}
			$blocks[] = self::field_block( $field['type'], $attrs );
		}
		return $blocks;
	}

	/**
	 * Whether any of the blocks can bring in fields from outside the form's own blocks when it renders.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return bool
	 */
	private static function holds_field_source( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			$name = (string) $block['blockName'];
			if ( in_array( $name, array( 'core/block', 'core/template-part', 'core/pattern', 'jetpack/contact-form' ), true ) ) {
				return true;
			}
			if ( 0 !== strpos( $name, 'jetpack/field-' ) && self::holds_field_source( $block['innerBlocks'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a block holds a [contact-form] or [contact-field] shortcode, which Contact_Form takes as part of the form.
	 *
	 * @param array $block A parsed block.
	 * @return bool
	 */
	private static function holds_contact_shortcode( array $block ): bool {
		return (bool) preg_match( '/' . get_shortcode_regex( array( 'contact-form', 'contact-field' ) ) . '/', serialize_block( $block ) );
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
	 * @param array $blocks       Parsed blocks of a form's content.
	 * @param bool  $edits_fields Whether the change adds or removes fields, not just settings and messages.
	 * @return int|null
	 */
	private static function form_index( array $blocks, bool $edits_fields ): ?int {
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
		$form = $found[ $index ];
		return ( $edits_fields ? self::is_simple_form( $form ) : self::is_self_contained( $form ) ) ? $index : null;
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
			&& ! self::holds_contact_shortcode( $form )
			&& ! self::holds_field_source( $form['innerBlocks'] );
	}

	/**
	 * Whether a block is a self-contained form block whose fields update-form can also add and remove.
	 *
	 * @param array $form A parsed block.
	 * @return bool
	 */
	private static function is_simple_form( array $form ): bool {
		return self::is_self_contained( $form )
			&& self::has_only_simple_blocks( $form['innerBlocks'] )
			&& ! self::has_visibility_settings( array( $form ) )
			// Contact_Form adds a Subject field to its defaults, which no block can stand for.
			&& 'yes' !== strtolower( (string) ( $form['attrs']['show_subject'] ?? '' ) );
	}

	/**
	 * Whether blocks are only field blocks and SIMPLE_FORM_BLOCKS.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return bool
	 */
	private static function has_only_simple_blocks( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			$name = (string) $block['blockName'];
			// A field block's inner blocks are parts of that field.
			if ( 0 !== strpos( $name, 'jetpack/field-' ) && ( ! in_array( $name, self::SIMPLE_FORM_BLOCKS, true ) || ! self::has_only_simple_blocks( $block['innerBlocks'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether any of the blocks, or any block inside them outside a field, has visibility settings.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return bool
	 */
	private static function has_visibility_settings( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( isset( $block['attrs']['metadata']['blockVisibility'] ) ) {
				return true;
			}
			if ( 0 !== strpos( (string) $block['blockName'], 'jetpack/field-' ) && self::has_visibility_settings( $block['innerBlocks'] ) ) {
				return true;
			}
		}
		return false;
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
	 * Add field blocks just before a block's submit button, or last when it has none.
	 *
	 * @param array   $block  A parsed jetpack/contact-form block, or a block inside one.
	 * @param array[] $fields Field blocks to add.
	 * @return array
	 */
	private static function add_fields( array $block, array $fields ): array {
		if ( ! $fields ) {
			return $block;
		}

		$at = count( $block['innerBlocks'] );
		foreach ( $block['innerBlocks'] as $k => $child ) {
			if ( self::holds_submit_button( $child ) ) {
				$child_fields = array();
				self::collect_field_blocks( $child['innerBlocks'], $child_fields, true );
				// Join fields that share a block with the button. A columns block can only hold columns, so go into the column.
				if ( $child_fields || 'core/columns' === $block['blockName'] ) {
					$block['innerBlocks'][ $k ] = self::add_fields( $child, $fields );
					return $block;
				}
				$at = $k;
				break;
			}
		}

		// innerContent marks the place of each inner block with null.
		$slots = array_keys( $block['innerContent'], null, true );
		if ( isset( $slots[ $at ] ) ) {
			$slot = $slots[ $at ];
		} elseif ( $slots ) {
			$slot = end( $slots ) + 1;
		} else {
			// A block with no inner blocks keeps its wrapper markup as one string, so open it before the closing tag.
			$html                  = implode( '', $block['innerContent'] );
			$close                 = strrpos( $html, '</' );
			$close                 = false === $close ? strlen( $html ) : $close;
			$block['innerContent'] = array( substr( $html, 0, $close ), substr( $html, $close ) );
			$slot                  = 1;
		}
		array_splice( $block['innerBlocks'], $at, 0, $fields );
		array_splice( $block['innerContent'], $slot, 0, array_fill( 0, count( $fields ), null ) );
		return $block;
	}

	/**
	 * Whether a block is or holds the form's submit button, found the way the form block's editor finds it.
	 *
	 * @param array $block A parsed block.
	 * @return bool
	 */
	private static function holds_submit_button( array $block ): bool {
		if ( 'jetpack/button' === $block['blockName'] || ( 'core/button' === $block['blockName'] && 'button' === ( $block['attrs']['tagName'] ?? null ) ) ) {
			return true;
		}
		foreach ( $block['innerBlocks'] as $child ) {
			if ( self::holds_submit_button( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove the inner block at a path of inner-block indexes.
	 *
	 * @param array $block A parsed block.
	 * @param int[] $path  Indexes into innerBlocks, outermost first.
	 * @return array
	 */
	private static function remove_inner_block( array $block, array $path ): array {
		$index = array_shift( $path );
		if ( $path ) {
			$block['innerBlocks'][ $index ] = self::remove_inner_block( $block['innerBlocks'][ $index ], $path );
			return $block;
		}

		$slot = array_keys( $block['innerContent'], null, true )[ $index ];
		array_splice( $block['innerBlocks'], $index, 1 );
		array_splice( $block['innerContent'], $slot, 1 );
		return $block;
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
		return array_map(
			static function ( array $field ): array {
				return self::summarize_field_block( $field['block'] );
			},
			$fields
		);
	}

	/**
	 * Recursively walk parsed blocks and append each field block the form renders to `$fields`, with its path.
	 *
	 * Field blocks are not recursed into — their inner blocks are layout
	 * sub-blocks (`jetpack/label`, `jetpack/input`), not nested fields.
	 * Non-field containers (columns, groups, the contact-form block itself)
	 * are recursed so fields nested inside them still get picked up.
	 *
	 * @param array $blocks  Parsed blocks.
	 * @param array $fields  Fields found, each with its `block` and the `path` of inner-block indexes to it.
	 * @param bool  $in_form Whether `$blocks` sit inside a jetpack/contact-form block.
	 * @param int[] $path    Inner-block indexes to `$blocks`.
	 */
	private static function collect_field_blocks( array $blocks, array &$fields, bool $in_form = false, array $path = array() ): void {
		foreach ( $blocks as $index => $block ) {
			$name = $block['blockName'] ?? '';

			// A block hidden on every device renders nothing, so neither do the fields inside it.
			if ( false === ( $block['attrs']['metadata']['blockVisibility'] ?? null ) ) {
				continue;
			}

			// A form block with ref renders the referenced form, not its own fields.
			if ( 'jetpack/contact-form' === $name && isset( $block['attrs']['ref'] ) ) {
				continue;
			}

			if ( strpos( $name, 'jetpack/field-' ) === 0 ) {
				if ( $in_form ) {
					$fields[] = array(
						'block' => $block,
						'path'  => array_merge( $path, array( $index ) ),
					);
				}
				continue;
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect_field_blocks( $block['innerBlocks'], $fields, $in_form || 'jetpack/contact-form' === $name, array_merge( $path, array( $index ) ) );
			}
		}
	}

	/**
	 * A field's name, as get-form lists it and remove_fields takes it: its label, or its type when it has none.
	 *
	 * @param array $block Parsed field block.
	 * @return string
	 */
	private static function field_name( array $block ): string {
		$field = self::summarize_field_block( $block );
		return '' === $field['label'] ? $field['type'] : $field['label'];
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
		$inner_attrs = self::collect_inner_attrs( $block['innerBlocks'] ?? array() );
		$input_attrs = $inner_attrs['jetpack/input'] ?? array();
		$type        = str_replace( 'jetpack/field-', '', (string) ( $block['blockName'] ?? '' ) );
		// Like the form, a field that sets no label at all takes the default label of its type.
		$label   = $attrs['label'] ?? Contact_Form::get_default_label_from_type( $type );
		$options = $attrs['options'] ?? array();
		foreach ( $block['innerBlocks'] ?? array() as $child ) {
			if ( in_array( $child['blockName'], array( 'jetpack/label', 'jetpack/option' ), true ) ) {
				$label = $child['attrs']['label'] ?? $child['attrs']['defaultLabel'] ?? '';
			} elseif ( 'jetpack/options' === $child['blockName'] ) {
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

	/**
	 * Build a `block_name => attrs` lookup from the field's direct children, keeping the last of each name as the form does.
	 *
	 * @param array $inner_blocks Direct children of a field block.
	 * @return array
	 */
	private static function collect_inner_attrs( array $inner_blocks ): array {
		$out = array();
		foreach ( $inner_blocks as $child ) {
			$name = $child['blockName'] ?? '';
			if ( '' !== $name ) {
				$out[ $name ] = $child['attrs'] ?? array();
			}
		}
		return $out;
	}
}
