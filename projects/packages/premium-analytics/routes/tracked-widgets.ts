/**
 * External dependencies
 */
import { createElement } from '@wordpress/element';
import { TrackedWidgetProvider } from '@jetpack-premium-analytics/widgets-toolkit';
/**
 * Internal dependencies
 */
import { LOCKED_RENDER_MODULE_PREFIX } from './plan-locked-widgets';
import type {
	ResolveWidgetModule,
	WidgetRenderProps,
	WidgetType,
} from '@wordpress/widget-primitives';

type WidgetModule = Awaited< ReturnType< ResolveWidgetModule > >;

const TRACKED_RENDER_MODULE_PREFIX = 'jetpack-premium-analytics/tracked:';

// Widget type names never hold it, so the first one ends the name.
const SEPARATOR = '|';

/**
 * Point each type at a render module id that names the type, since a render is never told its
 * type and variants such as `--post` share one module.
 *
 * @param types - The widget types.
 * @return The types, each with a tracked render module unless it has none or is plan-locked.
 */
export function withTrackedRenderModules( types: WidgetType[] ): WidgetType[] {
	return types.map( type =>
		! type.renderModule || type.renderModule.startsWith( LOCKED_RENDER_MODULE_PREFIX )
			? type
			: {
					...type,
					renderModule: TRACKED_RENDER_MODULE_PREFIX + type.name + SEPARATOR + type.renderModule,
				}
	);
}

/**
 * Read a tracked render module id back into its widget type and its real module id.
 *
 * @param moduleId - The id the host asks the resolver for.
 * @return The type and module, or undefined for an id that is not a tracked one.
 */
export function parseTrackedRenderModule(
	moduleId: string
): { widgetType: string; moduleId: string } | undefined {
	if ( ! moduleId.startsWith( TRACKED_RENDER_MODULE_PREFIX ) ) {
		return undefined;
	}

	const rest = moduleId.slice( TRACKED_RENDER_MODULE_PREFIX.length );
	const end = rest.indexOf( SEPARATOR );

	return end > 0
		? { widgetType: rest.slice( 0, end ), moduleId: rest.slice( end + 1 ) }
		: undefined;
}

/**
 * Wrap a widget's render so its Tracks events name its type.
 *
 * @param widgetType - The widget type, e.g. `ai-traffic/top-ai-companies--post`.
 * @param load       - The pending import of its render module.
 * @return The module, its render wrapped.
 */
export function withTrackedWidget(
	widgetType: string,
	load: Promise< WidgetModule >
): Promise< WidgetModule > {
	return load.then( module => {
		const Render = module.default;
		const Tracked = ( props: WidgetRenderProps< unknown > ) =>
			createElement( TrackedWidgetProvider, {
				widgetType,
				children: createElement( Render, props ),
			} );

		return { ...module, default: Tracked } as WidgetModule;
	} );
}
