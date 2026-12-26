import Gravatar from '@automattic/jetpack-components/gravatar';
import { Stack, Text } from '@wordpress/ui';
import type { Subscriber } from '../../data/types';
import type { JSX } from 'react';

type Props = {
	subscriber: Subscriber;
};

/**
 * Identity cell — circular avatar followed by display name with the email
 * stacked underneath when distinct. Mirrors Forms' inbox-row layout where the
 * avatar lives next to the title (instead of in DataViews' boxy `mediaField`
 * slot, which adds a square outline that doesn't suit a circular Gravatar).
 *
 * @param props            - Component props.
 * @param props.subscriber - Subscriber row.
 * @return Identity cell.
 */
export default function SubscriberIdentity( { subscriber }: Props ): JSX.Element {
	const { display_name, email_address } = subscriber;
	const showEmail = !! email_address && email_address !== display_name;

	return (
		<Stack direction="row" align="center" gap="sm" className="jetpack-newsletter__identity">
			{ /* The display name + email are rendered as visible text right next to the avatar,
			     so the avatar is decorative for assistive tech — the `aria-hidden` wrapper
			     removes it (and its `alt`) from the accessibility tree so the name isn't
			     announced twice. `displayName` is still passed because the shared component
			     forwards it as `&name=`, which the `d=initials` fallback needs to derive the
			     initials — without it a subscriber with no Gravatar gets a generic placeholder
			     that doesn't match the detail view's initials tile. */ }
			{ email_address ? (
				<span aria-hidden="true" className="jetpack-newsletter__identity-avatar-wrapper">
					<Gravatar
						email={ email_address }
						displayName={ display_name }
						size={ 32 }
						useHovercard={ false }
						className="jetpack-newsletter__identity-avatar"
					/>
				</span>
			) : null }
			<Stack direction="column" gap="xs" className="jetpack-newsletter__identity-text">
				<Text variant="body-md">{ display_name || email_address }</Text>
				{ showEmail ? (
					<Text variant="body-sm" className="jetpack-newsletter__identity-email">
						{ email_address }
					</Text>
				) : null }
			</Stack>
		</Stack>
	);
}
