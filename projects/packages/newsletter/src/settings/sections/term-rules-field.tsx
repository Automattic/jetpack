/**
 * Include or exclude a taxonomy's terms, for the "where it shows" rules in the Edit rules dialog.
 */
import { useDebounce } from '@wordpress/compose';
import { useCallback, useContext, useEffect, useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _x, sprintf } from '@wordpress/i18n';
import { SearchableChipSelectControl, SelectControl } from '@wordpress/ui';
import { fetchRuleTaxonomies, fetchTerms, type Category, type RuleTaxonomy } from '../api';
import { CategoriesContext } from '../categories-context';
import type { TermLookup, TermMode, TermRuleChange } from './placement-rules';
import type { JSX } from 'react';
import './term-rules-field.scss';

const EMPTY_FILTERS: Record< string, { placeholder: string; help: string } > = {
	category: {
		placeholder: __( 'Every category', 'jetpack-newsletter' ),
		help: __( 'Leave empty for every category.', 'jetpack-newsletter' ),
	},
	post_tag: {
		placeholder: __( 'Every tag', 'jetpack-newsletter' ),
		help: __( 'Leave empty for every tag.', 'jetpack-newsletter' ),
	},
};

const MODE_ITEMS: Array< { value: TermMode; label: string } > = [
	{ value: 'include', label: __( 'Include', 'jetpack-newsletter' ) },
	{ value: 'exclude', label: __( 'Exclude', 'jetpack-newsletter' ) },
];

/** Offered when the site's taxonomies fail to load. */
export const BUILT_IN_TAXONOMIES: RuleTaxonomy[] = [
	{
		slug: 'category',
		restBase: 'categories',
		hierarchical: true,
		name: __( 'Categories', 'jetpack-newsletter' ),
		allItems: __( 'All categories', 'jetpack-newsletter' ),
		searchItems: __( 'Search categories', 'jetpack-newsletter' ),
	},
	{
		slug: 'post_tag',
		restBase: 'tags',
		hierarchical: false,
		name: __( 'Tags', 'jetpack-newsletter' ),
		allItems: __( 'All tags', 'jetpack-newsletter' ),
		searchItems: __( 'Search tags', 'jetpack-newsletter' ),
	},
];

type Copy = {
	label: string;
	modeLabel: string;
	include: { placeholder: string; help: string };
	exclude: { placeholder: string; help: string };
};

const BUILT_IN_COPY: Record< string, Copy > = {
	category: {
		label: __( 'Categories', 'jetpack-newsletter' ),
		modeLabel: __( 'Category filter', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Choose categories to include', 'jetpack-newsletter' ),
			help: __( 'Posts in any of these categories or their sub-categories.', 'jetpack-newsletter' ),
		},
		exclude: {
			placeholder: __( 'Choose categories to exclude', 'jetpack-newsletter' ),
			help: __(
				'Posts in any of these categories or their sub-categories are left out.',
				'jetpack-newsletter'
			),
		},
	},
	post_tag: {
		label: __( 'Tags', 'jetpack-newsletter' ),
		modeLabel: __( 'Tag filter', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Choose tags to include', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags.', 'jetpack-newsletter' ),
		},
		exclude: {
			placeholder: __( 'Choose tags to exclude', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags are left out.', 'jetpack-newsletter' ),
		},
	},
};

// Separate strings, not a ternary around __(): minifying would merge the calls into one non-literal msgid.
const CATEGORY_PLACEHOLDERS = {
	error: __( 'Failed to load categories', 'jetpack-newsletter' ),
	loading: __( 'Loading categories…', 'jetpack-newsletter' ),
};

const TERM_PLACEHOLDERS = {
	error: __( 'Failed to load terms', 'jetpack-newsletter' ),
	loading: __( 'Loading terms…', 'jetpack-newsletter' ),
};

const DELETED_HELP = {
	include: __( 'The selected terms were deleted. No posts match this rule.', 'jetpack-newsletter' ),
	exclude: __(
		'The selected terms were deleted. No posts are excluded by this rule.',
		'jetpack-newsletter'
	),
};

