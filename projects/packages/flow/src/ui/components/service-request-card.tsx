import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Card, Notice, Stack, Text } from '@wordpress/ui';
import { quoteTokens } from '../tokens';
import { DescribeServiceForm } from './describe-service-form';
import { Glow } from './glow';
import { ProductIcon } from './product-icon';
import type { ServiceRequest } from '../use-service-requests';

type Props = {
	request: ServiceRequest;
	onRetry: ( description: string ) => void;
	onRemove: () => void;
};

/** Stands in the list for a service while AI adds it, and lets people try again when it cannot. */
export function ServiceRequestCard( { request, onRetry, onRemove }: Props ) {
	const { description, error } = request;
	const card = useRef< HTMLDivElement >( null );

	useEffect( () => {
		card.current?.scrollIntoView( { block: 'nearest' } );
	}, [] );

	return (
		<Glow active={ ! error } className="is-wide jetpack-flow-enter">
			<Card.Root ref={ card } aria-busy={ ! error }>
				<Card.Header>
					<Stack align="center" gap="sm">
						<ProductIcon product="other_" size={ 24 } />
						<Card.Title>
							{ error
								? __( 'Service not added', 'jetpack-flow-pkg' )
								: __( 'Adding the service…', 'jetpack-flow-pkg' ) }
						</Card.Title>
					</Stack>
				</Card.Header>
				<Card.Content>
					<Notice.List>
						{ error ? (
							<>
								<Notice.Root intent="error">
									<Notice.Description>{ quoteTokens( error ) }</Notice.Description>
								</Notice.Root>
								<DescribeServiceForm
									initial={ description }
									submitLabel={ __( 'Try again', 'jetpack-flow-pkg' ) }
									onSubmit={ onRetry }
								>
									<Button variant="minimal" onClick={ onRemove }>
										{ __( 'Remove', 'jetpack-flow-pkg' ) }
									</Button>
								</DescribeServiceForm>
							</>
						) : (
							<Text className="jetpack-flow-request">{ description }</Text>
						) }
					</Notice.List>
				</Card.Content>
			</Card.Root>
		</Glow>
	);
}
