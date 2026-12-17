<?php
/**
 * Admin connection notices.
 *
 * @package automattic/jetpack-admin-ui
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Terms_Of_Service;
use Automattic\Jetpack\Tracking;

/**
 * Admin connection notices.
 *
 * @phan-constructor-used-for-side-effects
 */
class Connection_Notice {

	/**
	 * Whether the class has been initialized.
	 *
	 * @var bool
	 */
	private static $is_initialized = false;

	/**
	 * The constructor.
	 */
	public function __construct() {
		if ( ! static::$is_initialized ) {
			add_action( 'current_screen', array( $this, 'initialize_notices' ) );
			static::$is_initialized = true;
		}
	}

	/**
	 * Initialize the notices if needed.
	 *
	 * @param \WP_Screen $screen WP Core's screen object.
	 *
	 * @return void
	 */
	public function initialize_notices( $screen ) {
		if ( in_array(
			$screen->id,
			array(
				'jetpack_page_akismet-key-config',
				'admin_page_jetpack_modules',
			),
			true
		) ) {
			return;
		}

		/*
		 * phpcs:disable WordPress.Security.NonceVerification.Recommended
		 *
		 * This function is firing within wp-admin and checks (below) if it is in the midst of a deletion on the users
		 * page. Nonce will be already checked by WordPress, so we do not need to check ourselves.
		 */

		if ( isset( $screen->base ) && 'users' === $screen->base
			&& isset( $_REQUEST['action'] ) && 'delete' === $_REQUEST['action']
		) {
			add_action( 'admin_notices', array( $this, 'delete_user_update_connection_owner_notice' ) );
		}
	}

	/**
	 * This is an entire admin notice dedicated to messaging and handling of the case where a user is trying to delete
	 * the connection owner.
	 */
	public function delete_user_update_connection_owner_notice() {
		// Get connection owner or bail.
		$connection_manager  = new Manager();
		$connection_owner_id = $connection_manager->get_connection_owner_id();
		if ( ! $connection_owner_id ) {
			return;
		}
		$connection_owner_userdata = get_userdata( $connection_owner_id );

		// Bail if we're not trying to delete connection owner.
		$user_ids_to_delete = array();
		if ( isset( $_REQUEST['users'] ) ) {
			$user_ids_to_delete = array_map( 'sanitize_text_field', (array) wp_unslash( $_REQUEST['users'] ) );
		} elseif ( isset( $_REQUEST['user'] ) ) {
			$user_ids_to_delete[] = sanitize_text_field( wp_unslash( $_REQUEST['user'] ) );
		}

		// phpcs:enable
		$user_ids_to_delete        = array_map( 'absint', $user_ids_to_delete );
		$deleting_connection_owner = in_array( $connection_owner_id, (array) $user_ids_to_delete, true );
		if ( ! $deleting_connection_owner ) {
			return;
		}

		// Bail if they're trying to delete themselves to avoid confusion.
		if ( get_current_user_id() === $connection_owner_id ) {
			return;
		}

		// Core refuses the delete anyway, as on WordPress.com on Atomic.
		if ( ! current_user_can( 'delete_user', $connection_owner_id ) ) {
			return;
		}

		$tracking = new Tracking();

		// Track it!
		if ( method_exists( $tracking, 'record_user_event' ) ) {
			$tracking->record_user_event( 'delete_connection_owner_notice_view' );
		}

		$user = $connection_owner_userdata instanceof \WP_User ? esc_html( $connection_owner_userdata->data->user_login ) : '';

		echo "<div class='notice notice-warning' id='jetpack-notice-switch-connection-owner'>";
		echo '<h2>' . esc_html__( 'Important notice about your Jetpack connection:', 'jetpack-connection' ) . '</h2>';
		echo '<p class="jetpack-notice-switch-connection-owner__warning">' . sprintf(
			/* translators: WordPress User, if available. */
			esc_html__( 'Warning! You are about to delete the Jetpack connection owner (%s) for this site, which may cause some of your Jetpack features to stop working.', 'jetpack-connection' ),
			esc_html( $user )
		) . '</p>';

		$may_change_owner = $connection_manager->current_user_may_change_owner();
		$support_link     = '<a href="' . esc_url( Redirect::get_url( 'jetpack-contact-support' ) ) . '" target="_blank" rel="noopener noreferrer">';
		$link_close       = '<span aria-hidden="true" style="display:inline-block">&nbsp;↗</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'jetpack-connection' ) . '</span></a>';
		$link_html        = array(
			'a'    => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
				'style'       => true,
			),
		);

