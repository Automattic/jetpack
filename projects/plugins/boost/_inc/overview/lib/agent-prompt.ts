import { __, sprintf } from '@wordpress/i18n';

type DeviceScores = { mobile: number | null; desktop: number | null };

export type AgentPromptInput = {
	url: string;
	current: DeviceScores;
	noBoost?: DeviceScores | null;
	noBoostPending?: boolean;
};

function isScore( value: number | null ): value is number {
	return typeof value === 'number' && Number.isFinite( value );
}

/**
 * Build the text a site owner pastes into an AI tool to have their speed score explained.
 *
 * A score of 0 is printed, a missing score leaves its line out, and the without-Boost
 * comparison appears only once it has finished measuring.
 *
 * @param input                - The measured page and its scores.
 * @param input.url            - Address of the measured page.
 * @param input.current        - Mobile and desktop scores with Boost.
 * @param input.noBoost        - Mobile and desktop scores without Boost, if measured.
 * @param input.noBoostPending - Whether the without-Boost run is still measuring.
 * @return The prompt.
 */
export function buildAgentPrompt( { url, current, noBoost, noBoostPending }: AgentPromptInput ) {
	const lines: string[] = [
		__(
			"My WordPress site's speed was measured by Jetpack Boost on the Google PageSpeed scale (0 to 100).",
			'jetpack-boost'
		),
		/* translators: %s: address of the measured page. */
		sprintf( __( 'Page measured: %s', 'jetpack-boost' ), url ),
	];
	if ( isScore( current.mobile ) ) {
		/* translators: %d: mobile speed score, 0 to 100. */
		lines.push( sprintf( __( 'Mobile score: %d', 'jetpack-boost' ), current.mobile ) );
	}
	if ( isScore( current.desktop ) ) {
		/* translators: %d: desktop speed score, 0 to 100. */
		lines.push( sprintf( __( 'Desktop score: %d', 'jetpack-boost' ), current.desktop ) );
	}
	const mobile = noBoost && ! noBoostPending ? noBoost.mobile : null;
	const desktop = noBoost && ! noBoostPending ? noBoost.desktop : null;
	if ( isScore( mobile ) && isScore( desktop ) ) {
		lines.push(
			sprintf(
				/* translators: %1$d: mobile speed score without Jetpack Boost; %2$d: desktop speed score without Jetpack Boost. */
				__(
					'Without Jetpack Boost, the same page scored %1$d on mobile and %2$d on desktop.',
					'jetpack-boost'
				),
				mobile,
				desktop
			)
		);
	} else if ( isScore( mobile ) ) {
		lines.push(
			sprintf(
				/* translators: %d: mobile speed score without Jetpack Boost. */
				__( 'Without Jetpack Boost, the same page scored %d on mobile.', 'jetpack-boost' ),
				mobile
			)
		);
	} else if ( isScore( desktop ) ) {
		lines.push(
			sprintf(
				/* translators: %d: desktop speed score without Jetpack Boost. */
				__( 'Without Jetpack Boost, the same page scored %d on desktop.', 'jetpack-boost' ),
				desktop
			)
		);
	}
	lines.push(
		'',
		__(
			'Please explain what these scores mean for my visitors and name the first two or three things I should look at to make this page faster. If you can read my site through WordPress tools, you may look at its current Jetpack Boost settings, but ask me before changing anything.',
			'jetpack-boost'
		)
	);
	return lines.join( '\n' );
}
