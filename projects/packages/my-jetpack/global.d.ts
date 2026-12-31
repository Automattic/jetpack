declare module '*.png';
declare module '*.svg';
declare module '*.webp';
declare module '*.jpeg';
declare module '*.jpg';
declare module '*.scss';

type ProductStatus =
	| 'active'
	| 'inactive'
	| 'module_disabled'
	| 'site_connection_error'
	| 'plugin_absent'
	| 'plugin_absent_with_plan'
	| 'needs_plan'
	| 'needs_activation'
	| 'needs_first_site_connection'
	| 'user_connection_error'
	| 'can_upgrade'
	| 'needs_attention'
	| 'expired'
	| 'expiring';

type JetpackModule =
	| 'anti-spam'
	| 'backup'
	| 'boost'
	| 'crm'
	| 'creator'
	| 'extras'
	| 'ai'
	| 'jetpack-ai'
	| 'protect'
	| 'scan'
	| 'search'
	| 'social'
	| 'stats'
	| 'videopress'
	| 'security'
	| 'growth'
	| 'complete'
	| 'site-accelerator'
	| 'newsletter'
	| 'related-posts'
	| 'jetpack-forms'
	| 'podcast'
	| 'brute-force';

type JetpackModuleWithCard =
	| 'anti-spam'
	| 'backup'
	| 'boost'
	| 'crm'
	| 'jetpack-ai'
	| 'protect'
	| 'search'
	| 'social'
	| 'stats'
	| 'videopress';

// In ThreatItem and ScanItem, fields marked optional are only sent to users with `manage_options`.
type ThreatItem = {
	// Protect API properties (free plan)
	id?: string;
	title?: string;
	fixed_in?: string;
	description?: string | null;
	source?: string | null;
	// Scan API properties (paid plan)
	context?: string | null;
	filename?: string | null;
	first_detected?: string | null;
	fixable?: boolean | null;
	severity: number | null;
	signature?: string | null;
	status?: number | null;
};

type ScanItem = {
	checked?: boolean;
	name?: string;
	slug?: string;
	threats: ThreatItem[];
	type?: string;
	version?: string;
};

type RewindStatus =
	| 'missing_plan'
	| 'no_connected_jetpack'
	| 'no_connected_jetpack_with_credentials'
	| 'vp_active_on_site'
	| 'vp_can_transfer'
	| 'host_not_supported'
	| 'multisite_not_supported'
	| 'no_site_found';

type BackupStatus =
	| 'started'
	| 'finished'
	| 'no-credentials'
	| 'backups-deactivated'
	| 'no-credentials-atomic'
	| 'credential-error'
	| 'http-only-error'
	| 'not-accessible'
	| 'Kill switch active'
	| 'error'
	| 'error-will-retry';

