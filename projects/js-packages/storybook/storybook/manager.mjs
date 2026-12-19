import { createElement } from 'react';
import { Button, PopoverProvider, Select } from 'storybook/internal/components';
import { STORY_CHANGED } from 'storybook/internal/core-events';
import {
	addons,
	types,
	useAddonState,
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
	{
		name: 'siteDataSource',
		title: 'Site data source',
		options: [
			{ value: 'auto', title: 'Site data source: auto' },
			{ value: 'wpcom', title: 'Site data source: wpcom' },
			{ value: 'local', title: 'Site data source: local' },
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

const SERVED_REPORTS_ID = 'jetpack/mocked-site/served-reports';

// Fields and params run long, so they wrap; the other columns never do.
const SERVED_REPORTS_COLUMNS = [
	{ title: 'Report' },
	{ title: 'Fields', wraps: true },
	{ title: 'Period' },
	{ title: 'Params', wraps: true },
	{ title: 'Served by' },
];

/**
 * Toolbar summary of where the data of the story on screen came from, opening the list of the
 * reports it requested. Each report has its own source, so a story can show several.
 *
 * @return {object|null} The summary, or nothing on a story without the `mocked-site` tag.
 */
function ServedReportsTool() {
	const api = useStorybookApi();
	const { storyId } = useStorybookState();
	const [ reports ] = useAddonState( SERVED_REPORTS_ID, [] );

	if ( ! api.getData( storyId )?.tags?.includes( MOCKED_SITE_TAG ) ) {
		return null;
	}

	const answers = reports.map( ( { provider, refusal } ) =>
		[ provider ?? 'none', refusal && `(refused: ${ refusal })` ].filter( Boolean ).join( ' ' )
	);
	const summary = [ ...new Set( answers ) ].sort().join( ', ' ) || 'no request';
	const cell = ( tag, content, column ) =>
		createElement(
			tag,
			{
				key: column,
				style: {
					padding: '4px 12px',
					textAlign: 'start',
					verticalAlign: 'top',
					borderBlockStart: tag === 'td' ? '1px solid rgba( 128, 128, 128, 0.2 )' : undefined,
					...( SERVED_REPORTS_COLUMNS[ column ].wraps
						? { maxWidth: 240 }
						: { whiteSpace: 'nowrap' } ),
				},
			},
			content
		);

	return createElement(
		PopoverProvider,
		{
			ariaLabel: 'Data served by',
			popover: createElement(
				'div',
				{ style: { maxHeight: '70vh', overflowY: 'auto' } },
				createElement(
					'table',
					{ style: { borderCollapse: 'collapse' } },
					createElement(
						'thead',
						null,
						createElement(
							'tr',
							null,
							SERVED_REPORTS_COLUMNS.map( ( { title }, column ) => cell( 'th', title, column ) )
						)
					),
					createElement(
						'tbody',
						null,
						reports.map( ( { report, fields, period, params }, index ) =>
							createElement(
								'tr',
								{ key: index },
								[
									report,
									fields ?? 'all',
									period,
									params.map( param => createElement( 'div', { key: param }, param ) ),
									answers[ index ],
								].map( ( content, column ) => cell( 'td', content, column ) )
							)
						)
					)
				)
			),
		},
		createElement(
			Button,
			{ variant: 'ghost', size: 'small', ariaLabel: false, disabled: ! reports.length },
			`Data served by: ${ summary }`
		)
	);
}

addons.register( SERVED_REPORTS_ID, api => {
	// Emitted by the mocks, which know who answers each request.
	api.on( SERVED_REPORTS_ID, reports => api.setAddonState( SERVED_REPORTS_ID, reports ) );
	addons.add( SERVED_REPORTS_ID, {
		title: 'Data served by',
		type: types.TOOL,
		match: ( { viewMode, tabId } ) => viewMode === 'story' && ! tabId,
		render: ServedReportsTool,
	} );
} );

// Both shared with `with-story-location.tsx` of the Premium Analytics story helpers.
const STORY_LOCATION_ID = 'jetpack/story-location';
const STORY_LOCATION_PARAM = 'storyLocation';

addons.register( STORY_LOCATION_ID, api => {
	// Emitted by a story that keeps the location of its router in the URL, already safe to write as is.
	api.on( STORY_LOCATION_ID, ( { storyId, location } ) => {
		if ( storyId === api.getUrlState().storyId ) {
			api.applyQueryParams( { [ STORY_LOCATION_PARAM ]: location }, { replace: true } );
		}
	} );
	// The location belongs to the story that set it.
	api.on( STORY_CHANGED, () =>
		api.applyQueryParams( { [ STORY_LOCATION_PARAM ]: null }, { replace: true } )
	);
} );
