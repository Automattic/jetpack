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
import { Toggle } from '../components/toggle';
import { getNewsletterScriptData } from '../script-data';
import type { NewsletterSettings } from '../types';
import type { ComponentProps, JSX, FormEvent } from 'react';

// The setting stores "hide", and the toggle reads "show", so it's on by default.
const ShowBrandingToggle = ( props: ComponentProps< typeof Toggle > ) => (
	<Toggle { ...props } invert />
);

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
 * Lets the site put its own details in the email footer and, on some plans, remove our branding.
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
	const hideBrandingSupported = !! getNewsletterScriptData()?.hideBrandingSupported;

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
		{
			id: 'jetpack_subscriptions_hide_branding',
			label: __( 'Show WordPress.com and Jetpack branding', 'jetpack-newsletter' ),
			type: 'boolean' as const,
			Edit: ShowBrandingToggle,
			description: __(
				'Also applies to subscribe pop-ups. Either way, emails come from a WordPress.com address and show Automattic’s mailing address until you add yours above.',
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
									...( hideBrandingSupported ? [ 'jetpack_subscriptions_hide_branding' ] : [] ),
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
