<?php
/**
 * Admin connection notices.
 *
 * @package automattic/jetpack-admin-ui
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Roles;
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
		$is_deleting = isset( $_REQUEST['action'] ) && 'delete' === $_REQUEST['action'];
		// phpcs:enable

		if ( isset( $screen->base ) && 'users' === $screen->base && $is_deleting ) {
			add_action( 'admin_notices', array( $this, 'delete_user_update_connection_owner_notice' ) );
		} elseif ( isset( $screen->base ) && in_array( $screen->base, array( 'users', 'user-edit' ), true ) && ! is_network_admin() ) {
			add_action( 'admin_notices', array( $this, 'demote_user_update_connection_owner_notice' ) );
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

		// Bail if we're not trying to delete connection owner.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Core checks the nonce of the deletion this screen confirms.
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

		$this->render_owner_notice(
			$connection_manager,
			array(
				/* translators: WordPress User, if available. */
				'warning'       => __( 'Warning! You are about to delete the Jetpack connection owner (%s) for this site, which may cause some of your Jetpack features to stop working.', 'jetpack-connection' ),
				/* translators: %1$s opens a link to contact Jetpack support and %2$s closes it. Place them around the words to link. */
				'cannot_change' => __( 'The connection owner cannot be changed from this page. Please %1$scontact our support team%2$s before deleting this user.', 'jetpack-connection' ),
				'connect'       => __( 'Every Jetpack site needs at least one connected admin for the features to work properly. Connect your WordPress.com account to change the connection owner. You will return to the Users screen, where you can delete this user again.', 'jetpack-connection' ),
				'from'          => 'delete_connection_owner_notice',
				// Back to the list rather than here: this screen's `bulk-users` nonce must not travel through WordPress.com.
				'return_url'    => admin_url( 'users.php' ),
				// Core never deletes the current user, so they stay a candidate.
				'exclude'       => array_values( array_diff( $user_ids_to_delete, array( get_current_user_id() ) ) ),
			)
		);
	}

	/**
	 * A hidden notice for the case where a user is about to demote the connection owner, which the script shows when the role change is submitted.
	 */
	public function demote_user_update_connection_owner_notice() {
		$connection_manager  = new Manager();
		$connection_owner_id = $connection_manager->get_connection_owner_id();
		if ( ! $connection_owner_id ) {
			return;
		}

		// Core doesn't offer a user a role change of their own on these screens.
		if ( get_current_user_id() === $connection_owner_id || ! current_user_can( 'promote_user', $connection_owner_id ) ) {
			return;
		}

		$return_url = admin_url( 'users.php' );
		if ( 'user-edit' === get_current_screen()->base ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the screen's user; nothing is changed.
			if ( ! isset( $_REQUEST['user_id'] ) || absint( $_REQUEST['user_id'] ) !== $connection_owner_id ) {
				return;
			}
			$return_url = add_query_arg( 'user_id', $connection_owner_id, admin_url( 'user-edit.php' ) );
		}

		// An owner who already lost administrator has nothing left to lose, and another notice covers that.
		$admin_cap = ( new Roles() )->translate_role_to_cap( 'administrator' );
		if ( ! $admin_cap || ! user_can( $connection_owner_id, $admin_cap ) ) {
			return;
		}

		$admin_roles = array();
		foreach ( wp_roles()->roles as $role => $details ) {
			if ( ! empty( $details['capabilities'][ $admin_cap ] ) ) {
				$admin_roles[] = $role;
			}
		}

		$this->render_owner_notice(
			$connection_manager,
			array(
				/* translators: WordPress User, if available. */
				'warning'       => __( 'Warning! You are about to change the role of the Jetpack connection owner (%s) for this site, which may cause some of your Jetpack features to stop working.', 'jetpack-connection' ),
				/* translators: %1$s opens a link to contact Jetpack support and %2$s closes it. Place them around the words to link. */
				'cannot_change' => __( 'The connection owner cannot be changed from this page. Please %1$scontact our support team%2$s before changing this user\'s role.', 'jetpack-connection' ),
				'connect'       => __( 'Every Jetpack site needs at least one connected admin for the features to work properly. Connect your WordPress.com account to change the connection owner. You will return to this screen, where you can change this user\'s role again.', 'jetpack-connection' ),
				'from'          => 'demote_connection_owner_notice',
				'return_url'    => $return_url,
				'demote'        => array(
					'owner'       => $connection_owner_id,
					'admin_roles' => $admin_roles,
				),
			)
		);
	}

	/**
	 * Render the notice about deleting or demoting the connection owner.
	 *
	 * @param Manager $connection_manager The connection manager.
	 * @param array   $args {
	 *     The action's copy and settings.
	 *
	 *     @type string $warning       The warning, with a `%s` for the owner's login.
	 *     @type string $cannot_change The body where the owner can't be changed, with `%1$s` and `%2$s` around the support link.
	 *     @type string $connect       The body for a viewer who must connect first.
	 *     @type string $from          The `from` the connect link sends.
	 *     @type string $return_url    Where the connect flow returns to.
	 *     @type int[]  $exclude       Users who can't take over. Optional.
	 *     @type array  $demote        The owner's ID and the administrator roles, for a notice the script shows on a role change. Optional.
	 * }
	 */
	private function render_owner_notice( $connection_manager, $args ) {
		$connection_owner_userdata = get_userdata( $connection_manager->get_connection_owner_id() );
		$user                      = $connection_owner_userdata instanceof \WP_User ? esc_html( $connection_owner_userdata->data->user_login ) : '';
		$demote                    = $args['demote'] ?? null;

		echo "<div class='notice notice-warning' id='jetpack-notice-switch-connection-owner'";
		if ( $demote ) {
			echo ' hidden data-owner-id="' . esc_attr( (string) $demote['owner'] ) . '" data-admin-roles="' . esc_attr( (string) wp_json_encode( $demote['admin_roles'], JSON_UNESCAPED_SLASHES ) ) . '"';
		}
		echo '>';
		echo '<h2 id="jetpack-notice-switch-connection-owner-title">' . esc_html__( 'Important notice about your Jetpack connection:', 'jetpack-connection' ) . '</h2>';
		echo '<p class="jetpack-notice-switch-connection-owner__warning">' . sprintf(
			esc_html( $args['warning'] ),
			esc_html( $user )
		) . '</p>';

		$may_change_owner = $connection_manager->current_user_may_change_owner();
		$can_transfer     = $may_change_owner && $connection_manager->is_user_connected( get_current_user_id() );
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
					esc_html( $args['cannot_change'] ),
					$support_link,
					$link_close
				),
				$link_html
			);
			echo '</p>';
		} elseif ( ! $can_transfer ) {
			echo '<p>' . esc_html( $args['connect'] ) . '</p>';
			$connect_url = $connection_manager->get_authorization_url( null, $args['return_url'], $args['from'] );
			echo "<a href='" . esc_url( $connect_url ) . "' class='button-primary'>" . esc_html__( 'Connect to WordPress.com', 'jetpack-connection' ) . '</a>';
		} else {
			echo '<div id="jetpack-delete-owner-notice-transfer" class="jetpack-notice-switch-connection-owner__transfer" data-exclude-candidates="' . esc_attr( (string) wp_json_encode( $args['exclude'] ?? array(), JSON_UNESCAPED_SLASHES ) ) . '"></div>';
		}

		// The demote notice stays hidden until its script shows it.
		if ( $demote ) {
			$this->enqueue_owner_script( 'jetpack-connection-owner-demote-watcher' );
		}
		if ( $can_transfer ) {
			$this->enqueue_owner_script( 'jetpack-connection-delete-owner-notice' );
			// Also loads the transfer flow's stylesheet, which a script dependency doesn't.
			Assets::enqueue_script( 'jetpack-connection' );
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

		if ( $demote ) {
			echo '<p><button type="button" class="button" id="jetpack-notice-switch-connection-owner-proceed">' . esc_html__( 'Change role anyway', 'jetpack-connection' ) . '</button></p>';
		}
		echo '</div>';
	}

	/**
	 * Enqueue one of the notice's scripts: the transfer flow, or the watcher that shows the demote notice.
	 *
	 * The notice prints on `admin_notices`, after `admin_enqueue_scripts` has run, so the script goes in the footer.
	 *
	 * @param string $handle The script handle, which is also its file name in `dist`.
	 * @return void
	 */
	private function enqueue_owner_script( $handle ) {
		if ( ( new Tracking() )->should_enable_tracking( new Terms_Of_Service(), new Status() ) ) {
			Tracking::register_tracks_functions_scripts();
			wp_enqueue_script( 'jp-tracks' );
		}

		Assets::register_script(
			$handle,
			"../dist/$handle.js",
			__FILE__,
			array(
				'in_footer'  => true,
				'textdomain' => 'jetpack-connection',
				'enqueue'    => true,
			)
		);
		// The analytics package adds blog_id to every event from this global; same line as Initial_State::render().
		wp_add_inline_script(
			$handle,
			sprintf( 'window.jpTracksContext = window.jpTracksContext || {}; window.jpTracksContext.blog_id = %d;', \Jetpack_Options::get_option( 'id', 0 ) ),
			'before'
		);
	}
}
