import { createContext, useContext, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Badge, Button, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import { fetchFlows, saveDraft } from '../api';
import { FLOW_FAILED, FLOW_STATUSES, isForFailures, statusOf } from '../flow-status';
import { errorText } from './single-account';
import type { Flow } from '../types';

/** Does what leaves the page, after asking about unsaved changes. */
export const LeaveContext = createContext< ( leave: () => void ) => void >( leave => leave() );

/** The flows that act when another flow fails, and the way to them or to a first one. */
export function FailureFlows() {
	const navigate = useNavigate();
	const leave = useContext( LeaveContext );
	const [ flows, setFlows ] = useState< Flow[] | null >( null );
	const [ adding, setAdding ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		fetchFlows()
			.then( all => setFlows( all.filter( isForFailures ) ) )
			.catch( e => setError( errorText( e ) ) );
	}, [] );

	const add = async () => {
		setAdding( true );
		setError( '' );
		try {
			const flow = await saveDraft( {
				id: null,
				name: '',
				enabled: false,
				triggers: [ FLOW_FAILED ],
				steps: [],
			} );
			navigate( { href: `/edit/${ flow.id }` } );
		} catch ( e ) {
			setError( errorText( e ) );
			setAdding( false );
		}
	};

	return (
		<Stack direction="column" gap="lg" align="flex-start">
			{ error && (
				<Notice.Root intent="error">
					<Notice.Description>{ error }</Notice.Description>
				</Notice.Root>
			) }
			{ ! flows && ! error && <Spinner /> }
			{ flows?.map( flow => {
				const { label, intent } = FLOW_STATUSES[ statusOf( flow ) ];
				return (
					<Stack key={ flow.id } align="center" gap="sm" wrap="wrap">
						<Text>{ flow.name }</Text>
						<Badge intent={ intent }>{ label }</Badge>
					</Stack>
				);
			} ) }
			{ flows?.length === 0 && (
				<Button variant="outline" loading={ adding } onClick={ () => leave( add ) }>
					{ __( 'Add', 'jetpack-flow-pkg' ) }
				</Button>
			) }
			{ flows?.length === 1 && (
				<Button
					variant="outline"
					onClick={ () => leave( () => navigate( { href: `/edit/${ flows[ 0 ].id }` } ) ) }
				>
					{ __( 'View & edit', 'jetpack-flow-pkg' ) }
				</Button>
			) }
			{ !! flows && flows.length > 1 && (
				<Button
					variant="outline"
					onClick={ () => leave( () => navigate( { href: `/flows?trigger=${ FLOW_FAILED }` } ) ) }
				>
					{ __( 'View', 'jetpack-flow-pkg' ) }
				</Button>
			) }
		</Stack>
	);
}
