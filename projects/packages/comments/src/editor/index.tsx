/* @jsxImportSource react */
// First: they fill gaps and set translations the modules below rely on as they load.
import './polyfills';
import './locale';
import {
	BlockEditorProvider,
	BlockList,
	BlockTools,
	ObserveTyping,
	WritingFlow,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import * as code from '@wordpress/block-library/build-module/code/index.mjs';
import * as list from '@wordpress/block-library/build-module/list/index.mjs';
import * as listItem from '@wordpress/block-library/build-module/list-item/index.mjs';
import * as paragraph from '@wordpress/block-library/build-module/paragraph/index.mjs';
import * as quote from '@wordpress/block-library/build-module/quote/index.mjs';
import { createBlock, parse, serialize, setDefaultBlockName, type Block } from '@wordpress/blocks';
import { Popover, SlotFillProvider } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	Component,
	createRoot,
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useReducer,
	useRef,
} from '@wordpress/element';
import '@wordpress/format-library';
import { unregisterFormatType, type RichTextData } from '@wordpress/rich-text';
import { registerEmbedBlock } from './embed';
import { history } from './history';
import { registerImageBlock } from './image';
import { BlockToolbar } from './toolbar';
import type { BoundaryProps, EditorProps, EditorSelection, WritingAreaProps } from './types';
import type { KeyboardEvent, MouseEvent } from 'react';

import './style.scss';

// The chunk runs once per page, however many forms it serves.
[ paragraph, list, listItem, quote, code ].forEach( block => block.init() );
setDefaultBlockName( paragraph.name );
// Formats whose markup kses strips from a comment, so none is offered.
[
	'core/image',
	'core/underline',
	'core/text-color',
	'core/subscript',
	'core/superscript',
	'core/keyboard',
	'core/language',
	'core/math',
].forEach( name => unregisterFormatType( name ) );

const settings = {
	isRTL: document.documentElement.dir === 'rtl',
	hasFixedToolbar: true,
	// A comment has no wide or full width.
	supportsLayout: false,
};

// A render error would otherwise leave an empty box where the textarea was.
class Boundary extends Component< BoundaryProps, { failed: boolean } > {
	state = { failed: false };

	static getDerivedStateFromError() {
		return { failed: true };
	}

	componentDidCatch( error: unknown ) {
		this.props.onError( error );
	}

	render() {
		return this.state.failed ? null : this.props.children;
	}
}

// A draft from the editor is block markup; anything else is plain text for one paragraph.
// Markup can parse to nothing, as when its only block is no longer registered, and that gets
// an empty paragraph: the editor reports itself ready only once it has a block to draw.
const toBlocks = ( content: string ) => {
	const parsed = content.includes( '<!-- wp:' ) ? parse( content ) : null;
	if ( parsed ) {
		return parsed.length ? parsed : [ createBlock( 'core/paragraph' ) ];
	}

	return [
		createBlock( 'core/paragraph', {
			content: content
				.trim()
				.replace( /&/g, '&amp;' )
				.replace( /</g, '&lt;' )
				.replace( /\n/g, '<br>' ),
		} ),
	];
};

// The reader reached into the textarea to get here, so the caret goes where they put it.
const FocusOnMount = ( { offset }: { offset: () => number } ) => {
	const { selectBlock, selectionChange } = useDispatch( blockEditorStore );
	const last = useSelect( select => select( blockEditorStore ).getBlockOrder().at( -1 ), [] );
	const done = useRef( false );

	// The provider hands its blocks to the store after the first render.
	useEffect( () => {
		if ( last && ! done.current ) {
			done.current = true;
			const at = offset();
			if ( at < 0 ) {
				selectBlock( last, -1 );
			} else {
				// WebKit won't follow a selection into a contenteditable, so the block is focused,
				// and `true` does that without moving the caret to an edge.
				// @ts-expect-error useFocusFirstElement handles `true`, which InitialPosition omits.
				selectBlock( last, true );
				selectionChange( last, 'content', at, at );
			}
		}
	}, [ last, offset, selectBlock, selectionChange ] );

	return null;
};

// A block stays selected without focus, so its toolbar shows before the reader clicks in.
const SelectWithoutFocus = () => {
	const { selectionChange } = useDispatch( blockEditorStore );
	const { last, end, selected } = useSelect( select => {
		const { getBlockOrder, getBlockAttributes, getSelectedBlockClientId } =
			select( blockEditorStore );
		const clientId = getBlockOrder().at( -1 );
		const content = clientId
			? ( getBlockAttributes( clientId )?.content as RichTextData | undefined )
			: undefined;

		return {
			last: clientId,
			end: content?.text?.length ?? 0,
			selected: getSelectedBlockClientId(),
		};
	}, [] );

	useEffect( () => {
		if ( last && ! selected ) {
			selectionChange( last, 'content', end, end );
		}
	}, [ last, end, selected, selectionChange ] );

	return null;
};

// Before paint, once the provider has handed its blocks to the store and they are drawn.
const ReadyWhenDrawn = ( { onReady }: { onReady: () => void } ) => {
	const drawn = useSelect( select => select( blockEditorStore ).getBlockCount() > 0, [] );

	useLayoutEffect( () => {
		if ( drawn ) {
			onReady();
		}
	}, [ drawn, onReady ] );

	return null;
};

