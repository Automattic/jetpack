import { useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { InputControl, Stack, Textarea } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import { hasToken, parseToken, splitTokens, tokenLabel, tokensIn, toToken } from '../tokens';
import { TOKEN_MIME, useTokenEditor } from './token-fields';
import { TOKEN_CLASS } from './token-text';
import type {
	ClipboardEvent,
	CSSProperties,
	DragEvent,
	FocusEvent,
	HTMLAttributes,
	KeyboardEvent,
	MouseEvent,
} from 'react';

type Props = {
	/** Text with tokens in braces, which are never shown. */
	value: string;
	onChange: ( value: string ) => void;
	/** Without rows it is a single line, which wraps when it is long. */
	rows?: number;
	dir?: 'ltr';
	/** Whether a token can have a text to use when its value is empty. */
	hasFallbacks?: boolean;
};
type Selected = { start: number; end: number };

/** Typing within this time is undone at once. */
const UNDO_GROUP_MS = 800;
const TOKEN_BEFORE = /\{\{[^{}]*\}\}$/;
const TOKEN_AFTER = /^\{\{[^{}]*\}\}/;

/** Where the token starts that ends at the caret. */
const tokenStartBefore = ( text: string, caret?: number ) => {
	const before = caret === undefined ? null : text.slice( 0, caret ).match( TOKEN_BEFORE );
	return before && hasToken( before[ 0 ] ) ? ( before.index ?? null ) : null;
};

/** The badge being dragged from a text, which its new place takes over. */
let moving: HTMLElement | null = null;

const createBadge = ( token: string ) => {
	const badge = document.createElement( 'span' );
	badge.className = TOKEN_CLASS;
	badge.contentEditable = 'false';
	badge.draggable = true;
	badge.dataset.token = token;
	badge.textContent = tokenLabel( token );
	return badge;
};

/** What a part of the field stands for. A <br> only gives the caret a place. */
const textOf = ( node: Node ): string => {
	if ( node instanceof HTMLElement && node.dataset.token ) {
		return node.dataset.token;
	}
	if ( node instanceof Text ) {
		return node.data;
	}
	// Browsers put lines that are dropped or dictated in a <div> each.
	const isNextLine = node instanceof HTMLDivElement && node.previousSibling;
	return ( isNextLine ? '\n' : '' ) + contentOf( node );
};

const contentOf = ( node: Node ) => Array.from( node.childNodes ).map( textOf ).join( '' );

/** All offsets are in the value, where a badge is as long as its token. */
const offsetOf = ( field: HTMLElement, node: Node, offset: number ) => {
	const range = document.createRange();
	range.setStart( field, 0 );
	range.setEnd( node, offset );
	return contentOf( range.cloneContents() ).length;
};

const placeCaret = ( field: HTMLElement, offset: number ) => {
	const selection = field.ownerDocument.defaultView?.getSelection();
	let left = offset;
	for ( const [ index, child ] of Array.from( field.childNodes ).entries() ) {
		const { length } = textOf( child );
		if ( child instanceof Text && left <= length ) {
			selection?.collapse( child, left );
			return;
		}
		if ( left < length || length === 0 ) {
			selection?.collapse( field, index );
			return;
		}
		left -= length;
	}
	selection?.collapse( field, field.childNodes.length );
};

const offsetAtPoint = ( field: HTMLElement, x: number, y: number ) => {
	const position = document.caretPositionFromPoint?.( x, y );
	const range = position ? null : document.caretRangeFromPoint?.( x, y );
	const node = position?.offsetNode ?? range?.startContainer;
	return node && field.contains( node )
		? offsetOf( field, node, position?.offset ?? range?.startOffset ?? 0 )
		: contentOf( field ).length;
};

/** The Textarea of the design system, with tokens as badges in the text. */
export function TokenInput( { value, onChange, rows, dir, hasFallbacks }: Props ) {
	const multiline = !! rows;
	const field = useRef< HTMLElement >( null );
	const current = useRef< string | null >( null );
	const selected = useRef< Selected >( { start: 0, end: 0 } );
	/** Where the token starts that was clicked or has the caret after it. */
	const [ chosenAt, setChosenAt ] = useState< number | null >( null );
	const history = useRef( {
		undo: [] as [ string, number ][],
		redo: [] as [ string, number ][],
		at: 0,
	} );

	const write = ( next: string, caret?: number ) => {
		const el = field.current as HTMLElement;
		const parts = splitTokens( next );
		el.replaceChildren(
			...parts
				.map( ( part, index ) => ( index % 2 ? createBadge( part ) : part ) )
				.filter( Boolean )
		);
		if ( ! next || next.endsWith( '\n' ) || ( parts.length > 1 && ! parts.at( -1 ) ) ) {
			// Without it, no caret shows after a last badge or on a last empty line.
			el.append( document.createElement( 'br' ) );
		}
		current.current = next;
		const at = caret ?? next.length;
		selected.current = { start: at, end: at };
		setChosenAt( tokenStartBefore( next, caret ) );
		if ( caret !== undefined ) {
			el.focus();
		}
		if ( el.contains( el.ownerDocument.activeElement ) ) {
			placeCaret( el, at );
		}
	};

	// The browser owns the content while typing; only a value from elsewhere is written to it.
	useLayoutEffect( () => {
		if ( value !== current.current ) {
			write( value );
		}
	}, [ value ] );

	useEffect( () => {
		const el = field.current;
		const focus = () => el?.focus();
		// A label only focuses native inputs by itself.
		const label = el?.id ? document.querySelector( `label[for="${ el.id }"]` ) : null;
		label?.addEventListener( 'click', focus );
		return () => label?.removeEventListener( 'click', focus );
	}, [] );

	const remember = ( next: string ) => {
		const { undo, at } = history.current;
		const before = current.current ?? '';
		const now = Date.now();
		const isTyping = Math.abs( next.length - before.length ) === 1;
		if ( ! isTyping || now - at > UNDO_GROUP_MS || ! undo.length ) {
			undo.push( [ before, selected.current.start ] );
		}
		history.current.redo = [];
		history.current.at = isTyping ? now : 0;
	};

	const change = ( next: string, caret: number ) => {
		remember( next );
		write( next, caret );
		onChange( next );
	};

	const replace = ( { start, end }: Selected, text: string ) => {
		const now = current.current ?? '';
		change( now.slice( 0, start ) + text + now.slice( end ), start + text.length );
	};

	const travel = ( from: 'undo' | 'redo', to: 'undo' | 'redo' ) => {
		const entry = history.current[ from ].pop();
		if ( entry ) {
			history.current[ to ].push( [ current.current ?? '', selected.current.start ] );
			history.current.at = 0;
			write( ...entry );
			onChange( entry[ 0 ] );
		}
	};

	const updateSelected = () => {
		const el = field.current;
		const selection = el?.ownerDocument.defaultView?.getSelection();
		if ( el && selection?.rangeCount && el.contains( selection.anchorNode ) ) {
			const { startContainer, startOffset, endContainer, endOffset } = selection.getRangeAt( 0 );
			selected.current = {
				start: offsetOf( el, startContainer, startOffset ),
				end: offsetOf( el, endContainer, endOffset ),
			};
			const { start, end } = selected.current;
			setChosenAt( tokenStartBefore( current.current ?? '', start === end ? end : undefined ) );
		}
	};

	const chosen =
		hasFallbacks && chosenAt !== null ? value.slice( chosenAt ).match( TOKEN_AFTER )?.[ 0 ] : null;

	const setFallback = ( fallback: string ) => {
		if ( ! chosen || chosenAt === null ) {
			return;
		}
		const token = toToken( parseToken( chosen ).name, fallback );
		const next = value.slice( 0, chosenAt ) + token + value.slice( chosenAt + chosen.length );
		remember( next );
		write( next );
		setChosenAt( chosenAt );
		onChange( next );
	};

	const activate = useTokenEditor( value, multiline, token => replace( selected.current, token ) );

	// Not for buttons, which would move from under the pointer.
	const onLeave = ( event: FocusEvent ) => {
		const next = event.relatedTarget;
		if (
			next?.matches( 'input, textarea, select, [role="textbox"]' ) &&
			! event.currentTarget.contains( next )
		) {
			setChosenAt( null );
		}
	};

	const onClick = ( event: MouseEvent ) => {
		const { target } = event;
		const el = field.current;
		if ( el && target instanceof HTMLElement && target.dataset.token ) {
			setChosenAt( offsetOf( el, el, Array.from( el.childNodes ).indexOf( target ) ) );
		}
	};

	const onInput = () => {
		const el = field.current as HTMLElement;
		const text = contentOf( el );
		const next = multiline ? text : text.replace( /[\r\n]+/g, ' ' );
		remember( next );
		updateSelected();
		const isForeign = Array.from( el.childNodes ).some( node =>
			node instanceof Text ? hasToken( node.data ) : node instanceof HTMLDivElement
		);
		if ( next !== text || isForeign ) {
			write( next, Math.min( selected.current.end, next.length ) );
		}
		current.current = next;
		onChange( next );
	};

	const onKeyDown = ( event: KeyboardEvent ) => {
		// Enter also confirms a word in an input method, such as for Japanese.
		if ( event.nativeEvent.isComposing || event.keyCode === 229 ) {
			return;
		}
		updateSelected();
		const { start, end } = selected.current;
		const key = event.key.toLowerCase();
		if ( ( event.metaKey || event.ctrlKey ) && ! event.altKey && ( key === 'z' || key === 'y' ) ) {
			event.preventDefault();
			if ( key === 'y' || event.shiftKey ) {
				travel( 'redo', 'undo' );
			} else {
				travel( 'undo', 'redo' );
			}
			return;
		}
		if ( event.key === 'Enter' ) {
			event.preventDefault();
			if ( multiline ) {
				replace( { start, end }, '\n' );
			} else {
				field.current?.closest( 'form' )?.requestSubmit();
			}
			return;
		}
		if ( start === end && ( event.key === 'Backspace' || event.key === 'Delete' ) ) {
			const text = current.current ?? '';
			const before = event.key === 'Backspace' && text.slice( 0, start ).match( TOKEN_BEFORE );
			const after = event.key === 'Delete' && text.slice( end ).match( TOKEN_AFTER );
			if ( before || after ) {
				event.preventDefault();
				replace(
					{
						start: start - ( before ? before[ 0 ].length : 0 ),
						end: end + ( after ? after[ 0 ].length : 0 ),
					},
					''
				);
			}
		}
	};

	const onCopy = ( event: ClipboardEvent ) => {
		updateSelected();
		const { start, end } = selected.current;
		if ( start === end ) {
			return;
		}
		event.preventDefault();
		event.clipboardData.setData( 'text/plain', ( current.current ?? '' ).slice( start, end ) );
		if ( event.type === 'cut' ) {
			replace( { start, end }, '' );
		}
	};

	const onPaste = ( event: ClipboardEvent ) => {
		event.preventDefault();
		updateSelected();
		const text = event.clipboardData.getData( 'text/plain' ).replace( /\r\n?/g, '\n' );
		if ( text ) {
			replace( selected.current, multiline ? text : text.replace( /\n+/g, ' ' ) );
		}
	};

	const onDragStart = ( event: DragEvent ) => {
		const { target } = event;
		if ( target instanceof HTMLElement && target.dataset.token ) {
			moving = target;
			event.dataTransfer.setData( TOKEN_MIME, target.dataset.token );
			event.dataTransfer.effectAllowed = 'move';
			return;
		}
		updateSelected();
		const { start, end } = selected.current;
		event.dataTransfer.setData( 'text/plain', ( current.current ?? '' ).slice( start, end ) );
	};

	const onDragOver = ( event: DragEvent ) => {
		const el = field.current;
		if ( el && event.dataTransfer.types.includes( TOKEN_MIME ) ) {
			event.preventDefault();
			event.dataTransfer.dropEffect = moving ? 'move' : 'copy';
			el.focus();
			placeCaret( el, offsetAtPoint( el, event.clientX, event.clientY ) );
		}
	};

	const onDrop = ( event: DragEvent ) => {
		const token = event.dataTransfer.getData( TOKEN_MIME );
		const el = field.current;
		const badge = moving;
		moving = null;
		if ( ! token || ! el ) {
			return;
		}
		event.preventDefault();
		const isOwn = !! badge && el.contains( badge );
		if ( ! isOwn && tokensIn( contentOf( el ) ).includes( tokensIn( token )[ 0 ] ) ) {
			return;
		}
		const at = offsetAtPoint( el, event.clientX, event.clientY );
		if ( ! isOwn ) {
			replace( { start: at, end: at }, token );
			const source = badge?.parentElement;
			// The other field changes the same step, so it has to wait for this change.
			setTimeout( () => {
				badge?.remove();
				source?.dispatchEvent( new InputEvent( 'input', { bubbles: true } ) );
			} );
			return;
		}
		const index = Array.from( el.childNodes ).indexOf( badge );
		const from = offsetOf( el, el, index );
		const text = current.current ?? '';
		const rest = text.slice( 0, from ) + text.slice( from + token.length );
		const to = at > from ? Math.max( from, at - token.length ) : at;
		change( rest.slice( 0, to ) + token + rest.slice( to ), to + token.length );
	};

	return (
		<Stack direction="column" gap="sm" onBlur={ onLeave }>
			<Textarea
				// The value and the label go through the Textarea, but the element is not a native input.
				ref={ field as React.Ref< HTMLTextAreaElement > }
				value={ value }
				render={ ( props: HTMLAttributes< HTMLElement > ) => {
					const { onFocus, onBlur, className, ...attributes } = props;
					// Only native inputs have these.
					for ( const name of [ 'value', 'onChange', 'rows' ] ) {
						delete attributes[ name as keyof typeof attributes ];
					}
					return (
						<div
							{ ...noAutofill }
							{ ...attributes }
							className={ `${ className ?? '' } jetpack-flow-token-input` }
							style={ { '--jetpack-flow-rows': rows ?? 1 } as CSSProperties }
							dir={ dir }
							contentEditable="plaintext-only"
							role="textbox"
							tabIndex={ 0 }
							aria-multiline={ multiline }
							onFocus={ event => {
								onFocus?.( event );
								activate();
							} }
							onBlur={ onBlur }
							onSelect={ updateSelected }
							onClick={ onClick }
							onInput={ onInput }
							onKeyDown={ onKeyDown }
							onCopy={ onCopy }
							onCut={ onCopy }
							onPaste={ onPaste }
							onDragStart={ onDragStart }
							onDragEnd={ () => {
								moving = null;
							} }
							onDragOver={ onDragOver }
							onDrop={ onDrop }
						/>
					);
				} }
			/>
			{ chosen && (
				<InputControl
					{ ...noAutofill }
					label={ sprintf(
						/* translators: %s: name of a value, such as First name. */
						__( 'If “%s” is empty, use', 'jetpack-flow-pkg' ),
						tokenLabel( parseToken( chosen ).name )
					) }
					value={ parseToken( chosen ).fallback }
					onValueChange={ setFallback }
				/>
			) }
		</Stack>
	);
}
