/* eslint-disable react/jsx-no-bind */
/**
 * Tests for the PayPal Payment Buttons V2 edit component.
 *
 * Tests the API-driven block editor UI including connection checking,
 * connection form, product creation form, and preview states.
 *
 * @package
 */

import jetpackAnalytics from '@automattic/jetpack-analytics';
import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { doActionAsync, removeAction, removeFilter } from '@wordpress/hooks';
import { renderToStaticMarkup } from 'react-dom/server';
import {
	validateCustomerNotes,
	validateVariants,
	VARIANT_ERROR_FIELDS,
} from '../../../src/paypal-payment-buttons/components/variant-builder';
import Edit from '../../../src/paypal-payment-buttons/edit';
import { broadcastConnectionChange } from '../../../src/paypal-payment-buttons/hooks/use-paypal-connection';
import PayPalIcon from '../../../src/paypal-payment-buttons/icon';
import { forgetExistingLinks } from '../../../src/paypal-payment-buttons/utils/existing-links';
import { forgetMerchantStatus } from '../../../src/paypal-payment-buttons/utils/merchant-status';
import {
	forgetPostSaves,
	registerSaveSync,
} from '../../../src/paypal-payment-buttons/utils/register-save-sync';
import {
	forgetSyncedRequests,
	getCardRevision,
	recordPaymentRead,
	syncBlocksBeforeSave,
} from '../../../src/paypal-payment-buttons/utils/sync-on-save';
import {
	getValidationErrors,
	ADDRESS_REQUIRED_ERROR,
	REQUIRED_FIELD_ERROR,
} from '../../../src/paypal-payment-buttons/utils/validation';
// apiFetch mock — controls what the component receives from the REST API.
const apiFetch = require( '@wordpress/api-fetch' );
// Used by the control mocks below to id each instance.
const mockReact = require( 'react' );

// PayPal's copy under Product ID or a note label over its limit.
const OVER_LIMIT = 'You have exceeded the character limit.';

// The API-managed editor only renders while the feature flag is on.
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getAdminUrl: path => `https://example.test/wp-admin/${ path }`,
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	hasFeatureFlag: () => true,
	useAnalytics: jest.fn( () => ( { tracks: {} } ) ),
} ) );

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );

// The paste-code editor has its own suite; keep its imports out of this one.
jest.mock( '../../../src/paypal-payment-buttons/edit-paste-code', () => () => null );

// Mock WordPress element with real React. Spread rather than hand-picked, so a
// package reaching for another export still finds it.
jest.mock( '@wordpress/element', () => ( {
	...require( 'react' ),
	createPortal: require( 'react-dom' ).createPortal,
	createInterpolateElement: jest.requireActual( '@wordpress/element' ).createInterpolateElement,
} ) );

// The tax hint interpolates a Link into its sentence. The rel here is eslint's rule
// for target="_blank", so it says nothing about the real Link.
jest.mock( '@wordpress/ui', () => ( {
	Notice: {
		Root: ( { children, intent } ) => (
			<div data-testid="notice" data-status={ intent }>
				{ children }
			</div>
		),
		Description: ( { children } ) => <span>{ children }</span>,
		CloseIconButton: ( { onClick } ) => (
			<button type="button" onClick={ onClick }>
				Dismiss
			</button>
		),
	},
	Field: {
		VisualLabel: ( { children } ) => (
			<span className="components-base-control__label">{ children }</span>
		),
	},
	Link: ( { href, children, openInNewTab } ) => (
		<a
			href={ href }
			target={ openInNewTab ? '_blank' : undefined }
			data-testid="link"
			rel="noreferrer"
		>
			{ children }
		</a>
	),
} ) );

// Mock WordPress i18n.
jest.mock( '@wordpress/i18n', () => ( {
	__: text => text,
	_x: text => text,
	_n: ( single, plural, count ) => ( count === 1 ? single : plural ),
	isRTL: () => false,
	sprintf: ( format, ...args ) => {
		let i = 0;
		return format.replace( /%(?:(\d+)\$)?[ds]/g, ( _match, position ) =>
			position ? args[ position - 1 ] : args[ i++ ]
		);
	},
} ) );

// The icons build on forwardRef from @wordpress/element, which the mock above lacks.
// Empty SVGs rather than strings: the real ones draw no text, and a string would show up
// in the accessible name of every button that carries one.
jest.mock( '@wordpress/icons', () => {
	const icon = name => require( 'react' ).createElement( 'svg', { 'data-icon': name } );
	return {
		chevronLeft: icon( 'chevron-left' ),
		chevronRight: icon( 'chevron-right' ),
		copy: icon( 'copy' ),
		image: icon( 'image' ),
		lineSolid: icon( 'line-solid' ),
		moreVertical: icon( 'more-vertical' ),
		plus: icon( 'plus' ),
		pencil: icon( 'pencil' ),
		replace: icon( 'replace' ),
		trash: icon( 'trash' ),
		update: icon( 'update' ),
	};
} );

// jsdom has no 2D context, so the inspector's QR preview cannot really draw.
jest.mock( 'qrcode', () => ( {
	toCanvas: jest.fn( () => Promise.resolve() ),
} ) );

const mockMarkNotPersistent = jest.fn();
// What the save sync writes onto a block, by clientId.
const mockUpdateBlockAttributes = jest.fn();
// Which sidebar the block asks the editor to open.
const mockEnableComplementaryArea = jest.fn();
/**
 * Run editor.savePost, as core/editor does once the post has saved.
 *
 * @param {object} [options] - Save options, as the editor passes them.
 * @return {Promise} Settles once the handlers have run.
 */
const postSaved = ( options = {} ) =>
	doActionAsync( 'editor.savePost', { id: 1, type: 'post' }, options );
// Whether the block renders in an inserter or pattern preview. Set per test.
let mockIsPreviewMode = false;
jest.mock( '@wordpress/data', () => ( {
	dispatch: store =>
		store === 'core/interface'
			? { enableComplementaryArea: mockEnableComplementaryArea }
			: { updateBlockAttributes: mockUpdateBlockAttributes },
	useDispatch: () => ( {
		__unstableMarkNextChangeAsNotPersistent: mockMarkNotPersistent,
	} ),
	useSelect: mapSelect =>
		mapSelect( () => ( {
			getSettings: () => ( { isPreviewMode: mockIsPreviewMode } ),
		} ) ),
} ) );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );

// The real snackbar dispatches to @wordpress/notices, so in jsdom the call is all
// there is to assert on.
const mockToast = jest.fn();
jest.mock( '../../../src/paypal-payment-buttons/utils/toast', () => ( {
	toast: ( ...args ) => mockToast( ...args ),
} ) );

// Mock WordPress block-editor.
jest.mock( '@wordpress/block-editor', () => ( {
	store: { name: 'core/block-editor' },
	useBlockProps: () => ( { className: 'wp-block-paypal-payment-buttons' } ),
	BlockControls: ( { children } ) => <div data-testid="block-controls">{ children }</div>,
	// The media modal is the browser's business; the button that opens it is enough here.
	MediaUploadCheck: ( { children } ) => children,
	MediaUpload: ( { render: renderButton } ) => renderButton( { open: () => {} } ),
	InspectorControls: ( { children, group } ) => (
		<div data-testid={ group ? `inspector-controls-${ group }` : 'inspector-controls' }>
			{ children }
		</div>
	),
	// Core reads the two colors and warns when the pair is unreadable. The real
	// one renders nothing until it has both, so the mock records what it was given.
	ContrastChecker: ( { textColor, backgroundColor } ) =>
		textColor && backgroundColor ? (
			<div
				data-testid="contrast-checker"
				data-text={ textColor }
				data-background={ backgroundColor }
			/>
		) : null,
	// Core's color panel is a labeled swatch row per setting, not a text field.
	// Keep the mock a button so a test can't type a color into a UI with no input.
	__experimentalColorGradientSettingsDropdown: ( { settings } ) => (
		<div data-testid="color-dropdown">
			{ ( settings || [] ).map( setting => (
				<button
					key={ setting.label }
					type="button"
					data-testid={ `color-${ setting.label }` }
					data-value={ setting.colorValue || '' }
					onClick={ () => setting.onColorChange( '#111111' ) }
				>
					{ setting.label }
				</button>
			) ) }
			{ /* The real control clears by calling onColorChange with no argument. */ }
			<button
				type="button"
				data-testid="color-clear"
				onClick={ () => ( settings || [] ).forEach( setting => setting.onColorChange() ) }
			>
				clear
			</button>
		</div>
	),
	__experimentalUseMultipleOriginColorsAndGradients: () => ( { colors: [], gradients: [] } ),
	// The real picker returns the size WITH its unit once the theme defines
	// font-size presets as strings, which block themes do, and undefined on reset.
	FontSizePicker: ( { value, onChange } ) => (
		<>
			<button type="button" data-testid="font-size" onClick={ () => onChange( '1.5rem' ) }>
				{ value || 'size' }
			</button>
			<button type="button" data-testid="font-size-reset" onClick={ () => onChange( undefined ) }>
				reset
			</button>
		</>
	),
	// Margin is core's axial spacing control; the test drives it by side.
	__experimentalSpacingSizesControl: ( { label, values, onChange } ) => (
		<div data-testid={ `spacing-${ label }` }>
			<button
				type="button"
				data-testid={ `spacing-${ label }-vertical` }
				onClick={ () => onChange( { ...values, top: '12px', bottom: '12px' } ) }
			>
				vertical
			</button>
		</div>
	),
	__experimentalBorderRadiusControl: ( { values, onChange } ) => (
		<button type="button" data-testid="border-radius" onClick={ () => onChange( '8px' ) }>
			{ values || 'radius' }
		</button>
	),
	// Like TextControl, className and help sit on the BaseControl wrapper, not the input.
	// URLInput takes no onBlur - the form catches that on a wrapper of its own. The testid
	// differs from `control-` so a test can tell a URL field from a text field. Ids by
	// label - Return URL renders once.
	URLInput: ( { label, value, onChange, help, className, ...rest } ) => (
		<div data-testid={ `url-input-${ label }` } className={ className }>
			<label htmlFor={ `field-${ label }` }>{ label }</label>
			<input
				id={ `field-${ label }` }
				aria-label={ label }
				value={ value || '' }
				onChange={ e => onChange( e.target.value ) }
				type="text"
				{ ...rest }
			/>
			{ help && <span className="components-base-control__help">{ help }</span> }
		</div>
	),
} ) );

// jsdom has no clipboard, so the real useCopyToClipboard never calls back and the
// "Copied!" state is unreachable. Stub the write and record what it was handed,
// so a Copy button wired to the wrong URL fails. The name has to start with
// `mock` for jest to allow the factory to reach it.
const mockCopiedText = { last: null };

jest.mock( '@wordpress/compose', () => ( {
	...jest.requireActual( '@wordpress/compose' ),
	useCopyToClipboard: ( text, onCopy ) => node => {
		if ( node ) {
			node.addEventListener( 'click', () => {
				mockCopiedText.last = text;
				onCopy();
			} );
		}
	},
} ) );

// Mock WordPress components with simple HTML equivalents.
//
// A control drawn in a repeated row ids per instance with useId(), so each row's label
// points at its own input. Share one label-derived id and an index lookup lands on row
// one. A control that renders once ids by label.
jest.mock( '@wordpress/components', () => ( {
	BaseControl: {
		VisualLabel: ( { children } ) => (
			<span className="components-base-control__label">{ children }</span>
		),
	},
	// The real wrapper pads the suffix off the field edge.
	__experimentalInputControlSuffixWrapper: ( { children } ) => <span>{ children }</span>,
	// Mirrors the real InputControl: className on the root, help in
	// .components-base-control__help, and a label tied to the input by a shared id so a
	// field without an accessible name fails here.
	__experimentalInputControl: ( { label, value, onChange, suffix, help, className, ...rest } ) => {
		const id = `field-${ mockReact.useId() }`;
		return (
			<div
				data-testid={ `control-${ label }` }
				className={ [ 'components-input-control', className ].filter( Boolean ).join( ' ' ) }
			>
				<label htmlFor={ id }>{ label }</label>
				<input
					id={ id }
					value={ value ?? '' }
					onChange={ e => e.target.value !== value && onChange( e.target.value ) }
					{ ...rest }
				/>
				{ suffix }
				{ help && <span className="components-base-control__help">{ help }</span> }
			</div>
		);
	},
	// isDestructive, isSmall and the __next* opt-ins are destructured off rather
	// than spread: the real Button consumes them, so letting them reach the DOM warns.
	// `icon` and `label` are rendered the way the real Button does: the icon drawn, and
	// `label` as the aria-label. Spreading either puts it on the DOM node raw.
	Button: require( 'react' ).forwardRef(
		(
			{
				children,
				onClick,
				disabled,
				accessibleWhenDisabled,
				variant,
				isBusy,
				isDestructive,
				isSmall,
				size,
				icon,
				label,
				__next40pxDefaultSize,
				__nextHasNoMarginBottom,
				...rest
			},
			ref
		) => (
			// Like the real one, accessibleWhenDisabled keeps a disabled button focusable.
			<button
				ref={ ref }
				onClick={ disabled ? undefined : onClick }
				disabled={ disabled && ! accessibleWhenDisabled }
				aria-disabled={ disabled && accessibleWhenDisabled ? true : undefined }
				data-variant={ variant }
				data-busy={ isBusy }
				data-size={ size }
				aria-label={ label }
				{ ...rest }
			>
				{ typeof icon === 'function' ? mockReact.createElement( icon ) : icon }
				{ children }
			</button>
		)
	),
	ButtonGroup: ( { children } ) => <div data-testid="button-group">{ children }</div>,
	// The real menu opens on click; the mock lays its items out flat. Takes a
	// controls array or children as a render prop, like the real one.
	DropdownMenu: ( { label, controls, children } ) => (
		<div data-testid="dropdown-menu" aria-label={ label }>
			{ children
				? children( { onClose: () => {} } )
				: ( controls || [] ).flat().map( control => (
						<button
							key={ control.title }
							type="button"
							onClick={ control.onClick }
							disabled={ control.isDisabled }
						>
							{ control.title }
						</button>
					) ) }
		</div>
	),
	ExternalLink: ( { children, href } ) => (
		<a href={ href } target="_blank" rel="external noreferrer noopener">
			{ children }
		</a>
	),
	Modal: ( { children, title, onRequestClose } ) => (
		<div data-testid="modal" role="dialog" aria-label={ title }>
			{ children }
			<button data-testid="modal-close" onClick={ onRequestClose }>
				Close
			</button>
		</div>
	),
	MenuGroup: ( { children } ) => <div role="group">{ children }</div>,
	// isDestructive and the icon props belong to MenuItem, so they stay off the DOM node.
	MenuItem: ( { children, info, href, onClick, icon, iconPosition, isDestructive, ...rest } ) =>
		href ? (
			<a role="menuitem" href={ href } onClick={ onClick } { ...rest }>
				{ children }
			</a>
		) : (
			<button type="button" role="menuitem" onClick={ onClick } { ...rest }>
				{ children }
				{ info && <span>{ info }</span> }
			</button>
		),
	VisuallyHidden: ( { children } ) => <span>{ children }</span>,
	// The block icon is built from these two.
	SVG: ( { children, ...rest } ) => <svg { ...rest }>{ children }</svg>,
	Path: props => <path { ...props } />,
	Notice: ( { children, status, isDismissible, onDismiss, actions } ) => (
		<div data-testid="notice" data-status={ status } data-dismissible={ isDismissible }>
			{ children }
			{ actions?.map( action => (
				<button key={ action.label } onClick={ action.onClick }>
					{ action.label }
				</button>
			) ) }
			{ isDismissible && onDismiss && (
				<button data-testid="dismiss-notice" onClick={ onDismiss }>
					Dismiss
				</button>
			) }
		</div>
	),
	// The real PanelBody renders nothing when closed, so initialOpen decides whether an
	// error inside it is on screen at all. The mock always renders, and exposes the prop.
	PanelBody: ( { children, title, initialOpen } ) => (
		<div data-testid="panel-body" data-title={ title } data-initial-open={ !! initialOpen }>
			{ children }
		</div>
	),
	// Like the real Placeholder, icon and label share one row, with children below.
	// Drops instructions, so copy passed there fails the copy assertions.
	Placeholder: ( { icon, label, className, children } ) => (
		<div data-testid="placeholder" className={ className }>
			<div>
				{ icon }
				{ label }
			</div>
			<div>{ children }</div>
		</div>
	),
	// Like TextControl, the real SelectControl hands className and help to the
	// BaseControl wrapper rather than the <select>.
	SelectControl: ( { label, value, options, onChange, help, className, disabled } ) => (
		<div data-testid={ `control-${ label }` } className={ className }>
			<select
				aria-label={ label }
				value={ value }
				disabled={ disabled }
				onChange={ e => onChange( e.target.value ) }
			>
				{ options &&
					options.map( opt => (
						<option key={ opt.value } value={ opt.value }>
							{ opt.label }
						</option>
					) ) }
			</select>
			{ help && <span className="components-base-control__help">{ help }</span> }
		</div>
	),
	// Takes and returns whole options and falls back to the first for an unknown value,
	// like the real one. The hint rides on `data-hint` - an <option> cannot hold the span
	// core draws it in. `describedBy` replaces the "Currently selected" text, like the real one.
	CustomSelectControl: ( {
		label,
		value,
		options,
		onChange,
		disabled,
		className,
		describedBy,
	} ) => {
		const descriptionId = `description-${ mockReact.useId() }`;
		const selected = options?.find( o => o.key === value?.key ) ?? options?.[ 0 ];
		return (
			<div
				data-testid={ `control-${ label }` }
				className={ className }
				// What the caller passed, ahead of the fallback below, so a test can tell the
				// block's fallback from this mock's.
				data-value={ value?.key ?? '' }
			>
				<select
					aria-label={ label }
					aria-describedby={ descriptionId }
					value={ selected?.key ?? '' }
					disabled={ disabled }
					onChange={ e =>
						onChange( { selectedItem: options.find( o => o.key === e.target.value ) } )
					}
				>
					{ options &&
						options.map( opt => (
							<option key={ opt.key } value={ opt.key } data-hint={ opt.hint }>
								{ opt.name }
							</option>
						) ) }
				</select>
				<span id={ descriptionId }>
					{ describedBy || `Currently selected: ${ selected?.name }` }
				</span>
			</div>
		);
	},
	Spinner: () => <div data-testid="spinner">Loading...</div>,
	Icon: ( { icon } ) => <span data-testid="icon">{ icon }</span>,
	SearchControl: ( { label, value, onChange, placeholder } ) => (
		<input
			type="search"
			aria-label={ label }
			placeholder={ placeholder }
			value={ value }
			onChange={ e => onChange( e.target.value ) }
		/>
	),
	// Ids per instance - the notes repeat the 'Required' label.
	// The prefix tells a checkbox from a toggle.
	CheckboxControl: ( { label, checked, onChange, help, disabled } ) => {
		const id = `checkbox-${ mockReact.useId() }`;
		return (
			<div>
				<input
					id={ id }
					type="checkbox"
					checked={ checked }
					onChange={ () => onChange( ! checked ) }
					disabled={ disabled }
				/>
				<label htmlFor={ id }>{ label }</label>
				{ help && <span>{ help }</span> }
			</div>
		);
	},
	ToggleControl: ( { label, checked, onChange, help, disabled } ) => {
		const id = `toggle-${ mockReact.useId() }`;
		return (
			<div>
				<input
					id={ id }
					type="checkbox"
					checked={ checked }
					onChange={ () => onChange( ! checked ) }
					disabled={ disabled }
				/>
				<label htmlFor={ id }>{ label }</label>
				{ help && <span>{ help }</span> }
			</div>
		);
	},
	// Real TextControl puts className and help on the BaseControl wrapper, not the input,
	// which is what editor.scss's `.jetpack-paypal-payment-buttons__has-error .components-text-control__input` expects.
	TextControl: ( {
		label,
		value,
		onChange,
		onBlur,
		type,
		help,
		className,
		hideLabelFromVision,
		// The real TextControl consumes these; spreading them onto the input warns.
		__next40pxDefaultSize,
		__nextHasNoMarginBottom,
		...rest
	} ) => {
		// Ids per instance - the notes repeat 'Customer note label', the groups repeat
		// 'Variant name' and the options repeat 'Price'.
		const id = `field-${ mockReact.useId() }`;
		return (
			<div data-testid={ `control-${ label }` } className={ className }>
				<label htmlFor={ id }>{ label }</label>
				<input
					id={ id }
					aria-label={ label }
					value={ value ?? '' }
					onChange={ e => onChange( e.target.value ) }
					onBlur={ onBlur }
					type={ type || 'text' }
					{ ...rest }
				/>
				{ help && <span className="components-base-control__help">{ help }</span> }
			</div>
		);
	},
	// Ids by label - Description (optional) renders once.
	TextareaControl: ( { label, value, onChange, onBlur, help, className } ) => (
		<div data-testid={ `control-${ label }` } className={ className }>
			<label htmlFor={ `field-${ label }` }>{ label }</label>
			<textarea
				id={ `field-${ label }` }
				aria-label={ label }
				value={ value || '' }
				onChange={ e => onChange( e.target.value ) }
				onBlur={ onBlur }
			/>
			{ help && <span className="components-base-control__help">{ help }</span> }
		</div>
	),
	ToolbarButton: ( { label, onClick, disabled } ) => (
		<button data-testid={ `toolbar-${ label }` } onClick={ onClick } disabled={ disabled }>
			{ label }
		</button>
	),
	ToolbarGroup: ( { children } ) => <div data-testid="toolbar-group">{ children }</div>,
	// The real BorderControl returns width, style and color as one value.
	BorderControl: ( { label, value, onChange } ) => (
		<button
			type="button"
			data-testid={ `border-${ label }` }
			onClick={ () => onChange( { ...value, width: '2px', color: '#ff0000' } ) }
		>
			stroke
		</button>
	),
	// The panels only group controls, so they render as their contents under a
	// testid named for the label.
	// Reset All is the panel's own menu item in the real control, so the mock
	// exposes it as a button — without it the panel's resetAll never runs and a
	// test cannot tell a one-key reset from an all-keys one.
	__experimentalToolsPanel: ( { children, label, resetAll } ) => (
		<div data-testid={ `tools-panel-${ label }` }>
			<button type="button" data-testid="tools-panel-reset" onClick={ () => resetAll() }>
				reset all
			</button>
			{ children }
		</div>
	),
	__experimentalToolsPanelItem: ( { children } ) => <>{ children }</>,
	// Ids by label - Custom width renders once.
	__experimentalUnitControl: ( { label, value, onChange } ) => (
		<div data-testid={ `unit-${ label }` }>
			<label htmlFor={ `unit-field-${ label }` }>{ label }</label>
			<input
				id={ `unit-field-${ label }` }
				type="text"
				value={ value ?? '' }
				onChange={ e => onChange( e.target.value ) }
			/>
		</div>
	),
	__experimentalToggleGroupControl: ( { children, label, value, onChange } ) => {
		// Required here rather than imported: the factory is hoisted above the
		// module body, so a top-level binding is still undefined when it runs.
		const { Children, cloneElement } = require( 'react' );
		return (
			<div data-testid={ `toggle-group-${ label }` } data-value={ value }>
				{ Children.map( children, child =>
					child ? cloneElement( child, { onSelect: onChange } ) : null
				) }
			</div>
		);
	},
	__experimentalToggleGroupControlOption: ( { value, label, onSelect } ) => (
		<button type="button" onClick={ () => onSelect( value ) }>
			{ label }
		</button>
	),
} ) );

// Mock PayPal button preview component.
jest.mock( '../../../src/paypal-payment-buttons/components/paypal-button-preview', () => {
	return function MockPayPalButtonPreview( props ) {
		return (
			<div
				data-testid="paypal-button-preview"
				data-product-name={ props.productName }
				data-format={ props.format }
				data-sdk-url={ props.resource?.sdk_url }
				data-disabled={ props.isDisabled }
			>
				Preview: { props.productName } - { props.price } { props.currencyCode }
			</div>
		);
	};
} );

// The real save hooks, so postSaved() counts the save.
beforeAll( () => registerSaveSync( () => true ) );
afterAll( () => {
	removeFilter( 'editor.preSavePost', 'jetpack/paypal-payment-buttons/sync-payments' );
	removeAction( 'editor.savePost', 'jetpack/paypal-payment-buttons/saved-snackbar' );
	removeAction( 'editor.savePost', 'jetpack/paypal-payment-buttons/post-saves' );
} );

// PayPal's required wording, as /onboarding/status returns it for a sandbox account...
const EMAIL_NOTICE =
	'Attention: Please confirm your email address on https://www.sandbox.paypal.com/businessprofile/settings in order to receive payments! You currently cannot receive payments.';
// ...and for a production one.
const PRODUCTION_EMAIL_NOTICE =
	'Attention: Please confirm your email address on https://www.paypal.com/businessprofile/settings in order to receive payments! You currently cannot receive payments.';
const PRODUCTION_PAYMENTS_NOTICE =
	'Attention: You currently cannot receive payments due to restriction on your PayPal account. Please reach out to PayPal Customer Support or connect to https://www.paypal.com for more information.';

/**
 * Get the account status warnings on the canvas, one per block.
 *
 * @return {HTMLElement[]} The warnings.
 */
const accountStatusNotices = () =>
	screen
		.queryAllByTestId( 'notice' )
		.filter( notice => notice.textContent.startsWith( 'Attention:' ) );

