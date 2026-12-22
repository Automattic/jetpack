import { __, _n, sprintf } from '@wordpress/i18n';
import { check } from '@wordpress/icons';
import { Icon, Text } from '@wordpress/ui';
import clsx from 'clsx';
import MissingDot from './missing-dot';
import useSeoStatus from './use-seo-status';
import WrittenAltText from './written-alt-text';

/**
 * One square per image in the post, filled when the image has alt text.
 *
 * @param {object}   props            - Component props.
 * @param {string[]} props.writtenIds - Image blocks Jetpack AI just wrote alt text for.
 * @return {object} The section.
 */
export default function ImageAltText( { writtenIds } ) {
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
				<Text variant="heading-sm">{ __( 'Image alt text', 'jetpack' ) }</Text>
				{ missing > 0 && <MissingDot isAnnounced /> }
			</div>
			{ writtenIds.map( clientId => (
				<WrittenAltText key={ clientId } clientId={ clientId } />
			) ) }
			{ writtenIds.length === 0 && (
				<div className="jetpack-seo-alt-text">
					{ images.length > 0 && (
						<span className="jetpack-seo-alt-text__images" aria-hidden="true">
							{ images.map( ( hasAlt, index ) => (
								<span
									key={ index }
									className={ clsx( 'jetpack-seo-alt-text__image', { 'is-missing': ! hasAlt } ) }
								>
									{ hasAlt && <Icon icon={ check } size={ 24 } /> }
								</span>
							) ) }
						</span>
					) }
					<Text variant="body-sm" className="jetpack-seo-panel__secondary">
						{ summary }
					</Text>
				</div>
			) }
		</div>
	);
}
