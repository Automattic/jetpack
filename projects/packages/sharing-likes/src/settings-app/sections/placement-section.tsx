import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { PLACEMENT_ANCHOR } from '../anchors';
import { AutoSaveFields } from '../components/auto-save-fields';
import { checkboxCardGroupEdit } from '../components/card-controls';
import { ShowOnIllustration } from '../components/feature-illustrations';
import { SectionCard } from '../components/section-card';
import { useStatus } from '../data/queries';
import { placementHeading } from '../placement';
import { getPlacementChoices } from '../script-data';
import type { Settings } from '../types';
import type { Field } from '@wordpress/dataviews';
import type { JSX } from 'react';

/**
 * Where sharing buttons, Like buttons and Comment Likes appear. Rendered only when `status.placement` holds.
 *
 * @return Section, or null before status is known.
 */
export function PlacementSection(): JSX.Element | null {
	const status = useStatus();
	const heading = status ? placementHeading( status ) : '';
	const fields = useMemo< Field< Settings >[] >(
		() => [
			{
				id: 'show',
				label: heading,
				type: 'array',
				elements: getPlacementChoices(),
				Edit: checkboxCardGroupEdit( choice => <ShowOnIllustration choice={ choice } /> ),
			},
		],
		[ heading ]
	);

	if ( ! status ) {
		return null;
	}

	// A section that offers its block sits next to this one, and the block ignores these choices.
	const offersBlock =
		status.sharing.state === 'block_call_to_action' ||
		( status.likes.state === 'block_call_to_action' && status.likes.supported );

	return (
		<SectionCard
			id={ PLACEMENT_ANCHOR }
			title={ heading }
			description={
				<>
					{ __( 'Choose the pages where readers see these buttons.', 'jetpack-sharing-likes' ) }
					{ offersBlock &&
						' ' +
							__( 'Blocks you add to your templates aren’t affected.', 'jetpack-sharing-likes' ) }
				</>
			}
		>
			<AutoSaveFields fields={ fields } />
		</SectionCard>
	);
}
