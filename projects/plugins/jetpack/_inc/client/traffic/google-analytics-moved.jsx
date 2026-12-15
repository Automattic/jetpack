import { __, _x } from '@wordpress/i18n';
import PointerCard from 'components/pointer-card';

/**
 * Search result that sends Google Analytics to Features: its settings panel, or its upgrade on a plan without it.
 *
 * @param {object}  props           - Component props.
 * @param {string}  props.href      - The panel or upgrade row URL, from My Jetpack.
 * @param {boolean} [props.upgrade] - Whether Features sells Google Analytics rather than holding its settings.
 * @return {import('react').ReactNode} The card.
 */
export const GoogleAnalyticsMoved = ( { href, upgrade = false } ) => (
	<PointerCard
		header={ _x( 'Google Analytics', 'Settings header', 'jetpack' ) }
		href={ href }
		linkText={
			upgrade
				? __( 'Open Features', 'jetpack' )
				: __( 'Open the Google Analytics settings', 'jetpack' )
		}
	>
		<p>
			{ upgrade
				? __(
						'Upgrade your plan from Features, in My Jetpack, to use Google Analytics.',
						'jetpack'
					)
				: __( 'The Google Analytics settings are now in Features, in My Jetpack.', 'jetpack' ) }
		</p>
	</PointerCard>
);
