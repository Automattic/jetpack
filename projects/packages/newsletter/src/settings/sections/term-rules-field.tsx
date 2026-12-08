/**
 * Include or exclude a taxonomy's terms, for the "where it shows" rules in the Edit rules dialog.
 */
import { useDebounce } from '@wordpress/compose';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SearchableChipSelectControl, SelectControl } from '@wordpress/ui';
import {
	fetchCategories,
	fetchRuleTaxonomies,
	fetchTerms,
	type Category,
	type RuleTaxonomy,
} from '../api';
import type { TermMode } from './placement-rules';
import type { JSX } from 'react';
import './term-rules-field.scss';

const MODE_ITEMS: Array< { value: TermMode; label: string } > = [
	{ value: 'include', label: __( 'Include', 'jetpack-newsletter' ) },
	{ value: 'exclude', label: __( 'Exclude', 'jetpack-newsletter' ) },
];

/** Shown before the site's taxonomies load, and if they fail to. */
const BUILT_IN_TAXONOMIES: RuleTaxonomy[] = [
	{
		slug: 'category',
		restBase: 'categories',
		hierarchical: true,
		name: __( 'Categories', 'jetpack-newsletter' ),
		allItems: __( 'All Categories', 'jetpack-newsletter' ),
		searchItems: __( 'Search Categories', 'jetpack-newsletter' ),
	},
	{
		slug: 'post_tag',
		restBase: 'tags',
		hierarchical: false,
		name: __( 'Tags', 'jetpack-newsletter' ),
		allItems: __( 'All Tags', 'jetpack-newsletter' ),
		searchItems: __( 'Search Tags', 'jetpack-newsletter' ),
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
		modeLabel: __( 'Include or exclude these categories', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Every category', 'jetpack-newsletter' ),
			help: __(
				'Posts in any of these categories or their sub-categories. Leave empty for every category.',
				'jetpack-newsletter'
			),
		},
		exclude: {
			placeholder: __( 'Choose categories to exclude', 'jetpack-newsletter' ),
			help: __(
				'Posts in any of these categories or their sub-categories are left out. Leave empty to leave none out.',
				'jetpack-newsletter'
			),
		},
	},
	post_tag: {
		label: __( 'Tags', 'jetpack-newsletter' ),
		modeLabel: __( 'Include or exclude these tags', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Every tag', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags. Leave empty for every tag.', 'jetpack-newsletter' ),
		},
		exclude: {
			placeholder: __( 'Choose tags to exclude', 'jetpack-newsletter' ),
			help: __(
				'Posts with any of these tags are left out. Leave empty to leave none out.',
				'jetpack-newsletter'
			),
		},
	},
};

/**
 * The field's wording: written out for categories and tags, built from the taxonomy's own labels for others.
 *
 * @param taxonomy - The taxonomy.
 * @return The wording.
 */
function getCopy( taxonomy: RuleTaxonomy ): Copy {
	if ( BUILT_IN_COPY[ taxonomy.slug ] ) {
		return BUILT_IN_COPY[ taxonomy.slug ];
	}
	const { name, hierarchical } = taxonomy;
	return {
		label: name,
		/* translators: %s: plural name of a taxonomy, such as Genres. */
		modeLabel: sprintf( __( 'Include or exclude these %s', 'jetpack-newsletter' ), name ),
		include: {
			placeholder: taxonomy.allItems,
			help: hierarchical
				? sprintf(
						/* translators: %s: plural name of a hierarchical taxonomy, such as Genres. */
						__(
							'Posts with any of these %s or the ones under them. Leave empty for all of them.',
							'jetpack-newsletter'
						),
						name
					)
				: sprintf(
						/* translators: %s: plural name of a taxonomy, such as Genres. */
						__( 'Posts with any of these %s. Leave empty for all of them.', 'jetpack-newsletter' ),
						name
					),
		},
		exclude: {
			placeholder: taxonomy.searchItems,
			help: hierarchical
				? sprintf(
						/* translators: %s: plural name of a hierarchical taxonomy, such as Genres. */
						__(
							'Posts with any of these %s or the ones under them are left out. Leave empty to leave none out.',
							'jetpack-newsletter'
						),
						name
					)
				: sprintf(
						/* translators: %s: plural name of a taxonomy, such as Genres. */
						__(
							'Posts with any of these %s are left out. Leave empty to leave none out.',
							'jetpack-newsletter'
						),
						name
					),
		},
	};
}

/**
 * The taxonomies the dialog offers, categories and tags first.
 *
 * @param enabled - Whether the form takes term rules; the list is only fetched when it does.
 * @return The taxonomies.
 */
export function useRuleTaxonomies( enabled: boolean ): RuleTaxonomy[] {
	const [ taxonomies, setTaxonomies ] = useState( BUILT_IN_TAXONOMIES );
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
			.catch( () => undefined );
	}, [ enabled ] );
	return taxonomies;
}