type JetpackPlanSlug =
	| 'jetpack_premium'
	| 'jetpack_business'
	| 'jetpack_free'
	| 'jetpack_premium_monthly'
	| 'jetpack_business_monthly'
	| 'jetpack_personal'
	| 'jetpack_personal_monthly'
	| 'jetpack_security_daily'
	| 'jetpack_security_daily_monthly'
	| 'jetpack_security_realtime'
	| 'jetpack_security_realtime_monthly'
	| 'jetpack_growth_bi_yearly'
	| 'jetpack_growth_yearly'
	| 'jetpack_growth_monthly'
	| 'jetpack_complete_bi_yearly'
	| 'jetpack_complete'
	| 'jetpack_complete_monthly'
	| 'jetpack_security_t1_bi_yearly'
	| 'jetpack_security_t1_yearly'
	| 'jetpack_security_t1_monthly'
	| 'jetpack_security_t2_yearly'
	| 'jetpack_security_t2_monthly'
	| 'jetpack_starter_yearly'
	| 'jetpack_starter_monthly'
	| 'jetpack_backup_daily'
	| 'jetpack_backup_daily_monthly'
	| 'jetpack_backup_realtime'
	| 'jetpack_backup_realtime_monthly'
	| 'jetpack_search_bi_yearly'
	| 'jetpack_search'
	| 'jetpack_search_monthly'
	| 'jetpack_scan_bi_yearly'
	| 'jetpack_scan'
	| 'jetpack_scan_monthly'
	| 'jetpack_scan_realtime'
	| 'jetpack_scan_realtime_monthly'
	| 'jetpack_anti_spam_bi_yearly'
	| 'jetpack_anti_spam'
	| 'jetpack_anti_spam_monthly'
	| 'jetpack_backup_t1_bi_yearly'
	| 'jetpack_backup_t1_yearly'
	| 'jetpack_backup_t1_monthly'
	| 'jetpack_backup_t2_yearly'
	| 'jetpack_backup_t2_monthly'
	| 'jetpack_backup_addon_storage_10gb_monthly'
	| 'jetpack_backup_addon_storage_100gb_monthly'
	| 'jetpack_backup_addon_storage_1tb_monthly'
	| 'jetpack_backup_addon_storage_3tb_monthly'
	| 'jetpack_backup_addon_storage_5tb_monthly'
	| 'jetpack_videopress_bi_yearly'
	| 'jetpack_videopress'
	| 'jetpack_videopress_monthly'
	| 'jetpack_backup_t0_yearly'
	| 'jetpack_backup_t0_monthly'
	| 'jetpack_search_free'
	| 'jetpack_backup_one_time'
	| 'jetpack_stats_free_yearly'
	| 'jetpack_stats_pwyw_yearly'
	| 'jetpack_stats_monthly'
	| 'jetpack_stats_yearly'
	| 'jetpack_stats_bi_yearly'
	| 'jetpack_monitor_monthly'
	| 'jetpack_monitor_yearly'
	| 'jetpack_boost_bi_yearly'
	| 'jetpack_boost_yearly'
	| 'jetpack_boost_monthly'
	| 'jetpack_ai_monthly'
	| 'jetpack_ai_yearly'
	| 'jetpack_ai_bi_yearly'
	| 'jetpack_social_monthly'
	| 'jetpack_social_basic_bi_yearly'
	| 'jetpack_social_basic_yearly'
	| 'jetpack_social_basic_monthly'
	| 'jetpack_social_advanced_bi_yearly'
	| 'jetpack_social_advanced_yearly'
	| 'jetpack_social_advanced_monthly'
	| 'jetpack_golden_token_lifetime'
	| 'jetpack_creator_monthly'
	| 'jetpack_creator_yearly'
	| 'jetpack_creator_bi_yearly'
	| 'jetpack_social_v1_monthly'
	| 'jetpack_social_v1_yearly'
	| 'jetpack_social_v1_bi_yearly';

type BadInstallPluginSlug =
	| 'jetpack-beta'
	| 'jetpack-videopress'
	| 'jetpack-boost'
	| 'jetpack-protect'
	| 'jetpack-crm'
	| 'jetpack-search'
	| 'vaultpress'
	| 'jetpack-social'
	| 'jetpack'
	| 'jetpack-starter'
	| 'jetpack-vaultpress-backup';

type JetpackPluginDisplayName =
	| 'Jetpack Beta'
	| 'Jetpack VideoPress'
	| 'Jetpack Boost'
	| 'Jetpack Protect'
	| 'Jetpack CRM'
	| 'Jetpack Search'
	| 'VaultPress'
	| 'Jetpack Social'
	| 'Jetpack'
	| 'Jetpack Starter'
	| 'Jetpack VaultPress Backup';

type JetpackProductName =
	| 'Security Bundle'
	| 'CRM'
	| 'Newsletter'
	| 'Site Accelerator'
	| 'Social'
	| 'VideoPress'
	| 'Related Posts'
	| 'Starter'
	| 'Stats'
	| 'Akismet Anti-spam'
	| 'Growth Bundle'
	| 'Search'
	| 'AI'
	| 'VaultPress Backup'
	| 'Boost'
	| 'Extras'
	| 'Complete Bundle'
	| 'Protect'
	| 'Creator'
	| 'Scan';

