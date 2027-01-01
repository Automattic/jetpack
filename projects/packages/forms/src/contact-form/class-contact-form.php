<?php
/**
 * Contact_Form class.
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\Jetpack\Forms\ContactForm;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Forms\Dashboard\Dashboard as Forms_Dashboard;
use Automattic\Jetpack\Forms\Jetpack_Forms;
use Automattic\Jetpack\JWT;
use Automattic\Jetpack\Sync\Settings;
use PHPMailer\PHPMailer\PHPMailer;
use WP_Block;
use WP_Error;
use WP_Post;

// Load the Form_Submission_Error class.
require_once __DIR__ . '/class-form-submission-error.php';

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Class for the contact-form shortcode.
 * Parses shortcode to output the contact form as HTML
 * Sends email and stores the contact form response (a.k.a. "feedback")
 */
class Contact_Form extends Contact_Form_Shortcode {

	/**
	 * The shortcode name.
	 *
	 * @var string
	 */
	public $shortcode_name = 'contact-form';

	/**
	 * The custom post type for forms.
	 *
	 * @var string
	 */
	const POST_TYPE = 'jetpack_form';

	/**
	 * Meta key for the source post ID.
	 *
	 * @var string
	 */
	const SOURCE_META_KEY = '_jetpack_forms_source_post_id';

	/**
	 * Cipher name stored in tokens encrypted with sodium secretbox.
	 *
	 * @var string
	 */
	const SODIUM_CIPHER = 'sodium-secretbox';

	/**
	 *
	 * Stores form submission errors.
	 *
	 * @var WP_Error
	 */
	public $errors;

	/**
	 * The SHA1 hash of the attributes that comprise the form.
	 *
	 * @var string
	 */
	public $hash;

	/**
	 * The most recent (inclusive) contact-form shortcode processed.
	 *
	 * @var Contact_Form|null
	 */
	public static $last;

	/**
	 * Form we are currently looking at. If processed, will become $last
	 *
	 * @var Contact_Form|null
	 */
	public static $current_form;

	/**
	 * Whether a form's content is being parsed right now, used to detect a nested [contact-form].
	 *
	 * @var bool
	 */
	private static $is_building_form = false;

	/**
	 * All found forms, indexed by hash.
	 *
	 * @var array
	 */
	public static $forms = array();

	/**
	 * The context for the forms, indexed by context.
	 * This is used to keep track of how many forms are in a specific context.
	 *
	 * @var array
	 */
	public static $forms_context = array();

	/**
	 * Array of WP_Error objects that are keyed by form id.
	 *
	 * @var array
	 */
	public static $static_errors = array();

	/**
	 * Messages for failed submissions, keyed by form ID. Separate from the validation errors so they never fail validation.
	 *
	 * @var string[]
	 */
	private static $submission_errors = array();

	/**
	 * Whether a rendered form showed its submission error.
	 *
	 * @var bool
	 */
	private static $submission_error_shown = false;

	/**
	 * Whether to print the grunion.css style when processing the contact-form shortcode
	 *
	 * @var bool
	 */
	public static $style = false;

	/**
	 * When printing the submit button, what tags are allowed
	 *
	 * @var array
	 */
	public static $allowed_html_tags_for_submit_button = array( 'br' => array() );

	/**
	 * Whether to enable response without reloading the page.
	 *
	 * @var bool
	 */
	public $is_response_without_reload_enabled = true;

	/**
	 * The current post object for this form.
	 *
	 * @var WP_Post|null
	 */
	public $current_post;

	/**
	 * Whether the form has a verified JWT token.
	 *
	 * @var bool
	 */
	public $has_verified_jwt = false;

	/**
	 * Whether the form's source came from the submitted request rather than its signed JWT.
	 *
	 * @var bool
	 */
	public $has_unsigned_source = false;

	/**
	 * Whether the current submission originated from an authenticated form preview.
	 *
	 * When true, the resulting feedback is marked as a test submission — Akismet
	 * is skipped, the notification email is annotated, and the response is
	 * excluded from the default CSV export.
	 *
	 * @var bool
	 */
	private $is_preview_submission = false;

	/**
	 * The source of the feedback entry.
	 *
	 * @var Feedback_Source
	 */
	private $source;

	/**
	 * Cached map of field id to conditional-logic visibility for this submission.
	 *
	 * Null until resolved. Shared by validation and storage so the two cannot disagree.
	 *
	 * @var array|null
	 */
	private $resolved_field_visibility = null;

	/**
	 * The reference ID for the contact form.
	 *
	 * @var int|null
	 */
	private static $ref_id = null;

	/**
	 * Seen reference IDs for the contact form.
	 *
	 * @var array
	 */
	private static $seen_ref = array();

	/**
	 * Set the reference ID for the contact form.
	 *
	 * @param int $ref_id The reference ID.
	 */
	public static function set_ref_id( $ref_id ) {
		self::$ref_id              = $ref_id;
		self::$seen_ref[ $ref_id ] = true;
	}

	/**
	 * Clear the reference ID for the contact form.
	 *
	 * @param int $ref_id The reference ID to clear.
	 */
	public static function clear_ref_id( $ref_id ) {
		self::$ref_id              = null;
		self::$seen_ref[ $ref_id ] = false;
	}

	/**
	 * Get the reference ID for the contact form.
	 *
	 * @return int|null The reference ID.
	 */
	public static function get_ref_id() {
		return self::$ref_id;
	}

	/**
	 * Check if the reference ID has been seen for the contact form.
	 *
	 * @param int $ref_id The reference ID.
	 * @return bool True if the reference ID has been seen, false otherwise.
	 */
	public static function has_seen( $ref_id ) {
		return isset( self::$seen_ref[ $ref_id ] ) && self::$seen_ref[ $ref_id ];
	}

	/**
	 * Reset the seen reference IDs for the contact form.
	 */
	public static function reset_seen_refs() {
		self::$seen_ref = array();
		self::$ref_id   = null;
	}

	/**
	 * Render a synced form by reference ID.
	 *
	 * This handles loading a form from a jetpack_form post and rendering it.
	 * Used by both the shortcode [contact-form ref="123"] and the block.
	 *
	 * @param int $ref_id The jetpack_form post ID.
	 * @return string Rendered form HTML.
	 */
	public static function render_synced_form( $ref_id ) {
		// Circular reference prevention.
		if ( self::has_seen( $ref_id ) ) {
			return '';
		}

		// Load the jetpack_form post.
		$synced_form = get_post( $ref_id );

		// Validate post.
		if ( ! $synced_form || self::POST_TYPE !== $synced_form->post_type ) {
			return '';
		}

		$status = $synced_form->post_status;

		// Trashed forms are always hidden.
		if ( 'trash' === $status ) {
			return '';
		}

		// Published forms render normally for everyone.
		if ( 'publish' === $status ) {
			return self::render_synced_form_content( $ref_id, $synced_form );
		}

		// For non-published statuses (draft, pending, future, private), only show preview to users who can edit the form.
		if ( ! current_user_can( 'edit_post', $ref_id ) ) {
			return '';
		}

		// Render the form with a status notice for editors.
		$notice       = self::render_frontend_status_notice( $synced_form );
		$form_content = self::render_synced_form_content( $ref_id, $synced_form );

		return $notice . $form_content;
	}

	/**
	 * Render the actual form content for a synced form.
	 *
	 * @param int      $ref_id The jetpack_form post ID.
	 * @param \WP_Post $synced_form The synced form post object.
	 * @return string Rendered form HTML.
	 */
	private static function render_synced_form_content( $ref_id, $synced_form ) {
		if ( $ref_id === self::get_ref_id() ) {
			return '';
		}
		// Mark as seen for circular reference prevention.
		self::set_ref_id( $ref_id );
		$output = '';
		try {
			// Parse and render blocks from post_content.
			$blocks = parse_blocks( $synced_form->post_content );
			foreach ( $blocks as $block ) {
				$output .= render_block( $block );
			}
		} finally {
			// Clean up.
			self::clear_ref_id( $ref_id );
		}
		return $output;
	}

	/**
	 * Render a frontend status notice for non-published forms.
	 *
	 * @param \WP_Post $synced_form The synced form post object.
	 * @return string Notice HTML.
	 */
	private static function render_frontend_status_notice( $synced_form ) {
		$status = $synced_form->post_status;

		if ( 'publish' === $status || 'private' === $status ) {
			return '';
		}

		$status_config = array(
			'draft'   => array(
				'type'    => 'warning',
				'message' => __( 'This form is a draft and is only visible to you. Publish it to make it visible to site visitors.', 'jetpack-forms' ),
			),
			'pending' => array(
				'type'    => 'warning',
				'message' => __( 'This form is pending review and is only visible to you. It will be visible to site visitors once approved and published.', 'jetpack-forms' ),
			),
			'future'  => array(
				'type'    => 'info',
				'message' => sprintf(
					/* translators: %s: scheduled publish date */
					__( 'This form is scheduled for %s and is only visible to you until then.', 'jetpack-forms' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), get_post_time( 'U', true, $synced_form ) )
				),
			),
		);

		if ( ! isset( $status_config[ $status ] ) ) {
			return '';
		}

		wp_enqueue_style( 'jetpack-form-status-notice' );

		$config     = $status_config[ $status ];
		$type_class = 'info' === $config['type'] ? 'jetpack-form-status-notice--info' : 'jetpack-form-status-notice--warning';
		$edit_url   = get_edit_post_link( $synced_form->ID, 'raw' );
		$edit_link  = $edit_url ? sprintf(
			' <a href="%s" class="jetpack-form-status-notice__edit-link">%s</a>',
			esc_url( $edit_url ),
			esc_html__( 'Edit form', 'jetpack-forms' )
		) : '';

