import { Button, Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { icon } from '../icon.jsx';

/**
 * "Activate Forms" placeholder. Kept free of the block's editor, since the placeholder-only bundle
 * loaded while Forms is off uses it too.
 *
 * @param {object}          props                - Props.
 * @param {Function}        props.changeStatus   - Turns the Forms module on.
 * @param {boolean}         props.isLoading      - Whether the module is being turned on.
 * @param {boolean}         props.isModuleActive - Whether the module is on.
 * @param {string}          [props.instructions] - Text that replaces the activation nudge.
 * @param {React.ReactNode} [props.children]     - Action that replaces the Activate button.
 * @return {React.ReactNode} The placeholder.
 */
export const ContactFormPlaceholder = ( {
	changeStatus,
	isLoading,
	isModuleActive,
	instructions,
	children,
} ) => {
	const enableModule = () => {
		return changeStatus( true );
	};

	return (
		<Placeholder
			icon={ icon }
			instructions={
				instructions ??
				__( 'You’ll need to activate the Forms feature to use this block.', 'jetpack-forms' )
			}
			label={ __( 'Form', 'jetpack-forms' ) }
		>
			{ children ?? (
				<Button
					disabled={ isModuleActive || isLoading }
					isBusy={ isLoading }
					onClick={ enableModule }
					variant="secondary"
				>
					{ isLoading
						? __( 'Activating Forms', 'jetpack-forms' )
						: __( 'Activate Forms', 'jetpack-forms', 0 ) }
				</Button>
			) }
		</Placeholder>
	);
};
