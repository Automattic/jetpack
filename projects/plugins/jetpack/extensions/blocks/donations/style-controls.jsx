import {
	ContrastChecker,
	FontSizePicker,
	InspectorControls,
	PanelColorSettings,
	__experimentalBorderRadiusControl as BorderRadiusControl, // eslint-disable-line @wordpress/no-unsafe-wp-apis
} from '@wordpress/block-editor';
import {
	BaseControl, // eslint-disable-line @wordpress/use-recommended-components -- The other labels in these panels are core's, so this one has to be too.
	BorderBoxControl,
	BoxControl,
	Button,
	PanelBody,
	PanelRow,
	__experimentalToggleGroupControl as ToggleGroupControl, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption as ToggleGroupControlOption, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToolsPanel as ToolsPanel, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToolsPanelItem as ToolsPanelItem, // eslint-disable-line @wordpress/no-unsafe-wp-apis
} from '@wordpress/components';
import { useCallback, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * The color rows of one style panel, labeled like the other controls in it.
 *
 * @param {object}   props               - Component props.
 * @param {object[]} props.colorSettings - One `label`, `value` and `onChange` per row.
 * @return {Element} The color rows.
 */
const ColorRows = ( { colorSettings } ) => (
	<div>
		<BaseControl.VisualLabel>{ __( 'Colors', 'jetpack' ) }</BaseControl.VisualLabel>
		<PanelColorSettings
			showTitle={ false }
			colorSettings={ colorSettings.map( setting => ( { ...setting, clearable: true } ) ) }
			__experimentalIsRenderedInSidebar
		/>
	</div>
);

const StyleControls = ( { attributes, setAttributes } ) => {
	const {
		activeTabBackgroundColor,
		activeTabTextColor,
		inactiveTabBackgroundColor,
		inactiveTabTextColor,
		selectedAmountBackgroundColor,
		selectedAmountTextColor,
		selectedAmountOutlineColor,
		tabsAppearance,
		tabBorderColor,
		tabFontSize,
		tabPadding,
		buttonFontSize,
		buttonPadding,
		buttonAlignment,
		buttonBorderRadius,
		amountFontSize,
		amountBorder,
		amountBorderRadius,
	} = attributes;

	// Stable setter refs so JSX props don't get a new function on every render
	// (required by react/jsx-no-bind).
	const set = useMemo( () => {
		const make = name => value => setAttributes( { [ name ]: value } );
		return {
			tabsAppearance: make( 'tabsAppearance' ),
			activeTabBackgroundColor: make( 'activeTabBackgroundColor' ),
			activeTabTextColor: make( 'activeTabTextColor' ),
			inactiveTabBackgroundColor: make( 'inactiveTabBackgroundColor' ),
			inactiveTabTextColor: make( 'inactiveTabTextColor' ),
			tabBorderColor: make( 'tabBorderColor' ),
			tabFontSize: make( 'tabFontSize' ),
			tabPadding: make( 'tabPadding' ),
			selectedAmountBackgroundColor: make( 'selectedAmountBackgroundColor' ),
			selectedAmountTextColor: make( 'selectedAmountTextColor' ),
			selectedAmountOutlineColor: make( 'selectedAmountOutlineColor' ),
			amountFontSize: make( 'amountFontSize' ),
			amountBorder: make( 'amountBorder' ),
			amountBorderRadius: make( 'amountBorderRadius' ),
			buttonFontSize: make( 'buttonFontSize' ),
			buttonPadding: make( 'buttonPadding' ),
			buttonAlignment: value => setAttributes( { buttonAlignment: value || '' } ),
			buttonBorderRadius: make( 'buttonBorderRadius' ),
		};
	}, [ setAttributes ] );

	const tabColorSettings = useMemo(
		() => [
			{
				label: __( 'Active tab text', 'jetpack' ),
				value: activeTabTextColor,
				onChange: set.activeTabTextColor,
			},
			{
				label: __( 'Active tab background', 'jetpack' ),
				value: activeTabBackgroundColor,
				onChange: set.activeTabBackgroundColor,
			},
			{
				label: __( 'Inactive tab text', 'jetpack' ),
				value: inactiveTabTextColor,
				onChange: set.inactiveTabTextColor,
			},
			{
				label: __( 'Inactive tab background', 'jetpack' ),
				value: inactiveTabBackgroundColor,
				onChange: set.inactiveTabBackgroundColor,
			},
			{
				label: __( 'Tab border', 'jetpack' ),
				value: tabBorderColor,
				onChange: set.tabBorderColor,
			},
		],
		[
			activeTabTextColor,
			activeTabBackgroundColor,
			inactiveTabTextColor,
			inactiveTabBackgroundColor,
			tabBorderColor,
			set,
		]
	);

	const amountColorSettings = useMemo(
		() => [
			{
				label: __( 'Selected text', 'jetpack' ),
				value: selectedAmountTextColor,
				onChange: set.selectedAmountTextColor,
			},
			{
				label: __( 'Selected background', 'jetpack' ),
				value: selectedAmountBackgroundColor,
				onChange: set.selectedAmountBackgroundColor,
			},
			{
				label: __( 'Selected outline', 'jetpack' ),
				value: selectedAmountOutlineColor,
				onChange: set.selectedAmountOutlineColor,
			},
		],
		[ selectedAmountTextColor, selectedAmountBackgroundColor, selectedAmountOutlineColor, set ]
	);

	const noop = useCallback( () => {}, [] );

	const resetAllTabs = useCallback( () => {
		set.tabsAppearance( 'tabs' );
		set.activeTabBackgroundColor();
		set.activeTabTextColor();
		set.inactiveTabBackgroundColor();
		set.inactiveTabTextColor();
		set.tabBorderColor();
		set.tabFontSize();
		set.tabPadding();
	}, [ set ] );

	const resetAllAmounts = useCallback( () => {
		set.selectedAmountBackgroundColor();
		set.selectedAmountTextColor();
		set.selectedAmountOutlineColor();
		set.amountFontSize();
		set.amountBorder();
		set.amountBorderRadius();
	}, [ set ] );

	const resetAllButton = useCallback( () => {
		set.buttonFontSize();
		set.buttonPadding();
		set.buttonBorderRadius();
		set.buttonAlignment( '' );
	}, [ set ] );

	// Stable hasValue / onDeselect callbacks for each ToolsPanelItem so JSX
	// props don't recreate functions on every render (react/jsx-no-bind).
	const has = useMemo(
		() => ( {
			tabsAppearance: () => tabsAppearance === 'buttons',
			tabFontSize: () => !! tabFontSize,
			tabPadding: () => !! tabPadding,
			amountFontSize: () => !! amountFontSize,
			amountBorder: () => !! amountBorder,
			amountBorderRadius: () => !! amountBorderRadius,
			buttonFontSize: () => !! buttonFontSize,
			buttonPadding: () => !! buttonPadding,
			buttonAlignment: () => !! buttonAlignment,
			buttonBorderRadius: () => !! buttonBorderRadius,
		} ),
		[
			tabsAppearance,
			tabFontSize,
			tabPadding,
			amountFontSize,
			amountBorder,
			amountBorderRadius,
			buttonFontSize,
			buttonPadding,
			buttonAlignment,
			buttonBorderRadius,
		]
	);

	const deselect = useMemo(
		() => ( {
			tabsAppearance: () => set.tabsAppearance( 'tabs' ),
			buttonAlignment: () => set.buttonAlignment( '' ),
		} ),
		[ set ]
	);

	return (
		<InspectorControls group="styles">
			<PanelBody
				title={ __( 'Tabs', 'jetpack' ) }
				initialOpen={ false }
				className="jp-donations-style-panel"
			>
				<ToolsPanel
					label={ __( 'Tab appearance', 'jetpack' ) }
					resetAll={ noop }
					headingLevel={ 3 }
					__experimentalFirstVisibleItemClass="first"
					__experimentalLastVisibleItemClass="last"
				>
					<ToolsPanelItem
						label={ __( 'Appearance', 'jetpack' ) }
						hasValue={ has.tabsAppearance }
						onDeselect={ deselect.tabsAppearance }
						isShownByDefault
					>
						<ToggleGroupControl
							label={ __( 'Appearance', 'jetpack' ) }
							value={ tabsAppearance || 'tabs' }
							onChange={ set.tabsAppearance }
							isBlock
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						>
							<ToggleGroupControlOption value="tabs" label={ __( 'Tabs', 'jetpack' ) } />
							<ToggleGroupControlOption value="buttons" label={ __( 'Buttons', 'jetpack' ) } />
						</ToggleGroupControl>
					</ToolsPanelItem>
				</ToolsPanel>
				<ColorRows colorSettings={ tabColorSettings } />
				<ContrastChecker
					backgroundColor={ activeTabBackgroundColor }
					textColor={ activeTabTextColor }
				/>
				<ContrastChecker
					backgroundColor={ inactiveTabBackgroundColor }
					textColor={ inactiveTabTextColor }
				/>
				<ToolsPanel
					label={ __( 'Tab dimensions', 'jetpack' ) }
					resetAll={ noop }
					headingLevel={ 3 }
					__experimentalFirstVisibleItemClass="first"
					__experimentalLastVisibleItemClass="last"
				>
					<ToolsPanelItem
						label={ __( 'Font size', 'jetpack' ) }
						hasValue={ has.tabFontSize }
						onDeselect={ set.tabFontSize }
						isShownByDefault
					>
						<FontSizePicker
							value={ tabFontSize }
							onChange={ set.tabFontSize }
							__nextHasNoMarginBottom={ true }
							__next40pxDefaultSize={ true }
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Padding', 'jetpack' ) }
						hasValue={ has.tabPadding }
						onDeselect={ set.tabPadding }
						isShownByDefault
					>
						<BoxControl
							label={ __( 'Padding', 'jetpack' ) }
							values={ tabPadding }
							onChange={ set.tabPadding }
							allowReset={ false }
							__next40pxDefaultSize={ true }
						/>
					</ToolsPanelItem>
				</ToolsPanel>
				<PanelRow>
					<Button variant="secondary" onClick={ resetAllTabs }>
						{ __( 'Reset', 'jetpack' ) }
					</Button>
				</PanelRow>
			</PanelBody>
			<PanelBody
				title={ __( 'Amounts', 'jetpack' ) }
				initialOpen={ false }
				className="jp-donations-style-panel"
			>
				<ColorRows colorSettings={ amountColorSettings } />
				<ContrastChecker
					backgroundColor={ selectedAmountBackgroundColor }
					textColor={ selectedAmountTextColor }
				/>
				<ToolsPanel
					label={ __( 'Amount settings', 'jetpack' ) }
					resetAll={ noop }
					headingLevel={ 3 }
					__experimentalFirstVisibleItemClass="first"
					__experimentalLastVisibleItemClass="last"
				>
					<ToolsPanelItem
						label={ __( 'Font size', 'jetpack' ) }
						hasValue={ has.amountFontSize }
						onDeselect={ set.amountFontSize }
						isShownByDefault
					>
						<FontSizePicker
							value={ amountFontSize }
							onChange={ set.amountFontSize }
							__nextHasNoMarginBottom={ true }
							__next40pxDefaultSize={ true }
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Border', 'jetpack' ) }
						hasValue={ has.amountBorder }
						onDeselect={ set.amountBorder }
						isShownByDefault
					>
						<BorderBoxControl
							label={ __( 'Border', 'jetpack' ) }
							value={ amountBorder }
							onChange={ set.amountBorder }
							enableAlpha
							enableStyle
							__next40pxDefaultSize
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Border radius', 'jetpack' ) }
						hasValue={ has.amountBorderRadius }
						onDeselect={ set.amountBorderRadius }
						isShownByDefault
					>
						<BorderRadiusControl
							values={ amountBorderRadius }
							onChange={ set.amountBorderRadius }
						/>
					</ToolsPanelItem>
				</ToolsPanel>
				<PanelRow>
					<Button variant="secondary" onClick={ resetAllAmounts }>
						{ __( 'Reset', 'jetpack' ) }
					</Button>
				</PanelRow>
			</PanelBody>
			<PanelBody
				title={ __( 'Donate button', 'jetpack' ) }
				initialOpen={ false }
				className="jp-donations-style-panel"
			>
				<ToolsPanel
					label={ __( 'Button settings', 'jetpack' ) }
					resetAll={ noop }
					headingLevel={ 3 }
					__experimentalFirstVisibleItemClass="first"
					__experimentalLastVisibleItemClass="last"
				>
					<ToolsPanelItem
						label={ __( 'Font size', 'jetpack' ) }
						hasValue={ has.buttonFontSize }
						onDeselect={ set.buttonFontSize }
						isShownByDefault
					>
						<FontSizePicker
							value={ buttonFontSize }
							onChange={ set.buttonFontSize }
							__nextHasNoMarginBottom={ true }
							__next40pxDefaultSize={ true }
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Padding', 'jetpack' ) }
						hasValue={ has.buttonPadding }
						onDeselect={ set.buttonPadding }
						isShownByDefault
					>
						<BoxControl
							label={ __( 'Padding', 'jetpack' ) }
							values={ buttonPadding }
							onChange={ set.buttonPadding }
							allowReset={ false }
							__next40pxDefaultSize={ true }
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Radius', 'jetpack' ) }
						hasValue={ has.buttonBorderRadius }
						onDeselect={ set.buttonBorderRadius }
						isShownByDefault
					>
						<BorderRadiusControl
							values={ buttonBorderRadius }
							onChange={ set.buttonBorderRadius }
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Alignment', 'jetpack' ) }
						hasValue={ has.buttonAlignment }
						onDeselect={ deselect.buttonAlignment }
						isShownByDefault
					>
						<ToggleGroupControl
							label={ __( 'Alignment', 'jetpack' ) }
							value={ buttonAlignment || '' }
							onChange={ set.buttonAlignment }
							isBlock
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						>
							<ToggleGroupControlOption value="left" label={ __( 'Left', 'jetpack' ) } />
							<ToggleGroupControlOption value="center" label={ __( 'Center', 'jetpack' ) } />
							<ToggleGroupControlOption value="right" label={ __( 'Right', 'jetpack' ) } />
							<ToggleGroupControlOption value="full" label={ __( 'Full width', 'jetpack' ) } />
						</ToggleGroupControl>
					</ToolsPanelItem>
				</ToolsPanel>
				<PanelRow>
					<Button variant="secondary" onClick={ resetAllButton }>
						{ __( 'Reset', 'jetpack' ) }
					</Button>
				</PanelRow>
			</PanelBody>
		</InspectorControls>
	);
};

export default StyleControls;
