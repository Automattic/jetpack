/* eslint-disable react/jsx-no-bind */

import { __ } from '@wordpress/i18n';
import { Button, InputControl, Stack, Text, TextareaControl } from '@wordpress/ui';
import clsx from 'clsx';
import { normalizeProfileUrl } from '../../../data/schema-settings-utils';
import { useGravatarProfile } from '../../../data/use-gravatar-profile';
import ImageField from '../image-field';
import ProfileUrlList, { hasProfileUrlErrors } from './profile-url-list';
import styles from './style.module.scss';
import type { SchemaSettingsForm } from '../../../data/use-schema-settings';
import type { FC } from 'react';

const saveLabel = __( 'Save', 'jetpack-seo' );
const SAVE_ERROR_ID = 'jetpack-seo-settings-person-save-error';
const FILL_LABEL_ID = 'jetpack-seo-settings-person-identifier-fill';

interface Props {
	/** The schema-settings form controller, owned by the Schema card group. */
	form: SchemaSettingsForm;
	/** Whether the section is on screen, which is when the Gravatar profile is looked up. */
	isVisible: boolean;
	disabled?: boolean;
	disabledReasonId?: string;
}

/**
 * Site-level Person settings, separate from the per-author profile.
 *
 * @param props                  - Component props.
 * @param props.form             - The shared schema-settings form controller.
 * @param props.isVisible        - Whether the section is on screen.
 * @param props.disabled         - Whether editing is disabled.
 * @param props.disabledReasonId - ID of the explanation for disabled editing.
 * @return The Person settings form.
 */
const PersonSection: FC< Props > = ( { form, isVisible, disabled = false, disabledReasonId } ) => {
	const { person, personDefaults, isSaving, isPersonDirty, setPersonField, savePerson } = form;
	const gravatar = useGravatarProfile( isVisible && ! disabled );
	const { name, description, sameAs, image, identifier = '' } = person;
	const hasIdentifierError =
		Boolean( identifier.trim() ) &&
		( ! /^https?:\/\//i.test( identifier.trim() ) || ! normalizeProfileUrl( identifier ) );
	const hasBlockingErrors = hasIdentifierError || hasProfileUrlErrors( sameAs );
	const saveDescriptionId = disabled ? disabledReasonId : SAVE_ERROR_ID;

	return (
		<Stack direction="column" gap="lg">
			<Text variant="body-sm" className={ styles.muted }>
				{ __( 'Tell search engines and AI who this site is about.', 'jetpack-seo' ) }
			</Text>

			<InputControl
				label={ __( 'Name', 'jetpack-seo' ) }
				aria-label={ __( 'Person name', 'jetpack-seo' ) }
				// See the Organization name field in organization-section.tsx.
				aria-labelledby={ undefined }
				description={ __(
					'Your full name, as you want it to appear in search results. Leave blank to use your Site Title.',
					'jetpack-seo'
				) }
				placeholder={ personDefaults.name }
				value={ name }
				onValueChange={ next => setPersonField( { name: next } ) }
				disabled={ disabled || isSaving }
			/>

			<TextareaControl
				label={ __( 'Short bio', 'jetpack-seo' ) }
				description={ __(
					'A sentence or two about who you are and what you do. Leave blank to use your site Tagline.',
					'jetpack-seo'
				) }
				placeholder={ personDefaults.description }
				value={ description }
				onValueChange={ next => setPersonField( { description: next } ) }
				rows={ 3 }
				disabled={ disabled || isSaving }
			/>

			<Stack direction="column" gap="md">
				<div className={ clsx( { [ styles.fieldError ]: hasIdentifierError } ) }>
					<InputControl
						label={ __( 'Person identifier (@id)', 'jetpack-seo' ) }
						type="url"
						placeholder={ personDefaults.identifier }
						description={
							hasIdentifierError
								? __( 'Enter a valid URL that starts with http:// or https://.', 'jetpack-seo' )
								: __(
										'Use the same URL on each site that represents you. Leave blank to use this site’s address.',
										'jetpack-seo'
									)
						}
						aria-invalid={ hasIdentifierError }
						value={ identifier }
						onValueChange={ next => setPersonField( { identifier: next } ) }
						disabled={ disabled || isSaving }
					/>
				</div>
				{ /* Same look as the title-part buttons in title-structure-field.tsx; each replaces the field. */ }
				<Stack direction="column" gap="xs">
					<Text variant="body-sm" className={ styles.muted } id={ FILL_LABEL_ID }>
						{ __( 'Fill in with', 'jetpack-seo' ) }
					</Text>
					<Stack
						direction="row"
						gap="xs"
						wrap="wrap"
						role="group"
						aria-labelledby={ FILL_LABEL_ID }
					>
						{ [ gravatar, personDefaults.identifier ].filter( Boolean ).map( url => (
							<Button
								key={ url }
								variant="outline"
								tone="neutral"
								size="small"
								disabled={ disabled || isSaving }
								aria-describedby={ disabled ? disabledReasonId : undefined }
								onClick={ () => setPersonField( { identifier: url } ) }
							>
								{ url.replace( /^https?:\/\//, '' ) }
							</Button>
						) ) }
					</Stack>
				</Stack>
			</Stack>

			<ImageField
				title={ __( 'Person image', 'jetpack-seo' ) }
				label={
					<Text variant="heading-sm" className={ styles.fieldLabel }>
						{ __( 'Person image', 'jetpack-seo' ) }
					</Text>
				}
				description={
					<Text variant="body-sm" className={ styles.muted }>
						{ __(
							'A photo of you. Leave empty to use your Site Logo or Site Icon.',
							'jetpack-seo'
						) }
					</Text>
				}
				previewAlt={ __( 'Current person image', 'jetpack-seo' ) }
				previewWidth={ 96 }
				image={ image }
				onChange={ next => setPersonField( { image: next } ) }
				disabled={ disabled || isSaving }
			/>

			<ProfileUrlList
				label={ __( 'Social & profile links', 'jetpack-seo' ) }
				help={ __(
					'Links to your other profiles — LinkedIn, X, GitHub, a Wikipedia page. These help search engines confirm you are the same person across the web.',
					'jetpack-seo'
				) }
				urls={ sameAs }
				onChange={ next => setPersonField( { sameAs: next } ) }
				disabled={ disabled || isSaving }
			/>

			<Stack direction="row" justify="flex-end" align="center" gap="sm">
				{ hasBlockingErrors && (
					<Text variant="body-sm" id={ SAVE_ERROR_ID } className={ styles.saveError }>
						{ __( 'Fix the highlighted fields to save.', 'jetpack-seo' ) }
					</Text>
				) }
				<Button
					onClick={ savePerson }
					disabled={ disabled || isSaving || ! isPersonDirty || hasBlockingErrors }
					aria-label={ __( 'Save person', 'jetpack-seo' ) }
					aria-describedby={ disabled || hasBlockingErrors ? saveDescriptionId : undefined }
				>
					{ saveLabel }
				</Button>
			</Stack>
		</Stack>
	);
};

export default PersonSection;