const OTHER_HELP = {
	hierarchical: {
		include: __( 'Posts with any of these terms or their child terms.', 'jetpack-newsletter' ),
		exclude: __(
			'Posts with any of these terms or their child terms are left out.',
			'jetpack-newsletter'
		),
	},
	flat: {
		include: __( 'Posts with any of these terms.', 'jetpack-newsletter' ),
		exclude: __( 'Posts with any of these terms are left out.', 'jetpack-newsletter' ),
	},
};

/**
 * The field's wording: written out for categories and tags, and generic for others, whose names can't be inflected.
 *
 * @param taxonomy - The taxonomy.
 * @return The wording.
 */
function getCopy( taxonomy: RuleTaxonomy ): Copy {
	if ( BUILT_IN_COPY[ taxonomy.slug ] ) {
		return BUILT_IN_COPY[ taxonomy.slug ];
	}
	const help = OTHER_HELP[ taxonomy.hierarchical ? 'hierarchical' : 'flat' ];
	return {
		label: taxonomy.name,
		modeLabel: __( 'Term filter', 'jetpack-newsletter' ),
		include: { placeholder: taxonomy.searchItems, help: help.include },
		exclude: { placeholder: taxonomy.searchItems, help: help.exclude },
	};
}

/**
 * The taxonomies the Edit rules dialog offers, categories and tags first.
 *
 * Loaded with the settings page, so the dialog opens with all its rows.
 *
 * @param enabled - Whether the Edit rules links show; the list is only fetched when they do.
 * @return The taxonomies, or null while they load.
 */
export function useRuleTaxonomies( enabled: boolean ): RuleTaxonomy[] | null {
	const [ taxonomies, setTaxonomies ] = useState< RuleTaxonomy[] | null >( null );
	useEffect( () => {
		if ( ! enabled ) {
			return;
		}
		fetchRuleTaxonomies()
			.then( found => {
				const builtIn = BUILT_IN_TAXONOMIES.filter( known =>
					found.some( taxonomy => taxonomy.slug === known.slug )
				);
				const others = found.filter( taxonomy => ! BUILT_IN_COPY[ taxonomy.slug ] );
				setTaxonomies( [ ...builtIn, ...others ] );
			} )
			.catch( () => setTaxonomies( BUILT_IN_TAXONOMIES ) );
	}, [ enabled ] );
	return taxonomies;
}

const SECTION_LABEL_STYLE = {
	marginBlockEnd: 8,
	fontSize: 11,
	lineHeight: '16px',
	fontWeight: 500,
	textTransform: 'uppercase' as const,
	color: 'var(--wpds-color-foreground-content-neutral, #1e1e1e)',
};

const HELP_STYLE = {
	margin: '8px 0 0',
	fontSize: 12,
	lineHeight: '16px',
	color: 'var(--wpds-color-foreground-content-neutral-weak, #757575)',
};

const isSameTerm = ( item: { value: string }, chosen: { value: string } ) =>
	item.value === chosen.value;

type TermItem = { value: string; label: string; description?: string };

const getCategoryItems = ( categories: Category[] ) => {
	const byId = new Map( categories.map( category => [ category.id, category ] ) );
	const items = new Map< number, TermItem >();
	for ( const { id, name, parent } of categories ) {
		const visited = new Set( [ id ] );
		let parentId = parent;
		let description: string | undefined;
		while ( parentId && ! visited.has( parentId ) ) {
			const ancestor = byId.get( parentId );
			if ( ! ancestor ) {
				break;
			}
			visited.add( parentId );
			const label = decodeEntities( ancestor.name );
			description = description
				? sprintf(
						/* translators: 1: Parent category, 2: Path to its descendant. */
						_x( '%1$s › %2$s', 'category ancestors', 'jetpack-newsletter' ),
						label,
						description
					)
				: label;
			parentId = ancestor.parent;
		}
		items.set( id, { value: String( id ), label: decodeEntities( name ), description } );
	}
	return items;
};

