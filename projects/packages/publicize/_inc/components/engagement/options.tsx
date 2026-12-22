import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { InputControl, SelectControl, Stack } from '@wordpress/ui';
import { useUpdateEngagement } from './api';
import type { CommentColorScheme, Engagement } from './api';
import type { JSX } from 'react';

/**
 * A text field that saves when it loses focus, not on every keystroke.
 *
 * @param props             - Component props.
 * @param props.label       - Field label.
 * @param props.description - Help text.
 * @param props.value       - Saved value.
 * @param props.onSave      - Saves a changed value.
 * @return The field.
 */
function SaveOnBlurInput( {
	label,
	description,
	value,
	onSave,
}: {
	label: string;
	description?: string;
	value: string;
	onSave: ( next: string ) => void;
} ): JSX.Element {
	const [ draft, setDraft ] = useState( value );
	useEffect( () => setDraft( value ), [ value ] );

	const onBlur = useCallback( () => {
		if ( draft !== value ) {
			onSave( draft );
		}
	}, [ draft, value, onSave ] );

	return (
		<InputControl
			label={ label }
			description={ description }
			value={ draft }
			onValueChange={ setDraft }
			onBlur={ onBlur }
		/>
	);
}

/**
 * Comments: the greeting above the form and its color scheme.
 *
 * @param props            - Component props.
 * @param props.engagement - Engagement data.
 * @return The options.
 */
export function CommentsOptions( { engagement }: { engagement: Engagement } ): JSX.Element {
	const { mutate: update } = useUpdateEngagement();

	const schemes: Array< { value: CommentColorScheme; label: string } > = [
		{ value: 'light', label: __( 'Light', 'jetpack-publicize-pkg' ) },
		{ value: 'dark', label: __( 'Dark', 'jetpack-publicize-pkg' ) },
		{ value: 'transparent', label: __( 'Transparent', 'jetpack-publicize-pkg' ) },
	];

	const onSchemeChange = useCallback(
		( item: { value: string | null } | null ) => {
			if ( item?.value ) {
				update( { comments: { color_scheme: item.value as CommentColorScheme } } );
			}
		},
		[ update ]
	);

	const onGreetingSave = useCallback(
		( greeting: string ) => update( { comments: { greeting } } ),
		[ update ]
	);

	return (
		<Stack direction="column" gap="xl">
			<SaveOnBlurInput
				label={ __( 'Greeting above the comment form', 'jetpack-publicize-pkg' ) }
				value={ engagement.comments.greeting }
				onSave={ onGreetingSave }
			/>
			<SelectControl
				label={ __( 'Color scheme', 'jetpack-publicize-pkg' ) }
				description={ __( 'Match the comment form to your theme.', 'jetpack-publicize-pkg' ) }
				items={ schemes }
				value={
					schemes.find( scheme => scheme.value === engagement.comments.color_scheme ) ?? null
				}
				onValueChange={ onSchemeChange }
			/>
		</Stack>
	);
}
