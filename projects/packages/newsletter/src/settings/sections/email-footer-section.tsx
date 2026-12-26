/**
 * External dependencies
 */
import analytics from '@automattic/jetpack-analytics';
import { getSiteData, getSiteType } from '@automattic/jetpack-script-data';
import { DataForm, type Field } from '@wordpress/dataviews';
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Card, Fieldset } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import type { NewsletterSettings } from '../types';
import type { JSX, FormEvent } from 'react';

interface EmailFooterSectionProps {
	data: NewsletterSettings;
	onChange: ( updates: Partial< NewsletterSettings > ) => void;
	onSave: () => void;
	isSaving: boolean;
	hasChanges: boolean;
	/** Setting keys staged in this section's changeset, fed into section_save analytics. */
	changedKeys: string[];
	isNewsletterEnabled: boolean;
}

/**
 * Lets the site put its own mailing address and copyright name in the email footer.
 *
 * @param {EmailFooterSectionProps} props - Component props
 * @return {JSX.Element} The email footer section
 */
export function EmailFooterSection( {
	data,
	onChange,
	onSave,
	isSaving,
	hasChanges,
	changedKeys,
	isNewsletterEnabled,
}: EmailFooterSectionProps ): JSX.Element {
	const canSave = isNewsletterEnabled && hasChanges && ! isSaving;

	const handleSubmit = useCallback(
		( event: FormEvent< HTMLFormElement > ) => {
			event.preventDefault();
			if ( ! canSave ) {
				return;
			}
			analytics.tracks.recordEvent( 'jetpack_newsletter_section_save', {
				site_type: getSiteType(),
				section: 'email_footer',
				changed_keys: changedKeys.join( ',' ),
				change_count: changedKeys.length,
			} );
			onSave();
		},
		[ canSave, changedKeys, onSave ]
	);

	const fields: Field< NewsletterSettings >[] = [
		{
			id: 'jetpack_subscriptions_mailing_address',
			label: __( 'Mailing address', 'jetpack-newsletter' ),
			type: 'text' as const,
			Edit: 'textarea' as const,
			description: __(
				'Newsletter emails must include a mailing address. Leave this blank to use Automattic’s.',
				'jetpack-newsletter'
			),
		},
		{
			id: 'jetpack_subscriptions_copyright',
			label: __( 'Copyright name', 'jetpack-newsletter' ),
			type: 'text' as const,
			placeholder: getSiteData()?.title,
			description: __(
				'The name shown with the © symbol and year. Leave this blank to use your site title.',
				'jetpack-newsletter'
			),
		},
	];

	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>{ __( 'Email footer', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<form onSubmit={ handleSubmit } aria-label={ __( 'Email footer', 'jetpack-newsletter' ) }>
					<Fieldset.Root disabled={ ! isNewsletterEnabled }>
						<DataForm
							data={ data }
							fields={ fields }
							form={ {
								layout: {
									type: 'regular',
									labelPosition: 'top',
								},
								fields: [
									'jetpack_subscriptions_mailing_address',
									'jetpack_subscriptions_copyright',
								],
							} }
							onChange={ onChange }
						/>
					</Fieldset.Root>
					<div className="newsletter-card-footer">
						<Button
							type="submit"
							disabled={ ! canSave }
							loading={ isSaving }
							loadingAnnouncement={ __( 'Saving…', 'jetpack-newsletter' ) }
						>
							{ __( 'Save', 'jetpack-newsletter' ) }
						</Button>
					</div>
				</form>
			</Card.Content>
		</Card.Root>
	);
}
