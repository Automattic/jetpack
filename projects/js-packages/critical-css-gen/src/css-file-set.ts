import { BrowserInterface } from './browser-interface.ts';
import { HttpError, UnknownError, UrlError } from './errors.ts';
import { mergeOrders } from './merge-orders.ts';
import { StyleAST } from './style-ast.ts';
import { FilterSpec, StylesheetLink } from './types.ts';

// Maximum number of iterations when pruning unused variables.
const maxVarPruneIterations = 10;

type CSSFile = {
	css: string;
	ast: StyleAST;
	pages: Set< string >;
	// One entry per time a single page links this CSS, last link first.
	copies: CSSFileCopy[];
};

type CSSFileCopy = { file: CSSFile };

/**
 * Represents a set of CSS files found on one or more HTML page. Automatically de-duplicates
 * CSS files by URL and by content, and parses each into an Abstract Syntax Tree. Also tracks
 * all errors that occur while loading or parsing CSS.
 */
export class CSSFileSet {
	private downloads: { [ url: string ]: Promise< string > };
	private cssFiles: CSSFile[];
	private pageOrders: CSSFileCopy[][];
	private errors: { [ url: string ]: Error };
	private internalStyles: { [ url: string ]: StyleAST } = {};

	constructor( private browserInterface: BrowserInterface ) {
		this.downloads = {};
		this.cssFiles = [];
		this.pageOrders = [];
		this.errors = {};
	}

	/**
	 * Add a page's stylesheets to this set.
	 *
	 * @param {string}           page  - URL of the page the stylesheets were found on.
	 * @param {StylesheetLink[]} links - The page's stylesheet links, in order.
	 */
	async addMultiple( page: string, links: StylesheetLink[] ) {
		const files = await Promise.all( links.map( link => this.add( page, link ) ) );

		// Keep every copy of a repeated stylesheet: its first sets the @layer order, its last wins the cascade.
		const copyCounts = new Map< CSSFile, number >();
		const pageOrder: CSSFileCopy[] = [];
		// Count from the last copy, which decides the cascade, so it lines up with the same CSS on other pages.
		for ( const file of files.reverse() ) {
			if ( file ) {
				const index = copyCounts.get( file ) ?? 0;
				copyCounts.set( file, index + 1 );
				file.copies[ index ] ??= { file };
				pageOrder.unshift( file.copies[ index ] );
			}
		}

		this.pageOrders.push( pageOrder );
	}

	async addInternalStyles( page: string, internalStyles: string ) {
		this.internalStyles[ page ] = StyleAST.parse( internalStyles );
	}

	/**
	 * Add a stylesheet from an HTML page to this set.
	 *
	 * @param {string}         page - URL of the page the stylesheet was found on.
	 * @param {StylesheetLink} link - The page's link to the stylesheet.
	 * @return {Promise<CSSFile | null>} The stored file, or null if it could not be loaded.
	 */
	private async add( page: string, link: StylesheetLink ): Promise< CSSFile | null > {
		try {
			this.downloads[ link.url ] ??= this.download( link.url );
			let css = await this.downloads[ link.url ];

			// If there is an implied media query from the css's <link> tag, wrap the CSS in it.
			if ( link.media ) {
				css = '@media ' + link.media + ' {\n' + css + '\n}';
			}

			return this.storeCss( page, link.url, css );
		} catch ( err ) {
			// Wrap any unfamiliar fetch errors in an unknown error. Each URL reports only its first error.
			this.errors[ link.url ] ??=
				err instanceof UrlError ? err : new UnknownError( { url: link.url, message: err.message } );
			return null;
		}
	}

	/**
	 * Fetch the CSS at a URL.
	 *
	 * @param {string} url - The CSS file URL.
	 * @return {Promise<string>} The CSS.
	 */
	private async download( url: string ): Promise< string > {
		const response = await this.browserInterface.fetch( url, {}, 'css' );
		if ( ! response.ok ) {
			throw new HttpError( { code: response.status, url } );
		}

		return response.text();
	}

	/**
	 * Collates an object describing the selectors found in the CSS files in this set, and which
	 * HTML page URLs include them (via CSS files)
	 *
	 * @return {object} - An object with selector text keys, each containing a Set of page URLs (strings)
	 */
	collateSelectorPages(): { [ selector: string ]: Set< string > } {
		const selectors = {};

		for ( const file of this.cssFiles ) {
			file.ast.forEachSelector( selector => {
				if ( ! selectors[ selector ] ) {
					selectors[ selector ] = new Set();
				}

				file.pages.forEach( pageUrl => selectors[ selector ].add( pageUrl ) );
			} );
		}

		return selectors;
	}