		if ( ! $may_change_owner ) {
			echo '<p>';
			echo wp_kses(
				sprintf(
					/* translators: %1$s opens a link to contact Jetpack support and %2$s closes it. Place them around the words to link. */
					esc_html__( 'The connection owner cannot be changed from this page. Please %1$scontact our support team%2$s before deleting this user.', 'jetpack-connection' ),
					$support_link,
					$link_close
				),
				$link_html
			);
			echo '</p>';
		} elseif ( ! $connection_manager->is_user_connected( get_current_user_id() ) ) {
			echo '<p>' . esc_html__( 'Every Jetpack site needs at least one connected admin for the features to work properly. Connect your WordPress.com account to change the connection owner. You will return to the Users screen, where you can delete this user again.', 'jetpack-connection' ) . '</p>';
			// Back to the list rather than here: this screen's `bulk-users` nonce must not travel through WordPress.com.
			$connect_url = $connection_manager->get_authorization_url( null, admin_url( 'users.php' ), 'delete_connection_owner_notice' );
			echo "<a href='" . esc_url( $connect_url ) . "' class='button-primary'>" . esc_html__( 'Connect to WordPress.com', 'jetpack-connection' ) . '</a>';
		} else {
			// Core never deletes the current user, so they stay a candidate.
			$deleted_with_owner = array_values( array_diff( $user_ids_to_delete, array( get_current_user_id() ) ) );
			echo '<div id="jetpack-delete-owner-notice-transfer" class="jetpack-notice-switch-connection-owner__transfer" data-exclude-candidates="' . esc_attr( (string) wp_json_encode( $deleted_with_owner, JSON_UNESCAPED_SLASHES ) ) . '"></div>';
			$this->enqueue_transfer_script();
		}

		echo '<p>';
		echo wp_kses(
			sprintf(
				/* translators: %1$s opens a link to the support doc about the connection owner and %2$s closes it. Place them around the words to link. */
				esc_html__( '%1$sLearn more about the connection owner%2$s and what will break if you do not have one.', 'jetpack-connection' ),
				'<a href="' . esc_url( Redirect::get_url( 'jetpack-support-primary-user' ) ) . '" target="_blank" rel="noopener noreferrer">',
				$link_close
			),
			$link_html
		);
		echo '</p>';

		// The body above already sends them to support.
		if ( $may_change_owner ) {
			echo '<p>';
			echo wp_kses(
				sprintf(
					/* translators: %1$s opens a link to contact Jetpack support and %2$s closes it. Place them around the words to link. */
					esc_html__( 'As always, feel free to %1$scontact our support team%2$s if you have any questions.', 'jetpack-connection' ),
					$support_link,
					$link_close
				),
				$link_html
			);
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * Enqueue the script that mounts the transfer flow into the notice.
	 *
	 * The notice prints on `admin_notices`, after `admin_enqueue_scripts` has run, so the script goes in the footer.
	 *
	 * @return void
	 */
	private function enqueue_transfer_script() {
		if ( ( new Tracking() )->should_enable_tracking( new Terms_Of_Service(), new Status() ) ) {
			Tracking::register_tracks_functions_scripts();
			wp_enqueue_script( 'jp-tracks' );
		}

		Assets::register_script(
			'jetpack-connection-delete-owner-notice',
			'../dist/jetpack-connection-delete-owner-notice.js',
			__FILE__,
			array(
				'in_footer'  => true,
				'textdomain' => 'jetpack-connection',
				'enqueue'    => true,
			)
		);
		// The analytics package adds blog_id to every event from this global; same line as Initial_State::render().
		wp_add_inline_script(
			'jetpack-connection-delete-owner-notice',
			sprintf( 'window.jpTracksContext = window.jpTracksContext || {}; window.jpTracksContext.blog_id = %d;', \Jetpack_Options::get_option( 'id', 0 ) ),
			'before'
		);
		// Also loads the transfer flow's stylesheet, which a script dependency doesn't.
		Assets::enqueue_script( 'jetpack-connection' );
	}
}
