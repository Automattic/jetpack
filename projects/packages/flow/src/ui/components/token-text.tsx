import { splitTokens, tokenLabel } from '../tokens';

export const TOKEN_CLASS = 'jetpack-flow-badge jetpack-flow-badge--token';

/** Text with its tokens as badges. */
export const TokenText = ( { text }: { text: string } ) => (
	<>
		{ splitTokens( text ).map( ( part, index ) =>
			index % 2 ? (
				<span key={ index } className={ TOKEN_CLASS }>
					{ tokenLabel( part ) }
				</span>
			) : (
				part
			)
		) }
	</>
);
