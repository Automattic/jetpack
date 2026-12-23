/**
 * External dependencies
 */
import analytics from '@automattic/jetpack-analytics';
import { getSiteData, getSiteType, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { WpcomSupportLink } from '@automattic/jetpack-shared-extension-utils/components/wpcom-support-link';
import { DataForm, type Field, useFormValidity } from '@wordpress/dataviews';
import {
	createInterpolateElement,
	useCallback,
	useContext,
	useMemo,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Card, Fieldset, Link, Notice, Stack, Text } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import { CategoriesContext } from '../categories-context';
import { Toggle } from '../components/toggle';
import {
	CreatableCategoriesControl,
	CreatableCategoryContext,
} from './creatable-categories-control';
import type { NewsletterSettings } from '../types';
import type { CreatableCategoryContextValue } from './creatable-categories-control';
import type { JSX } from 'react';

interface NewsletterCategoriesSectionProps {
	data: NewsletterSettings;
	onChange: ( updates: Partial< NewsletterSettings > ) => void;
	onSave: () => void;
	isSaving: boolean;
	hasChanges: boolean;
	/** Setting keys staged in this section's changeset, fed into section_save analytics. */
	changedKeys?: string[];
	isNewsletterEnabled: boolean;
}

/**
 * Newsletter Categories Section Component
 *
 * @param {NewsletterCategoriesSectionProps} props - Component props
 * @return {JSX.Element} The newsletter categories section
 */
export function NewsletterCategoriesSection( {
	data,
	onChange,
	onSave,
	isSaving,
	hasChanges,
	changedKeys,
	isNewsletterEnabled,
}: NewsletterCategoriesSectionProps ): JSX.Element {
	const siteType = getSiteType();
	const { categories, error: categoriesError, appendCategory } = useContext( CategoriesContext );
	// Error surfaced by the combined create/search control when a creation fails.
	const [ createCategoryError, setCreateCategoryError ] = useState< string | null >( null );

	// Track section save with the keys that changed since the last save.
	const handleSave = useCallback( () => {
		analytics.tracks.recordEvent( 'jetpack_newsletter_section_save', {
			site_type: siteType,
			section: 'newsletter_categories',
			changed_keys: ( changedKeys ?? [] ).join( ',' ),
			change_count: ( changedKeys ?? [] ).length,
		} );
		onSave();
	}, [ changedKeys, onSave, siteType ] );

	// Fired by the control when a category is successfully created.
	const handleCategoryCreated = useCallback( () => {
		analytics.tracks.recordEvent( 'jetpack_newsletter_category_created', {
			site_type: siteType,
		} );
	}, [ siteType ] );

	// Stable wiring handed to the combined control via context.
	const creatableContext = useMemo< CreatableCategoryContextValue >(
		() => ( {
			appendCategory: ( { id, name } ) => appendCategory( { id: Number( id ), name } ),
			onError: setCreateCategoryError,
			onCreated: handleCategoryCreated,
		} ),
		[ appendCategory, handleCategoryCreated ]
	);

	// Define fields
	const fields: Field< NewsletterSettings >[] = [
		{
			id: 'wpcom_newsletter_categories_enabled',
			label: __( 'Enable newsletter categories', 'jetpack-newsletter' ),
			type: 'boolean' as const,
			Edit: Toggle,
		},
		{
			id: 'wpcom_newsletter_categories',
			label: __( 'Newsletter categories', 'jetpack-newsletter' ),
			description: __(
				'Search to add existing categories, or create a new one.',
				'jetpack-newsletter'
			),
			type: 'array' as const,
			// Custom control: one field that both searches existing categories and
			// creates new ones (via a "Create ‘…’" suggestion row), replacing the
			// separate "Add new category" link.
			Edit: CreatableCategoriesControl as unknown as Field< NewsletterSettings >[ 'Edit' ],
			isDisabled: () => ! categories,
			elements: ( categories ?? [] ).map( cat => ( {
				value: String( cat.id ),
				label: cat.name,
			} ) ),
			isValid: {
				// No `elements: true` — the custom control creates categories and
				// appends them to `elements` before selecting, so a selected value is
				// never out of range. Only the "select at least one" rule applies.
				custom: ( item: NewsletterSettings ) => {
					if (
						item.wpcom_newsletter_categories_enabled &&
						! item.wpcom_newsletter_categories?.length
					) {
						return __(
							'Please select at least one category when newsletter categories are enabled.',
							'jetpack-newsletter'
						);
					}
					return null;
				},
			},
		},
	];

	// Field list for newsletter categories section
	const newsletterCategoriesFieldIds = data.wpcom_newsletter_categories_enabled
		? [ 'wpcom_newsletter_categories_enabled', 'wpcom_newsletter_categories' ]
		: [ 'wpcom_newsletter_categories_enabled' ];

	const newsletterCategoriesFields = fields.filter( f =>
		newsletterCategoriesFieldIds.includes( f.id )
	);

	// Form configuration for newsletter categories
	const newsletterCategoriesForm = {
		layout: {
			type: 'regular' as const,
			labelPosition: 'top' as const,
		},
		fields: newsletterCategoriesFieldIds,
	};

	// Get form validity state for newsletter categories
	const { validity = {}, isValid = true } =
		useFormValidity( data, newsletterCategoriesFields, newsletterCategoriesForm ) || {};

	// Translation strings for save button
	const savingText = __( 'Saving…', 'jetpack-newsletter' );
	const saveText = __( 'Save', 'jetpack-newsletter' );

	// Build subscribe block documentation URL and component. Deep-link to the
	// "Subscribe to specific categories" section, since that's what this copy is
	// about (the redirect service appends the fragment via its `anchor` param).
	const isWpcom = isWpcomPlatformSite();
	const subscribeBlockUrl = isWpcom
		? 'https://wordpress.com/support/wordpress-editor/blocks/subscribe-block/#subscribe-to-specific-categories'
		: `https://jetpack.com/redirect/?source=jetpack-support-subscribe-block&anchor=subscribe-to-specific-categories&site=${
				getSiteData()?.wpcom?.blog_id || ''
			}`;

	const SubscribeBlockLink = isWpcom ? (
		<WpcomSupportLink supportLink={ subscribeBlockUrl } supportPostId={ 170164 } />
	) : (
		<Link openInNewTab href={ subscribeBlockUrl } children={ null } />
	);

	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>{ __( 'Newsletter categories', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="xl">
					<Text variant="body-md" render={ <p /> }>
						{ createInterpolateElement(
							__(
								'Let subscribers choose which categories they get by email. Unless a subscriber only follows specific categories, they still get posts from every category by email, not just the ones you select here. To skip emailing a post, turn off “Send this post to subscribers” in the editor before publishing. You can pre-select categories for new subscribers with the <link>Subscribe block</link>. Existing subscribers are automatically subscribed to new categories you add.',
								'jetpack-newsletter'
							),
							{
								link: SubscribeBlockLink,
							}
						) }
					</Text>
					{ categoriesError && (
						<Notice.Root intent="error">
							<Notice.Description>{ categoriesError }</Notice.Description>
						</Notice.Root>
					) }
					<Fieldset.Root disabled={ ! isNewsletterEnabled || !! categoriesError }>
						<CreatableCategoryContext.Provider value={ creatableContext }>
							<DataForm
								data={ data }
								fields={ newsletterCategoriesFields }
								form={ newsletterCategoriesForm }
								onChange={ onChange }
								validity={ validity }
							/>
						</CreatableCategoryContext.Provider>

						{ data.wpcom_newsletter_categories_enabled && createCategoryError && (
							<Notice.Root intent="error">
								<Notice.Description>{ createCategoryError }</Notice.Description>
							</Notice.Root>
						) }
					</Fieldset.Root>
				</Stack>
				<div className="newsletter-card-footer">
					<Button
						onClick={ handleSave }
						disabled={
							! isNewsletterEnabled ||
							isSaving ||
							! hasChanges ||
							( ! categories && ! categoriesError ) ||
							( data.wpcom_newsletter_categories_enabled && ! isValid )
						}
						loading={ isSaving }
						loadingAnnouncement={ savingText }
					>
						{ saveText }
					</Button>
				</div>
			</Card.Content>
		</Card.Root>
	);
}