	/**
	 * Applies filters to the properties or atRules in each AST in this set of CSS files.
	 * Mutates each AST in-place.
	 *
	 * @param {FilterSpec} filters - Object containing property and atRule filter functions.
	 */
	applyFilters( filters: FilterSpec ): void {
		for ( const file of this.cssFiles ) {
			file.ast.applyFilters( filters );
		}
	}

	/**
	 * Returns a new AST which is pruned appropriately for the specified contentWindow, and the
	 * set of selectors that are worth keeping. (i.e.: appear above the fold).
	 *
	 * @param {Set<string>} usefulSelectors - Set of selectors to keep.
	 * @return {StyleAST[]} Array of pruned StyleAST objects.
	 */
	prunedAsts( usefulSelectors: Set< string > ): StyleAST[] {
		// Perform basic pruning.
		let asts = mergeOrders( this.pageOrders ).map( ( { file } ) => {
			return file.ast.pruned( usefulSelectors );
		} );

		const internallyUsedVariables = new Set< string >();
		Object.values( this.internalStyles ).reduce( ( set, ast ) => {
			ast.getUsedVariables().forEach( v => set.add( v ) );
			return set;
		}, internallyUsedVariables );

		// Repeatedly prune unused variables (up to maxVarPruneIterations), to catch vars which are
		// only used to define other vars which aren't used.
		let prevUsedVariables;
		for ( let i = 0; i < maxVarPruneIterations; i++ ) {
			// Gather the set of used variables.
			const usedVariables = asts.reduce( ( set, ast ) => {
				ast.getUsedVariables().forEach( v => set.add( v ) );
				return set;
			}, new Set< string >() );

			// If the number of used vars hasn't changed since last iteration, stop early.
			if ( prevUsedVariables && prevUsedVariables.size === usedVariables.size ) {
				break;
			}

			// Prune unused variables, keep a sum of pruned variables.
			const prunedCount = asts.reduce( ( sum, ast ) => {
				sum += ast.pruneUnusedVariables(
					new Set( [ ...usedVariables, ...internallyUsedVariables ] )
				);
				return sum;
			}, 0 );

			// If no variables were pruned this iteration, stop early.
			if ( prunedCount === 0 ) {
				break;
			}

			prevUsedVariables = usedVariables;
		}

		// Find all fonts used across all ASTs, and prune all that are not referenced.
		const fontWhitelist = asts.reduce( ( set, ast ) => {
			ast.getUsedFontFamilies().forEach( font => set.add( font ) );
			return set;
		}, new Set< string >() );

		// Remove any fonts that aren't used above the fold.
		asts.forEach( ast => ast.pruneNonCriticalFonts( fontWhitelist ) );

		// Throw away any ASTs without rules.
		asts = asts.filter( ast => ast.ruleCount() > 0 );

		return asts;
	}

	/**
	 * Store the specified css found at the cssUrl for an HTML page, de-duplicating CSS files by
	 * content along the way.
	 *
	 * @param {string} page   - URL of HTML page this CSS file was found on.
	 * @param {string} cssUrl - URL of the CSS file.
	 * @param {string} css    - Content of the CSS File.
	 * @return {CSSFile} The stored file.
	 */
	private storeCss( page: string, cssUrl: string, css: string ): CSSFile {
		// De-duplicate css contents in case cache busters in URLs or WAFs, etc confound URL de-duplication.
		const matchingFile = this.cssFiles.find( file => file.css === css );
		if ( matchingFile ) {
			matchingFile.pages.add( page );
			return matchingFile;
		}

		// Parse the CSS into an AST.
		const ast = StyleAST.parse( css );

		// Make sure relative URLs in the AST are absolute.
		ast.absolutifyUrls( cssUrl );

		const file = { css, ast, pages: new Set( [ page ] ), copies: [] };
		this.cssFiles.push( file );
		return file;
	}

	/**
	 * Returns a list of errors that occurred while fetching or parsing these CSS files.
	 *
	 * @return {Error[]} - List of errors that occurred.
	 */
	getErrors() {
		return Object.values( this.errors );
	}
}