const renderCategoryChips = ( selected: TermItem[] ) =>
	selected.map( ( { value, label, description } ) => (
		<SearchableChipSelectControl.ChipWithRemove
			key={ value }
			aria-label={
				description
					? sprintf(
							/* translators: 1: Category name, 2: Ancestor categories. */
							_x( '%1$s (%2$s)', 'category chip', 'jetpack-newsletter' ),
							label,
							description
						)
					: undefined
			}
		>
			{ label }
			{ description && <span className="jetpack-rules-terms__path">{ description }</span> }
		</SearchableChipSelectControl.ChipWithRemove>
	) );

/**
 * Terms the field can name: every category, or the first terms, the chosen ones and those matching the search.
 *
 * @param taxonomy - The taxonomy.
 * @param ids      - Chosen term IDs, named even when not in the search results.
 * @param search   - Search text.
 * @return Known terms, and whether the chosen ones have been looked up.
 */
function useTerms(
	taxonomy: RuleTaxonomy,
	ids: number[],
	search: string
): { terms: Map< number, TermItem >; loaded: boolean; error?: string | null } {
	const { categories, error, loadCategories } = useContext( CategoriesContext );
	const [ terms, setTerms ] = useState( () => new Map< number, TermItem >() );
	const [ loaded, setLoaded ] = useState( false );
	const [ failed, setFailed ] = useState( false );
	const addTerms = useCallback(
		( found: Category[] ) =>
			setTerms( current => {
				const next = new Map( current );
				found.forEach( ( { id, name } ) => next.set( id, { value: String( id ), label: name } ) );
				return next;
			} ),
		[]
	);

	// The chosen terms only need naming once; later choices come from the suggestions.
	const [ initialIds ] = useState( ids );
	const [ failedOnOpen ] = useState( !! error );
	const { slug, restBase } = taxonomy;
	useEffect( () => {
		if ( 'category' === slug ) {
			if ( failedOnOpen ) {
				loadCategories();
			}
			return;
		}
		Promise.all( [
			fetchTerms( restBase ),
			initialIds.length ? fetchTerms( restBase, { ids: initialIds } ) : Promise.resolve( [] ),
		] )
			.then( results => {
				results.forEach( addTerms );
				setLoaded( true );
			} )
			.catch( () => setFailed( true ) );
	}, [ slug, restBase, initialIds, addTerms, failedOnOpen, loadCategories ] );

	useEffect( () => {
		if ( 'category' !== slug && search ) {
			fetchTerms( restBase, { search } )
				.then( addTerms )
				.catch( () => undefined );
		}
	}, [ slug, restBase, search, addTerms ] );

	const categoryItems = useMemo(
		() => ( 'category' === slug && categories ? getCategoryItems( categories ) : null ),
		[ slug, categories ]
	);
	return 'category' === slug
		? { terms: categoryItems ?? terms, loaded: !! categoryItems, error }
		: { terms, loaded, error: failed ? TERM_PLACEHOLDERS.error : null };
}

type Props = {
	taxonomy: RuleTaxonomy;
	mode: TermMode | 'all';
	ids: number[];
	readOnly: boolean;
	emptyMeansAll?: boolean;
	onChange: ( taxonomy: string, patch: TermRuleChange ) => void;
	onLookup?: ( taxonomy: string, lookup: TermLookup ) => void;
};

/**
 * Include or exclude select plus the chosen terms.
 *
 * @param {Props} props - Component props.
 * @return {JSX.Element} The field.
 */
