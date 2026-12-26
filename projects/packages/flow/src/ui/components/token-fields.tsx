import { createContext, useContext, useEffect, useMemo, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { tokenLabel, toToken } from '../tokens';
import { TOKEN_CLASS } from './token-text';
import type { DragEvent, KeyboardEvent, ReactNode } from 'react';

/** Its own type, so that a badge cannot be dropped as text where tokens do nothing. */
export const TOKEN_MIME = 'application/x-jetpack-flow-token';

type Editor = { multiline: boolean; insert: ( token: string ) => void };

const Editors = createContext< { all: Set< Editor >; last: Editor | null } | null >( null );

/**
 * Lets the badges of the surrounding TokenFields go into an input.
 *
 * @param multiline - Whether the input is for longer text.
 * @param insert    - Puts a token at the caret.
 * @return Tells that the input is the one in use.
 */
export function useTokenEditor( multiline: boolean, insert: Editor[ 'insert' ] ) {
	const editors = useContext( Editors );
	const editor = useRef< Editor >( { multiline, insert } );

	useEffect( () => {
		Object.assign( editor.current, { multiline, insert } );
	} );

	useEffect( () => {
		const own = editor.current;
		editors?.all.add( own );
		return () => {
			editors?.all.delete( own );
			if ( editors?.last === own ) {
				editors.last = null;
			}
		};
	}, [ editors ] );

	return () => {
		if ( editors ) {
			editors.last = editor.current;
		}
	};
}

/** Fields, and below them the values to click or drag into their text. */
export function TokenFields( { tokens, children }: { tokens: string[]; children: ReactNode } ) {
	const editors = useMemo(
		() => ( { all: new Set< Editor >(), last: null as Editor | null } ),
		[]
	);

	const insert = ( name: string ) => {
		const all = [ ...editors.all ];
		// Before any input was used, the longest text is the likeliest place.
		const editor = editors.last ?? all.find( ( { multiline } ) => multiline ) ?? all[ 0 ];
		editor?.insert( toToken( name ) );
	};

	return (
		<Editors.Provider value={ editors }>
			{ children }
			{ tokens.length > 0 && (
				<Stack direction="column" gap="sm">
					<Text variant="body-sm">
						{ __( 'Click or drag a value into the text:', 'jetpack-flow-pkg' ) }
					</Text>
					<Stack wrap="wrap" gap="xs">
						{ tokens.map( name => (
							// Firefox cannot drag a <button>.
							<span
								key={ name }
								role="button"
								tabIndex={ 0 }
								draggable
								className={ `${ TOKEN_CLASS } is-suggestion` }
								/* translators: %s: name of a value, such as Form title. */
								aria-label={ sprintf( __( 'Insert %s', 'jetpack-flow-pkg' ), tokenLabel( name ) ) }
								onClick={ () => insert( name ) }
								onKeyDown={ ( event: KeyboardEvent ) => {
									if ( event.key === 'Enter' || event.key === ' ' ) {
										event.preventDefault();
										insert( name );
									}
								} }
								onDragStart={ ( event: DragEvent ) => {
									event.dataTransfer.setData( TOKEN_MIME, toToken( name ) );
									event.dataTransfer.effectAllowed = 'copy';
								} }
							>
								{ tokenLabel( name ) }
							</span>
						) ) }
					</Stack>
				</Stack>
			) }
		</Editors.Provider>
	);
}
