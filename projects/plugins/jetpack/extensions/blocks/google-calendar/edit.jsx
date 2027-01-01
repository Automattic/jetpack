import { isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { getBlockIconComponent } from '@automattic/jetpack-shared-extension-utils';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { getBlockDefaultClassName } from '@wordpress/blocks';
import { Placeholder, SandBox, Button, withNotices } from '@wordpress/components';
import { compose } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { escapeAttribute } from '@wordpress/escape-html';
import { __, _x } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';
import { withViewportMatch } from '@wordpress/viewport';
import { getAllowedEmbedUrl } from '../../shared/is-allowed-embed-url';
import metadata from './block.json';
import GoogleCalendarInspectorControls from './controls';
import { GOOGLE_CALENDAR_ALLOWED_HOSTS, parseEmbed } from './utils';

const icon = getBlockIconComponent( metadata );

export function GoogleCalendarEdit( props ) {
	const {
		attributes: { url, height },
		isMobile,
		isSelected,
		name,
		noticeOperations,
		noticeUI,
		setAttributes,
	} = props;

	const blockProps = useBlockProps();

	const [ editedEmbed, setEditedEmbed ] = useState( url || '' );
	const [ editingUrl, setEditingUrl ] = useState( false );
	const [ interactive, setInteractive ] = useState( false );

	useEffect( () => {
		if ( ! isSelected && interactive ) {
			// We only want to change this when the block is not selected, because changing it when
			// the block becomes selected makes the overlap disappear too early. Hiding the overlay
			// happens on mouseup when the overlay is clicked.
			setInteractive( false );
		}
	}, [ isSelected, interactive ] );

	const hideOverlay = () => {
		// This is called onMouseUp on the overlay. We can't respond to the `isSelected` prop
		// changing, because that happens on mouse down, and the overlay immediately disappears,
		// and the mouse event can end up in the preview content. We can't use onClick on
		// the overlay to hide it either, because then the editor misses the mouseup event, and
		// thinks we're multi-selecting blocks.
		setInteractive( true );
	};

	const setErrorNotice = () => {
		noticeOperations.removeAllNotices();
		noticeOperations.createErrorNotice(
			__(
				"Your calendar couldn't be embedded. Please double check your URL or Embed Code. Please note, you need to use the 'Public URL' or 'Embed Code', the 'Shareable Link' will not work.",
				'jetpack'
			)
		);
	};

	const handleEmbed = event => {
		if ( event ) {
			event.preventDefault();
		}

		const newAttributes = parseEmbed( editedEmbed.trim() );

		if ( ! getAllowedEmbedUrl( newAttributes.url, GOOGLE_CALENDAR_ALLOWED_HOSTS ) ) {
			setErrorNotice();
			return;
		}

		setAttributes( newAttributes );
		setEditingUrl( false );
		noticeOperations.removeAllNotices();
	};

	const getEditForm = formClassName => (
		<form onSubmit={ handleEmbed } className={ formClassName }>
			<textarea
				type="text"
				value={ editedEmbed }
				className="components-placeholder__input"
				aria-label={ __( 'Google Calendar URL or iframe', 'jetpack' ) }
				placeholder={ __( 'Enter URL or iframe to embed here…', 'jetpack' ) }
				onChange={ event => setEditedEmbed( event.target.value ) }
			/>
			<Button variant="secondary" type="submit">
				{ _x( 'Embed', 'button label', 'jetpack' ) }
			</Button>
		</form>
	);

	const defaultClassName = getBlockDefaultClassName( name );
	const iframeHeight = isMobile ? '300' : height;

	const embedUrl = getAllowedEmbedUrl( url, GOOGLE_CALENDAR_ALLOWED_HOSTS );

	const title = __( 'Google Calendar', 'jetpack' );
	const html = `<iframe src="${ embedUrl }" title="${ escapeAttribute( title ) }" style="border:0" scrolling="no" frameborder="0" height="${ iframeHeight }"></iframe>`;

	const permissionsLink = (
		<Link openInNewTab href="https://en.support.wordpress.com/google-calendar/">
			{ __( 'Enable Permissions for the calendar you want to share', 'jetpack' ) }
		</Link>
	);

	const controls = (
		<InspectorControls>
			<GoogleCalendarInspectorControls
				className={ `${ defaultClassName }-embed-form-sidebar` }
				embedValue={ editedEmbed }
				onChange={ event => setEditedEmbed( event.target.value ) }
				onSubmit={ handleEmbed }
			/>
		</InspectorControls>
	);

	let content;

	if ( editingUrl || ! embedUrl ) {
		const supportLink = isWpcomPlatformSite()
			? 'https://en.support.wordpress.com/wordpress-editor/blocks/google-calendar/'
			: 'https://jetpack.com/support/jetpack-blocks/google-calendar/';

		content = (
			<>
				{ controls }
				<Placeholder label={ title } icon={ icon } notices={ noticeUI }>
					<ol className={ `${ defaultClassName }-placeholder-instructions` }>
						<li>{ permissionsLink }</li>
						<li>
							{ __( 'Paste the embed code you copied from your Google Calendar below', 'jetpack' ) }
						</li>
					</ol>
					{ getEditForm( `${ defaultClassName }-embed-form-editor` ) }
					<div className={ `${ defaultClassName }-placeholder-links` }>
						<Link openInNewTab href={ supportLink }>
							{ __( 'Learn more', 'jetpack' ) }
						</Link>
					</div>
				</Placeholder>
			</>
		);
	} else {
		// Disabled because the overlay div doesn't actually have a role or functionality
		// as far as the user is concerned. We're just catching the first click so that
		// the block can be selected without interacting with the embed preview that the overlay covers.
		/* eslint-disable jsx-a11y/no-static-element-interactions */
		content = (
			<>
				{ controls }
				<div>
					<SandBox
						title={ __( 'Google Calendar preview', 'jetpack' ) }
						html={ html }
						onFocus={ hideOverlay }
					/>
					{ ! interactive && (
						<div className="block-library-embed__interactive-overlay" onMouseUp={ hideOverlay } />
					) }
				</div>
			</>
		);
	}

	return <div { ...blockProps }>{ content }</div>;
}

export default compose(
	withNotices,
	withViewportMatch( { isMobile: '< small' } )
)( GoogleCalendarEdit );
