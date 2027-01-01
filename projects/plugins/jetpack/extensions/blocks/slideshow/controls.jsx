import { MediaUpload } from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
	ToolbarGroup,
	ToolbarItem,
} from '@wordpress/components';
import { Fragment } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { isEmpty } from 'lodash';
import isSafeLink from './is-safe-link';

export function PanelControls( {
	attributes: { autoplay, delay, effect, images, sizeSlug },
	imageSizeOptions,
	onChangeImageSize,
	setAttributes,
} ) {
	const prefersReducedMotion =
		typeof window !== 'undefined' &&
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	const effectOptions = [
		{ label: _x( 'Slide', 'Slideshow transition effect', 'jetpack' ), value: 'slide' },
		{ label: _x( 'Fade', 'Slideshow transition effect', 'jetpack' ), value: 'fade' },
	];

	const setLink = ( index, customLink ) =>
		setAttributes( {
			images: images.map( ( image, i ) => ( i === index ? { ...image, customLink } : image ) ),
		} );

	return (
		<Fragment>
			<PanelBody title={ __( 'Autoplay', 'jetpack' ) }>
				<ToggleControl
					__nextHasNoMarginBottom={ true }
					label={ __( 'Autoplay', 'jetpack' ) }
					help={ __( 'Autoplay between slides', 'jetpack' ) }
					checked={ autoplay }
					onChange={ value => {
						setAttributes( { autoplay: value } );
					} }
				/>
				{ autoplay && (
					<RangeControl
						__nextHasNoMarginBottom={ true }
						__next40pxDefaultSize={ true }
						label={ __( 'Delay between transitions (in seconds)', 'jetpack' ) }
						value={ delay }
						onChange={ value => {
							setAttributes( { delay: value } );
						} }
						min={ 1 }
						max={ 5 }
					/>
				) }
				{ autoplay && prefersReducedMotion && (
					<span>
						{ __(
							'The Reduce Motion accessibility option is selected, therefore autoplay will be disabled in this browser.',
							'jetpack'
						) }
					</span>
				) }
			</PanelBody>
			<PanelBody title={ __( 'Effects', 'jetpack' ) }>
				<SelectControl
					__nextHasNoMarginBottom={ true }
					__next40pxDefaultSize
					label={ __( 'Transition', 'jetpack' ) }
					value={ effect }
					onChange={ value => {
						setAttributes( { effect: value } );
					} }
					options={ effectOptions }
				/>
			</PanelBody>
			{ ! isEmpty( images ) && ! isEmpty( imageSizeOptions ) && (
				<PanelBody title={ __( 'Image Settings', 'jetpack' ) }>
					<SelectControl
						__nextHasNoMarginBottom={ true }
						__next40pxDefaultSize
						label={ __( 'Size', 'jetpack' ) }
						value={ sizeSlug }
						options={ imageSizeOptions }
						onChange={ size => onChangeImageSize( size ) }
					/>
				</PanelBody>
			) }
			{ ! isEmpty( images ) && (
				<PanelBody title={ __( 'Links', 'jetpack' ) } initialOpen={ false }>
					{ images.map( ( { id, url, customLink }, index ) => (
						<TextControl
							__nextHasNoMarginBottom={ true }
							__next40pxDefaultSize={ true }
							key={ `${ id || url }-${ index }` }
							type="url"
							label={ sprintf(
								/* translators: %d: Slide number. */
								__( 'Link for slide %d', 'jetpack' ),
								index + 1
							) }
							help={
								customLink && ! isSafeLink( customLink )
									? __( 'This link type is not allowed.', 'jetpack' )
									: undefined
							}
							value={ customLink || '' }
							onChange={ value => setLink( index, value ) }
							onBlur={ () => {
								// Without a scheme, "www.example.com" would be a relative URL.
								if ( /^www\./i.test( customLink?.trim() ) ) {
									setLink( index, `https://${ customLink.trim() }` );
								}
							} }
						/>
					) ) }
				</PanelBody>
			) }
		</Fragment>
	);
}

export function ToolbarControls( { allowedMediaTypes, attributes: { images }, onSelectImages } ) {
	return (
		<Fragment>
			{ !! images.length && (
				<ToolbarGroup>
					<ToolbarItem>
						{ () => (
							<MediaUpload
								onSelect={ onSelectImages }
								allowedTypes={ allowedMediaTypes }
								multiple
								gallery
								value={ images.map( img => img.id ) }
								render={ ( { open } ) => (
									<Button label={ __( 'Edit Slideshow', 'jetpack' ) } onClick={ open }>
										{ __( 'Edit', 'jetpack' ) }
									</Button>
								) }
							/>
						) }
					</ToolbarItem>
				</ToolbarGroup>
			) }
		</Fragment>
	);
}
