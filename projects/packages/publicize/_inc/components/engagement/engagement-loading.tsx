import { __ } from '@wordpress/i18n';
import { Notice, Spinner, Stack } from '@wordpress/ui';
import type { JSX } from 'react';

/**
 * Spinner or error while the engagement data loads; null once it is there.
 *
 * @param props         - Component props.
 * @param props.isError - Whether the request failed.
 * @return The placeholder.
 */
export default function EngagementLoading( { isError }: { isError: boolean } ): JSX.Element {
	if ( isError ) {
		return (
			<Notice.Root intent="error">
				<Notice.Description>
					{ __( 'Reader settings could not be loaded.', 'jetpack-publicize-pkg' ) }
				</Notice.Description>
			</Notice.Root>
		);
	}

	return (
		<Stack justify="center">
			<Spinner />
		</Stack>
	);
}
