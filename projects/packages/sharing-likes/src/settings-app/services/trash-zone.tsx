import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { trash } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { Dragging } from './service-chip';
import type { DragEvent, JSX } from 'react';

/**
 * A place to drop a dragged button to remove it, shown only while dragging; the toolbar's Remove serves the keyboard.
 *
 * @param props          - Props.
 * @param props.dragging - Button being dragged.
 * @param props.onDrop   - Removes it.
 * @return Zone, or null when nothing is being dragged.
 */
export function TrashZone( {
	dragging,
	onDrop,
}: {
	dragging: Dragging | null;
	onDrop: ( id: string ) => void;
} ): JSX.Element | null {
	const [ over, setOver ] = useState( false );

	const handleDragOver = useCallback( ( event: DragEvent ) => {
		event.preventDefault();
		event.dataTransfer.dropEffect = 'move';
		setOver( true );
	}, [] );
	const handleDragLeave = useCallback( ( event: DragEvent ) => {
		if ( ! event.currentTarget.contains( event.relatedTarget as Node | null ) ) {
			setOver( false );
		}
	}, [] );
	const handleDrop = useCallback(
		( event: DragEvent ) => {
			event.preventDefault();
			setOver( false );
			if ( dragging ) {
				onDrop( dragging.id );
			}
		},
		[ dragging, onDrop ]
	);

	if ( ! dragging ) {
		return null;
	}

	return (
		<div
			className="jetpack-sharing-likes__trash-zone"
			data-over={ over || undefined }
			aria-hidden="true"
			onDragOver={ handleDragOver }
			onDragLeave={ handleDragLeave }
			onDrop={ handleDrop }
		>
			<Icon icon={ trash } />
			{ __( 'Drag here to remove', 'jetpack-sharing-likes' ) }
		</div>
	);
}
