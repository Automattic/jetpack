import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, isRTL } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { Button, Stack, Text } from '@wordpress/ui';
import { ServiceChip, type ChipActions, type DragActions } from './service-chip';
import { ServiceIcon } from './service-icon';
import type { ButtonStyle, Service, ServiceRow as Row } from '../types';
import type { DragEvent, Dispatch, JSX, SetStateAction } from 'react';

interface RowProps extends ChipActions, DragActions {
	onDrop: ( id: string, row: Row, index: number ) => void;
	row: Row;
	title: string;
	addLabel: string;
	ids: string[];
	byId: Map< string, Service >;
	buttonStyle: ButtonStyle;
	selectedId: string | null;
	onSelect: Dispatch< SetStateAction< string | null > >;
	onAdd: ( row: Row ) => void;
	focusAfter: { id: string; index: number } | null;
	onFocused: () => void;
}

/**
 * One row of enabled services, in reading order, ending with its own Add button.
 *
 * @param props             - Props.
 * @param props.row         - Which row.
 * @param props.title       - Heading.
 * @param props.addLabel    - Accessible name of the Add button.
 * @param props.ids         - Service IDs, in order.
 * @param props.byId        - Every service, by ID.
 * @param props.buttonStyle - The site's button style.
 * @param props.selectedId  - Service whose toolbar is open.
 * @param props.onSelect    - Sets the selected service.
 * @param props.onAdd       - Opens the Add dialog for this row.
 * @param props.focusAfter  - A removed service, and the position whose button takes focus once it is gone.
 * @param props.onFocused   - Called once it has.
 * @param props.dragging    - Service being dragged.
 * @param props.onDrop      - Moves the dragged service to a position in this row.
 * @return Row.
 */
export function ServiceRow( {
	row,
	title,
	addLabel,
	ids,
	byId,
	buttonStyle,
	selectedId,
	onSelect,
	onAdd,
	focusAfter,
	onFocused,
	dragging,
	onDrop,
	...actions
}: RowProps ): JSX.Element {
	const titleId = useId();
	const handleAdd = useCallback( () => onAdd( row ), [ onAdd, row ] );
	const groupRef = useRef< HTMLDivElement >( null );

	// Unknown IDs come from a service that went away; the server drops them on the next save.
	const present = ids.filter( id => byId.has( id ) );
	const [ dropIndex, setDropIndex ] = useState< number | null >( null );

	const handleDragOver = useCallback(
		( event: DragEvent< HTMLDivElement > ) => {
			if ( ! dragging ) {
				return;
			}
			event.preventDefault();
			event.dataTransfer.dropEffect = 'move';
			const chips = Array.from(
				event.currentTarget.querySelectorAll< HTMLElement >( ':scope > [data-service-id]' )
			);
			const rtl = isRTL();
			// The first button the pointer sits before, reading line by line as the row wraps.
			const index = chips.findIndex( chip => {
				const rect = chip.getBoundingClientRect();
				if ( event.clientY < rect.top ) {
					return true;
				}
				const middle = rect.left + rect.width / 2;
				return (
					event.clientY <= rect.bottom && ( rtl ? event.clientX > middle : event.clientX < middle )
				);
			} );
			setDropIndex( index === -1 ? chips.length : index );
		},
		[ dragging ]
	);
	const handleDragLeave = useCallback( ( event: DragEvent< HTMLDivElement > ) => {
		if ( ! event.currentTarget.contains( event.relatedTarget as Node | null ) ) {
			setDropIndex( null );
		}
	}, [] );
	const handleDrop = useCallback(
		( event: DragEvent< HTMLDivElement > ) => {
			event.preventDefault();
			if ( dragging && dropIndex !== null ) {
				onDrop( dragging.id, row, dropIndex );
			}
			setDropIndex( null );
		},
		[ dragging, dropIndex, onDrop, row ]
	);
	// A drag that ends anywhere else leaves no marker behind.
	useEffect( () => {
		if ( ! dragging ) {
			setDropIndex( null );
		}
	}, [ dragging ] );
	const draggedService = dragging ? byId.get( dragging.id ) : undefined;
	// A dashed copy of the dragged button, the same size, where it will land.
	const marker = ( key: string ) =>
		draggedService && (
			<span
				key={ key }
				className="jetpack-sharing-likes__drop-ghost"
				aria-hidden="true"
				style={ { inlineSize: dragging?.width, blockSize: dragging?.height } }
			>
				{ buttonStyle !== 'text' && <ServiceIcon service={ draggedService } /> }
				{ buttonStyle !== 'icon' && draggedService.name }
			</span>
		);

	// The removed button took keyboard focus with it: hand it to the one now in its place, or to Add.
	useEffect( () => {
		if ( ! focusAfter || present.includes( focusAfter.id ) ) {
			return;
		}
		const buttons = groupRef.current?.querySelectorAll< HTMLButtonElement >( ':scope > button' );
		if ( buttons?.length ) {
			buttons[ Math.min( focusAfter.index, buttons.length - 1 ) ].focus();
		}
		onFocused();
	}, [ focusAfter, onFocused, present ] );

	return (
		<Stack direction="column" gap="sm">
			<Text variant="heading-sm" render={ <h3 id={ titleId } /> }>
				{ title }
			</Text>
			<Stack
				direction="row"
				gap="sm"
				wrap="wrap"
				align="center"
				role="group"
				aria-labelledby={ titleId }
				ref={ groupRef }
				onDragOver={ handleDragOver }
				onDragLeave={ handleDragLeave }
				onDrop={ handleDrop }
			>
				{ present.map( ( id, index ) => [
					dropIndex === index && marker( `marker-${ id }` ),
					<ServiceChip
						key={ id }
						service={ byId.get( id ) as Service }
						row={ row }
						index={ index }
						count={ present.length }
						buttonStyle={ buttonStyle }
						selected={ selectedId === id }
						onSelect={ onSelect }
						dragging={ dragging }
						{ ...actions }
					/>,
				] ) }
				{ dropIndex === present.length && marker( 'marker-end' ) }
				<Button variant="minimal" tone="brand" aria-label={ addLabel } onClick={ handleAdd }>
					<Button.Icon icon={ plus } />
					{ __( 'Add', 'jetpack-sharing-likes' ) }
				</Button>
			</Stack>
		</Stack>
	);
}
