import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Field, Input, Stack, Text } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import { quoteTokens } from '../tokens';
import { ProductIcon } from './product-icon';
import type { CatalogItem } from '../types';

type Props = {
	kind: 'trigger' | 'action';
	items: CatalogItem[];
	onPick: ( item: CatalogItem ) => void;
};

/** Whether every typed word is somewhere in the item's name, description or other names. */
const matches = ( item: CatalogItem, search: string ) => {
	const text = [ item.label, item.description, item.product, item.keywords ]
		.join( ' ' )
		.toLowerCase();
	return search
		.toLowerCase()
		.split( /\s+/ )
		.every( word => text.includes( word ) );
};

/** A searchable cloud of clickable chips. */
export function Palette( { kind, items, onPick }: Props ) {
	const [ search, setSearch ] = useState( '' );
	const found = items.filter( item => matches( item, search ) );

	return (
		<Stack direction="column" gap="md" className="jetpack-flow-enter">
			<Field.Root>
				<Field.Label>{ __( 'Search', 'jetpack-flow-pkg' ) }</Field.Label>
				<Input { ...noAutofill } type="search" value={ search } onValueChange={ setSearch } />
			</Field.Root>
			<Stack wrap="wrap" gap="sm" className="jetpack-flow-palette">
				{ found.map( item => (
					<button
						type="button"
						key={ item.id }
						className={ `jetpack-flow-chip jetpack-flow-chip--${ kind }` }
						title={ quoteTokens( item.description ) }
						onClick={ () => onPick( item ) }
					>
						<ProductIcon product={ item.product } />
						<Text variant="body-sm">{ item.label }</Text>
					</button>
				) ) }
			</Stack>
			<Text variant="body-sm" role="status">
				{ found.length === 0 && __( 'Nothing found.', 'jetpack-flow-pkg' ) }
			</Text>
		</Stack>
	);
}
