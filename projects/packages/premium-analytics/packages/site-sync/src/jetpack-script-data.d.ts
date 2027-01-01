/**
 * The backend `Sync_Status_Tracker` (jetpack PR #49211) injects this block into
 * `window.JetpackScriptData` via the `jetpack_admin_js_script_data` filter. The
 * base `@automattic/jetpack-script-data` types don't know about it, so augment.
 */
import '@automattic/jetpack-script-data';

declare module '@automattic/jetpack-script-data' {
	interface JetpackScriptData {
		premium_analytics?: {
			initial_full_sync_finished: number;
			// Whether CSV export controls should render. Defaults to true server-side.
			csv_exports_enabled?: boolean;
			// Whether the site runs VideoPress, which gates the video surfaces.
			has_videopress?: boolean;
			// Reads per `proxy/batch` request, or 0 to send each read on its own.
			proxy_batch_size?: number;
			// The single-report pages the reader may open, as `routes/single-report/registry.ts` reads them. Absent until the page registry is hydrated.
			single_report_pages?: Array< {
				id: string;
				// The core-data entity the page is about. Absent from servers that predate the binding, null when the page names none.
				entity?: {
					kind: string;
					name: string;
					key?: string;
				} | null;
				path: string;
				label: string;
				dashboard_section: string | null;
				feature: string | null;
				scope_param: string;
				id_pattern: string;
				icon: string | null;
				controls: Array< Record< string, unknown > > | null;
				// Whether the date control offers a comparison. Absent from servers that predate it.
				with_date_comparison?: boolean;
				reports_page: string | null;
				preferences_scope: string;
				// The report data policy the page declares, resolved, and the copy beside what it locks; null for none.
				data_policy: Record< string, unknown > | null;
				policy_message: Record< string, unknown > | null;
				default_layout: Array< Record< string, unknown > >;
				sections: Array< {
					slug: string;
					label: string;
					default_layout: Array< Record< string, unknown > >;
					controls: Array< Record< string, unknown > > | null;
				} >;
			} >;
			// Whether the reader may see Stats reports; a shop manager may see only the store's.
			can_view_stats?: boolean;
			// Where switching the dashboard off lands: the classic Stats page, or null while no plugin registers one.
			classic_stats_url?: string | null;
			// Whether the classic Stats page is retired, which also retires the feedback prompts.
			classic_stats_retired?: boolean;
			// Slugs of the tabs the dashboard exposes. Absent until the section registry is hydrated.
			sections?: string[];
			// Slugs of the tabs whose dates follow the plan's Stats limits. Absent with `sections`.
			plan_date_limited_sections?: string[];
			// Slugs of the tabs that open while the site has no Jetpack connection. Absent when there are none.
			connectionless_sections?: string[];
			// The resolved report data policy of the tabs that declare one, and its copy, by slug. Absent when none does.
			section_data_policies?: Record<
				string,
				{ data_policy: Record< string, unknown >; policy_message: Record< string, unknown > | null }
			>;
			// The locale's default date format, used when the site's own lacks a day, month or year.
			default_date_format?: string;
			// The WooCommerce store currency, set by the WooCommerce stats package; absent without WooCommerce.
			store_currency?: { code: string; symbol: string; precision?: number };
			// The settings the site offers, the roles the Stats settings list, the screen that switches Stats on and off, and the visitor consent setup; absent for users who cannot manage options, or when the host offers no setting.
			stats_settings?: {
				// Absent from servers that predate the host's choice of fields.
				fields?: string[];
				roles: Array< { slug: string; name: string; count: number | null } >;
				features_url: string | null;
				features_screen: 'features' | 'modules' | null;
				consent?: {
					api_active: boolean;
					api_installed: boolean;
					consent_type_declared: boolean;
					banner_plugin: string | null;
					// The banner plugin holds the Stats script itself until visitors allow it, as Complianz's Jetpack integration does.
					banner_blocks_stats: boolean;
					recommended_banners: Array< { name: string; url: string } >;
					can_install: boolean;
					can_activate: boolean;
					file_mods_allowed: boolean;
				};
			};
			// The Stats features the site's plan lacks, each with its copy and upgrade URL (empty when there is nowhere to buy it), and the widget types they lock. Dashboard only.
			plan_gates?: {
				tier: string;
				locked_features: Record<
					string,
					{ description: string; support_url: string; upgrade_url: string }
				>;
				locked_widget_types: Record< string, string >;
				// Absent from servers that predate section gates.
				locked_sections?: Record<
					string,
					{
						title: string;
						description: string;
						description_with_price: `${ string }%s${ string }`;
						features: string[];
						upgrade_label: string;
						expand_label: string;
						support_url: string;
						upgrade_url: string;
						open_widget_types: string[];
						plan_price: { yearly: number; currency: string } | null;
					}
				>;
				// The paid plan offer the banner shows, or null when the site does not qualify (see docs/dashboard-widgets.md). The URL is empty when there is nowhere to buy it, and `has_stats_product` says whether the site has the free Jetpack Stats product.
				free_site_upgrade?: { upgrade_url: string; has_stats_product: boolean } | null;
				// The first day (YYYY-MM-DD) a plan without full history covers; null with full history. Absent from servers that predate it.
				history_window?: { earliest_date: string } | null;
			};
			// Whether this site and user qualify for the Upgrade to Parse.ly prompts. Dashboard only.
			offers_parsely_prompts?: boolean;
			// URL of the dashboard's copied `build/images/` directory, with a trailing slash. Dashboard only.
			assets_url?: string;
			// The site's home URL, for links to its pages. Dashboard only.
			home_url?: string;
			// Whether the dashboard reports its errors, the package version sent with them, and the URL prefixes that mark a stack frame as dashboard code. Dashboard only.
			error_reporting?: { enabled: boolean; version: string; script_origins: string[] };
			// The Stats purchase this page load returned from checkout with; absent on every other load.
			purchase_success?: { type: 'paid' | 'free' };
			// Whether the dashboard mounts the What's new surface; a feature flag decides it for now.
			whats_new_enabled?: boolean;
			// The promos this user is offered, in display order.
			promos?: Array< {
				slug: string;
				placement: 'section-footer' | 'options-menu' | 'settings';
				target: string | null;
				order: number;
				title: string;
				title_icon: string | null;
				description: string;
				cta_label: string;
				cta_url: string;
				cta_variant: 'primary' | 'secondary';
				dismissible: boolean;
				snooze_days: number;
				render_module: string | null;
			} >;
		};
		newsletter?: {
			// The Newsletter page's Subscribers tab; null when this user cannot open it.
			subscribersUrl?: string | null;
		};
	}
}
