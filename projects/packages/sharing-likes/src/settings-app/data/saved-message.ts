import { __, sprintf } from '@wordpress/i18n';
import { getPlacementChoices } from '../script-data';
import type { ButtonStyle, SettingKey, Settings } from '../types';

/**
 * The button style's name, as the style picker shows it.
 *
 * @param style - Button style.
 * @return Name.
 */
function styleName( style: ButtonStyle | undefined ): string {
	switch ( style ) {
		case 'icon':
			return __( 'Icon only', 'jetpack-sharing-likes' );
		case 'text':
			return __( 'Text only', 'jetpack-sharing-likes' );
		case 'official':
			return __( 'Official buttons', 'jetpack-sharing-likes' );
		default:
			return __( 'Icon + text', 'jetpack-sharing-likes' );
	}
}

/**
 * What a saved setting now does, for its snackbar.
 *
 * @param key   - Setting.
 * @param value - Saved value.
 * @return Message.
 */
export function savedMessage< K extends SettingKey >( key: K, value: Settings[ K ] ): string {
	const on = Boolean( value );
	switch ( key ) {
		case 'likes_enabled':
			return on
				? __( 'Likes now show on every post.', 'jetpack-sharing-likes' )
				: __( 'Likes now show only on posts where you turn them on.', 'jetpack-sharing-likes' );
		case 'reblogs_enabled':
			return on
				? __( 'Reblog button turned on.', 'jetpack-sharing-likes' )
				: __( 'Reblog button turned off.', 'jetpack-sharing-likes' );
		case 'comment_likes_enabled':
			return on
				? __( 'Comment likes turned on.', 'jetpack-sharing-likes' )
				: __( 'Comment likes turned off.', 'jetpack-sharing-likes' );
		case 'button_style':
			return sprintf(
				/* translators: %s: button style, such as "Icon only". */
				__( 'Button style changed to %s.', 'jetpack-sharing-likes' ),
				styleName( value as ButtonStyle )
			);
		case 'sharing_label':
			return __( 'Text above the sharing buttons saved.', 'jetpack-sharing-likes' );
		case 'twitter_site_tag':
			return value
				? __( 'Your X username saved.', 'jetpack-sharing-likes' )
				: __( 'Your X username removed.', 'jetpack-sharing-likes' );
		case 'disable_resources':
			return on
				? __( 'Button styles and scripts will no longer load.', 'jetpack-sharing-likes' )
				: __( 'Button styles and scripts will load again.', 'jetpack-sharing-likes' );
		case 'show': {
			const shown = value as string[];
			if ( ! shown.length ) {
				return __( 'The buttons are now hidden on every page.', 'jetpack-sharing-likes' );
			}
			const labels = new Map(
				getPlacementChoices().map( choice => [ choice.value, choice.label ] )
			);
			return sprintf(
				/* translators: %s: comma-separated list of page types, such as "Posts, Pages". */
				__( 'The buttons now appear on: %s.', 'jetpack-sharing-likes' ),
				shown.map( page => labels.get( page ) ?? page ).join( ', ' )
			);
		}
		case 'sharing_buttons_auto_add':
			return __(
				'Where the sharing buttons go in your theme was updated.',
				'jetpack-sharing-likes'
			);
		case 'likes_auto_add':
			return __( 'Where the Like button goes in your theme was updated.', 'jetpack-sharing-likes' );
		default:
			return __( 'Settings have been saved', 'jetpack-sharing-likes' );
	}
}
