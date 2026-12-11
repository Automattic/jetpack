import apiFetch from '@wordpress/api-fetch';
import {
	BlockControls,
	InspectorControls,
	MediaPlaceholder,
	MediaReplaceFlow,
	MediaUpload,
	MediaUploadCheck,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	BaseControl,
	Button,
	ExternalLink,
	PanelBody,
	Placeholder,
	SelectControl,
	TextareaControl,
	TextControl,
	ToggleControl,
	ToolbarGroup,
} from '@wordpress/components';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { dateI18n, getSettings as getDateSettings } from '@wordpress/date';
import { useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _x, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';
import { usePodcastSettings } from '../../dashboard/hooks/use-podcast-settings';
import metadata from './block.json';
import { microphone } from './icons';
import { getValidatedAttributes } from './util/get-validated-attributes';
import { convertSecondsToTimeCode, formatSecondsLabel } from './util/time-code';
import type { MouseEvent } from 'react';

interface Person {
	name?: string;
	role?: string;
	href?: string;
	img?: string;
}

interface CoverArt {
	id?: number;
	url?: string;
}

interface Soundbite {
	startTime?: number;
	duration?: number;
	title?: string;
}

interface AlternateEnclosure {
	url?: string;
	type?: string;
	title?: string;
	lang?: string;
	bitrate?: number;
}

interface PodcastEpisodeAttributes {
	mediaId?: number;
	mediaUrl?: string;
	mediaType?: 'audio' | 'video';
	mediaMimeType?: string;
	episodeNumber?: number;
	seasonNumber?: number;
	episodeType?: 'full' | 'trailer' | 'bonus';
	explicit?: boolean;
	duration?: string;
	transcriptUrl?: string;
	transcriptType?: string;
	chaptersUrl?: string;
	chaptersType?: string;
	locationName?: string;
	license?: string;
	licenseUrl?: string;
	people?: Person[];
	showPoster?: boolean;
	showAuthor?: boolean;
	coverArt?: CoverArt;
	soundbites?: Soundbite[];
	alternateEnclosures?: AlternateEnclosure[];
}

interface MediaAttachment {
	id?: number;
	url?: string;
	type?: string;
	mime?: string;
	mime_type?: string;
	fileLength?: string;
	duration?: number;
}

interface EditProps {
	attributes: PodcastEpisodeAttributes;
	setAttributes: ( patch: Partial< PodcastEpisodeAttributes > ) => void;
	context?: {
		postId?: number;
		postType?: string;
	};
}

const AUDIO_VIDEO_MIME_TYPES = [ 'audio', 'video' ];

const getSafeHttpUrl = ( value?: string ): string => {
	if ( typeof value !== 'string' ) {
		return '';
	}
	const trimmed = value.trim();
	if ( ! /^https?:\/\//i.test( trimmed ) ) {
		return '';
	}
	try {
		const parsed = new URL( trimmed );
		return ( parsed.protocol === 'http:' || parsed.protocol === 'https:' ) &&
			parsed.hostname &&
			! parsed.username &&
			! parsed.password
			? trimmed
			: '';
	} catch {
		return '';
	}
};

const preventPreviewNavigation = ( event: MouseEvent< HTMLAnchorElement > ) => {
	event.preventDefault();
};

const EPISODE_TYPE_OPTIONS = [
	{ label: __( 'Full', 'jetpack-podcast' ), value: 'full' },
	{ label: __( 'Trailer', 'jetpack-podcast' ), value: 'trailer' },
	{ label: __( 'Bonus', 'jetpack-podcast' ), value: 'bonus' },
];

const TRANSCRIPT_TYPE_OPTIONS = [
	{ label: __( 'WebVTT (text/vtt)', 'jetpack-podcast' ), value: 'text/vtt' },
	{ label: __( 'HTML (text/html)', 'jetpack-podcast' ), value: 'text/html' },
	{ label: __( 'SRT (application/srt)', 'jetpack-podcast' ), value: 'application/srt' },
	{ label: __( 'JSON (application/json)', 'jetpack-podcast' ), value: 'application/json' },
];

interface PeopleEditorProps {
	people: Person[];
	onChange: ( next: Person[] ) => void;
}

function PeopleEditor( { people, onChange }: PeopleEditorProps ) {
	const updatePerson = ( index: number, patch: Partial< Person > ) => {
		const next = people.map( ( person, i ) => ( i === index ? { ...person, ...patch } : person ) );
		onChange( next );
	};
	const removePerson = ( index: number ) => onChange( people.filter( ( _, i ) => i !== index ) );
	const addPerson = () => onChange( [ ...people, { name: '', role: '', href: '', img: '' } ] );

	return (
		<>
			{ people.map( ( person, index ) => (
				<div
					className={ clsx( 'jetpack-podcast-episode__person-editor', {
						'jetpack-podcast-episode__person-editor--alt': index % 2 === 1,
					} ) }
					key={ index }
				>
					<TextControl
						label={ __( 'Name', 'jetpack-podcast' ) }
						value={ person.name || '' }
						onChange={ name => updatePerson( index, { name } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Role', 'jetpack-podcast' ) }
						help={ __( 'e.g. host, guest, producer.', 'jetpack-podcast' ) }
						value={ person.role || '' }
						onChange={ role => updatePerson( index, { role } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Profile URL', 'jetpack-podcast' ) }
						type="url"
						value={ person.href || '' }
						onChange={ href => updatePerson( index, { href } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Image URL', 'jetpack-podcast' ) }
						type="url"
						value={ person.img || '' }
						onChange={ img => updatePerson( index, { img } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<Button variant="link" isDestructive onClick={ () => removePerson( index ) }>
						{ __( 'Remove person', 'jetpack-podcast' ) }
					</Button>
				</div>
			) ) }
			<Button variant="secondary" onClick={ addPerson }>
				{ __( 'Add person', 'jetpack-podcast' ) }
			</Button>
		</>
	);
}

interface SoundbitesEditorProps {
	soundbites: Soundbite[];
	onChange: ( next: Soundbite[] ) => void;
}

function SoundbitesEditor( { soundbites, onChange }: SoundbitesEditorProps ) {
	const updateSoundbite = ( index: number, patch: Partial< Soundbite > ) => {
		onChange( soundbites.map( ( sb, i ) => ( i === index ? { ...sb, ...patch } : sb ) ) );
	};
	const removeSoundbite = ( index: number ) =>
		onChange( soundbites.filter( ( _, i ) => i !== index ) );
	const addSoundbite = () => onChange( [ ...soundbites, { title: '' } ] );
	const toSeconds = ( value: string ) => {
		if ( value === '' ) {
			return undefined;
		}
		const seconds = Number( value );
		return Number.isFinite( seconds ) ? Math.max( 0, seconds ) : undefined;
	};

	return (
		<>
			{ soundbites.map( ( soundbite, index ) => (
				<div
					className={ clsx( 'jetpack-podcast-episode__person-editor', {
						'jetpack-podcast-episode__person-editor--alt': index % 2 === 1,
					} ) }
					key={ index }
				>
					<TextControl
						label={ __( 'Start time (seconds)', 'jetpack-podcast' ) }
						type="number"
						min={ 0 }
						step="any"
						value={ soundbite.startTime ?? '' }
						onChange={ value => updateSoundbite( index, { startTime: toSeconds( value ) } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Duration (seconds)', 'jetpack-podcast' ) }
						help={ __( 'Required — soundbites with no duration are skipped.', 'jetpack-podcast' ) }
						type="number"
						min={ 0 }
						step="any"
						value={ soundbite.duration ?? '' }
						onChange={ value => updateSoundbite( index, { duration: toSeconds( value ) } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Title', 'jetpack-podcast' ) }
						value={ soundbite.title || '' }
						onChange={ title => updateSoundbite( index, { title } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<Button variant="link" isDestructive onClick={ () => removeSoundbite( index ) }>
						{ __( 'Remove soundbite', 'jetpack-podcast' ) }
					</Button>
				</div>
			) ) }
			<Button variant="secondary" onClick={ addSoundbite }>
				{ __( 'Add soundbite', 'jetpack-podcast' ) }
			</Button>
		</>
	);
}

interface AlternateEnclosuresEditorProps {
	alternateEnclosures: AlternateEnclosure[];
	onChange: ( next: AlternateEnclosure[] ) => void;
}

function AlternateEnclosuresEditor( {
	alternateEnclosures,
	onChange,
}: AlternateEnclosuresEditorProps ) {
	const updateEnclosure = ( index: number, patch: Partial< AlternateEnclosure > ) => {
		onChange(
			alternateEnclosures.map( ( alt, i ) => ( i === index ? { ...alt, ...patch } : alt ) )
		);
	};
	const removeEnclosure = ( index: number ) =>
		onChange( alternateEnclosures.filter( ( _, i ) => i !== index ) );
	const addEnclosure = () =>
		onChange( [ ...alternateEnclosures, { url: '', type: '', title: '', lang: '' } ] );
	const toBitrate = ( value: string ) => {
		const bitrate = Number( value );
		return value === '' || ! Number.isInteger( bitrate ) || bitrate < 0 ? undefined : bitrate;
	};

	return (
		<>
			{ alternateEnclosures.map( ( alt, index ) => (
				<div
					className={ clsx( 'jetpack-podcast-episode__person-editor', {
						'jetpack-podcast-episode__person-editor--alt': index % 2 === 1,
					} ) }
					key={ index }
				>
					<TextControl
						label={ __( 'File URL', 'jetpack-podcast' ) }
						type="url"
						value={ alt.url || '' }
						onChange={ url => updateEnclosure( index, { url } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'MIME type', 'jetpack-podcast' ) }
						help={ __( 'Required — e.g. audio/mpeg or video/mp4.', 'jetpack-podcast' ) }
						value={ alt.type || '' }
						onChange={ type => updateEnclosure( index, { type } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Title', 'jetpack-podcast' ) }
						value={ alt.title || '' }
						onChange={ title => updateEnclosure( index, { title } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Language', 'jetpack-podcast' ) }
						help={ __( 'BCP 47 code, e.g. en or es-MX.', 'jetpack-podcast' ) }
						value={ alt.lang || '' }
						onChange={ lang => updateEnclosure( index, { lang } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Bitrate (bits per second)', 'jetpack-podcast' ) }
						type="number"
						min={ 0 }
						value={ alt.bitrate ?? '' }
						onChange={ value => updateEnclosure( index, { bitrate: toBitrate( value ) } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<Button variant="link" isDestructive onClick={ () => removeEnclosure( index ) }>
						{ __( 'Remove alternate file', 'jetpack-podcast' ) }
					</Button>
				</div>
			) ) }
			<Button variant="secondary" onClick={ addEnclosure }>
				{ __( 'Add alternate file', 'jetpack-podcast' ) }
			</Button>
		</>
	);
}

export default function PodcastEpisodeEdit( { attributes, setAttributes, context }: EditProps ) {
	const validated = useMemo(
		() => getValidatedAttributes( metadata.attributes, attributes ) as PodcastEpisodeAttributes,
		[ attributes ]
	);
	const {
		mediaId,
		mediaUrl,
		mediaType,
		mediaMimeType,
		episodeNumber,
		seasonNumber,
		episodeType = 'full',
		explicit,
		duration,
		transcriptUrl,
		transcriptType,
		chaptersUrl,
		chaptersType,
		locationName,
		license,
		licenseUrl,
		people = [],
		showPoster = true,
		showAuthor = true,
		coverArt,
		soundbites = [],
		alternateEnclosures = [],
	} = validated;

	const { postId, postType } = context || {};

	const [ postTitle ] = useEntityProp< string >( 'postType', postType, 'title', postId );
	const [ postLink ] = useEntityProp< string >( 'postType', postType, 'link', postId );
	const [ postDate ] = useEntityProp< string >( 'postType', postType, 'date', postId );
	const [ authorId ] = useEntityProp< number >( 'postType', postType, 'author', postId );
	const [ featuredImageId ] = useEntityProp< number >(
		'postType',
		postType,
		'featured_media',
		postId
	);
	// `post_excerpt` is the show notes — feed `<description>` / `<itunes:summary>`
	// read from here. Bound to the same REST field as the sidebar Excerpt panel
	// so the two controls stay in sync.
	const [ postExcerpt, setPostExcerpt ] = useEntityProp< string >(
		'postType',
		postType,
		'excerpt',
		postId
	);

	const { data: podcastSettings } = usePodcastSettings();
	const showCoverUrl = podcastSettings?.podcasting_image || '';

	const authorRecord = useSelect(
		select =>
			authorId
				? (
						select( coreStore ) as {
							getUser: ( id: number ) => { name?: string; url?: string } | null;
						}
					 ).getUser( authorId )
				: null,
		[ authorId ]
	);
	const postAuthor = authorRecord?.name || '';
	const postAuthorUrl = getSafeHttpUrl( authorRecord?.url );
	const episodeUrl = getSafeHttpUrl( postLink );

	const featuredImageUrl = useSelect(
		select => {
			if ( ! featuredImageId ) {
				return '';
			}
			const media = (
				select( coreStore ) as {
					getMedia: ( id: number ) => { source_url?: string } | null;
				}
			 ).getMedia( featuredImageId );
			return media?.source_url || '';
		},
		[ featuredImageId ]
	);

	// Editor preview mirrors the PHP chain: episode override → featured image → show cover.
	const coverArtUrl = coverArt?.url || featuredImageUrl || showCoverUrl;

	const blockProps = useBlockProps();
	const [ uploadError, setUploadError ] = useState< string | null >( null );

	const onSelectMedia = async ( media: MediaAttachment | null ) => {
		if ( ! media || ! media.url ) {
			return;
		}
		const type: 'audio' | 'video' = media.type === 'video' ? 'video' : 'audio';

		// `fileLength` on the attachment shim is the ID3 `length_formatted` string
		// (e.g. "12:00"); fall back to computing from seconds if only a number is
		// available.
		const nextDuration =
			duration ||
			( typeof media.fileLength === 'string' && media.fileLength ) ||
			( media.duration ? convertSecondsToTimeCode( media.duration ) : '' );

		const immediate: Partial< PodcastEpisodeAttributes > = {
			mediaId: media.id,
			mediaUrl: media.url,
			mediaType: type,
			mediaMimeType: media.mime || media.mime_type || '',
			duration: nextDuration || '',
		};
		setAttributes( immediate );

		if ( ! media.id ) {
			return;
		}

		// Backfill empty audio metadata from the attachment's ID3 data
		// (parsed by WordPress via wp_read_audio_metadata on upload).
		try {
			const attachment = ( await apiFetch( {
				path: `/wp/v2/media/${ media.id }`,
			} ) ) as {
				media_details?: { length_formatted?: string; length?: number };
				mime_type?: string;
			};
			const details = attachment?.media_details || {};

			const patch: Partial< PodcastEpisodeAttributes > = {};

			if ( ! immediate.duration && details.length_formatted ) {
				patch.duration = details.length_formatted;
			} else if ( ! immediate.duration && details.length ) {
				patch.duration = convertSecondsToTimeCode( details.length );
			}

			if ( ! immediate.mediaMimeType && attachment?.mime_type ) {
				patch.mediaMimeType = attachment.mime_type;
			}

			if ( Object.keys( patch ).length ) {
				setAttributes( patch );
			}
		} catch {
			// Non-fatal: media metadata is a nice-to-have, the user can fill fields manually.
		}
	};

	if ( ! postId || ! postType ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ microphone }
					label={ __( 'Podcast Episode', 'jetpack-podcast' ) }
					instructions={ __(
						'This block reads the title, author, and date from the post it lives in. Drop it inside a podcast post or singular template.',
						'jetpack-podcast'
					) }
				/>
			</div>
		);
	}

	if ( ! mediaUrl ) {
		return (
			<div { ...blockProps }>
				<MediaPlaceholder
					icon={ microphone }
					labels={ {
						title: __( 'Podcast Episode', 'jetpack-podcast' ),
						instructions: __(
							'Upload an audio or video file, or pick one from the media library, to use as the episode audio.',
							'jetpack-podcast'
						),
					} }
					accept="audio/*,video/*"
					allowedTypes={ AUDIO_VIDEO_MIME_TYPES }
					onSelect={ onSelectMedia }
					onError={ ( message: string ) => setUploadError( message ) }
					notices={
						uploadError ? <div className="components-notice is-error">{ uploadError }</div> : null
					}
				/>
			</div>
		);
	}

	const dateSettings = getDateSettings();
	const displayTitle = postTitle
		? decodeEntities( postTitle )
		: __( 'Untitled episode', 'jetpack-podcast' );

	const validSoundbites = ( Array.isArray( soundbites ) ? soundbites : [] ).filter(
		( soundbite ): soundbite is Soundbite & { startTime: number } =>
			Boolean( soundbite ) &&
			typeof soundbite === 'object' &&
			soundbite.startTime !== undefined &&
			soundbite.startTime !== null &&
			Number.isFinite( Number( soundbite.startTime ) )
	);

	const validAlternateEnclosures = (
		Array.isArray( alternateEnclosures ) ? alternateEnclosures : []
	).filter(
		alt =>
			Boolean( alt ) &&
			typeof alt === 'object' &&
			getSafeHttpUrl( alt.url ) !== '' &&
			typeof alt.type === 'string' &&
			alt.type.trim() !== ''
	);

	const validPeople = ( Array.isArray( people ) ? people : [] ).filter(
		person =>
			Boolean( person ) &&
			typeof person === 'object' &&
			typeof person.name === 'string' &&
			person.name.trim() !== ''
	);

	const validTranscriptUrl = getSafeHttpUrl( transcriptUrl );
	const validLicenseUrl = getSafeHttpUrl( licenseUrl );
	const licenseLabel = license
		? sprintf(
				/* translators: %s: license identifier (e.g. "CC-BY-4.0"). */
				_x( 'License: %s', 'episode metadata license label', 'jetpack-podcast' ),
				license
			)
		: '';

	return (
		<div { ...blockProps }>
			<BlockControls>
				<ToolbarGroup>
					<MediaReplaceFlow
						mediaId={ mediaId }
						mediaURL={ mediaUrl }
						allowedTypes={ AUDIO_VIDEO_MIME_TYPES }
						accept="audio/*,video/*"
						onSelect={ onSelectMedia }
						onError={ ( message: string ) => setUploadError( message ) }
						name={ __( 'Replace audio/video', 'jetpack-podcast' ) }
					/>
				</ToolbarGroup>
			</BlockControls>

			<InspectorControls>
				<PanelBody title={ __( 'Episode', 'jetpack-podcast' ) }>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Show notes', 'jetpack-podcast' ) }
						help={ __(
							'Episode description shown in Apple Podcasts, Spotify, and Pocket Casts. Synced with the post’s Excerpt.',
							'jetpack-podcast'
						) }
						value={ postExcerpt || '' }
						onChange={ setPostExcerpt }
						rows={ 4 }
					/>
					<TextControl
						label={ __( 'Season number', 'jetpack-podcast' ) }
						type="number"
						min={ 1 }
						value={ seasonNumber ?? '' }
						onChange={ value =>
							setAttributes( {
								seasonNumber: value === '' ? undefined : Number( value ),
							} )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Episode number', 'jetpack-podcast' ) }
						type="number"
						min={ 1 }
						value={ episodeNumber ?? '' }
						onChange={ value =>
							setAttributes( {
								episodeNumber: value === '' ? undefined : Number( value ),
							} )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<SelectControl
						label={ __( 'Episode type', 'jetpack-podcast' ) }
						value={ episodeType }
						options={ EPISODE_TYPE_OPTIONS }
						onChange={ value =>
							setAttributes( { episodeType: value as 'full' | 'trailer' | 'bonus' } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<ToggleControl
						label={ __( 'Explicit content', 'jetpack-podcast' ) }
						checked={ !! explicit }
						onChange={ value => setAttributes( { explicit: value } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show cover art', 'jetpack-podcast' ) }
						help={ __(
							'Display cover art alongside the player on the post page. Cover art stays in schema metadata either way.',
							'jetpack-podcast'
						) }
						checked={ !! showPoster }
						onChange={ value => setAttributes( { showPoster: value } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Show author', 'jetpack-podcast' ) }
						help={ __(
							'Display the post author in the byline. Hiding it also removes the author from schema metadata.',
							'jetpack-podcast'
						) }
						checked={ !! showAuthor }
						onChange={ value => setAttributes( { showAuthor: value } ) }
						__nextHasNoMarginBottom
					/>
					<BaseControl __nextHasNoMarginBottom>
						<BaseControl.VisualLabel>
							{ __( 'Cover art', 'jetpack-podcast' ) }
						</BaseControl.VisualLabel>
						<MediaUploadCheck>
							<MediaUpload
								onSelect={ ( media: MediaAttachment ) =>
									setAttributes( {
										coverArt: media?.url ? { id: media.id, url: media.url } : {},
									} )
								}
								allowedTypes={ [ 'image' ] }
								value={ coverArt?.id }
								render={ ( { open }: { open: () => void } ) => (
									<div className="jetpack-podcast-episode__cover-picker">
										<Button
											variant="secondary"
											className={ clsx( 'jetpack-podcast-episode__cover-button', {
												'jetpack-podcast-episode__cover-button--empty': ! coverArtUrl,
											} ) }
											onClick={ open }
											aria-label={
												coverArt?.url
													? __( 'Replace cover art', 'jetpack-podcast' )
													: _x( 'Set episode cover art', '', 'jetpack-podcast' )
											}
										>
											{ coverArtUrl ? (
												<img src={ coverArtUrl } alt="" />
											) : (
												<span>{ __( 'Set episode cover art', 'jetpack-podcast' ) }</span>
											) }
										</Button>
										{ coverArt?.url && (
											<div className="jetpack-podcast-episode__cover-actions">
												<Button variant="link" onClick={ open }>
													{ __( 'Replace', 'jetpack-podcast' ) }
												</Button>
												<Button
													variant="link"
													isDestructive
													onClick={ () => setAttributes( { coverArt: {} } ) }
												>
													{ __( 'Remove', 'jetpack-podcast' ) }
												</Button>
											</div>
										) }
									</div>
								) }
							/>
						</MediaUploadCheck>
						<p className="components-base-control__help">
							{ __(
								'Defaults to the post’s featured image, then the show cover art from Settings → Writing → Podcasting.',
								'jetpack-podcast'
							) }
						</p>
					</BaseControl>
				</PanelBody>

				<PanelBody title={ __( 'Audio', 'jetpack-podcast' ) }>
					<TextControl
						label={ __( 'Duration', 'jetpack-podcast' ) }
						help={ __( 'Formatted as HH:MM:SS or MM:SS.', 'jetpack-podcast' ) }
						value={ duration }
						onChange={ value => setAttributes( { duration: value } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'Transcript URL', 'jetpack-podcast' ) }
						type="url"
						value={ transcriptUrl }
						onChange={ value => setAttributes( { transcriptUrl: value } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<SelectControl
						label={ __( 'Transcript format', 'jetpack-podcast' ) }
						value={ transcriptType }
						options={ TRANSCRIPT_TYPE_OPTIONS }
						onChange={ value => setAttributes( { transcriptType: value } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<BaseControl __nextHasNoMarginBottom>
						<BaseControl.VisualLabel>
							{ __( 'Chapters', 'jetpack-podcast' ) }
						</BaseControl.VisualLabel>
						<p className="components-base-control__help">
							{ __(
								'Link to a chapters JSON file hosted on a public URL. Podcasting 2.0 players fetch the file directly and display chapter markers in their UI.',
								'jetpack-podcast'
							) }
						</p>
						<TextControl
							label={ __( 'Chapters file URL', 'jetpack-podcast' ) }
							type="url"
							value={ chaptersUrl || '' }
							onChange={ value => setAttributes( { chaptersUrl: value } ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
						{ chaptersUrl && (
							<Button
								variant="link"
								isDestructive
								onClick={ () =>
									setAttributes( {
										chaptersUrl: '',
										chaptersType: 'application/json+chapters',
									} )
								}
							>
								{ __( 'Remove chapters URL', 'jetpack-podcast' ) }
							</Button>
						) }
						<SelectControl
							label={ __( 'Chapters file format', 'jetpack-podcast' ) }
							value={ chaptersType || 'application/json+chapters' }
							options={ [
								{
									label: __( 'JSON Chapters (application/json+chapters)', 'jetpack-podcast' ),
									value: 'application/json+chapters',
								},
								{
									label: __( 'JSON (application/json)', 'jetpack-podcast' ),
									value: 'application/json',
								},
							] }
							onChange={ value => setAttributes( { chaptersType: value } ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
						<ExternalLink href="https://github.com/Podcastindex-org/podcast-namespace/blob/main/chapters/jsonChapters.md">
							{ __( 'Learn about the chapters JSON format', 'jetpack-podcast' ) }
						</ExternalLink>
					</BaseControl>
				</PanelBody>

				<PanelBody title={ __( 'Metadata', 'jetpack-podcast' ) } initialOpen={ false }>
					<TextControl
						label={ __( 'Location', 'jetpack-podcast' ) }
						help={ __(
							'Human-readable location associated with this episode.',
							'jetpack-podcast'
						) }
						value={ locationName }
						onChange={ value => setAttributes( { locationName: value } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'License', 'jetpack-podcast' ) }
						help={ __( 'e.g. CC-BY-4.0 or all rights reserved.', 'jetpack-podcast' ) }
						value={ license }
						onChange={ value => setAttributes( { license: value } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					<TextControl
						label={ __( 'License URL', 'jetpack-podcast' ) }
						type="url"
						value={ licenseUrl }
						onChange={ value => setAttributes( { licenseUrl: value } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
				</PanelBody>

				<PanelBody title={ __( 'Podcasting 2.0', 'jetpack-podcast' ) } initialOpen={ false }>
					<BaseControl __nextHasNoMarginBottom>
						<BaseControl.VisualLabel>
							{ __( 'Guests & credits', 'jetpack-podcast' ) }
						</BaseControl.VisualLabel>
						<p className="components-base-control__help">
							{ __(
								'Credit hosts, guests, and producers. Read by Podcasting 2.0 apps (Podverse, Fountain, Podcast Addict) and rendered as a credits list on the post page.',
								'jetpack-podcast'
							) }
						</p>
						<PeopleEditor
							people={ people }
							onChange={ value => setAttributes( { people: value } ) }
						/>
					</BaseControl>
					<BaseControl __nextHasNoMarginBottom>
						<BaseControl.VisualLabel>
							{ __( 'Soundbites', 'jetpack-podcast' ) }
						</BaseControl.VisualLabel>
						<p className="components-base-control__help">
							{ __(
								'Highlight clips by start time and length. Podcasting 2.0 apps surface them for sharing, and the post page shows click-to-seek buttons.',
								'jetpack-podcast'
							) }
						</p>
						<SoundbitesEditor
							soundbites={ soundbites }
							onChange={ value => setAttributes( { soundbites: value } ) }
						/>
					</BaseControl>
					<BaseControl __nextHasNoMarginBottom>
						<BaseControl.VisualLabel>
							{ __( 'Alternate files', 'jetpack-podcast' ) }
						</BaseControl.VisualLabel>
						<p className="components-base-control__help">
							{ __(
								'Offer the episode in other formats, bitrates, or languages. Listed on the post page and in the feed as alternate enclosures.',
								'jetpack-podcast'
							) }
						</p>
						<AlternateEnclosuresEditor
							alternateEnclosures={ alternateEnclosures }
							onChange={ value => setAttributes( { alternateEnclosures: value } ) }
						/>
					</BaseControl>
				</PanelBody>
			</InspectorControls>

			<article className="jetpack-podcast-episode">
				{ showPoster && coverArtUrl && (
					<figure className="jetpack-podcast-episode__poster">
						<img src={ coverArtUrl } alt="" />
					</figure>
				) }
				<div className="jetpack-podcast-episode__body">
					{ ( seasonNumber || episodeNumber || episodeType !== 'full' || explicit ) && (
						<p className="jetpack-podcast-episode__meta-line">
							{ seasonNumber ? (
								<span className="jetpack-podcast-episode__season">
									{ sprintf(
										/* translators: %d: season number. */
										__( 'Season %d', 'jetpack-podcast' ),
										seasonNumber
									) }
								</span>
							) : null }
							{ episodeNumber ? (
								<span className="jetpack-podcast-episode__episode-number">
									{ sprintf(
										/* translators: %d: episode number. */
										__( 'Episode %d', 'jetpack-podcast' ),
										episodeNumber
									) }
								</span>
							) : null }
							{ episodeType === 'trailer' && (
								<span className="jetpack-podcast-episode__badge jetpack-podcast-episode__badge--trailer">
									{ __( 'Trailer', 'jetpack-podcast' ) }
								</span>
							) }
							{ episodeType === 'bonus' && (
								<span className="jetpack-podcast-episode__badge jetpack-podcast-episode__badge--bonus">
									{ __( 'Bonus', 'jetpack-podcast' ) }
								</span>
							) }
							{ explicit && (
								<span
									className="jetpack-podcast-episode__badge jetpack-podcast-episode__badge--explicit"
									title={ __( 'Explicit content', 'jetpack-podcast' ) }
								>
									{ _x( 'E', 'short label for explicit content', 'jetpack-podcast' ) }
								</span>
							) }
						</p>
					) }

					<h3 className="jetpack-podcast-episode__title">
						{ episodeUrl ? (
							<a href={ episodeUrl } onClick={ preventPreviewNavigation }>
								{ displayTitle }
							</a>
						) : (
							displayTitle
						) }
					</h3>

					{ ( ( showAuthor && postAuthor ) || postDate || duration ) && (
						<p className="jetpack-podcast-episode__byline">
							{ showAuthor && postAuthor && (
								<span className="jetpack-podcast-episode__author">
									{ postAuthorUrl ? (
										<a href={ postAuthorUrl } onClick={ preventPreviewNavigation }>
											<span>{ postAuthor }</span>
										</a>
									) : (
										<span>{ postAuthor }</span>
									) }
								</span>
							) }
							{ postDate && (
								<time
									className="jetpack-podcast-episode__date"
									dateTime={ dateI18n( 'c', postDate ) }
								>
									{ dateI18n( dateSettings.formats.date, postDate ) }
								</time>
							) }
							{ duration && (
								<span className="jetpack-podcast-episode__duration">{ duration }</span>
							) }
						</p>
					) }

					<div className="jetpack-podcast-episode__player">
						{ mediaType === 'video' ? (
							<video
								className="jetpack-podcast-episode__video"
								src={ mediaUrl }
								controls
								preload="none"
								poster={ showPoster && coverArtUrl ? coverArtUrl : undefined }
								data-mime={ mediaMimeType || undefined }
							/>
						) : (
							<audio
								className="jetpack-podcast-episode__audio"
								src={ mediaUrl }
								controls
								preload="none"
								data-mime={ mediaMimeType || undefined }
							/>
						) }
					</div>

					{ validSoundbites.length > 0 && (
						<ul className="jetpack-podcast-episode__soundbites">
							{ validSoundbites.map( ( soundbite, index ) => {
								const startSeconds = Math.max( 0, Number( soundbite.startTime ) );
								const startLabel = formatSecondsLabel( startSeconds );
								const soundbiteTitle =
									typeof soundbite.title === 'string' ? soundbite.title.trim() : '';

								return (
									<li className="jetpack-podcast-episode__soundbite" key={ index }>
										<button
											type="button"
											className="jetpack-podcast-episode__soundbite-button"
											data-start-time={ String( startSeconds ) }
											tabIndex={ -1 }
										>
											<time className="jetpack-podcast-episode__soundbite-time">
												{ startLabel }
											</time>
											{ soundbiteTitle !== '' && (
												<>
													{ ' ' }
													<span className="jetpack-podcast-episode__soundbite-title">
														{ soundbiteTitle }
													</span>
												</>
											) }
										</button>
									</li>
								);
							} ) }
						</ul>
					) }

					{ validAlternateEnclosures.length > 0 && (
						<ul className="jetpack-podcast-episode__alternates">
							{ validAlternateEnclosures.map( ( alt, index ) => {
								const altUrl = getSafeHttpUrl( alt.url );
								const altType = typeof alt.type === 'string' ? alt.type : '';
								const altTitle = typeof alt.title === 'string' ? alt.title.trim() : '';
								const altLang = typeof alt.lang === 'string' ? alt.lang : '';
								const altBitrate = Math.trunc( Number( alt.bitrate ) || 0 );
								const details: string[] = [];
								if ( altLang !== '' ) {
									details.push( altLang );
								}
								if ( altBitrate > 0 ) {
									details.push(
										sprintf(
											/* translators: %d: bitrate in kilobits per second. */
											__( '%d kbps', 'jetpack-podcast' ),
											Math.round( altBitrate / 1000 )
										)
									);
								}
								if ( altType !== '' ) {
									details.push( altType );
								}
								const detailsLabel = details.length > 0 ? ` (${ details.join( ', ' ) })` : '';
								const displayLabel =
									altTitle !== '' ? altTitle : __( 'Alternative version', 'jetpack-podcast' );

								return (
									<li className="jetpack-podcast-episode__alternate" key={ index }>
										<a
											href={ altUrl }
											hrefLang={ altLang || undefined }
											onClick={ preventPreviewNavigation }
										>
											{ displayLabel + detailsLabel }
										</a>
									</li>
								);
							} ) }
						</ul>
					) }

					{ validPeople.length > 0 && (
						<ul className="jetpack-podcast-episode__people">
							{ validPeople.map( ( person, index ) => {
								const personName = String( person.name );
								const personRole = typeof person.role === 'string' ? person.role : '';
								const personHref = getSafeHttpUrl( person.href );
								const personImg = getSafeHttpUrl( person.img );

								return (
									<li className="jetpack-podcast-episode__person" key={ index }>
										{ personImg && <img src={ personImg } alt="" loading="lazy" /> }
										{ personHref ? (
											<a href={ personHref } onClick={ preventPreviewNavigation }>
												<span>{ personName }</span>
											</a>
										) : (
											<span>{ personName }</span>
										) }
										{ personRole && (
											<span className="jetpack-podcast-episode__person-role">{ personRole }</span>
										) }
									</li>
								);
							} ) }
						</ul>
					) }

					{ ( validTranscriptUrl || locationName || license ) && (
						<ul className="jetpack-podcast-episode__links">
							{ validTranscriptUrl && (
								<li>
									<a
										href={ validTranscriptUrl }
										className="jetpack-podcast-episode__transcript-link"
										onClick={ preventPreviewNavigation }
									>
										{ __( 'Read transcript', 'jetpack-podcast' ) }
									</a>
								</li>
							) }
							{ locationName && (
								<li className="jetpack-podcast-episode__location">{ locationName }</li>
							) }
							{ license && (
								<li className="jetpack-podcast-episode__license">
									{ validLicenseUrl ? (
										<a href={ validLicenseUrl } onClick={ preventPreviewNavigation }>
											{ licenseLabel }
										</a>
									) : (
										licenseLabel
									) }
								</li>
							) }
						</ul>
					) }
				</div>
			</article>
		</div>
	);
}
