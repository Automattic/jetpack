<?php
/**
 * Opt-in Live Chat view for the Forms dashboard.
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\Jetpack\Forms\Dashboard;

use Automattic\Jetpack\Forms\Jetpack_Forms;

/** Loads the view when the host provides a server-authorized configuration. */
final class Live_Chat {
	private const PAGE = 'jetpack-forms-responses-wp-admin';
	private const LINK = 'admin.php?page=' . self::PAGE . '&p=/live-chat';

	/** Register the frontend and administrative entry points. */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( self::class, 'visitor' ) );
		add_action( self::PAGE . '_init', array( self::class, 'route' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ), 999 );
		add_filter( 'submenu_file', array( self::class, 'highlight_menu' ), 1000 );
	}

	private static function config( $operator ) {
		/**
		 * Provide an AJAX endpoint, an action and an operator nonce.
		 *
		 * The host checks eligibility before returning data and independently
		 * enforces permissions on every request to the supplied endpoint.
		 *
		 * @param array|null $config Null disables the view.
		 * @param bool       $operator Whether this is the operator view.
		 */
		$config = apply_filters( 'jetpack_forms_live_chat_config', null, $operator );
		return is_array( $config ) && ! empty( $config['endpoint'] ) && ! empty( $config['action'] ) ? $config : null;
	}

	private static function assets( $config, $operator ) {
		$url = Jetpack_Forms::assets_url() . '/live-chat/';
		wp_enqueue_style( 'jetpack-forms-live-chat', $url . 'chat.css', array(), Jetpack_Forms::PACKAGE_VERSION );
		wp_enqueue_script( 'jetpack-forms-live-chat', $url . 'chat.js', $operator ? array( 'wp-element', 'wp-components', 'wp-i18n' ) : array( 'wp-i18n' ), Jetpack_Forms::PACKAGE_VERSION, true );
		wp_set_script_translations( 'jetpack-forms-live-chat', 'jetpack-forms' );
		wp_localize_script(
			'jetpack-forms-live-chat',
			'jlcConfig',
			array(
				'endpoint' => $config['endpoint'],
				'action'   => $config['action'],
				'nonce'    => $operator ? $config['nonce'] : '',
				'name'     => get_bloginfo( 'name' ),
			)
		);
	}

	/** Load the widget on an eligible site. */
	public static function visitor() {
		$config = self::config( false );
		if ( $config && ! is_feed() ) {
			self::assets( $config, false );
		}
	}

	/** Extend the Forms route registry. */
	public static function route() {
		$config = self::config( true );
		if ( ! $config || empty( $config['nonce'] ) ) {
			return;
		}
		self::assets( $config, true );
		wp_register_script_module(
			'jetpack-forms/live-chat',
			Jetpack_Forms::assets_url() . '/live-chat/stage.js',
			array(),
			Jetpack_Forms::PACKAGE_VERSION
		);
		jetpack_forms_register_jetpack_forms_responses_wp_admin_route( '/live-chat', 'jetpack-forms/live-chat' );
	}

	/** Link to Live Chat in the Jetpack menu. */
	public static function menu() {
		if ( self::config( true ) ) {
			add_submenu_page( 'jetpack', __( 'Live Chat', 'jetpack-forms' ), __( 'Live Chat', 'jetpack-forms' ), 'manage_options', self::LINK );
		}
	}

	/** Keep the Live Chat menu item selected when its Forms route is open. */
	public static function highlight_menu( $file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		if ( ( $_GET['page'] ?? '' ) === self::PAGE && ( $_GET['p'] ?? '' ) === '/live-chat' && self::config( true ) ) {
			return self::LINK;
		}
		return $file;
	}
}