type PurchaseProductName =
	| 'Jetpack Premium'
	| 'Jetpack Personal'
	| 'Jetpack Free'
	| 'Jetpack Professional'
	| 'Jetpack Security Daily'
	| 'Jetpack Security Real-time'
	| 'Jetpack Complete'
	| 'Jetpack Security (10GB)'
	| 'Jetpack Security (1TB)'
	| 'Jetpack Growth'
	| 'Jetpack Starter'
	| 'Jetpack Creator'
	| 'Jetpack Search Free'
	| 'Jetpack Search'
	| 'Jetpack Scan Daily'
	| 'Jetpack Scan Realtime'
	| 'Jetpack Akismet Anti-spam'
	| 'Jetpack VaultPress Backup (1GB)'
	| 'Jetpack VaultPress Backup (10GB)'
	| 'Jetpack VaultPress Backup (1TB)'
	| 'Jetpack VaultPress Backup (One-time)'
	| 'Jetpack VaultPress Backup Add-on Storage (10GB)'
	| 'Jetpack VaultPress Backup Add-on Storage (100GB)'
	| 'Jetpack Anti-spam'
	| 'Jetpack Backup'
	| 'Jetpack Security'
	| 'Jetpack CRM'
	| 'Jetpack Social'
	| 'Jetpack Boost'
	| 'Jetpack Stats'
	| 'Jetpack Protect'
	| 'Jetpack VideoPress';

type PlanExpirationAlert = {
	product_slug: JetpackPlanSlug;
	product_name?: PurchaseProductName;
	expiry_date?: string;
	expiry_message?: string;
	manage_url?: string;
	products_effected?: JetpackProductName[];
	// WordPress.com's own notice for its plans, replacing the generated one.
	wpcom_plan_notice?: {
		title: string;
		message: string;
		actions: { label: string; url: string }[];
		is_dismissible: boolean;
		level: 'warning' | 'error';
		// Matches the WordPress.com expiry notices' own Tracks events.
		track_props: Record< Lowercase< string >, string | number >;
	};
};

type PlanExpiredAlerts = Record< `${ JetpackPlanSlug }--plan_expired`, PlanExpirationAlert >;

type MissingConnectionAlertData = {
	type: 'site' | 'user';
	is_error: boolean;
};

type MissingConnectionAlert = Record< 'missing-connection', MissingConnectionAlertData >;

type WelcomeBannerActiveAlert = Record< 'welcome-banner-active', null >;

type BackupFailureAlertData = {
	type: 'warning' | 'error';
	data: BackupNeedsAttentionData;
};

type BackupFailureAlert = Record< 'backup_failure', BackupFailureAlertData >;

type ProtectHasThreatsAlertData = {
	type: 'warning' | 'error';
	data: ProtectNeedsAttentionData;
};

type ProtectHasThreatsAlert = Record< 'protect_has_threats', ProtectHasThreatsAlertData >;

type PluginsNeedingInstallAlertData = {
	needs_installed?: JetpackModule[];
	needs_activated_only?: JetpackModule[];
	is_silent?: true;
};

type PluginsNeedingInstallAlert = Record<
	`${ JetpackPlanSlug }--plugins_needing_installed_activated`,
	PluginsNeedingInstallAlertData
>;

type RedBubbleAlerts = MissingConnectionAlert &
	WelcomeBannerActiveAlert &
	PlanExpiredAlerts &
	BackupFailureAlert &
	ProtectHasThreatsAlert &
	PluginsNeedingInstallAlert;

type BackupNeedsAttentionData = {
	source: 'rewind' | 'last_backup';
	status: RewindStatus | BackupStatus;
	last_updated: string;
};

type ProtectNeedsAttentionData = {
	threat_count: number;
	critical_threat_count: number;
	fixable_threat_ids: number[];
};

