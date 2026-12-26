import { lazy, Suspense } from '@wordpress/element';

/**
 * Create a component that downloads its code when it is first rendered, and shows nothing until then.
 *
 * For panels, menus and dialogs, which nobody waits for. For a block's `edit`, use `lazyEdit()`.
 *
 * @param {Function} load - Imports a module whose default export is the component.
 * @return {Function} Component.
 */
export default function lazyComponent( load ) {
	const Component = lazy( load );
	return function LazyComponent( props ) {
		return (
			<Suspense fallback={ null }>
				<Component { ...props } />
			</Suspense>
		);
	};
}
