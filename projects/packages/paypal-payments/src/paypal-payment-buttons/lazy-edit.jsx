import { useBlockProps } from '@wordpress/block-editor';
// eslint-disable-next-line @wordpress/use-recommended-components -- The one in `@wordpress/ui` would add to the main file.
import { Spinner } from '@wordpress/components';
import { lazy, Suspense } from '@wordpress/element';

const Edit = lazy( () => import( './edit' ) );

const LoadingBlock = () => (
	<div { ...useBlockProps() }>
		<Spinner />
	</div>
);

/**
 * The block's edit component, downloaded when a PayPal block is first shown.
 *
 * @param {object} props - Block props.
 * @return {Element} Block editor UI.
 */
export default function LazyEdit( props ) {
	return (
		<Suspense fallback={ <LoadingBlock /> }>
			<Edit { ...props } />
		</Suspense>
	);
}
