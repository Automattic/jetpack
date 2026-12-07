import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Menu } from '@wordpress/ui';
import SeoGenerateMenu from './seo-generate-menu';
import useSeoStatus from './use-seo-status';

/**
 * The "Generate all" box: pick which SEO fields to generate, then where to send them.
 *
 * @param {object}  props                 - Component props.
 * @param {string}  props.placement       - Where the panel sits, for Tracks.
 * @param {boolean} props.canUseJetpackAi - Whether Jetpack AI can generate on this site.
 * @return {object} The box.
 */
export default function GenerateAllBox( { placement, canUseJetpackAi } ) {
	const { hasTitle, hasDescription, images } = useSeoStatus();
	// Only what the user changed by hand; everything else follows whether the field is empty.
	const [ choices, setChoices ] = useState( {} );
	const missingAlt = images.filter( hasAlt => ! hasAlt ).length;

	const fields = [
		{
			feature: 'seo-title',
			label: __( 'SEO title', 'jetpack' ),
			isEmpty: ! hasTitle,
			status: hasTitle ? __( 'filled', 'jetpack' ) : __( 'empty', 'jetpack' ),
		},
		{
			feature: 'seo-meta-description',
			label: __( 'SEO description', 'jetpack' ),
			isEmpty: ! hasDescription,
			status: hasDescription ? __( 'filled', 'jetpack' ) : __( 'empty', 'jetpack' ),
		},
		{
			feature: 'images-alt-text',
			label: __( 'Image alt text', 'jetpack' ),
			isEmpty: missingAlt > 0,
			isUnavailable: images.length === 0,
			status: getAltStatus( missingAlt, images.length ),
		},
	];
	const isTicked = field => ! field.isUnavailable && ( choices[ field.feature ] ?? field.isEmpty );
	const ticked = fields.filter( isTicked ).map( field => field.feature );
	const isAllFilled = fields.every( field => ! field.isEmpty );

	return (
		<div className="jetpack-seo-generate-all">
			<span className="jetpack-seo-generate-all__text">
				{ isAllFilled
					? __( 'All fields filled', 'jetpack' )
					: __( 'Write these for me', 'jetpack' ) }
			</span>
			<SeoGenerateMenu
				features={ ticked }
				canUseJetpackAi={ canUseJetpackAi }
				placement={ placement }
				label={ __( 'Generate all', 'jetpack' ) }
				disabled={ ticked.length === 0 }
				isWide
			>
				<Menu.Group>
					<Menu.GroupLabel className="jetpack-seo-generate-all__group-label">
						{ __( 'Generate', 'jetpack' ) }
					</Menu.GroupLabel>
					{ fields.map( field => (
						<Menu.CheckboxItem
							key={ field.feature }
							className="jetpack-ai-generate-menu__item"
							checked={ isTicked( field ) }
							disabled={ field.isUnavailable }
							onCheckedChange={ checked =>
								setChoices( current => ( { ...current, [ field.feature ]: checked } ) )
							}
							suffix={ <span className="jetpack-seo-generate-all__status">{ field.status }</span> }
						>
							<Menu.ItemLabel>{ field.label }</Menu.ItemLabel>
						</Menu.CheckboxItem>
					) ) }
				</Menu.Group>
			</SeoGenerateMenu>
		</div>
	);
}

/**
 * The status shown beside the alt text checkbox.
 *
 * @param {number} missing - Images without alt text.
 * @param {number} total   - Images in the post.
 * @return {string} The status.
 */
function getAltStatus( missing, total ) {
	if ( total === 0 ) {
		return __( 'no images', 'jetpack' );
	}
	return missing === 0
		? __( 'all set', 'jetpack' )
		: sprintf(
				/* translators: %1$d: images without alt text. %2$d: images in the post. */
				__( '%1$d of %2$d missing', 'jetpack' ),
				missing,
				total
			);
}
