import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Stack, TextareaControl } from '@wordpress/ui';
import type { FormEvent, ReactNode, Ref } from 'react';

type Props = {
	initial?: string;
	submitLabel: string;
	onSubmit: ( description: string ) => void;
	inputRef?: Ref< HTMLTextAreaElement >;
	/** More buttons, next to the one that submits. */
	children?: ReactNode;
};

/** Where people describe a service, for the site's AI to add. */
export function DescribeServiceForm( {
	initial = '',
	submitLabel,
	onSubmit,
	inputRef,
	children,
}: Props ) {
	const [ description, setDescription ] = useState( initial );

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		if ( description.trim() ) {
			setDescription( '' );
			onSubmit( description.trim() );
		}
	};

	return (
		<form onSubmit={ submit }>
			<Stack direction="column" gap="md">
				<TextareaControl
					ref={ inputRef }
					label={ __( 'Which service, and what should it do?', 'jetpack-flow-pkg' ) }
					description={ __(
						'Name the service and say what to send or receive. If it is not widely known, include a link to its API documentation.',
						'jetpack-flow-pkg'
					) }
					required
					value={ description }
					onValueChange={ setDescription }
				/>
				<Stack gap="sm" wrap="wrap">
					<Button type="submit">{ submitLabel }</Button>
					{ children }
				</Stack>
			</Stack>
		</form>
	);
}
