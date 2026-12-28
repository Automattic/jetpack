import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link } from '@wordpress/route';
import { Card, Spinner, Stack, Text } from '@wordpress/ui';
import { fetchCatalog } from '../../src/ui/api';
import { FlowPage } from '../../src/ui/components/flow-page';
import { FlowSummary } from '../../src/ui/components/flow-summary';
import { flowFrom } from '../../src/ui/examples';
import type { Catalog } from '../../src/ui/types';
import '../../src/ui/style.scss';

function ExamplesStage() {
	const [ catalog, setCatalog ] = useState< Catalog | null >( null );
	const [ failed, setFailed ] = useState( false );

	useEffect( () => {
		fetchCatalog()
			.then( setCatalog )
			.catch( () => setFailed( true ) );
	}, [] );

	return (
		<FlowPage tab="examples">
			{ catalog ? (
				<div className="jetpack-flow jetpack-flow-examples">
					{ /* Safari drops the list role without its bullets. */ }
					<ul role="list" className="jetpack-flow-examples__list">
						{ catalog.examples.map( example => (
							<li key={ example.id }>
								<Card.Root
									className="jetpack-flow-examples__card"
									render={ <Link to={ `/example/${ example.id }` } /> }
								>
									<Card.Header>
										<Card.Title render={ <h2 /> }>{ example.name }</Card.Title>
									</Card.Header>
									<Card.Content>
										<FlowSummary flow={ flowFrom( example, catalog ) } catalog={ catalog } />
									</Card.Content>
								</Card.Root>
							</li>
						) ) }
					</ul>
				</div>
			) : (
				<Stack align="center" justify="center" className="jetpack-flow-loading">
					{ failed ? (
						<Text>{ __( 'Could not load the examples.', 'jetpack-flow-pkg' ) }</Text>
					) : (
						<Spinner />
					) }
				</Stack>
			) }
		</FlowPage>
	);
}

export const stage = ExamplesStage;
