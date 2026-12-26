import {
	createPortal,
	useEffect,
	useId,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import { badgeClass, badgeProduct } from '../prompt';
import { suggest } from '../suggestions';
import { ProductIcon } from './product-icon';
import type { Pick, Prompt, Recipients, Suggestion } from '../prompt';
import type { Product } from '../types';
import type { CSSProperties, KeyboardEvent } from 'react';

type Props = {
	label: string;
	value: Prompt;
	suggestions: Suggestion[];
	recipients: Recipients;
	/** Actions that the text is about when it names none itself. */
	currentActions: string[];
	focusOnMount?: boolean;
	onChange: ( value: Prompt ) => void;
	onSubmit: () => void;
	/** Backspace was pressed with nothing left to delete. */
	onBackspace?: () => void;
};

type Menu = {
	items: Suggestion[];
	/** The typed words that the choice replaces. */
	node: TextNode;
	start: number;
	end: number;
	style: CSSProperties;
};
type TextNode = globalThis.Text;

const MENU_SPACE = 300;

const createBadge = ( pick: Pick ) => {
	const { kind, id, label } = pick;
	const badge = document.createElement( 'span' );
	badge.className = badgeClass( kind );
	badge.contentEditable = 'false';
	badge.dataset.kind = kind;
	badge.dataset.id = id;
	badge.dataset.label = label;
	if ( pick.kind === 'recipient' ) {
		badge.dataset.action = pick.action;
		badge.dataset.connection = pick.connection;
	} else {
		badge.dataset.product = pick.product;
	}
	if ( badgeProduct( pick ) ) {
		// React draws the logo here.
		const logo = document.createElement( 'span' );
		logo.dataset.logo = badgeProduct( pick );
		badge.append( logo );
	}
	badge.append( label );
	return badge;
};

const readBadge = ( { dataset }: HTMLElement ): Pick => {
	const { kind, id = '', label = '', action = '', connection = '' } = dataset;
	return kind === 'recipient'
		? { kind, id, label, action, connection }
		: { kind: kind as 'trigger' | 'action', id, label, product: dataset.product as Product };
};

const read = ( field: HTMLElement ): Prompt => {
	const parts: Prompt = [];
	const add = ( text: string ) => {
		const last = parts.at( -1 );
		if ( typeof last === 'string' ) {
			parts[ parts.length - 1 ] = last + text;
		} else if ( text ) {
			parts.push( text );
		}
	};
	field.childNodes.forEach( node => {
		if ( node instanceof HTMLElement && node.dataset.id ) {
			parts.push( readBadge( node ) );
		} else {
			add( node.nodeName === 'BR' ? '\n' : ( node.textContent ?? '' ) );
		}
	} );
	// Browsers leave a line break in a field that was emptied.
	return parts.length === 1 && parts[ 0 ] === '\n' ? [] : parts;
};

/** Who the last action before the text can send to, or the current actions when there is none. */
const recipientsFor = ( node: TextNode, recipients: Recipients, currentActions: string[] ) => {
	for ( let before = node.previousSibling; before; before = before.previousSibling ) {
		const { kind, id = '' } = before instanceof HTMLElement ? before.dataset : {};
		if ( kind === 'action' && recipients[ id ] ) {
			return recipients[ id ];
		}
	}
	return [ ...new Set( currentActions ) ].flatMap( id => recipients[ id ] ?? [] );
};

const hintOf = ( { kind, hint }: Suggestion ) =>
	hint ??
	{
		trigger: __( 'When', 'jetpack-flow-pkg' ),
		action: __( 'Then', 'jetpack-flow-pkg' ),
		recipient: __( 'To', 'jetpack-flow-pkg' ),
	}[ kind ];

const placeCaret = ( node: Node, offset: number ) =>
	node.ownerDocument?.defaultView?.getSelection()?.collapse( node, offset );

/** Where the menu goes: at the typed words, above them when there is more room. */
const menuStyle = ( field: HTMLElement, node: TextNode, start: number, end: number ) => {
	const range = document.createRange();
	range.setStart( node, start );
	range.setEnd( node, end );
	const words = range.getBoundingClientRect();
	const box = ( field.parentElement as HTMLElement ).getBoundingClientRect();
	// What the text is about, above the field, stays in sight.
	const top = field.previousElementSibling ? box.top : words.top;
	const below = window.innerHeight - words.bottom;
	const inline =
		getComputedStyle( field ).direction === 'rtl' ? box.right - words.right : words.left - box.left;
	const style: CSSProperties & Record< '--jetpack-flow-menu-inline', string > = {
		'--jetpack-flow-menu-inline': `${ inline }px`,
		...( below < MENU_SPACE && words.top > below
			? { insetBlockEnd: box.bottom - top }
			: { insetBlockStart: words.bottom - box.top } ),
	};
	return style;
};

/** A text field that suggests triggers, actions and recipients while typing, and keeps the chosen ones as badges in the text. */
export function PromptInput( {
	label,
	value,
	suggestions,
	recipients,
	currentActions,
	focusOnMount,
	onChange,
	onSubmit,
	onBackspace,
}: Props ) {
	const id = useId();
	const field = useRef< HTMLDivElement >( null );
	const current = useRef< Prompt | null >( null );
	const [ menu, setMenu ] = useState< Menu | null >( null );
	const [ active, setActive ] = useState( 0 );
	const [ logos, setLogos ] = useState< HTMLElement[] >( [] );

	const findLogos = () =>
		setLogos( [ ...( field.current?.querySelectorAll< HTMLElement >( '[data-logo]' ) ?? [] ) ] );

	// The browser owns the content while typing; only a value from elsewhere is written to it.
	useLayoutEffect( () => {
		const el = field.current;
		if ( ! el || value === current.current ) {
			return;
		}
		current.current = value;
		el.replaceChildren(
			...value.map( part => ( typeof part === 'string' ? part : createBadge( part ) ) )
		);
		findLogos();
		setMenu( null );
		if ( el.contains( el.ownerDocument.activeElement ) ) {
			placeCaret( el, el.childNodes.length );
		}
	}, [ value ] );

	useEffect( () => {
		if ( focusOnMount && field.current ) {
			field.current.focus();
			placeCaret( field.current, field.current.childNodes.length );
		}
	}, [ focusOnMount ] );

	useEffect( () => {
		document.getElementById( `${ id }-${ active }` )?.scrollIntoView?.( { block: 'nearest' } );
	}, [ id, active, menu ] );

	const changed = () => {
		current.current = read( field.current as HTMLElement );
		findLogos();
		onChange( current.current );
	};

	const updateMenu = () => {
		const selection = field.current?.ownerDocument.defaultView?.getSelection();
		const node = selection?.anchorNode;
		setActive( 0 );
		if ( ! field.current || ! selection?.isCollapsed || ! ( node instanceof globalThis.Text ) ) {
			setMenu( null );
			return;
		}
		const end = selection.anchorOffset;
		const found = suggest(
			node.data.slice( 0, end ),
			suggestions,
			recipientsFor( node, recipients, currentActions )
		);
		setMenu(
			found && {
				items: found.items,
				node,
				start: found.start,
				end,
				style: menuStyle( field.current, node, found.start, end ),
			}
		);
	};

	// Names can load after they were typed.
	useEffect( () => {
		const el = field.current;
		if ( el?.contains( el.ownerDocument.activeElement ) ) {
			updateMenu();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Typing updates the menu by itself.
	}, [ recipients ] );

	const choose = ( item: Suggestion ) => {
		if ( ! menu ) {
			return;
		}
		const rest = menu.node.splitText( menu.start );
		rest.deleteData( 0, menu.end - menu.start );
		rest.before( createBadge( item ) );
		if ( ! /^\s/.test( rest.data ) ) {
			rest.insertData( 0, ' ' );
		}
		placeCaret( rest, 1 );
		setMenu( null );
		changed();
	};

	const onKeyDown = ( event: KeyboardEvent ) => {
		// Enter also confirms a word in an input method, such as for Japanese.
		if ( event.nativeEvent.isComposing || event.keyCode === 229 ) {
			return;
		}
		if ( menu ) {
			const count = menu.items.length;
			const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
			if ( step ) {
				event.preventDefault();
				setActive( ( active + step + count ) % count );
				return;
			}
			if ( ( event.key === 'Enter' || event.key === 'Tab' ) && ! event.shiftKey ) {
				event.preventDefault();
				choose( menu.items[ active ] );
				return;
			}
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				event.stopPropagation();
			}
			if ( [ 'Escape', 'ArrowLeft', 'ArrowRight', 'Home', 'End' ].includes( event.key ) ) {
				setMenu( null );
				return;
			}
		}
		if ( event.key === 'Backspace' && ! event.repeat && ! value.length ) {
			onBackspace?.();
		}
		if ( event.key === 'Enter' && ! event.shiftKey ) {
			event.preventDefault();
			onSubmit();
		}
	};

	return (
		<>
			<div
				{ ...noAutofill }
				ref={ field }
				className="jetpack-flow-prompt__input"
				contentEditable="plaintext-only"
				role="textbox"
				tabIndex={ 0 }
				aria-multiline="true"
				aria-label={ label }
				aria-placeholder={ label }
				aria-autocomplete="list"
				aria-haspopup="listbox"
				aria-controls={ menu ? id : undefined }
				aria-activedescendant={ menu ? `${ id }-${ active }` : undefined }
				data-placeholder={ value.length ? undefined : label }
				onInput={ () => {
					changed();
					updateMenu();
				} }
				onKeyDown={ onKeyDown }
				onMouseDown={ () => setMenu( null ) }
				onBlur={ () => setMenu( null ) }
			/>
			{ logos.map( logo =>
				createPortal( <ProductIcon product={ logo.dataset.logo as Product } size={ 16 } />, logo )
			) }
			{ menu && (
				<div
					id={ id }
					role="listbox"
					aria-label={ __( 'Suggestions', 'jetpack-flow-pkg' ) }
					className="jetpack-flow-menu"
					style={ menu.style }
				>
					{ menu.items.map( ( item, index ) => (
						// The field keeps the focus and handles the keys.
						// eslint-disable-next-line jsx-a11y/click-events-have-key-events
						<div
							key={ `${ item.kind }-${ item.id }-${ index }` }
							id={ `${ id }-${ index }` }
							role="option"
							tabIndex={ -1 }
							aria-selected={ index === active }
							className="jetpack-flow-menu__item"
							onMouseDown={ event => event.preventDefault() }
							onMouseMove={ () => setActive( index ) }
							onClick={ () => choose( item ) }
						>
							<ProductIcon product={ item.product } />
							<Text variant="body-md" className="jetpack-flow-menu__label">
								{ item.label }
							</Text>
							<Text variant="body-sm" className="jetpack-flow-menu__kind">
								{ hintOf( item ) }
							</Text>
						</div>
					) ) }
				</div>
			) }
		</>
	);
}