const SECTION_LABEL_STYLE = {
	margin: '0 0 8px',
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
): { terms: Map< number, string >; loaded: boolean } {
	const [ terms, setTerms ] = useState( () => new Map< number, string >() );
	const [ loaded, setLoaded ] = useState( false );
	const addTerms = useCallback(
		( found: Category[] ) =>
			setTerms( current => {
				const next = new Map( current );
				found.forEach( term => next.set( term.id, term.name ) );
				return next;
			} ),
		[]
	);

	// The chosen terms only need naming once; later choices come from the suggestions.
	const [ initialIds ] = useState( ids );
	const { slug, restBase } = taxonomy;
	useEffect( () => {
		// Categories have their own loader, which also works on WordPress.com Simple sites.
		const requests =
			'category' === slug
				? [ fetchCategories() ]
				: [
						fetchTerms( restBase ),
						initialIds.length ? fetchTerms( restBase, { ids: initialIds } ) : Promise.resolve( [] ),
					];
		Promise.all( requests )
			.then( results => results.forEach( addTerms ) )
			.catch( () => undefined )
			.finally( () => setLoaded( true ) );
	}, [ slug, restBase, initialIds, addTerms ] );

	useEffect( () => {
		if ( 'category' !== slug && search ) {
			fetchTerms( restBase, { search } )
				.then( addTerms )
				.catch( () => undefined );
		}
	}, [ slug, restBase, search, addTerms ] );

	return { terms, loaded };
}

type Props = {
	taxonomy: RuleTaxonomy;
	mode: TermMode;
	ids: number[];
	readOnly: boolean;
	onChange: ( taxonomy: string, patch: { mode?: TermMode; ids?: number[] } ) => void;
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
	onChange,
}: Props ): JSX.Element {
	const copy = getCopy( taxonomy );
	const { slug } = taxonomy;
	const [ search, setSearch ] = useState( '' );
	const debouncedSetSearch = useDebounce( setSearch, 300 );
	const { terms, loaded } = useTerms( taxonomy, ids, search );

	// A chosen term that no longer exists keeps a chip, so the creator can see and remove it.
	const labelFor = useCallback(
		( id: number ): string =>
			terms.get( id ) ??
			( loaded
				? sprintf(
						/* translators: %d: ID of a category, tag or other term that was deleted. */
						__( 'Deleted (#%d)', 'jetpack-newsletter' ),
						id
					)
				: `#${ id }` ),
		[ terms, loaded ]
	);
	const value = useMemo(
		() => ids.map( id => ( { value: String( id ), label: labelFor( id ) } ) ),
		[ ids, labelFor ]
	);
	// Chosen terms stay in the list even when a search does not return them.
	const items = useMemo( () => {
		const chosen = new Set( value.map( item => item.value ) );
		const others = Array.from( terms, ( [ id, name ] ) => ( {
			value: String( id ),
			label: name,
		} ) );
		return [ ...value, ...others.filter( item => ! chosen.has( item.value ) ) ];
	}, [ terms, value ] );

	const handleModeChange = useCallback(
		( item: { value: string } | null ) =>
			item && onChange( slug, { mode: item.value as TermMode } ),
		[ slug, onChange ]
	);
	const handleValueChange = useCallback(
		( chosen: Array< { value: string } > ) =>
			onChange( slug, { ids: chosen.map( item => Number( item.value ) ) } ),
		[ slug, onChange ]
	);

	const modeItem = MODE_ITEMS.find( item => item.value === mode ) ?? MODE_ITEMS[ 0 ];

	return (
		<div>
			<p style={ SECTION_LABEL_STYLE } aria-hidden="true">
				{ copy.label }
			</p>
			<div style={ { display: 'flex', gap: 8, alignItems: 'flex-start' } }>
				<div style={ { width: 128, flexShrink: 0 } }>
					<SelectControl
						label={ copy.modeLabel }
						hideLabelFromVision
						items={ MODE_ITEMS }
						value={ modeItem }
						disabled={ readOnly }
						onValueChange={ handleModeChange }
					/>
				</div>
				<div style={ { flex: 1, minWidth: 0 } }>
					<SearchableChipSelectControl
						className="jetpack-rules-terms"
						label={ copy.label }
						hideLabelFromVision
						searchPlaceholder={ copy[ mode ].placeholder }
						items={ items }
						value={ value }
						isItemEqualToValue={ isSameTerm }
						onValueChange={ handleValueChange }
						onInputValueChange={ debouncedSetSearch }
						disabled={ readOnly }
					/>
				</div>
			</div>
			<p style={ HELP_STYLE }>{ copy[ mode ].help }</p>
		</div>
	);
}
