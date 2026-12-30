import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

type ResetToTemplateButtonProps = {
	onClick: () => void;
};

/**
 * Link-style button that removes a post's saved message so templates apply again.
 *
 * @param props         - Component props.
 * @param props.onClick - Removes the saved message.
 * @return The button.
 */
export function ResetToTemplateButton( { onClick }: ResetToTemplateButtonProps ) {
	return (
		<Button variant="link" onClick={ onClick }>
			{ __( 'Reset to template', 'jetpack-publicize-pkg' ) }
		</Button>
	);
}
