<?php
/**
 * One-time links for entering a service's keys.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Lets someone chatting with an AI app enter keys on their own site, so the keys never pass through the chat.
 *
 * Only an administrator can make a link or use it. It works once and expires soon.
 */
class Connection_Link {

	const QUERY_ARG = 'jetpack_flow_connect';

	const TRANSIENT = 'jetpack_flow_link_';

	const LIFETIME = 15 * MINUTE_IN_SECONDS;

	/**
	 * Shows and hides keys, and the form's loading state. The only script the page's security policy lets run.
	 *
	 * The timeout matters: a browser leaves out fields that are disabled before it has collected the form.
	 */
	const SCRIPT = 'const f=document.querySelector("form");if(f){const keys=f.querySelectorAll("[data-reveal]");const set=(b,on)=>{document.getElementById(b.dataset.reveal).type=on?"text":"password";b.setAttribute("aria-pressed",on)};keys.forEach(b=>{b.hidden=false;b.onclick=()=>set(b,b.getAttribute("aria-pressed")!=="true")});const busy=on=>{f.classList.toggle("is-busy",on);f.querySelectorAll("input,button").forEach(e=>{e.disabled=on});const s=f.querySelector("[role=status]");s.textContent=on?s.dataset.text:""};f.addEventListener("submit",()=>{keys.forEach(b=>set(b,false));setTimeout(()=>busy(true))});addEventListener("pageshow",()=>busy(false))}';

	/**
	 * Hook the page.
	 *
	 * @return void
	 */
	public static function init() {
		// Before the theme, so its scripts, analytics and page caches never see the page.
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_show_page' ) );
	}

	/**
	 * Make a link.
	 *
	 * @param string $service Service ID, when adding a connection.
	 * @param int    $id      Connection to change, or 0 to add one.
	 * @return array{url:string,expires:string}|\WP_Error
	 */
	public static function create( $service, $id = 0 ) {
		if ( $id ) {
			$connection = Connection_Store::get( $id );
			if ( ! $connection ) {
				return Connection_Store::not_found();
			}
			$service = $connection['integration'];
		}
		$integration = Connection_Store::connectable( $service );
		if ( is_wp_error( $integration ) ) {
			return $integration;
		}

		$token = bin2hex( random_bytes( 32 ) );
		$link  = array(
			'service' => $service,
			'id'      => $id,
			'user'    => get_current_user_id(),
			'expires' => time() + self::LIFETIME,
		);
		set_transient( self::key( $token ), $link, self::LIFETIME );
		return array(
			'url'     => add_query_arg( self::QUERY_ARG, $token, home_url( '/' ) ),
			'expires' => gmdate( 'c', $link['expires'] ),
		);
	}

	/**
	 * A link that can still be used.
	 *
	 * @param string $token Token from the URL.
	 * @return array|null
	 */
	private static function get( $token ) {
		$link = get_transient( self::key( $token ) );
		// Someone who lost access must not keep a way in.
		return is_array( $link ) && $link['expires'] > time() && user_can( $link['user'], Flow::CAPABILITY ) ? $link : null;
	}

	/**
	 * Check the keys with the service and save them. Refused keys are not saved, and the link stays usable.
	 *
	 * @param string $token  Token from the URL.
	 * @param array  $fields Values keyed by connection field name.
	 * @return array|\WP_Error The saved connection.
	 */
	public static function submit( $token, $fields ) {
		if ( ! Flow::current_user_can_manage() ) {
			return self::forbidden();
		}
		$link = self::get( $token );
		// Deleting first means that of two requests at once, only one gets through.
		if ( ! $link || ! delete_transient( self::key( $token ) ) ) {
			return self::expired();
		}

		// A blank field keeps the value being changed.
		$fields = array_filter( array_map( 'trim', array_filter( $fields, 'is_string' ) ), 'strlen' );
		$result = Connection_Store::check( $link['service'], $link['id'], $fields );
		if ( ! is_wp_error( $result ) ) {
			$result = $link['id']
				? Connection_Store::update( $link['id'], $fields )
				: Connection_Store::create( $link['service'], $fields );
		}
		if ( is_wp_error( $result ) ) {
			set_transient( self::key( $token ), $link, max( 1, $link['expires'] - time() ) );
		}
		return $result;
	}

