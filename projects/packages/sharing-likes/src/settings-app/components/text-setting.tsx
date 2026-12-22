import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Field, Input, Stack } from '@wordpress/ui';
import { useSettings } from '../data/queries';
import { useSaveSetting } from '../data/use-save-setting';
import { useUnsavedChangesWarning } from '../hooks/use-unsaved-changes-warning';
import type { FormEvent, JSX } from 'react';

type TextKey = 'sharing_label' | 'twitter_site_tag';

/**
 * A text setting with its own Save button, so typing never saves half a word.
 *
 * @param props            - Props.
 * @param props.settingKey - Setting.
 * @param props.label      - Field label.
 * @param props.help       - Help text.
 * @return Field, or null when the setting is not offered.
 */
export function TextSetting( {
	settingKey,
	label,
	help,
}: {
	settingKey: TextKey;
	label: string;
	help?: string;
} ): JSX.Element | null {
	const settings = useSettings();
	const save = useSaveSetting();
	const saved = settings?.[ settingKey ] ?? '';
	// Null follows the stored value; a string is the user's own text until a save lands.
	const [ draft, setDraft ] = useState< string | null >( null );
	const [ isSaving, setIsSaving ] = useState( false );
	const value = draft ?? saved;

	const isDirty = draft !== null && draft !== saved;
	useUnsavedChangesWarning( isDirty );

	const handleSave = useCallback( async () => {
		const submitted = value;
		setIsSaving( true );
		const result = await save( settingKey, submitted );
		setIsSaving( false );
		// Show what the server stored, unless the user typed on during the request.
		if ( result ) {
			setDraft( current => ( current === submitted ? null : current ) );
		}
	}, [ save, settingKey, value ] );

	const handleSubmit = useCallback(
		( event: FormEvent ) => {
			event.preventDefault();
			if ( isDirty && ! isSaving ) {
				handleSave();
			}
		},
		[ handleSave, isDirty, isSaving ]
	);

	if ( ! settings || ! ( settingKey in settings ) ) {
		return null;
	}

	return (
		<form onSubmit={ handleSubmit }>
			<Field.Root>
				<Stack direction="column" gap="sm">
					<Field.Label>{ label }</Field.Label>
					<Stack direction="row" gap="sm" align="center">
						<Input
							className="jetpack-sharing-likes__text-setting-input"
							value={ value }
							onValueChange={ setDraft }
						/>
						<Button type="submit" disabled={ ! isDirty } loading={ isSaving }>
							{ __( 'Save', 'jetpack-sharing-likes' ) }
						</Button>
					</Stack>
					{ help && <Field.Description>{ help }</Field.Description> }
				</Stack>
			</Field.Root>
		</form>
	);
}
