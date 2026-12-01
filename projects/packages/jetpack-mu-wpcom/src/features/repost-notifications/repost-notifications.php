<?php
/**
 * Add the "Someone reposts one of my posts" email setting to Settings > Discussion.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Register the repost email setting and its field.
 */
function wpcom_repost_notifications_settings_init() {
	// Simple's social-notifications.php registers it too, until it is removed there.
	if ( isset( get_registered_settings()['social_notifications_reblog'] ) ) {
		return;
	}

	add_settings_section( 'repost-notifications', __( 'Repost Notifications', 'jetpack-mu-wpcom' ), 'wpcom_repost_notifications_settings_section', 'discussion' );
	add_settings_field( 'repost-notifications', __( 'Email me whenever', 'jetpack-mu-wpcom' ), 'wpcom_repost_notifications_settings_field', 'discussion', 'repost-notifications' );
	register_setting( 'discussion', 'social_notifications_reblog', array( 'sanitize_callback' => 'wpcom_repost_notifications_sanitize' ) );
}
add_action( 'admin_init', 'wpcom_repost_notifications_settings_init', 20 );

/**
 * Move the checkbox into core's "Email me whenever" row, which has no hook.
 */
function wpcom_repost_notifications_settings_section() {
	?>
	<script type="text/javascript">
	jQuery( function ( $ ) {
		var label = $( '#social_notifications_reblog' ).parent( 'label' ),
			table = label.closest( 'table' ),
			header = table.prevAll( 'h2' ).first(),
			newParent = $( '#moderation_notify' ).parent( 'label' ).parent();

		if ( ! table.length || ! header.length || ! newParent.length ) {
			return;
		}

		newParent.append( '<br />' ).append( label );
		header.remove();
		table.remove();
	} );
	</script>
	<?php
}

/**
 * Render the repost email checkbox. An unset option counts as on.
 */
function wpcom_repost_notifications_settings_field() {
	?>
	<label><input type="checkbox" id="social_notifications_reblog" name="social_notifications_reblog" value="1" <?php checked( 'on', get_option( 'social_notifications_reblog', 'on' ) ); ?> /> <?php esc_html_e( 'Someone reposts one of my posts', 'jetpack-mu-wpcom' ); ?></label>
	<?php
}

/**
 * Store the checkbox as the 'on' or 'off' string WordPress.com reads.
 *
 * @param mixed $input Submitted value.
 * @return string
 */
function wpcom_repost_notifications_sanitize( $input ) {
	return ( ! $input || 'off' === $input ) ? 'off' : 'on';
}
