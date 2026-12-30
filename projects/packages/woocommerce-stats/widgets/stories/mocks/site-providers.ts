/** A provider that serves reports, as the `jetpack_woocommerce_stats_report_providers` option names it. */
export type Provider = 'local' | 'wpcom';

/** The toolbar globals that describe the mocked site. */
type SiteGlobals = {
	siteConnection?: unknown;
	siteDataSource?: unknown;
	sitePlan?: unknown;
};

/**
 * The providers the mocked site reads a `provider=auto` report from, in order of preference: each
 * report comes from the first one that serves it.
 *
 * The server has no rule for `auto` yet: without the option, it reads every report from `wpcom`.
 *
 * @param {SiteGlobals} globals - The Storybook globals.
 * @return {Provider[]} The providers.
 */
export function resolveProviders( {
	siteConnection,
	siteDataSource,
	sitePlan,
}: SiteGlobals ): readonly Provider[] {
	if ( siteDataSource === 'local' || siteDataSource === 'wpcom' ) {
		return [ siteDataSource ];
	}

	const hasFullHistory = siteConnection !== 'disconnected' && sitePlan !== 'free';

	return hasFullHistory ? [ 'wpcom' ] : [ 'local', 'wpcom' ];
}
