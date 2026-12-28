import { __ } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { actionOf, stepTitle, triggerOf } from '../shortcuts';
import { ProductIcon } from './product-icon';
import type { Recipients } from '../prompt';
import type { Catalog, Flow } from '../types';

type Props = {
	flow: Flow;
	catalog: Catalog;
	/** Names of who the steps can send to. */
	recipients?: Recipients;
};

/** What starts a flow and what it does, one per line. */
export function FlowSummary( { flow, catalog, recipients = {} }: Props ) {
	return (
		<Stack direction="column" gap="md">
			{ flow.triggers.map( ( id, index ) => {
				const trigger = triggerOf( id, flow, catalog );
				return (
					<Stack key={ id } align="center" gap="sm">
						{ trigger && <ProductIcon product={ trigger.product } size={ 24 } /> }
						<Text variant="body-md">
							{ index === 0 ? __( 'When…', 'jetpack-flow-pkg' ) : __( 'Or', 'jetpack-flow-pkg' ) }{ ' ' }
							<strong>{ trigger?.label ?? id }</strong>
						</Text>
					</Stack>
				);
			} ) }
			{ flow.steps.map( ( step, index ) => {
				const action = actionOf( step, catalog );
				return (
					<Stack key={ step.id } align="center" gap="sm">
						{ action && <ProductIcon product={ action.product } size={ 24 } /> }
						<Text variant="body-md">
							{ index === 0 ? __( 'Then…', 'jetpack-flow-pkg' ) : __( 'And', 'jetpack-flow-pkg' ) }{ ' ' }
							<strong>{ stepTitle( step, catalog, recipients ) }</strong>
						</Text>
					</Stack>
				);
			} ) }
		</Stack>
	);
}