type Purchase = {
	ID: number;
	user_id: number;
	blog_id: number;
	product_id: number;
	subscribed_date: string;
	renew_date: string;
	meta: string | null;
	ownership_id: number;
	most_recent_renew_date: string;
	amount: number;
	expiry_date: string | null;
	expiry_status: string;
	partner_name: string | null;
	partner_slug: string | null;
	partner_key_id: number | null;
	subscription_status: string;
	is_auto_renew_enabled: boolean;
	product_name: string;
	product_slug: string;
	product_type: string;
	blog_created_date: string;
	blogname: string;
	domain: string;
	description: string;
	attached_to_purchase_id: number | null;
	included_domain: string;
	included_domain_purchase_amount: number;
	currency_code: string;
	currency_symbol: string;
	renewal_price_tier_usage_quantity: number | null;
	price_tier_list: Array< object >;
	price_text: string;
	bill_period_label: string;
	bill_period_days: number;
	regular_price_text: string;
	regular_price_integer: number;
	product_display_price: string;
	price_integer: number;
	is_cancelable: boolean;
	can_explicit_renew: boolean;
	can_disable_auto_renew: boolean;
	can_reenable_auto_renewal: boolean;
	iap_purchase_management_link: string | null;
	is_iap_purchase: boolean;
	is_locked: boolean;
	is_refundable: boolean;
	refund_period_in_days: number;
	is_renewable: boolean;
	is_renewal: boolean;
	refund_amount: number;
	refund_integer: number;
	refund_currency_symbol: string;
	refund_text: string;
	refund_options: object | null;
	total_refund_amount: number;
	total_refund_integer: number;
	total_refund_currency: string;
	total_refund_text: string;
};

type ProtectData = {
	// Fields marked optional are only sent to users with `manage_options`.
	scanData: {
		core: ScanItem;
		current_progress?: string;
		data_source?: string;
		database: string[];
		error?: boolean;
		error_code?: string;
		error_message?: string;
		files: string[];
		has_unchecked_items?: boolean;
		last_checked: string | null;
		last_scan_failed?: boolean;
		num_plugins_threats: number;
		num_themes_threats: number;
		num_threats: number;
		plugins: ScanItem[];
		status?: string;
		themes: ScanItem[];
		threats?: ThreatItem[];
	};
	// True where Protect offers only a Scan upgrade, so scanData holds no results.
	scanUpgradeOnly?: boolean;
	// Protect's badge count, without threats fixed since the last scan; null when unknown.
	threatCount: number | null;
	// How many of those are critical; null when threatCount is.
	criticalThreatCount: number | null;
	// Date of the last check in the stored status those counts use; null until there is one, or when threatCount is null.
	storedLastChecked: string | null;
	// Fields marked optional are only sent to users with `manage_options`.
	wafConfig: {
		automatic_rules_available?: boolean;
		blocked_logins: number;
		bootstrap_path?: string;
		brute_force_protection: boolean;
		jetpack_waf_automatic_rules: '1' | '';
		jetpack_waf_ip_allow_list?: '1' | '';
		jetpack_waf_ip_allow_list_enabled?: boolean;
		jetpack_waf_ip_block_list?: boolean;
		jetpack_waf_ip_block_list_enabled?: boolean;
		jetpack_waf_ip_list?: boolean;
		jetpack_waf_share_data?: '1' | '';
		jetpack_waf_share_debug_data?: boolean;
		standalone_mode?: boolean;
		waf_supported: boolean;
		waf_enabled: boolean;
		waf_provided_by_host?: boolean;
	};
};

type VideopressData = {
	featuredStats?: {
		label: string;
		period: 'day' | 'year';
		data: {
			views: {
				current: number;
				previous: number;
			};
			impressions: {
				current: number;
				previous: number;
			};
			watch_time: {
				current: number;
				previous: number;
			};
		};
	};
	videoCount: number;
};

// The onboarding wizard's configuration, set only while its feature flag is on.
type OnboardingWizardState = {
	// Where skipping the wizard lands: the My Jetpack dashboard.
	exitUrl: string;
	// Where finishing lands: My Jetpack's Features page.
	featuresUrl: string;
	// Where leaving Jetpack altogether lands: wp-admin's own dashboard.
	dashboardUrl: string;
	// This site and user, hashed: what the saved run is stored under.
	runScope: string;
	// The SEO plugin running instead of Jetpack's SEO, or null when there is none.
	seoPlugin?: string | null;
	// Default modules the wizard's connection held back for the features step to decide.
	heldModules?: string[];
};