describe( 'PayPalPaymentButtonsEdit (V2)', () => {
	const setAttributes = jest.fn();

	/**
	 * An inspector panel by title. The mock renders closed panels too, so read
	 * initialOpen off it rather than trusting that an error inside is visible.
	 *
	 * @param {string} title - The panel's title.
	 * @return {Element} The panel element.
	 */
	const panel = title =>
		screen
			.getAllByTestId( 'panel-body' )
			.find( body => body.getAttribute( 'data-title' ) === title );

	/**
	 * The inspector panel an element sits in.
	 *
	 * @param {Element} element - An element inside a panel.
	 * @return {Element} The panel element.
	 */
	const panelHolding = element =>
		screen.getAllByTestId( 'panel-body' ).find( body => body.contains( element ) );

	/**
	 * The <p> beside a select that holds its profile hint. One shows at a time.
	 *
	 * @return {Element} The hint element.
	 */
	const fieldHint = () =>
		screen.getByText( ( _text, element ) =>
			element?.classList?.contains( 'jetpack-paypal-payment-buttons__field-hint' )
		);

	/**
	 * The address error right after a select. Checks it is above the hint too.
	 *
	 * @param {string} testId - The select's test id.
	 * @return {Element} The error element.
	 */
	const addressErrorUnder = testId => {
		const error = screen.getByText( ( _text, element ) =>
			element?.matches( `[data-testid="${ testId }"] + *` )
		);

		expect( error ).toHaveTextContent( ADDRESS_REQUIRED_ERROR );
		expect( error ).toAppearBefore( fieldHint() );

		return error;
	};

	/**
	 * The control a message has to appear inside for the fix to mean anything.
	 *
	 * @param {string} label - The control's label.
	 * @return {object} Queries scoped to that control.
	 */
	const control = label => within( screen.getByTestId( `control-${ label }` ) );

	/**
	 * Focus a control and leave it, which is what marks the field touched.
	 *
	 * @param {object} user  - userEvent instance.
	 * @param {object} field - The control to visit.
	 */
	const visit = async ( user, field ) => {
		await user.click( field );
		await user.tab();
	};

	/**
	 * Render the form for a product that is ready to save, overridden as needed.
	 *
	 * @param {object} attributes - Attributes to set on top of that product.
	 * @return {object} Testing Library render result.
	 */
	const renderForm = attributes =>
		render(
			<Edit
				attributes={ {
					productName: 'Test Widget',
					price: '29.99',
					currencyCode: 'USD',
					...attributes,
				} }
				setAttributes={ setAttributes }
			/>
		);

	let cardRoot = null;
	let cardRendered = null;

	/**
	 * Put the block card in the document, the way the open sidebar does.
	 */
	const openSidebar = () => {
		cardRoot = document.createElement( 'div' );
		cardRoot.className = 'block-editor-block-inspector';
		cardRoot.innerHTML = '<div class="block-editor-block-card"></div>';
		document.body.appendChild( cardRoot );
	};

	afterEach( () => {
		// Unmount first, so the account header stops watching the sidebar before it goes.
		cardRendered?.unmount();
		cardRendered = null;
		cardRoot?.remove();
		cardRoot = null;
	} );

	/**
	 * Log out from the account menu and confirm.
	 *
	 * @param {object} user - userEvent instance.
	 */
	const logOut = async user => {
		// The DropdownMenu mock lays its items out flat.
		await user.click( await screen.findByRole( 'menuitem', { name: /Log out/ } ) );
		const dialog = screen.getByRole( 'dialog', { name: 'Log out from PayPal' } );
		await user.click( within( dialog ).getByRole( 'button', { name: 'Log out' } ) );
	};

	/**
	 * Wait for a saved link's sidebar and open its form.
	 *
	 * A saved link opens on its details, with Edit in the menu beside the name;
	 * one with an error to fix opens on the form already.
	 */
	const openSavedForm = async () => {
		await waitFor( () => {
			if ( ! screen.queryByLabelText( 'Product Name' ) ) {
				expect(
					within( screen.getByTestId( 'inspector-controls' ) ).getByRole( 'button', {
						name: 'Edit',
					} )
				).toBeInTheDocument();
			}
		} );
		// Look in the sidebar: the toolbar has an Edit too.
		const edit = within( screen.getByTestId( 'inspector-controls' ) ).queryByRole( 'button', {
			name: 'Edit',
		} );
		if ( edit ) {
			await userEvent.setup().click( edit );
		}
		// Every caller reads the form next, so the check sits here rather than in each of them.
		expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
	};

	beforeEach( () => {
		jest.clearAllMocks();
		forgetPostSaves();
		mockIsPreviewMode = false;
		// One test runs on fake timers; leaving them on hangs every test after it.
		jest.useRealTimers();
		mockCopiedText.last = null;
		// Clear persisted wizard step to ensure tests start from 'welcome'.
		window.localStorage.removeItem( 'jetpack-paypal-wizard-step' );
		// Clear the links list every block shares, so each test reads its own.
		forgetExistingLinks();
		// Clear the account status too, so each test reads it again.
		forgetMerchantStatus();
		// Default: connection check returns not connected.
		apiFetch.mockReset();
		apiFetch.mockResolvedValue( { connected: false, environment: 'sandbox' } );
	} );

	describe( 'Loading State', () => {
		it( 'shows a spinner while checking connection', () => {
			// Make apiFetch hang (never resolve) to keep loading state.
			apiFetch.mockReturnValue( new Promise( () => {} ) );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			expect( screen.getByTestId( 'spinner' ) ).toBeInTheDocument();
			expect( screen.getByText( /Checking PayPal connection/ ) ).toBeInTheDocument();
		} );

		// useAnalytics() runs above the early returns, so each screen's events include the user.
		it( 'calls useAnalytics while the connection check loads', () => {
			apiFetch.mockReturnValue( new Promise( () => {} ) );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			expect( screen.getByTestId( 'spinner' ) ).toBeInTheDocument();
			expect( useAnalytics ).toHaveBeenCalled();
		} );
	} );

	describe( 'Connection Form (not connected)', () => {
		/**
		 * Navigate the connection wizard to the manual credentials step.
		 *
		 * The welcome step leads with the Partner Referrals "Connect with
		 * PayPal" flow (WOOPTP-267), but it only renders when the connection
		 * response reports partner_referrals_available. The default mock does
		 * not, which is standalone mode — the component skips welcome and
		 * opens on the dashboard step, leaving one click to credentials.
		 *
		 * @param {object} user - userEvent instance.
		 */
		async function navigateToCredentialsStep( user ) {
			// Present only in platform mode; click it when the welcome step rendered.
			const manualLink = screen.queryByRole( 'button', {
				name: /enter your API credentials manually/i,
			} );
			if ( manualLink ) {
				await user.click( manualLink );
			}
			await user.click( await screen.findByRole( 'button', { name: /I have my credentials/i } ) );
		}

		it( 'puts the wizard in the sidebar and a placeholder on the canvas', async () => {
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			const title = await screen.findByText( 'PayPal Payment Button' );
			// The label row shows the logo, then the title.
			expect( title.innerHTML ).toBe(
				renderToStaticMarkup( <>{ PayPalIcon }PayPal Payment Button</> )
			);
			expect(
				screen.queryByRole( 'heading', { name: 'PayPal Payment Button' } )
			).not.toBeInTheDocument();
			expect(
				screen.getByText( 'Connect your PayPal business account to accept payments via PayPal.' )
			).toBeInTheDocument();
			expect( screen.getByTestId( 'placeholder' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__placeholder'
			);

			const sidebar = within( screen.getByTestId( 'inspector-controls' ) );
			expect(
				sidebar.getByRole( 'button', { name: /I have my credentials/i } )
			).toBeInTheDocument();
			expect(
				sidebar.queryByRole( 'heading', { name: 'PayPal Payment Button' } )
			).not.toBeInTheDocument();
		} );

		it( 'shows the connection form when PayPal is not connected', async () => {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await navigateToCredentialsStep( user );

			expect( screen.getByLabelText( 'Client ID' ) ).toBeInTheDocument();
			expect( screen.getByLabelText( 'Client Secret' ) ).toBeInTheDocument();
			expect(
				screen.getByRole( 'button', { name: /Use Sandbox for testing|Switch to Production/i } )
			).toBeInTheDocument();
		} );

		it( 'disables connect button when credentials are empty', async () => {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await navigateToCredentialsStep( user );

			expect( screen.getByRole( 'button', { name: /^Connect$/i } ) ).toBeDisabled();
		} );

		it( 'records connection_attempted with method manual when Connect sends the credentials', async () => {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await navigateToCredentialsStep( user );
			await user.type( screen.getByLabelText( 'Client ID' ), 'AbcdefghijklmnopqrstuvwxyZ' );
			await user.type( screen.getByLabelText( 'Client Secret' ), 'secret' );

			await user.click( screen.getByRole( 'button', { name: /^Connect$/i } ) );

			expect( apiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringMatching( /\/connect$/ ), method: 'POST' } )
			);
			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: false },
				],
				[ 'jetpack_paypal_wizard_credentials_reached', { environment: 'sandbox' } ],
				[ 'jetpack_paypal_connection_attempted', { environment: 'sandbox', method: 'manual' } ],
			] );
		} );

		it( 'records wizard_started when Open PayPal Dashboard is clicked', async () => {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByRole( 'button', { name: /Open PayPal Dashboard/i } ) );

			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: false },
				],
			] );
		} );

		it( 'records wizard_credentials_reached on each Next and wizard_started once', async () => {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await navigateToCredentialsStep( user );

			await user.click( screen.getByRole( 'button', { name: /Back/i } ) );
			await navigateToCredentialsStep( user );

			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: false },
				],
				[ 'jetpack_paypal_wizard_credentials_reached', { environment: 'sandbox' } ],
				[ 'jetpack_paypal_wizard_credentials_reached', { environment: 'sandbox' } ],
			] );
		} );

		it( 'records wizard_credentials_reached with the toggled environment, and only on Next', async () => {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await navigateToCredentialsStep( user );

			await user.click( screen.getByRole( 'button', { name: /Switch to Production/i } ) );
			await user.click( screen.getByRole( 'button', { name: /Back/i } ) );
			await navigateToCredentialsStep( user );
			await user.click( screen.getByRole( 'button', { name: /Use Sandbox for testing/i } ) );

			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: false },
				],
				[ 'jetpack_paypal_wizard_credentials_reached', { environment: 'sandbox' } ],
				[ 'jetpack_paypal_wizard_credentials_reached', { environment: 'production' } ],
			] );
		} );

		it( 'shows the first wizard step when another block logs out after connecting', async () => {
			apiFetch.mockImplementation( ( { path } ) =>
				Promise.resolve(
					path.endsWith( '/connect' )
						? { connected: true, environment: 'sandbox' }
						: { connected: false, environment: 'sandbox' }
				)
			);
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await navigateToCredentialsStep( user );
			await user.type( screen.getByLabelText( 'Client ID' ), 'AbcdefghijklmnopqrstuvwxyZ' );
			await user.type( screen.getByLabelText( 'Client Secret' ), 'secret' );
			await user.click( screen.getByRole( 'button', { name: /^Connect$/i } ) );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			await act( async () => broadcastConnectionChange( false ) );

			await expect( screen.findByText( /Get Your API Credentials/ ) ).resolves.toBeInTheDocument();
		} );
	} );

	describe( 'Connect PayPal (Partner Referrals)', () => {
		/**
		 * Reply to the connection check with platform mode, so the welcome step
		 * with the "Connect PayPal" flow renders.
		 *
		 * The completion route answers "no seller yet" unless a test says the seller
		 * finished, since closing the overlay now asks it quietly.
		 *
		 * @param {object} signupResponse - What the signup-link route returns, or { reject } to fail it; `complete` is what the completion route returns, `status` what the account status read returns.
		 */
		function mockPlatformMode( signupResponse ) {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( {
						connected: false,
						environment: 'sandbox',
						partner_referrals_available: true,
					} );
				}
				if ( path.endsWith( '/onboarding/signup-link' ) ) {
					return signupResponse?.reject
						? Promise.reject( signupResponse.reject )
						: Promise.resolve( signupResponse );
				}
				if ( path.endsWith( '/onboarding/complete' ) ) {
					return signupResponse?.complete
						? Promise.resolve( signupResponse.complete )
						: Promise.reject( {
								code: 'paypal_merchant_not_found',
								message: 'PayPal has no seller for this onboarding session yet.',
							} );
				}
				if ( path.endsWith( '/onboarding/status' ) ) {
					return Promise.resolve( signupResponse?.status ?? {} );
				}
				return Promise.resolve( {} );
			} );
		}

		/**
		 * Stop jsdom acting on the connect anchor's click.
		 *
		 * The anchor points at PayPal, so a real click on it makes jsdom log
		 * "Not implemented: navigation to another Document". The listener runs
		 * before the default action, and dies with the frame it is attached to.
		 *
		 * @param {HTMLIFrameElement} frame - The frame the anchor lives in.
		 * @return {HTMLIFrameElement} The same frame.
		 */
		function blockFrameNavigation( frame ) {
			frame.contentDocument.addEventListener( 'click', event => event.preventDefault() );
			return frame;
		}

		/**
		 * Get onto the welcome step and open the onboarding frame.
		 *
		 * @return {Promise<HTMLIFrameElement>} The frame PayPal's SDK runs in.
		 */
		async function openOnboardingFrame() {
			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await user.click( await screen.findByRole( 'button', { name: /Connect PayPal/i } ) );
			return blockFrameNavigation( await screen.findByTitle( 'PayPal onboarding' ) );
		}

		/**
		 * The connect anchor, once the effect has written it into the frame.
		 *
		 * @param {HTMLIFrameElement} frame - The frame PayPal's SDK runs in.
		 * @return {Promise<HTMLAnchorElement>} PayPal's connect anchor.
		 */
		async function findConnectLink( frame ) {
			// The link is built for PayPal's SDK inside another document, so the
			// query has to be scoped to that document rather than the screen.
			return within( frame.contentDocument.body ).findByRole( 'link', {
				name: 'Continue to PayPal',
			} );
		}

		/**
		 * Fire partner.js's load event, with the SDK attached the way it attaches.
		 *
		 * jsdom never fetches the tag, so its load event has to be fired by hand.
		 *
		 * @param {HTMLIFrameElement} frame          - The frame PayPal's SDK runs in.
		 * @param {object}            options        - Options.
		 * @param {string}            options.result - 'load' or 'error'.
		 * @param {boolean}           options.sdk    - Whether the SDK attaches.
		 * @param {boolean}           options.binds  - Whether it binds the anchor.
		 * @param {boolean}           options.sync   - Bind during render() rather than after it.
		 * @return {Promise<jest.Mock>} The SDK's render(), which binds the anchor.
		 */
		async function settlePartnerScript(
			frame,
			{ result = 'load', sdk = true, binds = true, sync = false } = {}
		) {
			/* eslint-disable testing-library/no-node-access -- The tag is injected
			   into the frame's document, out of reach of screen queries. */
			await waitFor( () =>
				expect(
					frame.contentDocument.querySelector( 'script[data-paypal-partner-js]' )
				).not.toBeNull()
			);
			const script = frame.contentDocument.querySelector( 'script[data-paypal-partner-js]' );
			/* eslint-enable testing-library/no-node-access */

			// PayPal marks an anchor bound by taking its target away, and it does
			// that after render() has already returned.
			const renderSpy = jest.fn( () => {
				if ( ! binds ) {
					return;
				}
				if ( sync ) {
					/* eslint-disable testing-library/no-node-access -- The anchor is
					   in the frame's document, out of reach of screen queries, and
					   this branch has to be synchronous. */
					frame.contentDocument
						.querySelector( 'a[data-paypal-button]' )
						.removeAttribute( 'target' );
					/* eslint-enable testing-library/no-node-access */
					return;
				}
				within( frame.contentDocument.body )
					.findByRole( 'link', { name: 'Continue to PayPal' } )
					.then( link => link.removeAttribute( 'target' ) );
			} );

			if ( sdk ) {
				frame.contentWindow.PAYPAL = { apps: { Signup: { render: renderSpy } } };
			} else {
				delete frame.contentWindow.PAYPAL;
			}

			await act( async () => {
				script.dispatchEvent( new Event( result ) );
			} );

			// Only the load-with-SDK path calls render(), so it is the only one
			// where the target comes off.
			if ( binds && sdk && 'load' === result ) {
				/* eslint-disable-next-line testing-library/no-unnecessary-act --
				   The hook flips isSdkReady on the microtask after the attribute
				   change, which lands once waitFor has put the act environment back. */
				await act( async () => {
					/* eslint-disable testing-library/no-node-access -- The anchor is in
					   the frame's document, out of reach of screen queries. */
					await waitFor( () =>
						expect(
							frame.contentDocument.querySelector( 'a[data-paypal-button]' )
						).not.toHaveAttribute( 'target' )
					);
					/* eslint-enable testing-library/no-node-access */
				} );
			}

			return renderSpy;
		}

		/**
		 * Open the overlay, and check it opened.
		 *
		 * A closed-overlay assertion means nothing unless the overlay was open
		 * first, so this checks it was down, then up. Waiting for the referral
		 * first takes the cached branch every time; 'buys the referral on a click
		 * that has none' covers the other one.
		 *
		 * @param {object}  options            - Options.
		 * @param {boolean} options.isSelected - Render the block selected, so the account header mounts in the block card.
		 * @return {Promise<HTMLIFrameElement>} The frame, with the overlay up.
		 */
		async function openActiveOverlay( { isSelected } = {} ) {
			const user = userEvent.setup();
			cardRendered = render(
				<Edit attributes={ {} } setAttributes={ setAttributes } isSelected={ isSelected } />
			);
			const frame = blockFrameNavigation( await screen.findByTitle( 'PayPal onboarding' ) );
			await settlePartnerScript( frame );
			const click = jest.spyOn( await findConnectLink( frame ), 'click' );

			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			// The class is the overlay's chrome; the click is what opens PayPal
			// inside it, which is the half a merchant would notice missing.
			expect( frame ).toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
			expect( click ).toHaveBeenCalled();

			return frame;
		}

		/**
		 * Watch every click on the connect anchor, from before it exists.
		 *
		 * The effect builds a new anchor every time the frame remounts, so a spy
		 * taken off one anchor stops seeing clicks after the next remount.
		 * Patching the frame realm's prototype through the contentWindow getter
		 * covers every anchor the effect builds, in every frame.
		 *
		 * Watches link.click(), which is how the source clicks it, rather than a
		 * dispatched MouseEvent.
		 *
		 * @return {jest.Mock} Called whenever the connect anchor is clicked.
		 */
		function watchAnchorClicks() {
			const click = jest.fn();
			const realGetter = Object.getOwnPropertyDescriptor(
				window.HTMLIFrameElement.prototype,
				'contentWindow'
			).get;

			jest
				.spyOn( window.HTMLIFrameElement.prototype, 'contentWindow', 'get' )
				.mockImplementation( function () {
					const frameWindow = realGetter.call( this );
					if ( frameWindow ) {
						frameWindow.HTMLAnchorElement.prototype.click = click;
					}
					return frameWindow;
				} );

			return click;
		}

		/**
		 * Give every frame realm an open() with a fixed answer, from before the
		 * hook wraps it.
		 *
		 * jsdom has no open() of its own. Patched through the contentWindow
		 * getter like watchAnchorClicks, so it is in place by the time the hook
		 * reads the realm.
		 *
		 * @param {*} result - What open() hands back: null for a blocked popup.
		 * @return {jest.Mock} The open() PayPal's SDK would call.
		 */
		function stubPopups( result ) {
			const open = jest.fn( () => result );
			const patched = new WeakSet();
			const realGetter = Object.getOwnPropertyDescriptor(
				window.HTMLIFrameElement.prototype,
				'contentWindow'
			).get;

			jest
				.spyOn( window.HTMLIFrameElement.prototype, 'contentWindow', 'get' )
				.mockImplementation( function () {
					const frameWindow = realGetter.call( this );
					if ( frameWindow && ! patched.has( frameWindow ) ) {
						patched.add( frameWindow );
						frameWindow.open = open;
					}
					return frameWindow;
				} );

			return open;
		}

		/**
		 * Every signup-link request the block has sent.
		 *
		 * @return {Array} The matching apiFetch calls.
		 */
		function signupLinkCalls() {
			return apiFetch.mock.calls.filter( ( [ { path } ] ) =>
				path.endsWith( '/onboarding/signup-link' )
			);
		}

		const keyListeners = [];

		/**
		 * Watch keydown for the length of one test.
		 *
		 * Torn down by afterEach rather than inline, so a failed assertion cannot
		 * leave a listener behind for every test after it.
		 *
		 * @param {Node}     target  - What to listen on.
		 * @param {Function} handler - The listener.
		 * @param {boolean}  capture - Capture phase.
		 */
		function watchKeys( target, handler, capture = false ) {
			target.addEventListener( 'keydown', handler, capture );
			keyListeners.push( [ target, handler, capture ] );
		}

		afterEach( () => {
			// clearAllMocks does not undo a spy, so one failure before a manual
			// restore would leave window.open stubbed, or the contentWindow getter
			// patched, for every later test.
			jest.restoreAllMocks();
			delete window.PAYPAL;
			delete window.jetpackPayPalOnboardComplete;
			keyListeners
				.splice( 0 )
				.forEach( ( [ target, handler, capture ] ) =>
					target.removeEventListener( 'keydown', handler, capture )
				);
		} );

		it( 'leads with the connect copy and the environment toggle in the sidebar', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/bizsignup/partner/entry' } );
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			const sidebar = within( await screen.findByTestId( 'inspector-controls' ) );
			// The button says "Connecting…" while the referral link is pre-fetched.
			await expect(
				sidebar.findByRole( 'button', { name: 'Connect PayPal' } )
			).resolves.toBeInTheDocument();
			expect(
				sidebar.getByRole( 'heading', { name: 'Connect your PayPal account' } )
			).toBeInTheDocument();
			expect(
				sidebar.getByText(
					'Create payment links and buttons directly in the editor - no code required.'
				)
			).toBeInTheDocument();
			expect( sidebar.getByLabelText( 'Use sandbox (testing)' ) ).toBeInTheDocument();
		} );

		it( 'keeps the onboarding frame on the canvas, outside the sidebar', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );
			await openOnboardingFrame();

			expect( screen.getByTitle( 'PayPal onboarding' ) ).toBeInTheDocument();
			expect(
				within( screen.getByTestId( 'inspector-controls' ) ).queryByTitle( 'PayPal onboarding' )
			).not.toBeInTheDocument();
		} );

		it( 'denies the onboarding frame the top navigation that would reload the editor', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openOnboardingFrame();

			/*
			 * The whole set, not a subset: sandbox tokens overlap as substrings,
			 * so a looser check lets a real permission through —
			 * 'allow-top-navigation-by-user-activation' permits the redirect this
			 * test blocks. PayPal's SDK sends window.top to the return URL when
			 * the seller finishes, which would take the editor and the unsaved
			 * post with it.
			 */
			const grants = [
				...new Set(
					( frame.getAttribute( 'sandbox' ) || '' ).toLowerCase().split( /\s+/ ).filter( Boolean )
				),
			].sort();

			expect( grants ).toEqual(
				[
					// The effect writes the frame document.
					'allow-same-origin',
					// The SDK's lightbox opens in a named window.
					'allow-popups',
					'allow-popups-to-escape-sandbox',
					'allow-forms',
					'allow-scripts',
				].sort()
			);
		} );

		it( 'renders PayPal’s onboarding link in minibrowser mode', async () => {
			mockPlatformMode( {
				action_url:
					'https://www.sandbox.paypal.com/merchantsignup/partner/onboardingentry?token=abc',
			} );

			const frame = await openOnboardingFrame();

			/* eslint-disable testing-library/no-node-access -- The link is built
			   for PayPal's SDK inside another document, which Testing Library's
			   screen queries cannot reach. */
			await waitFor( () =>
				expect( frame.contentDocument.querySelector( 'a[data-paypal-button]' ) ).not.toBeNull()
			);
			const link = frame.contentDocument.querySelector( 'a[data-paypal-button]' );
			/* eslint-enable testing-library/no-node-access */

			/*
			 * PayPal hands over the auth code only through the SDK's callback,
			 * and only when the link opts into the minibrowser display mode.
			 * Both are what make onboarding completable at all.
			 */
			expect( link ).toHaveAttribute(
				'data-paypal-onboard-complete',
				'jetpackPayPalOnboardComplete'
			);
			// Values, not substrings: displayMode=minibrowserANYTHING contains the
			// string and means nothing to PayPal.
			const href = new URL( link.href );

			expect( href.searchParams.get( 'displayMode' ) ).toBe( 'minibrowser' );
			expect( href.searchParams.get( 'token' ) ).toBe( 'abc' );
		} );

		it( 'leaves the connect link visible so the SDK will bind it', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openOnboardingFrame();

			const link = await findConnectLink( frame );

			// render() skips hidden elements, so a hidden anchor is never bound as
			// a PayPal button and the click that opens the lightbox does nothing.
			// display does not inherit, so the anchor alone is not enough to look
			// at — a container set to none hides it while it still computes inline.
			expect( link.hidden ).toBe( false );
			expect( frame.contentWindow.getComputedStyle( link ).visibility ).not.toBe( 'hidden' );

			/* eslint-disable testing-library/no-node-access -- walking the anchor's
			   ancestors is the point; screen queries cannot reach that document. */
			for ( let node = link; node; node = node.parentElement ) {
				expect( frame.contentWindow.getComputedStyle( node ).display ).not.toBe( 'none' );
			}
			/* eslint-enable testing-library/no-node-access */
		} );

		it( 'loads the SDK into the onboarding frame, not the editor', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openOnboardingFrame();

			/* eslint-disable testing-library/no-node-access -- Asserting *which*
			   document each node lands in is the point of this test; Testing
			   Library's queries are scoped to one and cannot express it. */
			await waitFor( () =>
				expect(
					frame.contentDocument.querySelector( 'script[data-paypal-partner-js]' )
				).not.toBeNull()
			);

			// In the editor's document the SDK's redirect would take the editor
			// with it, which is the reload this frame exists to prevent.
			expect( document.querySelector( 'script[data-paypal-partner-js]' ) ).toBeNull();
			/* eslint-enable testing-library/no-node-access */

			// The SDK resolves the callback against the realm it runs in.
			expect( typeof frame.contentWindow.jetpackPayPalOnboardComplete ).toBe( 'function' );
		} );

		it( 'never sends the merchant to a browser window of their own', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );
			const open = jest.spyOn( window, 'open' ).mockReturnValue( null );

			// Open the overlay: the click that opens PayPal is where a popup
			// would come from.
			await openActiveOverlay();

			// The whole point of the frame: no popup, no new window, nothing for
			// the merchant to lose track of behind the editor.
			expect( open ).not.toHaveBeenCalled();
		} );

		it( 'points the connect link at the frame rather than a new tab', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openOnboardingFrame();
			const link = await findConnectLink( frame );

			// PPFrame is the window PayPal's SDK opens its lightbox in. Without
			// the target the same click loads PayPal over the frame document.
			expect( link ).toHaveAttribute( 'target', 'PPFrame' );
		} );

		it( 'buys the referral on a click that has none, and opens on the next click', async () => {
			const user = userEvent.setup();
			// Before render: the watcher patches each frame realm as the frame
			// mounts, and this path remounts the frame after the failed fetch.
			const click = watchAnchorClicks();
			let attempt = 0;
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( {
						connected: false,
						environment: 'sandbox',
						partner_referrals_available: true,
					} );
				}
				if ( path.endsWith( '/onboarding/signup-link' ) ) {
					attempt += 1;
					// The first attempt fails, which is one way the merchant
					// reaches an enabled Connect button with no referral in hand.
					return 1 === attempt
						? Promise.reject( new Error( 'Could not create a PayPal onboarding link.' ) )
						: Promise.resolve( {
								action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
							} );
				}
				return Promise.resolve( {} );
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByText( /Could not create a PayPal onboarding link/ )
			).resolves.toBeInTheDocument();

			// No referral means no frame either, and PayPal's window.open from a
			// frame built after the click is popup-blocked. So this click buys
			// the referral and stops.
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			const frame = await screen.findByTitle( 'PayPal onboarding' );
			await settlePartnerScript( frame );

			expect( signupLinkCalls() ).toHaveLength( 2 );
			expect( click ).not.toHaveBeenCalled();
			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );

			// The frame is there now, so it is in the set of same-origin frames
			// this click stamps its user activation on.
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			expect( click ).toHaveBeenCalledTimes( 1 );
			expect( frame ).toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
		} );

		it( 'records connection_attempted with method partner_referrals when Connect PayPal opens PayPal', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: true },
				],
				[
					'jetpack_paypal_connection_attempted',
					{ environment: 'sandbox', method: 'partner_referrals' },
				],
			] );
		} );

		it( 'records only wizard_started on a click that fetches the missing referral', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { reject: new Error( 'Could not create a PayPal onboarding link.' ) } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByText( /Could not create a PayPal onboarding link/ )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			await waitFor( () => expect( signupLinkCalls() ).toHaveLength( 2 ) );
			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: true },
				],
			] );
		} );

		it( 'records wizard_started once across two wizard clicks', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click(
				await screen.findByRole( 'button', { name: /enter your API credentials manually/i } )
			);

			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: true },
				],
			] );

			await user.click( screen.getByRole( 'button', { name: /Open PayPal Dashboard/i } ) );

			expect( jetpackAnalytics.tracks.recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_paypal_wizard_started',
					{ environment: 'sandbox', partner_referrals_available: true },
				],
			] );
		} );

		it( 'records nothing when the welcome step or a restored credentials step renders', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );
			const { unmount } = render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect( screen.findByTitle( 'PayPal onboarding' ) ).resolves.toBeInTheDocument();
			unmount();

			window.localStorage.setItem( 'jetpack-paypal-wizard-step', 'credentials' );
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect( screen.findByLabelText( 'Client ID' ) ).resolves.toBeInTheDocument();

			expect( jetpackAnalytics.tracks.recordEvent ).not.toHaveBeenCalled();
		} );

		it( 'does not open PayPal when the script loads without the SDK', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			// The tag loads but PAYPAL never attaches, so the anchor stays an
			// ordinary link. Clicking it would open a browser tab.
			await settlePartnerScript( frame, { sdk: false } );

			expect( click ).not.toHaveBeenCalled();
			await expect(
				screen.findByText( /Could not load PayPal’s onboarding window/ )
			).resolves.toBeInTheDocument();
		} );

		it( 'opens PayPal on the retry after its script fails to load', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await settlePartnerScript( await screen.findByTitle( 'PayPal onboarding' ), {
				result: 'error',
			} );
			await expect(
				screen.findByText( /Could not load PayPal’s onboarding window/ )
			).resolves.toBeInTheDocument();

			// The failure dropped the referral with the frame, so the retry starts
			// from nothing: this click rebuilds both and stops.
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );
			await settlePartnerScript( await screen.findByTitle( 'PayPal onboarding' ) );

			expect( click ).not.toHaveBeenCalled();

			// The next one opens PayPal, which is what the notice promised.
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			expect( click ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'drops the request when the merchant leaves the welcome step', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			// Second thoughts, while PayPal's script is still loading.
			await user.click(
				screen.getByRole( 'button', { name: /enter your API credentials manually/i } )
			);
			await settlePartnerScript( frame );

			// The frame is rendered outside the step conditionals, so a request
			// left standing would open PayPal over the credentials form.
			expect( click ).not.toHaveBeenCalled();
			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
		} );

		it( 'waits for PayPal to bind the link before clicking it', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			// render() returns before PayPal has bound the anchor. Until it takes
			// the target away the anchor is an ordinary link, and clicking it
			// opens a browser tab instead of the lightbox.
			const renderSpy = await settlePartnerScript( frame, { binds: false } );

			expect( renderSpy ).toHaveBeenCalled();
			expect( click ).not.toHaveBeenCalled();
			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );

			// The merchant clicked and nothing has opened yet, so the button has
			// to show it heard them.
			const connect = screen.getByRole( 'button', { name: /Connecting/i } );
			expect( connect ).toHaveAttribute( 'aria-disabled', 'true' );
			expect( connect ).toHaveAttribute( 'data-busy', 'true' );
		} );

		it( 'drops the request when the environment changes', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect( screen.findByTitle( 'PayPal onboarding' ) ).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			// Second thoughts, before PayPal's script has bound anything.
			await user.click( screen.getByLabelText( 'Use sandbox (testing)' ) );
			await waitFor( () => expect( signupLinkCalls() ).toHaveLength( 2 ) );
			await settlePartnerScript( await screen.findByTitle( 'PayPal onboarding' ) );

			// The refetched referral must not launch PayPal off the toggle.
			expect( click ).not.toHaveBeenCalled();
		} );

		it( 'asks PayPal to rescan once its script is loaded', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			const renderSpy = await settlePartnerScript( frame );

			// Without the rescan the anchor is never turned into a PayPal button
			// and the click that opens the lightbox does nothing.
			expect( renderSpy ).toHaveBeenCalled();
		} );

		it( 'swaps the wizard for the connected view when the SDK reports completion', async () => {
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			await openActiveOverlay();

			await act( async () => {
				window.jetpackPayPalOnboardComplete( 'AUTH_CODE_1', 'SHARED_ID_1' );
			} );

			// The frame going away means little on its own: clearing the referral
			// and flipping to connected each remove it. Check for the connected
			// view itself.
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByTitle( 'PayPal onboarding' ) ).not.toBeInTheDocument();
		} );

		/**
		 * Onboard, then log out, the way back to the wizard after the SDK
		 * reports completion. Log out keeps signupUrl and the overlay flag, so
		 * the merchant comes back to whatever completion left.
		 *
		 * @param {object} user - userEvent instance.
		 */
		async function onboardThenLogOut( user ) {
			openSidebar();
			await openActiveOverlay( { isSelected: true } );

			await act( async () => {
				window.jetpackPayPalOnboardComplete( 'AUTH_CODE_1', 'SHARED_ID_1' );
			} );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			await logOut( user );

			await expect(
				screen.findByRole( 'button', { name: /Connect PayPal/i } )
			).resolves.toBeVisible();
		}

		it( 'reports the disconnect in the snackbar', async () => {
			const user = userEvent.setup();
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			await onboardThenLogOut( user );

			expect( mockToast ).toHaveBeenCalledWith( 'success', 'PayPal account disconnected.' );
		} );

		it( 'drops the spent referral link when onboarding completes', async () => {
			const user = userEvent.setup();
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			await onboardThenLogOut( user );

			// A referral that has been through onboarding cannot be reopened, and
			// only an empty signupUrl lets the prefetch ask for a fresh one. Wait
			// for the second request, then check there was only the one extra.
			await waitFor( () => expect( signupLinkCalls().length ).toBeGreaterThan( 1 ) );
			expect( signupLinkCalls() ).toHaveLength( 2 );
		} );

		it( 'leaves the overlay down when the wizard comes back', async () => {
			const user = userEvent.setup();
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			await onboardThenLogOut( user );

			// The prefetch remounts the frame. It must come back closed rather
			// than covering the welcome step with nothing in it.
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
		} );

		it( 'drops the blocked-window notice when another block logs out after onboarding', async () => {
			stubPopups( null );
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			const frame = await openActiveOverlay();
			act( () => {
				frame.contentWindow.open( 'https://www.sandbox.paypal.com/merchantsignup/x', 'PPFrame' );
			} );
			await expect( screen.findByText( /blocked PayPal’s window/ ) ).resolves.toBeInTheDocument();

			await act( async () => {
				window.jetpackPayPalOnboardComplete();
			} );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			await act( async () => broadcastConnectionChange( false ) );

			await expect(
				screen.findByRole( 'button', { name: /Connect PayPal/i } )
			).resolves.toBeVisible();
			expect( screen.queryByText( /blocked PayPal’s window/ ) ).not.toBeInTheDocument();
			// A notice left over also stops the prefetch, so Connect would need two clicks.
			await waitFor( () => expect( signupLinkCalls() ).toHaveLength( 2 ) );
		} );

		it( 'closes the frame when the exchange fails, so the error is not hidden behind it', async () => {
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( {
						connected: false,
						environment: 'sandbox',
						partner_referrals_available: true,
					} );
				}
				if ( path.endsWith( '/onboarding/signup-link' ) ) {
					return Promise.resolve( {
						action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
					} );
				}
				if ( path.endsWith( '/onboarding/complete' ) && 'POST' === method ) {
					return Promise.reject( new Error( 'PayPal token exchange failed.' ) );
				}
				return Promise.resolve( {} );
			} );

			// Taking the overlay down only means something if it went up.
			const frame = await openActiveOverlay();

			await act( async () => {
				window.jetpackPayPalOnboardComplete( 'AUTH_CODE_1', 'SHARED_ID_1' );
			} );

			// The error notice renders on the welcome step, which the overlay
			// would otherwise cover. The referral has been through PayPal by now,
			// so it goes too and the prefetch builds a fresh frame for the retry.
			await waitFor( () => expect( frame ).not.toBeInTheDocument() );
			await expect(
				screen.findByText( /PayPal token exchange failed/ )
			).resolves.toBeInTheDocument();
		} );

		it( 'opens PayPal when the anchor is already bound before we start watching', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			const frame = await screen.findByTitle( 'PayPal onboarding' );

			// PayPal normally takes the target away after render() returns, so we
			// watch for it. Nothing promises that ordering: bind inside render()
			// and the change has already happened before anything is watching.
			await settlePartnerScript( frame, { sync: true } );

			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			expect( click ).toHaveBeenCalledTimes( 1 );
			expect( frame ).toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
		} );

		it( 'does not open on a rebuilt frame the SDK has not bound yet', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();
			await user.keyboard( '{Escape}' );
			await waitFor( () => expect( signupLinkCalls() ).toHaveLength( 2 ) );

			// The replacement frame is mounted but PayPal has not bound its anchor
			// yet. Unless tearing down the old frame also cleared isSdkReady, this
			// click opens the overlay onto an ordinary link.
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			expect( click ).toHaveBeenCalledTimes( 1 );
			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );

			// And once it does bind, the click that was waiting goes through.
			await settlePartnerScript( frame );

			expect( click ).toHaveBeenCalledTimes( 2 );
		} );

		it( 'completes onboarding when the SDK calls back into the frame realm', async () => {
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			const frame = await openActiveOverlay();

			/*
			 * The SDK resolves the callback by name against the realm it runs in,
			 * and it runs in the frame. Every other completion test calls the copy
			 * on the top window, so this is the only one on the path PayPal
			 * actually takes.
			 */
			await act( async () => {
				frame.contentWindow.jetpackPayPalOnboardComplete();
			} );

			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith(
					expect.objectContaining( {
						path: expect.stringContaining( '/onboarding/complete' ),
						method: 'POST',
					} )
				)
			);

			// Then the wizard gives way to the connected view.
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByTitle( 'PayPal onboarding' ) ).not.toBeInTheDocument();
		} );

		it( 'reads the account status and shows its warning once the seller finishes connecting', async () => {
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true, method: 'partner_referrals' },
				status: { notices: [ EMAIL_NOTICE ] },
			} );

			await openActiveOverlay();

			// The status read waits for the connection.
			expect(
				apiFetch.mock.calls.some( ( [ { path } ] ) => path.endsWith( '/onboarding/status' ) )
			).toBe( false );

			await act( async () => {
				window.jetpackPayPalOnboardComplete();
			} );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 1 ) );
			expect( accountStatusNotices()[ 0 ] ).toHaveTextContent( EMAIL_NOTICE );
		} );

		it( 'closes the overlay on Escape', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openActiveOverlay();

			await user.keyboard( '{Escape}' );

			// The referral goes with the overlay, so the frame unmounts and the
			// prefetch builds a fresh one. It has to come back closed.
			await waitFor( () => expect( frame ).not.toBeInTheDocument() );
			await expect( screen.findByTitle( 'PayPal onboarding' ) ).resolves.not.toHaveClass(
				'jetpack-paypal-onboarding-frame--active'
			);
		} );

		it( 'closes the overlay from its close button', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openActiveOverlay();

			// Queried by accessible name — that is all a keyboard or screen
			// reader user gets.
			await user.click( screen.getByRole( 'button', { name: 'Close PayPal onboarding' } ) );

			await waitFor( () => expect( frame ).not.toBeInTheDocument() );
			await expect( screen.findByTitle( 'PayPal onboarding' ) ).resolves.not.toHaveClass(
				'jetpack-paypal-onboarding-frame--active'
			);
		} );

		it( 'moves focus to the close button when the overlay opens', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			expect( screen.getByRole( 'button', { name: 'Close PayPal onboarding' } ) ).toHaveFocus();
		} );

		it( 'sends focus back to the close button when it leaves the overlay', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			// Tab out of the overlay lands on the editor behind PayPal's window.
			act( () => screen.getByRole( 'button', { name: /Connect PayPal/i } ).focus() );

			expect( screen.getByRole( 'button', { name: 'Close PayPal onboarding' } ) ).toHaveFocus();
		} );

		it( 'returns focus to the Connect button when the overlay closes', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();
			await user.keyboard( '{Escape}' );

			await waitFor( () =>
				expect( screen.getByRole( 'button', { name: /Connect PayPal/i } ) ).toHaveFocus()
			);
		} );

		it( 'announces the overlay as a dialog only while it is up', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();
			expect( screen.getByRole( 'dialog', { name: 'PayPal onboarding' } ) ).toBeInTheDocument();

			await user.keyboard( '{Escape}' );

			// The frame is mounted hidden the rest of the time; an empty dialog
			// there is announced with nothing in it.
			await expect( screen.findByTitle( 'PayPal onboarding' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		} );

		it( 'hides the close button once the seller is done, while onboarding is being completed', async () => {
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: new Promise( () => {} ),
			} );

			const frame = await openActiveOverlay();

			await act( async () => {
				window.jetpackPayPalOnboardComplete();
			} );

			// A Close left up here cancels a signup the seller just finished.
			expect( frame ).toBeInTheDocument();
			expect(
				screen.queryByRole( 'button', { name: 'Close PayPal onboarding' } )
			).not.toBeInTheDocument();
		} );

		it( 'shows the close button only while the overlay is up', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await settlePartnerScript( await screen.findByTitle( 'PayPal onboarding' ) );

			// The frame is mounted hidden long before the merchant clicks Connect.
			// A close button sitting in the tab order there has nothing to close.
			expect(
				screen.queryByRole( 'button', { name: 'Close PayPal onboarding' } )
			).not.toBeInTheDocument();
		} );

		it( 'leaves the referral alone when Escape lands with the overlay down', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await settlePartnerScript( await screen.findByTitle( 'PayPal onboarding' ) );

			await user.keyboard( '{Escape}' );

			// Escape belongs to the editor until the overlay is up. Taking it here
			// throws away a referral the merchant never opened and asks for another.
			expect( signupLinkCalls() ).toHaveLength( 1 );
			await expect( screen.findByTitle( 'PayPal onboarding' ) ).resolves.toBeInTheDocument();
		} );

		it( 'asks for a fresh referral after a cancel', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();
			expect( signupLinkCalls() ).toHaveLength( 1 );

			await user.keyboard( '{Escape}' );

			// The referral has been opened, so it cannot be reopened. Canceling
			// has to drop it and the prefetch has to ask for another.
			await waitFor( () => expect( signupLinkCalls() ).toHaveLength( 2 ) );
		} );

		it( 'stops the Escape before anything below the document sees it', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			// Stands in for the editor's own Escape, which runs on the canvas
			// body. jsdom has no canvas iframe, so this checks the listener
			// ordering rather than the editor itself.
			const editor = jest.fn();
			watchKeys( document.body, editor );

			await user.keyboard( '{Escape}' );

			expect( editor ).not.toHaveBeenCalled();
		} );

		it( 'cancels the Escape event', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			// Same node, same phase, registered second, so it still runs —
			// stopPropagation does not silence other listeners on its own node.
			const seen = [];
			watchKeys( document, event => seen.push( event.defaultPrevented ), true );

			await user.keyboard( '{Escape}' );

			expect( seen ).toEqual( [ true ] );
		} );

		it( 'stops listening for Escape once the overlay is closed', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();
			await user.keyboard( '{Escape}' );
			await waitFor( () =>
				expect( screen.getByTitle( 'PayPal onboarding' ) ).not.toHaveClass(
					'jetpack-paypal-onboarding-frame--active'
				)
			);

			// A listener left behind goes on eating Escape for the rest of the
			// editor session, with no overlay left to close.
			const editor = jest.fn();
			watchKeys( document.body, editor );

			await user.keyboard( '{Escape}' );

			expect( editor ).toHaveBeenCalled();
		} );

		it( 'tells the merchant when the browser blocks PayPal’s window, and keeps the referral', async () => {
			const user = userEvent.setup();
			const open = stubPopups( null );
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openActiveOverlay();

			// What PayPal's SDK does with the click: open its mini-browser.
			act( () => {
				frame.contentWindow.open( 'https://www.sandbox.paypal.com/merchantsignup/x', 'PPFrame' );
			} );

			expect( open ).toHaveBeenCalled();
			await waitFor( () =>
				expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' )
			);
			expect( screen.getByText( /blocked PayPal’s window/ ) ).toBeInTheDocument();
			// PayPal never opened, so the link is unspent: same frame, no new referral.
			expect( frame ).toBeInTheDocument();
			expect( signupLinkCalls() ).toHaveLength( 1 );

			// The next click opens it straight away, and the notice goes with the attempt.
			await user.click( screen.getByRole( 'button', { name: /Connect PayPal/i } ) );

			expect( frame ).toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
			expect( screen.queryByText( /blocked PayPal’s window/ ) ).not.toBeInTheDocument();
			expect( signupLinkCalls() ).toHaveLength( 1 );
		} );

		it( 'leaves the overlay up when PayPal’s window opens', async () => {
			stubPopups( { focus: () => {} } );
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openActiveOverlay();

			act( () => {
				frame.contentWindow.open( 'https://www.sandbox.paypal.com/merchantsignup/x', 'PPFrame' );
			} );

			expect( frame ).toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
			expect( screen.queryByText( /blocked PayPal’s window/ ) ).not.toBeInTheDocument();
		} );

		it( 'leaves the overlay up for keys that are not Escape', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			const frame = await openActiveOverlay();

			await user.keyboard( 'a' );

			// Escape is the exit. Closing on anything else throws away a referral
			// on a stray keypress.
			expect( frame ).toBeInTheDocument();
			expect( frame ).toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
		} );

		it( 'does not reopen PayPal off the referral fetched after a cancel', async () => {
			const user = userEvent.setup();
			const click = watchAnchorClicks();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			await user.keyboard( '{Escape}' );
			await waitFor( () => expect( signupLinkCalls() ).toHaveLength( 2 ) );

			// If the request survived the cancel, the replacement referral would
			// reopen PayPal on its own, over the wizard the merchant came back to.
			const frame = await screen.findByTitle( 'PayPal onboarding' );
			await settlePartnerScript( frame );

			expect( click ).toHaveBeenCalledTimes( 1 );
			expect( frame ).not.toHaveClass( 'jetpack-paypal-onboarding-frame--active' );
		} );

		it( 'exposes the completion callback for the SDK to call by name', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByRole( 'button', { name: /Connect PayPal/i } )
			).resolves.toBeVisible();

			// The SDK resolves the callback off `window` by name, so it cannot be
			// a closure passed to the script.
			expect( typeof window.jetpackPayPalOnboardComplete ).toBe( 'function' );
		} );

		it( 'asks the server to record the seller when the SDK reports completion', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByRole( 'button', { name: /Connect PayPal/i } )
			).resolves.toBeVisible();

			// PayPal's third-party flow hands the callback nothing that identifies
			// the seller; the server finds them through the referral it created.
			await act( async () => {
				window.jetpackPayPalOnboardComplete();
			} );

			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith(
					expect.objectContaining( {
						path: expect.stringContaining( '/onboarding/complete' ),
						method: 'POST',
						data: { merchant_id_in_paypal: '', quiet: false },
					} )
				)
			);
		} );

		it( 'asks PayPal to send the seller back to the plugin return page, not the editor', async () => {
			window.jetpackPayPalPayments = {
				onboardingReturnUrl:
					'http://localhost/wp-admin/admin-post.php?action=jetpack_paypal_return',
			};
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			// A referral whose return URL is the editor loads the editor inside
			// the onboarding frame once PayPal navigates to it.
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith(
					expect.objectContaining( {
						path: expect.stringContaining( '/onboarding/signup-link' ),
						data: expect.objectContaining( {
							return_url: 'http://localhost/wp-admin/admin-post.php?action=jetpack_paypal_return',
						} ),
					} )
				)
			);

			delete window.jetpackPayPalPayments;
		} );

		it( 'records the seller when the return page reports back', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			// PayPal's third-party flow never calls the SDK callback; it navigates
			// to the return page, which posts what PayPal appended to its URL.
			await act( async () => {
				window.dispatchEvent(
					new MessageEvent( 'message', {
						origin: window.location.origin,
						data: {
							type: 'jetpack-paypal-onboarding-return',
							merchantIdInPayPal: 'MERCHANT1',
							permissionsGranted: 'true',
						},
					} )
				);
			} );

			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith(
					expect.objectContaining( {
						path: expect.stringContaining( '/onboarding/complete' ),
						method: 'POST',
						data: { merchant_id_in_paypal: 'MERCHANT1', quiet: false },
					} )
				)
			);
		} );

		it( 'ignores a return message from another origin', async () => {
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();

			await act( async () => {
				window.dispatchEvent(
					new MessageEvent( 'message', {
						origin: 'https://evil.example',
						data: {
							type: 'jetpack-paypal-onboarding-return',
							merchantIdInPayPal: 'MERCHANT1',
						},
					} )
				);
			} );

			expect(
				apiFetch.mock.calls.some( ( [ { path } ] ) => path.endsWith( '/onboarding/complete' ) )
			).toBe( false );
		} );

		/**
		 * Stand in for BroadcastChannel, which jsdom does not provide.
		 *
		 * @return {Function} Restores the real global.
		 */
		function fakeBroadcastChannel() {
			class FakeChannel {
				constructor( name ) {
					this.name = name;
					FakeChannel.instances.push( this );
				}
				postMessage() {}
				close() {}
			}
			FakeChannel.instances = [];
			const previous = window.BroadcastChannel;
			window.BroadcastChannel = FakeChannel;

			return {
				last: name => FakeChannel.instances.filter( c => c.name === name ).at( -1 ),
				restore: () => {
					window.BroadcastChannel = previous;
				},
			};
		}

		it( 'records the seller when the return page reports on the broadcast channel', async () => {
			const channels = fakeBroadcastChannel();
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true, account_email: 'junior@sports.com' },
			} );

			await openActiveOverlay();

			// The editor is cross-origin isolated, so PayPal's popup comes back
			// with no opener and postMessage has nobody to reach; the channel does.
			const channel = channels.last( 'jetpack-paypal-onboarding-return' );
			expect( channel ).toBeDefined();
			await act( async () => {
				channel.onmessage( {
					data: { type: 'jetpack-paypal-onboarding-return', merchantIdInPayPal: 'MERCHANT1' },
				} );
			} );

			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith(
					expect.objectContaining( {
						path: expect.stringContaining( '/onboarding/complete' ),
						data: { merchant_id_in_paypal: 'MERCHANT1', quiet: false },
					} )
				)
			);
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			channels.restore();
		} );

		it( 'leaves a return to the block that opened PayPal', async () => {
			const channels = fakeBroadcastChannel();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByRole( 'button', { name: /Connect PayPal/i } )
			).resolves.toBeVisible();

			await act( async () => {
				channels.last( 'jetpack-paypal-onboarding-return' ).onmessage( {
					data: { type: 'jetpack-paypal-onboarding-return', merchantIdInPayPal: 'MERCHANT1' },
				} );
			} );

			expect(
				apiFetch.mock.calls.some( ( [ { path } ] ) => path.endsWith( '/onboarding/complete' ) )
			).toBe( false );

			channels.restore();
		} );

		it( 'finishes once when the return arrives on the channel and by message', async () => {
			const channels = fakeBroadcastChannel();
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			await openActiveOverlay();

			const data = { type: 'jetpack-paypal-onboarding-return', merchantIdInPayPal: 'MERCHANT1' };
			await act( async () => {
				channels.last( 'jetpack-paypal-onboarding-return' ).onmessage( { data } );
				window.dispatchEvent(
					new MessageEvent( 'message', { origin: window.location.origin, data } )
				);
			} );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect(
				apiFetch.mock.calls.filter( ( [ { path } ] ) => path.endsWith( '/onboarding/complete' ) )
			).toHaveLength( 1 );

			channels.restore();
		} );

		it( 'tears the frame down once PayPal has taken it cross-origin', async () => {
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			const frame = await openActiveOverlay();

			// What a frame on paypal.com does to every call we make on it.
			const frameWindow = frame.contentWindow;
			const refuse = () => {
				throw new DOMException(
					'Blocked a frame from accessing a cross-origin frame.',
					'SecurityError'
				);
			};
			frameWindow.removeEventListener = refuse;
			frameWindow.clearTimeout = refuse;
			Object.defineProperty( frameWindow, 'jetpackPayPalOnboardComplete', {
				value: () => {},
				configurable: false,
			} );

			await act( async () => {
				window.jetpackPayPalOnboardComplete();
			} );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'asks quietly whether the seller finished when the overlay is closed', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			await openActiveOverlay();
			await user.keyboard( '{Escape}' );

			// The return page may never reach us, so a close with PayPal open
			// checks with the server. "No seller yet" is a plain cancel, not an error.
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith(
					expect.objectContaining( {
						path: expect.stringContaining( '/onboarding/complete' ),
						data: { merchant_id_in_paypal: '', quiet: true },
					} )
				)
			);
			await expect(
				screen.findByRole( 'button', { name: /Connect PayPal/i } )
			).resolves.toBeVisible();
			expect(
				screen.queryByText( /no seller for this onboarding session/ )
			).not.toBeInTheDocument();
		} );

		it( 'connects on close when the seller had finished without the return page reaching us', async () => {
			const user = userEvent.setup();
			mockPlatformMode( {
				action_url: 'https://www.sandbox.paypal.com/merchantsignup/x',
				complete: { connected: true },
			} );

			await openActiveOverlay();
			await user.click( screen.getByRole( 'button', { name: 'Close PayPal onboarding' } ) );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'does not ask the server on a close with the overlay down', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { action_url: 'https://www.sandbox.paypal.com/merchantsignup/x' } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await settlePartnerScript( await screen.findByTitle( 'PayPal onboarding' ) );

			await user.keyboard( '{Escape}' );

			expect(
				apiFetch.mock.calls.some( ( [ { path } ] ) => path.endsWith( '/onboarding/complete' ) )
			).toBe( false );
		} );

		it( 'shows the failure when the signup link cannot be generated', async () => {
			mockPlatformMode( { reject: new Error( 'Could not create a PayPal onboarding link.' ) } );

			const user = userEvent.setup();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await user.click( await screen.findByRole( 'button', { name: /Connect PayPal/i } ) );

			await expect(
				screen.findByText( /Could not create a PayPal onboarding link/ )
			).resolves.toBeInTheDocument();

			expect( screen.queryByTitle( 'PayPal onboarding' ) ).not.toBeInTheDocument();
		} );

		it( 'shows the failure and stops asking for the signup link', async () => {
			mockPlatformMode( { reject: new Error( 'Could not create a PayPal onboarding link.' ) } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			/*
			 * The failed request clears the busy flag, which re-runs the prefetch.
			 * Without connectError to stop it the block asks again on a loop, and
			 * each attempt wipes the error the merchant is meant to read.
			 */
			await expect(
				screen.findByText( /Could not create a PayPal onboarding link/ )
			).resolves.toBeInTheDocument();

			expect( signupLinkCalls() ).toHaveLength( 1 );
		} );

		it( 'dismissing the signup-link failure hides it and leaves the request count at one', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { reject: new Error( 'Could not create a PayPal onboarding link.' ) } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByText( /Could not create a PayPal onboarding link/ )
			).resolves.toBeInTheDocument();

			await user.click( screen.getByTestId( 'dismiss-notice' ) );

			// Wait for the dismissal before counting, or the count is taken
			// before the prefetch could run.
			await waitFor( () =>
				expect(
					screen.queryByText( /Could not create a PayPal onboarding link/ )
				).not.toBeInTheDocument()
			);

			// Dismissing must leave connectError set, or the prefetch runs again
			// and puts the same notice straight back.
			expect( signupLinkCalls() ).toHaveLength( 1 );
		} );

		it( 'asks again when the merchant clicks Connect PayPal after a failure', async () => {
			const user = userEvent.setup();
			mockPlatformMode( { reject: new Error( 'Could not create a PayPal onboarding link.' ) } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await user.click( await screen.findByRole( 'button', { name: /Connect PayPal/i } ) );

			// fetchSignupLink clears connectError on entry, so a deliberate click
			// gets past the bail condition that stops the automatic retry.
			expect( signupLinkCalls() ).toHaveLength( 2 );
		} );
	} );

	describe( 'Legacy Block', () => {
		it( 'shows legacy message for paste-code blocks', async () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );

			render(
				<Edit
					attributes={ {
						isApiManaged: false,
						scriptSrc: 'https://www.paypal.com/sdk/js?client-id=test',
						hostedButtonId: 'BTN_123',
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByText( /legacy paste-code format/ ) ).resolves.toBeInTheDocument();
		} );

		it( 'skips reading the payment links for a paste-code block', async () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );

			render(
				<Edit
					attributes={ {
						isApiManaged: false,
						scriptSrc: 'https://www.paypal.com/sdk/js?client-id=test',
						hostedButtonId: 'BTN_123',
					} }
					setAttributes={ setAttributes }
					isSelected
				/>
			);

			await expect( screen.findByText( /legacy paste-code format/ ) ).resolves.toBeInTheDocument();
			expect(
				apiFetch.mock.calls.some( ( [ { path } ] ) =>
					path.startsWith( '/wpcom/v2/paypal/buttons' )
				)
			).toBe( false );
		} );
	} );

	describe( 'Create Form (connected, no button)', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		it( 'shows the create form when connected but no button exists', async () => {
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.getByLabelText( 'Price' ) ).toBeInTheDocument();
			expect( screen.getByLabelText( 'Currency' ) ).toBeInTheDocument();
			expect( screen.getByLabelText( /Description/ ) ).toBeInTheDocument();
		} );

		it( 'has no PayPal Connection panel or Disconnect button', async () => {
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( panel( 'PayPal Connection' ) ).toBeUndefined();
			expect(
				screen.queryByRole( 'button', { name: 'Disconnect PayPal' } )
			).not.toBeInTheDocument();
		} );

		it( 'records no wizard events on a connected site', async () => {
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			expect( jetpackAnalytics.tracks.recordEvent ).not.toHaveBeenCalled();
		} );

		it( 'calls setAttributes when product name changes', async () => {
			const user = userEvent.setup();

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			const nameInput = screen.getByLabelText( 'Product Name' );
			await user.type( nameInput, 'T' );

			expect( setAttributes ).toHaveBeenCalledWith( { productName: 'T' } );
		} );

		it( 'keeps a pasted product id over the limit', async () => {
			const user = userEvent.setup();
			const pasted = 'abcdefghi1'.repeat( 6 );
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByLabelText( 'Product ID (optional)' ) );
			await user.paste( pasted );

			expect( setAttributes ).toHaveBeenCalledWith( { productId: pasted } );
		} );

		it( 'holds the payment back while the form is invalid', async () => {
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'enables Create payment button once the required fields are filled', async () => {
			const view = render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create payment button' } )
			).resolves.toBeDisabled();

			view.rerender(
				<Edit
					attributes={ { productName: 'Test Widget', price: '29.99', currencyCode: 'USD' } }
					setAttributes={ setAttributes }
				/>
			);

			expect( screen.getByRole( 'button', { name: 'Create payment button' } ) ).toBeEnabled();
		} );

		it( 'creates the payment from Create payment button without a post save', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( 'POST' === method && path.endsWith( '/buttons' ) ) {
					return Promise.resolve( {
						id: 'PLB-NEW1',
						attributes: { paymentLink: 'https://www.paypal.com/ncp/payment/PLB-NEW1' },
					} );
				}
				return Promise.resolve( {} );
			} );
			render(
				<Edit
					attributes={ { productName: 'Test Widget', price: '29.99', currencyCode: 'USD' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			await user.click( await screen.findByRole( 'button', { name: 'Create payment button' } ) );

			await waitFor( () =>
				expect( mockUpdateBlockAttributes ).toHaveBeenCalledWith(
					'a',
					expect.objectContaining( {
						isApiManaged: true,
						resourceId: 'PLB-NEW1',
						paymentLink: 'https://www.paypal.com/ncp/payment/PLB-NEW1',
					} )
				)
			);
			expect( apiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( {
					method: 'POST',
					data: expect.objectContaining( {
						line_items: [ expect.objectContaining( { name: 'Test Widget' } ) ],
					} ),
				} )
			);
			expect( mockToast ).toHaveBeenCalledWith(
				'success',
				'Payment button successfully created.',
				'jetpack-paypal-saved'
			);
		} );

		it( 'creates the payment on save once the required fields are filled', async () => {
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'holds the payment back when the description is too long', async () => {
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						productDescription: 'x'.repeat( 2049 ),
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'accepts a description past the old 256 limit', async () => {
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						productDescription: 'x'.repeat( 500 ),
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );
	} );

	describe( 'Existing links step', () => {
		const listPath = '/wpcom/v2/paypal/buttons?page_size=100';

		/**
		 * A payment resource as the list route returns it.
		 *
		 * @param {string} id     - Resource id.
		 * @param {string} name   - Product name.
		 * @param {object} extras - Line item fields to add.
		 * @return {object} The resource.
		 */
		const resource = ( id, name, extras = {} ) => ( {
			id,
			create_time: '2026-09-01T10:00:00Z',
			payment_link: `https://www.paypal.com/ncp/payment/${ id }`,
			line_items: [ { name, unit_amount: { value: '12.00', currency_code: 'USD' }, ...extras } ],
		} );

		/**
		 * Reply connected, with these links on the account.
		 *
		 * @param {Array}  links      - Resources the list route returns.
		 * @param {object} attributes - What reading one link back returns.
		 */
		const mockLinks = ( links, attributes = {} ) => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === listPath ) {
					return Promise.resolve( { resources: links } );
				}
				if ( path.includes( '/buttons/PLB-' ) ) {
					return Promise.resolve( { attributes } );
				}
				return Promise.resolve( {} );
			} );
		};

		it( 'is skipped when the account has no links', async () => {
			mockLinks( [] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Create new' } ) ).not.toBeInTheDocument();
		} );

		it( 'holds the form back until the listing is in', async () => {
			let resolveList;
			apiFetch.mockImplementation( ( { path } ) =>
				path === listPath
					? new Promise( resolve => {
							resolveList = resolve;
						} )
					: Promise.resolve( { connected: true, environment: 'sandbox' } )
			);

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			// The connection check has a spinner of its own, so wait for the step's panel.
			await waitFor( () => expect( panel( 'Payment button' ) ).toBeDefined() );
			expect( within( panel( 'Payment button' ) ).getByTestId( 'spinner' ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();

			await act( async () => resolveList( { resources: [] } ) );

			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
		} );

		it( 'is skipped when the listing fails', async () => {
			apiFetch.mockImplementation( ( { path } ) =>
				path === listPath
					? Promise.reject( new Error( 'down' ) )
					: Promise.resolve( { connected: true, environment: 'sandbox' } )
			);

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'offers Create new and the links, with price and date, instead of the form', async () => {
			mockLinks( [
				resource( 'PLB-A1', 'Croissant' ),
				resource( 'PLB-B2', 'Baguette', {
					unit_amount: undefined,
					variants: {
						dimensions: [
							{
								name: 'Size',
								// PayPal only prices the primary group, so only a primary group comes back priced.
								primary: true,
								options: [
									{ label: 'Small', unit_amount: { value: '3.50', currency_code: 'EUR' } },
									{ label: 'Large', unit_amount: { value: '2.50', currency_code: 'EUR' } },
								],
							},
						],
					},
				} ),
			] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Search payment buttons' ) ).not.toBeInTheDocument();

			const croissant = screen.getByRole( 'button', { name: /Croissant/ } );
			expect( croissant ).toHaveTextContent( '$12.00' );
			expect( croissant ).toHaveTextContent( '2026' );
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toHaveTextContent(
				'From €2.50'
			);
			expect(
				screen.getByText(
					'Choose a payment button you already have, or create a new one, in the block settings.'
				)
			).toBeInTheDocument();
		} );

		// The picker reads the same price rule as the details view, or the same link
		// shows two prices one click apart.
		it( 'ignores an amount left on a group that is not primary', async () => {
			mockLinks( [
				resource( 'PLB-C3', 'Brioche', {
					unit_amount: undefined,
					variants: {
						dimensions: [
							{
								name: 'Colour',
								options: [
									{ label: 'Pale', unit_amount: { value: '9.00', currency_code: 'EUR' } },
								],
							},
						],
					},
				} ),
			] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			const brioche = await screen.findByRole( 'button', { name: /Brioche/ } );
			expect( brioche ).not.toHaveTextContent( '9.00' );
			expect( brioche ).not.toHaveTextContent( 'From' );
		} );

		it( 'goes on to the empty form on Create new', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByRole( 'button', { name: 'Create new' } ) );

			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Create new' } ) ).not.toBeInTheDocument();
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		it( 'points the block at a picked link with what PayPal holds for it', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], {
				isApiManaged: true,
				resourceId: 'PLB-A1',
				paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
				productName: 'Croissant',
				price: '12.00',
				currencyCode: 'USD',
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByRole( 'button', { name: /Croissant/ } ) );

			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( {
						isApiManaged: true,
						resourceId: 'PLB-A1',
						paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
						productName: 'Croissant',
						price: '12.00',
					} )
				)
			);
		} );

		it( 'hides the style controls on the picker', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Embed as' ) ).not.toBeInTheDocument();
		} );

		it( 'reports a failed link pick in the snackbar', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path === listPath ) {
					return Promise.resolve( { resources: [ resource( 'PLB-A1', 'Croissant' ) ] } );
				}
				if ( path.includes( '/buttons/PLB-' ) ) {
					return Promise.reject( { message: 'PayPal is unavailable' } );
				}
				return Promise.resolve( { connected: true, environment: 'sandbox' } );
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByRole( 'button', { name: /Croissant/ } ) );

			await waitFor( () =>
				expect( mockToast ).toHaveBeenCalledWith( 'error', 'PayPal is unavailable' )
			);
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		it( 'drops a picked link from the list when PayPal has deleted it', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path === listPath ) {
					return Promise.resolve( {
						resources: [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ],
					} );
				}
				if ( path.endsWith( '/buttons/PLB-A1' ) ) {
					return Promise.reject( {
						code: 'paypal_api_resource_not_found',
						message: 'Payment link not found.',
						data: { status: 404 },
					} );
				}
				return Promise.resolve( { connected: true, environment: 'sandbox' } );
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByRole( 'button', { name: /Croissant/ } ) );

			await waitFor( () =>
				expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument()
			);
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toBeInTheDocument();
			expect( mockToast ).toHaveBeenCalledWith( 'error', 'Payment link not found.' );
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		it( 'searches by name, description and price once there are more than ten links', async () => {
			const user = userEvent.setup();
			const links = Array.from( { length: 11 }, ( _, i ) =>
				resource( `PLB-L${ i }`, `Loaf ${ i }`, { description: i === 3 ? 'Sourdough' : '' } )
			);
			links[ 5 ].line_items[ 0 ].unit_amount.value = '99.00';
			mockLinks( links );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			const search = await screen.findByLabelText( 'Search payment buttons' );
			expect( screen.getAllByRole( 'button', { name: /Loaf/ } ) ).toHaveLength( 11 );

			await user.type( search, 'loaf 1' );
			expect( screen.getAllByRole( 'button', { name: /Loaf/ } ) ).toHaveLength( 2 );

			await user.clear( search );
			await user.type( search, 'sour' );
			expect( screen.getByRole( 'button', { name: /Loaf 3/ } ) ).toBeInTheDocument();
			expect( screen.getAllByRole( 'button', { name: /Loaf/ } ) ).toHaveLength( 1 );

			await user.clear( search );
			await user.type( search, '99.00' );
			expect( screen.getByRole( 'button', { name: /Loaf 5/ } ) ).toBeInTheDocument();
			expect( screen.getAllByRole( 'button', { name: /Loaf/ } ) ).toHaveLength( 1 );

			await user.clear( search );
			await user.type( search, 'brioche' );
			expect( screen.getByText( 'No payment buttons match your search.' ) ).toBeInTheDocument();
		} );

		/**
		 * The menu item of one link's row. The DropdownMenu mock lays its items out flat.
		 *
		 * @param {string} name   - The link's product name.
		 * @param {string} action - 'Duplicate' or 'Delete'.
		 * @return {Element} The menu item.
		 */
		const rowAction = ( name, action ) =>
			within( screen.getByLabelText( `Options for ${ name }` ) ).getByRole( 'menuitem', {
				name: action,
			} );

		const deleteRequests = () =>
			apiFetch.mock.calls.filter( ( [ request ] ) => 'DELETE' === request.method );

		it( 'offers Duplicate and Delete on each link', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			expect( screen.getAllByRole( 'menuitem', { name: 'Duplicate' } ) ).toHaveLength( 2 );
			expect( screen.getAllByRole( 'menuitem', { name: 'Delete' } ) ).toHaveLength( 2 );
			expect( screen.getByLabelText( 'Options for Croissant' ) ).toBeInTheDocument();
		} );

		it( 'opens the form with a copy of a duplicated link, and no payment of its own', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], {
				isApiManaged: true,
				resourceId: 'PLB-A1',
				paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
				productName: 'Croissant',
				price: '12.00',
				currencyCode: 'USD',
				taxEnabled: true,
				taxValue: '7.5',
				scriptSrc: 'https://www.paypal.com/sdk/js?client-id=test&components=hosted-buttons',
				integrationMode: 'BUTTON',
			} );

			const { unmount } = render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'menuitem', { name: 'Duplicate' } ) );

			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( {
						productName: 'Copy of Croissant',
						price: '12.00',
						taxValue: '7.5',
					} )
				)
			);
			const copied = setAttributes.mock.calls[ 0 ][ 0 ];
			expect( copied ).toMatchObject( {
				isApiManaged: false,
				resourceId: '',
				paymentLink: '',
				scriptSrc: '',
				integrationMode: '',
			} );
			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'New payment button' } ) ).toBeInTheDocument();

			// The copy reopens on the V2 form.
			unmount();
			render( <Edit attributes={ copied } setAttributes={ setAttributes } /> );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( /legacy paste-code format/ ) ).not.toBeInTheDocument();
		} );

		/**
		 * Run the save sync on one block.
		 *
		 * @param {string}   clientId         - The block's client id.
		 * @param {object}   attributes       - The block's attributes.
		 * @param {Function} [reportHeldBack] - Told when the block is held back.
		 * @return {Promise<Function>} The request mock.
		 */
		const saveBlock = async ( clientId, attributes, reportHeldBack ) => {
			const request = jest.fn( () => Promise.resolve( { id: 'PLB-NEW' } ) );
			await act( () =>
				syncBlocksBeforeSave( [ { clientId, attributes } ], {
					request,
					updateBlockAttributes: jest.fn(),
					reportError: jest.fn(),
					reportHeldBack,
				} )
			);
			return request;
		};

		/**
		 * Find the setAttributes payload that turned off isApiManaged.
		 *
		 * @return {object|undefined} The payload.
		 */
		const letGoCall = () =>
			setAttributes.mock.calls
				.map( ( [ payload ] ) => payload )
				.find( payload => payload.isApiManaged === false );

		it( 'creates a new payment for a duplicate made in a block holding an old payment id', async () => {
			const user = userEvent.setup();
			forgetSyncedRequests();
			const stale = { isApiManaged: true, resourceId: 'PLB-OLD', paymentLink: '' };
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], {
				productName: 'Croissant',
				price: '12.00',
				currencyCode: 'USD',
			} );

			render(
				<Edit attributes={ stale } setAttributes={ setAttributes } clientId="a" isSelected />
			);
			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'menuitem', { name: 'Duplicate' } ) );
			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { productName: 'Copy of Croissant' } )
				)
			);

			const copy = setAttributes.mock.calls
				.map( ( [ payload ] ) => payload )
				.find( payload => payload.productName === 'Copy of Croissant' );
			const request = await saveBlock( 'a', { ...stale, ...copy } );

			expect( request ).toHaveBeenCalledTimes( 1 );
			expect( request ).toHaveBeenCalledWith(
				expect.objectContaining( { path: '/wpcom/v2/paypal/buttons', method: 'POST' } )
			);
		} );

		// A pick whose read returns an empty link leaves the block on the picker with that payment id.
		it( 'creates a new payment on Create new from a block holding a picked payment id', async () => {
			const user = userEvent.setup();
			forgetSyncedRequests();
			const picked = { isApiManaged: true, resourceId: 'PLB-A1', paymentLink: '' };
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], {
				productName: 'Croissant',
				price: '12.00',
				currencyCode: 'USD',
			} );

			render(
				<Edit attributes={ picked } setAttributes={ setAttributes } clientId="a" isSelected />
			);
			await user.click( await screen.findByRole( 'button', { name: 'Create new' } ) );

			expect( letGoCall() ).toMatchObject( {
				isApiManaged: false,
				resourceId: '',
				productName: '',
			} );
			const request = await saveBlock( 'a', {
				...picked,
				...letGoCall(),
				productName: 'Scone',
				price: '4.00',
			} );

			expect( request ).toHaveBeenCalledTimes( 1 );
			expect( request ).toHaveBeenCalledWith(
				expect.objectContaining( { path: '/wpcom/v2/paypal/buttons', method: 'POST' } )
			);
		} );

		it( 'goes back from the form to the list, emptying the form on the way', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await user.click( await screen.findByRole( 'button', { name: 'Create new' } ) );
			await user.click( screen.getByRole( 'button', { name: 'New payment button' } ) );

			expect( screen.getByRole( 'button', { name: 'Create new' } ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( { productName: '', price: '', imageUrl: undefined } )
			);
		} );

		// An autosaved, unpublished block reopens on its form.
		it( 'goes back to the list from a draft form that reopened', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render(
				<Edit
					attributes={ { productName: 'Draft widget', price: '5.00' } }
					setAttributes={ setAttributes }
					isSelected
				/>
			);

			await user.click( await screen.findByRole( 'button', { name: 'New payment button' } ) );

			expect( screen.getByRole( 'button', { name: 'Create new' } ) ).toBeInTheDocument();
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( { productName: '', price: '' } )
			);
		} );

		it( 'keeps the picker hint on the canvas once the block is deselected', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );
			const draft = { productName: 'Draft widget', price: '5.00' };

			const { rerender } = render(
				<Edit attributes={ draft } setAttributes={ setAttributes } isSelected />
			);
			await user.click( await screen.findByRole( 'button', { name: 'New payment button' } ) );
			rerender( <Edit attributes={ draft } setAttributes={ setAttributes } /> );

			expect(
				screen.getByText(
					'Choose a payment button you already have, or create a new one, in the block settings.'
				)
			).toBeInTheDocument();
			expect( screen.queryByTestId( 'paypal-button-preview' ) ).not.toBeInTheDocument();
		} );

		it( 'creates a new payment after going back to the list from a form with a payment id', async () => {
			const user = userEvent.setup();
			forgetSyncedRequests();
			const stale = {
				isApiManaged: true,
				resourceId: 'PLB-OLD',
				paymentLink: '',
				productName: 'Draft widget',
				price: '5.00',
			};
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], {
				productName: 'Draft widget',
				price: '5.00',
			} );

			render(
				<Edit attributes={ stale } setAttributes={ setAttributes } clientId="a" isSelected />
			);
			await user.click( await screen.findByRole( 'button', { name: 'New payment button' } ) );
			const [ reset ] = setAttributes.mock.lastCall;
			expect( reset ).toMatchObject( { isApiManaged: false, resourceId: '', productName: '' } );
			await user.click( screen.getByRole( 'button', { name: 'Create new' } ) );

			const request = await saveBlock( 'a', {
				...stale,
				...reset,
				productName: 'Scone',
				price: '4.00',
			} );

			expect( request ).toHaveBeenCalledTimes( 1 );
			expect( request ).toHaveBeenCalledWith(
				expect.objectContaining( { path: '/wpcom/v2/paypal/buttons', method: 'POST' } )
			);
		} );

		it( 'offers no way back to the list when the account has none', async () => {
			mockLinks( [] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect(
				screen.queryByRole( 'button', { name: 'New payment button' } )
			).not.toBeInTheDocument();
		} );

		it( 'asks before deleting a link, then drops it from the list', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			await user.click( rowAction( 'Croissant', 'Delete' ) );

			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			const confirm = within( dialog ).getByRole( 'button', { name: 'Delete permanently' } );
			expect( confirm ).toBeDisabled();
			await user.click( within( dialog ).getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( confirm );

			await waitFor( () => expect( deleteRequests() ).toHaveLength( 1 ) );
			expect( deleteRequests()[ 0 ][ 0 ].path ).toContain( '/buttons/PLB-A1' );
			await waitFor( () =>
				expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument()
			);
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toBeInTheDocument();
			expect( screen.getByText( 'Or reuse an existing button (1)' ) ).toBeInTheDocument();
			expect( mockToast ).toHaveBeenCalledWith( 'success', 'Payment button deleted.' );
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		it( 'keeps the link when the delete is cancelled', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'menuitem', { name: 'Delete' } ) );
			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			await user.click( within( dialog ).getByRole( 'button', { name: 'Cancel' } ) );

			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
			expect( deleteRequests() ).toHaveLength( 0 );
			expect( screen.getByRole( 'button', { name: /Croissant/ } ) ).toBeInTheDocument();
		} );

		it( 'reports a failed delete in the snackbar and keeps the link', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( 'DELETE' === method ) {
					return Promise.reject( { message: 'PayPal is unavailable' } );
				}
				if ( path === listPath ) {
					return Promise.resolve( { resources: [ resource( 'PLB-A1', 'Croissant' ) ] } );
				}
				return Promise.resolve( { connected: true, environment: 'sandbox' } );
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'menuitem', { name: 'Delete' } ) );
			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			await user.click( within( dialog ).getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( within( dialog ).getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () =>
				expect( mockToast ).toHaveBeenCalledWith( 'error', 'PayPal is unavailable' )
			);
			expect( screen.getByRole( 'button', { name: /Croissant/ } ) ).toBeInTheDocument();
		} );

		// PayPal 404s a link already deleted from the admin page or another tab.
		it( 'drops a link PayPal had already deleted', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( 'DELETE' === method ) {
					return Promise.reject( { code: 'paypal_api_resource_not_found', data: { status: 404 } } );
				}
				if ( path === listPath ) {
					return Promise.resolve( { resources: [ resource( 'PLB-A1', 'Croissant' ) ] } );
				}
				return Promise.resolve( { connected: true, environment: 'sandbox' } );
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByRole( 'menuitem', { name: 'Delete' } ) );
			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			await user.click( within( dialog ).getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( within( dialog ).getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () =>
				expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument()
			);
			expect( mockToast ).toHaveBeenCalledWith(
				'success',
				'The payment button was already removed from PayPal.'
			);
		} );

		const listRequests = () =>
			apiFetch.mock.calls.filter( ( [ request ] ) => request.path === listPath );

		/**
		 * Run the save sync on a new block, which creates its payment at PayPal.
		 *
		 * @param {object} created - The resource the create returns.
		 * @return {Promise} Resolves once the save sync finishes.
		 */
		const saveNewLink = created =>
			act( () =>
				syncBlocksBeforeSave(
					[
						{
							clientId: 'other',
							attributes: { productName: 'Scone', price: '4.00', currencyCode: 'USD' },
						},
					],
					{
						request: () => Promise.resolve( created ),
						updateBlockAttributes: jest.fn(),
						reportError: jest.fn(),
					}
				)
			);

		it( 'shares one list read across blocks', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render(
				<>
					<Edit attributes={ {} } setAttributes={ setAttributes } clientId="a" />
					<Edit attributes={ {} } setAttributes={ setAttributes } clientId="b" />
				</>
			);

			await waitFor( () =>
				expect( screen.getAllByRole( 'button', { name: 'Create new' } ) ).toHaveLength( 2 )
			);
			expect( listRequests() ).toHaveLength( 1 );
		} );

		// A link can be made in wp-admin or another tab while the post is open.
		it( 'reads the list again for a new block, showing the last list while it loads', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );
			const blockA = (
				<Edit key="a" attributes={ {} } setAttributes={ setAttributes } clientId="a" />
			);
			const { rerender } = render( <>{ blockA }</> );
			await expect(
				screen.findByRole( 'button', { name: /Croissant/ } )
			).resolves.toBeInTheDocument();

			let answerList;
			apiFetch.mockImplementation( ( { path } ) =>
				path === listPath
					? new Promise( resolve => {
							answerList = resolve;
						} )
					: Promise.resolve( { connected: true, environment: 'sandbox' } )
			);
			rerender(
				<>
					{ blockA }
					<Edit key="b" attributes={ {} } setAttributes={ setAttributes } clientId="b" />
				</>
			);

			await waitFor( () => expect( listRequests() ).toHaveLength( 2 ) );
			expect( screen.getAllByRole( 'button', { name: /Croissant/ } ) ).toHaveLength( 2 );
			expect( screen.queryByTestId( 'spinner' ) ).not.toBeInTheDocument();

			await act( async () =>
				answerList( {
					resources: [ resource( 'PLB-N1', 'Scone' ), resource( 'PLB-A1', 'Croissant' ) ],
				} )
			);

			expect( screen.getAllByRole( 'button', { name: /Scone/ } ) ).toHaveLength( 2 );
		} );

		it( 'reads the list again for the next block after a failed read', async () => {
			let listFails = true;
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path === listPath ) {
					return listFails
						? Promise.reject( new Error( 'down' ) )
						: Promise.resolve( { resources: [ resource( 'PLB-A1', 'Croissant' ) ] } );
				}
				return Promise.resolve( { connected: true, environment: 'sandbox' } );
			} );
			const blockA = (
				<Edit key="a" attributes={ {} } setAttributes={ setAttributes } clientId="a" isSelected />
			);
			const { rerender } = render( <>{ blockA }</> );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			listFails = false;
			rerender(
				<>
					{ blockA }
					<Edit key="b" attributes={ {} } setAttributes={ setAttributes } clientId="b" />
				</>
			);

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			expect( listRequests() ).toHaveLength( 2 );
			// The first block stays on its form, with the way back to the list.
			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'New payment button' } ) ).toBeInTheDocument();
		} );

		it( 'shows a link renamed by a save on the way back to the list', async () => {
			const user = userEvent.setup();
			forgetSyncedRequests();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );
			render(
				<Edit
					attributes={ { productName: 'Draft widget', price: '5.00' } }
					setAttributes={ setAttributes }
					isSelected
				/>
			);
			const back = await screen.findByRole( 'button', { name: 'New payment button' } );

			mockLinks( [ resource( 'PLB-A1', 'Pain au chocolat' ) ] );
			recordPaymentRead( 'other', 'PLB-A1' );
			await saveBlock( 'other', {
				isApiManaged: true,
				resourceId: 'PLB-A1',
				productName: 'Pain au chocolat',
				price: '12.00',
				currencyCode: 'USD',
			} );
			await user.click( back );

			await expect(
				screen.findByRole( 'button', { name: /Pain au chocolat/ } )
			).resolves.toBeInTheDocument();
			expect( listRequests() ).toHaveLength( 2 );
		} );

		it( 'reads the new account’s links after a reconnect', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByRole( 'button', { name: /Croissant/ } )
			).resolves.toBeInTheDocument();

			mockLinks( [ resource( 'PLB-Z9', 'Bagel' ) ] );
			await act( async () => broadcastConnectionChange( true ) );

			await expect( screen.findByRole( 'button', { name: /Bagel/ } ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument();
			expect( listRequests() ).toHaveLength( 2 );
		} );

		it( 'skips reading the list on a disconnect', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByRole( 'button', { name: /Croissant/ } )
			).resolves.toBeInTheDocument();

			await act( async () => broadcastConnectionChange( false ) );

			expect( listRequests() ).toHaveLength( 1 );
		} );

		it( 'keeps the new account’s links when the old read finishes after a reconnect', async () => {
			let answerOldRead;
			apiFetch.mockImplementation( ( { path } ) =>
				path === listPath
					? new Promise( resolve => {
							answerOldRead = resolve;
						} )
					: Promise.resolve( { connected: true, environment: 'sandbox' } )
			);
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await waitFor( () => expect( listRequests() ).toHaveLength( 1 ) );

			mockLinks( [ resource( 'PLB-Z9', 'Bagel' ) ] );
			await act( async () => broadcastConnectionChange( true ) );
			await expect( screen.findByRole( 'button', { name: /Bagel/ } ) ).resolves.toBeInTheDocument();
			await act( async () =>
				answerOldRead( { resources: [ resource( 'PLB-A1', 'Croissant' ) ] } )
			);

			expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument();
			expect( listRequests() ).toHaveLength( 2 );
		} );

		it( 'drops a link deleted in one block from every block', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			render(
				<>
					<Edit attributes={ {} } setAttributes={ setAttributes } clientId="a" />
					<Edit attributes={ {} } setAttributes={ setAttributes } clientId="b" />
				</>
			);

			await waitFor( () =>
				expect( screen.getAllByRole( 'button', { name: /Croissant/ } ) ).toHaveLength( 2 )
			);
			await user.click(
				within( screen.getAllByLabelText( 'Options for Croissant' )[ 0 ] ).getByRole( 'menuitem', {
					name: 'Delete',
				} )
			);
			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			await user.click( within( dialog ).getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( within( dialog ).getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () =>
				expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument()
			);
			expect( screen.getAllByRole( 'button', { name: /Baguette/ } ) ).toHaveLength( 2 );
		} );

		it( 'drops a link deleted from another block’s toolbar from the list', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			render(
				<>
					<Edit
						attributes={ {
							isApiManaged: true,
							resourceId: 'PLB-A1',
							paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
						} }
						setAttributes={ setAttributes }
						clientId="a"
					/>
					<Edit attributes={ {} } setAttributes={ setAttributes } clientId="b" />
				</>
			);

			await expect(
				screen.findByRole( 'button', { name: /Croissant/ } )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByTestId( 'toolbar-Delete payment button' ) );
			await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( screen.getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () =>
				expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument()
			);
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toBeInTheDocument();
		} );

		const croissant = {
			isApiManaged: true,
			resourceId: 'PLB-A1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
			productName: 'Croissant',
			price: '12.00',
			currencyCode: 'USD',
		};

		/**
		 * Delete the block's link from the toolbar, then rerender the block with the
		 * setAttributes payload that turned off isApiManaged.
		 *
		 * @param {object}   user     - userEvent instance.
		 * @param {Function} rerender - The render result's rerender.
		 * @return {Promise<object>} The payload.
		 */
		const deleteFromToolbar = async ( user, rerender ) => {
			await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );
			await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( screen.getByRole( 'button', { name: 'Delete permanently' } ) );
			await waitFor( () =>
				expect( mockToast ).toHaveBeenCalledWith( 'success', 'Payment button deleted.' )
			);
			const reset = letGoCall();
			rerender(
				<Edit
					attributes={ { ...croissant, ...reset } }
					setAttributes={ setAttributes }
					clientId="a"
					isSelected
				/>
			);
			return reset;
		};

		it( 'goes back to the list of the other links after a delete', async () => {
			const user = userEvent.setup();
			mockLinks(
				[ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ],
				croissant
			);
			const { rerender } = render(
				<Edit attributes={ croissant } setAttributes={ setAttributes } clientId="a" isSelected />
			);

			await deleteFromToolbar( user, rerender );

			await expect(
				screen.findByRole( 'button', { name: 'Create new' } )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument();
		} );

		it( 'opens the empty form after deleting the last link', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], croissant );
			const { rerender } = render(
				<Edit attributes={ croissant } setAttributes={ setAttributes } clientId="a" isSelected />
			);

			await deleteFromToolbar( user, rerender );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toHaveValue( '' );
			expect( screen.getByLabelText( 'Price' ) ).toHaveValue( null );
			expect( screen.getByLabelText( 'Product Name' ) ).toBeEnabled();
		} );

		it( 'skips the block quietly on the next save after a delete', async () => {
			const user = userEvent.setup();
			forgetSyncedRequests();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ], croissant );
			const { rerender } = render(
				<Edit attributes={ croissant } setAttributes={ setAttributes } clientId="a" isSelected />
			);
			const reportHeldBack = jest.fn();

			const reset = await deleteFromToolbar( user, rerender );
			const request = await saveBlock( 'a', { ...croissant, ...reset }, reportHeldBack );

			expect( reportHeldBack ).not.toHaveBeenCalled();
			expect( request ).not.toHaveBeenCalled();
		} );

		it( 'drops a link from the list when another block finds it deleted at PayPal', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path === listPath ) {
					return Promise.resolve( {
						resources: [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ],
					} );
				}
				if ( path.endsWith( '/buttons/PLB-A1' ) ) {
					return Promise.reject( { code: 'paypal_api_resource_not_found', data: { status: 404 } } );
				}
				return Promise.resolve( { connected: true, environment: 'sandbox' } );
			} );

			render(
				<>
					<Edit
						attributes={ {
							isApiManaged: true,
							resourceId: 'PLB-A1',
							paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
						} }
						setAttributes={ setAttributes }
						clientId="a"
					/>
					<Edit attributes={ {} } setAttributes={ setAttributes } clientId="b" />
				</>
			);

			await expect(
				screen.findByText( /This payment button was deleted from PayPal/ )
			).resolves.toBeInTheDocument();
			await expect(
				screen.findByRole( 'button', { name: /Baguette/ } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument();
		} );

		// PayPal lists newest first, so the new link goes to the top.
		it( 'lists a link another block just created first', async () => {
			forgetSyncedRequests();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await expect(
				screen.findByRole( 'button', { name: /Croissant/ } )
			).resolves.toBeInTheDocument();

			await saveNewLink( resource( 'PLB-N1', 'Scone' ) );

			expect( screen.getByText( 'Or reuse an existing button (2)' ) ).toBeInTheDocument();
			expect( screen.getAllByRole( 'button', { name: /Scone|Croissant/ } )[ 0 ] ).toHaveTextContent(
				'Scone'
			);
		} );

		it( 'keeps a form open when another block creates the first link', async () => {
			forgetSyncedRequests();
			mockLinks( [] );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } isSelected /> );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			await saveNewLink( resource( 'PLB-N1', 'Scone' ) );

			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'New payment button' } ) ).toBeInTheDocument();
		} );

		it( 'is not offered to a block that already has a product typed in', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			render( <Edit attributes={ { productName: 'Draft' } } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Create new' } ) ).not.toBeInTheDocument();
			expect( apiFetch.mock.calls.some( ( [ { path } ] ) => path === listPath ) ).toBe( false );
		} );

		it( 'is not offered to a block that already has a link', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			renderForm( {
				isApiManaged: true,
				resourceId: 'PLB-A1',
				paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
			} );

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Create new' } ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Per-variant pricing', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		/**
		 * Build a variants structure with one primary option group.
		 *
		 * The group is primary, so PayPal takes the amounts from the options rather
		 * than from the product.
		 *
		 * @param {Array} prices - One price per option; '' means unpriced.
		 * @return {object} Variants structure.
		 */
		const variantsWithPrices = prices => ( {
			dimensions: [
				{
					_key: 'grp-1',
					name: 'Size',
					primary: true,
					options: prices.map( ( value, i ) => ( {
						_key: `opt-${ i }`,
						label: `Option ${ i + 1 }`,
						unit_amount: { currency_code: 'USD', value },
					} ) ),
				},
			],
		} );

		// The variant builder gives every option in the primary group its own
		// 'Price' control, so the product price is looked up inside Details.
		const details = () => within( panel( 'Details' ) );

		it( 'drops the price field and keeps the currency select', async () => {
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: variantsWithPrices( [ '10.00', '20.00' ] ),
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Currency' ) ).resolves.toBeInTheDocument();
			expect( details().queryByLabelText( 'Price' ) ).not.toBeInTheDocument();
		} );

		it( 'drops the price field before a single option price is typed', async () => {
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: variantsWithPrices( [ '', '' ] ),
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Currency' ) ).resolves.toBeInTheDocument();
			expect( details().queryByLabelText( 'Price' ) ).not.toBeInTheDocument();
		} );

		it( 'keeps the price field while no group is primary', async () => {
			const variants = variantsWithPrices( [ '', '' ] );
			variants.dimensions[ 0 ].primary = false;

			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants,
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Currency' ) ).resolves.toBeInTheDocument();
			expect( details().getByLabelText( 'Price' ) ).toBeInTheDocument();
		} );

		it( 'ignores a price left behind from before the options were priced', async () => {
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						// Invalid, and now unreachable - it must not hold the payment back.
						price: '0',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: variantsWithPrices( [ '10.00', '20.00' ] ),
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		} );

		it( 'holds the payment back on the options once their prices are cleared', async () => {
			const attributes = {
				productName: 'Test Widget',
				price: '0',
				currencyCode: 'USD',
				variantsEnabled: true,
				variants: variantsWithPrices( [ '10.00', '20.00' ] ),
			};

			const { rerender } = render(
				<Edit attributes={ attributes } setAttributes={ setAttributes } />
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			rerender(
				<Edit
					attributes={ { ...attributes, variants: variantsWithPrices( [ '', '' ] ) } }
					setAttributes={ setAttributes }
				/>
			);

			// Pricing stays on, so the product price field stays away and the options
			// themselves carry the error rather than handing it back to a hidden field.
			expect( details().queryByLabelText( 'Price' ) ).not.toBeInTheDocument();
			expect( screen.getAllByText( 'Price is required.' ) ).toHaveLength( 2 );
		} );

		it( 'prices the first group and only the first group', async () => {
			const user = userEvent.setup();

			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'EUR',
						variantsEnabled: true,
						variants: {
							dimensions: [
								{
									_key: 'g1',
									name: 'Color',
									primary: false,
									options: [ { _key: 'o1', label: 'Black' } ],
								},
								{
									_key: 'g2',
									name: 'Size',
									primary: false,
									options: [ { _key: 'o2', label: 'Small' } ],
								},
							],
						},
					} }
					setAttributes={ setAttributes }
				/>
			);

			await user.click( await screen.findByLabelText( 'Add price per variant' ) );

			const { dimensions } = setAttributes.mock.lastCall[ 0 ].variants;
			expect( dimensions.map( dim => dim.primary ) ).toEqual( [ true, false ] );
			expect( dimensions[ 0 ].options[ 0 ].unit_amount.currency_code ).toBe( 'EUR' );
			expect( dimensions[ 1 ].options[ 0 ] ).not.toHaveProperty( 'unit_amount' );
		} );

		it( 'takes the option prices away when pricing is turned off', async () => {
			const user = userEvent.setup();

			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: variantsWithPrices( [ '10.00', '20.00' ] ),
					} }
					setAttributes={ setAttributes }
				/>
			);

			await user.click( await screen.findByLabelText( 'Add price per variant' ) );

			const [ dimension ] = setAttributes.mock.lastCall[ 0 ].variants.dimensions;
			expect( dimension.primary ).toBe( false );
			expect( dimension.options.every( opt => ! opt.unit_amount ) ).toBe( true );
			// Turning pricing off drops the prices only - labels and keys stay.
			expect( dimension.options.map( opt => opt.label ) ).toEqual( [ 'Option 1', 'Option 2' ] );
			expect( dimension.options.map( opt => opt._key ) ).toEqual( [ 'opt-0', 'opt-1' ] );
		} );

		// A payment created outside the block can price a later group; moving it to the
		// first would drop those prices on the next save.
		it( 'leaves a payment that prices a later group alone', async () => {
			const user = userEvent.setup();
			const priced = variantsWithPrices( [ '10.00', '20.00' ] ).dimensions[ 0 ];

			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: {
							dimensions: [
								{ _key: 'grp-0', name: 'Color', primary: false, options: [ { label: 'Black' } ] },
								{ ...priced, _key: 'grp-2' },
							],
						},
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect(
				screen.findByText( 'Images and prices are set on variant 2.' )
			).resolves.toBeInTheDocument();
			expect( screen.getByLabelText( 'Add price per variant' ) ).toBeChecked();

			// Turning pricing off drops the prices from the group that has them, not from
			// the one a new button would have used.
			await user.click( screen.getByLabelText( 'Add price per variant' ) );

			const { dimensions } = setAttributes.mock.lastCall[ 0 ].variants;
			expect( dimensions.some( dim => dim.primary ) ).toBe( false );
			expect( dimensions[ 1 ].options.every( opt => ! opt.unit_amount ) ).toBe( true );
		} );

		it( 'gives every option row a key when the payment carries none', async () => {
			// The resource-sync diff compares variants with _key stripped, so a block
			// that already agrees with the payment on content keeps its _key-less
			// options and never goes through the backfill.
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: {
							dimensions: [
								{
									_key: 'grp-1',
									name: 'Size',
									primary: false,
									options: [ { label: 'Small' }, { label: 'Large' } ],
								},
							],
						},
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Option 1' ) ).resolves.toHaveValue( 'Small' );
			expect( screen.getByLabelText( 'Option 2' ) ).toHaveValue( 'Large' );
		} );
	} );

	describe( 'Product option errors', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		/**
		 * Build an option group, shaped like the empty one enabling the panel seeds.
		 *
		 * @param {string} key       - Stable group key.
		 * @param {object} overrides - Fields to replace on the group.
		 * @return {object} Option group.
		 */
		const group = ( key, overrides = {} ) => ( {
			_key: key,
			name: '',
			primary: false,
			options: [ { _key: `${ key }-o1`, label: '' } ],
			...overrides,
		} );

		/**
		 * Render the form with the given option groups.
		 *
		 * @param {Array} dimensions - Option groups.
		 * @return {object} Testing Library render result.
		 */
		const renderWith = ( dimensions = [ group( 'g1' ) ] ) =>
			render(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: { dimensions },
					} }
					setAttributes={ setAttributes }
				/>
			);

		/**
		 * One variant's name control. They all share a label, so they go by position.
		 *
		 * @param {number} index - Zero-based variant index.
		 * @return {Element} That variant's name control.
		 */
		const variantControl = index => screen.getAllByTestId( 'control-Variant name' )[ index ];

		/**
		 * Open a saved button's edit form with the given option groups.
		 *
		 * @param {object} user       - userEvent instance.
		 * @param {Array}  dimensions - Option groups.
		 */
		const openSavedWith = async ( user, dimensions ) => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.resolve( { id: 'PLB-OPT1', line_items: [ {} ] } );
			} );

			render(
				<Edit
					attributes={ {
						isApiManaged: true,
						resourceId: 'PLB-OPT1',
						paymentLink: 'https://www.paypal.com/ncp/payment/PLB-OPT1',
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: { dimensions },
					} }
					setAttributes={ setAttributes }
				/>
			);
			await openSavedForm();
		};

		/**
		 * The Product Options panel.
		 *
		 * @return {Element} The panel element.
		 */
		const optionsPanel = () =>
			screen
				.getAllByTestId( 'panel-body' )
				.find( body => body.getAttribute( 'data-title' ) === 'Product Options' );

		// A saved button opens with the panel closed, and a closed panel renders no
		// children - so a group that was already invalid when it was saved says nothing.
		it( 'opens the panel on a saved button whose options need fixing', async () => {
			const user = userEvent.setup();
			await openSavedWith( user, [ group( 'g1' ) ] );

			expect( optionsPanel() ).toHaveAttribute( 'data-initial-open', 'true' );
			expect(
				within( variantControl( 0 ) ).getByText( 'Variant name is required.' )
			).toBeVisible();
		} );

		it( 'leaves the panel closed on a saved button whose options are fine', async () => {
			const user = userEvent.setup();
			await openSavedWith( user, [
				group( 'g1', { name: 'Size', options: [ { _key: 'g1-o1', label: 'Small' } ] } ),
			] );

			expect( optionsPanel() ).toHaveAttribute( 'data-initial-open', 'false' );
		} );

		// Save stays disabled while names repeat, so this starts from a saved button that already holds them.
		it( 'opens the form on a saved button with repeated names, flagging each one', async () => {
			const product = {
				productName: 'Test Widget',
				price: '29.99',
				currencyCode: 'USD',
				paymentLink: 'https://www.paypal.com/ncp/payment/PLB-OPT1',
				variantsEnabled: true,
				variants: {
					dimensions: [
						{ name: 'Shirt', options: [ { label: 'Red' }, { label: 'Red' } ] },
						{ name: 'Shirt', options: [ { label: 'Blue' } ] },
					],
				},
			};
			apiFetch.mockImplementation( ( { path } ) =>
				path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.resolve( { attributes: product } )
			);

			render(
				<Edit
					attributes={ { isApiManaged: true, resourceId: 'PLB-OPT1', ...product } }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( optionsPanel() ).toHaveAttribute( 'data-initial-open', 'true' );
			[ variantControl( 0 ), variantControl( 1 ) ].forEach( field =>
				expect( within( field ).getByText( 'That variant name is already in use.' ) ).toBeVisible()
			);
			[
				screen.getAllByTestId( 'control-Option 1' )[ 0 ],
				screen.getByTestId( 'control-Option 2' ),
			].forEach( field =>
				expect( within( field ).getByText( 'That option name is already in use.' ) ).toBeVisible()
			);
			expect( screen.getByRole( 'button', { name: 'Save payment button' } ) ).toBeDisabled();
		} );

		// The design labels every variant the same, so the number only exists for screen
		// readers - without it two name fields on one panel are indistinguishable.
		it( 'labels every variant the same on screen and numbers them for screen readers', async () => {
			renderWith( [ group( 'g1' ), group( 'g2' ) ] );

			await expect( screen.findAllByText( 'Variant name' ) ).resolves.toHaveLength( 2 );
			expect( screen.getByRole( 'textbox', { name: 'Variant name 1' } ) ).toBeInTheDocument();
			expect( screen.getByRole( 'textbox', { name: 'Variant name 2' } ) ).toBeInTheDocument();
		} );

		it( 'holds its tongue until the merchant leaves the field', async () => {
			renderWith();

			await expect(
				screen.findByRole( 'textbox', { name: 'Variant name 1' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( 'Variant name is required.' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Option name is required.' ) ).not.toBeInTheDocument();
		} );

		it( 'puts the error inside the control that caused it', async () => {
			const user = userEvent.setup();
			renderWith();

			await visit( user, await screen.findByRole( 'textbox', { name: 'Variant name 1' } ) );

			expect(
				within( variantControl( 0 ) ).getByText( 'Variant name is required.' )
			).toBeInTheDocument();
			expect( variantControl( 0 ) ).toHaveClass( 'jetpack-paypal-payment-buttons__has-error' );
			// Leaving the group name says nothing about the option below it.
			expect( screen.queryByText( 'Option name is required.' ) ).not.toBeInTheDocument();
			expect( screen.getByTestId( 'control-Option 1' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);

			await visit( user, screen.getByRole( 'textbox', { name: 'Option 1' } ) );

			expect( control( 'Option 1' ).getByText( 'Option name is required.' ) ).toBeInTheDocument();
		} );

		it( 'clears the error once the field is filled', async () => {
			const user = userEvent.setup();
			const { rerender } = renderWith();

			await visit( user, await screen.findByRole( 'textbox', { name: 'Variant name 1' } ) );
			expect( screen.getByText( 'Variant name is required.' ) ).toBeInTheDocument();

			rerender(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						variantsEnabled: true,
						variants: { dimensions: [ group( 'g1', { name: 'Size' } ) ] },
					} }
					setAttributes={ setAttributes }
				/>
			);

			expect( screen.queryByText( 'Variant name is required.' ) ).not.toBeInTheDocument();
		} );

		it( 'keeps one group quiet while the merchant works in another', async () => {
			const user = userEvent.setup();
			renderWith( [ group( 'g1' ), group( 'g2' ) ] );

			await visit( user, await screen.findByRole( 'textbox', { name: 'Variant name 2' } ) );

			expect(
				within( variantControl( 1 ) ).getByText( 'Variant name is required.' )
			).toBeInTheDocument();
			expect(
				within( variantControl( 0 ) ).queryByText( 'Variant name is required.' )
			).not.toBeInTheDocument();
		} );

		it( 'reports an unpriced option without waiting for a visit', async () => {
			renderWith( [
				group( 'g1', {
					name: 'Size',
					primary: true,
					options: [
						{ _key: 'o1', label: 'Small', unit_amount: { currency_code: 'USD', value: '10.00' } },
						{ _key: 'o2', label: 'Large', unit_amount: { currency_code: 'USD', value: '' } },
					],
				} ),
			] );

			// Turning pricing on is the interaction, so an option with no price says so
			// rather than waiting for a blur on a field nobody has reached.
			await expect( screen.findAllByLabelText( 'Price' ) ).resolves.toHaveLength( 2 );

			// Every option renders its own control labelled 'Price', so the message has to
			// be checked against the one that is missing a price rather than the panel.
			const [ priced, unpriced ] = screen.getAllByTestId( 'control-Price' );
			expect( within( unpriced ).getByText( 'Price is required.' ) ).toBeInTheDocument();
			expect( unpriced ).toHaveClass( 'jetpack-paypal-payment-buttons__has-error' );
			expect( within( priced ).queryByText( 'Price is required.' ) ).not.toBeInTheDocument();
		} );

		// The option groups are the second path into the same failure, and they enumerate
		// differently: validateVariants returns errors shaped by the data. So put the block
		// in a state, ask the validator what it reports, and require all of it on screen.
		describe( 'Every option group error reaches the merchant', () => {
			// Between them these trip every branch validateVariants has, and no message
			// repeats within one of them.
			const fixtures = [
				// A priced group with nothing in it, and no name either.
				[ { _key: 'g1', name: '', primary: true, options: [] } ],
				// A priced group whose one option is missing both its name and its price.
				[
					{
						_key: 'g2',
						name: 'Size',
						primary: true,
						options: [
							{ _key: 'g2-o1', label: '', unit_amount: { currency_code: 'USD', value: '' } },
						],
					},
				],
			];

			/**
			 * What validateVariants reports for one fixture.
			 *
			 * @param {Array} dimensions - The option groups.
			 * @return {Array} Errors as { group, option, field, message }.
			 */
			const errorsFor = dimensions => validateVariants( true, { dimensions }, 'USD' );

			// Against the exported list, not a copy kept here - so a new kind of option
			// group error fails until a fixture reaches it and the loop below renders it.
			it( 'trips every kind of option group error between them', () => {
				const fields = fixtures.flatMap( errorsFor ).map( error => error.field );

				expect( [ ...new Set( fields ) ].sort() ).toEqual(
					Object.values( VARIANT_ERROR_FIELDS ).sort()
				);
			} );

			it.each( fixtures.map( ( dimensions, i ) => [ i, dimensions ] ) )(
				'shows every error the group in state %i is carrying',
				async ( _index, dimensions ) => {
					const user = userEvent.setup();
					const errors = errorsFor( dimensions );
					expect( errors.length ).toBeGreaterThan( 0 );

					// A saved button, so showAll is on - which is the only way a group with
					// no options reaches the merchant in the first place.
					await openSavedWith( user, dimensions );

					const opened = optionsPanel();
					errors.forEach( ( { message } ) => {
						expect( within( opened ).getByText( message ) ).toBeVisible();
					} );
				}
			);
		} );
	} );

	describe( 'Shared payment resource', () => {
		const attributes = {
			isApiManaged: true,
			resourceId: 'PLB-SHARED1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-SHARED1',
			productName: 'original',
			price: '9.99',
			currencyCode: 'USD',
		};
		const resourcePath = '/wpcom/v2/paypal/buttons/PLB-SHARED1';

		/**
		 * Answer the connection check as connected and the payment read with the given attributes.
		 *
		 * @param {object} resourceAttributes - Block-shaped attributes the server maps from the payment.
		 */
		function mockResource( resourceAttributes ) {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === resourcePath ) {
					return Promise.resolve( {
						id: 'PLB-SHARED1',
						embeds: 0,
						attributes: resourceAttributes,
					} );
				}
				return Promise.resolve( {} );
			} );
		}

		/**
		 * Run one save over the rendered block.
		 *
		 * @param {Function} respond - Answers each request; defaults to an empty response.
		 * @return {Promise<object>} deps plus the recorded calls.
		 */
		async function saveTheBlock( respond ) {
			const requests = [];
			const deps = {
				requests,
				request: jest.fn( options => {
					requests.push( options );
					return respond ? respond( options ) : Promise.resolve( {} );
				} ),
				updateBlockAttributes: jest.fn(),
				reportError: jest.fn(),
				reportHeldBack: jest.fn(),
			};
			await syncBlocksBeforeSave( [ { clientId: 'a', attributes } ], deps );

			return deps;
		}

		beforeEach( () => {
			mockMarkNotPersistent.mockClear();
			forgetSyncedRequests();
		} );

		it( 'corrects a stale copy from the payment PayPal holds, as a change to save', async () => {
			mockResource( { ...attributes, productName: 'duplicate', price: '49.00' } );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith( { productName: 'duplicate', price: '49.00' } )
			);
			expect( mockMarkNotPersistent ).not.toHaveBeenCalled();
		} );

		// The stacked preview boots from this URL until the block has a scriptSrc.
		it( 'passes the read SDK URL to the preview', async () => {
			const sdkUrl = 'https://www.sandbox.paypal.com/sdk/js?client-id=abc&currency=USD';
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.resolve(
					path === resourcePath ? { id: 'PLB-SHARED1', attributes, sdk_url: sdkUrl } : {}
				);
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			await waitFor( () =>
				expect( screen.getByTestId( 'paypal-button-preview' ) ).toHaveAttribute(
					'data-sdk-url',
					sdkUrl
				)
			);
		} );

		/**
		 * Answer the connection check as connected and leave the payment read for the test to settle.
		 *
		 * @return {Function} Settles the read with the given response.
		 */
		function deferResource() {
			let settle;
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === resourcePath ) {
					return new Promise( resolve => {
						settle = resolve;
					} );
				}

				return Promise.resolve( {} );
			} );

			return response => act( async () => settle( response ) );
		}

		it( 'keeps a price typed while the read was in flight, and still takes PayPal’s other fields', async () => {
			const settleRead = deferResource();

			const { rerender } = render(
				<Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" />
			);
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			rerender(
				<Edit
					attributes={ { ...attributes, price: '1.50' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await settleRead( {
				id: 'PLB-SHARED1',
				attributes: { ...attributes, price: '7.55', productName: 'duplicate' },
			} );

			// Just the name; the merchant keeps the price they typed.
			expect( setAttributes ).toHaveBeenCalledWith( { productName: 'duplicate' } );
		} );

		// A re-render rebuilds the variants object, so the comparison has to be by value.
		it( 'takes PayPal’s variants when a re-render rebuilt the block’s own copy unchanged', async () => {
			const settleRead = deferResource();
			const empty = { dimensions: [] };
			const withEmpty = { ...attributes, variantsEnabled: true, variants: empty };

			const { rerender } = render(
				<Edit attributes={ withEmpty } setAttributes={ setAttributes } clientId="a" />
			);
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			// Same contents, new object — what a re-render produces.
			rerender(
				<Edit
					attributes={ { ...withEmpty, variants: { dimensions: [] } } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			const stored = {
				dimensions: [
					{
						name: 'Size',
						primary: true,
						options: [ { label: 'S', unit_amount: { currency_code: 'USD', value: '9.99' } } ],
					},
				],
			};
			await settleRead( { id: 'PLB-SHARED1', attributes: { ...withEmpty, variants: stored } } );

			// normalizeResourceVariants() adds a _key per row, so check fields rather than the whole object.
			const [ [ applied ] ] = setAttributes.mock.calls;
			expect( applied.variants.dimensions[ 0 ].name ).toBe( 'Size' );
			expect( applied.variants.dimensions[ 0 ].options[ 0 ].unit_amount.value ).toBe( '9.99' );
		} );

		it( 'keeps customer notes edited while the read was in flight', async () => {
			const settleRead = deferResource();
			const withNotes = { ...attributes, customerNotes: [ { label: 'Gift', required: false } ] };

			const { rerender } = render(
				<Edit attributes={ withNotes } setAttributes={ setAttributes } clientId="a" />
			);
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			rerender(
				<Edit
					attributes={ { ...withNotes, customerNotes: [ { label: 'Delivery', required: true } ] } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await settleRead( {
				id: 'PLB-SHARED1',
				attributes: { ...withNotes, customerNotes: [ { label: 'Stored', required: false } ] },
			} );

			expect( setAttributes ).not.toHaveBeenCalledWith(
				expect.objectContaining( { customerNotes: [ { label: 'Stored', required: false } ] } )
			);
		} );

		it( 'leaves a block alone when it already matches the payment', async () => {
			mockResource( { ...attributes } );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);
			expect( setAttributes ).not.toHaveBeenCalled();
			expect( mockMarkNotPersistent ).not.toHaveBeenCalled();
		} );

		it( 'keeps a payment deleted on PayPal for the save-time recovery path', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.reject( { code: 'paypal_api_resource_not_found', data: { status: 404 } } );
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);
			expect( setAttributes ).not.toHaveBeenCalled();
			await openSavedForm();
			// A 404 on the read leaves the payment alone: no error, just the
			// warning that the link is gone.
			expect(
				screen.queryAllByTestId( 'notice' ).map( n => n.getAttribute( 'data-status' ) )
			).toEqual( [ 'warning' ] );
			// The shared-link line is inspector text, not a notice.
			expect(
				screen.getByText( 'Changes made will apply to every block using this payment button.' )
			).toHaveClass( 'jetpack-paypal-payment-buttons__shared-link-note' );
		} );

		it( 'tells the merchant when the read fails for any reason but a deleted payment', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.reject( {
					code: 'paypal_api_error',
					message: 'PayPal authentication failed (HTTP 401): Client Authentication failed',
					data: { status: 401 },
				} );
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			const notice = await screen.findByText(
				'This payment button could not be loaded from PayPal: PayPal authentication failed (HTTP 401): Client Authentication failed Changes to it will not be saved until it loads. Reload the post to try again.'
			);
			expect( notice ).toHaveAttribute( 'data-status', 'error' );
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		it( 'does not read the payment while PayPal is disconnected', async () => {
			apiFetch.mockResolvedValue( { connected: false, environment: 'sandbox' } );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			expect( apiFetch ).not.toHaveBeenCalledWith(
				expect.objectContaining( { path: resourcePath } )
			);
		} );

		// The line warns about what an edit will reach, so it belongs to the form.
		it( 'keeps the shared-link warning on the form of a saved link', async () => {
			const sharedNote = 'Changes made will apply to every block using this payment button.';
			mockResource( { ...attributes } );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( sharedNote ) ).not.toBeInTheDocument();

			await openSavedForm();

			await expect( screen.findByText( sharedNote ) ).resolves.toBeInTheDocument();
		} );

		it( 'stays quiet on a block whose payment link is gone', async () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );

			render(
				<Edit
					attributes={ { ...attributes, paymentLink: '' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			// No link means the create form, which must not claim a shared one.
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect(
				screen.queryByText( 'Changes made will apply to every block using this payment button.' )
			).not.toBeInTheDocument();
		} );

		// Only these tests run the real read and the real save together.
		const unread = 'Its current settings have not loaded yet. Reload the post and try again.';

		it( 'writes the payment once the block has read it', async () => {
			mockResource( { ...attributes } );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			const { requests, reportHeldBack } = await saveTheBlock();

			expect( requests.map( r => [ r.method, r.path ] ) ).toEqual( [ [ 'PUT', resourcePath ] ] );
			expect( reportHeldBack ).not.toHaveBeenCalled();
		} );

		it( 'keeps the card revision when the save writes back the payment as read', async () => {
			mockResource( { ...attributes } );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			const { requests } = await saveTheBlock();

			expect( requests.map( r => r.method ) ).toEqual( [ 'PUT' ] );
			expect( getCardRevision( 'PLB-SHARED1' ) ).toBe( 0 );
		} );

		// A PUT replaces the payment outright, so a block still on its block.json defaults
		// would wipe the product id set at PayPal.
		it( 'holds back the save while the read is still running', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return new Promise( () => {} );
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			const { request, reportHeldBack } = await saveTheBlock();

			expect( request ).not.toHaveBeenCalled();
			expect( reportHeldBack ).toHaveBeenCalledWith(
				expect.objectContaining( { clientId: 'a' } ),
				unread
			);
		} );

		it( 'holds back the save when the read fails', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.reject( { message: 'PayPal is having a day.' } );
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			const { request, reportHeldBack } = await saveTheBlock();

			expect( request ).not.toHaveBeenCalled();
			expect( reportHeldBack ).toHaveBeenCalledWith(
				expect.objectContaining( { clientId: 'a' } ),
				unread
			);
		} );

		// A response with no attributes leaves the block on its own values, so the save waits.
		it( 'holds back the save when the read comes back empty', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.resolve( { id: 'PLB-SHARED1' } );
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			const { request, reportHeldBack } = await saveTheBlock();

			expect( request ).not.toHaveBeenCalled();
			expect( reportHeldBack ).toHaveBeenCalledWith(
				expect.objectContaining( { clientId: 'a' } ),
				unread
			);
		} );

		// A 404 counts as a read - PayPal already dropped the payment, so the save re-creates it.
		it( 're-creates a payment that has been deleted from PayPal', async () => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.reject( { code: 'paypal_api_resource_not_found', data: { status: 404 } } );
			} );

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);

			const { requests, updateBlockAttributes, reportHeldBack } = await saveTheBlock( options =>
				options.method === 'POST'
					? Promise.resolve( {
							id: 'PLB-NEW1',
							payment_link: 'https://www.paypal.com/ncp/payment/PLB-NEW1',
							attributes: {
								...attributes,
								resourceId: 'PLB-NEW1',
								paymentLink: 'https://www.paypal.com/ncp/payment/PLB-NEW1',
							},
						} )
					: Promise.reject( { code: 'paypal_api_resource_not_found', data: { status: 404 } } )
			);

			expect( requests.map( r => r.method ) ).toEqual( [ 'PUT', 'POST' ] );
			expect( updateBlockAttributes ).toHaveBeenCalledWith(
				'a',
				expect.objectContaining( {
					resourceId: 'PLB-NEW1',
					// The old link points at a payment PayPal dropped, so keeping it would
					// send every buyer to a not-found page.
					paymentLink: 'https://www.paypal.com/ncp/payment/PLB-NEW1',
				} )
			);
			expect( reportHeldBack ).not.toHaveBeenCalled();
		} );

		it( 'stays quiet on a block with no payment link yet', async () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );

			render(
				<Edit
					attributes={ { productName: 'Test Widget', price: '9.99', currencyCode: 'USD' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect(
				screen.queryByText( 'Changes made will apply to every block using this payment button.' )
			).not.toBeInTheDocument();
		} );
	} );

	describe( 'Tax', () => {
		const resourcePath = '/wpcom/v2/paypal/buttons/PLB-TAX1';
		const attributes = {
			isApiManaged: true,
			resourceId: 'PLB-TAX1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-TAX1',
			productName: 'Test Widget',
			price: '29.99',
			currencyCode: 'USD',
			taxEnabled: true,
			taxType: 'PERCENTAGE',
			taxValue: '8.25',
		};

		/**
		 * Mock the connection check and the pre-update read.
		 */
		function mockConnected() {
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === resourcePath && method === undefined ) {
					return Promise.resolve( { id: 'PLB-TAX1', line_items: [ {} ] } );
				}
				return Promise.resolve( {} );
			} );
		}

		/**
		 * Wait for the form, which renders once the connection check resolves.
		 */
		async function waitForForm() {
			await openSavedForm();
		}

		it( 'offers no tax name to fill in', async () => {
			mockConnected();

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitForForm();

			expect( screen.queryByLabelText( 'Tax name' ) ).not.toBeInTheDocument();
			expect( screen.getByLabelText( 'Tax rate' ) ).toBeInTheDocument();
		} );

		// The value field appears as soon as Add tax is on, so the error shows without a blur.
		it.each( [
			[ 'an empty rate', { taxValue: '' } ],
			[ 'a flat amount and an empty value', { taxType: 'FLAT', taxValue: '' } ],
			[ 'an empty type and value', { taxType: '', taxValue: '' } ],
		] )( 'refuses to save tax with %s', async ( _label, overrides ) => {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Tax rate' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'true' );
		} );

		// PayPal takes a 0 rate, saves it and reads it back. To drop tax, the merchant
		// turns the toggle off.
		it.each( [
			[ 'a rate of zero', { taxType: 'PERCENTAGE', taxValue: '0' } ],
			[ 'a flat amount of zero', { taxType: 'FLAT', taxValue: '0' } ],
		] )( 'saves tax with %s', async ( _label, overrides ) => {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.getByLabelText( 'Tax rate' ) ).toHaveValue( 0 );
			expect( screen.getByTestId( 'control-Tax rate' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		it( 'turns tax collection on', async () => {
			const user = userEvent.setup();
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxEnabled: false } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();
			await user.click( screen.getByLabelText( 'Add tax' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { taxEnabled: true } );
		} );

		// The Tax type menu shows a mode while taxType holds PayPal's value. Going back to a
		// specific rate picks PERCENTAGE, and going to profile clears the rate so the next
		// read-back agrees with the payment.
		it.each( [
			[ 'profile', 'PERCENTAGE', { taxType: 'PREFERENCE', taxValue: '' } ],
			[ 'specific', 'PREFERENCE', { taxType: 'PERCENTAGE' } ],
		] )( 'writes the PayPal tax type for the %s mode', async ( mode, from, written ) => {
			const user = userEvent.setup();
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxType: from, collectShippingAddress: true } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();
			await user.selectOptions( screen.getByLabelText( 'Tax type' ), mode );

			expect( setAttributes ).toHaveBeenCalledWith( written );
		} );

		// Clearing writes '' so the attribute stays set and the next mount reads it back empty.
		it( 'writes an empty string when the field is cleared', async () => {
			const user = userEvent.setup();
			mockConnected();

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitForForm();
			await user.clear( screen.getByLabelText( 'Tax rate' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { taxValue: '' } );
		} );

		/**
		 * Render the tax field in one attribute state and hand it back.
		 *
		 * @param {object} overrides - Attributes to merge over the tax fixture.
		 * @return {Promise<Element>} The tax value input.
		 */
		async function taxField( overrides ) {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			return screen.getByLabelText( 'Tax rate' );
		}

		// A percentage steps in hundredths whatever the currency. An amount is money, so
		// it follows the currency - JPY is whole numbers.
		it.each( [
			[ 'a percentage', { taxType: 'PERCENTAGE' }, '0.01' ],
			[ 'a flat amount', { taxType: 'FLAT' }, '0.01' ],
			[ 'a flat amount in JPY', { taxType: 'FLAT', currencyCode: 'JPY', price: '2000' }, '1' ],
		] )( 'steps the field for %s', async ( _label, overrides, step ) => {
			const field = await taxField( overrides );

			expect( field ).toHaveAttribute( 'step', step );
		} );

		// The spinner's ceiling. validatePercentage is what blocks the save.
		it( 'caps a percentage at 99.99', async () => {
			const field = await taxField( { taxType: 'PERCENTAGE' } );

			expect( field ).toHaveAttribute( 'max', '99.99' );
		} );

		it( 'refuses a flat amount with decimals in a whole-number currency', async () => {
			await taxField( { taxType: 'FLAT', currencyCode: 'JPY', price: '2000', taxValue: '1.50' } );

			expect(
				screen.getByText( 'Prices in JPY are whole numbers (e.g., "1500").' )
			).toBeInTheDocument();
		} );

		it( 'refuses a rate of 100% or more', async () => {
			await taxField( { taxType: 'PERCENTAGE', taxValue: '150' } );

			expect( screen.getByText( 'Rate must be less than 100%.' ) ).toBeInTheDocument();
		} );

		// $150 of tax is legal, so the percentage ceiling stays off a flat amount.
		it( 'puts no ceiling on a flat amount', async () => {
			const field = await taxField( { taxType: 'FLAT' } );

			expect( field ).not.toHaveAttribute( 'max' );
		} );

		it.each( [
			[ 'PERCENTAGE', 'FLAT' ],
			[ 'FLAT', 'PERCENTAGE' ],
		] )( 'clears the rate when the rate type goes %s -> %s', async ( from, to ) => {
			const user = userEvent.setup();
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxType: from } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();
			await user.selectOptions( screen.getByLabelText( 'Rate type' ), to );

			expect( setAttributes ).toHaveBeenCalledWith( { taxType: to, taxValue: '' } );
		} );

		it( 'shows a percent sign on a rate', async () => {
			mockConnected();

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitForForm();

			expect(
				within( screen.getByTestId( 'control-Tax rate' ) ).getByText( '%' )
			).toBeInTheDocument();
		} );

		it( 'shows the currency symbol on a flat amount', async () => {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxType: 'FLAT', currencyCode: 'EUR' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect(
				within( screen.getByTestId( 'control-Tax rate' ) ).getByText( '\u20AC' )
			).toBeInTheDocument();
		} );

		it( 'writes the tax rate', async () => {
			const user = userEvent.setup();
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxValue: '' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();
			await user.type( screen.getByLabelText( 'Tax rate' ), '8' );

			expect( setAttributes ).toHaveBeenCalledWith( { taxValue: '8' } );
		} );

		it.each( [
			[ 'a rate', { taxType: 'PERCENTAGE', taxValue: '8.25' } ],
			[ 'a flat amount', { taxType: 'FLAT', taxValue: '1.50' } ],
		] )( 'saves %s that is filled in', async ( _label, overrides ) => {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
			expect( screen.getByTestId( 'control-Tax rate' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'false' );
		} );

		// The rate lives in the merchant's PayPal profile, so the form links there.
		it( 'asks for no rate and links to the PayPal tax settings when PayPal keeps it', async () => {
			mockConnected();

			render(
				<Edit
					attributes={ {
						...attributes,
						taxType: 'PREFERENCE',
						taxValue: '',
						collectShippingAddress: true,
					} }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.queryByLabelText( 'Rate type' ) ).not.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Tax rate' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
			const link = screen.getByTestId( 'link' );

			expect( link ).toHaveAttribute(
				'href',
				'https://www.sandbox.paypal.com/cgi-bin/webscr?cmd=_profile-sales-tax'
			);
			// The post may be unsaved, so the link opens a new tab.
			expect( link ).toHaveAttribute( 'target', '_blank' );
		} );

		it.each( [
			[ 'production', 'production' ],
			[ 'an unknown environment', undefined ],
		] )( 'sends %s to the production tax settings', async ( _label, environment ) => {
			apiFetch.mockResolvedValue( { connected: true, environment } );

			render(
				<Edit
					attributes={ {
						...attributes,
						taxType: 'PREFERENCE',
						taxValue: '',
						collectShippingAddress: true,
					} }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.getByTestId( 'link' ) ).toHaveAttribute(
				'href',
				'https://www.paypal.com/cgi-bin/webscr?cmd=_profile-sales-tax'
			);
		} );

		it( 'puts the field and menu classes on both tax selects', async () => {
			mockConnected();

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitForForm();

			// editor.scss styles the input through __field and the menu through __select-menu.
			[ 'control-Tax type', 'control-Rate type', 'control-Tax rate' ].forEach( testId =>
				expect( screen.getByTestId( testId ) ).toHaveClass(
					'jetpack-paypal-payment-buttons__field'
				)
			);
			expect( screen.getByTestId( 'control-Tax type' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__select-menu'
			);
			expect( screen.getByTestId( 'control-Rate type' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__select-menu'
			);
		} );

		// CustomSelectControl reads `name`, so an option built with `label` renders blank.
		it( 'shows the option labels in both tax selects', async () => {
			mockConnected();

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitForForm();
			const typeOptions = within( screen.getByTestId( 'control-Tax type' ) ).getAllByRole(
				'option'
			);
			const rateOptions = within( screen.getByTestId( 'control-Rate type' ) ).getAllByRole(
				'option'
			);

			expect( typeOptions.map( o => o.textContent ) ).toEqual( [
				'Use tax from my PayPal settings',
				'Use a specific tax rate',
			] );
			expect( rateOptions.map( o => o.textContent ) ).toEqual( [ 'Percentage', 'Amount' ] );
		} );

		// data-value is what the block passed, ahead of the mock's fallback, so a raw
		// string shows up empty.
		it( 'passes each tax select the whole option object', async () => {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxType: 'FLAT' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.getByTestId( 'control-Tax type' ) ).toHaveAttribute(
				'data-value',
				'specific'
			);
			// FLAT is the second option, so only the real value produces it.
			expect( screen.getByTestId( 'control-Rate type' ) ).toHaveAttribute( 'data-value', 'FLAT' );
			expect( screen.getByLabelText( 'Rate type' ) ).toHaveValue( 'FLAT' );
		} );

		// The mapper stores whatever rate type PayPal sent, so the control falls back to
		// the first option.
		it( 'falls back to the first rate type for an unknown tax type', async () => {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, taxType: 'TIERED' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();

			expect( screen.getByTestId( 'control-Rate type' ) ).toHaveAttribute(
				'data-value',
				'PERCENTAGE'
			);
		} );

		it( 'renders the tax profile hint beside the select', async () => {
			mockConnected();

			render(
				<Edit
					attributes={ {
						...attributes,
						taxType: 'PREFERENCE',
						taxValue: '',
						collectShippingAddress: true,
					} }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await waitForForm();
			const hint = fieldHint();

			expect( hint ).toContainElement( screen.getByTestId( 'link' ) );
			// The class moves the select's bottom margin to the hint.
			expect( screen.getByTestId( 'control-Tax type' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-hint'
			);
		} );

		it( 'hides the tax profile hint when a specific rate is set', async () => {
			mockConnected();

			render( <Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" /> );
			await waitForForm();

			expect( screen.queryByTestId( 'link' ) ).not.toBeInTheDocument();
			expect( screen.getByTestId( 'control-Tax type' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-hint'
			);
		} );
	} );

	describe( 'Handling fee', () => {
		const resourcePath = '/wpcom/v2/paypal/buttons/PLB-FEE1';
		const attributes = {
			isApiManaged: true,
			resourceId: 'PLB-FEE1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-FEE1',
			productName: 'Test Widget',
			price: '29.99',
			currencyCode: 'USD',
			handlingEnabled: true,
			handlingValue: '4.00',
		};

		/**
		 * Mock the connection check and the pre-update read.
		 */
		function mockConnected() {
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === resourcePath && method === undefined ) {
					return Promise.resolve( { id: 'PLB-FEE1', line_items: [ {} ] } );
				}
				return Promise.resolve( {} );
			} );
		}

		/**
		 * Render the editor with the handling-fee fixture, plus any overrides.
		 *
		 * @param {object} overrides - Attributes to merge over the fixture.
		 */
		async function renderFee( overrides = {} ) {
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await openSavedForm();
		}

		it( 'shows the toggle alone while the fee is off', async () => {
			await renderFee( { handlingEnabled: false, handlingValue: '' } );

			expect( screen.getByLabelText( 'Add handling fee' ) ).not.toBeChecked();
			expect( screen.queryByLabelText( 'Handling fee' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		// The amount field appears with the toggle, so the error shows without a blur.
		it( 'refuses to save a fee with no amount', async () => {
			await renderFee( { handlingValue: '' } );

			expect( screen.getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Handling fee' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'true' );
		} );

		// PayPal stores a 0 and reads it back. To drop the fee, the merchant turns the
		// toggle off.
		it( 'saves a fee of zero', async () => {
			await renderFee( { handlingValue: '0' } );

			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
			expect( screen.getByTestId( 'control-Handling fee' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'false' );
		} );

		it( 'turns the handling fee on', async () => {
			const user = userEvent.setup();
			await renderFee( { handlingEnabled: false, handlingValue: '' } );
			await user.click( screen.getByLabelText( 'Add handling fee' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { handlingEnabled: true } );
		} );

		it( 'writes the amount', async () => {
			const user = userEvent.setup();
			await renderFee( { handlingValue: '' } );
			await user.type( screen.getByLabelText( 'Handling fee' ), '4' );

			expect( setAttributes ).toHaveBeenCalledWith( { handlingValue: '4' } );
		} );

		it( 'writes an empty string when the field is cleared', async () => {
			const user = userEvent.setup();
			await renderFee();
			await user.clear( screen.getByLabelText( 'Handling fee' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { handlingValue: '' } );
		} );

		// A fee is money, so the step follows the currency - JPY is whole numbers.
		it.each( [
			[ 'USD', {}, '0.01' ],
			[ 'JPY', { currencyCode: 'JPY', price: '2000' }, '1' ],
		] )( 'steps the field for %s', async ( _label, overrides, step ) => {
			await renderFee( overrides );

			expect( screen.getByLabelText( 'Handling fee' ) ).toHaveAttribute( 'step', step );
		} );

		// A $150 handling fee is legal, so the percentage ceiling stays off this field.
		it( 'takes any fee from zero up', async () => {
			await renderFee();
			const field = screen.getByLabelText( 'Handling fee' );

			expect( field ).toHaveAttribute( 'min', '0' );
			expect( field ).not.toHaveAttribute( 'max' );
		} );

		it( 'refuses a decimal amount in a whole-number currency', async () => {
			await renderFee( { currencyCode: 'JPY', price: '2000', handlingValue: '1.50' } );

			expect(
				screen.getByText( 'Prices in JPY are whole numbers (e.g., "1500").' )
			).toBeInTheDocument();
		} );

		it( 'shows the currency symbol', async () => {
			await renderFee( { currencyCode: 'EUR' } );

			expect(
				within( screen.getByTestId( 'control-Handling fee' ) ).getByText( '€' )
			).toBeInTheDocument();
		} );
	} );

	describe( 'Shipping', () => {
		const resourcePath = '/wpcom/v2/paypal/buttons/PLB-SHIP1';
		const attributes = {
			isApiManaged: true,
			resourceId: 'PLB-SHIP1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-SHIP1',
			productName: 'Test Widget',
			price: '29.99',
			currencyCode: 'USD',
			shippingEnabled: true,
			shippingMode: 'FLAT',
			shippingValue: '5.00',
		};

		/**
		 * Mock the connection check and the block's mount read.
		 *
		 * @param {string} environment - The environment the connection reports.
		 */
		function mockConnected( environment = 'sandbox' ) {
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment } );
				}
				if ( path === resourcePath && method === undefined ) {
					return Promise.resolve( { id: 'PLB-SHIP1', line_items: [ {} ] } );
				}
				return Promise.resolve( {} );
			} );
		}

		/**
		 * Render the editor with the shipping fixture, plus any overrides.
		 *
		 * @param {object} overrides   - Attributes to merge over the fixture.
		 * @param {string} environment - The environment the connection reports.
		 */
		async function renderShipping( overrides = {}, environment = 'sandbox' ) {
			mockConnected( environment );

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await openSavedForm();
		}

		it( 'shows the address and fees toggles alone while shipping fees are off', async () => {
			await renderShipping( { shippingEnabled: false, shippingValue: '' } );

			expect( screen.getByLabelText( 'Shipping fees' ) ).not.toBeChecked();
			expect(
				screen.getByText( 'Set the shipping fee, including free shipping' )
			).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Shipping fee' ) ).not.toBeInTheDocument();

			const toggle = screen.getByLabelText( 'Shipping address' );

			expect( toggle ).not.toBeChecked();
			expect( toggle ).toBeEnabled();
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		// The ToggleControl mock renders a checkbox.
		it( 'puts the address toggle above the fees toggle, with shipping fees off', async () => {
			await renderShipping( { shippingEnabled: false } );

			const toggles = within( panel( 'Checkout Options' ) ).getAllByRole( 'checkbox' );

			expect( toggles.map( toggle => toggle.labels[ 0 ].textContent ) ).toEqual( [
				'Add customer note',
				'Let customers set quantity',
				'Add tax',
				'Shipping address',
				'Shipping fees',
				'Add handling fee',
				'Add discount',
			] );
		} );

		it.each( [
			[ 'PROFILE', 'Use shipping from my PayPal settings' ],
			[ 'FREE', 'Free shipping' ],
		] )( 'asks for no amount in %s mode', async ( shippingMode, label ) => {
			await renderShipping( { shippingMode, shippingValue: '', collectShippingAddress: true } );

			// PROFILE is the first option, so the mock's fallback reaches it too -
			// data-value is what tells a real value from that fallback.
			expect( screen.getByTestId( 'control-Shipping fee' ) ).toHaveAttribute(
				'data-value',
				shippingMode
			);
			expect( screen.getByLabelText( 'Shipping fee' ) ).toHaveValue( shippingMode );
			expect( screen.getByRole( 'option', { name: label } ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Enter shipping fee' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		it( 'links to PayPal in profile mode', async () => {
			await renderShipping( {
				shippingMode: 'PROFILE',
				shippingValue: '',
				collectShippingAddress: true,
			} );

			expect(
				screen.getByRole( 'link', { name: 'Set up or manage shipping settings' } )
			).toHaveAttribute(
				'href',
				'https://www.sandbox.paypal.com/cgi-bin/customerprofileweb?cmd=_profile-shipping'
			);
		} );

		it.each( [ 'QUANTITY', 'FLAT', 'FREE' ] )(
			'hides the shipping settings link in %s mode',
			async shippingMode => {
				await renderShipping( { shippingMode } );

				expect(
					screen.queryByRole( 'link', { name: 'Set up or manage shipping settings' } )
				).not.toBeInTheDocument();
			}
		);

		// An unreported environment points at production, keeping a live merchant off the sandbox.
		it( 'falls back to the production settings page', async () => {
			await renderShipping(
				{ shippingMode: 'PROFILE', shippingValue: '', collectShippingAddress: true },
				null
			);

			expect(
				screen.getByRole( 'link', { name: 'Set up or manage shipping settings' } )
			).toHaveAttribute(
				'href',
				'https://www.paypal.com/cgi-bin/customerprofileweb?cmd=_profile-shipping'
			);
		} );

		it( 'offers the four shipping modes in order', async () => {
			await renderShipping();

			expect(
				[ ...screen.getByLabelText( 'Shipping fee' ).options ].map( o => o.textContent )
			).toEqual( [
				'Use shipping from my PayPal settings',
				'Use quantity-based shipping fee',
				'Use specific shipping fee',
				'Free shipping',
			] );
		} );

		it( 'puts the field and menu classes on the shipping select', async () => {
			await renderShipping();

			expect( screen.getByTestId( 'control-Shipping fee' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__field',
				'jetpack-paypal-payment-buttons__select-menu'
			);
			expect( screen.getByTestId( 'control-Enter shipping fee' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__field'
			);
		} );

		// FLAT is the second mode, so only the real value produces it.
		it( 'passes the shipping select the whole option object', async () => {
			await renderShipping();

			expect( screen.getByTestId( 'control-Shipping fee' ) ).toHaveAttribute(
				'data-value',
				'FLAT'
			);
		} );

		it( 'keeps the shipping select margin when the hint is hidden', async () => {
			await renderShipping();

			expect( screen.getByTestId( 'control-Shipping fee' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-hint'
			);
		} );

		it( 'falls back to PROFILE for an unknown shipping mode', async () => {
			await renderShipping( { shippingMode: 'PICKUP', shippingValue: '' } );

			expect( screen.getByTestId( 'control-Shipping fee' ) ).toHaveAttribute(
				'data-value',
				'PROFILE'
			);
		} );

		it( 'renders the shipping profile hint beside the select', async () => {
			await renderShipping( {
				shippingMode: 'PROFILE',
				shippingValue: '',
				collectShippingAddress: true,
			} );
			const hint = fieldHint();

			expect( hint ).toContainElement( screen.getByTestId( 'link' ) );
			expect( screen.getByTestId( 'control-Shipping fee' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-hint'
			);
		} );

		// An attribute a toggle hides goes back to its block.json default, so the next
		// read-back agrees with the payment.
		it( 'resets the tax fields to their defaults when tax goes off', async () => {
			const user = userEvent.setup();
			mockConnected();

			render(
				<Edit
					attributes={ {
						...attributes,
						taxEnabled: true,
						taxType: 'FLAT',
						taxName: 'VAT',
						taxValue: '1.50',
					} }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await openSavedForm();

			await user.click( screen.getByLabelText( 'Add tax' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				taxEnabled: false,
				taxType: 'PERCENTAGE',
				taxName: 'Sales Tax',
				taxValue: '',
			} );
		} );

		it( 'resets the handling fee to its default when the fee goes off', async () => {
			const user = userEvent.setup();
			mockConnected();

			render(
				<Edit
					attributes={ { ...attributes, handlingEnabled: true, handlingValue: '4.00' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await openSavedForm();

			await user.click( screen.getByLabelText( 'Add handling fee' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				handlingEnabled: false,
				handlingValue: '',
			} );
		} );

		it( 'turns shipping fees on and leaves the rest alone', async () => {
			const user = userEvent.setup();
			await renderShipping( { shippingEnabled: false, shippingValue: '' } );

			await user.click( screen.getByLabelText( 'Shipping fees' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { shippingEnabled: true } );
		} );

		it( 'asks for one amount in specific-fee mode', async () => {
			await renderShipping();

			expect( screen.getByLabelText( 'Enter shipping fee' ) ).toHaveValue( 5 );
			expect( screen.queryByLabelText( 'Additional items (optional)' ) ).not.toBeInTheDocument();
		} );

		it( 'asks for two amounts in quantity-based mode', async () => {
			await renderShipping( { shippingMode: 'QUANTITY', shippingAdditionalValue: '2.00' } );

			expect( screen.getByLabelText( 'Shipping fee for first item' ) ).toHaveValue( 5 );
			expect( screen.getByLabelText( 'Additional items (optional)' ) ).toHaveValue( 2 );
		} );

		it( 'refuses to save a specific shipping fee with no amount', async () => {
			await renderShipping( { shippingValue: '' } );

			expect( screen.getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Enter shipping fee' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'true' );
		} );

		// PayPal requires the first amount only, so the second stays optional.
		it( 'saves quantity-based shipping with only the first fee', async () => {
			await renderShipping( { shippingMode: 'QUANTITY', shippingAdditionalValue: '' } );

			expect( screen.getByLabelText( 'Additional items (optional)' ) ).toHaveValue( null );
			expect( screen.getByTestId( 'control-Additional items (optional)' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		it( 'saves a fee of zero', async () => {
			await renderShipping( { shippingValue: '0' } );

			expect( screen.getByLabelText( 'Enter shipping fee' ) ).toHaveValue( 0 );
			expect( screen.getByTestId( 'control-Enter shipping fee' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		// These two modes hide the fee fields, so the amounts clear and the read-back agrees.
		it.each( [ 'PROFILE', 'FREE' ] )(
			'clears both amounts on the way to %s',
			async shippingMode => {
				const user = userEvent.setup();
				await renderShipping( { shippingMode: 'QUANTITY', shippingAdditionalValue: '2.00' } );

				await user.selectOptions( screen.getByLabelText( 'Shipping fee' ), shippingMode );

				expect( setAttributes ).toHaveBeenCalledWith( {
					shippingMode,
					shippingValue: '',
					shippingAdditionalValue: '',
				} );
			}
		);

		// A mode clears the fields it hides, so the read-back stays in agreement.
		it.each( [
			[ 'QUANTITY', { shippingMode: 'QUANTITY' } ],
			[ 'FLAT', { shippingMode: 'FLAT', shippingAdditionalValue: '' } ],
		] )( 'keeps the fee the %s mode still shows', async ( shippingMode, expected ) => {
			const user = userEvent.setup();
			await renderShipping( { shippingMode: 'QUANTITY', shippingAdditionalValue: '2.00' } );

			await user.selectOptions( screen.getByLabelText( 'Shipping fee' ), shippingMode );

			expect( setAttributes ).toHaveBeenCalledWith( expected );
		} );

		it( 'resets the mode and both fees and keeps the address when shipping fees go off', async () => {
			const user = userEvent.setup();
			await renderShipping( {
				shippingMode: 'QUANTITY',
				shippingAdditionalValue: '2.00',
				collectShippingAddress: true,
			} );

			await user.click( screen.getByLabelText( 'Shipping fees' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				shippingEnabled: false,
				shippingMode: 'FLAT',
				shippingValue: '',
				shippingAdditionalValue: '',
			} );
		} );

		// PayPal rejects a profile tax without the address.
		it( 'shows the address error under the tax field for a profile tax, with shipping fees off', async () => {
			await renderShipping( {
				shippingEnabled: false,
				taxEnabled: true,
				taxType: 'PREFERENCE',
				collectShippingAddress: false,
			} );

			const toggle = screen.getByLabelText( 'Shipping address' );

			expect( toggle ).not.toBeChecked();
			expect( toggle ).toBeEnabled();
			expect( screen.getByText( 'Collect during checkout' ) ).toBeInTheDocument();
			expect( addressErrorUnder( 'control-Tax type' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__field-error'
			);
		} );

		it( 'shows the address error under the shipping field in PROFILE mode', async () => {
			await renderShipping( {
				shippingMode: 'PROFILE',
				shippingValue: '',
				collectShippingAddress: false,
			} );

			expect( addressErrorUnder( 'control-Shipping fee' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__field-error'
			);
			expect( screen.getByLabelText( 'Shipping address' ) ).toBeEnabled();
		} );

		it.each( [
			[
				'Tax type',
				'off',
				{ taxEnabled: true, taxType: 'PREFERENCE', taxValue: '' },
				`Currently selected: Use tax from my PayPal settings. ${ ADDRESS_REQUIRED_ERROR }`,
			],
			[
				'Shipping fee',
				'off',
				{ shippingMode: 'PROFILE', shippingValue: '' },
				`Currently selected: Use shipping from my PayPal settings. ${ ADDRESS_REQUIRED_ERROR }`,
			],
			[
				'Shipping fee',
				'on',
				{ shippingMode: 'PROFILE', shippingValue: '' },
				'Currently selected: Use shipping from my PayPal settings',
			],
		] )(
			'describes the %s select with the address %s',
			async ( label, address, overrides, description ) => {
				await renderShipping( { ...overrides, collectShippingAddress: 'on' === address } );

				expect( screen.getByLabelText( label ) ).toHaveAccessibleDescription( description );
			}
		);

		it.each( [
			[ 'on', 'on', true, false ],
			[ 'on', 'off', false, false ],
			[ 'off', 'off', false, true ],
		] )(
			'writes the address preference when the toggle is turned %s, with shipping fees %s',
			async ( _toggle, _fees, shippingEnabled, collectShippingAddress ) => {
				const user = userEvent.setup();
				await renderShipping( { shippingEnabled, collectShippingAddress } );

				await user.click( screen.getByLabelText( 'Shipping address' ) );

				expect( setAttributes ).toHaveBeenCalledWith( {
					collectShippingAddress: ! collectShippingAddress,
				} );
			}
		);

		it.each( [
			[ 'Enter shipping fee', 'FLAT', 'shippingValue' ],
			[ 'Additional items (optional)', 'QUANTITY', 'shippingAdditionalValue' ],
		] )( 'writes %s', async ( label, shippingMode, attribute ) => {
			const user = userEvent.setup();
			await renderShipping( { shippingMode, shippingValue: '', shippingAdditionalValue: '' } );

			await user.type( screen.getByLabelText( label ), '7' );

			expect( setAttributes ).toHaveBeenCalledWith( { [ attribute ]: '7' } );
		} );

		it( 'steps both fees by the currency', async () => {
			await renderShipping( { shippingMode: 'QUANTITY', currencyCode: 'JPY' } );

			expect( screen.getByLabelText( 'Shipping fee for first item' ) ).toHaveAttribute(
				'step',
				'1'
			);
			expect( screen.getByLabelText( 'Additional items (optional)' ) ).toHaveAttribute(
				'step',
				'1'
			);
		} );

		// Both fees are on screen, so the assertion scopes to the named control.
		it.each( [
			[ 'Shipping fee for first item', { shippingValue: '5.50' } ],
			[ 'Additional items (optional)', { shippingAdditionalValue: '2.50' } ],
		] )( 'refuses decimals on %s in a whole-number currency', async ( label, overrides ) => {
			await renderShipping( {
				shippingMode: 'QUANTITY',
				currencyCode: 'JPY',
				price: '2000',
				shippingValue: '500',
				...overrides,
			} );

			const field = screen.getByTestId( `control-${ label }` );

			expect(
				within( field ).getByText( 'Prices in JPY are whole numbers (e.g., "1500").' )
			).toBeInTheDocument();
			expect( field ).toHaveClass( 'jetpack-paypal-payment-buttons__has-error' );
		} );

		it( 'shows the currency symbol on the fee', async () => {
			await renderShipping( { currencyCode: 'EUR' } );

			expect( control( 'Enter shipping fee' ).getByText( '\u20AC' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'Discount', () => {
		const resourcePath = '/wpcom/v2/paypal/buttons/PLB-DISC1';
		const attributes = {
			isApiManaged: true,
			resourceId: 'PLB-DISC1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-DISC1',
			productName: 'Test Widget',
			price: '29.99',
			currencyCode: 'USD',
			discountEnabled: true,
			discountType: 'FLAT',
			discountValue: '2.00',
		};

		/**
		 * Render the editor with the discount fixture, plus any overrides.
		 *
		 * @param {object} overrides - Attributes to merge over the fixture.
		 */
		async function renderDiscount( overrides = {} ) {
			apiFetch.mockImplementation( ( { path, method } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === resourcePath && method === undefined ) {
					return Promise.resolve( { id: 'PLB-DISC1', line_items: [ {} ] } );
				}
				return Promise.resolve( {} );
			} );

			render(
				<Edit
					attributes={ { ...attributes, ...overrides } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);
			await openSavedForm();
		}

		const standingHint = 'Reduced from the product price';

		it( 'shows the toggle alone while the discount is off', async () => {
			await renderDiscount( { discountEnabled: false, discountValue: '' } );

			expect( screen.getByLabelText( 'Add discount' ) ).not.toBeChecked();
			expect( screen.queryByLabelText( 'Discount type' ) ).not.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Discount value' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		it( 'turns the discount on', async () => {
			const user = userEvent.setup();
			await renderDiscount( { discountEnabled: false, discountValue: '' } );
			await user.click( screen.getByLabelText( 'Add discount' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { discountEnabled: true } );
		} );

		it( 'clears the type and the value when the discount goes off', async () => {
			const user = userEvent.setup();
			await renderDiscount( { discountType: 'PERCENTAGE', discountValue: '15' } );
			await user.click( screen.getByLabelText( 'Add discount' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				discountEnabled: false,
				discountType: 'FLAT',
				discountValue: '',
			} );
		} );

		// The control returns the whole option, so the handler reads .key. The value clears
		// too - a kept 2 turns $2 off into 2% off, and both are legal.
		it( 'writes PayPal’s own discount type and clears the value', async () => {
			const user = userEvent.setup();
			await renderDiscount();
			await user.selectOptions( screen.getByLabelText( 'Discount type' ), 'PERCENTAGE' );

			expect( setAttributes ).toHaveBeenCalledWith( {
				discountType: 'PERCENTAGE',
				discountValue: '',
			} );
		} );

		it( 'writes the value', async () => {
			const user = userEvent.setup();
			await renderDiscount( { discountValue: '' } );
			await user.type( screen.getByLabelText( 'Discount value' ), '2' );

			expect( setAttributes ).toHaveBeenCalledWith( { discountValue: '2' } );
		} );

		it( 'writes an empty string when the field is cleared', async () => {
			const user = userEvent.setup();
			await renderDiscount();
			await user.clear( screen.getByLabelText( 'Discount value' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { discountValue: '' } );
		} );

		// editor.scss hangs the menu styling off this class.
		it( 'puts the menu class on the type picker', async () => {
			await renderDiscount();

			expect( screen.getByTestId( 'control-Discount type' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__select-menu'
			);
		} );

		// The control's value is the whole option.
		it( 'shows the type the block is set to', async () => {
			await renderDiscount( { discountType: 'PERCENTAGE' } );

			expect( screen.getByLabelText( 'Discount type' ) ).toHaveValue( 'PERCENTAGE' );
		} );

		// The per-option second line is why this is a CustomSelectControl.
		it( 'describes each type under its name', async () => {
			await renderDiscount();
			const options = within( screen.getByTestId( 'control-Discount type' ) ).getAllByRole(
				'option'
			);

			expect( options.map( o => o.textContent ) ).toEqual( [ 'Amount off', 'Percentage' ] );
			expect( options.map( o => o.dataset.hint ) ).toEqual( [
				'Fixed amount off the price',
				'Percentage based on price',
			] );
		} );

		// The mapper stores any type PayPal sends, so the block falls back to the first
		// option itself.
		it( 'falls back to the first discount type for an unknown one', async () => {
			await renderDiscount( { discountType: 'TIERED', discountValue: '5' } );

			// data-value is what the block passed, so this checks the block's own fallback.
			expect( screen.getByTestId( 'control-Discount type' ) ).toHaveAttribute(
				'data-value',
				'FLAT'
			);
			expect( screen.getByLabelText( 'Discount type' ) ).toHaveValue( 'FLAT' );
		} );

		// With per-option pricing the comparison price is the cheapest option, not the
		// 29.99 still sitting in `price`.
		it( 'measures a flat discount against the cheapest option price', async () => {
			const variants = {
				dimensions: [
					{
						name: 'Size',
						primary: true,
						options: [
							{ label: 'S', unit_amount: { currency_code: 'USD', value: '10.00' } },
							{ label: 'L', unit_amount: { currency_code: 'USD', value: '20.00' } },
						],
					},
				],
			};

			await renderDiscount( { variantsEnabled: true, variants, discountValue: '15.00' } );

			expect(
				screen.getByText( 'Discount must be less than the product price.' )
			).toBeInTheDocument();
		} );

		it( 'refuses to save a discount with no value', async () => {
			await renderDiscount( { discountValue: '' } );

			expect( screen.getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			// editor.scss reddens the error through this class, and the assertion above
			// passes on a grey message too.
			expect( screen.getByTestId( 'control-Discount value' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'true' );
		} );

		// This field stacks the hint above the error, where the others swap one for the other.
		it( 'keeps the standing hint while the error is up', async () => {
			await renderDiscount( { discountValue: '' } );
			const field = screen.getByTestId( 'control-Discount value' );

			expect( within( field ).getByText( standingHint ) ).toBeInTheDocument();
			expect( within( field ).getByText( REQUIRED_FIELD_ERROR ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__field-error'
			);
		} );

		it( 'shows the hint on its own when the value is good', async () => {
			await renderDiscount();
			const field = screen.getByTestId( 'control-Discount value' );

			expect( within( field ).getByText( standingHint ) ).toBeInTheDocument();
			expect( within( field ).queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
			expect( field ).not.toHaveClass( 'jetpack-paypal-payment-buttons__has-error' );
		} );

		// PayPal returns 422 at the price, so the rule is strictly less than.
		it( 'refuses a flat discount that reaches the price', async () => {
			await renderDiscount( { discountValue: '29.99' } );

			expect(
				screen.getByText( 'Discount must be less than the product price.' )
			).toBeInTheDocument();
		} );

		// A percentage is a rate, so the price comparison stays off it - 50% of a 29.99
		// product is fine.
		it( 'takes a percentage above the product price', async () => {
			await renderDiscount( { discountType: 'PERCENTAGE', discountValue: '50' } );

			expect(
				screen.queryByText( 'Discount must be less than the product price.' )
			).not.toBeInTheDocument();
		} );

		it( 'refuses a percentage of 100', async () => {
			await renderDiscount( { discountType: 'PERCENTAGE', discountValue: '100' } );

			expect( screen.getByText( 'Discount must be between 1% and 99%.' ) ).toBeInTheDocument();
		} );

		// PayPal takes whole-number percentages only, so the form says so before the save.
		it( 'refuses a percentage with decimals', async () => {
			await renderDiscount( { discountType: 'PERCENTAGE', discountValue: '15.5' } );

			expect(
				screen.getByText( 'Discount percentage must be a whole number.' )
			).toBeInTheDocument();
		} );

		// PayPal rejects zero for both types, so the message points the merchant back at
		// the toggle.
		it.each( [
			[ 'a percentage', 'PERCENTAGE' ],
			[ 'an amount', 'FLAT' ],
		] )( 'refuses %s of zero', async ( _label, discountType ) => {
			await renderDiscount( { discountType, discountValue: '0' } );

			expect( screen.getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
		} );

		// The unit follows the type. A flat step and floor follow the currency, and a
		// percentage is 1 either way.
		it.each( [
			[ 'a flat amount', { currencyCode: 'EUR', discountValue: '2.00' }, '€', '0.01', '0.01' ],
			[
				'a flat amount in JPY',
				{ currencyCode: 'JPY', price: '2000', discountValue: '200' },
				'¥',
				'1',
				'1',
			],
			[
				'a percentage in JPY',
				{ discountType: 'PERCENTAGE', currencyCode: 'JPY', discountValue: '15' },
				'%',
				'1',
				'1',
			],
		] )( 'shows the unit, step and floor for %s', async ( _label, overrides, unit, step, min ) => {
			await renderDiscount( overrides );
			const field = screen.getByLabelText( 'Discount value' );

			expect(
				within( screen.getByTestId( 'control-Discount value' ) ).getByText( unit )
			).toBeInTheDocument();
			expect( field ).toHaveAttribute( 'step', step );
			expect( field ).toHaveAttribute( 'min', min );
		} );

		it( 'refuses a decimal amount in a whole-number currency', async () => {
			await renderDiscount( { currencyCode: 'JPY', price: '2000', discountValue: '1.50' } );

			expect(
				screen.getByText( 'Prices in JPY are whole numbers (e.g., "1500").' )
			).toBeInTheDocument();
		} );

		// PayPal takes 99 and rejects 100, so the spinner stops at 99.
		it( 'caps a percentage at 99', async () => {
			await renderDiscount( { discountType: 'PERCENTAGE', discountValue: '15' } );

			expect( screen.getByLabelText( 'Discount value' ) ).toHaveAttribute( 'max', '99' );
		} );

		// A $150 discount off a $200 product is legal, so the percentage ceiling stays
		// off an amount.
		it( 'puts no ceiling on an amount', async () => {
			await renderDiscount();

			expect( screen.getByLabelText( 'Discount value' ) ).not.toHaveAttribute( 'max' );
		} );
	} );

	describe( 'Add customer note', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		/**
		 * Build a customer notes attribute with one labelled note per row.
		 *
		 * @param {number} count - How many notes to configure.
		 * @return {Array} Customer notes.
		 */
		const notes = count =>
			Array.from( { length: count }, ( _, i ) => ( {
				label: `Note ${ i + 1 }`,
				required: false,
			} ) );

		/**
		 * One note row, scoped. Rows share a label, so the index is what names a row.
		 *
		 * @param {number} index - Which row.
		 * @return {object} Queries scoped to that row's control.
		 */
		const noteControl = index =>
			within( screen.getAllByTestId( 'control-Customer note label' )[ index ] );

		/**
		 * Render the create form with the given notes already configured.
		 *
		 * @param {Array} customerNotes - The customerNotes attribute.
		 * @return {object} Testing Library render result.
		 */
		const renderWith = customerNotes => renderForm( { customerNotes } );

		/**
		 * Render a block that already has a payment, where errors show without a blur.
		 *
		 * @param {Array} customerNotes - The customerNotes attribute.
		 * @return {object} Testing Library render result.
		 */
		const renderSaved = customerNotes =>
			render(
				<Edit
					attributes={ {
						isApiManaged: true,
						resourceId: 'PLB-NOTE1',
						paymentLink: 'https://www.paypal.com/ncp/payment/PLB-NOTE1',
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						customerNotes,
					} }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

		/**
		 * Re-render with a different set of notes, keeping every other prop.
		 *
		 * @param {Function} rerender      - The render result's rerender.
		 * @param {Array}    customerNotes - The customerNotes attribute.
		 */
		const rerenderWith = ( rerender, customerNotes ) => {
			rerender(
				<Edit
					attributes={ {
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						customerNotes,
					} }
					setAttributes={ setAttributes }
				/>
			);
		};

		it( 'seeds one empty note when the toggle is turned on', async () => {
			const user = userEvent.setup();
			renderWith( [] );

			await user.click( await screen.findByLabelText( 'Add customer note' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				customerNotes: [ { label: '', required: false } ],
			} );
		} );

		it( 'empties the notes when the toggle is turned off', async () => {
			const user = userEvent.setup();
			renderWith( notes( 1 ) );

			await user.click( await screen.findByLabelText( 'Add customer note' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { customerNotes: [] } );
		} );

		it( 'saves the label on the note it was typed in', async () => {
			const user = userEvent.setup();
			renderWith( notes( 2 ) );

			await user.type( ( await screen.findAllByLabelText( 'Customer note label' ) )[ 1 ], 'X' );

			expect( setAttributes ).toHaveBeenCalledWith( {
				customerNotes: [
					{ label: 'Note 1', required: false },
					{ label: 'Note 2X', required: false },
				],
			} );
		} );

		it( 'marks the right note required', async () => {
			const user = userEvent.setup();
			renderWith( notes( 2 ) );

			await user.click( ( await screen.findAllByLabelText( 'Required' ) )[ 1 ] );

			expect( setAttributes ).toHaveBeenCalledWith( {
				customerNotes: [
					{ label: 'Note 1', required: false },
					{ label: 'Note 2', required: true },
				],
			} );
		} );

		it( 'offers a second note while only one is configured', async () => {
			renderWith( notes( 1 ) );

			await expect( screen.findByText( 'Add another note' ) ).resolves.toBeInTheDocument();
		} );

		it( 'stops offering more once two are configured', async () => {
			renderWith( notes( 2 ) );

			await expect( screen.findAllByLabelText( 'Customer note label' ) ).resolves.toHaveLength( 2 );
			expect( screen.queryByText( 'Add another note' ) ).not.toBeInTheDocument();
		} );

		it( 'adds a second note when asked for another', async () => {
			const user = userEvent.setup();
			renderWith( notes( 1 ) );

			await user.click( await screen.findByText( 'Add another note' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				customerNotes: [
					{ label: 'Note 1', required: false },
					{ label: '', required: false },
				],
			} );
		} );

		it( 'keeps a third note editable and caps the list there', async () => {
			renderWith( notes( 3 ) );

			await expect( ( await screen.findAllByLabelText( 'Customer note label' ) )[ 2 ] ).toHaveValue(
				'Note 3'
			);
			expect( screen.getByLabelText( 'Remove customer note 3' ) ).toBeInTheDocument();
			expect( screen.queryByText( 'Add another note' ) ).not.toBeInTheDocument();
		} );

		// buildRequestData() drops a blank-labelled note, so the merchant has to be told here.
		it( 'flags a blank label once the merchant leaves the note', async () => {
			const user = userEvent.setup();
			renderWith( [ { label: '', required: false } ] );

			await visit( user, await screen.findByLabelText( 'Customer note label' ) );

			expect( noteControl( 0 ).getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Customer note label' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );

		it( 'flags a label over 127 characters on its own row once the merchant leaves the note', async () => {
			const user = userEvent.setup();
			renderWith( [
				{ label: 'Engraving', required: false },
				{ label: 'x'.repeat( 128 ), required: false },
			] );

			const fields = await screen.findAllByLabelText( 'Customer note label' );
			expect( noteControl( 0 ).getByText( '9 / 127 characters' ) ).toBeInTheDocument();
			expect( noteControl( 1 ).getByText( '128 / 127 characters' ) ).toBeInTheDocument();

			await visit( user, fields[ 1 ] );

			expect( noteControl( 1 ).getByText( OVER_LIMIT ) ).toBeInTheDocument();
			expect( screen.getAllByTestId( 'control-Customer note label' )[ 1 ] ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( noteControl( 0 ).getByText( '9 / 127 characters' ) ).toBeInTheDocument();
		} );

		it( 'stays quiet on a note the merchant just added', async () => {
			const user = userEvent.setup();
			const { rerender } = renderWith( [] );

			await user.click( await screen.findByLabelText( 'Add customer note' ) );
			rerenderWith( rerender, [ { label: '', required: false } ] );

			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		// A blank label blocks the save, so the reason shows before the merchant clicks in.
		// 128 spaces is blank and over the limit at once: the blank error wins.
		it.each( [
			[ 'an empty label', '' ],
			[ 'a label of 128 spaces', ' '.repeat( 128 ) ],
		] )( 'shows the required error for %s already in the post', async ( _name, label ) => {
			renderWith( [ { label, required: false } ] );

			await expect( screen.findByLabelText( 'Customer note label' ) ).resolves.toBeInTheDocument();
			expect( noteControl( 0 ).getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Customer note label' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );

		it( 'flags a saved blank note on first render', async () => {
			renderSaved( [ { label: '', required: false } ] );

			await expect( screen.findByText( REQUIRED_FIELD_ERROR ) ).resolves.toBeInTheDocument();
			expect( noteControl( 0 ).getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'true' );
		} );

		it( 'leaves the panel closed while every saved label is filled', async () => {
			renderSaved( notes( 2 ) );
			// Nothing to fix, so this link opens on its details.
			await openSavedForm();

			await expect( screen.findAllByLabelText( 'Customer note label' ) ).resolves.toHaveLength( 2 );
			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'false' );
		} );

		it( 'flags the blank note and leaves the filled one alone', async () => {
			renderSaved( [
				{ label: 'Engraving', required: false },
				{ label: '', required: false },
			] );

			await expect( screen.findByText( REQUIRED_FIELD_ERROR ) ).resolves.toBeInTheDocument();
			expect( noteControl( 1 ).getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
			expect( noteControl( 0 ).queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		it( 'stays quiet after the merchant leaves a filled label', async () => {
			const user = userEvent.setup();
			renderWith( notes( 2 ) );

			const fields = await screen.findAllByLabelText( 'Customer note label' );
			await visit( user, fields[ 1 ] );

			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		// Touched marks use the row index, so removeNote() shifts them down as it drops
		// a row. The shift is what keeps the remaining row's mark.
		it( 'keeps flagging the blank note after the one above it is removed', async () => {
			const user = userEvent.setup();
			const { rerender } = renderWith( [
				{ label: 'Engraving', required: false },
				{ label: '', required: false },
			] );

			// Blur the blank second row, then drop the first - the mark has to follow.
			await visit( user, ( await screen.findAllByLabelText( 'Customer note label' ) )[ 1 ] );
			await user.click( screen.getByLabelText( 'Remove customer note 1' ) );

			rerenderWith( rerender, [ { label: '', required: false } ] );

			expect( noteControl( 0 ).getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();
		} );

		it( 'stays quiet on the note added by turning the toggle back on', async () => {
			const user = userEvent.setup();
			const { rerender } = renderWith( [ { label: '', required: false } ] );

			await visit( user, await screen.findByLabelText( 'Customer note label' ) );
			expect( screen.getByText( REQUIRED_FIELD_ERROR ) ).toBeInTheDocument();

			await user.click( screen.getByLabelText( 'Add customer note' ) );
			rerenderWith( rerender, [] );
			await user.click( screen.getByLabelText( 'Add customer note' ) );
			rerenderWith( rerender, [ { label: '', required: false } ] );

			expect( screen.queryByText( REQUIRED_FIELD_ERROR ) ).not.toBeInTheDocument();
		} );

		// The same sentence whether or not any notes are configured.
		it.each( [
			[ 'no notes', [] ],
			[ 'two notes', notes( 2 ) ],
		] )( 'shows the customer notes help with %s', async ( _label, configured ) => {
			renderWith( configured );

			await expect(
				screen.findByText(
					'Tell customers what you need, like personalization, gift messages, etc.'
				)
			).resolves.toBeInTheDocument();
		} );

		// Ask validateCustomerNotes what each state produces, then require all of it on
		// screen in the row it names. A label over the limit shows PayPal's copy instead.
		describe( 'Every customer note error reaches the merchant', () => {
			const shown = ( { message } ) => ( message === REQUIRED_FIELD_ERROR ? message : OVER_LIMIT );

			// Between them these cover an empty label, a whitespace-only one and one over
			// the limit, in the first row, the second, and both at once.
			const fixtures = [
				[ { label: '', required: false } ],
				[
					{ label: 'Engraving', required: false },
					{ label: '   ', required: true },
				],
				[
					{ label: '   ', required: false },
					{ label: '', required: false },
				],
				[
					{ label: 'Engraving', required: false },
					{ label: 'x'.repeat( 128 ), required: false },
				],
			];

			it.each( fixtures.map( ( customerNotes, i ) => [ i, customerNotes ] ) )(
				'shows every error state %i carries and leaves the clean rows alone',
				async ( _index, customerNotes ) => {
					const errors = validateCustomerNotes( customerNotes );
					expect( errors.length ).toBeGreaterThan( 0 );

					// A saved button shows every error on first render.
					renderSaved( customerNotes );
					await expect( screen.findAllByLabelText( 'Customer note label' ) ).resolves.toHaveLength(
						customerNotes.length
					);

					errors.forEach( error => {
						expect( noteControl( error.index ).getByText( shown( error ) ) ).toBeVisible();
					} );

					customerNotes.forEach( ( _note, index ) => {
						if ( errors.some( error => error.index === index ) ) {
							return;
						}
						errors.forEach( error => {
							expect( noteControl( index ).queryByText( shown( error ) ) ).not.toBeInTheDocument();
						} );
					} );
				}
			);
		} );

		it( 'offers the note again once one is removed', async () => {
			const user = userEvent.setup();
			const { rerender } = renderWith( notes( 2 ) );

			await expect(
				screen.findByLabelText( 'Remove customer note 2' )
			).resolves.toBeInTheDocument();
			await user.click( screen.getByLabelText( 'Remove customer note 2' ) );

			expect( setAttributes ).toHaveBeenCalledWith( {
				customerNotes: [ { label: 'Note 1', required: false } ],
			} );

			rerenderWith( rerender, notes( 1 ) );

			expect( screen.getByText( 'Add another note' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'Return URL', () => {
		const label = 'Return URL (optional)';
		const invalidUrl = 'Return URL must be a valid URL (e.g., https://example.com/thank-you).';
		const helpLine = 'Redirect customers here after payment.';

		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		/**
		 * Render the create form with a return URL already set.
		 *
		 * @param {string} returnUrl - The returnUrl attribute.
		 * @return {object} Testing Library render result.
		 */
		const renderWith = returnUrl =>
			render(
				<Edit
					attributes={ { productName: 'Test Widget', price: '29.99', returnUrl } }
					setAttributes={ setAttributes }
				/>
			);

		/**
		 * The control a message has to appear inside for the fix to mean anything.
		 *
		 * @return {object} Queries scoped to the return URL control.
		 */
		const urlControl = () => within( screen.getByTestId( `url-input-${ label }` ) );

		it( 'is a URL picker, not a plain text field', async () => {
			renderWith( '' );

			await expect( screen.findByTestId( `url-input-${ label }` ) ).resolves.toBeInTheDocument();
			expect( urlControl().getByText( helpLine ) ).toBeInTheDocument();
		} );

		// URLInput appends `__suggestions` to whatever className it gets, so a second
		// class in there silently breaks the suggestion list's width rule.
		it( 'hands URLInput exactly one class', async () => {
			renderWith( 'http://example.com' );

			await expect( screen.findByTestId( `url-input-${ label }` ) ).resolves.toHaveAttribute(
				'class',
				'jetpack-paypal-payment-buttons__return-url'
			);
		} );

		it( 'writes what the merchant types', async () => {
			const user = userEvent.setup();
			renderWith( '' );

			await user.type( await screen.findByLabelText( label ), 'h' );

			expect( setAttributes ).toHaveBeenCalledWith( { returnUrl: 'h' } );
		} );

		it( 'trims spaces from a pasted URL', async () => {
			const user = userEvent.setup();
			renderWith( '' );

			await user.click( await screen.findByLabelText( label ) );
			await user.paste( ' https://example.com/thanks ' );

			expect( setAttributes ).toHaveBeenCalledWith( { returnUrl: 'https://example.com/thanks' } );
		} );

		// People paste into this field, so a URL that is still being typed is not yet
		// wrong. Nothing is said until the merchant leaves the field.
		it( 'keeps the help line on a bad URL until the field is left', async () => {
			renderWith( 'example.com' );

			await expect( screen.findByLabelText( label ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( invalidUrl ) ).not.toBeInTheDocument();
			expect( urlControl().getByText( helpLine ) ).toBeInTheDocument();
		} );

		it( 'shows the URL error once the field is left', async () => {
			const user = userEvent.setup();
			renderWith( 'example.com' );

			await visit( user, await screen.findByLabelText( label ) );

			expect( urlControl().getByText( invalidUrl ) ).toBeInTheDocument();
			expect( screen.queryByText( helpLine ) ).not.toBeInTheDocument();
		} );

		it.each( [ 'http://example.com/thanks', 'https://example.com/thanks' ] )(
			'accepts %s',
			async url => {
				const user = userEvent.setup();
				renderWith( url );

				await visit( user, await screen.findByLabelText( label ) );

				expect( screen.queryByText( invalidUrl ) ).not.toBeInTheDocument();
				expect( urlControl().getByText( helpLine ) ).toBeInTheDocument();
			}
		);
	} );

	describe( 'Product details', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		const details = () => within( panel( 'Details' ) );

		const formIsUp = async () => {
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
		};

		it( 'shows the product name error once the field is left', async () => {
			const user = userEvent.setup();
			renderForm( { productName: '' } );

			const field = await screen.findByLabelText( 'Product Name' );
			expect( screen.queryByText( 'Product name is required.' ) ).not.toBeInTheDocument();

			await visit( user, field );

			expect(
				control( 'Product Name' ).getByText( 'Product name is required.' )
			).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Product Name' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );

		it( 'writes the price', async () => {
			const user = userEvent.setup();
			renderForm( { price: '' } );
			await formIsUp();

			await user.type( details().getByLabelText( 'Price' ), '9' );

			expect( setAttributes ).toHaveBeenCalledWith( { price: '9' } );
		} );

		it( 'shows the price error once the field is left', async () => {
			const user = userEvent.setup();
			renderForm( { price: '' } );
			await formIsUp();

			expect( screen.queryByText( 'Price is required.' ) ).not.toBeInTheDocument();

			await visit( user, details().getByLabelText( 'Price' ) );

			expect( control( 'Price' ).getByText( 'Price is required.' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Price' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );

		it( 'writes the currency', async () => {
			const user = userEvent.setup();
			renderForm( {} );
			await formIsUp();

			await user.selectOptions( details().getByLabelText( 'Currency' ), 'EUR' );

			expect( setAttributes ).toHaveBeenCalledWith( { currencyCode: 'EUR' } );
		} );

		// A currency the menu never offered can still reach the attribute, from a
		// paste or an older block. PayPal would reject it, so Create has to.
		it( 'refuses to create with a currency PayPal does not take', async () => {
			renderForm( { currencyCode: 'XYZ' } );

			await expect( screen.findByText( 'Unsupported currency.' ) ).resolves.toBeInTheDocument();
		} );

		it( 'writes the description', async () => {
			const user = userEvent.setup();
			renderForm( {} );

			await user.type( await screen.findByLabelText( 'Description (optional)' ), 'G' );

			expect( setAttributes ).toHaveBeenCalledWith( { productDescription: 'G' } );
		} );

		it( 'shows the description error once the field is left', async () => {
			const user = userEvent.setup();
			const tooLong = 'Description must be 2048 characters or fewer.';
			renderForm( { productDescription: 'x'.repeat( 2049 ) } );

			const field = await screen.findByLabelText( 'Description (optional)' );
			expect( screen.queryByText( tooLong ) ).not.toBeInTheDocument();

			await visit( user, field );

			expect( control( 'Description (optional)' ).getByText( tooLong ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Description (optional)' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );

		it( 'shows the product id error once the field is left', async () => {
			const user = userEvent.setup();
			renderForm( { productId: 'x'.repeat( 51 ) } );

			const field = await screen.findByLabelText( 'Product ID (optional)' );
			expect(
				control( 'Product ID (optional)' ).getByText( '51 / 50 characters' )
			).toBeInTheDocument();
			expect( screen.queryByText( OVER_LIMIT ) ).not.toBeInTheDocument();

			await visit( user, field );

			expect( control( 'Product ID (optional)' ).getByText( OVER_LIMIT ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Product ID (optional)' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );
	} );

	// A key of validationErrors has to reach both the save gate and a control's `help`,
	// and the two are maintained separately. The keys come from the source rather than a
	// list kept here, so a new one that never reaches a `help` fails this suite.
	describe( 'Every validation error reaches the merchant', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		// getValidationErrors() reports every key on every call, so any input enumerates them.
		const errorKeys = Object.keys( getValidationErrors( {} ) );

		// Per key: the block state that shows the error, the control the message must be in,
		// the field to blur first when the form waits for a visit, and the error's CSS class.
		// Amount fields and selects use a field-error element, the rest the help slot.
		// A select's error comes right after it, so `locate` looks there.
		const cases = {
			productName: {
				attributes: { productName: '' },
				testId: 'control-Product Name',
				message: 'Product name is required.',
				carrier: 'components-base-control__help',
				visit: 'Product Name',
			},
			price: {
				attributes: { price: '' },
				testId: 'control-Price',
				message: 'Price is required.',
				carrier: 'components-base-control__help',
				visit: 'Price',
			},
			productDescription: {
				attributes: { productDescription: 'x'.repeat( 2049 ) },
				testId: 'control-Description (optional)',
				message: 'Description must be 2048 characters or fewer.',
				carrier: 'components-base-control__help',
				visit: 'Description (optional)',
			},
			currencyCode: {
				attributes: { currencyCode: 'XYZ' },
				testId: 'control-Currency',
				message: 'Unsupported currency.',
				carrier: 'components-base-control__help',
			},
			taxValue: {
				attributes: { taxEnabled: true, taxType: 'PERCENTAGE', taxValue: '' },
				testId: 'control-Tax rate',
				message: REQUIRED_FIELD_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
			},
			handlingValue: {
				attributes: { handlingEnabled: true, handlingValue: '' },
				testId: 'control-Handling fee',
				message: REQUIRED_FIELD_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
			},
			discountValue: {
				attributes: { discountEnabled: true, discountType: 'FLAT', discountValue: '' },
				testId: 'control-Discount value',
				message: REQUIRED_FIELD_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
			},
			shippingValue: {
				attributes: { shippingEnabled: true, shippingMode: 'FLAT', shippingValue: '' },
				testId: 'control-Enter shipping fee',
				message: REQUIRED_FIELD_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
			},
			shippingAdditionalValue: {
				attributes: {
					shippingEnabled: true,
					shippingMode: 'QUANTITY',
					shippingValue: '5.00',
					shippingAdditionalValue: '-2',
				},
				testId: 'control-Additional items (optional)',
				message: REQUIRED_FIELD_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
			},
			taxType: {
				attributes: {
					taxEnabled: true,
					taxType: 'PREFERENCE',
					taxValue: '',
					collectShippingAddress: false,
				},
				testId: 'control-Tax type',
				message: ADDRESS_REQUIRED_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
				locate: addressErrorUnder,
			},
			shippingMode: {
				attributes: {
					shippingEnabled: true,
					shippingMode: 'PROFILE',
					collectShippingAddress: false,
				},
				testId: 'control-Shipping fee',
				message: ADDRESS_REQUIRED_ERROR,
				carrier: 'jetpack-paypal-payment-buttons__field-error',
				locate: addressErrorUnder,
			},
			returnUrl: {
				attributes: { returnUrl: 'example.com/thanks' },
				testId: 'url-input-Return URL (optional)',
				message: 'Return URL must be a valid URL (e.g., https://example.com/thank-you).',
				carrier: 'components-base-control__help',
				visit: 'Return URL (optional)',
			},
			productId: {
				// Saved, since a new block always opens Product Options.
				attributes: {
					isApiManaged: true,
					resourceId: 'PLB-ID1',
					paymentLink: 'https://www.paypal.com/ncp/payment/PLB-ID1',
					productId: 'x'.repeat( 51 ),
				},
				testId: 'control-Product ID (optional)',
				message: OVER_LIMIT,
				carrier: 'components-base-control__help',
				visit: 'Product ID (optional)',
			},
			maxQuantity: {
				attributes: { adjustableQuantity: true, maxQuantity: 101 },
				testId: 'control-Maximum quantity',
				message: 'Maximum quantity must be 100 or less.',
				carrier: 'components-base-control__help',
			},
		};

		/**
		 * Render the form in the state one error describes, and hand back the control
		 * that error's message has to appear inside - or, with `locate`, the error itself.
		 *
		 * @param {string} key - The validationErrors key under test.
		 * @return {Element} Where the message should show.
		 */
		const showError = async key => {
			const user = userEvent.setup();
			const { attributes, testId, visit: visitLabel, locate } = cases[ key ];

			renderForm( attributes );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			if ( visitLabel ) {
				await visit( user, within( screen.getByTestId( testId ) ).getByLabelText( visitLabel ) );
			}

			return locate ? locate( testId ) : screen.getByTestId( testId );
		};

		// A new validation key fails here until it gets a case.
		it( 'has a case for every error the form can report', () => {
			expect( errorKeys.slice().sort() ).toEqual( Object.keys( cases ).sort() );
		} );

		/**
		 * Assert the error is on screen wearing the class editor.scss reddens.
		 *
		 * Each kind of field uses its own class, so the case says which. A message in the
		 * other one renders grey.
		 *
		 * @param {Element} field - The control the message has to be inside.
		 * @param {string}  key   - The validationErrors key under test.
		 */
		const expectStyledError = ( field, key ) => {
			expect( within( field ).getByText( cases[ key ].message ) ).toHaveClass(
				cases[ key ].carrier
			);
		};

		/**
		 * Whether a save over a block in this state sends the payment to PayPal.
		 *
		 * Runs the real save, so the test checks what the save sends.
		 *
		 * @param {string} key - The validationErrors key under test.
		 * @return {Promise<boolean>} True when the save sent a request.
		 */
		const savesWith = async key => {
			const requests = [];

			forgetSyncedRequests();
			await syncBlocksBeforeSave(
				[
					{
						clientId: 'sync',
						attributes: {
							productName: 'Test Widget',
							price: '29.99',
							currencyCode: 'USD',
							...cases[ key ].attributes,
						},
					},
				],
				{
					request: options => {
						requests.push( options );
						return Promise.resolve( {} );
					},
					updateBlockAttributes: jest.fn(),
					reportError: jest.fn(),
					reportHeldBack: jest.fn(),
				}
			);

			return requests.length > 0;
		};

		it.each( errorKeys )( 'says what is wrong when %s blocks the save', async key => {
			const field = await showError( key );

			expectStyledError( field, key );

			// A message inside a collapsed panel goes unread, so the panel opens for its own
			// fields. Membership comes from where the control sits in the DOM, keeping the
			// assertion independent of the source's list.
			expect( panelHolding( field ) ).toHaveAttribute( 'data-initial-open', 'true' );
			const checkoutOptions = panel( 'Checkout Options' );
			expect( checkoutOptions ).toHaveAttribute(
				'data-initial-open',
				String( checkoutOptions.contains( field ) )
			);
			const urlRedirect = panel( 'URL Redirect' );
			expect( urlRedirect ).toHaveAttribute(
				'data-initial-open',
				String( urlRedirect.contains( field ) )
			);

			await expect( savesWith( key ) ).resolves.toBe( false );
		} );
	} );

	describe( 'Adjustable quantity', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		it( 'writes adjustable quantity when it is turned on', async () => {
			const user = userEvent.setup();
			renderForm( { adjustableQuantity: false } );

			await user.click( await screen.findByLabelText( 'Let customers set quantity' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { adjustableQuantity: true } );
		} );

		// maxQuantity is a number attribute, so the string the field hands back is
		// parsed before it is saved.
		it.each( [
			[ '5', 5 ],
			[ '0', 0 ],
		] )( 'writes a typed %s as a number', async ( typed, written ) => {
			const user = userEvent.setup();
			renderForm( { adjustableQuantity: true } );

			await user.type( await screen.findByLabelText( 'Maximum quantity' ), typed );

			expect( setAttributes ).toHaveBeenCalledWith( { maxQuantity: written } );
		} );

		it( 'leaves the maximum empty when the field is emptied', async () => {
			const user = userEvent.setup();
			renderForm( { adjustableQuantity: true, maxQuantity: 4 } );

			await user.clear( await screen.findByLabelText( 'Maximum quantity' ) );

			expect( setAttributes ).toHaveBeenCalledWith( { maxQuantity: undefined } );
		} );

		it( 'asks for at least 1 when the maximum is 0', async () => {
			renderForm( { adjustableQuantity: true, maxQuantity: 0 } );

			await expect( screen.findByLabelText( 'Maximum quantity' ) ).resolves.toHaveValue( 0 );
			expect(
				control( 'Maximum quantity' ).getByText( 'Maximum quantity must be at least 1.' )
			).toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'Create payment button' } ) ).toBeDisabled();
		} );

		it( 'asks for a maximum once the merchant leaves the empty field', async () => {
			const user = userEvent.setup();
			const form = {
				productName: 'Test Widget',
				price: '29.99',
				currencyCode: 'USD',
				adjustableQuantity: true,
			};
			const { rerender } = render(
				<Edit attributes={ { ...form, maxQuantity: 10 } } setAttributes={ setAttributes } />
			);
			const field = await screen.findByLabelText( 'Maximum quantity' );
			// setAttributes is a mock, so the cleared field arrives as a rerender.
			rerender( <Edit attributes={ form } setAttributes={ setAttributes } /> );
			expect(
				control( 'Maximum quantity' ).getByText( 'Customers can buy up to this number' )
			).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Maximum quantity' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);

			await visit( user, field );

			expect(
				control( 'Maximum quantity' ).getByText( 'Add a maximum quantity to continue.' )
			).toBeInTheDocument();
			expect( screen.getByTestId( 'control-Maximum quantity' ) ).toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
			expect( screen.getByRole( 'button', { name: 'Create payment button' } ) ).toBeDisabled();
		} );

		it( 'marks the maximum quantity field as an error over 100', async () => {
			renderForm( { adjustableQuantity: true, maxQuantity: 101 } );

			await expect( screen.findByTestId( 'control-Maximum quantity' ) ).resolves.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );

		// The same help sits under the toggle in both states, while the field below appears.
		it.each( [ true, false ] )(
			'shows the same quantity help with the toggle %s',
			async adjustableQuantity => {
				renderForm( { adjustableQuantity } );

				await expect(
					screen.findByText( 'Fixed at 1 unit per purchase' )
				).resolves.toBeInTheDocument();
			}
		);

		it( 'accepts a maximum quantity of 100', async () => {
			renderForm( { adjustableQuantity: true, maxQuantity: 100 } );

			await expect(
				screen.findByText( 'Customers can buy up to this number' )
			).resolves.toBeInTheDocument();
			expect( screen.getByTestId( 'control-Maximum quantity' ) ).not.toHaveClass(
				'jetpack-paypal-payment-buttons__has-error'
			);
		} );
	} );

	describe( 'Deleted link', () => {
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-GONE1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-GONE1',
		};
		const notice = /This payment button was deleted from PayPal/;

		it( 'warns that the link is gone when PayPal no longer has it', async () => {
			apiFetch.mockImplementation( request => {
				if ( request.path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.reject( {
					code: 'paypal_api_resource_not_found',
					data: { status: 404 },
					message: 'Not found.',
				} );
			} );
			renderForm( saved );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			// The preview stays, so the merchant can see what the page used to show.
			expect( screen.getByTestId( 'paypal-button-preview' ) ).toBeInTheDocument();
		} );

		it( 'stays quiet while PayPal still has the link', async () => {
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.resolve( { attributes: {} } )
			);
			renderForm( saved );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( notice ) ).not.toBeInTheDocument();
		} );

		/**
		 * Answer the connection check, and 404 the payment read.
		 *
		 * @return {jest.Mock} The apiFetch mock.
		 */
		const mockGone = () =>
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.reject( { code: 'paypal_api_resource_not_found', data: { status: 404 } } )
			);

		// The next save makes a new link with a new URL.
		it( 'hides the URL and Copy once PayPal has deleted the link', async () => {
			mockGone();
			renderForm( { ...saved, format: 'LINK' } );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();
			const inspector = screen.getByTestId( 'inspector-controls' );
			expect( within( inspector ).queryByLabelText( 'URL' ) ).not.toBeInTheDocument();
			expect( within( inspector ).queryByText( 'Copy' ) ).not.toBeInTheDocument();
		} );

		it( 'swaps the QR code for its placeholder once PayPal has deleted the link', async () => {
			mockGone();
			renderForm( { ...saved, format: 'QR' } );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			const inspector = screen.getByTestId( 'inspector-controls' );
			expect( within( inspector ).queryByText( 'Download' ) ).not.toBeInTheDocument();
			expect(
				within( inspector ).getByRole( 'img', {
					name: 'The QR code appears once the post is saved.',
				} )
			).toBeInTheDocument();
		} );

		// Any other failure is not evidence the link is gone.
		it( 'stays quiet when the lookup fails for another reason', async () => {
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.reject( { code: 'fetch_error', message: 'offline' } )
			);
			renderForm( saved );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( notice ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Account header', () => {
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-LOGOUT1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-LOGOUT1',
		};

		/**
		 * Answer the connection check, and everything else with an empty response.
		 *
		 * @param {boolean} connected - What the connection check reports.
		 * @return {jest.Mock} The apiFetch mock.
		 */
		const mockRoutes = connected =>
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( {
							connected,
							environment: 'sandbox',
							account_email: 'junior@sports.com',
						} )
					: Promise.resolve( {} )
			);

		const disconnectRequests = () =>
			apiFetch.mock.calls.filter( ( [ request ] ) => request.path.endsWith( '/disconnect' ) );

		/**
		 * Render the selected block, which is the only one that takes the card.
		 *
		 * @return {object} Testing Library render result.
		 */
		const renderSelected = () => {
			cardRendered = render(
				<Edit attributes={ saved } setAttributes={ setAttributes } isSelected />
			);
			return cardRendered;
		};

		it( 'leaves the block card alone while PayPal is disconnected', async () => {
			mockRoutes( false );
			openSidebar();
			renderSelected();

			// The reconnect notice is what the merchant gets instead.
			await expect(
				screen.findByText( /PayPal account is disconnected/ )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( 'PayPal Payment Button' ) ).not.toBeInTheDocument();
		} );

		it( 'logs out through the disconnect endpoint', async () => {
			const user = userEvent.setup();
			mockRoutes( true );
			openSidebar();
			renderSelected();

			await expect( screen.findByText( 'PayPal Payment Button' ) ).resolves.toBeInTheDocument();
			await logOut( user );

			await waitFor( () => expect( disconnectRequests() ).toHaveLength( 1 ) );
			expect( disconnectRequests()[ 0 ][ 0 ].method ).toBe( 'POST' );
			// Back to block.json's defaults, with the block-owned image cleared.
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( {
					isApiManaged: false,
					resourceId: '',
					paymentLink: '',
					imageUrl: undefined,
				} )
			);
		} );

		it( 'closes the log-out dialog and keeps the account connected', async () => {
			const user = userEvent.setup();
			mockRoutes( true );
			openSidebar();
			renderSelected();

			await expect( screen.findByText( 'PayPal Payment Button' ) ).resolves.toBeInTheDocument();
			// The DropdownMenu mock lays its items out flat, so there is nothing to open.
			await user.click( screen.getByRole( 'menuitem', { name: /Log out/ } ) );
			await user.click( screen.getByTestId( 'modal-close' ) );

			expect(
				screen.queryByRole( 'dialog', { name: 'Log out from PayPal' } )
			).not.toBeInTheDocument();
			expect( disconnectRequests() ).toHaveLength( 0 );
		} );

		it( 'shows Manage all links and buttons before the block has a saved link', async () => {
			mockRoutes( true );
			openSidebar();

			cardRendered = render(
				<Edit attributes={ {} } setAttributes={ setAttributes } isSelected />
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			await expect(
				screen.findByRole( 'menuitem', {
					name: 'Manage all links and buttons(opens in a new tab)',
				} )
			).resolves.toBeInTheDocument();
		} );
	} );

	describe( 'Delete confirmation', () => {
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-DELETE1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-DELETE1',
			format: 'STACKED',
			scriptSrc: 'https://www.paypal.com/sdk/js?client-id=test&components=hosted-buttons',
			integrationMode: 'BUTTON',
		};

		/**
		 * Answer the connection check and every delete, and record the deletes.
		 *
		 * @return {jest.Mock} The apiFetch mock.
		 */
		const mockConnectedRoutes = () =>
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.resolve( {} )
			);

		const deleteRequests = () =>
			apiFetch.mock.calls.filter( ( [ request ] ) => 'DELETE' === request.method );

		it( 'keeps the delete button disabled until the merchant acknowledges the warning', async () => {
			const user = userEvent.setup();
			mockConnectedRoutes();
			renderForm( saved );

			await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );

			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			expect( within( dialog ).getByText( /cannot pause, deactivate, or restore/ ) ).toBeVisible();
			const confirm = within( dialog ).getByRole( 'button', { name: 'Delete permanently' } );
			expect( confirm ).toBeDisabled();

			await user.click( confirm );
			expect( deleteRequests() ).toHaveLength( 0 );

			await user.click( within( dialog ).getByLabelText( 'I understand this cannot be undone.' ) );
			expect( confirm ).toBeEnabled();

			await user.click( confirm );

			await waitFor( () => expect( deleteRequests() ).toHaveLength( 1 ) );
			expect( deleteRequests()[ 0 ][ 0 ].path ).toContain( '/buttons/PLB-DELETE1' );
			await waitFor( () =>
				expect( mockToast ).toHaveBeenCalledWith( 'success', 'Payment button deleted.' )
			);
		} );

		// PayPal 404s a link already deleted from the admin page or another block.
		it( 'resets the block and reports success when PayPal already deleted the link', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( request => {
				if ( request.path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( 'DELETE' === request.method ) {
					return Promise.reject( {
						code: 'paypal_api_resource_not_found',
						data: { status: 404 },
					} );
				}
				return Promise.resolve( {} );
			} );
			const product = {
				productDescription: 'Hand made',
				taxEnabled: true,
				taxValue: '7.5',
				imageUrl: 'https://example.com/widget.png',
				imageId: 7,
			};

			renderForm( { ...saved, ...product } );

			await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );
			await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( screen.getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () =>
				expect( mockToast ).toHaveBeenCalledWith(
					'success',
					'The payment button was already removed from PayPal.'
				)
			);
			const [ reset ] = setAttributes.mock.lastCall;
			expect( reset ).toMatchObject( {
				isApiManaged: false,
				resourceId: '',
				paymentLink: '',
				scriptSrc: '',
				integrationMode: '',
				productName: '',
				price: '',
				productDescription: '',
				taxEnabled: false,
				taxValue: '',
			} );
			expect( reset ).toHaveProperty( 'imageUrl', undefined );
			expect( reset ).toHaveProperty( 'imageId', undefined );
		} );

		it( 'cancelling closes the dialog and keeps the block as it was', async () => {
			const user = userEvent.setup();
			mockConnectedRoutes();
			renderForm( saved );

			await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );
			await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

			expect(
				screen.queryByRole( 'dialog', { name: 'Delete payment button' } )
			).not.toBeInTheDocument();
			expect( deleteRequests() ).toHaveLength( 0 );
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		// The acknowledgement is for this delete, not the next one.
		it( 'asks for the acknowledgement again when the dialog is reopened', async () => {
			const user = userEvent.setup();
			mockConnectedRoutes();
			renderForm( saved );

			await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );
			await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( screen.getByTestId( 'modal-close' ) );

			await user.click( screen.getByTestId( 'toolbar-Delete payment button' ) );

			expect( screen.getByLabelText( 'I understand this cannot be undone.' ) ).not.toBeChecked();
			expect( screen.getByRole( 'button', { name: 'Delete permanently' } ) ).toBeDisabled();
		} );

		it( 'deletes from the details menu through the same dialog', async () => {
			const user = userEvent.setup();
			mockConnectedRoutes();
			renderForm( saved );

			// The DropdownMenu mock lays its items out flat. The exact name skips the
			// toolbar's "Delete payment button" button.
			const deleteItem = await screen.findByRole( 'button', { name: 'Delete' } );
			// Disabled until the connection check comes back.
			await waitFor( () => expect( deleteItem ).toBeEnabled() );
			await user.click( deleteItem );
			const dialog = screen.getByRole( 'dialog', { name: 'Delete payment button' } );
			await user.click( within( dialog ).getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( within( dialog ).getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () => expect( deleteRequests() ).toHaveLength( 1 ) );
			expect( deleteRequests()[ 0 ][ 0 ].path ).toContain( '/buttons/PLB-DELETE1' );
		} );

		it( 'disables Edit and Delete while PayPal is disconnected', async () => {
			apiFetch.mockResolvedValue( { connected: false, environment: 'sandbox' } );
			renderForm( saved );

			await expect(
				screen.findByText( /PayPal account is disconnected/ )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'Delete' } ) ).toBeDisabled();
			expect( screen.getByTestId( 'toolbar-Edit' ) ).toBeDisabled();
			// Look in the sidebar: the toolbar has an Edit too.
			expect(
				within( screen.getByTestId( 'inspector-controls' ) ).getByRole( 'button', { name: 'Edit' } )
			).toBeDisabled();
		} );
	} );

	describe( 'Changed at PayPal', () => {
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-CLEAR1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-CLEAR1',
		};
		// Matches renderForm's product exactly, so only the field a test changes or
		// leaves out can raise the notice.
		const carried = {
			productName: 'Test Widget',
			price: '29.99',
			currencyCode: 'USD',
			paymentLink: saved.paymentLink,
		};
		const notice =
			/This payment button was updated elsewhere and this block has been updated to match\. Save the post so this page shows the change\./;

		/**
		 * Answer the connection check, then hand back one payment.
		 *
		 * @param {object} attributes - Block-shaped attributes the payment read returns.
		 * @return {jest.Mock} The apiFetch mock.
		 */
		const mockPayment = attributes =>
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.resolve( { attributes } )
			);

		it( 'says so when the payment no longer carries a field the block held', async () => {
			mockPayment( carried );
			renderForm( { ...saved, productDescription: 'Hand made' } );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			// The notice does not stop the sync - the block still takes PayPal's blank.
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( { productDescription: '' } )
			);
		} );

		// Price is the case that matters most - the block would otherwise take the new
		// number with nothing shown.
		it( 'says so when the payment carries a different value', async () => {
			mockPayment( { ...carried, price: '200.00' } );
			renderForm( { ...saved, price: '100.00' } );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( { price: '200.00' } )
			);
		} );

		// A block saved before integrationMode existed has the block.json default of ''.
		// Filling it in from the payment is bookkeeping, not an edit made elsewhere.
		it( 'stays quiet when the payment fills in the mode on an older block', async () => {
			mockPayment( { ...carried, integrationMode: 'LINK' } );
			renderForm( saved );

			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { integrationMode: 'LINK' } )
				)
			);
			expect( screen.queryByText( notice ) ).not.toBeInTheDocument();
		} );

		// The mode belongs to the payment, not the block: a sibling block going stacked
		// flips it, and the merchant has nothing to act on.
		it( 'stays quiet when a sibling block changed the mode', async () => {
			mockPayment( { ...carried, integrationMode: 'BUTTON' } );
			renderForm( { ...saved, integrationMode: 'LINK' } );

			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { integrationMode: 'BUTTON' } )
				)
			);
			expect( screen.queryByText( notice ) ).not.toBeInTheDocument();
		} );

		// Only a stacked block draws with the SDK URL, so losing it is worth saying out loud.
		it( 'says so when the payment loses the SDK URL a stacked block draws with', async () => {
			mockPayment( carried );
			renderForm( {
				...saved,
				format: 'STACKED',
				scriptSrc: 'https://www.paypal.com/sdk/js?client-id=abc',
			} );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			expect( setAttributes ).toHaveBeenCalledWith( expect.objectContaining( { scriptSrc: '' } ) );
		} );

		// The link follows from the payment id, so an empty link in the read is ignored.
		it( 'keeps the link when the payment read returns an empty one', async () => {
			mockPayment( { ...carried, price: '200.00', paymentLink: '' } );
			renderForm( { ...saved, price: '100.00' } );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();
			expect( setAttributes.mock.lastCall[ 0 ] ).toEqual( { price: '200.00' } );
		} );

		it( 'stays quiet when the block already agrees with the payment', async () => {
			mockPayment( carried );
			renderForm( saved );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( notice ) ).not.toBeInTheDocument();
		} );

		// Any failure leaves the block on its own values, so there is nothing to report.
		it( 'stays quiet when the lookup fails', async () => {
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: Promise.reject( { code: 'fetch_error', message: 'offline' } )
			);
			renderForm( { ...saved, price: '100.00' } );

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( notice ) ).not.toBeInTheDocument();
		} );

		// The warning is about a read that has already been applied, so it is seen on the
		// screen that raised it or not at all.
		it( 'drops the warning when the merchant opens the form', async () => {
			mockPayment( { ...carried, price: '200.00' } );
			renderForm( { ...saved, price: '100.00' } );

			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();

			await openSavedForm();

			await waitFor( () => expect( screen.queryByText( notice ) ).not.toBeInTheDocument() );
		} );

		// The warning is about a payment. Delete it and the warning goes with it, even
		// though the read that raised it never runs again.
		it( 'drops the warning when the payment is deleted', async () => {
			mockPayment( { ...carried, price: '200.00' } );
			const attributes = { productName: 'Test Widget', price: '100.00', currencyCode: 'USD' };
			const { rerender } = render(
				<Edit attributes={ { ...attributes, ...saved } } setAttributes={ setAttributes } />
			);
			await expect( screen.findByText( notice ) ).resolves.toBeInTheDocument();

			rerender( <Edit attributes={ attributes } setAttributes={ setAttributes } /> );

			await waitFor( () => expect( screen.queryByText( notice ) ).not.toBeInTheDocument() );
		} );
	} );

	describe( 'Notices', () => {
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-NOTICE1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-NOTICE1',
		};

		/**
		 * Answer the connection check, and leave the rest of the routes to the test.
		 *
		 * @param {Function} respond - Answers every request but the connection check.
		 * @return {object} The apiFetch mock.
		 */
		const mockRoutes = respond =>
			apiFetch.mockImplementation( request =>
				request.path.endsWith( '/connection' )
					? Promise.resolve( { connected: true, environment: 'sandbox' } )
					: respond( request )
			);

		it( 'reports a refused delete in the snackbar and keeps the preview', async () => {
			const user = userEvent.setup();
			const refused = 'PayPal could not delete the payment.';
			mockRoutes( ( { method } ) =>
				'DELETE' === method ? Promise.reject( { message: refused } ) : Promise.resolve( {} )
			);

			renderForm( saved );

			await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );
			await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
			await user.click( screen.getByRole( 'button', { name: 'Delete permanently' } ) );

			await waitFor( () => expect( mockToast ).toHaveBeenCalledWith( 'error', refused ) );

			expect( setAttributes ).not.toHaveBeenCalled();
			expect( screen.getByTestId( 'paypal-button-preview' ) ).toBeInTheDocument();
			// A refused delete is reported in the snackbar alone - the sidebar
			// carries no notice of its own for it.
			expect(
				screen.queryAllByTestId( 'notice' ).map( n => n.getAttribute( 'data-status' ) )
			).toEqual( [] );
		} );

		// A saved button keeps its preview while PayPal is disconnected, so the
		// notice is the merchant's only way back to the wizard.
		it( 'opens the reconnect wizard from the disconnected notice', async () => {
			const user = userEvent.setup();
			apiFetch.mockResolvedValue( { connected: false, environment: 'sandbox' } );

			renderForm( saved );

			// Match on the copy - the canvas carries other warnings too, so scope the click.
			const disconnected = ( await screen.findAllByTestId( 'notice' ) ).find( body =>
				body.textContent.includes( 'Your PayPal account is disconnected' )
			);
			await user.click(
				within( disconnected ).getByRole( 'button', { name: 'Reconnect PayPal' } )
			);

			await expect( screen.findByText( /Get Your API Credentials/ ) ).resolves.toBeInTheDocument();
			expect( screen.queryByTestId( 'paypal-button-preview' ) ).not.toBeInTheDocument();
			expect(
				screen.getByText( 'Connect your PayPal business account to accept payments via PayPal.' )
			).toBeInTheDocument();
		} );
	} );

	describe( 'User who may not manage PayPal', () => {
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-EDITOR1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-EDITOR1',
		};
		const forbidden = {
			code: 'rest_forbidden',
			message: 'You do not have permission to manage PayPal settings.',
			data: { status: 403 },
		};

		it( 'shows a saved button read-only, with no connection claim and no control', async () => {
			apiFetch.mockRejectedValue( forbidden );

			renderForm( saved );

			await expect(
				screen.findByText( 'Only a site administrator can edit this payment button.' )
			).resolves.toBeInTheDocument();
			expect( screen.getByTestId( 'paypal-button-preview' ) ).toBeInTheDocument();
			expect( screen.queryByText( /Your PayPal account is disconnected/ ) ).not.toBeInTheDocument();
			expect( screen.queryByTestId( 'toolbar-Delete payment button' ) ).not.toBeInTheDocument();
			expect( screen.queryByTestId( 'inspector-controls' ) ).not.toBeInTheDocument();
			// Every other PayPal route would be refused too.
			expect( apiFetch.mock.calls.map( ( [ { path } ] ) => path ) ).toEqual( [
				expect.stringMatching( /\/connection$/ ),
			] );
		} );

		it( 'says who can create a button instead of opening the wizard', async () => {
			apiFetch.mockRejectedValue( forbidden );
			// The step the last admin to use this browser left the wizard on.
			window.localStorage.setItem( 'jetpack-paypal-wizard-step', 'credentials' );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByText(
					'Only a site administrator can connect PayPal and create payment buttons.'
				)
			).resolves.toBeInTheDocument();
			expect( screen.queryByTestId( 'inspector-controls' ) ).not.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Client ID' ) ).not.toBeInTheDocument();
		} );

		it.each( [
			[ 'a stale nonce', { code: 'rest_cookie_invalid_nonce', data: { status: 403 } } ],
			[ 'a network failure', { code: 'fetch_error' } ],
		] )( 'still opens the wizard after %s', async ( _label, error ) => {
			apiFetch.mockRejectedValue( error );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByText( 'Connect your PayPal business account to accept payments via PayPal.' )
			).resolves.toBeInTheDocument();
			expect( screen.getByTestId( 'inspector-controls' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'PayPal account status', () => {
		/**
		 * Answer the connection check and the status read.
		 *
		 * @param {object} options            - Options.
		 * @param {object} options.connection - The connection check's answer, or { reject } to fail it.
		 * @param {object} options.status     - The status read's answer, or { reject } to fail it.
		 */
		const mockStatus = ( {
			connection = {
				connected: true,
				environment: 'sandbox',
				onboarding_method: 'partner_referrals',
			},
			status = { notices: [ EMAIL_NOTICE ] },
		} = {} ) => {
			const answer = response =>
				response.reject ? Promise.reject( response.reject ) : Promise.resolve( response );
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return answer( connection );
				}
				if ( path.endsWith( '/onboarding/status' ) ) {
					return answer( status );
				}
				return Promise.resolve( {} );
			} );
		};

		const statusCalls = () =>
			apiFetch.mock.calls.filter( ( [ { path } ] ) => path.endsWith( '/onboarding/status' ) );

		it( 'shows the account status warning on the block canvas, outside the sidebar', async () => {
			mockStatus();

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 1 ) );
			const notice = accountStatusNotices()[ 0 ];
			expect( notice ).toHaveAttribute( 'data-status', 'warning' );
			expect( notice ).toHaveTextContent( EMAIL_NOTICE );
			expect(
				within( screen.getByTestId( 'inspector-controls' ) ).queryByText( /Attention:/ )
			).not.toBeInTheDocument();
			expect( notice ).toHaveAttribute( 'data-dismissible', 'false' );
			expect( statusCalls() ).toEqual( [ [ { path: '/wpcom/v2/paypal/onboarding/status' } ] ] );
		} );

		it( 'links the PayPal address in the warning, opening in a new tab', async () => {
			mockStatus();

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 1 ) );
			const link = within( accountStatusNotices()[ 0 ] ).getByRole( 'link' );
			expect( link ).toHaveAttribute(
				'href',
				'https://www.sandbox.paypal.com/businessprofile/settings'
			);
			expect( link ).toHaveTextContent( 'https://www.sandbox.paypal.com/businessprofile/settings' );
			expect( link ).toHaveAttribute( 'target', '_blank' );
		} );

		it( 'shows both notices in one warning, each address linked', async () => {
			mockStatus( {
				connection: {
					connected: true,
					environment: 'production',
					onboarding_method: 'partner_referrals',
				},
				status: { notices: [ PRODUCTION_EMAIL_NOTICE, PRODUCTION_PAYMENTS_NOTICE ] },
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 1 ) );
			expect( accountStatusNotices()[ 0 ] ).toHaveTextContent(
				`${ PRODUCTION_EMAIL_NOTICE } ${ PRODUCTION_PAYMENTS_NOTICE }`
			);
			expect(
				within( accountStatusNotices()[ 0 ] )
					.getAllByRole( 'link' )
					.map( link => link.getAttribute( 'href' ) )
			).toEqual( [ 'https://www.paypal.com/businessprofile/settings', 'https://www.paypal.com' ] );
		} );

		it( 'reads the status once and shows the warning on every block in the post', async () => {
			mockStatus();

			render(
				<>
					<Edit attributes={ {} } setAttributes={ setAttributes } />
					<Edit attributes={ {} } setAttributes={ setAttributes } />
					<Edit attributes={ {} } setAttributes={ setAttributes } />
				</>
			);

			await waitFor( () => expect( screen.getAllByLabelText( 'Product Name' ) ).toHaveLength( 3 ) );
			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 3 ) );
			expect( statusCalls() ).toHaveLength( 1 );
		} );

		it( 'skips the warning for an account in good standing', async () => {
			mockStatus( { status: { notices: [] } } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			await waitFor( () => expect( statusCalls() ).toHaveLength( 1 ) );
			expect( accountStatusNotices() ).toHaveLength( 0 );
		} );

		it.each( [
			[ '5xx', { code: 'paypal_api_error', message: 'Unavailable', data: { status: 503 } } ],
			[ 'network', new TypeError( 'Failed to fetch' ) ],
			[ '403', { code: 'paypal_merchant_not_for_site', data: { status: 403 } } ],
		] )( 'stays connected and skips the warning when the read fails (%s)', async ( _, error ) => {
			mockStatus( { status: { reject: error } } );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await waitFor( () => expect( statusCalls() ).toHaveLength( 1 ) );
			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( mockToast ).not.toHaveBeenCalled();
			expect( screen.queryByTestId( 'notice' ) ).not.toBeInTheDocument();
		} );

		it( 'takes the warning down on Log out', async () => {
			const user = userEvent.setup();
			mockStatus();
			openSidebar();

			cardRendered = render(
				<Edit attributes={ {} } setAttributes={ setAttributes } isSelected />
			);

			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 1 ) );
			await logOut( user );

			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 0 ) );
		} );

		// The inserter previews block.json's example in any post.
		it( 'skips the status read in a block preview', async () => {
			mockIsPreviewMode = true;
			mockStatus();

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( statusCalls() ).toHaveLength( 0 );
			expect( accountStatusNotices() ).toHaveLength( 0 );
		} );

		it( 'shows the warning on the post’s block and leaves it out of a block preview', async () => {
			mockStatus();
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );
			await waitFor( () => expect( accountStatusNotices() ).toHaveLength( 1 ) );

			mockIsPreviewMode = true;
			const { container: preview } = render(
				<Edit attributes={ {} } setAttributes={ setAttributes } />
			);

			await expect(
				within( preview ).findByLabelText( 'Product Name' )
			).resolves.toBeInTheDocument();
			expect( within( preview ).queryAllByTestId( 'notice' ) ).toHaveLength( 0 );
			expect( statusCalls() ).toHaveLength( 1 );
		} );

		it( 'skips the status read while the site is disconnected', async () => {
			mockStatus( {
				connection: {
					connected: false,
					environment: 'sandbox',
					onboarding_method: 'partner_referrals',
				},
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByText( /Get Your API Credentials/ ) ).resolves.toBeInTheDocument();
			expect( statusCalls() ).toHaveLength( 0 );
		} );

		// The connection check sends onboarding_method for Partner Referrals merchants only.
		it( 'skips the status read for pasted credentials', async () => {
			mockStatus( {
				connection: { connected: true, environment: 'sandbox' },
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( statusCalls() ).toHaveLength( 0 );
		} );

		it( 'skips the status read when the connection check is refused', async () => {
			mockStatus( {
				connection: { reject: { code: 'rest_forbidden', data: { status: 403 } } },
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			await expect(
				screen.findByText( /Only a site administrator can connect PayPal/ )
			).resolves.toBeInTheDocument();
			expect( statusCalls() ).toHaveLength( 0 );
		} );
	} );

	describe( 'Saved Button (connected, has button)', () => {
		beforeEach( () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
		} );

		it( 'shows button preview when API-managed button exists', async () => {
			render(
				<Edit
					attributes={ {
						isApiManaged: true,
						resourceId: 'PLB-TEST123',
						paymentLink: 'https://www.paypal.com/paymentpage/PLB-TEST123',
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
						buttonType: 'stacked',
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toBeInTheDocument();
		} );

		// Display Format used to change nothing on the canvas, because the preview
		// was never handed the attribute.
		it( 'hands the chosen Display Format to the preview', async () => {
			const user = userEvent.setup();

			render(
				<Edit
					attributes={ {
						isApiManaged: true,
						resourceId: 'PLB-TEST123',
						paymentLink: 'https://www.paypal.com/paymentpage/PLB-TEST123',
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
					} }
					setAttributes={ setAttributes }
				/>
			);

			// No format attribute yet, so the block is a button.
			await expect( screen.findByTestId( 'paypal-button-preview' ) ).resolves.toHaveAttribute(
				'data-format',
				'BUTTON'
			);

			await user.selectOptions( screen.getByLabelText( 'Embed as' ), 'QR' );

			expect( setAttributes ).toHaveBeenCalledWith( { format: 'QR' } );
		} );

		// The panel set changes per format and, for QR, per the caption toggle.
		describe( 'the style controls', () => {
			const qrAttributes = {
				isApiManaged: true,
				resourceId: 'PLB-TEST123',
				paymentLink: 'https://www.paypal.com/paymentpage/PLB-TEST123',
				productName: 'Test Widget',
				price: '29.99',
				currencyCode: 'USD',
				format: 'QR',
			};

			// A `group="styles"` fill would draw the editor's tab bar.
			it( 'renders the style controls in the default sidebar fill', async () => {
				render( <Edit attributes={ qrAttributes } setAttributes={ setAttributes } /> );

				const embedAs = await screen.findByLabelText( 'Embed as' );
				expect( screen.getByTestId( 'inspector-controls' ) ).toContainElement( embedAs );
				expect( screen.queryByTestId( 'inspector-controls-styles' ) ).not.toBeInTheDocument();
			} );

			// One fill, so the panels show in source order.
			it.each( [ 'BUTTON', 'STACKED', 'LINK', 'QR' ] )(
				'shows the details rows below the style controls in %s',
				async format => {
					render(
						<Edit attributes={ { ...qrAttributes, format } } setAttributes={ setAttributes } />
					);

					const embedAs = await screen.findByLabelText( 'Embed as' );
					expect( screen.getAllByTestId( 'inspector-controls' ) ).toHaveLength( 1 );
					const fill = screen.getByTestId( 'inspector-controls' );
					const sidebar = within( fill );
					expect( embedAs ).toAppearBefore( sidebar.getByText( 'Used on' ) );
					/* eslint-disable testing-library/no-node-access -- The rows' panel has to
					   be the fill's last child, so only core's Advanced follows it. */
					expect( fill.lastElementChild ).toBe(
						sidebar.getByText( 'Used on' ).closest( '[data-testid="panel-body"]' )
					);
					/* eslint-enable testing-library/no-node-access */
					// The name and price show above Embed as.
					expect( sidebar.getByRole( 'heading', { name: 'Test Widget' } ) ).toAppearBefore(
						embedAs
					);
					expect( sidebar.getByText( '$29.99' ) ).toAppearBefore( embedAs );
				}
			);

			it( 'shows Max quantity after Used on, below the style controls', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, adjustableQuantity: true, maxQuantity: 5 } }
						setAttributes={ setAttributes }
					/>
				);

				const maxQuantity = await screen.findByText( 'Max quantity' );
				const fill = screen.getByTestId( 'inspector-controls' );
				const sidebar = within( fill );
				expect( sidebar.getByText( 'Used on' ) ).toAppearBefore( maxQuantity );
				expect( sidebar.getByLabelText( 'Embed as' ) ).toAppearBefore( maxQuantity );
				/* eslint-disable testing-library/no-node-access -- The rows' panel has to be the
				   fill's last child. */
				expect( fill.lastElementChild ).toBe( maxQuantity.closest( '[data-testid="panel-body"]' ) );
				/* eslint-enable testing-library/no-node-access */
			} );

			it( 'offers the four formats in order', async () => {
				render( <Edit attributes={ qrAttributes } setAttributes={ setAttributes } /> );

				const embedAs = await screen.findByLabelText( 'Embed as' );
				expect( [ ...embedAs.options ].map( o => [ o.value, o.textContent ] ) ).toEqual( [
					[ 'BUTTON', 'Single button' ],
					[ 'STACKED', 'Stacked buttons' ],
					[ 'QR', 'QR code' ],
					[ 'LINK', 'Link' ],
				] );
			} );

			it( 'offers Download beside the inspector QR code', async () => {
				render( <Edit attributes={ qrAttributes } setAttributes={ setAttributes } /> );
				await expect( screen.findByText( 'Download' ) ).resolves.toBeInTheDocument();
			} );

			it( 'writes the button text', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON', buttonText: '' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				await user.type( within( inspector ).getByLabelText( 'Button text' ), 'B' );

				expect( setAttributes ).toHaveBeenCalledWith( { buttonText: 'B' } );
			} );

			it( 'hides the style controls before a link exists', async () => {
				apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
				renderForm( { format: 'BUTTON' } );

				await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
				expect( screen.queryByLabelText( 'Embed as' ) ).not.toBeInTheDocument();
			} );

			it( 'shows the style controls once the save writes the link', async () => {
				apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );
				const form = {
					productName: 'Test Widget',
					price: '29.99',
					currencyCode: 'USD',
					format: 'LINK',
				};
				const link = 'https://www.paypal.com/paymentpage/PLB-TEST123';
				const { rerender } = render( <Edit attributes={ form } setAttributes={ setAttributes } /> );

				await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
				expect( screen.queryByLabelText( 'Embed as' ) ).not.toBeInTheDocument();
				expect( screen.getByTestId( 'paypal-button-preview' ) ).toHaveAttribute(
					'data-disabled',
					'true'
				);

				rerender(
					<Edit
						attributes={ {
							...form,
							isApiManaged: true,
							resourceId: 'PLB-TEST123',
							paymentLink: link,
						} }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByLabelText( 'URL' ) ).toHaveValue( link );
				expect( screen.getByTestId( 'paypal-button-preview' ) ).toHaveAttribute(
					'data-disabled',
					'false'
				);
			} );

			// A saved button still works while disconnected, so it stays stylable.
			it( 'keeps the style controls while PayPal is disconnected', async () => {
				apiFetch.mockResolvedValue( { connected: false, environment: 'sandbox' } );
				render( <Edit attributes={ qrAttributes } setAttributes={ setAttributes } /> );

				await expect(
					screen.findByText( /PayPal account is disconnected/ )
				).resolves.toBeInTheDocument();
				expect(
					within( screen.getByTestId( 'inspector-controls' ) ).getByLabelText( 'Embed as' )
				).toBeInTheDocument();
			} );

			// The form edits the link itself, so the style controls show in the details view only.
			it( 'hides the style controls while editing the link and shows them again on return', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();

				await openSavedForm();

				expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
				expect( screen.queryByLabelText( 'Embed as' ) ).not.toBeInTheDocument();
				expect( screen.queryByLabelText( 'Button text' ) ).not.toBeInTheDocument();

				await user.click( screen.getByRole( 'button', { name: 'Edit Button' } ) );

				expect( screen.getByLabelText( 'Embed as' ) ).toBeInTheDocument();
			} );

			// Document-wide, not scoped: a QR merchant must not see the field
			// anywhere, wherever a future change might put it.
			it( 'keeps the button text field off QR and Link', async () => {
				const { rerender } = render(
					<Edit attributes={ qrAttributes } setAttributes={ setAttributes } />
				);

				let inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByLabelText( 'Embed as' ) ).toHaveValue( 'QR' );
				expect( screen.queryByLabelText( 'Button text' ) ).not.toBeInTheDocument();

				rerender(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);

				inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByLabelText( 'Embed as' ) ).toHaveValue( 'LINK' );
				expect( screen.queryByLabelText( 'Button text' ) ).not.toBeInTheDocument();
			} );

			// Stacked buttons are styled account-wide at PayPal, so only that format
			// gets the link.
			it( 'links to the PayPal settings on stacked buttons only', async () => {
				const { rerender } = render(
					<Edit
						attributes={ { ...qrAttributes, format: 'STACKED' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				// The connection is a sandbox one, so the link stays on the sandbox
				// dashboard.
				expect(
					within( inspector ).getByRole( 'link', { name: /Edit default settings in PayPal/ } )
				).toHaveAttribute(
					'href',
					'https://www.sandbox.paypal.com/ncp/settings?initial_tab=stackedButtons'
				);

				for ( const format of [ 'BUTTON', 'QR', 'LINK' ] ) {
					rerender(
						<Edit attributes={ { ...qrAttributes, format } } setAttributes={ setAttributes } />
					);
					// Check the format changed before checking the link, so a stale
					// render cannot pass.
					const rendered = await screen.findByTestId( 'inspector-controls' );
					expect( within( rendered ).getByLabelText( 'Embed as' ) ).toHaveValue( format );
					expect( screen.queryByText( 'Edit default settings in PayPal' ) ).not.toBeInTheDocument();
				}
			} );

			// Sandbox is opt-in, so only a sandbox connection gets the sandbox dashboard.
			it.each( [
				[ 'a live merchant', 'production' ],
				[ 'an unknown environment', undefined ],
			] )( 'sends %s to the live dashboard', async ( _label, environment ) => {
				apiFetch.mockResolvedValue( { connected: true, environment } );

				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'STACKED' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				expect(
					within( inspector ).getByRole( 'link', { name: /Edit default settings in PayPal/ } )
				).toHaveAttribute(
					'href',
					'https://www.paypal.com/ncp/settings?initial_tab=stackedButtons'
				);
			} );

			// Embed as is a single choice, so a QR under the button has no home
			// anymore. The QR format draws one instead.
			it( 'offers no QR toggle', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByLabelText( 'Button text' ) ).toBeInTheDocument();
				expect( screen.queryByLabelText( 'Show QR code' ) ).not.toBeInTheDocument();
			} );

			// The button colors text and background, so its Color panel has two
			// rows; the other formats have one.
			it( 'draws a Text and a Background swatch on the button', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);

				const colorPanel = await screen.findByTestId( 'tools-panel-Color' );
				expect( within( colorPanel ).getByTestId( 'color-Text' ) ).toBeInTheDocument();
				expect( within( colorPanel ).getByTestId( 'color-Background' ) ).toBeInTheDocument();
			} );

			it( 'stores the button text and background colors separately', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByTestId( 'tools-panel-Color' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByTestId( 'color-Text' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { buttonTextColor: '#111111' } );

				await user.click( screen.getByTestId( 'color-Background' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { buttonBackgroundColor: '#111111' } );
			} );

			// Reset All clears every row in the panel, not just the last one set.
			it( 'clears both button colors at once', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ {
							...qrAttributes,
							format: 'BUTTON',
							buttonTextColor: '#1e1e1e',
							buttonBackgroundColor: '#ffd140',
						} }
						setAttributes={ setAttributes }
					/>
				);
				const colorPanel = await screen.findByTestId( 'tools-panel-Color' );

				// The panel's own Reset All, not the per-swatch clear — one write
				// covering every key the format owns is what the panel promises.
				await user.click( within( colorPanel ).getByTestId( 'tools-panel-reset' ) );

				expect( setAttributes ).toHaveBeenCalledWith( {
					buttonTextColor: '',
					buttonBackgroundColor: '',
				} );
			} );

			// The swatch would fill in and change nothing: both renderers drop the
			// background under Outline, because the transparent one comes from CSS.
			it( 'drops the background swatch and the contrast warning under Outline', async () => {
				// Both colors set: the real ContrastChecker draws nothing without them.
				const colored = {
					...qrAttributes,
					format: 'BUTTON',
					buttonTextColor: '#1e1e1e',
					buttonBackgroundColor: '#ffd140',
				};
				const { rerender } = render(
					<Edit
						attributes={ { ...colored, buttonStyle: 'fill' } }
						setAttributes={ setAttributes }
					/>
				);

				let inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByTestId( 'color-Background' ) ).toBeInTheDocument();
				expect( within( inspector ).getByTestId( 'contrast-checker' ) ).toBeInTheDocument();

				rerender(
					<Edit
						attributes={ { ...colored, buttonStyle: 'outline' } }
						setAttributes={ setAttributes }
					/>
				);

				inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByTestId( 'color-Text' ) ).toBeInTheDocument();
				expect( within( inspector ).queryByTestId( 'color-Background' ) ).not.toBeInTheDocument();
				expect( within( inspector ).queryByTestId( 'contrast-checker' ) ).not.toBeInTheDocument();
			} );

			// The row is hidden under Outline, but the value behind it is not — Reset
			// All has to clear it or it comes back when the merchant picks Fill again.
			it( 'clears the hidden background color under Outline', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ {
							...qrAttributes,
							format: 'BUTTON',
							buttonStyle: 'outline',
							buttonBackgroundColor: '#ffd140',
						} }
						setAttributes={ setAttributes }
					/>
				);
				const colorPanel = await screen.findByTestId( 'tools-panel-Color' );

				await user.click( within( colorPanel ).getByTestId( 'tools-panel-reset' ) );

				expect( setAttributes ).toHaveBeenCalledWith( {
					buttonTextColor: '',
					buttonBackgroundColor: '',
				} );
			} );

			// The peer formats both have this; without it a wrong fontSizeKey on the
			// button's TypographyPanel ships green.
			it( 'writes the button font size, and clears it on reset', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByTestId( 'font-size' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByTestId( 'font-size' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { buttonFontSize: '1.5rem' } );

				await user.click( screen.getByTestId( 'font-size-reset' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { buttonFontSize: undefined } );
			} );

			it( 'hands the contrast checker both button colors', async () => {
				render(
					<Edit
						attributes={ {
							...qrAttributes,
							format: 'BUTTON',
							buttonTextColor: '#1e1e1e',
							buttonBackgroundColor: '#ffd140',
						} }
						setAttributes={ setAttributes }
					/>
				);

				const checker = await screen.findByTestId( 'contrast-checker' );
				expect( checker ).toHaveAttribute( 'data-text', '#1e1e1e' );
				expect( checker ).toHaveAttribute( 'data-background', '#ffd140' );
			} );

			// LINK and QR pass no ownedKeys, so they reset from the rows on screen.
			it( 'clears the link color from its own panel', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK', linkColor: '#1e1e1e' } }
						setAttributes={ setAttributes }
					/>
				);
				const colorPanel = await screen.findByTestId( 'tools-panel-Color' );

				await user.click( within( colorPanel ).getByTestId( 'tools-panel-reset' ) );

				expect( setAttributes ).toHaveBeenCalledWith( { linkColor: '' } );
			} );

			it( 'offers Fill and Outline on the button, and defaults to Fill', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				const toggle = within( inspector ).getByTestId( 'toggle-group-Styles' );
				expect( toggle ).toHaveAttribute( 'data-value', 'fill' );

				await user.click( within( toggle ).getByText( 'Outline' ) );

				expect( setAttributes ).toHaveBeenCalledWith( { buttonStyle: 'outline' } );
			} );

			// Fill/Outline is the button's alone — a QR or a link has no face to
			// fill. Queried document-wide so the test still works if the panel moves.
			it( 'keeps the Styles panel off QR and Link', async () => {
				const { rerender } = render(
					<Edit attributes={ qrAttributes } setAttributes={ setAttributes } />
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();
				expect( screen.queryByTestId( 'toggle-group-Styles' ) ).not.toBeInTheDocument();

				rerender(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);
				expect( screen.queryByTestId( 'toggle-group-Styles' ) ).not.toBeInTheDocument();
			} );

			// Edit gets only the attributes passed here, so the block.json default is set by hand.
			it( 'starts with the attribution line on and toggles it off', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON', buttonShowPoweredBy: true } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				const checkbox = within( inspector ).getByLabelText( 'Show "Powered by PayPal"' );
				expect( checkbox ).toBeChecked();

				await user.click( checkbox );

				expect( setAttributes ).toHaveBeenCalledWith( { buttonShowPoweredBy: false } );
			} );

			// Only the button format offers the choice; the QR draws the code and its
			// caption and nothing else.
			it( 'keeps the attribution checkbox off QR and Link', async () => {
				const { rerender } = render(
					<Edit attributes={ qrAttributes } setAttributes={ setAttributes } />
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();
				expect( screen.queryByLabelText( 'Show "Powered by PayPal"' ) ).not.toBeInTheDocument();

				rerender(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);
				expect( screen.queryByLabelText( 'Show "Powered by PayPal"' ) ).not.toBeInTheDocument();
			} );

			it( 'shows the button panels', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				const titles = within( inspector )
					.getAllByTestId( 'panel-body' )
					.map( body => body.getAttribute( 'data-title' ) );

				// The Color panel is a ToolsPanel, so it is found by testid.
				expect( within( inspector ).getByTestId( 'tools-panel-Color' ) ).toBeInTheDocument();
				expect( titles ).toEqual(
					expect.arrayContaining( [ 'Styles', 'Width Settings', 'Typography', 'Border Settings' ] )
				);
				expect( titles ).not.toContain( 'PayPal Connection' );
			} );

			// The Light / Auto / Dark preset only ever changed the editor — the
			// published page never emitted data-color-scheme — so it is gone.
			it( 'offers no color scheme preset', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);

				// Positive control: Embed as is there.
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();
				const sidebar = within( screen.getByTestId( 'inspector-controls' ) );
				expect( sidebar.queryByText( 'Light' ) ).not.toBeInTheDocument();
				expect( sidebar.queryByText( 'Auto' ) ).not.toBeInTheDocument();
				expect( sidebar.queryByText( 'Dark' ) ).not.toBeInTheDocument();
			} );

			// The inspector's copy shows the caption too, so the merchant sees what
			// they typed without going back to the canvas.
			it( 'captions the inspector QR code, and drops it with the toggle', async () => {
				const { rerender } = render(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: true, qrCaption: 'Scan to pay' } }
						setAttributes={ setAttributes }
					/>
				);

				let inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByText( 'Scan to pay' ) ).toBeInTheDocument();

				rerender(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: false, qrCaption: 'Scan to pay' } }
						setAttributes={ setAttributes }
					/>
				);

				inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByText( 'Download' ) ).toBeInTheDocument();
				expect( within( inspector ).queryByText( 'Scan to pay' ) ).not.toBeInTheDocument();
			} );

			// A fresh QR block draws a bare code; the caption is opt-in.
			it( 'starts with the caption off', async () => {
				render( <Edit attributes={ qrAttributes } setAttributes={ setAttributes } /> );
				const inspector = await screen.findByTestId( 'inspector-controls' );

				expect( within( inspector ).getByLabelText( 'Show text under QR code' ) ).not.toBeChecked();
				expect( within( inspector ).queryByLabelText( 'Caption' ) ).not.toBeInTheDocument();
			} );

			it( 'toggles the caption off', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: true } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByLabelText( 'Show text under QR code' ) );

				expect( setAttributes ).toHaveBeenCalledWith( { qrShowCaption: false } );
			} );

			it( 'drops Color and Typography when the caption is off', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: false } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();

				expect( screen.queryByTestId( 'tools-panel-Color' ) ).not.toBeInTheDocument();
				expect( screen.queryByTestId( 'color-dropdown' ) ).not.toBeInTheDocument();
				expect( screen.queryByTestId( 'font-size' ) ).not.toBeInTheDocument();
				// Width and Border do not depend on the caption.
				expect( panel( 'Width Settings' ) ).toBeInTheDocument();
				expect( panel( 'Border Settings' ) ).toBeInTheDocument();
			} );

			it( 'adds Color and Typography when the caption is on', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: true } }
						setAttributes={ setAttributes }
					/>
				);

				// The dropdown renders a ToolsPanelItem, so without a ToolsPanel
				// around it the whole panel silently draws nothing.
				const colorPanel = await screen.findByTestId( 'tools-panel-Color' );
				expect( within( colorPanel ).getByTestId( 'color-dropdown' ) ).toBeInTheDocument();
				expect( screen.getByTestId( 'font-size' ) ).toBeInTheDocument();
			} );

			it( 'stores the caption color, and clears it', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: true } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByTestId( 'tools-panel-Color' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByTestId( 'color-Text' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { captionColor: '#111111' } );

				// The real control clears by calling back with no argument at all.
				await user.click( screen.getByTestId( 'color-clear' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { captionColor: '' } );
			} );

			it( 'stores the caption size with its unit, and clears it', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, qrShowCaption: true } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByTestId( 'font-size' ) ).resolves.toBeInTheDocument();

				// The unit comes with it — a bare number would not render on the
				// published page, where the value is used verbatim.
				await user.click( screen.getByTestId( 'font-size' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { captionFontSize: '1.5rem' } );

				await user.click( screen.getByTestId( 'font-size-reset' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { captionFontSize: undefined } );
			} );

			it( 'gives the QR a margin control and the button none', async () => {
				// Margin belongs to the QR panel only; the button panel is radius
				// and stroke.
				const { unmount } = render(
					<Edit attributes={ qrAttributes } setAttributes={ setAttributes } />
				);
				await expect( screen.findByTestId( 'spacing-Margin' ) ).resolves.toBeInTheDocument();
				unmount();

				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'BUTTON' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();
				expect( panel( 'Border Settings' ) ).toBeInTheDocument();
				expect( screen.queryByTestId( 'spacing-Margin' ) ).not.toBeInTheDocument();
				// Radius and stroke still belong to the button.
				expect( screen.getByTestId( 'border-radius' ) ).toBeInTheDocument();
				expect( screen.getByTestId( 'border-Stroke' ) ).toBeInTheDocument();
			} );

			it( 'writes the link text', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK', linkText: '' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				await user.type( within( inspector ).getByLabelText( 'Link text' ), 'B' );

				expect( setAttributes ).toHaveBeenCalledWith( { linkText: 'B' } );
			} );

			// LINK is the only format with a URL, so this is the one place in the
			// block a merchant can copy it.
			it( 'offers the attributed payment URL and a Copy button for LINK', async () => {
				// The BN code rides the connection response, not the block.
				apiFetch.mockResolvedValue( {
					connected: true,
					environment: 'sandbox',
					partner_attribution_id: 'BN-TEST',
				} );
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				// The BN code has to be on it: a merchant shares this link
				// directly, so it must attribute the same way the anchor does.
				await waitFor( () =>
					expect( within( inspector ).getByLabelText( 'URL' ).value ).toContain( 'at_code=BN-TEST' )
				);
				expect( within( inspector ).getByLabelText( 'URL' ).value ).toContain(
					'paypal.com/paymentpage/PLB-TEST123'
				);
				expect( within( inspector ).getByText( 'Copy' ) ).toBeInTheDocument();
			} );

			it( 'copies the attributed URL and goes back to Copy', async () => {
				jest.useFakeTimers();
				const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
				apiFetch.mockResolvedValue( {
					connected: true,
					environment: 'sandbox',
					partner_attribution_id: 'BN-TEST',
				} );
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				await waitFor( () =>
					expect( within( inspector ).getByLabelText( 'URL' ).value ).toContain( 'at_code=BN-TEST' )
				);

				await user.click( within( inspector ).getByText( 'Copy' ) );

				// The clipboard gets the same attributed URL the field shows.
				expect( mockCopiedText.last ).toBe( within( inspector ).getByLabelText( 'URL' ).value );
				expect( within( inspector ).getByText( 'Copied!' ) ).toBeInTheDocument();

				// The label goes back on its own rather than sticking at "Copied!".
				await act( async () => {
					jest.advanceTimersByTime( 2000 );
				} );
				expect( within( inspector ).getByText( 'Copy' ) ).toBeInTheDocument();
			} );

			it( 'restarts the confirmation when Copy is clicked twice', async () => {
				jest.useFakeTimers();
				const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				await user.click( within( inspector ).getByText( 'Copy' ) );

				// Most of the way through the first window, then copy again.
				await act( async () => {
					jest.advanceTimersByTime( 1500 );
				} );
				await user.click( within( inspector ).getByText( 'Copied!' ) );

				// The first timer would have fired by now; the second one has not.
				await act( async () => {
					jest.advanceTimersByTime( 1000 );
				} );
				expect( within( inspector ).getByText( 'Copied!' ) ).toBeInTheDocument();

				await act( async () => {
					jest.advanceTimersByTime( 1000 );
				} );
				expect( within( inspector ).getByText( 'Copy' ) ).toBeInTheDocument();
			} );

			// The panels are shared with the QR caption, so the thing worth
			// asserting is which attributes they write - wiring LINK to the
			// caption's would draw identical controls.
			it( 'stores the link color, and clears it', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByTestId( 'tools-panel-Color' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByTestId( 'color-Link text' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { linkColor: '#111111' } );

				await user.click( screen.getByTestId( 'color-clear' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { linkColor: '' } );
			} );

			it( 'stores the link size with its unit, and clears it', async () => {
				const user = userEvent.setup();
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByTestId( 'font-size' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByTestId( 'font-size' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { linkFontSize: '1.5rem' } );

				await user.click( screen.getByTestId( 'font-size-reset' ) );
				expect( setAttributes ).toHaveBeenCalledWith( { linkFontSize: undefined } );
			} );

			it( 'gives LINK no button text or caption field', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				// Positive control: the link's own field is there.
				expect( within( inspector ).getByLabelText( 'Link text' ) ).toBeInTheDocument();
				expect( within( inspector ).queryByLabelText( 'Button text' ) ).not.toBeInTheDocument();
				expect(
					within( inspector ).queryByLabelText( 'Show text under QR code' )
				).not.toBeInTheDocument();
			} );

			it( 'gives LINK no Width or Border panel', async () => {
				render(
					<Edit
						attributes={ { ...qrAttributes, format: 'LINK' } }
						setAttributes={ setAttributes }
					/>
				);
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();

				// Positive control: Typography still draws.
				expect( panel( 'Typography' ) ).toBeInTheDocument();
				expect( panel( 'Width Settings' ) ).toBeUndefined();
				expect( panel( 'Border Settings' ) ).toBeUndefined();
			} );

			/**
			 * Put a block into the busy state and hand back its sidebar fill.
			 *
			 * Hangs the delete so the busy flag is still on when it is checked.
			 *
			 * @param {object} attributes - Attributes on top of qrAttributes.
			 * @return {Element} The sidebar fill, once the controls have locked.
			 */
			const lockedControls = async attributes => {
				const user = userEvent.setup();
				apiFetch.mockImplementation( ( { method } ) =>
					'DELETE' === method
						? new Promise( () => {} )
						: Promise.resolve( { connected: true, environment: 'sandbox' } )
				);
				render(
					<Edit attributes={ { ...qrAttributes, ...attributes } } setAttributes={ setAttributes } />
				);

				const inspector = await screen.findByTestId( 'inspector-controls' );
				expect( within( inspector ).getByLabelText( 'Embed as' ) ).toBeEnabled();

				await user.click( await screen.findByTestId( 'toolbar-Delete payment button' ) );
				await user.click( screen.getByLabelText( 'I understand this cannot be undone.' ) );
				await user.click( screen.getByRole( 'button', { name: 'Delete permanently' } ) );

				await waitFor( () => {
					expect( within( inspector ).getByLabelText( 'Embed as' ) ).toBeDisabled();
				} );

				return inspector;
			};

			// Embed as and the per-format fields share one busy flag, so a request
			// in flight locks them all.
			it( 'locks embed as and button text while a request is in flight', async () => {
				const inspector = await lockedControls( { format: 'BUTTON' } );

				expect( within( inspector ).getByLabelText( 'Button text' ) ).toBeDisabled();
			} );

			it( 'locks the link text and Copy while a request is in flight', async () => {
				const inspector = await lockedControls( { format: 'LINK' } );

				expect( within( inspector ).getByLabelText( 'Link text' ) ).toBeDisabled();
				expect( within( inspector ).getByText( 'Copy' ) ).toBeDisabled();
			} );

			it( 'locks the caption controls while a request is in flight', async () => {
				const inspector = await lockedControls( { format: 'QR', qrShowCaption: true } );

				expect( within( inspector ).getByLabelText( 'Show text under QR code' ) ).toBeDisabled();
				expect( within( inspector ).getByLabelText( 'Caption' ) ).toBeDisabled();
			} );

			it( 'stores a width preset', async () => {
				const user = userEvent.setup();
				render( <Edit attributes={ qrAttributes } setAttributes={ setAttributes } /> );
				await expect( screen.findByLabelText( 'Embed as' ) ).resolves.toBeInTheDocument();

				await user.click( screen.getByText( '50%' ) );

				expect( setAttributes ).toHaveBeenCalledWith( { blockWidth: '50%' } );
			} );
		} );

		it( 'offers Edit, Change item and Delete in the toolbar when a button exists', async () => {
			render(
				<Edit
					attributes={ {
						isApiManaged: true,
						resourceId: 'PLB-TEST123',
						paymentLink: 'https://www.paypal.com/paymentpage/PLB-TEST123',
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect(
				screen.findByTestId( 'toolbar-Delete payment button' )
			).resolves.toBeInTheDocument();
			expect(
				within( screen.getByTestId( 'block-controls' ) )
					.getAllByRole( 'button' )
					.map( button => button.textContent )
			).toEqual( [ 'Edit', 'Change item', 'Delete payment button' ] );
			expect( screen.queryByTestId( 'toolbar-Preview' ) ).not.toBeInTheDocument();
		} );

		// The sidebar opens on the link's details and the canvas draws the button;
		// the form is a menu click away, and the preview stays either way.
		it( 'opens on the link details, with the form behind Edit', async () => {
			const user = userEvent.setup();
			render(
				<Edit
					attributes={ {
						isApiManaged: true,
						resourceId: 'PLB-TEST123',
						paymentLink: 'https://www.paypal.com/paymentpage/PLB-TEST123',
						productName: 'Test Widget',
						price: '29.99',
						currencyCode: 'USD',
					} }
					setAttributes={ setAttributes }
				/>
			);

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( screen.getByTestId( 'paypal-button-preview' ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();

			await openSavedForm();

			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.getByTestId( 'paypal-button-preview' ) ).toBeInTheDocument();
			expect( screen.queryByText( 'Hosted ID' ) ).not.toBeInTheDocument();

			await user.click( screen.getByRole( 'button', { name: 'Edit Button' } ) );

			expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Link details', () => {
		const resourcePath = '/wpcom/v2/paypal/buttons/PLB-DETAIL1';
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-DETAIL1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-DETAIL1',
			productName: 'Croissant',
			price: '12.00',
			currencyCode: 'EUR',
		};

		/**
		 * Answer the connection check as connected and the payment read with this resource.
		 *
		 * @param {object} resource - What reading the link back returns, or the error it fails with.
		 * @param {string} outcome  - 'resolve' or 'reject'.
		 */
		function mockResource( resource, outcome = 'resolve' ) {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === resourcePath ) {
					return Promise[ outcome ]( resource );
				}
				return Promise.resolve( {} );
			} );
		}

		/**
		 * The value shown beside a details label.
		 *
		 * @param {string} label - The label, e.g. 'Created'.
		 * @return {string} The text of the value.
		 */
		const detail = label => screen.getByText( label ).nextElementSibling.textContent;

		it( 'names the link, its price, and what PayPal and the site know about it', async () => {
			mockResource( {
				id: 'PLB-DETAIL1',
				create_time: '2026-09-01T10:00:00Z',
				embeds: 2,
				attributes: saved,
			} );

			render( <Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" /> );

			await expect(
				screen.findByRole( 'heading', { name: 'Croissant' } )
			).resolves.toBeInTheDocument();
			expect( screen.getByText( '€12.00' ) ).toBeInTheDocument();
			await waitFor( () => expect( detail( 'Created' ) ).toContain( '2026' ) );
			// The hosted button id, as PayPal shows it: the resource id without its prefix.
			expect( detail( 'Hosted ID' ) ).toBe( 'DETAIL1' );
			expect( detail( 'Used on' ) ).toBe( '2 published posts' );
			expect( screen.queryByText( 'Max quantity' ) ).not.toBeInTheDocument();
			expect( screen.getByTestId( 'dropdown-menu' ) ).toHaveAttribute(
				'aria-label',
				'Payment button options'
			);
		} );

		it( 'counts one post in the singular, and shows the maximum quantity when buyers can pick one', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 1, attributes: saved } );

			render(
				<Edit
					attributes={ { ...saved, adjustableQuantity: true, maxQuantity: 5 } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			await waitFor( () => expect( detail( 'Used on' ) ).toBe( '1 published post' ) );
			expect( detail( 'Max quantity' ) ).toBe( '5' );
		} );

		it( 'starts from the lowest option price when the options carry the prices', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );

			render(
				<Edit
					attributes={ {
						...saved,
						price: '',
						variantsEnabled: true,
						variants: {
							dimensions: [
								{
									_key: 'g1',
									name: 'Size',
									primary: true,
									options: [
										{
											_key: 'o1',
											label: 'Small',
											unit_amount: { value: '3.50', currency_code: 'EUR' },
										},
										{
											_key: 'o2',
											label: 'Large',
											unit_amount: { value: '2.50', currency_code: 'EUR' },
										},
									],
								},
							],
						},
					} }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			await expect( screen.findByText( 'From €2.50' ) ).resolves.toBeInTheDocument();
		} );

		it( 'leaves the date and the count blank until the link is read back, and when it cannot be', async () => {
			mockResource( { code: 'paypal_api_resource_not_found', data: { status: 404 } }, 'reject' );

			render( <Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" /> );

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			await waitFor( () =>
				expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { path: resourcePath } ) )
			);
			expect( detail( 'Created' ) ).toBe( '—' );
			expect( detail( 'Used on' ) ).toBe( '—' );
		} );

		const longId = 'abcdefghi1'.repeat( 6 );

		// A closed form would hide the error, and the details view has nowhere to show it.
		it.each( [
			// Blanked in the block. PayPal still has the name.
			[ 'Product Name', { productName: '' }, saved, 'Product name is required.' ],
			// A link made at PayPal can carry an id over 50 characters.
			[
				'Product ID (optional)',
				{ productId: longId },
				{ ...saved, productId: longId },
				OVER_LIMIT,
			],
		] )(
			'opens on the form when the saved link has something to fix, and says what is wrong in %s',
			async ( label, overrides, readBack, message ) => {
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: readBack } );

				render(
					<Edit
						attributes={ { ...saved, ...overrides } }
						setAttributes={ setAttributes }
						clientId="a"
					/>
				);

				await expect( screen.findByLabelText( label ) ).resolves.toBeInTheDocument();
				expect( screen.queryByText( 'Hosted ID' ) ).not.toBeInTheDocument();
				// Nothing has been touched yet, and a saved link still says what is wrong.
				expect( control( label ).getByText( message ) ).toBeInTheDocument();
				// The real panel shows the message only while open.
				expect( panelHolding( screen.getByTestId( `control-${ label }` ) ) ).toHaveAttribute(
					'data-initial-open',
					'true'
				);
			}
		);

		it( 'opens Product Options and keeps Checkout Options closed on a saved link whose Product ID is too long', async () => {
			const productId = 'x'.repeat( 60 );
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: { ...saved, productId } } );

			render(
				<Edit attributes={ { ...saved, productId } } setAttributes={ setAttributes } clientId="a" />
			);

			await expect(
				screen.findByLabelText( 'Product ID (optional)' )
			).resolves.toBeInTheDocument();
			expect( panel( 'Product Options' ) ).toHaveAttribute( 'data-initial-open', 'true' );
			expect( panel( 'Checkout Options' ) ).toHaveAttribute( 'data-initial-open', 'false' );
		} );

		// The screen is chosen when the block first sees the link. Chosen per render, the
		// details would replace the form on the keystroke that fixes the error.
		it( 'stays on the form while the merchant fixes what is wrong', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );

			const { rerender } = render(
				<Edit
					attributes={ { ...saved, productName: '' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();

			// setAttributes is a mock, so the merchant's typing arrives as a rerender.
			rerender( <Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" /> );

			expect( screen.getByLabelText( 'Product Name' ) ).toHaveValue( 'Croissant' );
			expect( screen.queryByText( 'Hosted ID' ) ).not.toBeInTheDocument();
		} );

		// A link can break after the block has seen it - an undo, or the read writing back
		// a value that does not validate - and the details have nowhere to show an error.
		it( 'opens the form when a saved link turns invalid later', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );

			const { rerender } = render(
				<Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" />
			);

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();

			rerender(
				<Edit
					attributes={ { ...saved, productName: '' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			expect( screen.getByText( 'Product name is required.' ) ).toBeInTheDocument();
		} );

		// The payment is written with the post, so going back discards nothing and the
		// merchant is not held on a form they may not be able to finish.
		it( 'lets a saved link with something to fix go back to its details', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );

			render(
				<Edit
					attributes={ { ...saved, productName: '' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			const back = await screen.findByRole( 'button', { name: 'Edit Button' } );
			expect( back ).toBeEnabled();
			// A variant would paint the button the admin accent instead of the default near-black.
			expect( back ).not.toHaveAttribute( 'data-variant' );

			await userEvent.setup().click( back );

			expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();
		} );

		it( 'offers no way back to details before the link exists', async () => {
			apiFetch.mockResolvedValue( { connected: true, environment: 'sandbox' } );

			renderForm();

			await expect( screen.findByLabelText( 'Product Name' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Edit Button' } ) ).not.toBeInTheDocument();
		} );

		it( 'has no PayPal Connection panel in the details or the form', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );

			render( <Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" /> );

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( panel( 'PayPal Connection' ) ).toBeUndefined();
			await openSavedForm();

			expect( panel( 'Details' ) ).toBeInTheDocument();
			expect( panel( 'Product Options' ) ).toBeInTheDocument();
			expect( panel( 'Checkout Options' ) ).toBeInTheDocument();
			expect( panel( 'URL Redirect' ) ).toBeInTheDocument();
			expect( panel( 'PayPal Connection' ) ).toBeUndefined();
		} );

		// The form was open for the link that has just been replaced, so it closes with it.
		it( 'returns to the details when the block is pointed at another link', async () => {
			mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );

			const { rerender } = render(
				<Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" />
			);

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			await openSavedForm();
			expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();

			rerender(
				<Edit
					attributes={ { ...saved, resourceId: 'PLB-DETAIL2' } }
					setAttributes={ setAttributes }
					clientId="a"
				/>
			);

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Product Name' ) ).not.toBeInTheDocument();
		} );

		// The payment is written with the post, so leaving the form with changes
		// asks whether to save the post now or put the link back.
		describe( 'Changes made', () => {
			const edited = { ...saved, productName: 'Pain au chocolat' };

			/**
			 * Open a saved link's form and change its name. setAttributes is a mock,
			 * so the edit arrives as a rerender.
			 *
			 * @param {object} user       - userEvent instance.
			 * @param {object} attributes - What the form holds after the edit.
			 * @return {object} Testing Library render result.
			 */
			const editForm = async ( user, attributes = edited ) => {
				const view = render(
					<Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" />
				);
				await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
				await openSavedForm();
				view.rerender(
					<Edit attributes={ attributes } setAttributes={ setAttributes } clientId="a" />
				);
				return view;
			};

			const back = () => screen.getByRole( 'button', { name: 'Edit Button' } );

			// The sync skips a body it already sent, and that memo outlives a test.
			beforeEach( forgetSyncedRequests );

			/**
			 * Like mockResource(), with the link's PUT answered separately.
			 *
			 * @param {Promise} put - What the PUT settles with.
			 * @return {Function} The apiFetch mock.
			 */
			const mockSave = put =>
				apiFetch.mockImplementation( ( { path, method } ) => {
					if ( path.endsWith( '/connection' ) ) {
						return Promise.resolve( { connected: true, environment: 'sandbox' } );
					}
					if ( path === resourcePath ) {
						return 'PUT' === method
							? put
							: Promise.resolve( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
					}
					return Promise.resolve( {} );
				} );

			const putRequests = () =>
				apiFetch.mock.calls.filter( ( [ { method } ] ) => 'PUT' === method );

			it( 'goes straight back when nothing changed', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user, saved );

				await user.click( back() );

				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
			} );

			it( 'asks before leaving the form with unsaved changes', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );

				await user.click( back() );

				const dialog = screen.getByRole( 'dialog', { name: 'Changes made' } );
				expect( within( dialog ).getByText( /save before leaving/ ) ).toBeInTheDocument();
				expect( within( dialog ).getByRole( 'button', { name: 'Save' } ) ).toBeEnabled();
				expect( within( dialog ).getByRole( 'button', { name: 'Don’t save' } ) ).toBeEnabled();
				expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			} );

			it( 'puts the link back as it was on Don’t save, and shows the details', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );

				await user.click( back() );
				await user.click( screen.getByRole( 'button', { name: 'Don’t save' } ) );

				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { productName: 'Croissant', price: '12.00' } )
				);
				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( putRequests() ).toHaveLength( 0 );
			} );

			it( 'sends the changes to PayPal on Save, and shows the details once it has them', async () => {
				const user = userEvent.setup();
				let finishSave;
				mockSave( new Promise( resolve => ( finishSave = resolve ) ) );
				await editForm( user );

				await user.click( back() );
				await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

				expect( putRequests() ).toHaveLength( 1 );
				expect( putRequests()[ 0 ][ 0 ].data.line_items[ 0 ].name ).toBe( 'Pain au chocolat' );
				const dialog = screen.getByRole( 'dialog', { name: 'Changes made' } );
				expect( within( dialog ).getByRole( 'button', { name: 'Save' } ) ).toBeDisabled();
				expect( within( dialog ).getByRole( 'button', { name: 'Don’t save' } ) ).toBeDisabled();
				// Neither the X nor Escape closes the dialog mid-save.
				await user.click( screen.getByTestId( 'modal-close' ) );
				expect( screen.getByRole( 'dialog', { name: 'Changes made' } ) ).toBeInTheDocument();

				finishSave( { id: 'PLB-DETAIL1' } );

				await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( mockToast ).toHaveBeenCalledWith(
					'success',
					'Payment button changes saved.',
					'jetpack-paypal-saved'
				);
				expect( setAttributes ).not.toHaveBeenCalled();
			} );

			it( 'saves from the form’s own button and shows the details, with no dialog', async () => {
				const user = userEvent.setup();
				mockSave( Promise.resolve( { id: 'PLB-DETAIL1' } ) );
				await editForm( user );

				await user.click( screen.getByRole( 'button', { name: 'Save payment button' } ) );

				await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( putRequests() ).toHaveLength( 1 );
			} );

			// A form with an error still leaves, but only by discarding.
			it.each( [
				[ 'an emptied product name', { productName: '' } ],
				[ 'a malformed return URL', { returnUrl: 'example.com/thanks' } ],
			] )( 'offers Don’t save alone while the form has %s', async ( _label, change ) => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user, { ...saved, ...change } );

				expect( back() ).toBeEnabled();
				await user.click( back() );

				const dialog = screen.getByRole( 'dialog', { name: 'Changes made' } );
				expect( within( dialog ).getByRole( 'button', { name: 'Save' } ) ).toBeDisabled();
				expect( within( dialog ).getByRole( 'button', { name: 'Don’t save' } ) ).toBeEnabled();
			} );

			it( 'keeps the form and the changes when the dialog is closed', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );

				await user.click( back() );
				await user.click( screen.getByTestId( 'modal-close' ) );

				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
				expect( setAttributes ).not.toHaveBeenCalled();
				expect( putRequests() ).toHaveLength( 0 );
			} );

			it( 'goes straight back once the post is saved from the toolbar', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );

				await act( () => postSaved() );
				await user.click( back() );

				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
			} );

			it( 'puts back only the changes since the post save on Don’t save, and shows the details', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				const view = await editForm( user );
				await act( () => postSaved() );
				// The merchant changes the price after the save.
				view.rerender(
					<Edit
						attributes={ { ...edited, price: '14.00' } }
						setAttributes={ setAttributes }
						clientId="a"
					/>
				);

				await user.click( back() );
				await user.click( screen.getByRole( 'button', { name: 'Don’t save' } ) );

				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { productName: 'Pain au chocolat', price: '12.00' } )
				);
				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( putRequests() ).toHaveLength( 0 );
			} );

			it( 'asks after an autosave, and Don’t save puts back what the form opened with', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );

				await act( () => postSaved( { isAutosave: true } ) );
				await user.click( back() );

				expect( screen.getByRole( 'dialog', { name: 'Changes made' } ) ).toBeInTheDocument();
				await user.click( screen.getByRole( 'button', { name: 'Don’t save' } ) );
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { productName: 'Croissant', price: '12.00' } )
				);
				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( putRequests() ).toHaveLength( 0 );
			} );

			it( 'keeps the form and the dialog when PayPal refuses the changes', async () => {
				const user = userEvent.setup();
				mockSave( Promise.reject( { code: 'paypal_error', message: 'Price too low.' } ) );
				await editForm( user );

				await user.click( back() );
				await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

				await waitFor( () =>
					expect( mockToast ).toHaveBeenCalledWith(
						'error',
						expect.stringContaining( 'Price too low.' ),
						'jetpack-paypal-sync-a'
					)
				);
				const dialog = screen.getByRole( 'dialog', { name: 'Changes made' } );
				expect( within( dialog ).getByRole( 'button', { name: 'Save' } ) ).toBeEnabled();
				expect( within( dialog ).getByRole( 'button', { name: 'Don’t save' } ) ).toBeEnabled();
				expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			} );

			it( 'closes the dialog and shows the details when the post saves', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );
				await user.click( back() );

				await act( () => postSaved() );

				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( setAttributes ).not.toHaveBeenCalled();
				expect( putRequests() ).toHaveLength( 0 );
			} );

			it( 'keeps the dialog open through an autosave', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user );
				await user.click( back() );

				await act( () => postSaved( { isAutosave: true } ) );

				expect( screen.getByRole( 'dialog', { name: 'Changes made' } ) ).toBeInTheDocument();
				expect( screen.getByLabelText( 'Product Name' ) ).toBeInTheDocument();
			} );

			// What PayPal sets on a read while the form is open.
			const fromPayPal = {
				integrationMode: 'BUTTON',
				scriptSrc: 'https://www.paypal.com/sdk/js?client-id=abc',
				paymentLink: 'https://www.paypal.com/ncp/payment/PLB-DETAIL1-NEW',
			};

			it( 'goes straight back when only the link, SDK URL and mode changed', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user, { ...saved, ...fromPayPal } );

				await user.click( back() );

				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( putRequests() ).toHaveLength( 0 );
			} );

			it( 'keeps PayPal’s link, SDK URL and mode on Don’t save', async () => {
				const user = userEvent.setup();
				mockResource( { id: 'PLB-DETAIL1', embeds: 0, attributes: saved } );
				await editForm( user, { ...edited, ...fromPayPal } );

				await user.click( back() );
				await user.click( screen.getByRole( 'button', { name: 'Don’t save' } ) );

				expect( setAttributes ).toHaveBeenCalledTimes( 1 );
				const [ putBack ] = setAttributes.mock.calls[ 0 ];
				expect( putBack ).toMatchObject( { productName: 'Croissant' } );
				Object.keys( fromPayPal ).forEach( key => expect( putBack ).not.toHaveProperty( key ) );
				expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
				expect( putRequests() ).toHaveLength( 0 );
			} );
		} );
	} );

	describe( 'Change item', () => {
		const listPath = '/wpcom/v2/paypal/buttons?page_size=100';
		const saved = {
			isApiManaged: true,
			resourceId: 'PLB-A1',
			paymentLink: 'https://www.paypal.com/ncp/payment/PLB-A1',
			productName: 'Croissant',
			price: '12.00',
			currencyCode: 'USD',
		};

		/**
		 * A payment resource as the list route returns it.
		 *
		 * @param {string} id   - Resource id.
		 * @param {string} name - Product name.
		 * @return {object} The resource.
		 */
		const resource = ( id, name ) => ( {
			id,
			create_time: '2026-09-01T10:00:00Z',
			payment_link: `https://www.paypal.com/ncp/payment/${ id }`,
			line_items: [ { name, unit_amount: { value: '12.00', currency_code: 'USD' } } ],
		} );

		/**
		 * Reply connected, with these links on the account and this behind each link read.
		 *
		 * @param {Array}  links      - Resources the list route returns.
		 * @param {object} attributes - What reading a link back returns, keyed by id.
		 */
		const mockLinks = ( links, attributes = {} ) => {
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === listPath ) {
					return Promise.resolve( { resources: links } );
				}
				const id = path.match( /\/buttons\/(PLB-\w+)$/ )?.[ 1 ];
				if ( id ) {
					return Promise.resolve( {
						id,
						attributes: attributes[ id ] || { ...saved, resourceId: id },
					} );
				}
				return Promise.resolve( {} );
			} );
		};

		beforeEach( () => {
			forgetSyncedRequests();
		} );

		const listRequests = () =>
			apiFetch.mock.calls.filter( ( [ request ] ) => request.path === listPath );

		/**
		 * Render the saved block as the selected one, which is when the sidebar is up.
		 *
		 * @param {object} attributes - Attributes to set on top of the saved link.
		 * @return {object} Testing Library render result.
		 */
		const renderSelected = ( attributes = {} ) =>
			render(
				<Edit
					attributes={ { ...saved, ...attributes } }
					setAttributes={ setAttributes }
					clientId="a"
					isSelected
				/>
			);

		const changeItem = () =>
			within( screen.getByTestId( 'inspector-controls' ) ).getByRole( 'button', {
				name: 'Change item',
			} );

		it( 'is greyed out while the account has no other link', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ) ] );

			renderSelected();

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			await waitFor( () => expect( changeItem() ).toBeDisabled() );
			expect( screen.getByTestId( 'toolbar-Change item' ) ).toBeDisabled();
			expect(
				within( screen.getByTestId( 'inspector-controls' ) ).getByRole( 'button', { name: 'Edit' } )
			).toBeEnabled();
		} );

		it( 'is greyed out while PayPal is disconnected', async () => {
			apiFetch.mockResolvedValue( { connected: false, environment: 'sandbox' } );

			renderSelected();

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( changeItem() ).toBeDisabled();
			expect( screen.getByTestId( 'toolbar-Change item' ) ).toBeDisabled();
			expect( listRequests() ).toHaveLength( 0 );
		} );

		it( 'reads the list once the block is selected, not for every block on the canvas', async () => {
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			const { rerender } = render(
				<Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" />
			);

			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( listRequests() ).toHaveLength( 0 );

			rerender(
				<Edit attributes={ saved } setAttributes={ setAttributes } clientId="a" isSelected />
			);

			await waitFor( () => expect( listRequests() ).toHaveLength( 1 ) );
			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			expect( screen.getByTestId( 'toolbar-Change item' ) ).toBeEnabled();
		} );

		it( 'offers the other links, without the one the block has, and goes back to the details', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			renderSelected();

			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			await user.click( changeItem() );

			expect( screen.getByText( 'Choose a button to change' ) ).toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: /Croissant/ } ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Create new' } ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'menuitem', { name: 'Duplicate' } ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Hosted ID' ) ).not.toBeInTheDocument();
			// The current button stays on the canvas while another link is picked.
			expect( screen.getByTestId( 'paypal-button-preview' ) ).toBeInTheDocument();

			await user.click( changeItem() );

			expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
			expect( setAttributes ).not.toHaveBeenCalled();
		} );

		it( 'reads the list again once a save has updated a link', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );
			renderSelected();
			await waitFor( () => expect( changeItem() ).toBeEnabled() );

			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Ficelle' ) ] );
			recordPaymentRead( 'b', 'PLB-B2' );
			await act( () =>
				syncBlocksBeforeSave(
					[
						{
							clientId: 'b',
							attributes: { ...saved, resourceId: 'PLB-B2', productName: 'Ficelle' },
						},
					],
					{
						request: () => Promise.resolve( {} ),
						updateBlockAttributes: jest.fn(),
						reportError: jest.fn(),
					}
				)
			);
			await user.click( changeItem() );

			await expect(
				screen.findByRole( 'button', { name: /Ficelle/ } )
			).resolves.toBeInTheDocument();
			expect( listRequests() ).toHaveLength( 2 );
		} );

		it( 'hides the style controls while picking another link', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			renderSelected();

			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			expect( screen.getByLabelText( 'Embed as' ) ).toBeInTheDocument();
			await user.click( changeItem() );

			expect( screen.getByText( 'Choose a button to change' ) ).toBeInTheDocument();
			expect( screen.queryByLabelText( 'Embed as' ) ).not.toBeInTheDocument();
		} );

		it( 'switches the block to the picked link, with what PayPal holds for it, and keeps the image', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ], {
				'PLB-B2': {
					isApiManaged: true,
					resourceId: 'PLB-B2',
					paymentLink: 'https://www.paypal.com/ncp/payment/PLB-B2',
					productName: 'Baguette',
					price: '3.50',
					currencyCode: 'EUR',
				},
			} );

			renderSelected( {
				taxEnabled: true,
				taxType: 'PERCENTAGE',
				taxValue: '7.5',
				imageUrl: 'https://example.com/croissant.png',
				imageId: 7,
			} );

			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			await user.click( changeItem() );
			await user.click( screen.getByRole( 'button', { name: /Baguette/ } ) );

			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( {
						isApiManaged: true,
						resourceId: 'PLB-B2',
						paymentLink: 'https://www.paypal.com/ncp/payment/PLB-B2',
						productName: 'Baguette',
						price: '3.50',
						currencyCode: 'EUR',
						// What the old link had goes back to block.json's defaults.
						taxEnabled: false,
						taxValue: '',
					} )
				)
			);
			expect( setAttributes.mock.calls[ 0 ][ 0 ] ).not.toHaveProperty( 'imageUrl' );
			expect( mockToast ).toHaveBeenCalledWith( 'success', 'Payment button updated.' );
		} );

		// The switch reads the payment, so the next save can write it.
		it( 'lets the post save write the payment it switched to', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );

			renderSelected();

			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			await user.click( changeItem() );
			await user.click( screen.getByRole( 'button', { name: /Baguette/ } ) );
			await waitFor( () =>
				expect( setAttributes ).toHaveBeenCalledWith(
					expect.objectContaining( { resourceId: 'PLB-B2' } )
				)
			);

			const request = jest.fn( () => Promise.resolve( {} ) );
			const reportHeldBack = jest.fn();
			await syncBlocksBeforeSave(
				[ { clientId: 'a', attributes: { ...saved, resourceId: 'PLB-B2' } } ],
				{ request, updateBlockAttributes: jest.fn(), reportError: jest.fn(), reportHeldBack }
			);

			expect( reportHeldBack ).not.toHaveBeenCalled();
			expect( request ).toHaveBeenCalledWith(
				expect.objectContaining( { path: '/wpcom/v2/paypal/buttons/PLB-B2', method: 'PUT' } )
			);
			// The switch read the payment, so writing it back unchanged keeps the card revision.
			expect( getCardRevision( 'PLB-B2' ) ).toBe( 0 );
		} );

		it( 'says so when the list comes back with no other link', async () => {
			const user = userEvent.setup();
			let resolveList;
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path === listPath ) {
					return new Promise( resolve => {
						resolveList = resolve;
					} );
				}
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				return Promise.resolve( { id: 'PLB-A1', attributes: saved } );
			} );

			renderSelected();

			// Still reading the list, so the menu cannot say there is nothing to switch to.
			await expect( screen.findByText( 'Hosted ID' ) ).resolves.toBeInTheDocument();
			expect( changeItem() ).toBeEnabled();
			await user.click( changeItem() );
			expect( within( panel( 'Payment button' ) ).getByTestId( 'spinner' ) ).toBeInTheDocument();

			await act( async () => resolveList( { resources: [ resource( 'PLB-A1', 'Croissant' ) ] } ) );

			expect( screen.getByText( 'Choose a button to change' ) ).toBeInTheDocument();
			expect( screen.getByText( 'No other payment buttons available.' ) ).toBeInTheDocument();
		} );

		it( 'reports a failed switch in the snackbar and keeps the block as it was', async () => {
			const user = userEvent.setup();
			apiFetch.mockImplementation( ( { path } ) => {
				if ( path.endsWith( '/connection' ) ) {
					return Promise.resolve( { connected: true, environment: 'sandbox' } );
				}
				if ( path === listPath ) {
					return Promise.resolve( {
						resources: [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ],
					} );
				}
				if ( path.endsWith( '/buttons/PLB-B2' ) ) {
					return Promise.reject( { message: 'PayPal is unavailable' } );
				}
				return Promise.resolve( { id: 'PLB-A1', attributes: saved } );
			} );

			renderSelected();

			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			await user.click( changeItem() );
			await user.click( screen.getByRole( 'button', { name: /Baguette/ } ) );

			await waitFor( () =>
				expect( mockToast ).toHaveBeenCalledWith( 'error', 'PayPal is unavailable' )
			);
			expect( setAttributes ).not.toHaveBeenCalled();
			expect( screen.getByRole( 'button', { name: /Baguette/ } ) ).toBeEnabled();
		} );

		it( 'opens the form and the sidebar from toolbar Edit, then the list from Change item', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );
			renderSelected();
			await waitFor( () => expect( changeItem() ).toBeEnabled() );
			await user.click( changeItem() );

			await user.click( screen.getByTestId( 'toolbar-Edit' ) );

			expect( screen.getByLabelText( 'Product Name' ) ).toHaveValue( 'Croissant' );
			expect( screen.queryByText( 'Choose a button to change' ) ).not.toBeInTheDocument();
			expect( mockEnableComplementaryArea ).toHaveBeenCalledWith( 'core', 'edit-post/block' );

			// Nothing changed, so no dialog.
			await user.click( screen.getByTestId( 'toolbar-Change item' ) );

			expect( screen.getByText( 'Choose a button to change' ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		} );

		it( 'opens the list and the sidebar from toolbar Change item', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );
			renderSelected();
			await waitFor( () => expect( changeItem() ).toBeEnabled() );

			await user.click( screen.getByTestId( 'toolbar-Change item' ) );

			expect( screen.getByText( 'Choose a button to change' ) ).toBeInTheDocument();
			expect( mockEnableComplementaryArea ).toHaveBeenCalledWith( 'core', 'edit-post/block' );
		} );

		it( 'asks before leaving an edited form from toolbar Change item, and X keeps the edits', async () => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );
			const view = renderSelected();
			await openSavedForm();
			view.rerender(
				<Edit
					attributes={ { ...saved, productName: 'Pain au chocolat' } }
					setAttributes={ setAttributes }
					clientId="a"
					isSelected
				/>
			);

			await user.click( screen.getByTestId( 'toolbar-Change item' ) );
			expect( screen.getByRole( 'dialog', { name: 'Changes made' } ) ).toBeInTheDocument();
			await user.click( screen.getByTestId( 'modal-close' ) );

			expect( screen.getByLabelText( 'Product Name' ) ).toHaveValue( 'Pain au chocolat' );
			// X forgets Change item, so Back then leaves for the details.
			await user.click( screen.getByRole( 'button', { name: 'Edit Button' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Don’t save' } ) );
			expect( screen.getByText( 'Hosted ID' ) ).toBeInTheDocument();
		} );

		it.each( [
			[ 'Don’t save', user => user.click( screen.getByRole( 'button', { name: 'Don’t save' } ) ) ],
			[ 'Save', user => user.click( screen.getByRole( 'button', { name: 'Save' } ) ) ],
			[ 'a post save', () => act( () => postSaved() ) ],
		] )( 'shows the list after %s in Changes made', async ( _name, answer ) => {
			const user = userEvent.setup();
			mockLinks( [ resource( 'PLB-A1', 'Croissant' ), resource( 'PLB-B2', 'Baguette' ) ] );
			const view = renderSelected();
			await openSavedForm();
			view.rerender(
				<Edit
					attributes={ { ...saved, productName: 'Pain au chocolat' } }
					setAttributes={ setAttributes }
					clientId="a"
					isSelected
				/>
			);
			await user.click( screen.getByTestId( 'toolbar-Change item' ) );

			await answer( user );

			await expect( screen.findByText( 'Choose a button to change' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'API Error Handling', () => {
		it( 'shows the API credentials instructions step when the connection check fails', async () => {
			apiFetch.mockRejectedValue( new Error( 'Network error' ) );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			// A failed check leaves partner referrals off, so the wizard opens on
			// the manual step instead of offering Connect PayPal.
			await expect( screen.findByText( /Get Your API Credentials/ ) ).resolves.toBeInTheDocument();
		} );

		it( 'sends the dashboard link to the environment being connected', async () => {
			apiFetch.mockResolvedValue( {
				connected: false,
				environment: 'sandbox',
				partner_referrals_available: false,
			} );

			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			// Sandbox credentials only exist in the sandbox app list; the live
			// dashboard shows a different set of apps.
			const link = await screen.findByRole( 'button', { name: /Open PayPal Dashboard/ } );
			expect( link ).toHaveAttribute(
				'href',
				'https://developer.paypal.com/dashboard/applications/sandbox'
			);
		} );
	} );

	describe( 'Connection Check', () => {
		it( 'calls apiFetch to check connection on mount', async () => {
			render( <Edit attributes={ {} } setAttributes={ setAttributes } /> );

			// Wait for the connection check to settle. The default mock reports
			// no partner referrals, so the wizard opens on the manual step.
			await expect( screen.findByText( /Get Your API Credentials/ ) ).resolves.toBeInTheDocument();

			expect( apiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( {
					path: '/wpcom/v2/paypal/connection',
				} )
			);
		} );
	} );
} );