// The undo and redo shortcuts, which live in the post editor, not the block editor.
const WritingArea = ( { undo, redo, children }: WritingAreaProps ) => {
	const onKeyDown = useCallback(
		( event: KeyboardEvent< HTMLDivElement > ) => {
			if ( ( event.metaKey || event.ctrlKey ) && event.key.toLowerCase() === 'z' ) {
				event.preventDefault();
				if ( event.shiftKey ) {
					redo();
				} else {
					undo();
				}
			}
		},
		[ undo, redo ]
	);

	return <div onKeyDownCapture={ onKeyDown }>{ children }</div>;
};

const Editor = ( {
	initialContent,
	labels,
	focus,
	showToolbar,
	onChange,
	onReady,
}: Omit< EditorProps, 'onError' | 'placeholder' > ) => {
	const [ { present }, dispatch ] = useReducer( history, null, () => {
		const blocks = toBlocks( initialContent );

		return {
			past: [],
			present: { blocks, markup: serialize( blocks ), selection: undefined },
			future: [],
		};
	} );
	const { blocks, markup, selection } = present;
	// An image or embed still waiting for its URL saves nothing, so the server would post an empty comment.
	const isEmpty = blocks.every( ( { name, attributes } ) =>
		name === 'core/paragraph'
			? ! String( attributes.content ?? '' ).trim()
			: ( name === 'core/image' || name === 'core/embed' ) && ! attributes.url
	);

	// Here, not in the handlers below, so an undo reaches the form too.
	useEffect( () => {
		// Empty paragraphs serialize to markup, which is not a comment.
		onChange( isEmpty ? '' : markup );
	}, [ isEmpty, markup, onChange ] );

	// An empty box is one line to type on, so a click anywhere in it lands there.
	// Not mousedown: rich text is uneditable from pointerdown to pointerup on a click outside it.
	const onClick = useCallback(
		( event: MouseEvent< HTMLDivElement > ) => {
			if ( isEmpty && ! ( event.target as Element ).closest( '[data-block]' ) ) {
				[ ...event.currentTarget.querySelectorAll< HTMLElement >( '[contenteditable="true"]' ) ]
					.at( -1 )
					?.focus();
			}
		},
		[ isEmpty ]
	);

	// The block editor sends a persistent change to onChange and the rest of a burst to onInput.
	const onBlocksInput = useCallback(
		( next: Block[], options?: { selection?: EditorSelection } ) =>
			dispatch( { type: 'edit', blocks: next, selection: options?.selection, persistent: false } ),
		[]
	);
	const onBlocksChange = useCallback(
		( next: Block[], options?: { selection?: EditorSelection } ) =>
			dispatch( { type: 'edit', blocks: next, selection: options?.selection, persistent: true } ),
		[]
	);
	const undo = useCallback( () => dispatch( { type: 'undo' } ), [] );
	const redo = useCallback( () => dispatch( { type: 'redo' } ), [] );
	// Backspace just after a shortcut such as "- " calls this to undo the conversion.
	const editorSettings = useMemo( () => ( { ...settings, __experimentalUndo: undo } ), [ undo ] );
	// Into the paragraph the text became, which lost its trimmed whitespace.
	const offset = useCallback( () => {
		const at = focus?.() ?? -1;
		if ( at < 0 || initialContent.includes( '<!-- wp:' ) ) {
			return -1;
		}
		const text = initialContent.trim();
		const lead = initialContent.indexOf( text );
		return Math.min( Math.max( at - lead, 0 ), text.length );
	}, [ focus, initialContent ] );

	return (
		<SlotFillProvider>
			<BlockEditorProvider
				value={ blocks }
				// Read only when an undo or redo resets the blocks, which would otherwise drop the caret.
				selection={ selection }
				onInput={ onBlocksInput }
				onChange={ onBlocksChange }
				settings={ editorSettings }
				useSubRegistry
			>
				{ onReady && <ReadyWhenDrawn onReady={ onReady } /> }
				{ focus && <FocusOnMount offset={ offset } /> }
				{ showToolbar && <SelectWithoutFocus /> }
				<WritingArea undo={ undo } redo={ redo }>
					<div className="jetpack-comments__toolbar">
						<BlockToolbar labels={ labels } />
					</div>
					{ /* In the page, not an iframe, so the blocks wear the theme's type. */ }
					<BlockTools>
						<WritingFlow className="editor-styles-wrapper" onClick={ onClick }>
							<ObserveTyping>
								<BlockList />
							</ObserveTyping>
						</WritingFlow>
					</BlockTools>
				</WritingArea>
				<Popover.Slot />
			</BlockEditorProvider>
		</SlotFillProvider>
	);
};

/**
 * Replace the comment textarea's typing with the block editor.
 *
 * @param container - Where the editor renders.
 * @param props     - Editor props.
 * @return A function that unmounts the editor, for a host whose form comes and goes.
 */
export const mountEditor = ( container: HTMLElement, props: EditorProps ) => {
	registerEmbedBlock( props.labels, props.previewEmbeds ?? true, props.fetchEmbed );
	registerImageBlock( props.labels, props.previewEmbeds ?? true );
	// For the stylesheet rather than a block attribute, which a split copies and the draft keeps.
	if ( props.placeholder ) {
		container.style.setProperty(
			'--jetpack-comments-placeholder',
			JSON.stringify( props.placeholder )
		);
	}
	const root = createRoot( container );
	root.render(
		<Boundary onError={ props.onError }>
			<Editor { ...props } />
		</Boundary>
	);

	return () => root.unmount();
};