	/**
	 * Show the page when the request is for a link.
	 *
	 * @return void
	 */
	public static function maybe_show_page() {
		// phpcs:disable WordPress.Security.NonceVerification -- The secret token in the link does a nonce's job.
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) || ! is_string( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}
		$token = sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) );
		if ( ! is_user_logged_in() ) {
			nocache_headers();
			wp_safe_redirect( wp_login_url( add_query_arg( self::QUERY_ARG, $token, home_url( '/' ) ) ) );
			exit;
		}
		$allowed = Flow::current_user_can_manage();
		$link    = $allowed ? self::get( $token ) : null;
		$result  = $allowed ? null : self::forbidden();
		switch_to_user_locale( get_current_user_id() );
		if ( $link ) {
			if ( isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ) {
				$result = self::submit( $token, wp_unslash( $_POST['fields'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys are kept verbatim; the store sanitizes the rest.
			}
		}
		// phpcs:enable

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		status_header( $link ? 200 : ( $allowed ? 410 : 403 ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: default-src 'none'; script-src 'sha256-" . base64_encode( hash( 'sha256', self::SCRIPT, true ) ) . "'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The format CSP hashes use.
		echo self::page( $link, $result ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in page().
		exit;
	}

	/**
	 * The page.
	 *
	 * @param array|null           $link   Link, or null when it cannot be used.
	 * @param array|\WP_Error|null $result Result of submitting the form, if it was.
	 * @return string HTML.
	 */
	private static function page( $link, $result ) {
		$integration = $link ? Integrations::get( $link['service'] ) : null;
		if ( ! $link || ! $integration ) {
			$error = $result instanceof \WP_Error ? $result : self::expired();
			$title = __( 'This link does not work', 'jetpack-flow-pkg' );
			$body  = '<p>' . esc_html( $error->get_error_message() ) . '</p>';
		} elseif ( is_array( $result ) ) {
			/* translators: %s: service name, such as WhatsApp. */
			$title = sprintf( __( '%s is connected', 'jetpack-flow-pkg' ), $integration->label() );
			/* translators: %s: name of the connection. */
			$body = '<p>' . esc_html( sprintf( __( 'It is saved as “%s”.', 'jetpack-flow-pkg' ), $result['label'] ) ) . '</p>'
				. '<p>' . esc_html__( 'You can close this page and go back to your chat.', 'jetpack-flow-pkg' ) . '</p>';
		} else {
			/* translators: %s: service name, such as WhatsApp. */
			$title = sprintf( __( 'Connect %s', 'jetpack-flow-pkg' ), $integration->label() );
			$body  = self::form( $integration, $link, $result );
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title ) . '</title><style>'
			. ':root{color-scheme:light dark}body{font:16px/1.5 system-ui,sans-serif;max-inline-size:26rem;margin:4rem auto;padding:0 1.25rem}h1{font-size:1.5rem}'
			. 'label{display:block;font-weight:600;margin-block-start:1.25rem}input{box-sizing:border-box;inline-size:100%;font:inherit;padding:.6rem;margin-block-start:.25rem}'
			. 'small{display:block;margin-block-start:.25rem}button{font:inherit;font-weight:600;padding:.6rem 1.25rem;margin-block-start:1.5rem}.key{position:relative}.key input{padding-inline-end:3rem}.key button{position:absolute;inset-block:.25rem 0;inset-inline-end:0;inline-size:3rem;margin:0;padding:0;border:0;background:none;color:inherit;cursor:pointer}.key button[hidden]{display:none}.key svg{display:block;margin:auto}[aria-pressed=true] .slash{display:none}'
			// The spinner matches the loading Button in @wordpress/ui, which this page cannot load.
			. '[type=submit]{position:relative}.spinner{display:none;position:absolute;inset:0;margin:auto;inline-size:16px;block-size:16px;overflow:visible;color:CanvasText}.spinner path{fill:transparent;stroke:currentColor;stroke-width:2.75;stroke-linecap:round;transform-origin:50% 50%;animation:spin 1.4s linear infinite both}@keyframes spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}@media(prefers-reduced-motion){.spinner path{animation:none}}'
			. '.is-busy .spinner{display:block}.is-busy .label{opacity:0}.status{position:absolute;inline-size:1px;block-size:1px;overflow:hidden;clip-path:inset(50%)}'
			. '.error{border-inline-start:4px solid #d63638;padding-inline-start:.75rem}'
			. '</style></head><body><main><p>' . esc_html( get_bloginfo( 'name', 'display' ) . ' · ' . $host ) . '</p><h1>' . esc_html( $title ) . '</h1>' . $body . '</main><script>' . self::SCRIPT . '</script></body></html>';
	}

	/**
	 * The form.
	 *
	 * @param Integration    $integration Service.
	 * @param array          $link        Link.
	 * @param \WP_Error|null $error       Why the last try failed.
	 * @return string HTML.
	 */
	private static function form( $integration, $link, $error ) {
		$html     = '<p>' . esc_html__( 'Your keys are saved encrypted on this site. They are not sent to the chat.', 'jetpack-flow-pkg' ) . '</p>';
		$sends_to = $integration instanceof Custom_Service ? $integration->details()['sends_to'] : array();
		if ( $sends_to ) {
			/* translators: %s: list of domains. */
			$html .= '<p>' . esc_html( sprintf( __( 'This site will send them only to: %s', 'jetpack-flow-pkg' ), implode( ', ', $sends_to ) ) ) . '</p>';
		}
		if ( $error ) {
			$html .= '<p class="error" role="alert">' . esc_html( $error->get_error_message() ) . '</p>';
		}
		$html .= '<form method="post" autocomplete="off">';
		foreach ( $integration->connection_fields() as $field ) {
			$id    = 'field-' . $field['name'];
			$html .= sprintf(
				'<label for="%1$s">%2$s</label><div class="key"><input id="%1$s" name="fields[%3$s]" type="%4$s" autocomplete="off" autocapitalize="none" spellcheck="false"%5$s%6$s>%8$s</div>%7$s',
				esc_attr( $id ),
				esc_html( $field['label'] ),
				esc_attr( $field['name'] ),
				empty( $field['secret'] ) ? 'text' : 'password',
				! empty( $field['required'] ) && ! $link['id'] ? ' required' : '',
				empty( $field['help'] ) ? '' : ' aria-describedby="' . esc_attr( $id ) . '-help"',
				empty( $field['help'] ) ? '' : '<small id="' . esc_attr( $id ) . '-help">' . esc_html( $field['help'] ) . self::guide_link( $field ) . '</small>',
				empty( $field['secret'] ) ? '' : self::reveal_button( $id, $field['label'] )
			);
		}
		if ( $link['id'] ) {
			$html .= '<p>' . esc_html__( 'Leave a field empty to keep its saved value.', 'jetpack-flow-pkg' ) . '</p>';
		}
		return $html . '<button type="submit"><span class="label">' . esc_html__( 'Connect', 'jetpack-flow-pkg' ) . '</span><svg class="spinner" viewBox="0 0 24 24" aria-hidden="true"><path d="m 12 0 a 12 12 0 0 1 0 24"/></svg></button>'
			. '<span class="status" role="status" data-text="' . esc_attr__( 'Connecting…', 'jetpack-flow-pkg' ) . '"></span></form>';
	}

	/**
	 * Link to the service's own guide to finding a value.
	 *
	 * @param array $field Connection field.
	 * @return string HTML.
	 */
	private static function guide_link( $field ) {
		return empty( $field['help_url'] ) ? '' : sprintf(
			' <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( $field['help_url'] ),
			/* translators: %s: link text, such as Setup guide. */
			esc_html( sprintf( __( '%s (opens in a new tab)', 'jetpack-flow-pkg' ), $field['help_link'] ?? __( 'Setup guide', 'jetpack-flow-pkg' ) ) )
		);
	}

	/**
	 * Button that shows or hides a key. Hidden until the script runs, as it does nothing without it.
	 *
	 * @param string $id    ID of the input.
	 * @param string $label Field name.
	 * @return string HTML.
	 */
	private static function reveal_button( $id, $label ) {
		return sprintf(
			'<button type="button" hidden data-reveal="%s" aria-pressed="false" aria-label="%s"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M3 12c2-4 5.500-6 9-6s7 2 9 6c-2 4-5.500 6-9 6s-7-2-9-6z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M5 19 19 5"/></svg></button>',
			esc_attr( $id ),
			/* translators: %s: field name, such as Access token. */
			esc_attr( sprintf( __( 'Show %s', 'jetpack-flow-pkg' ), $label ) )
		);
	}

	/**
	 * Error for someone who may not connect services.
	 *
	 * @return \WP_Error
	 */
	private static function forbidden() {
		return new \WP_Error( 'link_forbidden', __( 'Only an administrator of this site can connect services. Sign in as one and open the link again.', 'jetpack-flow-pkg' ), array( 'status' => 403 ) );
	}

	/**
	 * Error for a link that is unknown, used or too old.
	 *
	 * @return \WP_Error
	 */
	private static function expired() {
		return new \WP_Error( 'link_expired', __( 'It has expired or was already used. Ask for a new link in your chat.', 'jetpack-flow-pkg' ), array( 'status' => 410 ) );
	}

	/**
	 * Where a link is stored. Hashed, so reading the database does not reveal usable links.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function key( $token ) {
		return self::TRANSIENT . hash( 'sha256', $token );
	}
}