		return sprintf(
			'<div class="jetpack-form-status-notice %s"><p>%s%s</p></div>',
			esc_attr( $type_class ),
			esc_html( $config['message'] ),
			$edit_link
		);
	}

	/**
	 * Determine whether a form is configured to collect its responses anywhere.
	 *
	 * A form "collects responses" when submissions are delivered to at least one
	 * destination: emailed to a recipient, saved to the responses dashboard, or
	 * routed to an active data integration. When all three are off, submissions
	 * are silently dropped.
	 *
	 * This must run on the RAW block attributes (as authored), not the values
	 * merged with Contact_Form's runtime defaults — e.g. `jetpackCRM` defaults to
	 * `true` at render time but is only "on" when explicitly enabled on the form.
	 *
	 * Keep this in sync with the JS helper `isCollectingResponses()` in
	 * blocks/contact-form/util/is-collecting-responses.ts.
	 *
	 * @since 7.23.0
	 *
	 * @param mixed $attributes Raw contact-form block attributes. Non-arrays are
	 *                          treated as collecting (no warning).
	 * @return bool True when the form has at least one response destination.
	 */
	public static function is_collecting_responses( $attributes ) {
		if ( ! is_array( $attributes ) ) {
			return true;
		}

		// Email destination: on by default. A blank or invalid recipient is not a
		// dead end — submissions fall back to the site admin email at send time —
		// so email being on always counts as a real destination.
		$email_active = self::attribute_is_truthy( $attributes, 'emailNotifications', true );

		// Saving to the responses dashboard: on by default.
		$saving_active = self::attribute_is_truthy( $attributes, 'saveResponses', true );

		// Integrations that actually persist or route the submission. Akismet
		// (spam filtering) and Google Drive (exports already-saved responses) are
		// intentionally excluded — neither is an independent destination.
		//
		// Webhooks (`postToUrl`/`webhooks`) are also excluded: they only fire when
		// the form author has `manage_options` (see
		// Jetpack_Forms::should_honor_content_destinations()), so whether they're a
		// real destination depends on author capability, not the attributes alone.
		// This shared helper is intentionally context-free so PHP and JS agree, so
		// counting them here would wrongly silence the warning for editor-authored
		// forms whose webhook never runs.
		$integration_active = self::attribute_is_truthy( $attributes, 'jetpackCRM', false )
			|| ! empty( $attributes['mailpoet']['enabledForForm'] )
			|| ! empty( $attributes['hostingerReach']['enabledForForm'] )
			|| (
				! empty( $attributes['salesforceData']['sendToSalesforce'] )
				&& ! empty( $attributes['salesforceData']['organizationId'] )
			);

		return $email_active || $saving_active || $integration_active;
	}

	/**
	 * Normalize a possibly-boolean-or-string block attribute to a boolean.
	 *
	 * Toggle attributes arrive as JS booleans from the editor but are persisted
	 * as `'yes'`/`'no'` strings in some contexts, so both forms must be handled.
	 *
	 * @since 7.23.0
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $key        Attribute name.
	 * @param bool   $default    Value to use when the attribute is absent.
	 * @return bool
	 */
	private static function attribute_is_truthy( $attributes, $key, $default ) {
		if ( ! array_key_exists( $key, $attributes ) ) {
			return $default;
		}

		$value = $attributes[ $key ];

		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return ! in_array( strtolower( trim( $value ) ), array( '', 'no', 'false', '0' ), true );
		}

		return (bool) $value;
	}

	/**
	 * Render an admin-only notice when a form isn't collecting responses.
	 *
	 * Shown on the live front-end form and in form previews, but only to users
	 * who can manage forms (`edit_pages`) — never to visitors.
	 *
	 * @since 7.23.0
	 *
	 * @param array $attributes Raw contact-form block attributes.
	 * @return string Notice HTML, or an empty string.
	 */
	private static function render_not_collecting_notice( $attributes ) {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return '';
		}

		if ( self::is_collecting_responses( $attributes ) ) {
			return '';
		}

		wp_enqueue_style( 'jetpack-form-status-notice' );

		return sprintf(
			'<div class="jetpack-form-status-notice jetpack-form-status-notice--warning jetpack-form-not-collecting-notice"><p>%s</p></div>',
			esc_html__( 'Only you can see this. This form isn’t collecting responses. Turn on email notifications or response storage in form settings.', 'jetpack-forms' )
		);
	}

	/**
	 * Construction function.
	 *
	 * @param array  $attributes - the attributes.
	 * @param string $content - the content.
	 * @param bool   $set_id - whether to set the ID for the form.
	 */
	public function __construct( $attributes, $content = null, $set_id = true ) {
		global $post, $page;

		// AJAX requests don't have a post object, so we need to get the post object from the $_POST['contact-form-id']
		$this->current_post = $post;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification happens in process_form_submission() for logged-in users
		if ( ! $this->current_post && isset( $_POST['contact-form-id'] ) ) {
			$contact_form_id    = sanitize_text_field( wp_unslash( $_POST['contact-form-id'] ) );
			$this->current_post = get_post( $contact_form_id );
		}
		// phpcs:enable

		$this->is_response_without_reload_enabled = apply_filters( 'jetpack_forms_enable_ajax_submission', true );

		// Initialize the source before setting defaults
		if ( ! $this->source ) {
			$attributes   = is_array( $attributes ) ? $attributes : array();
			$this->source = Feedback_Source::get_current( $attributes );
		}

		// Set up the default subject and recipient for this form.
		$post_author_id  = self::get_post_property( $this->current_post, 'post_author' );
		$default_to      = self::get_default_to( $post_author_id, $this->source );
		$default_subject = self::get_default_subject( $attributes, $this->current_post );

		if ( ! isset( $attributes ) || ! is_array( $attributes ) ) {
			$attributes = array();
		}

		if ( $set_id ) {
			$page_number      = is_numeric( $page ) ? intval( $page ) : 1;
			$attributes['id'] = self::compute_id( $attributes, $this->current_post, $page_number );
		}
		$this->hash = sha1(
			wp_json_encode(
				$attributes,
				0 // phpcs:ignore Jetpack.Functions.JsonEncodeFlags.ZeroFound -- No `json_encode()` flags because we don't want to disrupt the current hash index.
			)
		);

		if ( $set_id ) {
			self::$forms[ $this->hash ] = $this; // This increments the form count.
			self::increment_form_context_count( $attributes, $this->current_post );
		}

		// Keep reference to $this for parsing form fields.
		self::$current_form = $this;

		$this->defaults = array(
			'to'                     => $default_to,
			'subject'                => $default_subject,
			'show_subject'           => 'no', // only used in back-compat mode
			'widget'                 => 0,    // Not exposed to the user. Works with Contact_Form_Plugin::widget_atts()
			'block_template'         => null, // Not exposed to the user. Works with template_loader
			'block_template_part'    => null, // Not exposed to the user. Works with Contact_Form::parse()
			'id'                     => null, // Not exposed to the user. Set above.
			'ref'                    => null, // Not exposed to the user. Set above if applicable.
			'submit_button_text'     => __( 'Submit', 'jetpack-forms' ),
			// These attributes come from the block editor, so use camel case instead of snake case.
			'customThankyou'         => '', // Whether to show a custom thankyou response after submitting a form. '' for no, 'noSummary' to disable the summary, 'message' for a custom message, 'redirect' to redirect to a new URL. Deprecated.
			'customThankyouHeading'  => self::get_default_thank_you_heading(), // The text to show above customThankyouMessage.
			'customThankyouMessage'  => '', // The message to show when customThankyou is set to 'message'.
			'customThankyouRedirect' => '', // The URL to redirect to when confirmationType is set to 'redirect'.
			'confirmationType'       => 'text', // The type of confirmation to show after submitting a form. 'text' for a text message, 'redirect' for a redirect link.
			'jetpackCRM'             => true, // Whether Jetpack CRM should store the form submission.
			'mailpoet'               => null,
			'hostingerReach'         => null,
			'className'              => null,
			'postToUrl'              => null,
			'salesforceData'         => null,
			'hiddenFields'           => null,
			'stepTransition'         => 'fade-slide', // The transition style for multi-step forms. Options: none, fade, slide, fade-slide
			'saveResponses'          => 'yes',
			'emailNotifications'     => 'yes',
			'notificationRecipients' => array(), // Array of user IDs who should receive form response notifications.
			'webhooks'               => array(), // Array of webhooks to send the form data to.
			'disableGoBack'          => $attributes['disableGoBack'] ?? false,
			'disableSummary'         => $attributes['disableSummary'] ?? false,
			'formTitle'              => $attributes['formTitle'] ?? '',
		);

		$nested_attributes = $this->get_nested_form_attributes( $content, $attributes );
		$attributes        = array_merge( shortcode_atts( $this->defaults, $attributes, 'contact-form' ), $nested_attributes );

		// Transform boolean saveResponses to string for backend compatibility
		if ( isset( $attributes['saveResponses'] ) && is_bool( $attributes['saveResponses'] ) ) {
			$attributes['saveResponses'] = $attributes['saveResponses'] ? 'yes' : 'no';
		}

		// Transform boolean emailNotifications to string for backend compatibility
		if ( isset( $attributes['emailNotifications'] ) && is_bool( $attributes['emailNotifications'] ) ) {
			$attributes['emailNotifications'] = $attributes['emailNotifications'] ? 'yes' : 'no';
		}

		// We only enable the contact-field shortcode temporarily while processing the contact-form shortcode.
		Contact_Form_Plugin::$using_contact_form_field = true;

		self::$is_building_form = true;
		parent::__construct( $attributes, $content );
		self::$is_building_form = false;

		// There were no fields in the contact form. The form was probably just [contact-form /]. Build a default form.
		if ( empty( $this->fields ) ) {
			$default_form = '';
			foreach ( self::get_default_fields( 'yes' === strtolower( (string) $this->get_attribute( 'show_subject' ) ) ) as $field ) {
				$default_form .= '[contact-field label="' . $field['label'] . '" type="' . $field['type'] . '"' . ( $field['required'] ? ' required="true"' : '' ) . ' /]';
			}
			$this->parse_content( $default_form );
		}

		// $this->body and $this->fields have been setup.  We no longer need the contact-field shortcode.
		Contact_Form_Plugin::$using_contact_form_field = false;

		$this->apply_initial_field_visibility();
	}

	/**
	 * Attributes from [contact-form] shortcodes nested in this form's content that the form did not set itself.
	 *
	 * Resolved before fields are built, since fields read form attributes such as `subject` as they render.
	 *
	 * @param string|array|null $content             The form's inner content.
	 * @param array             $explicit_attributes Attributes this form was given, before defaults were applied.
	 * @return array
	 */
	private function get_nested_form_attributes( $content, $explicit_attributes ) {
		if ( ! is_string( $content ) || ! preg_match_all( '/' . get_shortcode_regex( array( 'contact-form' ) ) . '/s', $content, $matches, PREG_SET_ORDER ) ) {
			return array();
		}

		$nested_attributes = array();
		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[3] );
			// Skip escaped [[contact-form]], which renders as literal text.
			if ( ( '[' !== $match[1] || ']' !== $match[6] ) && is_array( $attributes ) ) {
				$nested_attributes += $attributes;
			}
		}

		$internal_attributes = array_flip( array( 'id', 'ref', 'widget', 'block_template', 'block_template_part' ) );
		return array_diff_key(
			array_intersect_key( $nested_attributes, $this->defaults ),
			$explicit_attributes,
			$internal_attributes
		);
	}

	/**
	 * Whether the current request is submitting this form.
	 *
	 * Normal submissions are identified by their action, ID, and hash. JWT submissions omit
	 * the action, but the plugin validates their token before constructing and validating the
	 * form, so the matching ID and hash identify the submitted form here.
	 *
	 * @return bool
	 */
	public function is_current_submission() {
		if ( ! isset( $_POST['contact-form-id'] ) || ! isset( $_POST['contact-form-hash'] ) || ! is_string( $_POST['contact-form-hash'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- no site changes.
			return false;
		}

		$form_id   = sanitize_text_field( wp_unslash( $_POST['contact-form-id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- no site changes.
		$form_hash = sanitize_text_field( wp_unslash( $_POST['contact-form-hash'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- no site changes.

		if ( (string) $this->get_attribute( 'id' ) !== $form_id || ! hash_equals( $this->hash, $form_hash ) ) {
			return false;
		}

		if ( isset( $_POST['jetpack_contact_form_jwt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- JWT validation happens before form validation.
			return true;
		}

		return isset( $_POST['action'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- no site changes.
			&& 'grunion-contact-form' === sanitize_text_field( wp_unslash( $_POST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- no site changes.
	}

	/**
	 * Mark conditionally hidden fields as hidden in the rendered markup.
	 *
	 * Without this the server sends every field visible and the browser hides them once the
	 * interactivity store hydrates, so the visitor sees the hidden fields flash on screen
	 * first. The class applied here is the same one the client toggles, so the first paint
	 * already matches what the client will compute and nothing moves.
	 *
	 * This runs after the whole form is parsed. It cannot happen while fields render: they
	 * are parsed one at a time, so a rule referring to a field further down the form would be
	 * resolved against a form that does not exist yet.
	 *
	 * Public so it can be exercised directly; it is idempotent and safe to call again.
	 *
	 * @return void
	 */
	public function apply_initial_field_visibility() {
		if ( empty( $this->body ) || ! $this->conditional_logic_applies() ) {
			return;
		}

		// Deliberately not get_resolved_field_visibility(): that caches for the submission, and
		// this runs while the form is still being built. Seeding the cache here would hand a
		// render-time answer to validation and storage later on.
		$visibility = $this->compute_field_visibility();
		$hidden     = array();

		foreach ( $visibility as $field_id => $is_visible ) {
			if ( false === $is_visible ) {
				$hidden[ $field_id ] = true;
			}
		}

		if ( empty( $hidden ) ) {
			return;
		}

		$processor = new \WP_HTML_Tag_Processor( $this->body );

		// Matches the element the runtime hides, which is not always the one carrying
		// data-jp-field-id: an inset label puts the width class on an outer wrapper, and
		// hiding the inner div there leaves the wrapper holding its slot in the row.
		while ( $processor->next_tag( array( 'tag_name' => 'DIV' ) ) ) {
			$field_id = $processor->get_attribute( 'data-jp-visibility-root' );

			if ( null !== $field_id && isset( $hidden[ $field_id ] ) ) {
				$processor->add_class( 'jetpack-field--conditionally-hidden' );
			}
		}

		$this->body = $processor->get_updated_html();
	}
	/**
	 * Get the instance of the contact form from a JWT token.
	 *
	 * @param string $jwt_token The JWT token.
	 * @param bool   $throw_exception Whether to throw an exception if the JWT token is invalid or cannot be decoded.
	 *
	 * @return Contact_Form|null The contact form instance, or null if decoding fails and $throw_exception is false.
	 * @throws \Exception If the JWT token is invalid or cannot be decoded and $throw_exception is true.
	 */
	public static function get_instance_from_jwt( $jwt_token, $throw_exception = false ) {
		$secret = self::get_secret();

		// Derive separate keys using HKDF for proper key separation and context binding
		$jwt_signing_key = hash_hkdf( 'sha256', $secret, 32, 'jetpack-forms-jwt-hmac-v2' );
		$encryption_key  = hash_hkdf( 'sha256', $secret, 32, 'jetpack-forms-aes-gcm-v2' );
		$sodium_key      = hash_hkdf( 'sha256', $secret, 32, 'jetpack-forms-secretbox-v2' );

		try {
			$data = JWT::decode( $jwt_token, $jwt_signing_key, array( 'HS256' ), true );
		} catch ( \Exception $e ) {
			try {
				// Retry to decode the token using the secret key instead of the derived key
				$data = JWT::decode( $jwt_token, $secret, array( 'HS256' ), true );
			} catch ( \Exception $e ) {
				// Re-throw with more context about the failure.
				if ( $throw_exception ) {
					/**
					 * Filter the failure to decode a JWT token for a contact form.
					 *
					 * @param null $value The value to return. Default null.
					 * @param string      $jwt_token The JWT token that failed to decode.
					 * @param \Exception  $e The exception that was thrown during decoding.
					 *
					 * @return Contact_Form|null The value to return.
					 */
					$filtered = apply_filters( 'jetpack_forms_jwt_decode_failure', null, $jwt_token, $e );
					if ( $filtered !== null ) {
						return $filtered;
					}
					throw new \Exception(
						sprintf(
							/* translators: %s is the original exception message */
							__( 'Failed to decode JWT token: %s', 'jetpack-forms' ),
							$e->getMessage()
						),
						0,
						$e
					);
				}
				return apply_filters( 'jetpack_forms_jwt_decode_failure', null, $jwt_token, $e );
			}
		}

		$version = isset( $data['version'] ) ? absint( $data['version'] ) : 1;

		if ( 2 === $version ) {
			if ( ! isset( $data['encrypted_attributes'] ) ) {
				throw new \Exception( 'Invalid JWT format - encrypted attributes required' );
			}

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Base64 decoding required for encrypted data
			$encrypted_blob = base64_decode( $data['encrypted_attributes'], true ); // Strict mode
			if ( $encrypted_blob === false ) {
				throw new \Exception( 'Invalid base64 encoding in encrypted data' );
			}

			// Determine which cipher was used (stored in JWT or default to GCM)
			$cipher = $data['cipher'] ?? 'aes-256-gcm';

			$decrypted = self::SODIUM_CIPHER === $cipher
				? self::sodium_decrypt( $encrypted_blob, $sodium_key )
				: self::openssl_decrypt_attributes( $encrypted_blob, $cipher, $encryption_key );

			if ( $decrypted === false ) {
				throw new \Exception( 'Decryption failed - invalid token' );
			}

			$decrypted_attributes = json_decode( $decrypted, true );
			if ( $decrypted_attributes === null ) {
				throw new \Exception( 'Invalid attributes format' );
			}

			// Reconstruct data with decrypted attributes and unencrypted fields
			$data['attributes'] = $decrypted_attributes;
			// content, hash, and source are already in $data (unencrypted)
		} elseif ( ! in_array( $version, array( 0, 1 ), true ) ) {
			throw new \Exception( 'Unsupported JWT version' );
		}

		$source              = $data['source'] ?? array();
		$has_unsigned_source = empty( $source );

		// Legacy tokens carry no source, so it is rebuilt from the unsigned posted form id.
		if ( $has_unsigned_source ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check done by caller process_form_submission()
			$source_post_id = ! empty( $_POST['contact-form-id'] ) && is_numeric( $_POST['contact-form-id'] ) ? absint( wp_unslash( $_POST['contact-form-id'] ) ) : 0;
			$post           = get_post( $source_post_id );

			if ( $post !== null && $source_post_id > 0 ) {
				// create a fallback source
				$source = array(
					'source_id'   => $post->ID,
					'entry_title' => html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'entry_page'  => 1,
					'source_type' => 'single',
					'request_url' => get_permalink( $post ),
				);
			}
		}

		$form                   = new self( $data['attributes'], $data['content'], empty( $data['attributes']['id'] ) );
		$form->source           = Feedback_Source::from_serialized( $source );
		$form->hash             = $data['hash'];
		$form->has_verified_jwt = true;

		$form->has_unsigned_source = $has_unsigned_source;

		return $form;
	}

	/**
	 * Set the source object for the contact form.
	 *
	 * @param Feedback_Source $source The source object.
	 *
	 * @return void
	 */
	public function set_source( $source ) {
		$this->source = $source;
	}

	/**
	 * Flag whether the current submission originated from an authenticated form preview.
	 *
	 * @param bool $is_preview_submission Whether the submission came from form preview.
	 * @return void
	 */
	public function set_is_preview_submission( $is_preview_submission ) {
		$this->is_preview_submission = (bool) $is_preview_submission;
	}

	/**
	 * Whether the current submission is a test submission coming from form preview.
	 *
	 * @return bool
	 */
	public function is_preview_submission() {
		return $this->is_preview_submission;
	}

	/**
	 * Get the context for the contact form based on the attributes and post.
	 *
	 * @param array        $attributes The attributes of the contact form.
	 * @param WP_Post|null $post The post object, if available.
	 *
	 * @return string The context for the contact form.
	 */
	public static function get_context( $attributes, $post = null ) {
		$context = 'jp-form';
		if ( ! empty( $attributes['widget'] ) && $attributes['widget'] ) {
			$context = 'widget-' . $attributes['widget'];
		} elseif ( ! empty( $attributes['block_template'] ) && $attributes['block_template'] ) {
			$context = 'block-template-' . sanitize_title( (string) $attributes['block_template'] );
		} elseif ( ! empty( $attributes['block_template_part'] ) && $attributes['block_template_part'] ) {
			$context = 'block-template-part-' . sanitize_title( (string) $attributes['block_template_part'] );
		} elseif ( $post instanceof WP_Post ) {
			$context = (string) $post->ID;
		}

		return $context;
	}

	/**
	 * Increment the count of forms for a specific context.
	 *
	 * @param array        $attributes The attributes of the contact form.
	 * @param WP_Post|null $post The post object, if available.
	 *
	 * @return void
	 */
	public static function increment_form_context_count( $attributes, $post ) {
		$context = self::get_context( $attributes, $post );
		if ( ! isset( self::$forms_context[ $context ] ) ) {
			self::$forms_context[ $context ] = 1;
			return;
		}
		self::$forms_context[ $context ] = self::get_forms_context_count( $context ) + 1;
	}

	/**
	 * Register the jetpack_form custom post type.
	 */
	public static function register_post_type() {

		$labels = array(
			'name'                     => __( 'Forms', 'jetpack-forms' ),
			'singular_name'            => __( 'Form', 'jetpack-forms' ),
			'add_new'                  => __( 'Add Form', 'jetpack-forms' ),
			'add_new_item'             => __( 'Add Form', 'jetpack-forms' ),
			'new_item'                 => __( 'New Form', 'jetpack-forms' ),
			'edit_item'                => __( 'Edit Block Form', 'jetpack-forms' ),
			'view_item'                => __( 'View Form', 'jetpack-forms' ),
			'view_items'               => __( 'View Forms', 'jetpack-forms' ),
			'all_items'                => __( 'All Forms', 'jetpack-forms' ),
			'search_items'             => __( 'Search Forms', 'jetpack-forms' ),
			'not_found'                => __( 'No forms found.', 'jetpack-forms' ),
			'not_found_in_trash'       => __( 'No forms found in Trash.', 'jetpack-forms' ),
			'filter_items_list'        => __( 'Filter forms list', 'jetpack-forms' ),
			'items_list_navigation'    => __( 'Forms list navigation', 'jetpack-forms' ),
			'items_list'               => __( 'Forms list', 'jetpack-forms' ),
			'item_published'           => __( 'Form published.', 'jetpack-forms' ),
			'item_published_privately' => __( 'Form published privately.', 'jetpack-forms' ),
			'item_reverted_to_draft'   => __( 'Form reverted to draft.', 'jetpack-forms' ),
			'item_scheduled'           => __( 'Form scheduled.', 'jetpack-forms' ),
			'item_updated'             => __( 'Form updated.', 'jetpack-forms' ),
		);

		$capabilities = array(
			// You need to be able to edit posts, in order to read blocks in their raw form.
			'read'                   => 'edit_posts',
			// You need to be able to publish posts, in order to create blocks.
			'create_posts'           => 'publish_posts',
			'edit_posts'             => 'edit_posts',
			'edit_published_posts'   => 'edit_published_posts',
			'delete_published_posts' => 'delete_published_posts',
			// Enables trashing draft posts as well.
			'delete_posts'           => 'delete_posts',
			'edit_others_posts'      => 'edit_others_posts',
			'delete_others_posts'    => 'delete_others_posts',
		);

		$args = array(
			'public'                => false,
			'show_ui'               => true, // not sure we need this.
			'show_in_menu'          => false,
			'rewrite'               => false,
			'query_var'             => false,
			'show_in_rest'          => true,
			'rest_base'             => 'jetpack-forms',
			'rest_controller_class' => 'Automattic\Jetpack\Forms\ContactForm\Jetpack_Form_Endpoint',
			'capability_type'       => 'post',
			'capabilities'          => $capabilities,
			'map_meta_cap'          => true,
			'labels'                => $labels,
			'hierarchical'          => false,
			'template'              => array( array( 'jetpack/contact-form' ) ),
			'supports'              => array(
				'title',
				'editor',
				'revisions',
				'author',
				'custom-fields',
			),
		);

		register_post_type( self::POST_TYPE, $args );

		// Register post meta for tracking the source post that created this form.
		register_post_meta(
			self::POST_TYPE,
			self::SOURCE_META_KEY,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/**
	 * Get the count of forms.
	 *
	 * @return int The count of forms.
	 */
	public static function get_forms_count() {
		return count( self::$forms );
	}

	/**
	 * Compute the ID for the contact form based on the attributes and post.
	 *
	 * @param array        $attributes The attributes of the contact form.
	 * @param WP_Post|null $post The post object, if available.
	 * @param int          $page_number The page number, if available.
	 *
	 * @return string The ID for the contact form.
	 */
	public static function compute_id( $attributes, $post = null, $page_number = 1 ) {

		$context = self::get_context( $attributes, $post );
		$id_part = array( $context );

		if ( self::get_forms_context_count( $context ) > 0 ) {
			$id_part[] = self::get_forms_context_count( $context );
		}

		$page_num = max( 1, intval( $page_number ) );
		if ( $page_num > 1 ) {
			$id_part[] = $page_num;
		}

		return implode( '-', $id_part );
	}

	/**
	 * Helper function to get the secret from the Tokens class.
	 *
	 * @return string The secret from the Tokens class, or a default secret if not available.
	 */
	private static function get_secret() {

		/**
		 * Filter the secret used for signing contact form JWT tokens.
		 *
		 * @param string $secret Passes a empty string by default so that we can fall back to other methods if the filter is not used.
		 *
		 * @return string The secret used for signing contact form JWT tokens.
		 */
		$secret = apply_filters( 'jetpack_forms_secret_jwt', '' );
		if ( is_string( $secret ) && ! empty( $secret ) ) {
			return $secret;
		}

		$token = ( new Tokens() )->get_access_token();

		if ( ! empty( $token->secret ) ) {
			return $token->secret;
		}

		$secret = get_option( 'jetpack_forms_secret_key', false );
		if ( empty( $secret ) ) {
			// Generate a fallback secret if we don't have one from Tokens.
			$secret = wp_generate_password( 64, true, true );
			update_option( 'jetpack_forms_secret_key', $secret );
		}

		return $secret;
	}

	/**
	 * Get the default thank you heading with conditional sparkle.
	 *
	 * Returns the new copy with sparkle emoji if translated, otherwise
	 * falls back to the old copy without sparkle.
	 *
	 * TEMPORARY: This method can be removed once the new copy has been translated.
	 * Replace the call with: __( 'Thank you for your response.', 'jetpack-forms' ) . ' ✨'
	 *
	 * @return string The translated heading.
	 */
	private static function get_default_thank_you_heading() {
		// English locales always get the new copy with sparkle.
		if ( str_starts_with( get_locale(), 'en' ) ) {
			return __( 'Thank you for your response.', 'jetpack-forms' ) . ' ✨';
		}

		// Check if new string has a translation by comparing with the original.
		$original   = 'Thank you for your response.';
		$translated = __( 'Thank you for your response.', 'jetpack-forms' );

		if ( $translated !== $original ) {
			return $translated . ' ✨';
		}

		// Fall back to old string without sparkle.
		return __( 'Your message has been sent', 'jetpack-forms' );
	}

	/**
	 * Helper function to get the attributes of the contact form.
	 *
	 * @return array The attributes of the contact form.
	 */
	public function get_attributes() {
		return $this->attributes;
	}

	/**
	 * Whether this server can encrypt form attributes, and so puts a token in every form it renders.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function can_issue_jwt() {
		return null !== self::encrypt_attributes( 'test' );
	}

	/**
	 * Get the JWT token for the contact form instance.
	 *
	 * @return string The JWT token, or an empty string when the attributes cannot be encrypted.
	 */
	public function get_jwt() {
		$jwt_signing_key = hash_hkdf( 'sha256', self::get_secret(), 32, 'jetpack-forms-jwt-hmac-v2' );

		$attributes   = $this->attributes;
		$this->source = Feedback_Source::get_current( $attributes );

		// Only encrypt the attributes field as it contains sensitive information
		// Content, hash, and source are not sensitive and can remain unencrypted
		$plaintext = wp_json_encode( $attributes, JSON_UNESCAPED_SLASHES );
		$encrypted = self::encrypt_attributes( $plaintext );

		// Without encryption no token is issued, and submissions rebuild the form on the server.
		if ( null === $encrypted ) {
			do_action( 'jetpack_forms_log', 'jwt_encryption_unavailable' );
			return '';
		}

		list( $cipher, $encrypted_blob ) = $encrypted;

		if ( self::SODIUM_CIPHER === $cipher ) {
			do_action( 'jetpack_forms_log', 'jwt_encrypted_with_sodium' );
		}

		return JWT::encode(
			array(
				'encrypted_attributes' => base64_encode( $encrypted_blob ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Base64 encoding required for encrypted data storage
				'content'              => $this->content,
				'hash'                 => $this->hash,
				'source'               => $this->source->serialize(),
				'version'              => 2,
				'cipher'               => $cipher, // Store which cipher was used
			),
			$jwt_signing_key
		);
	}

	/**
	 * Encrypt with OpenSSL, or with sodium where OpenSSL is unavailable.
	 *
	 * @param string $plaintext The data to encrypt.
	 * @return array{0: string, 1: string}|null The cipher and the encrypted blob, or null if this server cannot encrypt.
	 */
	private static function encrypt_attributes( $plaintext ) {
		$secret = self::get_secret();

		// Derive separate keys using HKDF for proper key separation and context binding
		return self::openssl_encrypt_attributes( $plaintext, hash_hkdf( 'sha256', $secret, 32, 'jetpack-forms-aes-gcm-v2' ) )
			?? self::sodium_encrypt( $plaintext, hash_hkdf( 'sha256', $secret, 32, 'jetpack-forms-secretbox-v2' ) );
	}

	/**
	 * Encrypt with AES-256-GCM, or AES-256-CBC where GCM is unavailable.
	 *
	 * @param string $plaintext The data to encrypt.
	 * @param string $key       The encryption key.
	 * @return array{0: string, 1: string}|null The cipher and the encrypted blob, or null if OpenSSL is missing or cannot encrypt.
	 */
	private static function openssl_encrypt_attributes( $plaintext, $key ) {
		if ( ! function_exists( 'openssl_get_cipher_methods' ) || ! function_exists( 'openssl_encrypt' ) ) {
			return null;
		}

		try {
			// Check cipher availability with fallback support
			$available_cipher_methods = openssl_get_cipher_methods();
			$cipher                   = null;
			$cipher_fallback          = null;
			$iv_length                = 12; // Default for GCM

			// Try to find AES-256-GCM first (case-insensitive search)
			foreach ( $available_cipher_methods as $method ) {
				if ( strtolower( $method ) === 'aes-256-gcm' ) {
					$cipher = $method; // Use the actual name with original casing
					// IV length already set to 12 (NIST recommended for AES-GCM)
					break;
				}
				// If AES-256-GCM not found, try fallback to AES-256-CBC
				if ( strtolower( $method ) === 'aes-256-cbc' ) {
					$cipher_fallback = $method; // Use the actual name with original casing
				}
			}

			// Use the fallback cipher if the primary cipher is not available.
			if ( $cipher === null && $cipher_fallback !== null ) {
				$cipher    = $cipher_fallback;
				$iv_length = 16; // 16-byte (128-bit) IV for AES-CBC
			}

			if ( null === $cipher ) {
				return null;
			}

			$iv        = random_bytes( $iv_length );
			$tag       = ''; // Will be populated by openssl_encrypt for GCM
			$encrypted = openssl_encrypt(
				$plaintext,
				$cipher,
				$key,
				OPENSSL_RAW_DATA, // Return raw binary data, not base64
				$iv,
				$tag
			);

			if ( $encrypted === false ) {
				do_action( 'jetpack_forms_log', 'jwt_encryption_failed', openssl_error_string() );
				return null;
			}

			// For GCM, include the authentication tag; for CBC, tag will be empty
			return array( $cipher, stripos( $cipher, 'GCM' ) !== false ? $iv . $tag . $encrypted : $iv . $encrypted );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Decrypt data produced by openssl_encrypt_attributes().
	 *
	 * @param string $encrypted_blob IV, GCM tag if any, then ciphertext.
	 * @param string $cipher         The cipher stored in the token.
	 * @param string $key            The encryption key.
	 * @return string|false The plaintext, or false on failure.
	 * @throws \Exception If the cipher is unavailable or the data is malformed.
	 */
	private static function openssl_decrypt_attributes( $encrypted_blob, $cipher, $key ) {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			throw new \Exception( 'OpenSSL is not available on this server' );
		}

		// Check if the cipher is available on this server
		$available_cipher_methods = array_map( 'strtolower', openssl_get_cipher_methods() );
		if ( ! in_array( strtolower( $cipher ), $available_cipher_methods, true ) ) {
			throw new \Exception( 'Required encryption cipher ' . $cipher . ' is not available on this server' );
		}

		// Determine IV and tag sizes based on cipher
		$is_gcm = stripos( $cipher, 'gcm' ) !== false;
		if ( $is_gcm ) {
			// GCM: 12-byte IV + 16-byte tag + ciphertext
			if ( strlen( $encrypted_blob ) < 29 ) { // 12 + 16 + at least 1 byte
				throw new \Exception( 'Invalid encrypted data format - too short for GCM' );
			}
			$iv        = substr( $encrypted_blob, 0, 12 );  // 12-byte IV (96-bit)
			$tag       = substr( $encrypted_blob, 12, 16 ); // 16-byte auth tag
			$encrypted = substr( $encrypted_blob, 28 );     // Remaining ciphertext
		} else {
			// CBC: 16-byte IV + ciphertext (no tag)
			if ( strlen( $encrypted_blob ) < 17 ) { // 16 + at least 1 byte
				throw new \Exception( 'Invalid encrypted data format - too short for CBC' );
			}
			$iv        = substr( $encrypted_blob, 0, 16 );  // 16-byte IV (128-bit)
			$tag       = null; // No tag for CBC
			$encrypted = substr( $encrypted_blob, 16 );     // Remaining ciphertext
		}

		return openssl_decrypt(
			$encrypted,
			$cipher,
			$key,
			OPENSSL_RAW_DATA, // Expect raw binary data
			$iv,
			$tag ?? ''
		);
	}

	/**
	 * Encrypt with sodium secretbox, for servers where OpenSSL cannot encrypt.
	 *
	 * @param string $plaintext The data to encrypt.
	 * @param string $key       The 32-byte sodium key.
	 * @return array{0: string, 1: string}|null The cipher and the nonce followed by ciphertext, or null if sodium is unusable.
	 */
	private static function sodium_encrypt( $plaintext, $key ) {
		try {
			$nonce     = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$encrypted = $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key );
			return array( self::SODIUM_CIPHER, $encrypted );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Decrypt data produced by sodium_encrypt().
	 *
	 * @param string $blob Nonce followed by ciphertext.
	 * @param string $key  The 32-byte sodium key.
	 * @return string|false The plaintext, or false on failure.
	 */
	private static function sodium_decrypt( $blob, $key ) {
		try {
			if ( strlen( $blob ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
				return false;
			}

			return sodium_crypto_secretbox_open( substr( $blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Get the current source obejct. That is relevent to the form and there current request.
	 *
	 * @return Feedback_Source Return the current feedback source object.
	 */
	public function get_source() {
		if ( ! $this->source ) {
			$attributes   = $this->attributes;
			$this->source = Feedback_Source::get_current( $attributes );
		}
		return $this->source;
	}

	/**
	 * Get the count of forms.
	 *
	 * @param string $context The context for which to get the count of forms.
	 *
	 * @return int The count of forms.
	 */
	public static function get_forms_context_count( $context ) {
		if ( ! isset( self::$forms_context[ $context ] ) ) {
			self::$forms_context[ $context ] = 0;
			return 0;
		}

		return self::$forms_context[ $context ];
	}

	/**
	 * Get the default recipient email address for the contact form.
	 *
	 * @param int|null             $post_author_id The ID of the post author. If provided, will return the author's email.
	 * @param Feedback_Source|null $source The source of the feedback entry. Optional, not used currently.
	 *
	 * @return string The default recipient email address.
	 */
	public static function get_default_to( $post_author_id = null, $source = null ) {
		// Get the default recipient email address.
		$default_to = get_option( 'admin_email' );
		// Check that the user has edit permissions for this blog and has an email address
		if ( ! $post_author_id ) {
			return $default_to;
		}

		// Check that source is of type Feedback_Source
		if ( ! $source instanceof Feedback_Source ) {
			return $default_to;
		}

		if ( absint( $source->get_id() ) === 0 ) {
			return $default_to;
		}

		$post = get_post( $source->get_id() );
		if ( ! $post ) {
			return $default_to;
		}

		return self::get_default_to_for_editor( $post );
	}

	/**
	 * Get the default recipient email address for the editor, together with the rule that produced it.
	 *
	 * The editor needs to explain why an address is being suggested, not merely what it is, so the
	 * resolution branch is returned alongside the address instead of being discarded.
	 *
	 * @param mixed|null $post Optional post data (object or array).
	 *
	 * @return array{to: string, source: string} The address, and its source: 'post_author' or 'site_admin'.
	 *
	 * @since 7.24.0
	 */
	public static function get_default_to_with_source( $post = null ) {
		$site_admin = array(
			'to'     => get_option( 'admin_email' ),
			'source' => 'site_admin',
		);

		if ( empty( $post ) ) {
			return $site_admin;
		}

		$post_author_id = self::get_post_property( $post, 'post_author' );
		$post_id        = self::get_post_property( $post, 'ID' );
		$post_author    = get_user( $post_author_id );

		// Check that the user has edit permissions for this blog and has an email address
		if ( empty( $post_author ) || empty( $post_author->user_email ) ) {
			return $site_admin;
		}

		// Check that the user is still a member of the blog.
		if ( ! is_user_member_of_blog( $post_author_id ) ) {
			return $site_admin;
		}

		// Check that the author can still edit the post or page.
		if ( user_can( $post_author_id, 'edit_post', $post_id ) ) {
			return array(
				'to'     => $post_author->user_email,
				'source' => 'post_author',
			);
		}

		return $site_admin;
	}

	/**
	 * Get the default recipient email address for the contact form based on post data.
	 *
	 * This is used when we load the post or page in the editor, and we don't have the post author ID directly.
	 *
	 * @param mixed|null $post Optional post data (object or array).
	 *
	 * @return string The default recipient email address.
	 */
	public static function get_default_to_for_editor( $post = null ) {
		$resolved = self::get_default_to_with_source( $post );

		return $resolved['to'];
	}

	/**
	 * Safely get a property from post data (object or array).
	 *
	 * @param mixed  $post_data Post data (object or array).
	 * @param string $property  Property name to get.
	 *
	 * @return mixed|null The property value or null if not found.
	 */
	public static function get_post_property( $post_data, $property ) {
		if ( ! $post_data ) {
			return null;
		}

		if ( is_object( $post_data ) && isset( $post_data->$property ) ) {
			return $post_data->$property;
		} elseif ( is_array( $post_data ) && isset( $post_data[ $property ] ) ) {
			return $post_data[ $property ];
		}

		return null;
	}

	/**
	 * Get the default subject for the contact form.
	 *
	 * @param array $attributes The attributes of the contact form.
	 * @param mixed $post_data Optional post data (object or array).
	 *
	 * @return string The default subject for the contact form.
	 */
	public static function get_default_subject( $attributes, $post_data = null ) {
		global $post;
		// Get the default subject for the contact form.
		$default_subject = '[' . get_option( 'blogname' ) . ']';

		// Get post title safely
		$post_title = self::get_post_property( $post_data, 'post_title' );

		if ( ! $post_title && $post ) {
			$post_title = self::get_post_property( $post, 'post_title' );
		}

		if ( $post_title ) {
			$default_subject = sprintf(
				// translators: the blog name and post title.
				_x( '%1$s %2$s', '%1$s = blog name, %2$s = post title', 'jetpack-forms' ),
				$default_subject,
				Contact_Form_Plugin::strip_tags( $post_title )
			);
		}

		if ( ! empty( $attributes['widget'] ) && $attributes['widget'] ) {
			// translators: '%1$s the blog name
			$default_subject = sprintf( _x( '%1$s Sidebar', '%1$s = blog name', 'jetpack-forms' ), $default_subject );
		}

		return $default_subject;
	}

	/**
	 * Store shortcode content for recall later
	 *  - used to recreate shortcode when user uses apply_shortcodes
	 *
	 * @deprecated 5.0.0
	 */
	public static function store_shortcode() {
		_deprecated_function( __METHOD__, '5.0.0', 'Contact_Form_Plugin::store_shortcode()' );
	}

	/**
	 * Toggle for printing the grunion.css stylesheet
	 *
	 * @param bool $style - the CSS style.
	 *
	 * @return bool
	 */
	public static function style( $style ) {
		$previous_style = self::$style;
		self::$style    = (bool) $style;
		return $previous_style;
	}

	/**
	 * Turn on printing of grunion.css stylesheet
	 *
	 * @see ::style()
	 *
	 * @return bool
	 */
	public static function style_on() {
		return self::style( true );
	}
	/**
	 * Adds a quick link to the admin bar for the contact form entries.
	 *
	 * @param \WP_Admin_Bar $admin_bar The admin bar object.
	 */
	public static function add_quick_link_to_admin_bar( \WP_Admin_Bar $admin_bar ) {

		if ( ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		$url = Forms_Dashboard::get_forms_admin_url();

		$icon = '<svg class="ab-icon" style="top: 2px; width: 20px; height: 20px; fill: currentColor;" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="m13 7.5 h 5 v 1.5 h -5 v -1.5z"/><path d="m13 15 h 5 v 1.5 h -5 v -1.5z"/><path d="m19.01,3H4.99c-1.1,0-1.99.89-1.99,1.99v14.02c0,1.1.89,1.99,1.99,1.99h14.02c1.1,0,1.99-.89,1.99-1.99V4.99c0-1.1-.89-1.99-1.99-1.99Zm.49,15.99c0,.28-.23.51-.51.51H5.01c-.28,0-.51-.23-.51-.51V5.01c0-.28.23-.51.51-.51h13.98c.28,0,.51.23.51.51v13.98Z"/><path d="m9.46,13h-1.92c-.85,0-1.54.69-1.54,1.54v1.92c0,.85.69,1.54,1.54,1.54h1.92c.85,0,1.54-.69,1.54-1.54v-1.92c0-.85-.69-1.54-1.54-1.54Zm.04,3.5h-2v-2h2v2Z"/><path d="m9.46,6h-1.92c-.85,0-1.54.69-1.54,1.54v1.92c0,.85.69,1.54,1.54,1.54h1.92c.85,0,1.54-.69,1.54-1.54v-1.92c0-.85-.69-1.54-1.54-1.54Zm.04,3.5h-2v-2h2v2Z"/></svg>';

		$admin_bar->add_menu(
			array(
				'id'     => 'jetpack-forms',
				'parent' => null,
				'group'  => null,
				'title'  => $icon . '<span class="ab-label">' . esc_html__( 'Form Responses', 'jetpack-forms' ) . '</span>',
				'href'   => $url,
				'meta'   => array(
					'title' => esc_attr__( 'View form responses from this page', 'jetpack-forms' ),
				),
			)
		);

		// The icon SVG fills with currentColor. On desktop it inherits the item's full-brightness text color, so
		// it renders brighter than the native admin bar icons -- core dims those to rgba(240,246,252,0.6) via
		// `.ab-icon::before` rules our SVG can't match. Fade it to 0.6 opacity to match, and restore full opacity
		// on hover/focus; using opacity (not a hardcoded color) keeps the hover state tracking the user's admin
		// color scheme accent, like the native icons. On mobile (<=782px) core instead dims the item's own text
		// color, which the SVG already inherits, so reset opacity to 1 there to avoid dimming the icon twice.
		//
		// The <=782px block also handles core hiding every non-allowlisted top-level item on mobile: re-show ours
		// and size the icon to the native touch target (52px box, centered 28px glyph). The `.ab-icon` sizing uses
		// !important because the SVG carries its desktop sizing in an inline style attribute that otherwise wins.
		echo '<style>' .
			'#wpadminbar #wp-admin-bar-jetpack-forms .ab-icon{opacity:0.6;}' .
			'#wpadminbar #wp-admin-bar-jetpack-forms:hover .ab-icon,' .
			'#wpadminbar #wp-admin-bar-jetpack-forms .ab-item:focus .ab-icon{opacity:1;}' .
			'@media screen and (max-width: 782px){' .
			'#wpadminbar li#wp-admin-bar-jetpack-forms{display:block;}' .
			'#wpadminbar li#wp-admin-bar-jetpack-forms>.ab-item{display:flex;align-items:center;justify-content:center;width:52px;padding:0;}' .
			'#wpadminbar li#wp-admin-bar-jetpack-forms .ab-icon{width:28px!important;height:28px!important;top:0!important;margin:0!important;opacity:1;}' .
			'}</style>';
	}

	/**
	 * The contact-form shortcode processor
	 *
	 * @param array       $attributes Key => Value pairs as parsed by shortcode_parse_atts().
	 * @param string|null $content The shortcode's inner content: [contact-form]$content[/contact-form].
	 * @param array       $context An array of context data for the form.
	 *
	 * @return string HTML for the concat form.
	 */
	public static function parse( $attributes, $content, $context = array() ) {
		global $post, $page, $multipage; // $page is used in the contact-form submission redirect
		if ( Settings::is_syncing() ) {
			return '';
		}

		// A form nested in another form's content would reset the outer form's state; merge its fields into the outer form instead.
		if ( self::$is_building_form ) {
			return $content === null ? '' : apply_shortcodes( $content );
		}

		// Handle ref attribute - load form from jetpack_form post
		if ( is_array( $attributes ) && isset( $attributes['ref'] ) ) {
			$ref_id = absint( $attributes['ref'] );
			if ( $ref_id > 0 ) {
				return self::render_synced_form( $ref_id );
			} else {
				return '';
			}
		}

		if ( isset( $GLOBALS['grunion_block_template_part_id'] ) ) {
			self::style_on();
			if ( is_array( $attributes ) ) {
				$attributes['block_template_part'] = $GLOBALS['grunion_block_template_part_id'];
			}
		}

		if ( is_singular() ) {
			add_action( 'admin_bar_menu', array( __CLASS__, 'add_quick_link_to_admin_bar' ), 100 ); // We use priority 100 so that the link that is added gets added after the "Edit Page" link.
		}
		$plugin               = Contact_Form_Plugin::init();
		$attributes['widget'] = $plugin->get_current_widget_context();
		// Create a new Contact_Form object (this class)
		if ( self::$ref_id ) {
			$attributes['ref'] = self::$ref_id;
		}

		$form = new Contact_Form( $attributes, $content );
		Contact_Form_Plugin::reset_step();

		$id = $form->get_attribute( 'id' );

		if ( ! $id ) { // something terrible has happened
			return '[contact-form]';
		}

		if ( is_feed() ) {
			return '[contact-form]';
		}

		self::$last = $form;

		// Enqueue the grunion.css stylesheet if self::$style allows it
		if ( self::$style && ( empty( $_REQUEST['action'] ) || $_REQUEST['action'] !== 'grunion_shortcode_to_json' ) ) {
			// Enqueue the style here instead of printing it, because if some other plugin has run the_post()+rewind_posts(),
			// (like VideoPress does), the style tag gets "printed" the first time and discarded, leaving the contact form unstyled.
			// when WordPress does the real loop.
			wp_enqueue_style( 'grunion.css' );
			wp_enqueue_script( 'accessible-form' );
		}

		$version = \JETPACK__VERSION;

		// Extra cache busting strategy for view.js, seems they are left out of cache clearing on deploys
		$asset_file = plugin_dir_path( __FILE__ ) . 'dist/modules/form/view.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : null;

		if ( $asset && isset( $asset['version'] ) ) {
			$version = $asset['version'];
		}

		$config = array(
			'error_types'     => array(
				'is_required'        => __( 'This field is required.', 'jetpack-forms' ),
				'invalid_form_empty' => __( 'The form you are trying to submit is empty.', 'jetpack-forms' ),
				'invalid_form'       => __( 'Please fill out the form correctly.', 'jetpack-forms' ),
				'network_error'      => __( 'Connection issue while submitting the form. Check that you are connected to the Internet and try again.', 'jetpack-forms' ),
			),
			'admin_ajax_url'  => admin_url( 'admin-ajax.php' ),
			// Translated here because the interactivity module is a script module with no
			// i18n dependency, and the string has to match what was rendered server-side.
			'unchecked_label' => __( 'No', 'jetpack-forms' ),
		);
		wp_interactivity_config( 'jetpack/form', $config );
		\wp_enqueue_script_module(
			'jp-forms-view',
			plugins_url( 'dist/modules/form/view.js', dirname( __DIR__ ) ),
			array( '@wordpress/interactivity' ),
			$version
		);

		$is_single_input_form = is_array( $form->fields ) && count( $form->fields ) === 1;
		$is_flex_layout       = isset( $attributes['layout']['type'] ) && $attributes['layout']['type'] === 'flex';
		$is_nowrap_layout     = isset( $attributes['layout']['flexWrap'] ) && $attributes['layout']['flexWrap'] === 'nowrap';
		$is_forced_horizontal = $is_flex_layout && $is_nowrap_layout
			&& ( ! isset( $attributes['layout']['orientation'] ) || $attributes['layout']['orientation'] === 'horizontal' );

		$extra_container_classes = array();
		if ( $is_forced_horizontal ) {
			$extra_container_classes[] = 'is-forced-horizontal-form';
		}
		if ( $is_single_input_form ) {
			$extra_container_classes[] = 'is-single-input-form';
		}
		$container_classes_string = self::get_block_container_classes( $attributes, $extra_container_classes );

		$is_reload_after_success = isset( $_GET['contact-form-id'] )
		&& (int) $_GET['contact-form-id'] === (int) self::$last->get_attribute( 'id' )
		&& isset( $_GET['contact-form-sent'] )
		&& isset( $_GET['contact-form-hash'] )
		&& is_string( $_GET['contact-form-hash'] )
		&& hash_equals( $form->hash, wp_unslash( $_GET['contact-form-hash'] ) );

		$feedback_id           = 0;
		$is_reload_nonce_valid = false;

		if ( $is_reload_after_success ) {
			$feedback_id           = (int) $_GET['contact-form-sent'];
			$is_reload_nonce_valid = isset( $_GET['_wpnonce'] )
				&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), "contact-form-sent-{$feedback_id}" );
		}

		$max_steps = 0;
		if ( preg_match_all( '/data-wp-context=[\'"]?{"step":(\d+)}[\'"]?/', $content, $matches ) ) {
			if ( ! empty( $matches[1] ) ) {
				$max_steps = max( array_map( 'intval', $matches[1] ) );
			}
		}

		$is_multistep = $max_steps > 0;
		$element_id   = 'jp-form-' . esc_attr( $form->hash );

		// Initial data used to render the success message when the page is reloaded after a successful submission
		// Don't show the feedback details unless the nonce matches
		$submission_data = null;

		if ( $is_reload_after_success && $is_reload_nonce_valid ) {
			$response = Feedback::get( (int) $_GET['contact-form-sent'] );

			if ( $response ) {
				$submission_data = $response->get_compiled_fields( 'web', 'collection' );
			}
		}

		$formatted_submission_data = $submission_data ? self::format_submission_data( $submission_data ) : array();
		$submission_success        = $form->is_response_without_reload_enabled && $is_reload_after_success;
		$has_custom_redirect       = $form->has_custom_redirect();
		$jwt                       = $form->get_jwt();

		$default_context = array(
			'formId'                  => $id,
			'formHash'                => $form->hash,
			'showErrors'              => $form->has_errors(), // We toggle this to true when we want to show the user errors right away.
			'errors'                  => array(), // This should be a associative array.
			'fields'                  => array(),
			'isMultiStep'             => $is_multistep, // Whether the form is a multistep form.
			// Without a token, block-template forms can only be rebuilt on a full-page submission.
			'useAjax'                 => $form->is_response_without_reload_enabled && ! $has_custom_redirect && '' !== $jwt,
			'submissionData'          => $submission_data,
			'formattedSubmissionData' => $formatted_submission_data,
			'submissionSuccess'       => $submission_success,
			'submissionError'         => null,
			'elementId'               => $element_id,
			'isSingleInputForm'       => $is_single_input_form,
			'isForcedHorizontal'      => $is_forced_horizontal,
			'conditionalLogic'        => $form->get_conditional_logic_context(),
		);

		if ( $is_multistep ) {
			$multistep_context = array(
				'currentStep' => isset( $_GET[ $id . '-step' ] ) ? absint( $_GET[ $id . '-step' ] ) : 1,
				'maxSteps'    => $max_steps,
				'direction'   => 'forward', // Default direction for animations
				'transition'  => $form->get_attribute( 'stepTransition' ) ? $form->get_attribute( 'stepTransition' ) : 'fade-slide', // Transition style for step animations
			);

			if ( ! is_array( $context ) ) {
				$context = array();
			}
			$context = array_merge( $context, $multistep_context );
		}

		$context = is_array( $context ) ? array_merge( $default_context, $context ) : $default_context;

		$r  = '';
		$r .= "<div data-test='contact-form'
			id='contact-form-" . esc_attr( $id ) . "'
			class='{$container_classes_string}'
			data-wp-interactive='jetpack/form' " . Util::escape_shortcode_brackets( wp_interactivity_data_wp_context( $context ) ) . "
			data-wp-on--focusin=\"actions.trackFirstInteraction\"
			data-wp-watch--scroll-to-wrapper=\"callbacks.scrollToWrapper\"
		>\n";

		if ( $form->is_response_without_reload_enabled ) {
			$r .= self::render_ajax_success_wrapper( $form, $submission_success, $formatted_submission_data );
		}

		$error_messages = $form->get_error_messages();
		if ( isset( self::$submission_errors[ $id ] ) ) {
			array_unshift( $error_messages, self::$submission_errors[ $id ] );
			self::$submission_error_shown = true;
		}

		if ( $error_messages ) {
			$r .= self::render_error_messages( $error_messages );
		}

		if ( $is_reload_after_success && $form->is_response_without_reload_enabled ) {
			$r .= '<noscript>';
			$r .= self::render_noscript_success_message( $is_reload_nonce_valid, $feedback_id, $form );
			$r .= '</noscript>';
		}

		if ( $is_reload_after_success && ! $form->is_response_without_reload_enabled ) {
			// The contact form was submitted.  Show the success message/results.
			$r .= self::render_noscript_success_message( $is_reload_nonce_valid, $feedback_id, $form );
		} else {
			// Nothing special - show the normal contact form
			if ( $form->get_attribute( 'widget' )
				|| $form->get_attribute( 'block_template' )
				|| $form->get_attribute( 'block_template_part' ) ) {
				// Submit form to the current URL
				$url = remove_query_arg( array( 'contact-form-id', 'contact-form-sent', 'action', '_wpnonce' ) );
			} else {
				// Submit form to the post permalink
				$url = get_permalink();
				if ( $multipage && $page ) {
					$url = add_query_arg( 'page', $page, $url );
				}
			}

			// For SSL/TLS page. See RFC 3986 Section 4.2
			$url = set_url_scheme( $url );

			// May eventually want to send this to admin-post.php...
			/**
			 * Filter the contact form action URL.
			 *
			 * @module contact-form
			 *
			 * @since 1.3.1
			 *
			 * @param string $contact_form_id Contact form post URL.
			 * @param $post $GLOBALS['post'] Post global variable.
			 * @param int $id Contact Form ID.
			 */
			$url                     = apply_filters( 'grunion_contact_form_form_action', $url, $GLOBALS['post'], $id, $page );
			$has_submit_button_block = str_contains( $content, 'wp-block-jetpack-button' ) || str_contains( $content, 'wp-block-button' );
			$form_classes            = 'contact-form commentsblock jetpack-contact-form__form';
			if ( $submission_success ) {
				$form_classes .= ' submission-success';
			}

			if ( isset( $attributes['layout'] ) ) {
				$form_classes .= ' has-jetpack-form-layout';
			} else {
				$form_classes .= ' has-no-jetpack-form-layout';
			}

			$post_title           = $post->post_title ?? '';
			$form_accessible_name = ! empty( $attributes['formTitle'] ) ? $attributes['formTitle'] : $post_title;
			$form_aria_label      = isset( $form_accessible_name ) && ! empty( $form_accessible_name ) ? 'aria-label="' . esc_attr( $form_accessible_name ) . '"' : '';

			$r .= "<form action='" . Util::escape_shortcode_brackets( esc_url( $url ) ) . "'
				id='" . $element_id . "'
				method='post'
				class='" . esc_attr( $form_classes ) . "' $form_aria_label
				data-wp-on--submit=\"actions.onFormSubmit\"
				data-wp-init=\"callbacks.markFormReady\"
				data-wp-on--reset=\"actions.onFormReset\"
				data-wp-class--submission-success=\"context.submissionSuccess\"
				data-wp-class--is-first-step=\"state.isFirstStep\"
				data-wp-class--is-last-step=\"state.isLastStep\"
				data-wp-class--is-ajax-form=\"context.useAjax\"
				novalidate >\n";

			if ( $is_multistep ) { // This makes the "enter" key work in multi-step forms as expected.
				$r .= '<input type="submit" style="display: none;" />';
			}
			if ( '' !== $jwt ) {
				$r .= "<input type='hidden' name='jetpack_contact_form_jwt' value='" . esc_attr( $jwt ) . "' />\n";
			}
			// Left empty on purpose: the view script fills this in on submit. An empty
			// value is stored as null so "never interacted with" stays distinguishable
			// from "filled out in under a second".
			$r .= "<input type='hidden' name='" . esc_attr( Feedback::FORM_FILL_DURATION_FIELD ) . "' value='' />\n";
			$r .= $form->body;

			if ( $is_multistep && str_contains( $r, '<div class="wp-block-jetpack-form-step-navigation__wrapper' ) ) {
				$r = preg_replace( '/<div class="wp-block-jetpack-form-step-navigation__wrapper/', self::render_error_wrapper() . ' <div class="wp-block-jetpack-form-step-navigation__wrapper', $r, 1 );
			} elseif ( $has_submit_button_block ) {
				$r = self::prepare_submit_button( $r );
				// Place the error wrapper before the FIRST button block only to avoid duplicates (e.g., navigation buttons in multistep forms).
				// Replace only the first occurrence of a wp-block-jetpack-button prepending it with the error wrapper.
				// Fallback with same strategy for new core button blocks.
				if ( $is_forced_horizontal || $is_single_input_form ) {
					// When user forced a horizontal layout, place the error wrapper
					// after the form body.
					$r .= self::render_error_wrapper( 'is-horizontal' );
				} else {
					// Place the error wrapper before the FIRST button block only to avoid duplicates (e.g., navigation buttons in multistep forms).
					// Replace only the first occurrence.
					$r = preg_replace( '/<div class="wp-block-jetpack-button/', self::render_error_wrapper() . ' <div class="wp-block-jetpack-button', $r, 1 );
					if ( str_contains( $r, 'wp-block-button' ) ) {
						$r = preg_replace( '/<div class="wp-block-button/', self::render_error_wrapper() . ' <div class="wp-block-button', $r, 1 );
					}
				}
			}

			// In new versions of the contact form block the button is an inner block
			// so the button does not need to be constructed server-side.
			if ( ! $has_submit_button_block ) {
				$r .= "\t<p class='contact-submit'>\n";

				$gutenberg_submit_button_classes = '';
				if ( ! empty( $attributes['submitButtonClasses'] ) ) {
					$gutenberg_submit_button_classes = ' ' . $attributes['submitButtonClasses'];
				}

				/**
				 * Filter the contact form submit button class attribute.
				 *
				 * @module contact-form
				 *
				 * @since 6.6.0
				 *
				 * @param string $class Additional CSS classes for button attribute.
				 */
				$submit_button_class = apply_filters( 'jetpack_contact_form_submit_button_class', 'pushbutton-wide' . $gutenberg_submit_button_classes );

				$submit_button_styles = '';
				if ( ! empty( $attributes['customBackgroundButtonColor'] ) ) {
					$submit_button_styles .= 'background-color: ' . $attributes['customBackgroundButtonColor'] . '; ';
				}
				if ( ! empty( $attributes['customTextButtonColor'] ) ) {
					$submit_button_styles .= 'color: ' . $attributes['customTextButtonColor'] . ';';
				}
				if ( ! empty( $attributes['submitButtonText'] ) ) {
					$submit_button_text = $attributes['submitButtonText'];
				} else {
					$submit_button_text = $form->get_attribute( 'submit_button_text' );
				}

				$r .= self::render_error_wrapper();
				$r .= "\t\t<button type='submit' class='" . esc_attr( $submit_button_class ) . "'";
				if ( ! empty( $submit_button_styles ) ) {
					$r .= " style='" . esc_attr( $submit_button_styles ) . "'";
				}
				$r .= '>';
				$r .= wp_kses(
					$submit_button_text,
					self::$allowed_html_tags_for_submit_button
				) . '</button>';
			}

			if ( is_user_logged_in() ) {
				$r .= "\t\t" . Util::escape_shortcode_brackets( wp_nonce_field( 'contact-form_' . $id, '_wpnonce', true, false ) ) . "\n"; // nonce and referer
			}

			if ( isset( $attributes['hasFormSettingsSet'] ) && $attributes['hasFormSettingsSet'] ) {
				$r .= "\t\t<input type='hidden' name='is_block' value='1' />\n";
			}
			$r .= "\t\t<input type='hidden' name='contact-form-id' value='" . esc_attr( $id ) . "' />\n";
			$r .= "\t\t<input type='hidden' name='action' value='grunion-contact-form' />\n";
			$r .= "\t\t<input type='hidden' name='contact-form-hash' value='" . esc_attr( $form->hash ) . "' />\n";

			if ( ! $has_submit_button_block ) {
				$r .= "\t</p>\n";
			}

			$r .= "</form>\n";
		}

		$r .= '</div>';

		// Surface an admin-only warning above the form when nothing will capture its responses.
		$r = self::render_not_collecting_notice( $attributes ) . $r;

		/**
		 * Filter the contact form, allowing plugins to modify the HTML.
		 *
		 * @module contact-form
		 *
		 * @since 10.2.0
		 *
		 * @param string $r The contact form HTML.
		 */
		return apply_filters( 'jetpack_contact_form_html', $r );
	}

	/**
	 * Prepare the submit button for the contact form.
	 * Add interactivity attributes to submit buttons identified by:
	 * - Legacy: type="submit" attribute
	 * - New: is-submit or form-button-submit class
	 *
	 * @param string $content - the content of the submit button.
	 *
	 * @return string - the prepared content of the submit button.
	 */
	private static function prepare_submit_button( $content ) {
		if ( ! class_exists( \WP_HTML_Tag_Processor::class ) ) {
			return $content;
		}

		$p = new \WP_HTML_Tag_Processor( $content );
		while ( $p->next_tag( 'button' ) ) {
			$is_submit_by_type  = 'submit' === $p->get_attribute( 'type' );
			$is_submit_by_class = $p->has_class( 'is-submit' ) || $p->has_class( 'form-button-submit' );

			if ( $is_submit_by_type || $is_submit_by_class ) {
				self::add_submit_button_interactivity_attributes( $p );
			}
		}

		return $p->get_updated_html();
	}

	/**
	 * Adds Interactivity API attributes to the current element in a WP_HTML_Tag_Processor.
	 *
	 * Sets data-wp-class, data-wp-bind--aria-disabled, and data-wp-bind--disabled
	 * on the submit button so the Interactivity API can toggle visual feedback
	 * (spinner class, disabled state) while the form is submitting.
	 *
	 * Called from both single-step forms (prepare_submit_button) and multi-step
	 * forms (gutenblock_render_form_step_navigation) to keep the attribute list
	 * in one place.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Tag processor positioned on a <button> element.
	 * @return void
	 */
	public static function add_submit_button_interactivity_attributes( $processor ) {
		if ( ! $processor || ! $processor instanceof \WP_HTML_Tag_Processor ) {
			return;
		}
		$processor->set_attribute( 'data-wp-class--is-submitting', 'state.isSubmitting' );
		$processor->set_attribute( 'data-wp-bind--aria-disabled', 'state.isAriaDisabled' );
		$processor->set_attribute( 'data-wp-bind--disabled', 'state.isAriaDisabled' );
	}

	/**
	 * Renders the success message for the contact form when js is disabled or not desired.
	 *
	 * @param bool         $is_reload_nonce_valid - whether the nonce is valid.
	 * @param int          $feedback_id - the feedback ID.
	 * @param Contact_Form $form - the contact form.
	 *
	 * @return string HTML string for the success message.
	 */
	private static function render_noscript_success_message( $is_reload_nonce_valid, $feedback_id, $form ) {
		$back_url        = remove_query_arg( array( 'contact-form-id', 'contact-form-sent', '_wpnonce', 'contact-form-hash' ) );
		$disable_go_back = $form->get_attribute( 'disableGoBack' );

		$message = '';

		$message .= '<style>
			.contact-form-ajax-submission {
				display: none;
			}

			#contact-form-' . esc_attr( $form->get_attribute( 'id' ) ) . ' form.contact-form {
				display: none;
			}
		</style>';

		$message        .= '<div class="contact-form-submission">';
		$success_message = '';

		if ( ! $disable_go_back ) {
			$success_message = '<p class="go-back-message"> <a class="link" href="' . Util::escape_shortcode_brackets( esc_url( $back_url ) ) . '">' . esc_html__( '← Back', 'jetpack-forms' ) . '</a> </p>';
		}

		$success_message .= '<h4 id="contact-form-success-header">' . esc_html( $form->get_attribute( 'customThankyouHeading' ) ) . "</h4>\n\n";

		// Don't show the feedback details unless the nonce matches
		if ( $is_reload_nonce_valid ) {
			$success_message .= self::success_message( $feedback_id, $form );
		}

		/**
		 * Filter the message returned after a successful contact form submission.
		 *
		 * @module contact-form
		 *
		 * @since 1.3.1
		 *
		 * @param string $message Success message.
		 */
		$message .= apply_filters( 'grunion_contact_form_success_message', $success_message );
		$message .= '</div>';

		return $message;
	}

	/**
	 * Helper function to format the submission data for the success message.
	 *
	 * @param array $data The submission data (in 'collection' format with type).
	 *
	 * @return array The formatted submission data.
	 */
	private static function format_submission_data( $data ) {
		$formatted_submission_data = array();

		foreach ( $data as $field_data ) {
			$url    = self::get_url( $field_data['value'] );
			$images = self::get_images( $field_data['value'] );
			$files  = self::get_files( $field_data['value'] );
			$rating = self::get_rating( $field_data['value'] );
			$type   = $field_data['type'] ?? 'text';

			$formatted_submission_data[] = array(
				'label'          => Util::maybe_add_colon_to_label( $field_data['label'] ),
				'value'          => self::get_submission_display_value( $field_data['value'], $type ),
				// The submitted answer, kept beside the label the summary prints. The checkbox
				// icon is chosen from it: `is_checked_value()` recognizes only the ASCII `no`
				// sentinel, so a translated "No" would read as ticked in every locale whose
				// word for it is not "no".
				'rawValue'       => $field_data['value'],
				'images'         => $images,
				'url'            => $url,
				'files'          => $files,
				'rating'         => $rating,
				'type'           => $type,
				'showPlainValue' => empty( $url ) && empty( $images ) && empty( $files ) && empty( $rating ),
			);
		}

		return $formatted_submission_data;
	}

	/**
	 * The value a submitted field shows in the confirmation summary.
	 *
	 * An unticked checkbox submits nothing, so it arrives empty and the summary drew the
	 * label over a blank line. The email renderer has always said "No" here.
	 *
	 * Mirrored by `getSubmissionDisplayValue()` in src/modules/form/helpers.js, which formats
	 * the same data for an AJAX submission; the two must produce the same string or the
	 * summary changes as the Interactivity API hydrates it.
	 *
	 * @param mixed  $value The submitted value.
	 * @param string $type  The field type.
	 *
	 * @return mixed The value to display.
	 */
	private static function get_submission_display_value( $value, $type ) {
		if ( 'checkbox' === $type && ! Feedback_Field::is_checked_value( $value ) ) {
			return __( 'No', 'jetpack-forms' );
		}

		// The summary prints this with esc_html() and data-wp-text, so it can hold the text as typed.
		return Feedback::decode_special_chars( self::maybe_transform_value( $value ) );
	}

	/**
	 * Get the URL from a URL field value if present.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return string|null The URL if this is a URL field, null otherwise.
	 */
	private static function get_url( $value ) {
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'url' && ! empty( $value['url'] ) ) {
			$url = $value['url'];

			// Prepend https:// if no protocol is specified.
			if ( ! preg_match( '#^https?://#i', $url ) ) {
				$url = 'https://' . $url;
			}

			// Validate URL - only http and https protocols are allowed for safety.
			$url = esc_url( $url, array( 'http', 'https' ) );
			return ! empty( $url ) ? $url : null;
		}
		return null;
	}

	/**
	 * Get the rating data from a rating field value if present.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return array|null The rating data if this is a rating field, null otherwise.
	 */
	private static function get_rating( $value ) {
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'rating' ) {
			$rating     = isset( $value['rating'] ) ? (int) $value['rating'] : 0;
			$max_rating = isset( $value['maxRating'] ) ? (int) $value['maxRating'] : 5;
			$icon_style = $value['iconStyle'] ?? 'stars';

			// Generate translated screen reader text.
			$icon_label = 'hearts' === $icon_style
				? _n( 'heart', 'hearts', $max_rating, 'jetpack-forms' )
				: _n( 'star', 'stars', $max_rating, 'jetpack-forms' );

			return array(
				'rating'           => $rating,
				'maxRating'        => $max_rating,
				'iconStyle'        => $icon_style,
				/* translators: 1: rating value, 2: maximum rating, 3: icon type (stars or hearts) */
				'screenReaderText' => sprintf( __( 'Rating: %1$d out of %2$d %3$s', 'jetpack-forms' ), $rating, $max_rating, $icon_label ),
			);
		}
		return null;
	}

	/**
	 * Get the icon key for a submitted field.
	 *
	 * Checkbox fields reflect the respondent's answer, so an unchecked box gets
	 * the empty-square icon rather than the ticked one. Every other field type
	 * keys off the type alone. Mirrors `getFieldTypeIconKey()` in
	 * src/modules/form/field-type-icons.js, which must resolve to the same key
	 * for AJAX submissions.
	 *
	 * @param string $field_type The field type.
	 * @param mixed  $value      The submitted value.
	 *
	 * @return string The icon key.
	 */
	private static function get_field_type_icon_key( $field_type, $value = null ) {
		if ( 'checkbox' === $field_type && ! Feedback_Field::is_checked_value( $value ) ) {
			return 'checkbox:unchecked';
		}

		return $field_type;
	}

	/**
	 * Get the SVG icon for a field type.
	 *
	 * @param string $field_type The field type.
	 * @param mixed  $value      The submitted value, for field types whose icon
	 *                           depends on the answer as well as the type.
	 *
	 * @return string The SVG icon HTML.
	 */
	private static function get_field_type_icon( $field_type, $value = null ) {
		// Reject field types that don't fit the expected 'field-{type}' naming
		// convention. Valid types are non-empty strings of lowercase letters,
		// digits, and hyphens starting with a letter.
		if ( ! is_string( $field_type ) || ! preg_match( '/^[a-z][a-z0-9-]*$/', $field_type ) ) {
			return '';
		}

		// Map field types that don't follow the 'field-{type}' naming convention.
		static $type_exceptions = array(
			'phone'             => 'field-telephone',
			'telephone'         => 'field-telephone',
			'radio'             => 'field-single-choice',
			'checkbox-multiple' => 'field-multiple-choice',
		);

		$block_dir = $type_exceptions[ $field_type ] ?? 'field-' . $field_type;

		// State variants live alongside the base icon as 'icon-{variant}.svg'.
		$icon_name = 'checkbox:unchecked' === self::get_field_type_icon_key( $field_type, $value )
			? 'icon-unchecked'
			: 'icon';

		// Cache loaded SVG content to avoid re-reading files.
		static $icon_cache = array();

		$cache_key = $block_dir . '/' . $icon_name;

		if ( ! isset( $icon_cache[ $cache_key ] ) ) {
			$svg_file = dirname( __DIR__ ) . '/blocks/' . $block_dir . '/' . $icon_name . '.svg';
			$svg      = '';

			if ( file_exists( $svg_file ) ) {
				$svg = file_get_contents( $svg_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local package file, not a remote URL.
			}

			if ( $svg ) {
				$svg = trim( $svg );

				$icon_cache[ $cache_key ] = $svg;
			} else {
				$icon_cache[ $cache_key ] = '';
			}
		}

		return $icon_cache[ $cache_key ];
	}

	/**
	 * Helper function that display the error wrapper.
	 *
	 * @param string $classes - the class names to add to the error wrapper.
	 * @return string HTML string for the error wrapper.
	 */
	private static function render_error_wrapper( $classes = '' ) {
		$class_attr = $classes ? ' ' . esc_attr( $classes ) : '';
		$html       = '<div class="contact-form__error' . $class_attr . '" data-wp-class--show-errors="state.showFormErrors">';
		$html      .= '<span class="contact-form__warning-icon" aria-hidden="true"><i></i></span>';
		$html      .= '<span class="contact-form__error-message" tabindex="-1" data-wp-watch="callbacks.focusOnValidationError" data-wp-text="state.getFormErrorMessage"></span>';
		$html      .= '<ul aria-label="' . esc_attr__( 'Form errors', 'jetpack-forms' ) . '">
				<template data-wp-each="state.getErrorList" data-wp-key="context.item.id">
					<li><a data-wp-bind--href="context.item.anchor" data-wp-on--click="actions.scrollIntoView" data-wp-text="context.item.label"></a></li>
				</template>
				</ul>';
		$html      .= '</div>';

		$html .= '<div class="contact-form__error" data-wp-class--show-errors="state.showSubmissionError" data-wp-text="context.submissionError" tabindex="-1" data-wp-watch="callbacks.focusOnSubmissionError"></div>';
		return $html;
	}

	/**
	 * Renders the success wrapper after a form is submitted without reloading the page.
	 *
	 * @param Contact_Form $form - the contact form.
	 * @param bool         $submission_success - whether the form has already been submitted.
	 * @param array        $formatted_submission_data - the formatted submission data.
	 *
	 * @return string HTML string for the success wrapper.
	 */
	private static function render_ajax_success_wrapper( $form, $submission_success = false, $formatted_submission_data = array() ) {
		$classes = 'contact-form-submission contact-form-ajax-submission';

		if ( $submission_success ) {
			$classes .= ' submission-success';
		}

		$back_url          = remove_query_arg( array( 'contact-form-id', 'contact-form-sent', '_wpnonce', 'contact-form-hash' ) );
		$disable_go_back   = $form->get_attribute( 'disableGoBack' );
		$disable_summary   = $form->get_disable_summary();
		$confirmation_type = $form->get_confirmation_type();

		if ( $confirmation_type === 'redirect' ) {
			return '';
		}

		$html = '<div class="' . esc_attr( $classes ) . '" data-wp-bind--aria-hidden="state.isSuccessMessageAriaHidden" data-wp-class--submission-success="context.submissionSuccess" id="contact-form-success-' . esc_attr( $form->hash ) . '" tabindex="-1" aria-labelledby="contact-form-success-header-' . esc_attr( $form->hash ) . '">';

		if ( ! $disable_go_back ) {
			$html .= '<p class="go-back-message">';
			$html .= '<a class="link" role="button" tabindex="0" data-wp-on--click="actions.goBack" href="' . Util::escape_shortcode_brackets( esc_url( $back_url ) ) . '">' . esc_html__( '← Back', 'jetpack-forms' ) . '</a>';
			$html .= '</p>';
		}

		$html .=
			'<h4 data-wp-bind--aria-hidden="state.isSuccessMessageAriaHidden" id="contact-form-success-header-' . esc_attr( $form->hash ) . '">' . esc_html( $form->get_attribute( 'customThankyouHeading' ) ) .
			"</h4>\n\n";

		if ( 'text' === $confirmation_type ) {
			$raw_message = $form->get_attribute( 'customThankyouMessage' );

			if ( $raw_message !== '' ) {
				// Add more allowed HTML elements for file download links
				$allowed_html = array(
					'br'         => array(),
					'blockquote' => array( 'class' => array() ),
					'p'          => array(),
					'div'        => array(
						'class' => array(),
						'style' => array(),
					),
					'span'       => array(
						'class' => array(),
						'style' => array(),
					),
				);

				$message = wp_kses( $raw_message, $allowed_html );
				$message = '<div class="jetpack_forms_contact-form-custom-success-message">' . $message . '</div>';

				$html .= $message;
			}

			if ( ! $disable_summary ) {
				$html .= '<template data-wp-each--submission="context.formattedSubmissionData">
					<div class="jetpack_forms_contact-form-success-summary">
						<div class="field-name-wrapper">
							<div class="field-type-icon" data-wp-watch="callbacks.watchFieldTypeIcon"></div>
							<div class="field-name" data-wp-text="context.submission.label" data-wp-bind--hidden="!context.submission.label"></div>
						</div>
						<div class="field-value" data-wp-text="context.submission.value" data-wp-bind--hidden="!context.submission.showPlainValue"></div>
						<a class="field-url" data-wp-bind--href="context.submission.url" data-wp-text="context.submission.value" data-wp-bind--hidden="!context.submission.url" target="_blank" rel="noopener noreferrer"></a>
						<div class="field-rating" data-wp-bind--hidden="!context.submission.rating" data-wp-watch="callbacks.watchRatingIcons"></div>
						<div class="field-images" data-wp-bind--hidden="!context.submission.images">
							<template data-wp-each--image="context.submission.images">
								<div class="field-image-option" data-wp-class--is-empty="!context.image.src">
									<figure class="field-image-option__image" data-wp-class--is-empty="!context.image.src">
										<img alt="" data-wp-bind--src="context.image.src" data-wp-bind--hidden="!context.image.src" />
										<img alt="" src="data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=" data-wp-bind--hidden="context.image.src" />
									</figure>
									<div class="field-image-option__label-wrapper">
										<span class="field-image-option__label-code" data-wp-text="context.image.letterCode"></span>
										<span class="field-image-option__label" data-wp-text="context.image.label" data-wp-bind--hidden="!context.image.label"></span>
									</div>
								</div>
							</template>
						</div>
						<div class="field-files" data-wp-bind--hidden="!context.submission.files">
							<template data-wp-each--file="context.submission.files">
								<div class="field-file">
									<div class="field-file__thumbnail" data-wp-style--background-image="context.file.previewUrl" data-wp-style--mask-image="context.file.iconUrl" data-wp-bind--hidden="!context.file.hasPreview"></div>
									<svg class="field-file__icon" data-wp-bind--hidden="context.file.hasPreview" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
										<path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.89 22 5.99 22H18C19.1 22 20 21.1 20 20V8L14 2ZM18 20H6V4H13V9H18V20Z" fill="currentColor"/>
									</svg>
									<span class="field-file__name" data-wp-text="context.file.name"></span>
									<span class="field-file__size" data-wp-text="context.file.size"></span>
								</div>
							</template>
						</div>
					</div>
				</template>';

				// Only markup after this offset gets its shortcode brackets escaped; keep owner content above it.
				$summary_start = strlen( $html );

				// For each entry in the submission data array, render a div with the label and value.
				// Structure must match the template above for proper hydration.
				foreach ( $formatted_submission_data as $submission ) {
					$has_url        = ! empty( $submission['url'] );
					$has_images     = ! empty( $submission['images'] );
					$has_files      = ! empty( $submission['files'] );
					$has_rating     = ! empty( $submission['rating'] );
					$show_plain_val = ! $has_url && ! $has_images && ! $has_files && ! $has_rating;
					$field_type     = $submission['type'] ?? 'text';

					$html .= '<div data-wp-each-child class="jetpack_forms_contact-form-success-summary">';

					// field-name-wrapper: contains icon and label.
					$html .= '<div class="field-name-wrapper">';
					// field-type-icon: rendered based on field type and, for checkboxes, the answer.
					// The data-rendered-type attribute enables hydration optimization by allowing
					// the JS callback to skip re-rendering when the icon is already correct.
					// The raw answer, not the printed label -- see `rawValue` above.
					$field_value = $submission['rawValue'] ?? '';
					$icon_key    = self::get_field_type_icon_key( $field_type, $field_value );
					$html       .= '<div class="field-type-icon" data-wp-watch="callbacks.watchFieldTypeIcon" data-rendered-type="' . esc_attr( $icon_key ) . '">' . self::get_field_type_icon( $field_type, $field_value ) . '</div>';
					// field-name: always present.
					$html .= '<div class="field-name" data-wp-text="context.submission.label" data-wp-bind--hidden="!context.submission.label">' . esc_html( $submission['label'] ) . '</div>';
					$html .= '</div>'; // Close field-name-wrapper.

					// field-value: always present, hidden when URL, images, or files exist.
					$html .= '<div class="field-value" data-wp-text="context.submission.value" data-wp-bind--hidden="!context.submission.showPlainValue"';
					$html .= $show_plain_val ? '' : ' hidden';
					$html .= '>' . ( $show_plain_val ? esc_html( $submission['value'] ) : '' ) . '</div>';

					// field-url: always present, hidden when no URL.
					$html .= '<a class="field-url" data-wp-bind--href="context.submission.url" data-wp-text="context.submission.value" data-wp-bind--hidden="!context.submission.url" target="_blank" rel="noopener noreferrer"';
					$html .= $has_url ? ' href="' . esc_attr( $submission['url'] ) . '"' : ' hidden';
					$html .= '>' . ( $has_url ? esc_html( $submission['value'] ) : '' ) . '</a>';

					// Field rating - only visible when rating is present. JS renders the SVG icons.
					$html .= '<div class="field-rating" data-wp-bind--hidden="!context.submission.rating" data-wp-watch="callbacks.watchRatingIcons"';
					$html .= $has_rating ? ' data-rating="' . esc_attr( wp_json_encode( $submission['rating'], JSON_UNESCAPED_SLASHES ) ) . '">' : ' hidden>';
					$html .= '</div>';

					// field-images: always present, hidden when no images.
					$html .= '<div class="field-images" data-wp-bind--hidden="!context.submission.images"';
					$html .= $has_images ? '' : ' hidden';
					$html .= '>';

					if ( $has_images ) {
						foreach ( $submission['images'] as $image ) {
							$image_src         = $image['src'] ?? '';
							$image_letter_code = $image['letterCode'] ?? '';
							$image_label       = $image['label'] ?? '';

							$html .= '<div data-wp-each-child class="field-image-option ' . ( empty( $image_src ) ? 'is-empty' : '' ) . '" data-wp-class--is-empty="!context.image.src">';
							$html .= '<figure class="field-image-option__image ' . ( empty( $image_src ) ? 'is-empty' : '' ) . '" data-wp-class--is-empty="!context.image.src">';
							$html .= '<img alt="" data-wp-bind--src="context.image.src" src="' . esc_attr( $image_src ) . '" data-wp-bind--hidden="!context.image.src"' . ( empty( $image_src ) ? ' hidden' : '' ) . '/>';
							$html .= '<img alt="" src="data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=" data-wp-bind--hidden="context.image.src"' . ( empty( $image_src ) ? '' : ' hidden' ) . '/>';
							$html .= '</figure>';
							$html .= '<div class="field-image-option__label-wrapper">';
							$html .= '<span class="field-image-option__label-code" data-wp-text="context.image.letterCode">' . esc_html( $image_letter_code ) . '</span>';
							$html .= '<span class="field-image-option__label" data-wp-text="context.image.label" data-wp-bind--hidden="!context.image.label"' . ( empty( $image_label ) ? ' hidden' : '' ) . '>' . esc_html( $image_label ) . '</span>';
							$html .= '</div></div>';
						}
					} else {
						// Empty template for hydration when no images.
						$html .= '<template data-wp-each--image="context.submission.images"></template>';
					}

					$html .= '</div>'; // Close field-images.

					// field-files: always present, hidden when no files.
					$html .= '<div class="field-files" data-wp-bind--hidden="!context.submission.files"';
					$html .= $has_files ? '' : ' hidden';
					$html .= '>';

					if ( $has_files ) {
						foreach ( $submission['files'] as $file ) {
							$file_name   = $file['name'] ?? '';
							$file_size   = $file['size'] ?? '';
							$has_preview = $file['hasPreview'] ?? false;

							$html .= '<div data-wp-each-child class="field-file">';
							// Thumbnail for AJAX submissions (has preview data)
							$html .= '<div class="field-file__thumbnail" data-wp-style--background-image="context.file.previewUrl" data-wp-style--mask-image="context.file.iconUrl" data-wp-bind--hidden="!context.file.hasPreview"';
							$html .= $has_preview ? '' : ' hidden';
							$html .= '></div>';
							// SVG fallback for non-AJAX submissions
							$html .= '<svg class="field-file__icon" data-wp-bind--hidden="context.file.hasPreview" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"';
							$html .= $has_preview ? ' hidden' : '';
							$html .= '>';
							$html .= '<path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.89 22 5.99 22H18C19.1 22 20 21.1 20 20V8L14 2ZM18 20H6V4H13V9H18V20Z" fill="currentColor"/>';
							$html .= '</svg>';
							$html .= '<span class="field-file__name" data-wp-text="context.file.name">' . esc_html( $file_name ) . '</span>';
							$html .= '<span class="field-file__size" data-wp-text="context.file.size">' . esc_html( $file_size ) . '</span>';
							$html .= '</div>';
						}
					} else {
						// Empty template for hydration when no files.
						$html .= '<template data-wp-each--file="context.submission.files"></template>';
					}

					$html .= '</div></div>'; // Close field-files and summary.
				}

				$html = substr( $html, 0, $summary_start ) . Util::escape_shortcode_brackets( substr( $html, $summary_start ) );
			}
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Returns a success message to be returned if the form is sent via AJAX.
	 *
	 * @param int          $feedback_id - the feedback ID.
	 * @param Contact_Form $form - the contact form.
	 *
	 * @return string $message
	 */
	public static function success_message( $feedback_id, $form ) {
		$message           = '';
		$disable_summary   = $form->get_disable_summary();
		$confirmation_type = $form->get_confirmation_type();

		if ( 'text' === $confirmation_type ) {
			$raw_message = $form->get_attribute( 'customThankyouMessage' );

			if ( $raw_message !== '' ) {
				// Add more allowed HTML elements for file download links
				$allowed_html = array(
					'br'         => array(),
					'blockquote' => array( 'class' => array() ),
					'p'          => array(),
					'div'        => array(
						'class' => array(),
						'style' => array(),
					),
					'span'       => array(
						'class' => array(),
						'style' => array(),
					),
				);

				$message = wp_kses( $raw_message, $allowed_html );
				$message = '<div class="jetpack_forms_contact-form-custom-success-message">' . $message . '</div>';
			}

			if ( ! $disable_summary ) {
				$compiled_form = self::get_compiled_form( $feedback_id );

				$message .= '<div class="jetpack_forms_contact-form-success-summary"><p>' . Util::escape_shortcode_brackets( implode( '</p><p>', $compiled_form ) ) . '</p></div>';
			}
		}

		return $message;
	}

	/**
	 * Returns a compiled form with labels and values in a form of  an array
	 * of lines.
	 *
	 * @param int          $feedback_id - the feedback ID.
	 * @param Contact_Form $form - the form. This parameter is deprecated and will be removed in the next version.
	 *
	 * @return array $lines
	 */
	public static function get_compiled_form( $feedback_id, $form = null ) {

		if ( $form ) {
			_deprecated_argument( __METHOD__, '5.1.0', '$form is deprecated' );
		}
		$compiled_form = self::get_raw_compiled_form_data( $feedback_id );

		foreach ( $compiled_form as $field_index => $data ) {
			$safe_display_value = self::escape_and_sanitize_field_value( $data['value'] );

			if ( '' === $safe_display_value ) {
				$safe_display_value = '-';
			}

			if ( ! empty( $data['label'] ) ) {
				$safe_display_label            = self::escape_and_sanitize_field_label( $data['label'] );
				$compiled_form[ $field_index ] = sprintf(
					'<div class="field-name">%1$s</div> <div class="field-value">%2$s</div>',
					Util::maybe_add_colon_to_label( $safe_display_label ),
					$safe_display_value
				);
			} else {
				// If there is no label, only output the field value, wrapped in its div.
				$compiled_form[ $field_index ] = sprintf(
					'<div class="field-value">%s</div>',
					$safe_display_value
				);
			}
		}

		return $compiled_form;
	}

	/**
	 * Returns the JSON data for the form submission.
	 *
	 * @param int          $feedback_id - the feedback ID.
	 * @param Contact_Form $form - the form. This parameter is deprecated and will be removed in the next version.
	 *
	 * @deprecated 5.1.0
	 *
	 * @return array $json_data
	 */
	public static function get_json_data( $feedback_id, $form = null ) {
		_deprecated_function( __METHOD__, '5.1.0', 'Feedback::get( $feedback_id )->get_compiled_fields(\'ajax\', \'label|value\' )' );

		if ( $form ) {
			_deprecated_argument( __METHOD__, '5.1.0', '$form is deprecated' );
		}

		$response = Feedback::get( $feedback_id );
		if ( ! $response ) {
			return array();
		}

		return $response->get_compiled_fields( 'ajax', 'label|value' );
	}

	/**
	 * Retrieves raw compiled form data.
	 *
	 * @param int          $feedback_id - the feedback ID.
	 * @param Contact_Form $form - the form. This parameter is deprecated and will be removed in the next version.
	 *
	 * @return array $raw_data Associative array where keys are field_index and values are arrays with 'label' and 'value'.
	 */
	private static function get_raw_compiled_form_data( $feedback_id, $form = null ) {

		if ( $form ) {
			_deprecated_argument( __METHOD__, '5.1.0', '$form is deprecated' );
		}

		$response = Feedback::get( $feedback_id );
		if ( $response instanceof Feedback ) {
			// If the response is an instance of Feedback, we can use its method to get compiled fields.
			return $response->get_compiled_fields( 'web', 'all' );
		}

		return array();
	}

	/**
	 * Returns a compiled form with labels and values formatted for the email response
	 * in a form of an array of lines.
	 *
	 * @param int          $feedback_id - the feedback ID.
	 * @param Contact_Form $form - the form.
	 *
	 * @return array $lines
	 */
	public static function get_compiled_form_for_email( $feedback_id, $form ) {
		return Feedback_Email_Renderer::get_compiled_form_for_email( $feedback_id, $form );
	}

	/**
	 * Escape and sanitize a field value.
	 *
	 * @param mixed $value - the value to sanitize.
	 *
	 * TODO: there's a mix of functionalities in this method. Unsure if it's fixable.
	 * @return string
	 */
	public static function escape_and_sanitize_field_value( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		// Handle file upload field (new structure with field_id and files array).
		if ( self::is_file_upload_field( $value ) ) {
			$files = $value['files'];
			if ( empty( $files ) ) {
				return '';
			}

			$file_links = array();
			foreach ( $files as $file ) {
				if ( ! empty( $file['file_id'] ) ) {
					$file_name = $file['name'] ?? __( 'Attached file', 'jetpack-forms' );
					$file_size = isset( $file['size'] ) ? size_format( $file['size'] ) : '';

					$html = esc_html( $file_name );
					if ( ! empty( $file_size ) ) {
						$html .= sprintf( ' <span class="jetpack-forms-file-size">(%s)</span>', esc_html( $file_size ) );
					}

					$file_links[] = $html;
				}
			}

			return implode( '<br>', $file_links );
		}

		// Handle rating field - return displayValue (e.g., "3/5") as text fallback.
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'rating' ) {
			return isset( $value['displayValue'] ) ? esc_html( $value['displayValue'] ) : '';
		}

		// Handle URL field - return displayValue or url.
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'url' ) {
			return isset( $value['displayValue'] ) ? esc_html( $value['displayValue'] ) : ( isset( $value['url'] ) ? esc_html( $value['url'] ) : '' );
		}

		if ( is_array( $value ) ) {
			return implode( ', ', array_map( array( __CLASS__, 'escape_and_sanitize_field_value' ), $value ) );
		}

		$value = wp_kses( $value, array() );
		return nl2br( Util::escape_shortcode_brackets( $value ) );
	}

	/**
	 * Only strip out empty string values and keep all the other values as they are.
	 *
	 * @param string $single_value - the single value.
	 *
	 * @return bool
	 */
	public static function remove_empty( $single_value ) {
		return ( $single_value !== '' );
	}

	/**
	 * Get file upload fields
	 *
	 * @param int $post_id The feedback post ID.
	 * @return array Array of file attachments or empty array.
	 */
	public static function get_file_upload_fields( $post_id ) {
		$content_fields     = Contact_Form_Plugin::parse_fields_from_content( $post_id );
		$file_upload_fields = array();
		if ( isset( $content_fields['_feedback_all_fields'] ) ) {
			foreach ( $content_fields['_feedback_all_fields'] as $field_value ) {
				if ( self::is_file_upload_field( $field_value ) ) {
					$file_upload_fields[] = $field_value;
				}
			}
		}

		return $file_upload_fields;
	}

	/**
	 * Delete files
	 *
	 * @param int $post_id The post ID being deleted.
	 * @return void
	 */
	public static function delete_feedback_files( $post_id ) {
		if ( get_post_type( $post_id ) !== 'feedback' ) {
			return;
		}
		// $file_upload_fields = self::get_file_upload_fields( $post_id );
		// TODO: Implement delete_feedback_files() method.
	}

	/**
	 * Escape a shortcode value.
	 *
	 * Shortcode attribute values have a number of unfortunate restrictions, which fortunately we
	 * can get around by adding some extra HTML encoding.
	 *
	 * The output HTML will have a few extra escapes, but that makes no functional difference.
	 *
	 * @since 9.1.0
	 * @param string|array $val Value to escape.
	 * @return string
	 */
	public static function esc_shortcode_val( $val ) {
		// Sometimes we provide attributes in the form of a collection, hence making the value an array.
		// The above case triggers a warning about array to string conversion on formatting.php:1096.
		// This chunk will try to get the value from the usual label|value structure. Otherwise, it will try
		// recursively to get the first value from the array.
		if ( is_array( $val ) ) {
			if ( isset( $val['value'] ) ) {
				$val = $val['value'];
			} else {
				return self::esc_shortcode_val( array_shift( $val ) );
			}
		}

		return strtr(
			esc_html( $val ),
			array(
				// Brackets in attribute values break the shortcode parser.
				'['  => '&#091;',
				']'  => '&#093;',
				// Shortcode parser screws up backslashes too, thanks to calls to `stripcslashes`.
				'\\' => '&#092;',
				// The existing code here represents arrays as comma-separated strings.
				// Rather than trying to change representations now, just escape the commas in values.
				','  => '&#044;',
			)
		);
	}

	/**
	 * The contact-field shortcode processor.
	 * We use an object method here instead of a static Contact_Form_Field class method to parse contact-field shortcodes so that we can tie them to the contact-form object.
	 *
	 * @param array         $attributes Key => Value pairs as parsed by shortcode_parse_atts().
	 * @param string|null   $content The shortcode's inner content: [contact-field]$content[/contact-field].
	 * @param WP_Block|null $block The field block object.
	 * @return string HTML for the contact form field
	 */
	public static function parse_contact_field( $attributes, $content, $block = null ) {
		if ( $block ) {
			$type = null;
		}

		// Don't try to parse contact form fields if not inside a contact form (????)
		if ( ! Contact_Form_Plugin::$using_contact_form_field ) {
			$type = $attributes['type'] ?? null;

			if ( $type === 'checkbox-multiple' || $type === 'radio' ) {
				preg_match_all( '/' . get_shortcode_regex() . '/s', $content, $matches );

				if ( ! empty( $matches[0] ) ) {
					$options = array();
					foreach ( $matches[0] as $shortcode ) {
						$attr = shortcode_parse_atts( $shortcode );
						if ( ! empty( $attr['label'] ) ) {
							$options[] = $attr['label'];
						}
					}

					$attributes['options'] = $options;
				}
			}

			if ( ! isset( $attributes['label'] ) ) {
				$attributes['label'] = self::get_default_label_from_type( $type );
			}

			$att_strs = array();
			foreach ( $attributes as $att => $val ) {
				if ( is_numeric( $att ) ) { // Is a valueless attribute
					$att_strs[] = self::esc_shortcode_val( $val );
				} elseif ( isset( $val ) ) { // A regular attr - value pair
					if ( ( $att === 'options' || $att === 'values' ) && is_string( $val ) ) { // remove any empty strings
						$val = explode( ',', $val );
					}
					if ( is_array( $val ) ) {
						$val        = array_filter( $val, array( __CLASS__, 'remove_empty' ) ); // removes any empty strings
						$att_strs[] = esc_html( $att ) . '="' . implode( ',', array_map( array( __CLASS__, 'esc_shortcode_val' ), $val ) ) . '"';
					} elseif ( is_bool( $val ) ) {
						$att_strs[] = esc_html( $att ) . '="' . ( $val ? '1' : '' ) . '"';
					} else {
						// Allow CSS in known style attributes byut sanitize with safecss_filter_attr.
						$allowed_style_keys = array( 'labelstyles', 'inputstyles', 'optionstyles', 'optionsstyles', 'stylevariationstyles' );
						if ( in_array( $att, $allowed_style_keys, true ) ) {
							$sanitized  = safecss_filter_attr( (string) $val );
							$att_strs[] = esc_attr( $att ) . '="' . esc_html( $sanitized ) . '"';
						} else {
							$att_strs[] = esc_attr( $att ) . '="' . self::esc_shortcode_val( $val ) . '"';
						}
					}
				}
			}

			$shortcode_type = 'contact-field';
			if ( $type === 'field-option' ) {
				$shortcode_type = 'contact-field-option';
			}

			$html            = '[' . $shortcode_type . ' ' . implode( ' ', $att_strs );
			$trimmed_content = isset( $content ) ? trim( $content ) : '';

			if ( ! empty( $trimmed_content ) ) { // If there is content, let's add a closing tag
				$html .= ']' . esc_html( $trimmed_content ) . '[/contact-field]';
			} else { // Otherwise let's add a closing slash in the first tag
				$html .= '/]';
			}

			return $html;
		}

		// What does this actually means? What is the case where this is used?
		$form = self::$current_form;

		$field = new Contact_Form_Field( $attributes, $content, $form );

		$field_id = $field->get_attribute( 'id' );
		if ( $field_id ) {
			$form->fields[ $field_id ] = $field;
		} else {
			$form->fields[] = $field;
		}

		if ( // phpcs:disable WordPress.Security.NonceVerification.Missing
			! isset( $_POST['jetpack_contact_form_jwt'] )
			&& $form->is_current_submission()
		) { // phpcs:enable
			// If we're processing a POST submission for this contact form, validate the field value so we can show errors as necessary.
			//
			// A field carrying conditional logic is skipped here. Whether it is visible depends
			// on the answers to other fields, and fields are appended to $form->fields as they
			// parse — at this point the form is still incomplete, so the question cannot be
			// answered correctly. Validating anyway records an error against a field the visitor
			// may never see, which leaves the form permanently unsubmittable: the error is real
			// to has_errors(), but invisible on screen and impossible to clear.
			//
			// Contact_Form::validate() re-validates every field once the form is fully parsed,
			// and skips the ones conditional logic resolves as hidden, so nothing is lost by
			// deferring: a visible field still gets its error, just a moment later.
			$defer_to_full_form_validation = $field->has_conditional_logic()
				&& Jetpack_Forms::is_conditional_logic_enabled();

			if ( ! $defer_to_full_form_validation ) {
				$field->validate();
			}
		}

		// Output HTML
		return $field->render();
	}

	/**
	 * Check if the field is a file upload field.
	 *
	 * @param array $field The field to check.
	 * @return bool True if the field is a file upload field, false otherwise.
	 */
	public static function is_file_upload_field( $field ) {
		return ( is_array( $field ) &&
				! empty( $field ) &&
				isset( $field['field_id'] ) &&
				isset( $field['files'] ) &&
				is_array( $field['files'] ) );
	}

	/**
	 * Get the default label from type.
	 *
	 * @param string $type - the type of label.
	 *
	 * @return string
	 */
	public static function get_default_label_from_type( $type ) {
		switch ( $type ) {
			case 'text':
				$str = __( 'Text', 'jetpack-forms' );
				break;
			case 'name':
				$str = __( 'Name', 'jetpack-forms' );
				break;
			case 'number':
				$str = __( 'Number', 'jetpack-forms' );
				break;
			case 'email':
				$str = __( 'Email', 'jetpack-forms' );
				break;
			case 'url':
				$str = __( 'Website', 'jetpack-forms' );
				break;
			case 'date':
				$str = __( 'Date', 'jetpack-forms' );
				break;
			case 'telephone':
				$str = __( 'Phone', 'jetpack-forms' );
				break;
			case 'textarea':
				$str = __( 'Message', 'jetpack-forms' );
				break;
			case 'checkbox-multiple':
				$str = __( 'Choose several options', 'jetpack-forms' );
				break;
			case 'radio':
				$str = __( 'Choose one option', 'jetpack-forms' );
				break;
			case 'select':
				$str = __( 'Select one', 'jetpack-forms' );
				break;
			case 'consent':
				$str = __( 'Consent', 'jetpack-forms' );
				break;
			case 'file':
				$str = __( 'Upload a file', 'jetpack-forms' );
				break;
			case 'time':
				$str = __( 'Time', 'jetpack-forms' );
				break;
			case 'image-select':
				$str = __( 'Select an image', 'jetpack-forms' );
				break;
			default:
				$str = null;
		}
		return $str;
	}

	/**
	 * Loops through $this->fields to generate a (structured) list of field IDs.
	 *
	 * Important: Currently the allowed fields are defined as follows:
	 *  `name`, `email`, `url`, `subject`, `textarea`
	 *
	 * If you need to add new fields to the Contact Form, please don't add them
	 * to the allowed fields and leave them as extra fields.
	 *
	 * The reasoning behind this is that both the admin Feedback view and the CSV
	 * export will not include any fields that are added to the list of
	 * allowed fields without taking proper care to add them to all the
	 * other places where they accessed/used/saved.
	 *
	 * The safest way to add new fields is to add them to the dropdown and the
	 * HTML list ( @see Contact_Form_Field::render ) and don't add them
	 * to the list of allowed fields. This way they will become a part of the
	 * `extra fields` which are saved in the post meta and will be properly
	 * handled by the admin Feedback view and the CSV Export without any extra
	 * work.
	 *
	 * If there is need to add a field to the allowed fields, then please
	 * take proper care to add logic to handle the field in the following places:
	 *
	 *  - Below in the switch statement - so the field is recognized as allowed.
	 *
	 *  - Contact_Form::process_submission - validation and logic.
	 *
	 *  - Contact_Form::process_submission - add the field as an additional
	 *      field in the `post_content` when saving the feedback content.
	 *
	 *  - Contact_Form_Plugin::parse_fields_from_content - add mapping
	 *      for the field, defined in the above method.
	 *
	 *  - Contact_Form_Plugin::map_parsed_field_contents_of_post_to_field_names -
	 *      add mapping of the field for the CSV Export. Otherwise it will be missing
	 *      from the exported data.
	 *
	 *  - admin.php / grunion_manage_post_columns - add the field to the render logic.
	 *      Otherwise it will be missing from the admin Feedback view.
	 *
	 * @return array
	 */
	public function get_field_ids() {
		$field_ids = array(
			'all'   => array(), // array of all field_ids.
			'extra' => array(), // array of all non-allowed field IDs.

			// Allowed "standard" field IDs:
			// 'email'    => field_id,
			// 'name'     => field_id,
			// 'url'      => field_id,
			// 'subject'  => field_id,
			// 'textarea' => field_id,
		);

		// Initialize marketing consent
		$field_ids['email_marketing_consent']       = null;
		$field_ids['email_marketing_consent_field'] = null;

		foreach ( $this->fields as $id => $field ) {
			$type = $field->get_attribute( 'type' );

			// If the field is not renderable, skip it.
			if ( ! $field->is_field_renderable( $type ) ) {
				continue;
			}

			$field_ids['all'][] = $id;

			if ( isset( $field_ids[ $type ] ) ) {
				// This type of field is already present in our allowed list of "standard" fields for this form
				// Put it in extra
				$field_ids['extra'][] = $id;
				continue;
			}

			/**
			 * See method description before modifying the switch cases.
			 */
			switch ( $type ) {
				case 'email':
				case 'name':
				case 'url':
				case 'subject':
				case 'textarea':
					$field_ids[ $type ] = $id;
					break;
				case 'consent':
					// Set email marketing consent for the first Consent type field
					if ( null === $field_ids['email_marketing_consent'] ) {
						$field_ids['email_marketing_consent_field'] = $id;
						if ( $field->value ) {
							$field_ids['email_marketing_consent'] = true;
						} else {
							$field_ids['email_marketing_consent'] = false;
						}
					}
					$field_ids['extra'][] = $id;
					break;
				default:
					// Put everything else in extra
					$field_ids['extra'][] = $id;
			}
		}

		return $field_ids;
	}

	/**
	 * Process the contact form's POST submission
	 * Stores feedback.  Sends email.
	 */
	public function process_submission() {

		$response = Feedback::from_submission( $_POST, $this ); // phpcs:Ignore WordPress.Security.NonceVerification.Missing
		$response->set_source( $this->get_source() );

		// If the submission came from an authenticated form preview, flag the
		// feedback as a test submission. The rest of the pipeline reads the
		// flag from the feedback (which also travels into the serialized
		// post_content via Feedback_Source).
		if ( $this->is_preview_submission ) {
			$response->mark_as_test();
		}
		$is_test_submission = $response->is_test();

		$plugin = Contact_Form_Plugin::init();

		$id                  = $this->get_attribute( 'id' );
		$to                  = $this->get_attribute( 'to' );
		$widget              = $this->get_attribute( 'widget' );
		$block_template      = $this->get_attribute( 'block_template' );
		$block_template_part = $this->get_attribute( 'block_template_part' );

		$contact_form_subject = $this->get_attribute( 'subject' );

		$to     = str_replace( ' ', '', $to );
		$emails = explode( ',', $to );

		$valid_emails = array();

		foreach ( $emails as $email ) {
			if ( ! is_email( $email ) ) {
				continue;
			}

			if ( function_exists( 'is_email_address_unsafe' ) && is_email_address_unsafe( $email ) ) {
				continue;
			}

			$valid_emails[] = $email;
		}

		// No one to send it to, which means none of the "to" attributes are valid emails.
		// Use default email instead.
		if ( ! $valid_emails ) {
			$valid_emails = $this->defaults['to'];
		}

		$to = $valid_emails;

		// Last ditch effort to set a recipient if somehow none have been set.
		if ( empty( $to ) ) {
			$to = get_option( 'admin_email' );
		}

		if ( ! $this->has_verified_jwt ) {
			// Make sure we're processing the form we think we're processing... probably a redundant check.
			if ( $widget ) {
				if ( isset( $_POST['contact-form-id'] ) && 'widget-' . $widget !== $_POST['contact-form-id'] ) { // phpcs:Ignore WordPress.Security.NonceVerification.Missing -- check done by caller process_form_submission()
					return Form_Submission_Error::system_error( 'form_id_mismatch_widget', __( 'Form ID mismatch.', 'jetpack-forms' ) );
				}
			} elseif ( $block_template ) {
				if ( isset( $_POST['contact-form-id'] ) && 'block-template-' . $block_template !== $_POST['contact-form-id'] ) { // phpcs:Ignore WordPress.Security.NonceVerification.Missing -- check done by caller process_form_submission()
					return Form_Submission_Error::system_error( 'form_id_mismatch_block_template', __( 'Form ID mismatch.', 'jetpack-forms' ) );
				}
			} elseif ( $block_template_part ) {
				if ( isset( $_POST['contact-form-id'] ) && 'block-template-part-' . $block_template_part !== $_POST['contact-form-id'] ) { // phpcs:Ignore WordPress.Security.NonceVerification.Missing -- check done by caller process_form_submission()
						return Form_Submission_Error::system_error( 'form_id_mismatch_block_template_part', __( 'Form ID mismatch.', 'jetpack-forms' ) );
				}
			} elseif ( isset( $_POST['contact-form-id'] ) && ( empty( $this->current_post ) || self::get_post_property( $this->current_post, 'ID' ) !== (int) sanitize_text_field( wp_unslash( $_POST['contact-form-id'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check done by caller process_form_submission()
				return Form_Submission_Error::system_error( 'form_id_mismatch_post', __( 'Form ID mismatch.', 'jetpack-forms' ) );
			}
		}

		// Initialize all these "standard" fields to null
		$comment_author_email = $response->get_author_email();
		$comment_author       = $response->get_author();

		$contact_form_subject = $response->get_subject();

		// Set marketing consent
		$email_marketing_consent = $response->has_consent();

		if ( null === $email_marketing_consent ) {
			$email_marketing_consent = false;
		}

		$all_values   = $response->get_all_values( 'submit' );
		$extra_values = $response->get_legacy_extra_values( 'submit' );

		if ( ! empty( $_REQUEST['is_block'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- not changing the site.
			$extra_values['is_block'] = true;
		}

		$contact_form_subject = trim( $contact_form_subject );

		$comment_author_ip = Contact_Form_Plugin::get_ip_address();

		// Ensure that Akismet gets all of the relevant information from the contact form,
		// not just the textarea field and predetermined subject.
		$akismet_vars = $response->get_akismet_vars();

		$spam           = '';
		$akismet_values = $plugin->prepare_for_akismet( $akismet_vars );

		/*
		 * The disallowed-list filter below runs even for a test submission, so clear the
		 * previous submission's verdict whether or not the spam filters run.
		 */
		$plugin->reset_spam_verdict_source();

		// Is it spam? Test submissions (from form preview) skip Akismet entirely —
		// the form owner is explicitly running a test and we don't want Akismet
		// to learn from synthetic data or bounce the submission.
		if ( $is_test_submission ) {
			$is_spam = false;
		} else {
			/** This filter is already documented in \Automattic\Jetpack\Forms\ContactForm\Admin */
			$is_spam = apply_filters( 'jetpack_contact_form_is_spam', false, $akismet_values );
		}
		if ( is_wp_error( $is_spam ) ) { // WP_Error to abort
			return $is_spam; // abort
		} elseif ( $is_spam === true ) {  // TRUE to flag a spam
			$spam = '***SPAM*** ';
		}

		/**
		 * Filter whether a submitted contact form is in the comment disallowed list.
		 *
		 * @module contact-form
		 *
		 * @since 8.9.0
		 *
		 * @param bool  $result         Is the submitted feedback in the disallowed list.
		 * @param array $akismet_values Feedack values returned by the Akismet plugin.
		 */
		$in_comment_disallowed_list = apply_filters( 'jetpack_contact_form_in_comment_disallowed_list', false, $akismet_values );

		if ( ! $comment_author ) {
			$comment_author = $comment_author_email;
		}

		/**
		 * Filter the email where a submitted feedback is sent.
		 *
		 * @module contact-form
		 *
		 * @since 1.3.1
		 *
		 * @param string|array $to Array of valid email addresses, or single email address.
		 * @param array $all_values Contact form fields
		 */
		$to            = (array) apply_filters( 'contact_form_to', $to, $all_values );
		$reply_to_addr = $to[0]; // get just the address part before the name part is added

		foreach ( $to as $to_key => $to_value ) {
			$to[ $to_key ] = Contact_Form_Plugin::strip_tags( $to_value );
			$to[ $to_key ] = self::add_name_to_address( $to_value );
		}

		// Get the site domain and get rid of www.
		$sitename        = wp_parse_url( site_url(), PHP_URL_HOST );
		$from_email_addr = 'wordpress@';

		if ( null !== $sitename ) {
			if ( str_starts_with( $sitename, 'www.' ) ) {
				$sitename = substr( $sitename, 4 );
			}

			$from_email_addr .= $sitename;
		}

		if ( ! empty( $comment_author_email ) ) {
			$reply_to_addr = $comment_author_email;
		}

		/*
		 * The email headers here are formatted in a format
		 * that is the most likely to be accepted by wp_mail(),
		 * without escaping.
		 * More info: https://github.com/Automattic/jetpack/pull/19727
		 */
		$headers = 'From: ' . $comment_author . ' <' . $from_email_addr . ">\r\n" .
			'Reply-To: ' . $comment_author . ' <' . $reply_to_addr . ">\r\n";

		/**
		 * Allow customizing the email headers.
		 *
		 * Warning: DO NOT add headers or header data from the form submission without proper
		 * escaping and validation, or you're liable to allow abusers to use your site to send spam.
		 *
		 * Especially DO NOT take email addresses from the form data to add as CC or BCC headers
		 * without strictly validating each address against a list of allowed addresses.
		 *
		 * @module contact-form
		 *
		 * @since 10.2.0
		 *
		 * @param string|array $headers        Email headers.
		 * @param string       $comment_author Name of the author of the submitted feedback, if provided in form.
		 * @param string       $reply_to_addr  Email of the author of the submitted feedback, if provided in form.
		 * @param string|array $to             Array of valid email addresses, or single email address, where the form is sent.
		 */
		$headers = apply_filters(
			'jetpack_contact_form_email_headers',
			$headers,
			$comment_author,
			$reply_to_addr,
			$to
		);

		$all_values['email_marketing_consent'] = $email_marketing_consent;

		$entry_values = $response->get_entry_values();

		// Prefix the subject with [TEST] for test submissions so the form owner
		// can immediately tell this email came from a preview-mode submission.
		if ( $is_test_submission ) {
			/**
			 * Filter the subject prefix applied to test (preview) feedback emails.
			 *
			 * @module contact-form
			 *
			 * @since 7.19.0
			 *
			 * @param string $prefix Default subject prefix for test submissions.
			 */
			$test_prefix          = apply_filters( 'jetpack_forms_test_subject_prefix', '[TEST] ' );
			$contact_form_subject = $test_prefix . $contact_form_subject;
		}

		/** This filter is already documented in \Automattic\Jetpack\Forms\ContactForm\Admin */
		$subject = apply_filters( 'contact_form_subject', $contact_form_subject, $all_values );

		/*
		 * Links to the feedback and the post.
		 */
		if ( $block_template || $block_template_part || $widget ) {
			$url = home_url( '/' );
		} else {
			$url = self::get_permalink( $this->current_post ? self::get_post_property( $this->current_post, 'ID' ) : 0 );
		}

		// translators: the time of the form submission.
		$date_time_format = _x( '%1$s \a\t %2$s', '{$date_format} \a\t {$time_format}', 'jetpack-forms' );
		$date_time_format = sprintf( $date_time_format, get_option( 'date_format' ), get_option( 'time_format' ) );
		$time             = wp_date( $date_time_format );

		// Keep a copy of the feedback as a custom post type.
		if ( $in_comment_disallowed_list ) {
			$feedback_status = 'trash';
		} elseif ( $is_spam ) {
			$feedback_status = 'spam';
		} elseif ( 'no' === $this->get_attribute( 'saveResponses' ) ) {
			$feedback_status = 'jp-temp-feedback';
		} else {
			$feedback_status = 'publish';
		}
		$response->set_status( $feedback_status );

		/*
		 * Which check rejected the submission. Both checks feed one boolean, and a
		 * disallowed-list hit is stored as trash while an Akismet hit is stored as spam,
		 * so neither the boolean nor the status can answer "why" on its own.
		 */
		$spam_verdict = '';
		if ( $in_comment_disallowed_list || $is_spam ) {
			$spam_verdict = $plugin->get_spam_verdict_source();
			if ( '' === $spam_verdict ) {
				$spam_verdict = 'filter';
			}
		}

		if ( '' !== $spam_verdict ) {
			do_action( 'jetpack_forms_log', 'submission_rejected_as_spam', $spam_verdict );
		}

		foreach ( (array) $akismet_values as $av_key => $av_value ) {
			$akismet_values[ $av_key ] = Contact_Form_Plugin::strip_tags( $av_value );
		}

		foreach ( $all_values as $all_key => $all_value ) {
			$all_values[ $all_key ] = Contact_Form_Plugin::strip_tags( $all_value );
		}

		foreach ( $extra_values as $ev_key => $ev_value ) {
			$extra_values[ $ev_key ] = Contact_Form_Plugin::strip_tags( $ev_value );
		}

		/*
		 * We need to make sure that the post author is always zero for contact
		 * form submissions.  This prevents export/import from trying to create
		 * new users based on form submissions from people who were logged in
		 * at the time.
		 *
		 * Unfortunately wp_insert_post() tries very hard to make sure the post
		 * author gets the currently logged in user id.  That is how we ended up
		 * with this work around.
		 */
		add_filter( 'wp_insert_post_data', array( $plugin, 'insert_feedback_filter' ), 10, 2 );

		/**
		 * Allows site owners to not include IP addresses in the saved form response.
		 *
		 * The IP address is still used as part of spam filtering, if enabled, but it is removed when this filter
		 * is set to true before saving to the database and e-mailing the form recipients.

		 * @module contact-form
		 *
		 * @param bool $remove_ip_address Should the IP address be removed. Default false.
		 * @param string $ip_address IP address of the form submission.
		 *
		 * @since 0.33.0
		 */
		if ( apply_filters( 'jetpack_contact_form_forget_ip_address', false, $comment_author_ip ) ) {
			$comment_author_ip = null;
		}

		$post_id       = 0;
		$feedback_post = $response->save();
		if ( $feedback_post instanceof WP_Post ) {
			$post_id = $feedback_post->ID;
		}

		// once insert has finished we don't need this filter any more
		remove_filter( 'wp_insert_post_data', array( $plugin, 'insert_feedback_filter' ), 10 );

		update_post_meta( $post_id, '_feedback_extra_fields', $this->addslashes_deep( $extra_values ) );

		if ( '' !== $spam_verdict ) {
			update_post_meta( $post_id, '_feedback_spam_verdict', $spam_verdict );
		}

		if ( 'publish' === $feedback_status ) {
			Contact_Form_Plugin::recalculate_unread_count();
		}

		if ( defined( 'AKISMET_VERSION' ) ) {
			update_post_meta( $post_id, '_feedback_akismet_values', $this->addslashes_deep( $akismet_values ) );
		}

		// Integrations must not see a field the visitor was never shown. MailPoet in
		// particular reads this payload directly for explicit consent and the subscriber's
		// email, so a forged POST naming a hidden consent field could otherwise subscribe
		// someone off a question that was never on screen.
		$visible_fields = $this->fields;
		foreach ( $this->get_resolved_field_visibility() as $field_id => $is_visible ) {
			if ( false === $is_visible ) {
				unset( $visible_fields[ $field_id ] );
			}
		}

		/**
		 * Fires after the feedback post for the contact form submission has been inserted.
		 *
		 * @module contact-form
		 *
		 * @since 8.6.0
		 *
		 * @param integer $post_id The post id that contains the contact form data.
		 * @param array   $visible_fields The form's Contact_Form_Field objects, less any that
		 *                                conditional logic hid from the visitor.
		 * @param boolean $is_spam Whether the form submission has been identified as spam.
		 * @param array   $entry_values The feedback entry values.
		 */
		do_action( 'grunion_after_feedback_post_inserted', $post_id, $visible_fields, $is_spam, $entry_values );

		// Build the complete email content via the renderer.
		$context_data = array(
			'time'                 => $time,
			'url'                  => $url,
			'comment_author'       => $comment_author,
			'comment_author_email' => $comment_author_email,
			'comment_author_ip'    => $comment_author_ip,
			'is_spam'              => $is_spam,
			'is_test'              => $is_test_submission,
			'feedback_status'      => $feedback_status,
		);
		$email        = Feedback_Email_Renderer::build_email_content( $post_id, $this, $response, $context_data );
		$message      = $email['message'];

		// Always store the rendered email for the resend endpoint.
		update_post_meta( $post_id, '_feedback_email', $this->addslashes_deep( compact( 'to', 'message' ) ) );

		/**
		 * Filter to choose whether an email should be sent after each successful contact form submission.
		 * This filter takes precedence over the emailNotifications attribute.
		 *
		 * @module contact-form
		 *
		 * @since 2.6.0
		 *
		 * @param bool|null $should_send Should an email be sent after a form submission.
		 *                              - true: Send email regardless of emailNotifications setting
		 *                              - false: Don't send email regardless of emailNotifications setting
		 *                              - null: Use emailNotifications attribute to determine (default behavior)
		 * @param int $post_id Post ID.
		 */
		$should_send_email = apply_filters( 'grunion_should_send_email', null, $post_id );

		// Determine if email should be sent based on filter precedence.
		if ( $should_send_email === true ) {
			// Filter explicitly says to send email
			$send_email = true;
		} elseif ( $should_send_email === false ) {
			// Filter explicitly says not to send email
			$send_email = false;
		} else {
			// Filter is null (default), use emailNotifications attribute
			$send_email = ( $this->get_attribute( 'emailNotifications' ) !== 'no' );
		}

		// Test submissions always send the notification email (so the form
		// owner can verify their email flow end-to-end) regardless of the
		// emailNotifications attribute. Site admins who want to opt out can
		// return false from the filter below.
		if ( $is_test_submission ) {
			/**
			 * Filter whether test (preview) submissions should trigger the notification email.
			 *
			 * @module contact-form
			 *
			 * @since 7.19.0
			 *
			 * @param bool     $send     Whether to send the test submission email. Default true.
			 * @param int      $post_id  The feedback post ID.
			 * @param Feedback $response The feedback response object.
			 */
			$send_email = apply_filters( 'jetpack_forms_send_test_feedback_email', true, $post_id, $response );
		}

		/**
		 * Filter to determine if spam should still be emailed.
		 *
		 * @module contact-form
		 */
		$send_even_if_spam = apply_filters( 'grunion_still_email_spam', false );

		// Only fire send-related side effects when we are actually going to send.
		$will_send = ( $is_spam !== true && $send_email ) || ( true === $is_spam && $send_even_if_spam );

		if ( $will_send ) {
			/**
			 * Fires right before the contact form message is sent via email to
			 * the recipient specified in the contact form.
			 *
			 * @module contact-form
			 *
			 * @since 1.3.1
			 *
			 * @param integer $post_id Post contact form lives on
			 * @param array $all_values Contact form fields
			 * @param array $extra_values Contact form fields not included in $all_values
			 */
			do_action( 'grunion_pre_message_sent', $post_id, $all_values, $extra_values );

			// A mail header is plain text, so the subject can read as typed.
			self::wp_mail( $to, Feedback::decode_special_chars( "{$spam}{$subject}" ), $message, $headers );
		}

		// Schedule deletes of old spam feedbacks.
		if ( ! wp_next_scheduled( 'grunion_scheduled_delete' ) ) {
			wp_schedule_event( time() + 250, 'daily', 'grunion_scheduled_delete' );
		}

		// Schedule deletes of old temp feedbacks.
		if ( ! wp_next_scheduled( 'grunion_scheduled_delete_temp' ) ) {
			wp_schedule_event( time() + 250, 'daily', 'grunion_scheduled_delete_temp' );
		}

		/**
		 * Fires an action hook right after the email(s) have been sent.
		 *
		 * @module contact-form
		 *
		 * @since 7.3.0
		 *
		 * @param int $post_id Post contact form lives on.
		 * @param string|array $to Array of valid email addresses, or single email address.
		 * @param string $subject Feedback email subject.
		 * @param string $message Feedback email message.
		 * @param string|array $headers Optional. Additional headers.
		 * @param array $all_values Contact form fields.
		 * @param array $extra_values Contact form fields not included in $all_values
		 */
		do_action( 'grunion_after_message_sent', $post_id, $to, $subject, $message, $headers, $all_values, $extra_values );

		$refresh_args = array(
			'contact-form-id'   => $id,
			'contact-form-sent' => $post_id,
			'contact-form-hash' => $this->hash,
			'_wpnonce'          => wp_create_nonce( "contact-form-sent-{$post_id}" ), // wp_nonce_url HTMLencodes :( .
		);

		// If the request accepts JSON, return a JSON response instead of redirecting
		$accepts_json = isset( $_SERVER['HTTP_ACCEPT'] ) && false !== strpos( strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ), 'application/json' );

		if ( $this->is_response_without_reload_enabled && $accepts_json ) {
			$data = array();
			if ( $response instanceof Feedback ) {
				$data = $response->get_compiled_fields( 'ajax', 'collection' );
			}
			wp_send_json(
				array(
					'success'     => true,
					'data'        => $data,
					'refreshArgs' => $refresh_args,
				),
				null, // @phan-suppress-current-line PhanTypeMismatchArgumentProbablyReal -- It takes null, but its phpdoc only says int.
				JSON_UNESCAPED_SLASHES
			);
		}

		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return self::success_message( $post_id, $this );
		}

		$redirect = $this->get_redirect_url( $refresh_args, $id, $post_id );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- We intentially allow external redirects here.
		wp_redirect( $redirect );
		exit( 0 );
	}

	/**
	 * Check if the contact form has a custom redirect.
	 *
	 * @return bool True if the contact form has a custom redirect, false otherwise.
	 */
	public function has_custom_redirect() {
		$confirmation_type = $this->get_confirmation_type();

		if ( ! empty( $this->get_attribute( 'customThankyouRedirect' ) ) && 'redirect' === $confirmation_type ) {
			return true;
		}
		/**
		 * Filter to check if the contact form has a redirect filter.
		 *
		 * @module contact-form
		 *
		 * @since 1.9.0
		 *
		 * @param bool $has_redirect True if the contact form has a redirect filter, false otherwise.
		 */
		return (bool) has_filter( 'grunion_contact_form_redirect_url' );
	}

	/**
	 * Get the URL where the reader is redirected after submitting a form.
	 *
	 * @param array $refresh_args The arguments to be added to the redirect URL.
	 * @param int   $id           Contact Form ID.
	 * @param int   $post_id      Post ID.
	 *
	 * @return string The redirect URL.
	 */
	public function get_redirect_url( $refresh_args, $id, $post_id ) {
		$confirmation_type = $this->get_confirmation_type();
		$redirect          = '';
		$custom_redirect   = false;

		if ( 'redirect' === $confirmation_type ) {
			$custom_redirect = true;
			$redirect        = esc_url_raw( $this->get_attribute( 'customThankyouRedirect' ) );
		}

		if ( ! $redirect ) {
			$custom_redirect = false;
			$redirect        = wp_get_referer();
		}

		if ( ! $redirect ) { // wp_get_referer() returns false if the referer is the same as the current page.
			$custom_redirect = false;
			$redirect        = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		}

		if ( ! $custom_redirect ) {
			$redirect = add_query_arg(
				urlencode_deep( $refresh_args ),
				$redirect
			);
		}

		/**
		 * Filter the URL where the reader is redirected after submitting a form.
		 *
		 * @module contact-form
		 *
		 * @since 1.9.0
		 *
		 * @param string $redirect Post submission URL.
		 * @param int $id Contact Form ID.
		 * @param int $post_id Post ID.
		 */
		return apply_filters( 'grunion_contact_form_redirect_url', $redirect, $id, $post_id );
	}

	/**
	 * Get the permalink for the post ID that include the page query parameter if it was set.
	 *
	 * @param int $post_id The post ID.
	 *
	 * return string The permalink for the post ID.
	 */
	public static function get_permalink( $post_id ) {
		$url  = get_permalink( $post_id );
		$page = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : null; // phpcs:Ignore WordPress.Security.NonceVerification.Missing
		if ( $page ) {
			return add_query_arg( 'page', $page, $url );
		}
		return $url;
	}

	/**
	 * Wrapper for wp_mail() that enables HTML messages with text alternatives
	 *
	 * @param string|array $to          Array or comma-separated list of email addresses to send message.
	 * @param string       $subject     Email subject.
	 * @param string       $message     Message contents.
	 * @param string|array $headers     Optional. Additional headers.
	 * @param string|array $attachments Optional. Files to attach.
	 *
	 * @return bool Whether the email contents were sent successfully.
	 */
	public static function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
		return Feedback_Email_Renderer::wp_mail( $to, $subject, $message, $headers, $attachments );
	}

	/**
	 * Add a display name part to an email address
	 *
	 * SpamAssassin doesn't like addresses in HTML messages that are missing display names (e.g., `foo@bar.org`
	 * instead of `Foo Bar <foo@bar.org>`.
	 *
	 * @param string $address - the email address.
	 *
	 * @return string
	 */
	public function add_name_to_address( $address ) {
		// If it's just the address, without a display name
		if ( is_email( $address ) ) {
			$address_parts = explode( '@', $address );

			/*
			 * The email address format here is formatted in a format
			 * that is the most likely to be accepted by wp_mail(),
			 * without escaping.
			 * More info: https://github.com/Automattic/jetpack/pull/19727
			 */
			$address = sprintf( '%s <%s>', $address_parts[0], $address );
		}

		return $address;
	}

	/**
	 * Get the content type that should be assigned to outbound emails
	 *
	 * @return string
	 */
	public static function get_mail_content_type() {
		return Feedback_Email_Renderer::get_mail_content_type();
	}

	/**
	 * Wrap a message body with the appropriate in HTML tags
	 *
	 * This helps to ensure correct parsing by clients, and also helps avoid triggering spam filtering rules
	 *
	 * @param string $title - title of the email.
	 * @param string $body - the message body.
	 * @param string $footer - the footer containing meta information.
	 * @param string $actions - HTML for actions displayed in the email.
	 * @param array  $respondent_info - Optional. Respondent information array with 'name', 'email', 'avatar'.
	 * @param array  $metadata - Optional. Metadata array with 'date', 'source', 'source_url', 'device', 'ip', 'ip_flag'.
	 *
	 * @return string
	 */
	public static function wrap_message_in_html_tags( $title, $body, $footer, $actions = '', $respondent_info = array(), $metadata = array() ) {
		return Feedback_Email_Renderer::wrap_message_in_html_tags( $title, $body, $footer, $actions, $respondent_info, $metadata );
	}

	/**
	 * Add a plain-text alternative part to an outbound email
	 *
	 * This makes the message more accessible to mail clients that aren't HTML-aware, and decreases the likelihood
	 * that the message will be flagged as spam.
	 *
	 * @param PHPMailer $phpmailer - the phpmailer.
	 */
	public static function add_plain_text_alternative( $phpmailer ) {
		Feedback_Email_Renderer::add_plain_text_alternative( $phpmailer );
	}

	/**
	 * Add deepslashes.
	 *
	 * @param array $value - the value.
	 * @return array The value, with slashes added.
	 */
	public function addslashes_deep( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( $this, 'addslashes_deep' ), $value );
		} elseif ( is_object( $value ) ) {
			$vars = get_object_vars( $value );
			foreach ( $vars as $key => $data ) {
				$value->{$key} = $this->addslashes_deep( $data );
			}
			return (array) $value;
		}

		return addslashes( $value );
	}

	/**
	 * Get the block's classes.
	 * This gathers both the alignment classes and the layout classes,
	 * which go on the outermost div.
	 *
	 * @param array $attributes Block attributes.
	 * @param array $extra_container_classes Extra container classes.
	 * @return string The block's classes.
	 */
	public static function get_block_container_classes( $attributes = array(), $extra_container_classes = array() ) {
		// using wp-block-jetpack-contact-form-container here
		// confuses the layout support process, making it place the CSS classes on the container
		// instead of the actual block.
		$classes = array( 'jetpack-contact-form-container' );

		$classes = array_merge( $classes, $extra_container_classes );

		if ( isset( $attributes['variationName'] ) && $attributes['variationName'] === 'multistep' ) {
			$classes[] = 'is-multistep';
		}

		$classes[] = self::get_block_alignment_class( $attributes );

		return implode( ' ', $classes );
	}

	/**
	 * Rough implementation of Gutenberg's align-attribute-to-css-class map.
	 * Only allowin "wide" and "full" as "center", "left" and "right" don't
	 * make much sense for the form.
	 *
	 * @param array $attributes Block attributes.
	 * @return string The CSS alignment class: alignfull | alignwide.
	 */
	public static function get_block_alignment_class( $attributes = array() ) {
		$align_to_class_map = array(
			'wide' => 'alignwide',
			'full' => 'alignfull',
		);
		if ( empty( $attributes['align'] ) || ! array_key_exists( $attributes['align'], $align_to_class_map ) ) {
			return '';
		}
		return $align_to_class_map[ $attributes['align'] ];
	}

	/**
	 * Process a file upload field.
	 *
	 * @param string $field_id The field ID.
	 * @param object $field The field object.
	 *
	 * @return array A structured array with field_id and files array.
	 */
	public function process_file_upload_field( $field_id, $field ) {
		$field_id = sanitize_key( $field_id );

		$raw_data = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST[ $field_id ] ) ) {

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
			$raw_post_data = wp_unslash( $_POST[ $field_id ] );
			if ( is_array( $raw_post_data ) ) {
				$raw_data = array_map( 'sanitize_text_field', $raw_post_data );
			}
		}

		$file_data_array = is_array( $raw_data )
			? array_map(
				function ( $json_str ) {
					$decoded = json_decode( $json_str, true );
					return array(
						'file_id' => isset( $decoded['file_id'] ) ? sanitize_text_field( $decoded['file_id'] ) : '',
						'name'    => isset( $decoded['name'] ) ? sanitize_text_field( $decoded['name'] ) : '',
						'size'    => isset( $decoded['size'] ) ? absint( $decoded['size'] ) : 0,
						'type'    => isset( $decoded['type'] ) ? sanitize_text_field( $decoded['type'] ) : '',
					);
				},
				$raw_data
			) : array();

		if ( empty( $file_data_array ) ) {
			$field->add_error( __( 'Failed to upload file.', 'jetpack-forms' ) );
			return array(
				'field_id' => $field_id,
				'files'    => array(),
			);
		}

		return array(
			'field_id' => $field_id,
			'files'    => $file_data_array,
		);
	}

	/**
	 * Ensures a value is formatted as a string, taking into account file upload fields.
	 *
	 * @param mixed $value The value to transform.
	 * @return mixed The transformed value.
	 */
	private static function maybe_transform_value( $value ) {
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'image-select' ) {
			return implode(
				', ',
				array_map(
					function ( $choice ) {
						$value = $choice['perceived'];

						if ( $choice['showLabels'] && ! empty( $choice['label'] ) ) {
							$value .= ' - ' . $choice['label'];
						}

						return $value;
					},
					$value['choices']
				)
			);
		}

		// For URL fields, extract the display text value (original user input without auto-added protocol).
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'url' ) {
			// Prefer displayValue (raw input) over url (which may have https:// prepended).
			return $value['displayValue'] ?? ( $value['url'] ?? '' );
		}

		// For rating fields, return the displayValue (e.g., "3/5") for text fallback.
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'rating' ) {
			return $value['displayValue'] ?? '';
		}

		// For file upload fields, we want to show the file name and size
		if ( is_array( $value ) && isset( $value['name'] ) && isset( $value['size'] ) ) {
			$file_name = $value['name'];
			$file_size = $value['size'];
			return empty( $file_size ) ? $file_name : $file_name . ' (' . $file_size . ')';
		}

		return $value;
	}

	/**
	 * Helper method to get the images from an image select field.
	 *
	 * Returns an array of image choice objects, each containing:
	 * - src: The image URL
	 * - letterCode: The letter code (e.g., 'A', 'B', 'C')
	 * - label: The choice label text (empty string if showLabels is false)
	 *
	 * @param array $value The value to get the images from.
	 * @return array|null The images with metadata, or null if not an image-select field.
	 */
	private static function get_images( $value ) {
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'image-select' ) {
			return array_map(
				function ( $choice ) {
					$letter_code = $choice['perceived'] ?? '';
					$label       = '';

					if ( ! empty( $choice['showLabels'] ) && ! empty( $choice['label'] ) ) {
						$label = $choice['label'];
					}

					return array(
						'src'        => $choice['image']['src'] ?? '',
						'letterCode' => $letter_code,
						'label'      => $label,
					);
				},
				$value['choices']
			);
		}

		return null;
	}

	/**
	 * Get files from a file field value if present.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return array|null Array of file data if this is a file field, null otherwise.
	 */
	private static function get_files( $value ) {
		if ( is_array( $value ) && isset( $value['type'] ) && $value['type'] === 'file' && ! empty( $value['files'] ) ) {
			return array_map(
				function ( $file ) {
					$preview_url = $file['previewUrl'] ?? null;
					$icon_url    = $file['iconUrl'] ?? null;
					$has_preview = ! empty( $preview_url ) || ! empty( $icon_url );

					return array(
						'name'       => $file['name'] ?? __( 'Attached file', 'jetpack-forms' ),
						'size'       => $file['size'] ?? '',
						'url'        => $file['url'] ?? '',
						// Preview URLs are captured from the DOM for AJAX submissions
						'previewUrl' => $preview_url,
						'iconUrl'    => $icon_url,
						// Boolean flag for easier binding evaluation
						'hasPreview' => $has_preview,
					);
				},
				$value['files']
			);
		}

		return null;
	}

	/**
	 * Helper method to format a raw label string for display, including kses sanitization.
	 *
	 * @param string|null $raw_label The raw label input.
	 * @return string The formatted and kses'd label string, or an empty string if raw_label is empty.
	 */
	public static function escape_and_sanitize_field_label( $raw_label ) {
		if ( empty( $raw_label ) ) {
			return ''; // kses the empty string
		}
		return wp_kses( (string) $raw_label, array() );
	}

	/**
	 * Enforce required block supports UIs for Classic themes.
	 *
	 * @param \WP_Theme_JSON_Data $theme_json_data Theme JSON data object.
	 *
	 * @return \WP_Theme_JSON_Data Updated theme JSON settings.
	 */
	public static function add_theme_json_data_for_classic_themes( $theme_json_data ) {
		if ( wp_is_block_theme() ) {
			return $theme_json_data;
		}

		$data = $theme_json_data->get_data();

		if ( ! isset( $data['settings']['blocks'] ) ) {
			$data['settings']['blocks'] = array();
		}

		$data['settings']['blocks']['jetpack/input'] = array(
			'color'      => array(
				'text'       => true,
				'background' => false,
			),
			'border'     => array(
				'color'  => true,
				'radius' => true,
				'style'  => true,
				'width'  => true,
			),
			'typography' => array(
				'fontFamily'     => true,
				'fontSize'       => true,
				'fontStyle'      => true,
				'fontWeight'     => true,
				'letterSpacing'  => true,
				'lineHeight'     => true,
				'textDecoration' => true,
				'textTransform'  => true,
			),
		);

		// maybe need to add support for jetpack/phone-input

		$data['settings']['blocks']['jetpack/options'] = array(
			'color'  => array(
				'text'       => true,
				'background' => true,
			),
			'border' => array(
				'color'  => true,
				'radius' => true,
				'style'  => true,
				'width'  => true,
			),
		);

		$shared_settings                              = array(
			'color'      => array(
				'text'       => true,
				'background' => false,
			),
			'typography' => array(
				'fontFamily'     => true,
				'fontSize'       => true,
				'fontStyle'      => true,
				'fontWeight'     => true,
				'letterSpacing'  => true,
				'lineHeight'     => true,
				'textDecoration' => true,
				'textTransform'  => true,
			),
		);
		$data['settings']['blocks']['jetpack/label']  = $shared_settings;
		$data['settings']['blocks']['jetpack/option'] = $shared_settings;

		$theme_json_class = get_class( $theme_json_data );
		return new $theme_json_class( $data, 'default' );
	}

	/**
	 * Validate the contact form fields.
	 *
	 * This method checks each field for errors and ensures that at least one field has a value.
	 * If no fields have values and there are no errors, it adds an error indicating that the form is empty.
	 */
	public function validate() {
		$has_value = false;
		// A field hidden by conditional logic was never shown to the visitor, so validating it
		// would block submission on an error they cannot see or clear — most visibly when the
		// hidden field is also required.
		$visibility = $this->get_resolved_field_visibility();

		// Validate the form fields before processing the form.
		foreach ( $this->fields as $field_id => $field ) {
			if ( isset( $visibility[ $field_id ] ) && false === $visibility[ $field_id ] ) {
				continue;
			}

			$field->validate();
			if ( ! $has_value && $field->has_value() ) {
				$has_value = true;
			}
		}

		if ( ! $has_value && ! $this->has_errors() ) {
			$this->add_error( 'empty', __( 'Please fill out at least one field.', 'jetpack-forms' ) );
		}

		$ref_id = $this->get_attribute( 'ref' );
		if ( ! empty( $ref_id ) ) {
			$this->validate_ref( $ref_id );
		}
	}

	/**
	 * Build the form-level conditional-logic context handed to the front end.
	 *
	 * Two maps rather than one: `types` covers every field, because any of them may be the
	 * subject of a rule, while `logic` covers only the few that carry conditions. Emitting
	 * types solely for fields that have logic would leave the evaluator unable to resolve the
	 * subject of most rules, and it ignores rules whose subject it cannot type.
	 *
	 * Returns an empty array when no field uses conditional logic, so the common case adds
	 * nothing to the page.
	 *
	 * @return array Either an empty array or `array( 'types' => ..., 'logic' => ... )`.
	 */
	public function get_conditional_logic_context() {
		$types   = array();
		$logic   = array();
		$formats = array();

		foreach ( $this->fields as $field_id => $field ) {
			$types[ $field_id ] = $field->get_attribute( 'type' );

			$date_format = $field->get_attribute( 'dateformat' );
			if ( ! empty( $date_format ) ) {
				$formats[ $field_id ] = $date_format;
			}

			if ( $field->has_conditional_logic() ) {
				$logic[ $field_id ] = $field->get_attribute( 'conditionallogic' );
			}
		}

		if ( empty( $logic ) || ! Jetpack_Forms::is_conditional_logic_enabled() ) {
			return array();
		}

		return array(
			'types'   => $types,
			'logic'   => $logic,
			// Only date fields appear here; everything else compares without a format.
			'formats' => $formats,
		);
	}

	/**
	 * Resolve which fields are visible for the current submission.
	 *
	 * Computed once and cached: validation and storage both consult it, and letting them
	 * resolve separately would risk them disagreeing about whether a field was shown.
	 *
	 * @return array Map of field id to bool visibility.
	 */
	public function get_resolved_field_visibility() {
		if ( null !== $this->resolved_field_visibility ) {
			return $this->resolved_field_visibility;
		}

		// Without applicable conditions every field is visible, so validation and storage behave
		// exactly as they did before conditional logic existed; callers need no checks of their own.
		if ( ! $this->conditional_logic_applies() ) {
			$this->resolved_field_visibility = array();

			return $this->resolved_field_visibility;
		}

		$this->resolved_field_visibility = $this->compute_field_visibility();

		return $this->resolved_field_visibility;
	}

	/**
	 * Whether any field carries conditions and the site's plan includes the feature.
	 *
	 * The field scan runs first because it is cheaper than the plan check.
	 *
	 * @return bool
	 */
	private function conditional_logic_applies() {
		foreach ( (array) $this->fields as $field ) {
			if ( $field->has_conditional_logic() ) {
				return Jetpack_Forms::is_conditional_logic_enabled();
			}
		}

		return false;
	}

	/**
	 * Resolve which fields are visible, without caching.
	 *
	 * @return array Map of field id to bool visibility.
	 */
	private function compute_field_visibility() {
		if ( ! is_array( $this->fields ) || empty( $this->fields ) ) {
			return array();
		}

		$descriptors = array();
		$values      = array();

		foreach ( $this->fields as $field_id => $field ) {
			$descriptors[ $field_id ] = array(
				'logic'  => $field->get_attribute( 'conditionallogic' ),
				'type'   => $field->get_attribute( 'type' ),
				// A date field's value is written in its own format, and the comparison has
				// to read it the same way the datepicker wrote it.
				'format' => $field->get_attribute( 'dateformat' ),
			);

			// Resolve the value exactly as the field itself does when rendering: submitted
			// value first, then a `?field_id=value` query parameter, then the configured
			// default, then the logged-in user's details. Reading $_POST alone would make a
			// prefilled form resolve against an empty one, so a field the visitor can already
			// see satisfying a condition would render hidden and then flash into view.
			$values[ $field_id ] = $field->get_conditional_logic_value();
		}

		return Conditional_Logic::resolve_visibility( $descriptors, $values );
	}

	/**
	 * Validate the form reference.
	 *
	 * @param int $ref The form reference ID.
	 */
	public function validate_ref( $ref ) {
		$form_post = get_post( $ref );
		if ( ! $form_post || self::POST_TYPE !== $form_post->post_type ) {
			$this->add_error( 'invalid_ref', __( 'Invalid form reference.', 'jetpack-forms' ) );
			return;
		}
		if ( $form_post->post_status !== 'publish' ) {
			$this->add_error( 'unpublished_form', __( 'Invalid form reference.', 'jetpack-forms' ) );
			return;
		}
	}

	/**
	 * Reset the static errors for the contact form.
	 *
	 * @param string $id The ID of the contact form to reset errors for. If null, resets all static errors.
	 *
	 * This method is used to clear the static errors stored in the class.
	 */
	public static function reset_errors( $id = null ) {
		if ( $id && ( isset( self::$static_errors[ $id ] ) || isset( self::$submission_errors[ $id ] ) ) ) {
			unset( self::$static_errors[ $id ], self::$submission_errors[ $id ] );
			return;
		}
		self::$static_errors          = array();
		self::$submission_errors      = array();
		self::$submission_error_shown = false;
	}

	/**
	 * Add an error to the contact form.
	 *
	 * @param string $error_code    The error code.
	 * @param string $error_message The error message.
	 */
	public function add_error( $error_code, $error_message ) {
		$id = $this->get_attribute( 'id' );
		if ( ! isset( self::$static_errors[ $id ] ) ) {
			self::$static_errors[ $id ] = Form_Submission_Error::validation_error( $error_code, $error_message );
		} else {
			// If we already have errors, add this error to the existing Form_Submission_Error
			self::$static_errors[ $id ]->add( $error_code, $error_message );
		}
		$this->errors = self::$static_errors[ $id ];
	}

	/**
	 * Set the error a form shows when it renders again after a failed submission.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $id            The form ID.
	 * @param string $error_message The error message, shown to the visitor.
	 */
	public static function set_submission_error( $id, $error_message ) {
		self::$submission_errors[ $id ] = $error_message;
		add_action( 'wp_footer', array( __CLASS__, 'render_unshown_submission_errors' ) );
	}

	/**
	 * Print the submission error at the end of the page when the form did not render again to show it.
	 *
	 * @since $$next-version$$
	 */
	public static function render_unshown_submission_errors() {
		if ( self::$submission_errors && ! self::$submission_error_shown ) {
			echo self::render_error_messages( self::$submission_errors ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the method.
		}
	}

	/**
	 * Render the errors of a full-page submission.
	 *
	 * @param string[] $messages The error messages.
	 * @return string HTML. `autofocus` scrolls to the errors and announces them, even without JavaScript.
	 */
	private static function render_error_messages( $messages ) {
		$html = "<div class='form-error' tabindex='-1' autofocus data-wp-bind--hidden='context.submissionSuccess'>\n<h3>" . esc_html__( 'Error!', 'jetpack-forms' ) . "</h3>\n<ul class='form-errors'>\n";
		foreach ( $messages as $message ) {
			$html .= "\t<li class='form-error-message'>" . esc_html( $message ) . "</li>\n";
		}
		return $html . "</ul>\n</div>\n\n";
	}

	/**
	 * Check if the contact form has errors.
	 *
	 * @return bool True if the contact form has errors, false otherwise.
	 */
	public function has_errors() {
		$id = $this->get_attribute( 'id' );
		if ( ! isset( self::$static_errors[ $id ] ) ) {
			return false;
		}
		return is_wp_error( self::$static_errors[ $id ] ) && ! empty( self::$static_errors[ $id ]->get_error_codes() );
	}

	/**
	 * Get the error messages of the contact form.
	 *
	 * @return array The errors of the contact form.
	 */
	public function get_error_messages() {
		if ( ! $this->has_errors() ) {
			return array();
		}
		$id = $this->get_attribute( 'id' );
		return self::$static_errors[ $id ]->get_error_messages();
	}

	/**
	 * Get the confirmation type of the contact form from the deprecated customThankyou attribute.
	 *
	 * @return string The confirmation type of the contact form.
	 */
	public function get_confirmation_type() {
		// Backward compat: customThankyou 'redirect' takes precedence for old forms
		if ( 'redirect' === $this->get_attribute( 'customThankyou' ) ) {
			return 'redirect';
		}

		return $this->get_attribute( 'confirmationType' );
	}

	/**
	 * The fields a form with no fields of its own shows, the same as the original Grunion v1 form.
	 *
	 * @since 8.6.0
	 *
	 * @param bool $show_subject Whether to include a Subject field.
	 * @return array[] Each field's `type`, `label` and `required`.
	 */
	public static function get_default_fields( $show_subject = false ) {
		$fields = array(
			array(
				'type'     => 'name',
				'label'    => __( 'Name', 'jetpack-forms' ),
				'required' => true,
			),
			array(
				'type'     => 'email',
				'label'    => __( 'Email', 'jetpack-forms' ),
				'required' => true,
			),
			array(
				'type'     => 'url',
				'label'    => __( 'Website', 'jetpack-forms' ),
				'required' => false,
			),
		);
		if ( $show_subject ) {
			$fields[] = array(
				'type'     => 'subject',
				'label'    => __( 'Subject', 'jetpack-forms' ),
				'required' => false,
			);
		}
		$fields[] = array(
			'type'     => 'textarea',
			'label'    => __( 'Message', 'jetpack-forms' ),
			'required' => false,
		);
		return $fields;
	}

	/**
	 * Get the disable summary of the contact form from the deprecated customThankyou attribute.
	 *
	 * @return string The disable summary of the contact form.
	 */
	public function get_disable_summary() {
		$disable_summary = $this->get_attribute( 'disableSummary' );
		$custom_thankyou = $this->get_attribute( 'customThankyou' );

		if ( '' === $disable_summary ) {
			$disable_summary = 'noSummary' === $custom_thankyou || 'message' === $custom_thankyou;
		}

		return $disable_summary;
	}
}
