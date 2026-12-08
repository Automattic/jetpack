/**
 * Include or exclude categories or tags, for the "where it shows" rules in the Edit rules dialog.
 * The token field works in names, like `CreatableCategoriesControl`; the rules keep term IDs.
 */
import { FormTokenField } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SelectControl } from '@wordpress/ui';
import { fetchCategories, fetchTags, type Category } from '../api';
import type { TermMode } from './placement-rules';
import type { JSX } from 'react';
import './term-rules-field.scss';

export type Taxonomy = 'categories' | 'tags';

const MODE_ITEMS: Array< { value: TermMode; label: string } > = [
	{ value: 'include', label: __( 'Include', 'jetpack-newsletter' ) },
	{ value: 'exclude', label: __( 'Exclude', 'jetpack-newsletter' ) },
];

const COPY = {
	categories: {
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
				'Posts in any of these categories or their sub-categories are left out.',
				'jetpack-newsletter'
			),
		},
	},
	tags: {
		label: __( 'Tags', 'jetpack-newsletter' ),
		modeLabel: __( 'Include or exclude these tags', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Every tag', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags. Leave empty for every tag.', 'jetpack-newsletter' ),
		},
		exclude: {
			placeholder: __( 'Choose tags to exclude', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags are left out.', 'jetpack-newsletter' ),
		},
	},
} as const;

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

/**
 * Terms the field can name: every category, or the chosen tags plus those matching the search.
 *
 * @param taxonomy - Which terms.
 * @param ids      - Chosen term IDs, named even when not in the search results.
 * @param search   - Tag search text.
 * @return Known terms, and whether the chosen ones have been looked up.
 */
function useTerms(
	taxonomy: Taxonomy,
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
	useEffect( () => {
		let request: Promise< Category[] > = Promise.resolve( [] );
		if ( 'categories' === taxonomy ) {
			request = fetchCategories();
		} else if ( initialIds.length ) {
			request = fetchTags( { ids: initialIds } );
		}
		request
			.then( addTerms )
			.catch( () => undefined )
			.finally( () => setLoaded( true ) );
	}, [ taxonomy, initialIds, addTerms ] );

	useEffect( () => {
		if ( 'tags' === taxonomy && search ) {
			fetchTags( { search } )
				.then( addTerms )
				.catch( () => undefined );
		}
	}, [ taxonomy, search, addTerms ] );

	return { terms, loaded };
}

type Props = {
	taxonomy: Taxonomy;
	mode: TermMode;
	ids: number[];
	readOnly: boolean;
	onChange: ( taxonomy: Taxonomy, patch: { mode?: TermMode; ids?: number[] } ) => void;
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
	const copy = COPY[ taxonomy ];
	const [ search, setSearch ] = useState( '' );
	const debouncedSetSearch = useDebounce( setSearch, 300 );
	const { terms, loaded } = useTerms( taxonomy, ids, search );

	// A chosen term that no longer exists keeps a token, so the creator can see and remove it.
	const labelFor = useCallback(
		( id: number ): string =>
			terms.get( id ) ??
			( loaded
				? sprintf(
						/* translators: %d: ID of a category or tag that was deleted. */
						__( 'Deleted (#%d)', 'jetpack-newsletter' ),
						id
					)
				: `#${ id }` ),
		[ terms, loaded ]
	);
	const idByName = useMemo( () => {
		const map = new Map< string, number >();
		terms.forEach( ( name, id ) => map.set( name.toLowerCase(), id ) );
		// Chosen terms win over others with the same name.
		ids.forEach( id => map.set( labelFor( id ).toLowerCase(), id ) );
		return map;
	}, [ terms, ids, labelFor ] );

	const handleModeChange = useCallback(
		( item: { value: string } | null ) =>
			item && onChange( taxonomy, { mode: item.value as TermMode } ),
		[ taxonomy, onChange ]
	);
	const handleTokensChange = useCallback(
		( tokens: Array< string | { value: string } > ) => {
			const next = tokens
				.map( token =>
					idByName.get( ( 'string' === typeof token ? token : token.value ).toLowerCase() )
				)
				// A typed name that matches no term is dropped: the rules never create terms.
				.filter( ( id ): id is number => undefined !== id );
			onChange( taxonomy, { ids: Array.from( new Set( next ) ) } );
		},
		[ taxonomy, idByName, onChange ]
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
				<div style={ { flex: 1, minWidth: 0 } } className="jetpack-rules-terms">
					<FormTokenField
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ copy.label }
						placeholder={ copy[ mode ].placeholder }
						value={ ids.map( labelFor ) }
						suggestions={ Array.from( terms.values() ) }
						onChange={ handleTokensChange }
						onInputChange={ debouncedSetSearch }
						disabled={ readOnly }
						__experimentalExpandOnFocus
						__experimentalShowHowTo={ false }
					/>
				</div>
			</div>
			<p style={ HELP_STYLE }>{ copy[ mode ].help }</p>
		</div>
	);
}
