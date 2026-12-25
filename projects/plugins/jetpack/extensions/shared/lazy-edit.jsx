import { useBlockProps } from '@wordpress/block-editor';
// eslint-disable-next-line @wordpress/use-recommended-components -- The one in `@wordpress/ui` would add to the main file.
import { Spinner } from '@wordpress/components';
import { lazy, Suspense } from '@wordpress/element';

const LoadingBlock = () => (
	<div { ...useBlockProps() }>
		<Spinner />
	</div>
);

/**
 * Create an `edit` component that downloads its code when the block is first shown in the editor.
 *
 * Everything else a block registers (`save`, `deprecated`, `transforms`) must stay in the main
 * file: the editor needs it to read any post, whether or not the block is on screen.
 *
 * @param {Function} load - Imports the module whose default export is the edit component.
 * @return {Function} Edit component.
 */
export default function lazyEdit( load ) {
	const Edit = lazy( load );
	return function LazyEdit( props ) {
		return (
			<Suspense fallback={ <LoadingBlock /> }>
				<Edit { ...props } />
			</Suspense>
		);
	};
}
