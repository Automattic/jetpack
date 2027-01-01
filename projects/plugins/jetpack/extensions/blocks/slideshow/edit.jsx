import { getBlockIconComponent } from '@automattic/jetpack-shared-extension-utils';
import {
	MediaPlaceholder,
	MediaUploadCheck,
	BlockControls,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import { DropZone, FormFileUpload, withNotices } from '@wordpress/components';
import { compose } from '@wordpress/compose';
import { useSelect, withSelect } from '@wordpress/data';
import domReady from '@wordpress/dom-ready';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { pick } from 'lodash';
import uploadFilesIndividually, {
	isFileSelection,
	usePlaceholderSaveLock,
} from '../../shared/upload-files-individually';
import metadata from './block.json';
import { PanelControls, ToolbarControls } from './controls';
import Slideshow from './slideshow';
import applyPaddingForStackBlock from './utils';

import './editor.scss';

const ALLOWED_MEDIA_TYPES = [ 'image' ];

export const pickRelevantMediaFiles = ( image, sizeSlug ) => {
	const imageProps = pick( image, [ 'alt', 'id', 'link', 'caption' ] );
	// Prefer the requested size, fallback to 'full' if missing
	const chosenSize =
		image?.sizes?.[ sizeSlug ] ||
		image?.media_details?.sizes?.[ sizeSlug ] ||
		image?.sizes?.full ||
		image?.media_details?.sizes?.full ||
		image;

	imageProps.url = chosenSize?.url || chosenSize?.source_url || image.url;

	imageProps.width = chosenSize?.width || null;
	imageProps.height = chosenSize?.height || null;
	imageProps.aspectRatio =
		chosenSize?.width && chosenSize?.height
			? `${ chosenSize.width } / ${ chosenSize.height }`
			: null;

	return imageProps;
};

export const SlideshowEdit = ( {
	attributes,
	setAttributes,
	className,
	clientId,
	isSelected,
	noticeOperations,
	noticeUI,
	imageSizes,
	resizedImages,
} ) => {
	const { align, autoplay, delay, effect, images, sizeSlug, ids } = attributes;

	const blockProps = useBlockProps( {
		className: className,
	} );
	const { getBlockAttributes } = useSelect( blockEditorStore );
	const mediaUpload = useSelect(
		select => select( blockEditorStore ).getSettings().mediaUpload,
		[]
	);
	usePlaceholderSaveLock( images, `slideshowBlockLock-${ clientId }` );

	const setImages = imgs => {
		setAttributes( {
			images: imgs,
			ids: imgs.map( ( { id } ) => parseInt( id, 10 ) ),
		} );
	};
	useEffect( () => {
		if ( typeof window !== 'undefined' ) {
			domReady( function () {
				applyPaddingForStackBlock();
			} );
		}
	}, [] );

	const addFiles = files =>
		uploadFilesIndividually( {
			files,
			mediaUpload,
			allowedTypes: ALLOWED_MEDIA_TYPES,
			getItems: () => getBlockAttributes( clientId )?.images || [],
			setItems: setImages,
			// Keep a link typed while the file was still uploading.
			toItem: ( media, { customLink } ) => ( {
				...pickRelevantMediaFiles( media, sizeSlug ),
				...( customLink && { customLink } ),
			} ),
			onError: noticeOperations.createErrorNotice,
		} );

	const onSelectImages = imgs => {
		if ( isFileSelection( imgs ) ) {
			addFiles( imgs );
			return;
		}
		// The media library does not know about slide links, so carry them over by attachment ID.
		const links = new Map(
			images
				.filter( ( { customLink } ) => customLink )
				.map( ( { id, customLink } ) => [ Number( id ), customLink ] )
		);
		setImages(
			imgs.map( image => {
				const customLink = links.get( Number( image.id ) );
				return {
					...pickRelevantMediaFiles( image, sizeSlug ),
					...( customLink && { customLink } ),
				};
			} )
		);
	};

	const uploadFromFiles = event => addFiles( event.target.files );

	const getImageSizeOptions = () =>
		imageSizes?.map( ( { name, slug } ) => ( { value: slug, label: name } ) ) ?? [];

	const updateImagesSize = slug => {
		const updatedImages = images.map( image => {
			const resizedImage = resizedImages.find(
				( { id } ) => parseInt( id, 10 ) === parseInt( image.id, 10 )
			);
			const sizeObj =
				resizedImage?.sizes?.[ slug ] ||
				resizedImage?.media_details?.sizes?.[ slug ] ||
				resizedImage?.sizes?.full ||
				resizedImage?.media_details?.sizes?.full;

			const url = sizeObj?.source_url || sizeObj?.url || image.url;
			return {
				...image,
				...( url && { url } ),
			};
		} );

		setImages( updatedImages );
		setAttributes( { sizeSlug: slug } );
	};

	useEffect( () => {
		if ( ! sizeSlug ) {
			// To improve the performance, we use large size images by default except for blocks inserted before the
			// image size attribute was added, since they were loading full size images. The presence or lack of images
			// in a block determines when it has been inserted (before or after we added the image size attribute),
			// given that now it is not possible to have a block with images and no size.
			setAttributes( { sizeSlug: ids.length ? 'full' : 'large' } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	let content;

	if ( images.length === 0 ) {
		content = (
			<MediaPlaceholder
				icon={ getBlockIconComponent( metadata ) }
				labels={ {
					title: __( 'Slideshow', 'jetpack' ),
					instructions: __(
						'Drag images, upload new ones or select files from your library.',
						'jetpack'
					),
				} }
				onSelect={ onSelectImages }
				handleUpload={ false }
				accept="image/*"
				allowedTypes={ ALLOWED_MEDIA_TYPES }
				multiple
				notices={ noticeUI }
				onError={ noticeOperations.createErrorNotice }
			/>
		);
	} else {
		content = (
			<>
				{ noticeUI }
				<Slideshow
					align={ align }
					autoplay={ autoplay }
					delay={ delay }
					effect={ effect }
					images={ images }
					onError={ noticeOperations.createErrorNotice }
				/>
				<MediaUploadCheck>
					<DropZone onFilesDrop={ addFiles } />
					{ isSelected && (
						<div className="wp-block-jetpack-slideshow__add-item">
							<FormFileUpload
								multiple
								className="wp-block-jetpack-slideshow__add-item-button"
								onChange={ uploadFromFiles }
								accept="image/*"
								icon="insert"
								__next40pxDefaultSize={ true }
							>
								{ __( 'Upload an image', 'jetpack' ) }
							</FormFileUpload>
						</div>
					) }
				</MediaUploadCheck>
			</>
		);
	}

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelControls
					attributes={ attributes }
					imageSizeOptions={ getImageSizeOptions() }
					onChangeImageSize={ updateImagesSize }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			<BlockControls>
				<ToolbarControls
					allowedMediaTypes={ ALLOWED_MEDIA_TYPES }
					attributes={ attributes }
					onSelectImages={ onSelectImages }
				/>
			</BlockControls>
			{ content }
		</div>
	);
};

export default compose(
	withSelect( ( select, props ) => {
		const { ids } = props.attributes;
		const { getEntityRecord } = select( 'core' );
		const imageSizes = select( 'core/editor' ).getEditorSettings().imageSizes;

		const resizedImages = ids.map( id => {
			const media = getEntityRecord( 'postType', 'attachment', id );
			return { id, sizes: media?.media_details?.sizes };
		} );

		return { imageSizes, resizedImages };
	} ),
	withNotices
)( SlideshowEdit );
