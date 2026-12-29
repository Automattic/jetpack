import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { seen, unseen } from '@wordpress/icons';
import { IconButton, InputControl, InputLayout } from '@wordpress/ui';
import type { ComponentProps } from 'react';

type Props = Omit< ComponentProps< typeof InputControl >, 'type' | 'suffix' | 'label' > & {
	label: string;
};

/** Input for a key or password, hidden until the person asks to see what they entered. */
export function SecretInput( { label, ...props }: Props ) {
	const [ isShown, setIsShown ] = useState( false );
	const buttonLabel = isShown
		? /* translators: %s: field name, such as Access token. */
			__( 'Hide %s', 'jetpack-flow-pkg' )
		: /* translators: %s: field name, such as Access token. */
			__( 'Show %s', 'jetpack-flow-pkg' );

	return (
		<InputControl
			{ ...props }
			label={ label }
			type={ isShown ? 'text' : 'password' }
			// While shown, it is a text field, which browsers may send to a spelling service.
			spellCheck={ false }
			autoCapitalize="none"
			suffix={
				<InputLayout.Slot padding="minimal">
					<IconButton
						label={ sprintf( buttonLabel, label ) }
						icon={ isShown ? unseen : seen }
						size="small"
						variant="minimal"
						onClick={ () => setIsShown( ! isShown ) }
					/>
				</InputLayout.Slot>
			}
		/>
	);
}
