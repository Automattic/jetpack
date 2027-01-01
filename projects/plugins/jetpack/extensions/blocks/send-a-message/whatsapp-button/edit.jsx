import { BlockControls, InspectorControls, RichText, useBlockProps } from '@wordpress/block-editor';
import { useDispatch } from '@wordpress/data';
import { useEffect, useCallback, useRef } from '@wordpress/element';
import clsx from 'clsx';
import { countryCodes } from '../shared/countrycodes.js';
import WhatsAppButtonConfiguration from './configuration';
import '../view.scss';

export default function WhatsAppButtonEdit( { attributes, setAttributes, className, clientId } ) {
	const { countryCode, buttonText, colorClass, backgroundColor } = attributes;
	const blockProps = useBlockProps( {
		className: clsx( className, colorClass && `is-color-${ colorClass }` ),
	} );
	const { selectBlock, __unstableMarkNextChangeAsNotPersistent } =
		useDispatch( 'core/block-editor' );
	const hasRequestedCountryCode = useRef( false );

	// Automatic defaults must not add undo steps, or Undo can never remove the inserted block.
	const setDefaultCountryCode = useCallback(
		value => {
			__unstableMarkNextChangeAsNotPersistent();
			setAttributes( { countryCode: value } );
		},
		[ __unstableMarkNextChangeAsNotPersistent, setAttributes ]
	);

	const getCountryCode = useCallback( async () => {
		setDefaultCountryCode( '1' );

		const geoFetch = await fetch( 'https://public-api.wordpress.com/geo/' )
			.then( response => {
				if ( ! response.ok ) {
					return false;
				}

				return response;
			} )
			.catch( () => {
				return false;
			} );

		if ( geoFetch ) {
			const geo = await geoFetch.json();

			countryCodes.forEach( item => {
				if ( item.code === geo.country_short ) {
					setDefaultCountryCode( item.value );
				}
			} );
		}
	}, [ setDefaultCountryCode ] );

	useEffect( () => {
		if ( undefined === countryCode && ! hasRequestedCountryCode.current ) {
			hasRequestedCountryCode.current = true;
			getCountryCode();
			selectBlock( clientId );
		}
	}, [ clientId, countryCode, getCountryCode, selectBlock ] );

	return (
		<div { ...blockProps }>
			<BlockControls>
				<WhatsAppButtonConfiguration
					context="toolbar"
					setAttributes={ setAttributes }
					attributes={ attributes }
				/>
			</BlockControls>

			<InspectorControls>
				<WhatsAppButtonConfiguration
					context="inspector"
					setAttributes={ setAttributes }
					attributes={ attributes }
				/>
			</InspectorControls>

			<RichText
				placeholder={ buttonText.default }
				value={ buttonText }
				onChange={ value => setAttributes( { buttonText: value } ) }
				withoutInteractiveFormatting
				allowedFormats={ [] }
				className="whatsapp-block__button"
				tagName="a"
				preserveWhiteSpace={ false }
				style={ {
					backgroundColor: backgroundColor,
					color: 'dark' === colorClass ? '#fff' : '#465B64',
				} }
			/>
		</div>
	);
}
