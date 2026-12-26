import {
	createContext,
	useContext,
	useEffect,
	useMemo,
	useReducer,
	useRef,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { tokenLabel, tokensIn, toToken } from '../tokens';
import { TOKEN_CLASS } from './token-text';
import type { DragEvent, KeyboardEvent, ReactNode } from 'react';

/** Its own type, so that a badge cannot be dropped as text where tokens do nothing. */
export const TOKEN_MIME = 'application/x-jetpack-flow-token';

type Editor = { value: string; multiline: boolean; insert: ( token: string ) => void };
type Shared = { all: Set< Editor >; last: Editor | null; update: () => void };

const Editors = createContext< Shared | null >( null );

/**
 * Lets the badges of the surrounding TokenFields go into an input.
 *
 * @param value     - The text, with tokens.
 * @param multiline - Whether the input is for longer text.
 * @param insert    - Puts a token at the caret.
 * @return Tells that the input is the one in use.
 */
export function useTokenEditor( value: string, multiline: boolean, insert: Editor[ 'insert' ] ) {
	const editors = useContext( Editors );
	const editor = useRef< Editor >( { value, multiline, insert } );

	useEffect( () => {
		Object.assign( editor.current, { value, multiline, insert } );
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

	useEffect( () => {
		editors?.update();
	}, [ editors, value ] );

	return () => {
		if ( editors ) {
			editors.last = editor.current;
			editors.update();
		}
	};
}

type Props = {
	tokens: string[];
	/** What to know about the values. */
	note?: string;
	children: ReactNode;
};

/** Fields, and below them the values to click or drag into their text, once into each. */
export function TokenFields( { tokens, note, children }: Props ) {
	const [ , update ] = useReducer( ( count: number ) => count + 1, 0 );
	const editors = useMemo< Shared >( () => ( { all: new Set(), last: null, update } ), [] );

	const all = [ ...editors.all ];
	// Before any input was used, the longest text is the likeliest place.
	const editor = editors.last ?? all.find( ( { multiline } ) => multiline ) ?? all[ 0 ];
	const used = tokensIn( editor?.value ?? '' );
	const unused = tokens.filter( name => ! used.includes( name ) );

	const insert = ( name: string ) => editor?.insert( toToken( name ) );

	return (
		<Editors.Provider value={ editors }>
			{ children }
			{ unused.length > 0 && (
				<Stack direction="column" gap="sm">
					<Text variant="body-sm">
						{ __( 'Click or drag a value into the text:', 'jetpack-flow-pkg' ) }
					</Text>
					<Stack wrap="wrap" gap="xs">
						{ unused.map( name => (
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
					{ note && <Text variant="body-sm">{ note }</Text> }
				</Stack>
			) }
		</Editors.Provider>
	);
}
