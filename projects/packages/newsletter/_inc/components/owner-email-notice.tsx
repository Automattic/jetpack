import { useQuery } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import type { JSX } from 'react';

type OwnerEmailStatus = {
	owner_email_unverified: boolean;
	owner_email: string | null;
	is_current_user_owner: boolean;
};

/**
 * Warn that nobody new can subscribe while the site owner's account email is unconfirmed.
 *
 * @return Notice list, empty when the owner's email is confirmed or the status is unknown.
 */
export default function OwnerEmailNotice(): JSX.Element {
	const { data } = useQuery< OwnerEmailStatus >( {
		queryKey: [ 'owner-email-status' ],
		queryFn: () => apiFetch( { path: '/wpcom/v2/subscribers/owner-email-status' } ),
		retry: false,
	} );

	// Always mounted, so screen readers hear the notice appear.
	if ( ! data?.owner_email_unverified ) {
		return <Notice.List />;
	}

	return (
		<Notice.List>
			<Notice.Root intent="warning" className="jetpack-newsletter__owner-email-notice">
				<Notice.Description>
					{ data.owner_email
						? sprintf(
								// translators: %s: the site owner's account email address.
								__(
									'Visitors can’t subscribe to this site until the site owner confirms their account email address (%s).',
									'jetpack-newsletter'
								),
								data.owner_email
							)
						: __(
								'Visitors can’t subscribe to this site until the site owner confirms their account email address.',
								'jetpack-newsletter'
							) }
					{ data.is_current_user_owner ? null : (
						<>
							<br />
							{ __( 'Ask the site owner to confirm their email address.', 'jetpack-newsletter' ) }
						</>
					) }
				</Notice.Description>
				{ data.is_current_user_owner ? (
					<Notice.Actions>
						<Notice.ActionLink href="https://wordpress.com/me/account" openInNewTab>
							{ __( 'Confirm your email address', 'jetpack-newsletter' ) }
						</Notice.ActionLink>
					</Notice.Actions>
				) : null }
			</Notice.Root>
		</Notice.List>
	);
}
