import { __, _n, sprintf } from '@wordpress/i18n';
import { check } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import clsx from 'clsx';
import useSeoStatus from './use-seo-status';

/**
 * One square per image in the post, filled when the image has alt text.
 *
 * @param {object} props        - Component props.
 * @param {object} props.action - The Generate menu, shown beside the label.
 * @return {object} The section.
 */
export default function ImageAltText( { action } ) {
	const { images } = useSeoStatus();
	const missing = images.filter( hasAlt => ! hasAlt ).length;

	let summary = __( 'No images in this post.', 'jetpack' );
	if ( images.length > 0 ) {
		summary =
			missing === 0
				? sprintf(
						/* translators: %d: number of images in the post. */
						_n( '%d image has alt text', 'All %d have alt text', images.length, 'jetpack' ),
						images.length
					)
				: sprintf(
						/* translators: %1$d: images without alt text. %2$d: images in the post. */
						__( '%1$d of %2$d missing', 'jetpack' ),
						missing,
						images.length
					);
	}

	return (
		<div className="jetpack-seo-field">
			<div className="jetpack-seo-field__header">
				<span className="jetpack-seo-field__label">{ __( 'Image alt text', 'jetpack' ) }</span>
				{ action }
			</div>
			<div className="jetpack-seo-alt-text">
				{ images.length > 0 && (
					<span className="jetpack-seo-alt-text__images" aria-hidden="true">
						{ images.map( ( hasAlt, index ) => (
							<span
								key={ index }
								className={ clsx( 'jetpack-seo-alt-text__image', { 'is-missing': ! hasAlt } ) }
							>
								{ hasAlt && <Icon icon={ check } size={ 14 } /> }
							</span>
						) ) }
					</span>
				) }
				<span className="jetpack-seo-alt-text__summary">{ summary }</span>
			</div>
		</div>
	);
}