export default function TermRulesField( {
	taxonomy,
	mode,
	ids,
	readOnly,
	emptyMeansAll = false,
	onChange,
	onLookup,
}: Props ): JSX.Element {
	const copy = getCopy( taxonomy );
	const { slug } = taxonomy;
	const [ search, setSearch ] = useState( '' );
	const debouncedSetSearch = useDebounce( setSearch, 300 );
	const { terms, loaded, error } = useTerms( taxonomy, ids, search );
	const disabled = readOnly || ! loaded;
	const all = mode === 'all';
	const placeholders = 'category' === slug ? CATEGORY_PLACEHOLDERS : TERM_PLACEHOLDERS;
	let placeholder = all ? taxonomy.searchItems : copy[ mode ].placeholder;
	if ( emptyMeansAll && ! ids.length ) {
		placeholder = EMPTY_FILTERS[ slug ]?.placeholder ?? taxonomy.allItems;
	}
	if ( ! loaded ) {
		placeholder = error ? placeholders.error : placeholders.loading;
	}

	useEffect( () => {
		const unavailable = error ? null : undefined;
		onLookup?.( slug, loaded ? terms : unavailable );
	}, [ slug, terms, loaded, error, onLookup ] );

	let help = all ? null : copy[ mode ].help;
	if ( emptyMeansAll && loaded ) {
		help = [ help, EMPTY_FILTERS[ slug ]?.help ].join( ' ' );
		if ( ids.some( id => ! terms.has( id ) ) ) {
			help = __(
				'Remove or replace deleted terms before saving. An empty filter matches all posts.',
				'jetpack-newsletter'
			);
		}
	} else if ( ! all && loaded && ! ids.some( id => terms.has( id ) ) ) {
		const message = ids.length
			? DELETED_HELP[ mode ]
			: __( 'No terms are selected.', 'jetpack-newsletter' );
		help = readOnly
			? message
			: sprintf(
					/* translators: 1: Why the selection is invalid. 2: The option that removes a restriction, e.g. All tags. */
					__( '%1$s Choose at least one term or select %2$s.', 'jetpack-newsletter' ),
					message,
					taxonomy.allItems
				);
	}

	// A chosen term that no longer exists keeps a chip, so the creator can see and remove it.
	const value = useMemo( () => {
		if ( ! loaded ) {
			return [];
		}
		return ids.map(
			id =>
				terms.get( id ) ?? {
					value: String( id ),
					label: sprintf(
						/* translators: %d: ID of a category, tag or other term that was deleted. */
						__( 'Deleted (#%d)', 'jetpack-newsletter' ),
						id
					),
				}
		);
	}, [ ids, terms, loaded ] );
	// Chosen terms stay in the list even when a search does not return them.
	const items = useMemo( () => {
		const chosen = new Set( value.map( item => item.value ) );
		const others = Array.from( terms.values() );
		return [ ...value, ...others.filter( item => ! chosen.has( item.value ) ) ];
	}, [ terms, value ] );

	const handleModeChange = useCallback(
		( item: { value: string } | null ) =>
			item && onChange( slug, { mode: item.value as TermMode | 'all' } ),
		[ slug, onChange ]
	);
	const handleValueChange = useCallback(
		( chosen: Array< { value: string } > ) =>
			onChange( slug, { ids: chosen.map( item => Number( item.value ) ) } ),
		[ slug, onChange ]
	);

	const modes = useMemo(
		() =>
			emptyMeansAll ? MODE_ITEMS : [ { value: 'all', label: taxonomy.allItems }, ...MODE_ITEMS ],
		[ taxonomy.allItems, emptyMeansAll ]
	);
	const modeItem = modes.find( item => item.value === mode );

	return (
		<fieldset className="jetpack-rules-term-field">
			<legend style={ SECTION_LABEL_STYLE }>{ copy.label }</legend>
			<div style={ { display: 'flex', gap: 8, alignItems: 'flex-start' } }>
				<div style={ { inlineSize: 'max-content', maxInlineSize: '50%', flexShrink: 0 } }>
					<SelectControl
						label={ copy.modeLabel }
						hideLabelFromVision
						items={ modes }
						value={ modeItem }
						disabled={ disabled }
						onValueChange={ handleModeChange }
					/>
				</div>
				<div style={ { flex: 1, minInlineSize: 0 } }>
					<SearchableChipSelectControl
						className="jetpack-rules-terms"
						label={ copy.label }
						hideLabelFromVision
						searchPlaceholder={ placeholder }
						items={ items }
						value={ value }
						chipsContent={ 'category' === slug ? renderCategoryChips : undefined }
						isItemEqualToValue={ isSameTerm }
						onValueChange={ handleValueChange }
						onInputValueChange={ debouncedSetSearch }
						disabled={ disabled || all }
					/>
				</div>
			</div>
			{ help && (
				<p role="status" style={ HELP_STYLE }>
					{ help }
				</p>
			) }
		</fieldset>
	);
}