type MainFeaturePluginStatus = 'not-installed' | 'inactive' | 'active';

type MainFeaturesState = {
	jetpack: MainFeaturePluginStatus;
	features: MainFeature[];
	// Optional: a plugin carrying an older copy of this package sends none.
	module_groups?: MainFeatureModuleGroup[];
	hidden_modules?: string[];
	available_admin_pages?: string[];
	plugin_installs?: MainFeatureInstallAccess;
	settings_entries?: MainFeatureSettingsEntry[];
};

// A setting with no module that opens in the settings panel, such as Google Analytics.
type MainFeatureSettingsEntry = {
	slug: string;
	name: string;
	description: string;
	// On but missing what it needs to work, such as GA's Measurement ID, is `needs-setup`.
	status: 'active' | 'inactive' | 'needs-setup';
	// Set when the plan lacks the setting: the host's plans that include it, offered instead of the panel.
	upgrade?: MainFeature[ 'upgrade' ];
};

type OfflineFeaturesSeed = {
	mainFeatures: Omit< MainFeaturesState, 'features' > & {
		features: Array< Omit< MainFeature, 'upgrade' > & { upgrade: null } >;
	};
	plugins: Record< string, { active: boolean; [ key: string ]: unknown } >;
};

type OfflineFeaturesScriptData = import( '@automattic/jetpack-script-data' ).MyJetpackScriptData & {
	offlineFeatures?: OfflineFeaturesSeed;
	availableAdminPages?: string[];
};

type MainFeatureModuleGroup = {
	label: string;
	groups?: string[];
	modules: string[];
	// Settings entries listed under this heading when the site has them.
	settings?: string[];
};

// Whether the current user may install plugins here: not while file changes are off site-wide, or not with their role.
type MainFeatureInstallAccess = 'allowed' | 'disabled' | 'not_permitted';

type MainFeature = {
	slug: string;
	name: string;
	description: string;
	long_description: string;
	// Comma-separated keywords the Features search also matches.
	search_terms?: string;
	icon: string;
	manage_url: string;
	essential: boolean;
	// Its plan, not a switch, decides whether it runs, whichever plugin delivers it.
	plan_driven?: boolean;
	in_jetpack: boolean;
	plugin: string;
	plugin_name: string;
	plugin_url: string;
	plugin_status: MainFeaturePluginStatus;
	// Set when the host forces the plugin, so the owner's switch would only flip back.
	plugin_override: '' | 'active' | 'inactive';
	free_highlights: string[];
	paid_highlights: string[];
	pricing_notes?: string[];
	// The My Jetpack route that sells the feature, such as `/add-akismet`, and the product it sells.
	// A host may send it elsewhere instead, with an absolute `url`, or sell nothing, with an empty one.
	upgrade: { path: string; name: string; url?: string };
	// Whether the site already pays for the feature, directly or through a bundle.
	included?: boolean;
	// What the site gets, in place of the free and paid tiers; sent only while an unexpired purchase or the site's plan covers it.
	included_highlights?: string[];
	// The bundle or product the site bought that includes it; empty otherwise, and sent with `included_highlights`.
	included_with?: string;
	// What to expect after turning it on, such as picking a plan.
	setup_note?: string;
	screenshot: string;
	// `owned` is per plan: a site on Growth owns that one and can still buy Complete.
	plans: Array< { slug: string; name: string; owned?: boolean } >;
	// The Security and Growth filter pills' categories.
	groups: string[];
	info_url: string;
	docs_url: string;
	product: string;
	module: string;
	// Whether the feature needs a connected WordPress.com user account.
	needs_account?: boolean;
};

