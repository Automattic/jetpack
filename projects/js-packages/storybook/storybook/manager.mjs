import { createElement } from 'react';
import { Select } from 'storybook/internal/components';
import {
	addons,
	types,
	useGlobals,
	useStorybookApi,
	useStorybookState,
} from 'storybook/manager-api';
import theme from './theme.mjs';

addons.setConfig( {
	theme,
} );

const WIDGET_SIZES_ID = 'jetpack/premium-analytics-widget-sizes';

const WIDGET_SIZES_OPTIONS = [
	{ value: 'single', title: 'Widget: single size' },
	{ value: 'matrix', title: 'Widget: size matrix' },
	{ value: 'resizable', title: 'Widget: resizable' },
];

const WIDGET_STORY_PATHS = [ '/premium-analytics/widgets/', '/woocommerce-stats/widgets/' ];

/**
 * Whether a story is a close-up of a widget, the kind the canvas reading the
 * `widgetSizes` global frames. A story tagged `widget-dashboard` is not: it
 * mounts the real dashboard.
 *
 * @param {object} story - Entry of the story on screen.
 * @return {boolean} Whether the story follows the control.
 */
function isWidgetCloseUp( story ) {
	return (
		story?.type === 'story' &&
		WIDGET_STORY_PATHS.some( path => story.importPath?.includes( path ) ) &&
		! story.tags?.includes( 'widget-dashboard' )
	);
}

/**
 * Toolbar control for the size, or sizes, a widget story is rendered at.
 *
 * @return {object|null} The control, or nothing on a story that does not follow it.
 */
function WidgetSizesTool() {
	const api = useStorybookApi();
	const { storyId } = useStorybookState();
	const [ globals, updateGlobals ] = useGlobals();

	if ( ! isWidgetCloseUp( api.getData( storyId ) ) ) {
		return null;
	}

	return createElement(
		Select,
		{
			defaultOptions: [ globals.widgetSizes ?? 'single' ],
			options: WIDGET_SIZES_OPTIONS,
			ariaLabel: 'Widget sizes',
			tooltip: 'Widget sizes',
			onSelect: widgetSizes => updateGlobals( { widgetSizes } ),
			showSelectedOptionTitle: true,
		},
		'Widget sizes'
	);
}

// A tool rather than a `globalTypes` toolbar, which shows on every story and page.
addons.register( WIDGET_SIZES_ID, () => {
	addons.add( WIDGET_SIZES_ID, {
		title: 'Widget sizes',
		type: types.TOOL,
		match: ( { viewMode, tabId } ) => viewMode === 'story' && ! tabId,
		render: WidgetSizesTool,
	} );
} );

const MOCKED_SITE_TAG = 'mocked-site';

// One entry per trait of the mocked site a story can follow, each kept in the global it names.
const MOCKED_SITE_CONTROLS = [
	{
		name: 'sitePlan',
		title: 'Site plan',
		options: [
			{ value: 'paid', title: 'Site plan: paid' },
			{ value: 'free', title: 'Site plan: free' },
		],
	},
	{
		name: 'siteConnection',
		title: 'Site connection',
		options: [
			{ value: 'connected', title: 'Site connection: connected' },
			{ value: 'disconnected', title: 'Site connection: disconnected' },
		],
	},
];

/**
 * Toolbar control for one trait of the mocked site. A story that sets the global itself shows
 * the control locked on that value.
 *
 * @param {object} props         - The component props.
 * @param {object} props.control - An entry of `MOCKED_SITE_CONTROLS`.
 * @return {object|null} The control, or nothing on a story without the `mocked-site` tag.
 */
function MockedSiteTool( { control } ) {
	const api = useStorybookApi();
	const { storyId } = useStorybookState();
	const [ globals, updateGlobals, storyGlobals ] = useGlobals();
	const { name, title, options } = control;

	if ( ! api.getData( storyId )?.tags?.includes( MOCKED_SITE_TAG ) ) {
		return null;
	}

	return createElement(
		Select,
		{
			defaultOptions: [ globals[ name ] ?? options[ 0 ].value ],
			options,
			ariaLabel: title,
			tooltip: title,
			disabled: name in storyGlobals,
			onSelect: value => updateGlobals( { [ name ]: value } ),
			showSelectedOptionTitle: true,
		},
		title
	);
}

MOCKED_SITE_CONTROLS.forEach( control => {
	const id = `jetpack/mocked-site/${ control.name }`;

	addons.register( id, () => {
		addons.add( id, {
			title: control.title,
			type: types.TOOL,
			match: ( { viewMode, tabId } ) => viewMode === 'story' && ! tabId,
			render: () => createElement( MockedSiteTool, { control } ),
		} );
	} );
} );
