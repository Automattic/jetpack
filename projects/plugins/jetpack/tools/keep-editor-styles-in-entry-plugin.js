const PLUGIN_NAME = 'KeepEditorStylesInEntryPlugin';

/**
 * Keeps the CSS of code that loads on demand in the stylesheet of the entry that loads it.
 *
 * The block editor shows blocks inside an iframe, and copies the page's stylesheets into it when
 * the iframe is created. A stylesheet that arrives later would be missing from an iframe created
 * after it, for example when switching to a template. The JavaScript still loads on demand.
 */
module.exports = class KeepEditorStylesInEntryPlugin {
	/**
	 * Create the plugin.
	 *
	 * @param {Function} isEditorEntry - Given an entry name, whether to keep its styles together.
	 */
	constructor( isEditorEntry ) {
		this.isEditorEntry = isEditorEntry;
	}

	apply( compiler ) {
		compiler.hooks.thisCompilation.tap( PLUGIN_NAME, compilation => {
			// After webpack has split the chunks, and before it names and writes them.
			compilation.hooks.afterOptimizeChunks.tap( PLUGIN_NAME, () => {
				const { chunkGraph } = compilation;
				const moved = [];

				for ( const [ name, entrypoint ] of compilation.entrypoints ) {
					if ( ! this.isEditorEntry( name ) ) {
						continue;
					}
					const entryChunk = entrypoint.getEntrypointChunk();
					let order = Number.MAX_SAFE_INTEGER / 2;

					for ( const chunk of entryChunk.getAllAsyncChunks() ) {
						const group = chunk.groupsIterable[ Symbol.iterator ]().next().value;
						const styles = [
							...( chunkGraph.getChunkModulesIterableBySourceType( chunk, 'css/mini-extract' ) ??
								[] ),
						].sort(
							( a, b ) => group.getModulePostOrderIndex( a ) - group.getModulePostOrderIndex( b )
						);

						for ( const module of styles ) {
							moved.push( [ chunk, module ] );
							if ( ! chunkGraph.isModuleInChunk( module, entryChunk ) ) {
								chunkGraph.connectChunkAndModule( entryChunk, module );
								entrypoint.setModulePostOrderIndex( module, order++ );
							}
						}
					}
				}

				for ( const [ chunk, module ] of moved ) {
					chunkGraph.disconnectChunkAndModule( chunk, module );
				}
			} );
		} );
	}
};
