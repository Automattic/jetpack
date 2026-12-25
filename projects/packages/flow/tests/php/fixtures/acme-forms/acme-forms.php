<?php
/**
 * Plugin Name: Acme Forms - Contact Form Builder
 * Version: 1.0
 *
 * Read by the hook scanner's tests, never loaded.
 *
 * @package automattic/jetpack-flow
 */

// phpcs:disable -- Sample code for the scanner.

// A hook named in a comment must be ignored: do_action( 'acme_forms_commented', $x ).
$text = "do_action( 'acme_forms_in_string', 1 )";

/**
 * Fires before a form renders.
 *
 * @param array $form Form.
 */
do_action( 'acme_forms_before_render', $form );

/**
 * Fires after a submission has been saved. More detail here.
 *
 * @param array $fields Fields.
 */
do_action( 'acme_forms_entry_saved', $this->get_fields( $a, $b ), $entry['id'] );

$settings = apply_filters( 'acme_forms_settings', $settings );

do_action( 'acme_forms_status_' . $status['to'], $entry_id );
do_action( "acme_forms_{$form_id}_done", $entry_id );
do_action( $dynamic, $entry_id );

const HOOK_PAID = 'acme_forms_paid';
$wp->doAction( Acme::HOOK_PAID, $payment );

$name = array( 'acme_forms_wrapped', $form_id );
acme_do_action( $name, $entry );
