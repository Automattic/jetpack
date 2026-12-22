import CheckboxCard, { CheckboxCardGrid } from '@automattic/jetpack-components/checkbox-card';
import RadioCard, { RadioCardGrid } from '@automattic/jetpack-components/radio-card';
import { useCallback, useMemo } from '@wordpress/element';
import { Field, Fieldset, RadioGroup } from '@wordpress/ui';
import type { EditProps } from './controls';
import type { Settings } from '../types';
import type { DeepPartial } from '@wordpress/dataviews';
import type { JSX } from 'react';

type IllustrationFor = ( value: string ) => JSX.Element;

/**
 * Pick one of a field's elements by its picture, Newsletter style.
 *
 * @param illustrationFor - Draws each element's value.
 * @return DataForm Edit component.
 */
export function radioCardEdit( illustrationFor: IllustrationFor ) {
	return function RadioCardEdit( { data, field, onChange }: EditProps ): JSX.Element {
		const value = String( ( data as Record< string, unknown > )[ field.id ] ?? '' );
		const handleChange = useCallback(
			( next: unknown ) => onChange( { [ field.id ]: next } as DeepPartial< Settings > ),
			[ field.id, onChange ]
		);

		return (
			<Field.Root>
				<Fieldset.Root
					className="jetpack-sharing-likes__card-choices"
					render={ <RadioGroup value={ value } onValueChange={ handleChange } /> }
				>
					<Fieldset.Legend>{ field.label }</Fieldset.Legend>
					<RadioCardGrid>
						{ ( field.elements ?? [] ).map( element => (
							<RadioCard
								key={ String( element.value ) }
								id={ `${ field.id }-${ element.value }` }
								value={ element.value }
								title={ element.label }
								illustration={ illustrationFor( String( element.value ) ) }
							/>
						) ) }
					</RadioCardGrid>
				</Fieldset.Root>
			</Field.Root>
		);
	};
}

/**
 * Pick on or off for a boolean field by picture.
 *
 * @param onLabel         - Label for true.
 * @param offLabel        - Label for false.
 * @param illustrationFor - Draws "on" or "off".
 * @return DataForm Edit component.
 */
export function booleanRadioCardEdit(
	onLabel: string,
	offLabel: string,
	illustrationFor: IllustrationFor
) {
	return function BooleanRadioCardEdit( { data, field, onChange }: EditProps ): JSX.Element {
		const value = ( data as Record< string, unknown > )[ field.id ] ? 'on' : 'off';
		const handleChange = useCallback(
			( next: unknown ) => onChange( { [ field.id ]: next === 'on' } as DeepPartial< Settings > ),
			[ field.id, onChange ]
		);

		return (
			<Field.Root>
				<Fieldset.Root
					className="jetpack-sharing-likes__card-choices"
					render={ <RadioGroup value={ value } onValueChange={ handleChange } /> }
				>
					<Fieldset.Legend>{ field.label }</Fieldset.Legend>
					<RadioCardGrid>
						{ [
							[ 'on', onLabel ],
							[ 'off', offLabel ],
						].map( ( [ choice, label ] ) => (
							<RadioCard
								key={ choice }
								id={ `${ field.id }-${ choice }` }
								value={ choice }
								title={ label }
								illustration={ illustrationFor( choice ) }
							/>
						) ) }
					</RadioCardGrid>
				</Fieldset.Root>
			</Field.Root>
		);
	};
}

/**
 * Tick any of a field's elements by picture.
 *
 * @param illustrationFor - Draws each element's value.
 * @return DataForm Edit component.
 */
export function checkboxCardGroupEdit( illustrationFor: IllustrationFor ) {
	return function CheckboxCardGroupEdit( { data, field, onChange }: EditProps ): JSX.Element {
		const stored = ( data as Record< string, unknown > )[ field.id ] as string[] | undefined;
		const selected = useMemo( () => stored ?? [], [ stored ] );
		const handleChange = useCallback(
			( value: string, checked: boolean ) => {
				const next = checked
					? [ ...selected.filter( slug => slug !== value ), value ]
					: selected.filter( slug => slug !== value );
				onChange( { [ field.id ]: next } as DeepPartial< Settings > );
			},
			[ field.id, onChange, selected ]
		);

		return (
			<Fieldset.Root className="jetpack-sharing-likes__card-choices">
				{ /* The card's heading already says this, so only assistive tech needs it. */ }
				<Fieldset.Legend className="screen-reader-text">{ field.label }</Fieldset.Legend>
				<CheckboxCardGrid>
					{ ( field.elements ?? [] ).map( element => (
						<CheckboxCard
							key={ String( element.value ) }
							id={ `${ field.id }-${ element.value }` }
							name={ String( element.value ) }
							title={ element.label }
							illustration={ illustrationFor( String( element.value ) ) }
							checked={ selected.includes( String( element.value ) ) }
							onChange={ handleChange }
						/>
					) ) }
				</CheckboxCardGrid>
			</Fieldset.Root>
		);
	};
}
