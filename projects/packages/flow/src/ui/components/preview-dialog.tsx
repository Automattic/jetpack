import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Badge, Button, Dialog, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import { fetchPreview } from '../api';
import { tokenLabel } from '../tokens';
import { ProductIcon } from './product-icon';
import { errorText } from './single-account';
import { TokenText } from './token-text';
import type { Catalog, Flow, Preview, PreviewStep } from '../types';
import type { ComponentProps } from 'react';

type Status = { label: string; intent: ComponentProps< typeof Badge >[ 'intent' ] };

const STATUSES: Record< PreviewStep[ 'status' ], Status > = {
	runs: { label: __( 'Runs', 'jetpack-flow-pkg' ), intent: 'stable' },
	waits: { label: __( 'Waits', 'jetpack-flow-pkg' ), intent: 'draft' },
	skipped: { label: __( 'Skipped', 'jetpack-flow-pkg' ), intent: 'draft' },
	stops: { label: __( 'Stops here', 'jetpack-flow-pkg' ), intent: 'draft' },
	fails: { label: __( 'Fails', 'jetpack-flow-pkg' ), intent: 'high' },
	depends: { label: __( 'Depends', 'jetpack-flow-pkg' ), intent: 'medium' },
};

/** Steps that send every value, not only those in their settings. */
const SENDS_ALL = [ 'webhook', 'post_to_url' ];

/** Why a step does not simply run, or what it would pick. */
const explain = ( { type, status, message }: PreviewStep ) => {
	const isSentence =
		status === 'fails' || status === 'runs' || ( type === 'pick_post' && status === 'stops' );
	if ( ! message || isSentence ) {
		return message;
	}
	return sprintf(
		/* translators: %s: conditions, such as "order_status is completed". */
		__( 'Only if %s', 'jetpack-flow-pkg' ),
		message
	);
};

function Steps( { steps, catalog }: { steps: PreviewStep[]; catalog: Catalog } ) {
	return (
		<Stack direction="column" gap="lg">
			{ steps.map( step => {
				const action = catalog.actions.find( ( { id } ) => id === step.type );
				const status = STATUSES[ step.status ];
				return (
					<Stack key={ step.step } direction="column" gap="xs">
						<Stack align="center" gap="sm">
							{ action && <ProductIcon product={ action.product } size={ 24 } /> }
							<Text variant="heading-sm">{ step.label }</Text>
							<Badge intent={ status.intent }>{ status.label }</Badge>
						</Stack>
						{ step.message && <Text>{ explain( step ) }</Text> }
						{ step.fields.map( ( { name, label, value } ) => (
							<Text key={ name } className="jetpack-flow-preview__field">
								<strong>{ label }</strong>: <TokenText text={ value } />
							</Text>
						) ) }
						{ SENDS_ALL.includes( step.type ) && step.sends.length > 0 && (
							<Text className="jetpack-flow-preview__field">
								<strong>{ __( 'Values it sends', 'jetpack-flow-pkg' ) }</strong>:{ ' ' }
								{ step.sends.map( tokenLabel ).join( ', ' ) }
							</Text>
						) }
					</Stack>
				);
			} ) }
		</Stack>
	);
}

/** Shows what the flow would do for real orders, posts and so on, as it is now in the editor. */
export function PreviewDialog( { flow, catalog }: { flow: Flow; catalog: Catalog } ) {
	const [ preview, setPreview ] = useState< Preview | null >( null );
	const [ error, setError ] = useState( '' );
	const latest = useRef( 0 );

	const load = ( isOpen: boolean ) => {
		const request = ++latest.current;
		if ( ! isOpen ) {
			return;
		}
		setPreview( null );
		setError( '' );
		fetchPreview( flow )
			.then( result => request === latest.current && setPreview( result ) )
			.catch( e => request === latest.current && setError( errorText( e ) ) );
	};

	const isReal = !! preview?.examples[ 0 ]?.about;
	return (
		<Dialog.Root onOpenChange={ load }>
			<Dialog.Trigger render={ <Button variant="outline" className="jetpack-flow-save" /> }>
				{ __( 'Preview', 'jetpack-flow-pkg' ) }
			</Dialog.Trigger>
			<Dialog.Popup>
				<Dialog.Header>
					<Dialog.Title>{ __( 'Preview', 'jetpack-flow-pkg' ) }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="xl">
						{ error && (
							<Notice.Root intent="error">
								<Notice.Description>{ error }</Notice.Description>
							</Notice.Root>
						) }
						{ ! preview && ! error && <Spinner /> }
						{ preview && (
							<Text>
								{ isReal
									? __(
											'What would happen for the latest ones on your site, as they are now. Nothing is sent.',
											'jetpack-flow-pkg'
										)
									: __(
											'There is no real example to show, so the values stay as names. Nothing is sent.',
											'jetpack-flow-pkg'
										) }
							</Text>
						) }
						{ preview?.examples.map( ( { about, label, steps } ) => (
							<Stack key={ about } direction="column" gap="md">
								{ label && (
									<Text variant="heading-md" render={ <h3 /> }>
										{ label }
									</Text>
								) }
								<Steps steps={ steps } catalog={ catalog } />
							</Stack>
						) ) }
					</Stack>
				</Dialog.Content>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
