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

use Automattic\Jetpack\Extensions\Contact_Form\Contact_Form_Block;
use Automattic\Jetpack\Forms\ContactForm\Contact_Form;
use Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin;
use Automattic\Jetpack\Forms\ContactForm\Response_Export_Link;
use Automattic\Jetpack\Forms\ContactForm\Util;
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
	 * Attributes the jetpack/contact-form block may carry in block content that update-form saves.
	 * Every other attribute stays out of get-form's content and keeps its stored value.
	 */
	const CONTENT_ATTRIBUTES = array(
		'formTitle',
		'subject',
		'customThankyouHeading',
		'customThankyouMessage',
		'disableGoBack',
		'disableSummary',
		'stepTransition',
		'variationName',
		'className',
		'align',
		'layout',
		'style',
		'backgroundColor',
		'textColor',
		'gradient',
		'borderColor',
		'lock',
		'metadata',
	);

	/**
	 * Inputs of update-form that change where a form sends people or emails.
	 */
	const SETTING_INPUTS = array( 'notification_email', 'redirect_url' );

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
			'description'         => 'Get a single form with its fields, status, edit URL, and block content. Content is the markup to edit and send back to update-form; it leaves out the form block attributes that decide where responses go, whether they are kept, and where visitors are sent. Fields lists only what the form submits, so it leaves out field blocks hidden on every device.',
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
			'description'         => 'Change the title, fields, messages, status, notification email, or redirect URL of an existing form. Pass only what should change. Content replaces the whole block content of the form: start from the content get-form returns and change only what you need, keeping its one jetpack/contact-form block. That block may only carry these attributes: ' . implode( ', ', self::CONTENT_ATTRIBUTES ) . '. Everything else about where responses go — saving them, Jetpack CRM, MailPoet, Hostinger Reach, Salesforce, webhooks — stays as stored, and is changed by the site owner in the block editor. Removing a field, unpublishing the form, or changing the notification email or the redirect URL, fails with confirmation_required until the site owner agrees and you call again with confirm set to true; the notification email and the redirect URL also need a site administrator. Unpublishing matters because every page that embeds the form shows an error in its place.',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'id' ),
				'properties'           => array(
					'id'                 => array(
						'type'        => 'integer',
						'description' => 'The form ID.',
					),
					'title'              => array(
						'type'        => 'string',
						'description' => 'The new form title.',
					),
					'content'            => array(
						'type'        => 'string',
						'description' => 'Full block content for the form. Replaces the existing content.',
					),
					'status'             => array(
						'type'        => 'string',
						'description' => 'The new form status.',
						'enum'        => self::CREATE_FORM_STATUSES,
					),
					'notification_email' => array(
						'type'        => 'string',
						'description' => 'One email address that gets each response. Empty puts the form back on the site’s default address. Needs a site administrator and confirm.',
					),
					'redirect_url'       => array(
						'type'        => 'string',
						'description' => 'The http:// or https:// page visitors land on after they submit. Empty shows the form’s thank-you message instead. Needs a site administrator and confirm.',
						'pattern'     => '^(https?://|$)',
					),
					'confirm'            => array(
						'type'        => 'boolean',
						'description' => 'Set true once the site owner has agreed to remove fields or to change the notification email or redirect URL.',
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

		$blocks             = parse_blocks( $data['content']['raw'] ?? '' );
		$content_attributes = array_flip( self::CONTENT_ATTRIBUTES );
		$content_blocks     = Util::map_contact_form_block_attributes(
			$blocks,
			static function ( array $attrs ) use ( $content_attributes ): array {
				return array_intersect_key( $attrs, $content_attributes );
			}
		);

		return array(
			'id'       => $data['id'],
			'title'    => $data['title']['raw'] ?? $data['title']['rendered'] ?? '',
			'status'   => $data['status'],
			'fields'   => self::extract_fields( $blocks ),
			'content'  => serialize_blocks( $content_blocks ),
			'date'     => $data['date'],
			'modified' => $data['modified'],
			'edit_url' => $data['link'] ?? get_edit_post_link( $data['id'], 'raw' ),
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

		$changes  = array_intersect_key( $args, array_flip( array( 'title', 'content', 'status' ) ) );
		$settings = array_intersect_key( $args, array_flip( self::SETTING_INPUTS ) );
		if ( ! $changes && ! $settings ) {
			return new \WP_Error( 'missing_changes', __( 'Give a title, content, status, notification email, or redirect URL to change.', 'jetpack-forms' ) );
		}

		$error = self::setting_input_error( $settings );
		if ( $error ) {
			return $error;
		}

		$new_forms = array();
		if ( isset( $changes['content'] ) ) {
			$new_forms = self::validate_content( $changes['content'] );
			if ( is_wp_error( $new_forms ) ) {
				return $new_forms;
			}
		}

		$route   = '/wp/v2/jetpack-forms/' . absint( $args['id'] );
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_param( 'context', 'edit' );
		$request->set_param( '_fields', 'id,title,status,content' );

		$current = self::dispatch( $request );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$old_blocks = parse_blocks( $current['content']['raw'] ?? '' );
		$old_forms  = Util::get_contact_form_block_attributes( $old_blocks );
		if ( count( $old_forms ) > 1 ) {
			return self::multiple_form_blocks_error();
		}

		$outside = isset( $changes['content'] ) || $settings ? self::settings_sources( $old_blocks ) : array();
		if ( $outside ) {
			return new \WP_Error(
				'settings_outside_form_block',
				sprintf(
					/* translators: %s: comma-separated list of what in the form's content sets its settings. */
					__( 'This form takes settings from %s in its content, so changing its content, notification email or redirect URL here could send responses somewhere other than intended. Change them in the block editor.', 'jetpack-forms' ),
					implode( ', ', $outside )
				),
				array( 'status' => 400 )
			);
		}

		$blocks = $old_blocks;
		if ( isset( $changes['content'] ) ) {
			if ( $old_forms && ! $new_forms ) {
				return new \WP_Error(
					'form_block_removed',
					__( 'Content must keep the form’s jetpack/contact-form block: removing it drops where responses go, which the site owner changes in the block editor. To remove the whole form, use jetpack-forms/delete-form.', 'jetpack-forms' ),
					array( 'status' => 400 )
				);
			}

			// Content carries no attribute outside CONTENT_ATTRIBUTES, so every other stored one survives the replacement.
			$protected = array_diff_key( $old_forms[0] ?? array(), array_flip( self::CONTENT_ATTRIBUTES ) );
			$blocks    = Util::map_contact_form_block_attributes(
				parse_blocks( $changes['content'] ),
				static function ( array $attrs ) use ( $protected ): array {
					return $attrs + $protected;
				}
			);
		}

		$forms = Util::get_contact_form_block_attributes( $blocks );
		if ( $settings && ! $forms ) {
			return new \WP_Error(
				'missing_form_block',
				__( 'This form has no jetpack/contact-form block, so it has nowhere to send responses. Add one by passing content first.', 'jetpack-forms' ),
				array( 'status' => 400 )
			);
		}

		$old_fields       = self::extract_fields( $old_blocks );
		$new_fields       = self::extract_fields( $blocks );
		$fields_removed   = self::unmatched_field_names( $old_fields, $new_fields );
		$stored           = self::stored_settings( $forms[0] ?? array() );
		$changed_settings = array_keys( array_diff_assoc( $settings, $stored ) );
		$unpublishing     = isset( $changes['status'] ) && 'publish' === ( $current['status'] ?? '' ) && 'publish' !== $changes['status'];

		if ( $changed_settings && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'forbidden_setting',
				__( 'Only a site administrator can change where this form sends people or emails. Ask one to make this change.', 'jetpack-forms' ),
				array( 'status' => 403 )
			);
		}

		if ( ( $fields_removed || $changed_settings || $unpublishing ) && ! rest_sanitize_boolean( $args['confirm'] ?? false ) ) {
			return self::confirmation_required_error( $fields_removed, $unpublishing, $changed_settings, $settings, $stored );
		}

		if ( $changed_settings ) {
			$blocks = Util::map_contact_form_block_attributes(
				$blocks,
				static function ( array $attrs ) use ( $settings ): array {
					return self::apply_settings( $attrs, $settings );
				}
			);
		}

		if ( isset( $changes['content'] ) || $changed_settings ) {
			$changes['content'] = serialize_blocks( $blocks );
		}

		// A call that only resends stored settings has nothing to save.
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
			'fields'           => $new_fields,
			'fields_added'     => self::unmatched_field_names( $new_fields, $old_fields ),
			'fields_removed'   => $fields_removed,
			'changed_settings' => $changed_settings,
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
	 * The stored value of each setting update-form changes, by input name.
	 *
	 * @param array $attrs Contact-form block attributes.
	 * @return string[]
	 */
	private static function stored_settings( array $attrs ): array {
		$redirect_url = $attrs['customThankyouRedirect'] ?? null;

		return array(
			'notification_email' => is_string( $attrs['to'] ?? null ) ? $attrs['to'] : '',
			'redirect_url'       => is_string( $redirect_url ) && 'redirect' === Contact_Form::get_confirmation_type_from_attributes( $attrs ) ? $redirect_url : '',
		);
	}

	/**
	 * Contact-form block attributes with the settings given applied.
	 *
	 * @param array    $attrs    Contact-form block attributes.
	 * @param string[] $settings Settings to apply, by input name.
	 * @return array
	 */
	private static function apply_settings( array $attrs, array $settings ): array {
		if ( isset( $settings['notification_email'] ) ) {
			if ( '' === $settings['notification_email'] ) {
				unset( $attrs['to'] );
			} else {
				$attrs['to'] = $settings['notification_email'];
			}
		}

		if ( isset( $settings['redirect_url'] ) ) {
			// Drop the legacy attribute, or it outranks the confirmationType set below.
			if ( 'redirect' === Contact_Form::get_confirmation_type_from_attributes( $attrs ) ) {
				unset( $attrs['customThankyou'] );
			}
			if ( '' === $settings['redirect_url'] ) {
				$attrs['confirmationType'] = 'text';
				unset( $attrs['customThankyouRedirect'] );
			} else {
				$attrs['confirmationType']       = 'redirect';
				$attrs['customThankyouRedirect'] = $settings['redirect_url'];
			}
		}

		return $attrs;
	}

	/**
	 * Why a setting update-form was given cannot be saved, if one cannot.
	 *
	 * @param array $settings Settings to apply, by input name.
	 * @return \WP_Error|null
	 */
	private static function setting_input_error( array $settings ): ?\WP_Error {
		foreach ( $settings as $name => $value ) {
			if ( ! is_string( $value ) ) {
				return self::invalid_setting_error( $name );
			}
		}

		// Contact_Form skips an address it finds unsafe and emails the site default instead, so refuse it here.
		$email = $settings['notification_email'] ?? '';
		if ( '' !== $email && ( ! is_email( $email ) || ( function_exists( 'is_email_address_unsafe' ) && is_email_address_unsafe( $email ) ) ) ) {
			return self::invalid_setting_error( 'notification_email' );
		}

		$url = $settings['redirect_url'] ?? '';
		// The Abilities API enforces the schema's pattern but not format: uri, and nothing validates a direct call.
		if ( '' !== $url && esc_url_raw( $url, array( 'http', 'https' ) ) !== $url ) {
			return self::invalid_setting_error( 'redirect_url' );
		}

		return null;
	}

	/**
	 * The error for a setting update-form cannot save.
	 *
	 * @param string $name A SETTING_INPUTS name.
	 * @return \WP_Error
	 */
	private static function invalid_setting_error( string $name ): \WP_Error {
		$messages = array(
			'notification_email' => __( 'notification_email must be one email address the site can send to, like owner@example.com, or an empty string to use the site’s default address instead.', 'jetpack-forms' ),
			'redirect_url'       => __( 'redirect_url must be an http:// or https:// web address, or an empty string to show the form’s thank-you message instead.', 'jetpack-forms' ),
		);

		return new \WP_Error( 'invalid_' . $name, $messages[ $name ], array( 'status' => 400 ) );
	}

	/**
	 * The error that asks the site owner to approve what an update-form call would change.
	 *
	 * MCP clients receive only the message, not the error data, so it names every change.
	 *
	 * @param string[] $fields_removed   Names of the fields the update removes.
	 * @param bool     $unpublishing     Whether the update takes a published form out of publication.
	 * @param string[] $changed_settings Names of the settings the update changes.
	 * @param string[] $settings         The settings given, by input name.
	 * @param string[] $stored           The stored value of each setting, by input name.
	 * @return \WP_Error
	 */
	private static function confirmation_required_error( array $fields_removed, bool $unpublishing, array $changed_settings, array $settings, array $stored ): \WP_Error {
		$described = array();
		if ( $fields_removed ) {
			$described[] = sprintf(
				/* translators: %s: list of form field names. */
				__( 'It removes these fields: %s. Responses already received keep their data for them.', 'jetpack-forms' ),
				wp_sprintf_l( '%l', $fields_removed )
			);
		}
		if ( $unpublishing ) {
			$described[] = __( 'It unpublishes the form, so every page that embeds the form shows an error in its place.', 'jetpack-forms' );
		}
		foreach ( $changed_settings as $name ) {
			$described[] = sprintf(
				/* translators: 1: a setting name, such as notification_email, 2: its stored value, 3: the value the call would store. */
				__( 'It changes %1$s from %2$s to %3$s.', 'jetpack-forms' ),
				$name,
				self::describe_setting_value( $name, $stored[ $name ] ),
				self::describe_setting_value( $name, $settings[ $name ] )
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
				'changed_settings' => $changed_settings,
			)
		);
	}

	/**
	 * A setting's value as the confirmation message names it.
	 *
	 * @param string $name  A SETTING_INPUTS name.
	 * @param string $value The setting's value.
	 * @return string
	 */
	private static function describe_setting_value( string $name, string $value ): string {
		if ( '' !== $value ) {
			return $value;
		}

		// An empty `to` emails Contact_Form::get_default_to(), not nobody.
		if ( 'notification_email' === $name ) {
			/* translators: stands in for the address a form emails when it sets none of its own. */
			return __( 'the site’s default address', 'jetpack-forms' );
		}

		/* translators: stands in for a form setting that has no value. */
		return __( 'none', 'jetpack-forms' );
	}

	/**
	 * The attributes of the jetpack/contact-form block in block content update-form was given, or
	 * why that content cannot be saved.
	 *
	 * @param string $content Block content.
	 * @return array[]|\WP_Error One entry at most, since content holding more form blocks is refused.
	 */
	private static function validate_content( string $content ) {
		$blocks = parse_blocks( $content );
		$forms  = Util::get_contact_form_block_attributes( $blocks );
		if ( count( $forms ) > 1 ) {
			return self::multiple_form_blocks_error();
		}

		$protected = array_merge(
			array_keys( array_diff_key( $forms[0] ?? array(), array_flip( self::CONTENT_ATTRIBUTES ) ) ),
			self::settings_sources( $blocks )
		);
		if ( ! $protected ) {
			return $forms;
		}

		return new \WP_Error(
			'protected_setting_in_content',
			sprintf(
				/* translators: %s: comma-separated list of what the content must not hold. */
				__( 'Remove %s from content: a jetpack/contact-form block in content may only carry the attributes update-form lists. The notification email and the redirect URL change through update-form’s own inputs, and the rest of where responses go is changed by the site owner in the block editor.', 'jetpack-forms' ),
				implode( ', ', $protected )
			),
			array( 'status' => 400 )
		);
	}

	/**
	 * What in parsed blocks can set a form's settings from outside its jetpack/contact-form block.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return string[] Names of what was found, for an error message.
	 */
	private static function settings_sources( array $blocks ): array {
		// Search the content as it is saved, where JSON escapes in block attributes are decoded.
		$saved   = serialize_blocks( $blocks );
		$sources = array();
		// Contact_Form takes the attributes of a [contact-form] shortcode inside a form as the form's own.
		preg_match_all( '/' . get_shortcode_regex( array( 'contact-form' ) ) . '/', $saved, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			// An escaped [[contact-form]] renders as plain text.
			if ( '[' !== $match[1] || ']' !== $match[6] ) {
				$sources[] = '[contact-form] shortcodes';
				break;
			}
		}
		// A synced pattern renders content that can change after this check, so it could add a shortcode.
		if ( has_block( 'core/block', $saved ) ) {
			$sources[] = 'synced patterns (core/block)';
		}
		return $sources;
	}

	/**
	 * The error for content that holds more than one jetpack/contact-form block.
	 *
	 * @return \WP_Error
	 */
	private static function multiple_form_blocks_error(): \WP_Error {
		return new \WP_Error(
			'multiple_form_blocks',
			__( 'Only a form with one jetpack/contact-form block can change here. Keep a single form block in content, or change this form in the block editor.', 'jetpack-forms' ),
			array( 'status' => 400 )
		);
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
		self::collect_field_blocks( $blocks, $fields );
		return $fields;
	}

	/**
	 * Recursively walk parsed blocks and append field definitions to `$fields`.
	 *
	 * Field blocks are not recursed into — their inner blocks are layout
	 * sub-blocks (`jetpack/label`, `jetpack/input`), not nested fields.
	 * Non-field containers (columns, groups, the contact-form block itself)
	 * are recursed so fields nested inside them still get picked up.
	 * Only fields the form submits count.
	 *
	 * @param array $blocks  Parsed blocks.
	 * @param array $fields  Reference to the fields array being built.
	 * @param bool  $in_form Whether `$blocks` sit inside a jetpack/contact-form block.
	 */
	private static function collect_field_blocks( array $blocks, array &$fields, bool $in_form = false ): void {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? '';

			if ( strpos( $name, 'jetpack/field-' ) === 0 ) {
				if ( $in_form && ! Contact_Form_Block::is_field_hidden_everywhere( $block ) ) {
					$fields[] = self::summarize_field_block( $block );
				}
				continue;
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect_field_blocks( $block['innerBlocks'], $fields, $in_form || 'jetpack/contact-form' === $name );
			}
		}
	}

	/**
	 * Project a single `jetpack/field-*` block into the compact field shape.
	 *
	 * Consent and hidden fields carry no label, so `label` can be an empty string.
	 *
	 * @param array $block Parsed block array.
	 * @return array Field summary.
	 */
	private static function summarize_field_block( array $block ): array {
		$attrs       = $block['attrs'] ?? array();
		$inner_attrs = self::collect_inner_attrs( $block['innerBlocks'] ?? array() );
		$label_attrs = $inner_attrs['jetpack/label'] ?? array();
		$input_attrs = $inner_attrs['jetpack/input'] ?? array();

		$field = array(
			'label'    => (string) ( $label_attrs['label'] ?? $attrs['label'] ?? '' ),
			'type'     => str_replace( 'jetpack/field-', '', (string) ( $block['blockName'] ?? '' ) ),
			'required' => ! empty( $attrs['required'] ),
		);

		if ( ! empty( $attrs['options'] ) ) {
			$field['options'] = $attrs['options'];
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
	 * Names of fields in `$fields` with no match in `$others`, matching on type and label and counting duplicates.
	 *
	 * A field with no label is named by its type, so a consent or hidden field is still readable.
	 *
	 * @param array $fields Fields from extract_fields().
	 * @param array $others Fields to match against.
	 * @return string[]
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
	 * Build a `block_name => attrs` lookup from the field's direct children.
	 *
	 * @param array $inner_blocks Direct children of a field block.
	 * @return array
	 */
	private static function collect_inner_attrs( array $inner_blocks ): array {
		$out = array();
		foreach ( $inner_blocks as $child ) {
			$name = $child['blockName'] ?? '';
			if ( '' !== $name && ! isset( $out[ $name ] ) ) {
				$out[ $name ] = $child['attrs'] ?? array();
			}
		}
		return $out;
	}
}
