import { loadMediaLibrary } from '@automattic/jetpack-components/tools/load-media-library';
import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Notice, Stack } from '@wordpress/ui';
import type { ShareImage } from '../../data/settings-types';
import type { ReactNode } from 'react';

interface MediaFrame {
	on: ( event: string, callback: () => void ) => void;
	open: () => void;
	state: () => {
		get: ( key: string ) => {
			first: () => { toJSON: () => { id: number; url: string; alt?: string } } | undefined;
		};
	};
}

interface Props {
	/** Names the field for assistive technology and titles the Media Library window. */
	title: string;
	/** The visible label. */
	label: ReactNode;
	description: ReactNode;
	/** Describes the current image when it has no alt text. */
	previewAlt: string;
	previewWidth: number;
	image?: ShareImage | null;
	disabled?: boolean;
	onChange: ( image: ShareImage | null ) => void;
}

/**
 * Select or clear one Media Library image.
 *
 * @param props - Field properties.
 * @return The Media Library picker and current image.
 */
export default function ImageField( props: Props ) {
	const { title, label, description, previewAlt, previewWidth, image, disabled, onChange } = props;
	const [ error, setError ] = useState( '' );
	const [ isLoading, setIsLoading ] = useState( false );
	const choose = useCallback( async () => {
		setError( '' );
		setIsLoading( true );
		try {
			// Opening SEO from another Jetpack dashboard skips the page load that enqueues `wp.media`.
			await loadMediaLibrary();
		} catch {
			setError(
				__( 'The Media Library is unavailable. Reload this page and try again.', 'jetpack-seo' )
			);
			return;
		} finally {
			setIsLoading( false );
		}
		const { wp } = window as unknown as { wp: { media: ( options: object ) => MediaFrame } };
		const frame = wp.media( {
			title,
			button: { text: __( 'Use image', 'jetpack-seo' ) },
			multiple: false,
			library: { type: [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ] },
		} );
		frame.on( 'select', () => {
			const attachment = frame.state().get( 'selection' ).first()?.toJSON();
			if ( attachment ) {
				onChange( { id: attachment.id, src: attachment.url, alt_text: attachment.alt ?? '' } );
			}
		} );
		frame.open();
	}, [ onChange, title ] );
	const remove = useCallback( () => onChange( null ), [ onChange ] );
	return (
		<Stack direction="column" gap="md" align="start" role="group" aria-label={ title }>
			{ label }
			{ image && (
				<img
					src={ image.src }
					alt={ image.alt_text || previewAlt }
					width={ previewWidth }
					style={ { maxInlineSize: '100%', blockSize: 'auto' } }
				/>
			) }
			{ description }
			<Stack direction="row" gap="sm">
				<Button variant="outline" onClick={ choose } disabled={ disabled || isLoading }>
					{ image ? __( 'Replace image', 'jetpack-seo' ) : __( 'Choose image', 'jetpack-seo' ) }
				</Button>
				{ image && (
					<Button variant="minimal" onClick={ remove } disabled={ disabled }>
						{ __( 'Remove image', 'jetpack-seo' ) }
					</Button>
				) }
			</Stack>
			{ error && (
				<Notice.Root intent="error">
					<Notice.Description>{ error }</Notice.Description>
				</Notice.Root>
			) }
		</Stack>
	);
}
