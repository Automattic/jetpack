/**
 * External dependencies
 */
import { DataForm, type Field } from '@wordpress/dataviews';
import { __ } from '@wordpress/i18n';
import { Card, Fieldset } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import { Toggle } from '../components/toggle';
import type { NewsletterSettings } from '../types';
import type { JSX } from 'react';

interface EmailTrackingSectionProps {
	data: NewsletterSettings;
	onChange: ( updates: Partial< NewsletterSettings > ) => void;
	isNewsletterEnabled: boolean;
}

/**
 * Email Tracking Section Component
 *
 * Handles the open and click tracking privacy toggle for newsletter emails.
 *
 * @param {EmailTrackingSectionProps} props - Component props
 * @return {JSX.Element} The email tracking section
 */
export function EmailTrackingSection( {
	data,
	onChange,
	isNewsletterEnabled,
}: EmailTrackingSectionProps ): JSX.Element {
	const fields: Field< NewsletterSettings >[] = [
		{
			id: 'wpcom_subscription_emails_only_track_if_allowed',
			label: __( 'Send newsletter emails without open and click tracking', 'jetpack-newsletter' ),
			type: 'boolean' as const,
			Edit: Toggle,
			description: __(
				"Applies to all subscribers. Opens and clicks won't appear in your stats. Some privacy rules require subscribers' consent before tracking opens and clicks.",
				'jetpack-newsletter'
			),
		},
	];

	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>{ __( 'Email tracking', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Fieldset.Root disabled={ ! isNewsletterEnabled }>
					<DataForm
						data={ data }
						fields={ fields }
						form={ {
							layout: {
								type: 'regular',
								labelPosition: 'top',
							},
							fields: [ 'wpcom_subscription_emails_only_track_if_allowed' ],
						} }
						onChange={ onChange }
					/>
				</Fieldset.Root>
			</Card.Content>
		</Card.Root>
	);
}
