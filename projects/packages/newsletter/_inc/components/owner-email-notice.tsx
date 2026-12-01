import { isSimpleSite } from '@automattic/jetpack-script-data';
import { useMutation, useQuery } from '@tanstack/react-query';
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
 * Resend the confirmation email to the current user's WordPress.com account.
 *
 * @return Request promise.
 */
function resendVerificationEmail(): Promise< unknown > {
	// Simple sites reach WordPress.com directly; Jetpack sites go through their own proxy route.
	if ( isSimpleSite() ) {
		return apiFetch( {
			path: '/me/send-verification-email',
			apiNamespace: 'rest/v1.1',
			global: true,
			method: 'POST',
		} as Parameters< typeof apiFetch >[ 0 ] );
	}
	return apiFetch( { path: '/wpcom/v2/subscribers/owner-email-status/resend', method: 'POST' } );
}

/**
 * Warn that nobody new can subscribe while the site owner's account email is unconfirmed.
 *
 * @return Notice, or null when the owner's email is confirmed or the status is unknown.
 */
export default function OwnerEmailNotice(): JSX.Element | null {
	const { data } = useQuery< OwnerEmailStatus >( {
		queryKey: [ 'owner-email-status' ],
		queryFn: () => apiFetch( { path: '/wpcom/v2/subscribers/owner-email-status' } ),
		staleTime: Infinity,
	} );
	const resend = useMutation( { mutationFn: resendVerificationEmail } );

	if ( ! data?.owner_email_unverified ) {
		return null;
	}

	let followUp = __( 'Ask the site owner to confirm their email address.', 'jetpack-newsletter' );
	if ( data.is_current_user_owner ) {
		followUp = '';
		if ( resend.isSuccess ) {
			followUp = __( 'Confirmation email sent. Check your inbox.', 'jetpack-newsletter' );
		} else if ( resend.isError ) {
			followUp = __( 'The confirmation email could not be sent. Try again.', 'jetpack-newsletter' );
		}
	}

	return (
		<Notice.Root intent="warning" className="jetpack-newsletter__owner-email-notice">
			<Notice.Description>
				{ sprintf(
					// translators: %s: the site owner's account email address.
					__(
						'Visitors can’t subscribe to this site until the site owner confirms their account email address (%s).',
						'jetpack-newsletter'
					),
					data.owner_email
				) }
				{ followUp ? ` ${ followUp }` : null }
			</Notice.Description>
			{ data.is_current_user_owner && ! resend.isSuccess ? (
				<Notice.Actions>
					<Notice.ActionButton onClick={ () => resend.mutate() } disabled={ resend.isPending }>
						{ __( 'Resend confirmation email', 'jetpack-newsletter' ) }
					</Notice.ActionButton>
				</Notice.Actions>
			) : null }
		</Notice.Root>
	);
}