interface Window {
	myJetpackInitialState?: {
		isOfflineFeatures?: boolean | '1';
		mainFeatures: MainFeaturesState | null;
		featuresBanner: { isDismissed: boolean } | null;
		onboardingWizard?: OnboardingWizardState;
		// Optional: a plugin carrying an older copy of this package sends none.
		header?: {
			connectorsUrl: string;
		};
		siteSuffix: string;
		siteUrl: string;
		homeUrl: string;
		latestBoostSpeedScores: {
			previousScores: {
				desktop: number;
				mobile: number;
			};
			scores: {
				desktop: number;
				mobile: number;
			};
			theme: string;
			timestamp: number;
		};
		IDCContainerID: string;
		adminUrl: string;
		// Localized on the My Jetpack page only, with a trailing slash; `assetUrl()`
		// falls back to script data elsewhere.
		assetsUrl?: string;
		// The build dir, with a trailing slash, for webpack's lazy chunks.
		webpackPublicPath?: string;
		blogID: string;
		fileSystemWriteAccess: 'yes' | 'no';
		isStatsModuleActive: string;
		canUserViewStats: boolean;
		hiddenFeatures?: Array< string >;
		deprecatedModules?: Array< string >;
		isUserFromKnownHost: string;
		loadAddLicenseScreen: string;
		myJetpackCheckoutUri: string;
		/** A host's own plan links, from `jetpack_my_jetpack_plan_urls`: '' keeps Jetpack's link, false hides the link. */
		planUrls?: { purchase: string | false; manage: string | false };
		myJetpackFlags: {
			accountConnect?: boolean;
			aiForcedOff?: boolean;
			aiHeldOff?: boolean;
			headerControls?: boolean;
			hostAllowsAi?: boolean;
			overviewV1: boolean;
			premiumAnalyticsEnabled: boolean;
			showAiModuleToggle: boolean;
			showAiModuleToggleOnceConnected?: boolean;
			showFullJetpackStatsCard: boolean;
			videoPressStats: boolean;
		};
		purchaseToken: string;
		lifecycleStats: {
			historicallyActiveModules: JetpackModule[];
			historicallyActiveModulesRefreshDue?: boolean;
			brokenModules: {
				needs_site_connection: JetpackModule[];
				needs_user_connection: JetpackModule[];
			};
			isSiteConnected: boolean;
			isUserConnected: boolean;
			jetpackPlugins: Array< string >;
			modules: Array< string >;
		};
		myJetpackUrl: string;
		myJetpackVersion: string;
		planSlug?: string;
		tracks?: {
			isA11n: boolean;
			isTest: boolean;
		};
		plugins: {
			[ key: string ]: {
				Name: string;
				PluginURI: string;
				Version: string;
				Title: string;
				Description: string;
				Author: string;
				AuthorName: string;
				AuthorURI: string;
				DomainPath: string;
				textDomain: string;
				RequiresPHP: string;
				RequiresWP: string;
				UpdateURI: string;
				Network: boolean;
				active: boolean;
			};
		};
		products: {
			items: {
				[ key: string ]: {
					class: string;
					description: string;
					category: 'security' | 'performance' | 'growth' | 'create' | 'management';
					disclaimers: Array< string[] >;
					features: string[];
					has_free_offering: boolean;
					feature_identifying_paid_plan: string;
					has_paid_plan_for_product: boolean;
					has_free_plan_for_product?: boolean;
					has_protect_page?: boolean;
					scan_results_url?: string;
					host_may_sell?: boolean;
					host_purchase_url?: string | null;
					is_bundle: boolean;
					is_feature: boolean;
					is_plugin_active: boolean;
					is_upgradable: boolean;
					is_upgradable_by_bundle: string[];
					long_description: string;
					manage_url: string;
					name: string;
					plugin_slug: string;
					post_activation_url: string;
					post_checkout_url?: string;
					manage_paid_plan_purchase_url?: string;
					renew_paid_plan_purchase_url?: string;
					purchase_replacement?: {
						slug: string;
						title: string;
						wpcom_product_slug: string;
					} | null;
					related_plan_slugs: Array< string >;
					pricing_for_ui?: {
						is_free?: boolean;
						available: boolean;
						catalog_available?: boolean;
						requires_support?: boolean;
						wpcom_product_slug: string;
						wpcom_free_product_slug?: string;
						terms?: Array< {
							available: boolean;
							wpcom_product_slug: string;
							product_term?: string;
							currency_code?: string;
							full_price?: number;
							discount_price?: number;
							full_price_per_month?: number;
							discount_price_per_month?: number;
						} >;
						product_term: string;
						currency_code: string;
						full_price: number;
						full_price_per_month?: number;
						discount_price: number;
						discount_price_per_month?: number;
						coupon_discount: number;
						is_introductory_offer: boolean;
						introductory_offer?: {
							cost_per_interval: number;
							interval_count: number;
							interval_unit: string;
							should_prorate_when_offer_ends: boolean;
							transition_after_renewal_count: number;
							usage_limit?: number;
							reason?: {
								errors: {
									introductoryOfferRemovedSubscriptionFound: string[];
								};
							};
						};
						tiers?: {
							[ key: string ]: {
								available: boolean;
								currencyCode: string;
								discountPrice: number;
								discountPricePerMonth?: number;
								fullPrice: number;
								fullPricePerMonth?: number;
								introductoryOffer?: {
									costPerInterval: number;
									intervalCount: number;
									intervalUnit: string;
									shouldProrateWhenOfferEnds: boolean;
									transitionAfterRenewalCount: number;
									usageLimit?: number;
									reason?: {
										errors: {
											introductoryOfferRemovedSubscriptionFound: string[];
										};
									};
								};
								isIntroductoryOffer: boolean;
								productTerm: string;
								wpcomProductSlug: string;
								quantity: number;
							};
						};
					};
					purchase_url?: string;
					requires_user_connection: boolean;
					slug: JetpackModule;
					standalone_plugin_info: {
						has_standalone_plugin: boolean;
						is_standalone_installed: boolean;
						is_standalone_active: boolean;
					};
					status: ProductStatus;
					status_without_account?: ProductStatus | null;
					supported_products: string[];
					tiers: string[];
					title: string;
					wpcom_product_slug: string;
					doesModuleNeedAttention:
						| false
						| {
								type: 'warning' | 'error';
								data: BackupNeedsAttentionData | ProtectNeedsAttentionData;
								status?: BackupStatus | RewindStatus;
						  };
				};
			};
		};
		recommendedModules: {
			modules: JetpackModule[] | null;
			dismissed: boolean;
			isFirstRun: boolean;
		};
		themes: {
			[ key: string ]: {
				Author: string;
				Name: string;
				RequiresPHP: string;
				RequiresWP: string;
				Status: string;
				Template: string;
				TextDomain: string;
				ThemeURI: string;
				Version: string;
				active: boolean;
				is_block_theme: boolean;
			};
		};
		topJetpackMenuItemUrl: string;
		isAtomic: boolean;
		isJetpackPluginActive: boolean;
		sandboxedDomain: string;
		isDevVersion: boolean;
		userIsAdmin: string;
		isWelcomeTourActive: boolean;
		// Security modules whose settings live on the Protect page, keyed by module slug; empty without that page.
		protectPageModuleUrls?: Record< string, string >;
		// Null while the notices Jetpack › Settings shows stay there.
		settingsNotices?: {
			jetpackState: import( './_inc/components/jetpack-state-notice' ).JetpackState;
			jetpackVersion: string | null;
			searchEnginesVisible: boolean;
		} | null;
		// Null unless the partner coupon screen replaces the dashboard.
		partnerCoupon?: {
			coupon: {
				coupon_code: string;
				preset: string;
				partner: {
					name: string;
					prefix: string;
					logo?: { src: string; width: number; height: number } | null;
				};
				product: {
					title: string;
					slug: string;
					description: string;
					features: string[];
				};
			};
			assetBaseUrl: string;
		} | null;
	};
	myJetpackRest?: {
		apiRoot: string;
		apiNonce: string;
	};
	/** Shared client for live-updating Jetpack admin-menu notification badges (automattic/jetpack-menu-badges). */
	jetpackMenuBadges?: {
		setCount: ( menuSlug: string, count: number ) => void;
	};
	/** Alerts another menu item already counts, so the async My Jetpack badge skips them. */
	myJetpackNotificationBubble?: {
		excludedAlerts: string[];
	};
}
