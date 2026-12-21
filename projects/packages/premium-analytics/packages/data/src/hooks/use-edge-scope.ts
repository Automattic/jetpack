/**
 * Internal dependencies
 */
import { toEdgePath, type EdgeScopeParams } from '../queries/edge-window';
import { toPostId } from '../utils/to-post-id';
import { useStatsPost } from './use-stats-post';
import type { ReportParams } from '../utils/search';

type EdgeReport = {
	primary: { data?: unknown };
	comparison: { data?: unknown };
	comparisonRows?: unknown;
};

/**
 * The params an edge template reads: on a post's page, the post's path from its Stats permalink.
 *
 * The edge logs have no post ID, so a post-scoped report counts the post's path instead. Until the
 * path is known the report must not run, or it would count the whole site.
 *
 * @param params - The report params, scoped to a post by `post_id`.
 * @return The params to query with, and whether the post's path is known.
 */
export function useEdgeScope< TParams extends ReportParams >( params: TParams ) {
	const postId = toPostId( params.post_id );
	const isPostScoped = postId > 0;
	// The post page header reads the same query, so this is served from its cache.
	const post = useStatsPost( { postId, fields: [ 'post' ] }, { enabled: isPostScoped } );
	const url = toEdgePath( post.data?.post?.permalink );
	const scopedParams: TParams & EdgeScopeParams = url ? { ...params, url } : params;

	return {
		params: scopedParams,
		isReady: ! isPostScoped || !! url,
	};
}

/**
 * A report that holds no data until the post's path is known: its query key then matches the
 * site-wide one, so the cache or the previous key's placeholder would show other figures
 * under the post's heading.
 *
 * @param report - The edge report.
 * @param scope  - The scope from `useEdgeScope`.
 * @return The report, empty while the post's path is unknown.
 */
export function withEdgeScope< TReport extends EdgeReport >(
	report: TReport,
	scope: ReturnType< typeof useEdgeScope >
): TReport {
	if ( scope.isReady ) {
		return report;
	}

	return {
		...report,
		primary: { ...report.primary, data: undefined },
		comparison: { ...report.comparison, data: undefined },
		comparisonRows: undefined,
	};
}
