import { __ } from '@wordpress/i18n';
import { ButtonLink } from '@wordpress/ui';
import { recordTeaserEvent } from './tracks.ts';

interface Props {
	href: string;
	// The surface's name in the teaser's Tracks events.
	section: string;
	variation: string;
	isA11n: boolean;
}

/**
 * The teaser's upgrade button, which records its click.
 *
 * @param props           - Component props.
 * @param props.href      - The upgrade link.
 * @param props.section   - The surface showing the teaser.
 * @param props.variation - The user's experiment variation.
 * @param props.isA11n    - Whether the user is an Automattician.
 * @return The button.
 */
export function AgentTeaserUpgradeLink( { href, section, variation, isA11n }: Props ) {
	return (
		<ButtonLink
			variant="solid"
			href={ href }
			onClick={ () => {
				// The link unloads the page, so the beacon sends the click with a keepalive fetch.
				recordTeaserEvent( 'calypso_agents_manager_teaser_upgrade_click', {
					section,
					variation,
					is_a11n: isA11n,
					use_beacon: true,
				} );
				// Checkout treats any tab with an opener as its popup and won't navigate back.
				window.opener = null;
			} }
		>
			{ __( 'Upgrade to use the WordPress Agent', 'jetpack-mu-wpcom' ) }
		</ButtonLink>
	);
}
