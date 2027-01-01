<?php
/**
 * THIS FILE EXISTS VERBATIM IN WPCOM AND WPCOMSH.
 *
 * DANGER DANGER DANGER!!!
 * If you make any changes to this class you must MANUALLY update this file in both WPCOM and WPCOMSH.
 *
 * @package WPCOM_Features
 */

/**
 * Map features to purchases.
 */
class WPCOM_Features {

	/**
	 * Key used to exclude plans from features.
	 */
	public const EXCLUDE_PLANS = 'exclude_plans';

	/**
	 * Sticker marking a site that has switched from legacy features to 2026 feature gating
	 * after plan upgrade/downgrade. One-way change.
	 */
	public const STICKER_FEATURE_GATING_2026 = 'feature-gating-2026';

	/**
	 * Sticker marking a site that stays on the pre-2026 feature gating regardless of its blog ID.
	 * Only needed for staging sites since they could be created after the cutoff.
	 */
	public const STICKER_PRE_FEATURE_GATING_2026 = 'pre-feature-gating-2026';

	/**
	 * The original pricing-differentiation sticker. Used for identifying sites with new features
	 * which were created before the cutoff, as part of an experiment.
	 */
	public const STICKER_GATING_BUSINESS_Q1 = 'gating-business-q1';

	/**
	 * Sticker marking a site in the Woo bundle pricing experiment. Its paid Business or Commerce
	 * plan then includes the bundled Woo extensions.
	 */
	public const STICKER_WOO_BUNDLE_EXPERIMENT = 'woo-bundle-experiment';

	/**
	 * Sticker marking a site on the beta list for the AI tab in Jetpack Stats. Nothing else grants
	 * that feature.
	 */
	public const STICKER_STATS_AI_TAB_BETA = 'stats-ai-tab-beta';

	/**
	 * Sticker opting a site out of the AI tab in Jetpack Stats. It withholds the stats-ai-tab
	 * feature whatever else grants it.
	 */
	public const STICKER_STATS_AI_TAB_DISABLED = 'stats-ai-tab-disabled';

	/**
	 * First blog ID guaranteed to carry `gating-business-q1` from creation, after the universal
	 * creation hook was deployed. Using blog ID since we can't get
	 * the blog creation date on WPCloud sites.
	 */
	public const FEATURE_GATING_2026_CUTOFF_BLOG_ID = 256966305;

	/**
	 * Free sites registered before this day keep full Stats history. From this day on, free sites get
	 * a limited window and self-hosted sites get the advanced modules. A far-future placeholder until
	 * the launch date is set.
	 */
	public const STATS_FREE_LIMITS_CUTOFF_DATE = '2099-01-01';

	/*
	 * Private const for every mapped purchase, sorted by product_id.
	 */
	private const SPACE_1GB                                   = 'wordpress_com_1gb_space_addon_yearly';
	private const SPACE_10GB                                  = '1gb_space_upgrade'; // 9
	private const SPACE_25GB                                  = '5gb_space_upgrade'; // 10
	private const SPACE_50GB                                  = '10gb_space_upgrade'; // 11
	private const NO_ADS                                      = 'no-adverts/no-adverts.php'; // 12
	private const WPCOM_VIDEOPRESS                            = 'videopress'; // 15
	private const SPACE_100GB                                 = '50gb_space_upgrade'; // 19
	private const SPACE_200GB                                 = '100gb_space_upgrade'; // 20
	private const SPACE_3GB                                   = '3gb_space_upgrade'; // 21
	private const WPCOM_CUSTOM_DESIGN                         = 'custom-design'; // 45
	private const WPCOM_VIDEOPRESS_PRO                        = 'videopress-pro'; // 47
	private const WPCOM_UNLIMITED_THEMES                      = 'unlimited_themes'; // 49
	private const GAPPS                                       = 'gapps'; // 69
	private const GAPPS_UNLIMITED                             = 'gapps_unlimited'; // 70
	private const WP_TITAN_MAIL_MONTHLY                       = 'wp_titan_mail_monthly'; // 400
	private const WP_TITAN_MAIL_YEARLY                        = 'wp_titan_mail_yearly'; // 401
	private const WP_TITAN_MAIL_PREMIUM_MONTHLY               = 'wp_titan_mail_premium_monthly'; // 402
	private const WP_TITAN_MAIL_PREMIUM_YEARLY                = 'wp_titan_mail_premium_yearly'; // 403
	private const WP_TITAN_MAIL_ULTRA_MONTHLY                 = 'wp_titan_mail_ultra_monthly'; // 404
	private const WP_TITAN_MAIL_ULTRA_YEARLY                  = 'wp_titan_mail_ultra_yearly'; // 405
	private const WP_GOOGLE_WORKSPACE_BUSINESS_STARTER_YEARLY = 'wp_google_workspace_business_starter_yearly'; // 690
	private const WPCOM_SEARCH                                = 'wpcom_search'; // 800
	private const WPCOM_SEARCH_MONTHLY                        = 'wpcom_search_monthly'; // 801
	private const YOAST_PREMIUM                               = 'yoast_premium'; // 900
	private const VALUE_BUNDLE                                = 'value_bundle'; // 1003
	private const BUNDLE_PRO                                  = 'bundle_pro'; // 1004
	private const BUNDLE_SUPER                                = 'bundle_super'; // 1005
	private const BUNDLE_ENTERPRISE                           = 'wpcom-enterprise'; // 1007
	private const BUSINESS_BUNDLE                             = 'business-bundle'; // 1008
	private const PERSONAL_BUNDLE                             = 'personal-bundle'; // 1009
	private const BLOGGER_BUNDLE                              = 'blogger-bundle'; // 1010
	private const ECOMMERCE_BUNDLE                            = 'ecommerce-bundle'; // 1011
	private const VALUE_BUNDLE_MONTHLY                        = 'value_bundle_monthly'; // 1013
	private const PRO_PLAN_MONTHLY                            = 'pro-plan-monthly'; // 1034
	private const BUSINESS_BUNDLE_MONTHLY                     = 'business-bundle-monthly'; // 1018
	private const PERSONAL_BUNDLE_MONTHLY                     = 'personal-bundle-monthly'; // 1019
	private const ECOMMERCE_BUNDLE_MONTHLY                    = 'ecommerce-bundle-monthly'; // 1021
	private const VALUE_BUNDLE_2Y                             = 'value_bundle-2y'; // 1023
	private const BUSINESS_BUNDLE_2Y                          = 'business-bundle-2y'; // 1028
	private const PERSONAL_BUNDLE_2Y                          = 'personal-bundle-2y'; // 1029
	private const BLOGGER_BUNDLE_2Y                           = 'blogger-bundle-2y'; // 1030
	private const ECOMMERCE_BUNDLE_2Y                         = 'ecommerce-bundle-2y'; // 1031
	private const VALUE_BUNDLE_3Y                             = 'value_bundle-3y'; // 1043
	private const BUSINESS_BUNDLE_3Y                          = 'business-bundle-3y'; // 1048
	private const PERSONAL_BUNDLE_3Y                          = 'personal-bundle-3y'; // 1049
	private const ECOMMERCE_BUNDLE_3Y                         = 'ecommerce-bundle-3y'; // 1051
	private const PRO_PLAN_2Y                                 = 'pro-plan-2y'; // 1035
	private const PRO_PLAN                                    = 'pro-plan'; // 1032
	private const STARTER_PLAN                                = 'starter-plan'; // 1033
	private const WP_P2_PLUS_MONTHLY                          = 'wp_p2_plus_monthly'; // 1040
	private const ECOMMERCE_TRIAL_BUNDLE_MONTHLY              = 'ecommerce-trial-bundle-monthly'; // 1052
	private const WPCOM_WOOEXPRESS_MEDIUM_BUNDLE_MONTHLY      = 'wooexpress-medium-bundle-monthly'; // 1053
	private const WPCOM_WOOEXPRESS_MEDIUM_BUNDLE_YEARLY       = 'wooexpress-medium-bundle-yearly'; // 1055
	private const WPCOM_WOOEXPRESS_SMALL_BUNDLE_MONTHLY       = 'wooexpress-small-bundle-monthly'; // 1054
	private const WPCOM_WOOEXPRESS_SMALL_BUNDLE_YEARLY        = 'wooexpress-small-bundle-yearly'; // 1056
	private const WPCOM_MIGRATION_TRIAL_BUNDLE_MONTHLY        = 'wp_bundle_migration_trial_monthly'; // 1057
	private const WPCOM_HOSTING_TRIAL_BUNDLE_MONTHLY          = 'wp_bundle_hosting_trial_monthly'; // 1058
	private const WPCOM_STAGING_PRODUCT                       = 'wp_staging_site_lifetime'; // 1060
	private const WPCOM_HUNDRED_YEAR_BUNDLE                   = 'wp_com_hundred_year_bundle_centennially'; // 1061
	private const STUDENT_BUNDLE                              = 'wp_bundle_student_yearly'; // 1090
	private const JETPACK_PREMIUM                             = 'jetpack_premium'; // 2000
	private const JETPACK_BUSINESS                            = 'jetpack_business'; // 2001
	private const JETPACK_FREE                                = 'jetpack_free'; // 2002
	private const JETPACK_PREMIUM_MONTHLY                     = 'jetpack_premium_monthly'; // 2003
	private const JETPACK_BUSINESS_MONTHLY                    = 'jetpack_business_monthly'; // 2004
	private const JETPACK_PERSONAL                            = 'jetpack_personal'; // 2005
	private const JETPACK_PERSONAL_MONTHLY                    = 'jetpack_personal_monthly'; // 2006
	private const JETPACK_SECURITY_DAILY                      = 'jetpack_security_daily'; // 2010
	private const JETPACK_SECURITY_DAILY_MONTHLY              = 'jetpack_security_daily_monthly'; // 2011
	private const JETPACK_SECURITY_REALTIME                   = 'jetpack_security_realtime'; // 2012
	private const JETPACK_SECURITY_REALTIME_MONTHLY           = 'jetpack_security_realtime_monthly'; // 2013
	private const JETPACK_GROWTH_BI_YEARLY                    = 'jetpack_growth_bi_yearly'; // 2023
	private const JETPACK_GROWTH_YEARLY                       = 'jetpack_growth_yearly'; // 2022
	private const JETPACK_GROWTH_MONTHLY                      = 'jetpack_growth_monthly'; // 2021
	private const JETPACK_COMPLETE_BI_YEARLY                  = 'jetpack_complete_bi_yearly'; // 2035
	private const JETPACK_COMPLETE                            = 'jetpack_complete'; // 2014
	private const JETPACK_COMPLETE_MONTHLY                    = 'jetpack_complete_monthly'; // 2015
	private const JETPACK_PRO_BI_YEARLY                       = 'jetpack_pro_bi_yearly'; // 2026
	private const JETPACK_PRO_YEARLY                          = 'jetpack_pro_yearly'; // 2025
	private const JETPACK_PRO_MONTHLY                         = 'jetpack_pro_monthly'; // 2024
	private const JETPACK_SECURITY_T0_YEARLY                  = 'jetpack_security_t0_yearly'; // 10237
	private const JETPACK_SECURITY_T0_MONTHLY                 = 'jetpack_security_t0_monthly'; // 10238
	private const JETPACK_SECURITY_T1_BI_YEARLY               = 'jetpack_security_t1_bi_yearly'; // 2034
	private const JETPACK_SECURITY_T1_YEARLY                  = 'jetpack_security_t1_yearly'; // 2016
	private const JETPACK_SECURITY_T1_MONTHLY                 = 'jetpack_security_t1_monthly'; // 2017
	private const JETPACK_SECURITY_T2_YEARLY                  = 'jetpack_security_t2_yearly'; // 2019
	private const JETPACK_SECURITY_T2_MONTHLY                 = 'jetpack_security_t2_monthly'; // 2020
	private const JETPACK_STARTER_YEARLY                      = 'jetpack_starter_yearly'; // 2030
	private const JETPACK_STARTER_MONTHLY                     = 'jetpack_starter_monthly'; // 2031
	private const JETPACK_BACKUP_DAILY                        = 'jetpack_backup_daily'; // 2100
	private const JETPACK_BACKUP_DAILY_MONTHLY                = 'jetpack_backup_daily_monthly'; // 2101
	private const JETPACK_BACKUP_REALTIME                     = 'jetpack_backup_realtime'; // 2102
	private const JETPACK_BACKUP_REALTIME_MONTHLY             = 'jetpack_backup_realtime_monthly'; // 2103
	private const JETPACK_SEARCH_BI_YEARLY                    = 'jetpack_search_bi_yearly'; // 2031
	private const JETPACK_SEARCH                              = 'jetpack_search'; // 2104
	private const JETPACK_SEARCH_MONTHLY                      = 'jetpack_search_monthly'; // 2105
	private const JETPACK_SCAN_BI_YEARLY                      = 'jetpack_scan_bi_yearly'; // 2038
	private const JETPACK_SCAN                                = 'jetpack_scan'; // 2106
	private const JETPACK_SCAN_MONTHLY                        = 'jetpack_scan_monthly'; // 2107
	private const JETPACK_SCAN_REALTIME                       = 'jetpack_scan_realtime'; // 2108
	private const JETPACK_SCAN_REALTIME_MONTHLY               = 'jetpack_scan_realtime_monthly'; // 2109
	private const JETPACK_ANTI_SPAM_BI_YEARLY                 = 'jetpack_anti_spam_bi_yearly'; // 2039
	private const JETPACK_ANTI_SPAM                           = 'jetpack_anti_spam'; // 2110
	private const JETPACK_ANTI_SPAM_MONTHLY                   = 'jetpack_anti_spam_monthly'; // 2111
	private const JETPACK_BACKUP_T1_BI_YEARLY                 = 'jetpack_backup_t1_bi_yearly'; // 2123
	private const JETPACK_BACKUP_T1_YEARLY                    = 'jetpack_backup_t1_yearly'; // 2112
	private const JETPACK_BACKUP_T1_MONTHLY                   = 'jetpack_backup_t1_monthly'; // 2113
	private const JETPACK_BACKUP_T2_YEARLY                    = 'jetpack_backup_t2_yearly'; // 2114
	private const JETPACK_BACKUP_T2_MONTHLY                   = 'jetpack_backup_t2_monthly'; // 2115
	private const JETPACK_BACKUP_ADDON_STORAGE_10GB_MONTHLY   = 'jetpack_backup_addon_storage_10gb_monthly'; // 2040
	private const JETPACK_BACKUP_ADDON_STORAGE_100GB_MONTHLY  = 'jetpack_backup_addon_storage_100gb_monthly'; // 2044
	private const JETPACK_BACKUP_ADDON_STORAGE_1TB_MONTHLY    = 'jetpack_backup_addon_storage_1tb_monthly'; // 2048
	private const JETPACK_BACKUP_ADDON_STORAGE_3TB_MONTHLY    = 'jetpack_backup_addon_storage_3tb_monthly'; // 2052
	private const JETPACK_BACKUP_ADDON_STORAGE_5TB_MONTHLY    = 'jetpack_backup_addon_storage_5tb_monthly'; // 2056
	private const JETPACK_VIDEOPRESS_BI_YEARLY                = 'jetpack_videopress_bi_yearly'; // 2119
	private const JETPACK_VIDEOPRESS                          = 'jetpack_videopress'; // 2116
	private const JETPACK_VIDEOPRESS_MONTHLY                  = 'jetpack_videopress_monthly'; // 2117
	private const JETPACK_BACKUP_T0_YEARLY                    = 'jetpack_backup_t0_yearly'; // 2120
	private const JETPACK_BACKUP_T0_MONTHLY                   = 'jetpack_backup_t0_monthly'; // 2121
	private const JETPACK_SEARCH_FREE                         = 'jetpack_search_free'; // 2130
	private const JETPACK_BACKUP_ONE_TIME                     = 'jetpack_backup_one_time'; // 2201
	private const JETPACK_STATS_FREE                          = 'jetpack_stats_free_yearly'; // 2221
	private const JETPACK_STATS_PWYW                          = 'jetpack_stats_pwyw_yearly'; // 2222
	private const JETPACK_STATS_MONTHLY                       = 'jetpack_stats_monthly'; // 2220
	private const JETPACK_STATS_YEARLY                        = 'jetpack_stats_yearly'; // 2219
	private const JETPACK_STATS_BI_YEARLY                     = 'jetpack_stats_bi_yearly'; // 2223
	private const JETPACK_MONITOR_MONTHLY                     = 'jetpack_monitor_monthly'; // 2241
	private const JETPACK_MONITOR_YEARLY                      = 'jetpack_monitor_yearly'; // 2242
	private const AKISMET_FREE                                = 'ak_free_yearly'; // 2300
	private const AKISMET_PERSONAL_MONTHLY                    = 'ak_personal_monthly'; // 2309
	private const AKISMET_PERSONAL_YEARLY                     = 'ak_personal_yearly'; // 2310
	private const AKISMET_PLUS_BI_YEARLY                      = 'ak_plus_bi_yearly_1'; // 2327
	private const AKISMET_PLUS_YEARLY                         = 'ak_plus_yearly_1'; // 2311
	private const AKISMET_PLUS_MONTHLY                        = 'ak_plus_monthly_1'; // 2312
	private const AKISMET_PLUS_20K_BI_YEARLY                  = 'ak_plus_bi_yearly_2'; // 2328
	private const AKISMET_PLUS_20K_YEARLY                     = 'ak_plus_yearly_2'; // 2313
	private const AKISMET_PLUS_20K_MONTHLY                    = 'ak_plus_monthly_2'; // 2314
	private const AKISMET_PLUS_30K_BI_YEARLY                  = 'ak_plus_bi_yearly_3'; // 2329
	private const AKISMET_PLUS_30K_YEARLY                     = 'ak_plus_yearly_3'; // 2315
	private const AKISMET_PLUS_30K_MONTHLY                    = 'ak_plus_monthly_3'; // 2316
	private const AKISMET_PLUS_40K_BI_YEARLY                  = 'ak_plus_bi_yearly_4'; // 2330
	private const AKISMET_PLUS_40K_YEARLY                     = 'ak_plus_yearly_4'; // 2317
	private const AKISMET_PLUS_40K_MONTHLY                    = 'ak_plus_monthly_4'; // 2318
	private const AKISMET_ENTERPRISE_BI_YEARLY                = 'ak_ent_bi_yearly_1'; // 2331
	private const AKISMET_ENTERPRISE_YEARLY                   = 'ak_ent_yearly_1'; // 2319
	private const AKISMET_ENTERPRISE_MONTHLY                  = 'ak_ent_monthly_1'; // 2320
	private const AKISMET_ENTERPRISE_350K_YEARLY              = 'ak_ep350k_yearly_1'; // 2321
	private const AKISMET_ENTERPRISE_350K_MONTHLY             = 'ak_ep350k_monthly_1'; // 2322
	private const AKISMET_ENTERPRISE_2M_YEARLY                = 'ak_ep2m_yearly_1'; // 2323
	private const AKISMET_ENTERPRISE_2M_MONTHLY               = 'ak_ep2m_monthly_1'; // 2324
	private const AKISMET_ENTERPRISE_GT2M_YEARLY              = 'ak_epgt2m_yearly_1'; // 2325
	private const AKISMET_ENTERPRISE_GT2M_MONTHLY             = 'ak_epgt2m_monthly_1'; // 2326
	private const AKISMET_PRO_500_MONTHLY                     = 'ak_pro5h_monthly'; // 2332
	private const AKISMET_PRO_500_YEARLY                      = 'ak_pro5h_yearly'; // 2333
	private const AKISMET_PRO_500_BI_YEARLY                   = 'ak_pro5h_bi_yearly'; // 2334
	private const AKISMET_BUSINESS_5K_MONTHLY                 = 'ak_bus5k_monthly'; // 2335
	private const AKISMET_BUSINESS_5K_YEARLY                  = 'ak_bus5k_yearly'; // 2336
	private const AKISMET_BUSINESS_5K_BI_YEARLY               = 'ak_bus5k_bi_yearly'; // 2337
	private const AKISMET_ENTERPRISE_15K_MONTHLY              = 'ak_ep15k_monthly'; // 2338
	private const AKISMET_ENTERPRISE_15K_YEARLY               = 'ak_ep15k_yearly'; // 2339
	private const AKISMET_ENTERPRISE_15K_BI_YEARLY            = 'ak_ep15k_bi_yearly'; // 2340
	private const AKISMET_ENTERPRISE_25K_MONTHLY              = 'ak_ep25k_monthly'; // 2341
	private const AKISMET_ENTERPRISE_25K_YEARLY               = 'ak_ep25k_yearly'; // 2342
	private const AKISMET_ENTERPRISE_25K_BI_YEARLY            = 'ak_ep25k_bi_yearly'; // 2343
	private const JETPACK_BOOST_BI_YEARLY                     = 'jetpack_boost_bi_yearly'; // 2036
	private const JETPACK_BOOST                               = 'jetpack_boost_yearly'; // 2401
	private const JETPACK_BOOST_MONTHLY                       = 'jetpack_boost_monthly'; // 2400
	private const JETPACK_AI_MONTHLY                          = 'jetpack_ai_monthly'; // 2450
	private const JETPACK_AI_YEARLY                           = 'jetpack_ai_yearly'; // 2451
	private const JETPACK_AI_BI_YEARLY                        = 'jetpack_ai_bi_yearly'; // 2452
	private const JETPACK_SOCIAL_BASIC_MONTHLY_LEGACY         = 'jetpack_social_monthly'; // 2500
	private const JETPACK_SOCIAL_BASIC_BI_YEARLY              = 'jetpack_social_basic_bi_yearly'; // 2037
	private const JETPACK_SOCIAL_BASIC                        = 'jetpack_social_basic_yearly'; // 2503
	private const JETPACK_SOCIAL_BASIC_MONTHLY                = 'jetpack_social_basic_monthly'; // 2504
	private const JETPACK_SOCIAL_ADVANCED_BI_YEARLY           = 'jetpack_social_advanced_bi_yearly'; // 2604
	private const JETPACK_SOCIAL_ADVANCED                     = 'jetpack_social_advanced_yearly'; // 2602
	private const JETPACK_SOCIAL_ADVANCED_MONTHLY             = 'jetpack_social_advanced_monthly'; // 2603
	private const JETPACK_GOLDEN_TOKEN                        = 'jetpack_golden_token_lifetime'; // 2900
	private const JETPACK_CREATOR_MONTHLY                     = 'jetpack_creator_monthly'; // 2610
	private const JETPACK_CREATOR_YEARLY                      = 'jetpack_creator_yearly'; // 2611
	private const JETPACK_CREATOR_BI_YEARLY                   = 'jetpack_creator_bi_yearly'; // 2612
	private const JETPACK_SOCIAL_V1_MONTHLY                   = 'jetpack_social_v1_monthly'; // 2606
	private const JETPACK_SOCIAL_V1_YEARLY                    = 'jetpack_social_v1_yearly'; // 2605
	private const JETPACK_SOCIAL_V1_BI_YEARLY                 = 'jetpack_social_v1_bi_yearly'; // 2607
	private const A4A_WPCOM_BUSINESS_BUNDLE_YEARLY            = 'a4a_wp_bundle_business_yearly'; // 3300
	private const A4A_WPCOM_BUSINESS_BUNDLE_MONTHLY           = 'a4a_wp_bundle_business_monthly'; // 3301
	private const A4A_JETPACK_COMPLETE_YEARLY                 = 'a4a_jetpack_complete_yearly'; // 3302
	private const A4A_JETPACK_COMPLETE_MONTHLY                = 'a4a_jetpack_complete_monthly'; // 3303
	private const A4A_JETPACK_SECURITY_TIER_1_YEARLY          = 'a4a_jetpack_security_t1_yearly'; // 3304
	private const A4A_JETPACK_SECURITY_TIER_1_MONTHLY         = 'a4a_jetpack_security_t1_monthly'; // 3305
	private const A4A_JETPACK_SECURITY_TIER_2_YEARLY          = 'a4a_jetpack_security_t2_yearly'; // 3306
	private const A4A_JETPACK_SECURITY_TIER_2_MONTHLY         = 'a4a_jetpack_security_t2_monthly'; // 3307
	private const A4A_JETPACK_SEARCH_YEARLY                   = 'a4a_jetpack_search_yearly'; // 3318
	private const A4A_JETPACK_SEARCH_MONTHLY                  = 'a4a_jetpack_search_monthly'; // 3319
	private const A4A_JETPACK_SCAN_YEARLY                     = 'a4a_jetpack_scan_yearly'; // 3320
	private const A4A_JETPACK_SCAN_MONTHLY                    = 'a4a_jetpack_scan_monthly'; // 3321
	private const A4A_JETPACK_ANTI_SPAM_YEARLY                = 'a4a_jetpack_anti_spam_yearly'; // 3322
	private const A4A_JETPACK_ANTI_SPAM_MONTHLY               = 'a4a_jetpack_anti_spam_monthly'; // 3323
	private const A4A_JETPACK_BACKUP_TIER_1_YEARLY            = 'a4a_jetpack_backup_t1_yearly'; // 3324
	private const A4A_JETPACK_BACKUP_TIER_1_MONTHLY           = 'a4a_jetpack_backup_t1_monthly'; // 3325
	private const A4A_JETPACK_BACKUP_TIER_2_YEARLY            = 'a4a_jetpack_backup_t2_yearly'; // 3326
	private const A4A_JETPACK_BACKUP_TIER_2_MONTHLY           = 'a4a_jetpack_backup_t2_monthly'; // 3327
	private const A4A_JETPACK_VIDEOPRESS_YEARLY               = 'a4a_jetpack_videopress_yearly'; // 3328
	private const A4A_JETPACK_VIDEOPRESS_MONTHLY              = 'a4a_jetpack_videopress_monthly'; // 3329
	private const A4A_JETPACK_STATS_YEARLY                    = 'a4a_jetpack_stats_yearly'; // 3330
	private const A4A_JETPACK_STATS_MONTHLY                   = 'a4a_jetpack_stats_monthly'; // 3331
	private const A4A_JETPACK_MONITOR_YEARLY                  = 'a4a_jetpack_monitor_yearly'; // 3332
	private const A4A_JETPACK_MONITOR_MONTHLY                 = 'a4a_jetpack_monitor_monthly'; // 3333
	private const A4A_JETPACK_BOOST_YEARLY                    = 'a4a_jetpack_boost_yearly'; // 3334
	private const A4A_JETPACK_BOOST_MONTHLY                   = 'a4a_jetpack_boost_monthly'; // 3335
	private const A4A_JETPACK_AI_YEARLY                       = 'a4a_jetpack_ai_yearly'; // 3336
	private const A4A_JETPACK_AI_MONTHLY                      = 'a4a_jetpack_ai_monthly'; // 3337
	private const A4A_JETPACK_SOCIAL_V1_YEARLY                = 'a4a_jetpack_social_v1_yearly'; // 3338
	private const A4A_JETPACK_SOCIAL_V1_MONTHLY               = 'a4a_jetpack_social_v1_monthly'; // 3339
	private const A4A_JETPACK_CREATOR_YEARLY                  = 'a4a_jetpack_creator_yearly'; // 3340
	private const A4A_JETPACK_CREATOR_MONTHLY                 = 'a4a_jetpack_creator_monthly'; // 3341
	private const WOO_HOSTED_BASIC_PLAN_MONTHLY               = 'woo_hosted_basic_plan_monthly'; // 4001
	private const WOO_HOSTED_BASIC_PLAN_YEARLY                = 'woo_hosted_basic_plan_yearly'; // 4002
	private const WOO_HOSTED_PRO_PLAN_MONTHLY                 = 'woo_hosted_pro_plan_monthly'; // 4003
	private const WOO_HOSTED_PRO_PLAN_YEARLY                  = 'woo_hosted_pro_plan_yearly'; // 4004

	// WPCOM "Level 2": Groups of level 1s.
	private const WPCOM_BLOGGER_PLANS           = array( self::BLOGGER_BUNDLE, self::BLOGGER_BUNDLE_2Y );
	private const WPCOM_PERSONAL_PLANS          = array( self::PERSONAL_BUNDLE, self::PERSONAL_BUNDLE_MONTHLY, self::PERSONAL_BUNDLE_2Y, self::PERSONAL_BUNDLE_3Y );
	private const WPCOM_STARTER_PLANS           = array( self::STARTER_PLAN );
	private const WPCOM_PREMIUM_PLANS           = array( self::BUNDLE_PRO, self::VALUE_BUNDLE, self::VALUE_BUNDLE_MONTHLY, self::VALUE_BUNDLE_2Y, self::VALUE_BUNDLE_3Y );
	private const WPCOM_PRO_PLANS               = array( self::PRO_PLAN, self::PRO_PLAN_MONTHLY, self::PRO_PLAN_2Y );
	private const WPCOM_MIGRATION_TRIAL_PLANS   = array( self::WPCOM_MIGRATION_TRIAL_BUNDLE_MONTHLY );
	private const WPCOM_HOSTING_TRIAL_PLANS     = array( self::WPCOM_HOSTING_TRIAL_BUNDLE_MONTHLY );
	private const WPCOM_STUDENT_PLANS           = array( self::STUDENT_BUNDLE );
	private const WPCOM_BUSINESS_PLANS          = array( self::BUSINESS_BUNDLE, self::BUSINESS_BUNDLE_MONTHLY, self::BUSINESS_BUNDLE_2Y, self::BUSINESS_BUNDLE_3Y, self::WPCOM_MIGRATION_TRIAL_PLANS, self::WPCOM_HUNDRED_YEAR_BUNDLE, self::WPCOM_HOSTING_TRIAL_BUNDLE_MONTHLY, self::A4A_WPCOM_BUSINESS_BUNDLE_YEARLY, self::A4A_WPCOM_BUSINESS_BUNDLE_MONTHLY, self::WPCOM_STUDENT_PLANS );
	private const WPCOM_ECOMMERCE_PLANS         = array( self::ECOMMERCE_BUNDLE, self::ECOMMERCE_BUNDLE_MONTHLY, self::ECOMMERCE_BUNDLE_2Y, self::ECOMMERCE_BUNDLE_3Y );
	private const WPCOM_ECOMMERCE_TRIAL_PLANS   = array( self::ECOMMERCE_TRIAL_BUNDLE_MONTHLY );
	private const WPCOM_WOOEXPRESS_MEDIUM_PLANS = array( self::WPCOM_WOOEXPRESS_MEDIUM_BUNDLE_MONTHLY, self::WPCOM_WOOEXPRESS_MEDIUM_BUNDLE_YEARLY );
	private const WPCOM_WOOEXPRESS_SMALL_PLANS  = array( self::WPCOM_WOOEXPRESS_SMALL_BUNDLE_MONTHLY, self::WPCOM_WOOEXPRESS_SMALL_BUNDLE_YEARLY );
	private const WOO_HOSTED_PLANS              = array( self::WOO_HOSTED_BASIC_PLAN_MONTHLY, self::WOO_HOSTED_BASIC_PLAN_YEARLY, self::WOO_HOSTED_PRO_PLAN_MONTHLY, self::WOO_HOSTED_PRO_PLAN_YEARLY );
	private const GOOGLE_WORKSPACE_PRODUCTS     = array( self::WP_GOOGLE_WORKSPACE_BUSINESS_STARTER_YEARLY );
	private const GSUITE_PRODUCTS               = array( self::GAPPS, self::GAPPS_UNLIMITED );
	private const WPCOM_TITAN_MAIL_PRODUCTS     = array( self::WP_TITAN_MAIL_MONTHLY, self::WP_TITAN_MAIL_YEARLY, self::WP_TITAN_MAIL_PREMIUM_MONTHLY, self::WP_TITAN_MAIL_PREMIUM_YEARLY, self::WP_TITAN_MAIL_ULTRA_MONTHLY, self::WP_TITAN_MAIL_ULTRA_YEARLY );

	private const WPCOM_PERSONAL_AND_PREMIUM_PLANS = array( self::WPCOM_PERSONAL_PLANS, self::WPCOM_PREMIUM_PLANS );
	// Unlock Business-gated features for sites with the flex-cache-site sticker via the free plan.
	private const WPCOM_FLEX_CACHE_SITE_FREE_PLANS = array(
		'required_sticker' => 'flex-cache-site',
		self::JETPACK_ALL_SITES,
	);

	// WPCOM "Level 3" A: Groups of level 2s.
	private const WPCOM_BLOGGER_AND_HIGHER_PLANS  = array( self::WPCOM_BLOGGER_PLANS, self::WPCOM_PERSONAL_PLANS, self::WPCOM_STARTER_PLANS, self::WPCOM_PREMIUM_PLANS, self::WPCOM_PRO_PLANS, self::WPCOM_BUSINESS_PLANS, self::WPCOM_ECOMMERCE_PLANS, self::WPCOM_ECOMMERCE_TRIAL_PLANS, self::WPCOM_WOOEXPRESS_PLANS );
	private const WPCOM_PERSONAL_AND_HIGHER_PLANS = array( self::WPCOM_PERSONAL_PLANS, self::WPCOM_STARTER_PLANS, self::WPCOM_PREMIUM_PLANS, self::WPCOM_PRO_PLANS, self::WPCOM_BUSINESS_PLANS, self::WPCOM_ECOMMERCE_PLANS, self::WPCOM_ECOMMERCE_TRIAL_PLANS, self::WPCOM_WOOEXPRESS_PLANS );
	private const WPCOM_STARTER_AND_HIGHER_PLANS  = array( self::WPCOM_STARTER_PLANS, self::WPCOM_PREMIUM_PLANS, self::WPCOM_PRO_PLANS, self::WPCOM_BUSINESS_PLANS, self::WPCOM_ECOMMERCE_PLANS, self::WPCOM_ECOMMERCE_TRIAL_PLANS, self::WPCOM_WOOEXPRESS_PLANS );
	private const WPCOM_PREMIUM_AND_HIGHER_PLANS  = array( self::WPCOM_PREMIUM_PLANS, self::WPCOM_PRO_PLANS, self::WPCOM_BUSINESS_PLANS, self::WPCOM_ECOMMERCE_PLANS, self::WPCOM_ECOMMERCE_TRIAL_PLANS, self::WPCOM_WOOEXPRESS_PLANS );
	private const WPCOM_BUSINESS_AND_HIGHER_PLANS = array( self::WPCOM_BUSINESS_PLANS, self::WPCOM_ECOMMERCE_PLANS, self::WPCOM_ECOMMERCE_TRIAL_PLANS, self::WPCOM_WOOEXPRESS_PLANS );
	private const WPCOM_WOOEXPRESS_PLANS          = array( self::WPCOM_WOOEXPRESS_MEDIUM_PLANS, self::WPCOM_WOOEXPRESS_SMALL_PLANS );
	// Business terms are listed one by one because WPCOM_BUSINESS_PLANS also nests the trial, Student, A4A and hundred-year plans.
	private const WPCOM_PAID_BUSINESS_AND_COMMERCE_PLANS = array( self::BUSINESS_BUNDLE, self::BUSINESS_BUNDLE_MONTHLY, self::BUSINESS_BUNDLE_2Y, self::BUSINESS_BUNDLE_3Y, self::WPCOM_ECOMMERCE_PLANS );

	// WPCOM "Level 3" C: Misc product groupings unrelated to free plan trials.
	private const WPCOM_EMAIL_PRODUCTS = array( self::GOOGLE_WORKSPACE_PRODUCTS, self::GSUITE_PRODUCTS, self::WPCOM_TITAN_MAIL_PRODUCTS );

	// Jetpack "Level 2": Groups of level 1s.
	private const JETPACK_BUSINESS_PLANS = array( self::JETPACK_BUSINESS, self::JETPACK_BUSINESS_MONTHLY );
	private const JETPACK_PREMIUM_PLANS  = array( self::JETPACK_PREMIUM, self::JETPACK_PREMIUM_MONTHLY );
	private const JETPACK_PERSONAL_PLANS = array( self::JETPACK_PERSONAL, self::JETPACK_PERSONAL_MONTHLY );
	private const JETPACK_GROWTH_PLANS   = array( self::JETPACK_GROWTH_BI_YEARLY, self::JETPACK_GROWTH_YEARLY, self::JETPACK_GROWTH_MONTHLY );
	private const JETPACK_COMPLETE_PLANS = array( self::JETPACK_COMPLETE_BI_YEARLY, self::JETPACK_COMPLETE, self::JETPACK_COMPLETE_MONTHLY, self::A4A_JETPACK_COMPLETE_YEARLY, self::A4A_JETPACK_COMPLETE_MONTHLY );
	private const JETPACK_STARTER_PLANS  = array( self::JETPACK_STARTER_YEARLY, self::JETPACK_STARTER_MONTHLY );
	private const JETPACK_PRO_PLANS      = array( self::JETPACK_PRO_BI_YEARLY, self::JETPACK_PRO_YEARLY, self::JETPACK_PRO_MONTHLY );

	private const JETPACK_SECURITY_DAILY_PLANS    = array( self::JETPACK_SECURITY_DAILY, self::JETPACK_SECURITY_DAILY_MONTHLY );
	private const JETPACK_SECURITY_REALTIME_PLANS = array( self::JETPACK_SECURITY_REALTIME, self::JETPACK_SECURITY_REALTIME_MONTHLY );
	private const JETPACK_SECURITY_T0_PLANS       = array( self::JETPACK_SECURITY_T0_MONTHLY, self::JETPACK_SECURITY_T0_YEARLY );
	private const JETPACK_SECURITY_T1_PLANS       = array( self::JETPACK_SECURITY_T1_MONTHLY, self::JETPACK_SECURITY_T1_YEARLY, self::JETPACK_SECURITY_T1_BI_YEARLY, self::A4A_JETPACK_SECURITY_TIER_1_MONTHLY, self::A4A_JETPACK_SECURITY_TIER_1_YEARLY );
	private const JETPACK_SECURITY_T2_PLANS       = array( self::JETPACK_SECURITY_T2_MONTHLY, self::JETPACK_SECURITY_T2_YEARLY, self::A4A_JETPACK_SECURITY_TIER_2_MONTHLY, self::A4A_JETPACK_SECURITY_TIER_2_YEARLY );

	private const JETPACK_SCAN_PLANS = array( self::JETPACK_SCAN_BI_YEARLY, self::JETPACK_SCAN, self::JETPACK_SCAN_MONTHLY, self::JETPACK_SCAN_REALTIME, self::JETPACK_SCAN_REALTIME_MONTHLY, self::A4A_JETPACK_SCAN_YEARLY, self::A4A_JETPACK_SCAN_MONTHLY );

	private const JETPACK_SOCIAL_PLANS          = array( self::JETPACK_SOCIAL_BASIC_BI_YEARLY, self::JETPACK_SOCIAL_BASIC, self::JETPACK_SOCIAL_BASIC_MONTHLY, self::JETPACK_SOCIAL_BASIC_MONTHLY_LEGACY );
	private const JETPACK_SOCIAL_ADVANCED_PLANS = array( self::JETPACK_SOCIAL_ADVANCED_BI_YEARLY, self::JETPACK_SOCIAL_ADVANCED, self::JETPACK_SOCIAL_ADVANCED_MONTHLY );
	private const JETPACK_SOCIAL_V1_PLANS       = array( self::JETPACK_SOCIAL_V1_YEARLY, self::JETPACK_SOCIAL_V1_MONTHLY, self::JETPACK_SOCIAL_V1_BI_YEARLY, self::A4A_JETPACK_SOCIAL_V1_YEARLY, self::A4A_JETPACK_SOCIAL_V1_MONTHLY );

	private const JETPACK_STATS_PLANS = array( self::JETPACK_STATS_BI_YEARLY, self::JETPACK_STATS_YEARLY, self::JETPACK_STATS_MONTHLY, self::JETPACK_STATS_PWYW, self::JETPACK_STATS_FREE, self::A4A_JETPACK_STATS_YEARLY, self::A4A_JETPACK_STATS_MONTHLY );

	private const JETPACK_VIDEOPRESS_PLANS = array( self::JETPACK_VIDEOPRESS_BI_YEARLY, self::JETPACK_VIDEOPRESS, self::JETPACK_VIDEOPRESS_MONTHLY, self::A4A_JETPACK_VIDEOPRESS_YEARLY, self::A4A_JETPACK_VIDEOPRESS_MONTHLY );

	private const JETPACK_SEARCH_PLANS = array( self::JETPACK_SEARCH_FREE, self::JETPACK_SEARCH_BI_YEARLY, self::JETPACK_SEARCH, self::JETPACK_SEARCH_MONTHLY, self::A4A_JETPACK_SEARCH_YEARLY, self::A4A_JETPACK_SEARCH_MONTHLY );

	private const JETPACK_AI_PLANS = array( self::JETPACK_AI_BI_YEARLY, self::JETPACK_AI_YEARLY, self::JETPACK_AI_MONTHLY, self::A4A_JETPACK_AI_YEARLY, self::A4A_JETPACK_AI_MONTHLY );

	private const JETPACK_BOOST_PLANS = array( self::JETPACK_BOOST_BI_YEARLY, self::JETPACK_BOOST, self::JETPACK_BOOST_MONTHLY, self::A4A_JETPACK_BOOST_YEARLY, self::A4A_JETPACK_BOOST_MONTHLY );

	private const JETPACK_BACKUP_DAILY_PLANS    = array( self::JETPACK_BACKUP_DAILY, self::JETPACK_BACKUP_DAILY_MONTHLY );
	private const JETPACK_BACKUP_REALTIME_PLANS = array( self::JETPACK_BACKUP_REALTIME, self::JETPACK_BACKUP_REALTIME_MONTHLY );
	private const JETPACK_BACKUP_T0_PLANS       = array( self::JETPACK_BACKUP_T0_MONTHLY, self::JETPACK_BACKUP_T0_YEARLY );
	private const JETPACK_BACKUP_T1_PLANS       = array( self::JETPACK_BACKUP_T1_MONTHLY, self::JETPACK_BACKUP_T1_YEARLY, self::JETPACK_BACKUP_T1_BI_YEARLY, self::A4A_JETPACK_BACKUP_TIER_1_YEARLY, self::A4A_JETPACK_BACKUP_TIER_1_MONTHLY );
	private const JETPACK_BACKUP_T2_PLANS       = array( self::JETPACK_BACKUP_T2_MONTHLY, self::JETPACK_BACKUP_T2_YEARLY, self::A4A_JETPACK_BACKUP_TIER_2_YEARLY, self::A4A_JETPACK_BACKUP_TIER_2_MONTHLY );

	private const JETPACK_CREATOR_PLANS = array( self::JETPACK_CREATOR_MONTHLY, self::JETPACK_CREATOR_YEARLY, self::JETPACK_CREATOR_BI_YEARLY, self::A4A_JETPACK_CREATOR_YEARLY, self::A4A_JETPACK_CREATOR_MONTHLY );

	// Jetpack "Level 3": Groups of level 2.
	private const JETPACK_PERSONAL_AND_HIGHER = array(
		self::JETPACK_PERSONAL_PLANS,
		self::JETPACK_PREMIUM_PLANS,
		self::JETPACK_BUSINESS_PLANS,
		self::JETPACK_COMPLETE_PLANS,
		self::JETPACK_PRO_PLANS,
		self::JETPACK_SECURITY_DAILY_PLANS,
		self::JETPACK_SECURITY_REALTIME_PLANS,
		self::JETPACK_SECURITY_T0_PLANS,
		self::JETPACK_SECURITY_T1_PLANS,
		self::JETPACK_SECURITY_T2_PLANS,
		self::JETPACK_STARTER_PLANS,
	);
	private const JETPACK_PREMIUM_AND_HIGHER  = array(
		self::JETPACK_PREMIUM_PLANS,
		self::JETPACK_BUSINESS_PLANS,
		self::JETPACK_COMPLETE_PLANS,
		self::JETPACK_PRO_PLANS,
		self::JETPACK_SECURITY_DAILY_PLANS,
		self::JETPACK_SECURITY_REALTIME_PLANS,
		self::JETPACK_SECURITY_T0_PLANS,
		self::JETPACK_SECURITY_T1_PLANS,
		self::JETPACK_SECURITY_T2_PLANS,
	);

	private const AKISMET_PLANS = array(
		self::AKISMET_FREE,
		self::AKISMET_PERSONAL_MONTHLY,
		self::AKISMET_PERSONAL_YEARLY,
		self::AKISMET_PLUS_MONTHLY,
		self::AKISMET_PLUS_YEARLY,
		self::AKISMET_PLUS_BI_YEARLY,
		self::AKISMET_PLUS_20K_MONTHLY,
		self::AKISMET_PLUS_20K_YEARLY,
		self::AKISMET_PLUS_20K_BI_YEARLY,
		self::AKISMET_PLUS_30K_MONTHLY,
		self::AKISMET_PLUS_30K_YEARLY,
		self::AKISMET_PLUS_30K_BI_YEARLY,
		self::AKISMET_PLUS_40K_MONTHLY,
		self::AKISMET_PLUS_40K_YEARLY,
		self::AKISMET_PLUS_40K_BI_YEARLY,
		self::AKISMET_ENTERPRISE_MONTHLY,
		self::AKISMET_ENTERPRISE_YEARLY,
		self::AKISMET_ENTERPRISE_BI_YEARLY,
		self::AKISMET_ENTERPRISE_350K_MONTHLY,
		self::AKISMET_ENTERPRISE_350K_YEARLY,
		self::AKISMET_ENTERPRISE_2M_MONTHLY,
		self::AKISMET_ENTERPRISE_2M_YEARLY,
		self::AKISMET_PRO_500_MONTHLY,
		self::AKISMET_PRO_500_YEARLY,
		self::AKISMET_PRO_500_BI_YEARLY,
		self::AKISMET_BUSINESS_5K_MONTHLY,
		self::AKISMET_BUSINESS_5K_YEARLY,
		self::AKISMET_BUSINESS_5K_BI_YEARLY,
		self::AKISMET_ENTERPRISE_15K_MONTHLY,
		self::AKISMET_ENTERPRISE_15K_YEARLY,
		self::AKISMET_ENTERPRISE_15K_BI_YEARLY,
		self::AKISMET_ENTERPRISE_25K_MONTHLY,
		self::AKISMET_ENTERPRISE_25K_YEARLY,
		self::AKISMET_ENTERPRISE_25K_BI_YEARLY,
	);

	private const STATS_PAID_PLANS = array(
		self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
		self::WP_P2_PLUS_MONTHLY,
		self::JETPACK_STATS_PWYW,
		self::JETPACK_STATS_MONTHLY,
		self::JETPACK_STATS_BI_YEARLY,
		self::JETPACK_STATS_YEARLY,
		self::JETPACK_COMPLETE_PLANS,
		self::JETPACK_PRO_PLANS,
		self::JETPACK_BUSINESS_PLANS,
		self::JETPACK_GROWTH_PLANS,
		// A4A Jetpack Stats plans
		self::A4A_JETPACK_STATS_MONTHLY,
		self::A4A_JETPACK_STATS_YEARLY,
	);

	// Features automatically granted to all sites regardless of their purchases are mapped to these constants.
	private const WPCOM_ALL_SITES   = 'wpcom-all-sites';
	private const JETPACK_ALL_SITES = 'jetpack-all-sites';

	/*
	 * Public const for every mapped feature, sorted alphabetically.
	 */
	public const AI_ASSISTANT                      = 'ai-assistant';
	public const AI_CREDITS_WPCOM_BUSINESS         = 'ai-credits-wpcom-business';
	public const AI_CREDITS_WPCOM_COMMERCE         = 'ai-credits-wpcom-commerce';
	public const AI_CREDITS_WPCOM_PERSONAL         = 'ai-credits-wpcom-personal';
	public const AI_CREDITS_WPCOM_PREMIUM          = 'ai-credits-wpcom-premium';
	public const AI_SEO_ENHANCER                   = 'ai-seo-enhancer';
	public const AD_CREDIT_VOUCHERS                = 'ad-credit';
	public const ADVANCED_SEO                      = 'advanced-seo';
	public const AKISMET                           = 'akismet';
	public const ANTISPAM                          = 'antispam';
	public const ARCHIVE_CONTENT                   = 'archive-content';
	public const ATOMIC                            = 'atomic';
	public const BACKUPS                           = 'backups';
	public const BACKUPS_DAILY                     = 'backups-daily';
	public const BACKUPS_RESTORE                   = 'restore';
	public const BIG_SKY                           = 'big-sky';
	public const BACKUPS_SELF_SERVE                = 'backups-self-serve';
	public const BACKUP_ONE_TIME                   = 'backup-one-time';
	public const BLAZE_CREDITS_VOUCHER             = 'blaze-credits-voucher';
	public const BLOG_DOMAIN_ONLY                  = 'blog-domain-only';
	public const CALENDLY                          = 'calendly';
	public const CDN                               = 'cdn';
	public const CLASSIC_SEARCH                    = 'search';
	public const CLOUD_CRITICAL_CSS                = 'cloud-critical-css';
	public const CORNERSTONE_TEN_PAGES             = 'cornerstone-10-pages';
	public const CLOUDFLARE_ANALYTICS              = 'cloudflare-analytics';
	public const CLOUDFLARE_CDN                    = 'cloudflare-cdn';
	public const CONCIERGE                         = 'concierge';
	public const CONCIERGE_BUSINESS                = 'concierge-business';
	public const COPY_SITE                         = 'copy-site';
	public const CORE_AUDIO                        = 'core/audio';
	public const CORE_COVER                        = 'core/cover';
	public const CORE_VIDEO                        = 'core/video';
	public const CREDIT_VOUCHERS                   = 'credit-vouchers';
	public const CUSTOM_DESIGN                     = 'custom-design';
	public const CUSTOM_DOMAIN                     = 'custom-domain';
	public const CUSTOM_NEWSLETTER_EMAIL_FOOTER    = 'custom-newsletter-email-footer';
	public const DOMAIN_MAPPING                    = 'domain-mapping';
	public const DONATIONS                         = 'donations';
	public const ECOMMERCE_MANAGED_PLUGINS         = 'ecommerce-managed-plugins';
	public const ECOMMERCE_MANAGED_PLUGINS_SMALL   = 'ecommerce-managed-plugins-small';
	public const ECOMMERCE_MANAGED_PLUGINS_MEDIUM  = 'ecommerce-managed-plugins-medium';
	public const ECOMMERCE_MANAGED_PLUGINS_TRIAL   = 'ecommerce-managed-plugins-trial';
	public const EDGE_RULES                        = 'edge-rules';
	public const EDIT_PLUGINS                      = 'edit-plugins';
	public const EDIT_THEMES                       = 'edit-themes';
	public const EMAIL_PROFESSIONAL                = 'email-professional';
	public const EMAIL_SUBSCRIPTION                = 'email-subscription';
	public const EMAIL_FORWARDS_EXTENDED_LIMIT     = 'email-forwards-extended-limit';
	public const FIELD_FILE                        = 'field-file';
	public const FORM_CONDITIONAL_LOGIC            = 'form-conditional-logic';
	public const FORM_INTEGRATIONS                 = 'form-integrations';
	public const FORM_WEBHOOKS                     = 'form-webhooks';
	public const FREE_BLOG                         = 'free-blog';
	public const FULL_ACTIVITY_LOG                 = 'full-activity-log';
	public const GITHUB_DEPLOYMENTS                = 'github-deployments';
	public const GLOBAL_STYLES                     = 'global-styles';
	public const GOOGLE_ANALYTICS                  = 'google-analytics';
	public const GOOGLE_MY_BUSINESS                = 'google-my-business';
	public const HIDE_NEWSLETTER_BRANDING          = 'hide-newsletter-branding';
	public const IMAGE_CDN_LIAR                    = 'image-cdn-liar';
	public const IMAGE_CDN_QUALITY                 = 'image-cdn-quality';
	public const IMAGE_SIZE_ANALYSIS               = 'image-size-analysis';
	public const INSTALL_PLUGINS                   = 'install-plugins';
	public const INSTALL_PURCHASED_PLUGINS         = 'install-purchased-plugins';
	public const INSTALL_THEMES                    = 'install-themes';
	public const INSTALL_WOO_ONBOARDING_PLUGINS    = 'install-woo-onboarding-plugins';
	public const INSTANT_SEARCH                    = 'instant-search';
	public const JETPACK_DASHBOARD                 = 'jetpack-dashboard';
	public const LEGACY_CONTACT                    = 'legacy-contact';
	public const LIST_INSTALLED_PLUGINS            = 'list-installed-plugins';
	public const LIVE_SUPPORT                      = 'live_support';
	public const LOCKED_MODE                       = 'locked-mode';
	public const LOGS                              = 'logs';
	public const MAILPOET_BUSINESS                 = 'mailpoet-business';
	public const MANAGE_PLUGINS                    = 'manage-plugins';
	public const MONITORING                        = 'monitoring';
	public const MONITOR_1_MINUTE_CHECK_INTERVAL   = 'monitor-1-minute-check-interval';
	public const MONITOR_MULTIPLE_EMAIL_RECIPIENTS = 'monitor-multiple-email-recipients';
	public const MONITOR_SMS_NOTIFICATIONS         = 'monitor-sms-notifications';
	public const MULTISTEP_FORM                    = 'multistep-form';
	public const NO_ADVERTS_NO_ADVERTS_PHP         = 'no-adverts/no-adverts.php';
	public const NO_NEWSLETTER_EMAIL_PROMO         = 'no-newsletter-email-promo';
	public const NO_WPCOM_BRANDING                 = 'no-wpcom-branding';
	public const OPENTABLE                         = 'opentable';
	public const PAYMENTS                          = 'payments';
	public const PAYMENT_BUTTONS                   = 'payment-buttons';
	public const PAYPAL_PAYMENT_BUTTONS            = 'paypal-payment-buttons';
	public const PAYWALL_RULES                     = 'paywall-rules';
	public const PERFORMANCE                       = 'performance';
	public const PERFORMANCE_HISTORY               = 'performance-history';
	public const PODCASTING                        = 'podcasting';
	public const POLLDADDY                         = 'polldaddy';
	public const POSTS_TO_PODCAST_TIER_1           = 'posts-to-podcast-tier-1';
	public const POSTS_TO_PODCAST_TIER_2           = 'posts-to-podcast-tier-2';
	public const POSTS_TO_PODCAST_TIER_3           = 'posts-to-podcast-tier-3';
	public const PREMIUM_CONTENT_CONTAINER         = 'premium-content/container';
	public const PERSONAL_THEMES                   = 'personal-themes';
	public const PREMIUM_THEMES                    = 'premium-themes';
	public const PARTNER_THEMES                    = 'partner-themes';
	public const COMMUNITY_THEMES                  = 'community-themes';
	public const WOOCOMMERCE_THEMES                = 'woocommerce-themes';
	public const SENSEI_THEMES                     = 'sensei-themes';
	public const PRIORITY_SUPPORT                  = 'priority_support';
	public const PRIVATE_WHOIS                     = 'private_whois';
	public const REAL_TIME_BACKUPS                 = 'real-time-backups';
	public const REAL_TIME_COLLABORATION           = 'real-time-collaboration';
	public const RECURRING_PAYMENTS                = 'recurring-payments';
	public const REDUCED_ATOMIC_EMAIL_PRIORITY     = 'reduced-email-priority';
	public const REPUBLICIZE                       = 'republicize';
	public const SCAN                              = 'scan';
	public const SCAN_MANAGED                      = 'scan-managed';
	public const SCAN_SELF_SERVE                   = 'scan-self-serve';
	public const SCHEDULED_UPDATES                 = 'scheduled-updates';
	public const SECURITY_SETTINGS                 = 'security-settings';
	public const SEO_ADMIN_UI                      = 'seo-admin-ui';
	public const SEO_PREVIEW_TOOLS                 = 'seo-preview-tools';
	public const SEND_A_MESSAGE                    = 'send-a-message';
	public const SET_PRIMARY_CUSTOM_DOMAIN         = 'set-primary-custom-domain';
	public const SFTP                              = 'sftp';
	public const SIMPLE_PAYMENTS                   = 'simple-payments';
	public const SITE_PREVIEW_LINKS                = 'site-preview-links';
	public const SOCIAL_ADMIN_UI_V2                = 'social-admin-ui-v2';
	public const SOCIAL_IMAGE_FOCAL_POINT          = 'social-image-focal-point';
	public const SOCIAL_IMAGE_GENERATOR            = 'social-image-generator';
	public const SOCIAL_MESSAGE_TEMPLATES          = 'social-message-templates';
	public const SOCIAL_SHARES_1000                = 'social-shares-1000';
	public const SOCIAL_ENHANCED_PUBLISHING        = 'social-enhanced-publishing';
	public const SOCIAL_IMAGE_AUTO_CONVERT         = 'social-image-auto-convert';
	public const SPACE                             = 'space';
	public const SPACE_UPGRADED_STORAGE            = 'space-upgraded-storage';
	public const SSH                               = 'ssh';
	public const STAGING_SITES                     = 'staging-sites';
	public const STATS_ADVANCED_MODULES            = 'stats-advanced-modules';
	public const STATS_AI_TAB                      = 'stats-ai-tab';
	public const STATS_BASIC_TEMP                  = 'stats-basic';
	public const STATS_COMMERCIAL                  = 'stats-commercial';
	public const STATS_FREE                        = 'stats-free';
	public const STATS_FULL_HISTORY                = 'stats-full-history';
	public const STATS_PAID                        = 'stats-paid';
	public const STUDIO_SYNC                       = 'studio-sync';
	public const SUBSCRIBE_FORM_RULES              = 'subscribe-form-rules';
	public const SUBSCRIBER_UNLIMITED_IMPORTS      = 'subscriber-unlimited-imports';
	public const SUBSCRIPTION_GIFTING              = 'subscription-gifting';
	public const SUPPORT                           = 'support';
	public const TITAN_MAIL_1YEAR_TRIAL            = 'titan_mail_1year_trial';
	public const UPGRADED_UPLOAD_FILETYPES         = 'upgraded_upload_filetypes';
	public const UPLOAD_AUDIO_FILES                = 'upload-audio-files';
	public const UPLOAD_PLUGINS                    = 'upload-plugins';
	public const UPLOAD_SPACE_1GB                  = 'upload-space-1gb-addon';
	public const UPLOAD_SPACE_3GB                  = 'upload-space-3gb';
	public const UPLOAD_SPACE_10GB                 = 'upload-space-10gb';
	public const UPLOAD_SPACE_25GB                 = 'upload-space-25gb';
	public const UPLOAD_SPACE_50GB                 = 'upload-space-50gb';
	public const UPLOAD_SPACE_100GB                = 'upload-space-100gb';
	public const UPLOAD_SPACE_200GB                = 'upload-space-200gb';
	public const UPLOAD_SPACE_UNLIMITED            = 'upload-space-unlimited';
	public const UPLOAD_THEMES                     = 'upload-themes';
	public const UPLOAD_VIDEO_FILES                = 'upload-video-files';
	public const VAULTPRESS_AUTOMATED_RESTORES     = 'vaultpress-automated-restores';
	public const VAULTPRESS_BACKUP_ARCHIVE         = 'vaultpress-backup-archive';
	public const VAULTPRESS_BACKUPS                = 'vaultpress-backups';
	public const VAULTPRESS_SECURITY_SCANNING      = 'vaultpress-security-scanning';
	public const VAULTPRESS_STORAGE_SPACE          = 'vaultpress-storage-space';
	public const VIDEO_HOSTING                     = 'video-hosting';
	public const VIDEOPRESS                        = 'videopress';
	public const VIDEOPRESS_1TB_STORAGE            = 'videopress-1tb-storage';
	public const VIDEOPRESS_VIDEO                  = 'videopress/video';
	public const VIDEOPRESS_UNLIMITED_STORAGE      = 'videopress-unlimited-storage';
	public const WHATSAPP_BUTTON                   = 'whatsapp-button';
	public const WOO_BUNDLE_EXTENSIONS             = 'woo-bundle-extensions';
	public const WOOP                              = 'woop';
	public const WORDADS                           = 'wordads';
	public const WORDADS_JETPACK                   = 'wordads-jetpack';

	/*
	 * Private const array of features with sub-array of purchases that include that feature. Sorted alphabetically.
	 */
	private const FEATURES_MAP = array(
		self::AI_ASSISTANT                      => array(
			self::JETPACK_AI_PLANS,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		// AI_CREDITS_WPCOM_* - the WordPress Agent's monthly AI credit allowance tier. Trials get no credits.
		self::AI_CREDITS_WPCOM_BUSINESS         => array(
			self::WPCOM_BUSINESS_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
			),
		),
		self::AI_CREDITS_WPCOM_COMMERCE         => array(
			self::WPCOM_ECOMMERCE_PLANS,
		),
		self::AI_CREDITS_WPCOM_PERSONAL         => array(
			self::WPCOM_BLOGGER_PLANS,
			self::WPCOM_PERSONAL_PLANS,
			self::WPCOM_STARTER_PLANS,
		),
		self::AI_CREDITS_WPCOM_PREMIUM          => array(
			self::WPCOM_PREMIUM_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::AI_SEO_ENHANCER                   => array(
			self::WPCOM_PREMIUM_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::AD_CREDIT_VOUCHERS                => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),

		/*
		 * ADVANCED_SEO - Called seo-tools in Jetpack.
		 *
		 * Active for:
		 * - Simple and Atomic sites with Premium or up plan.
		 * - Jetpack sites with any plan.
		 * - Not VIP sites.
		 */
		self::ADVANCED_SEO                      => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::AKISMET                           => array(
			self::AKISMET_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::WPCOM_ALL_SITES,
		),
		self::ANTISPAM                          => array(
			self::JETPACK_ANTI_SPAM_BI_YEARLY,
			self::JETPACK_ANTI_SPAM,
			self::JETPACK_ANTI_SPAM_MONTHLY,
			self::A4A_JETPACK_ANTI_SPAM_YEARLY,
			self::A4A_JETPACK_ANTI_SPAM_MONTHLY,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),

		// Automatically syncs content to the Internet Archive on publish and update.
		self::ARCHIVE_CONTENT                   => array(
			self::WPCOM_HUNDRED_YEAR_BUNDLE,
		),

		self::ATOMIC                            => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_STAGING_PRODUCT,
			array( 'product_type' => array( 'marketplace_plugin', 'saas_plugin' ) ),
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// BACKUPS - Site has *any* kind of backups.
		self::BACKUPS                           => array(
			self::JETPACK_BACKUP_DAILY_PLANS,
			self::JETPACK_BACKUP_ONE_TIME,
			self::JETPACK_BACKUP_REALTIME_PLANS,
			self::JETPACK_BACKUP_T0_PLANS,
			self::JETPACK_BACKUP_T1_PLANS,
			self::JETPACK_BACKUP_T2_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_STAGING_PRODUCT,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// BACKUPS_DAILY - Site has product that includes daily backups.
		self::BACKUPS_DAILY                     => array(
			self::JETPACK_BACKUP_DAILY_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_SECURITY_DAILY_PLANS,
		),
		self::BACKUPS_RESTORE                   => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::BACKUPS_SELF_SERVE                => array(
			self::JETPACK_BACKUP_DAILY_PLANS,
			self::JETPACK_BACKUP_ONE_TIME,
			self::JETPACK_BACKUP_REALTIME_PLANS,
			self::JETPACK_BACKUP_T0_PLANS,
			self::JETPACK_BACKUP_T1_PLANS,
			self::JETPACK_BACKUP_T2_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_STAGING_PRODUCT,
			// Business and higher can self serve restoring backups.
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		/*
		 * BACKUP_ONE_TIME - Site has purchased a one-time backup.
		 * Note the jetpack_backup_one_time product never expires. So any feature gated with BACKUP_ONE_TIME will
		 * likewise, never expire.
		 */
		self::BACKUP_ONE_TIME                   => array(
			self::JETPACK_BACKUP_ONE_TIME,
		),
		// Plans that grant unlimited Big Sky usage and exit the Big Sky free trial.
		self::BIG_SKY                           => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_BLOGGER_PLANS,
		),
		self::BLAZE_CREDITS_VOUCHER             => array(
			array(
				// Business.
				self::BUSINESS_BUNDLE,
				self::BUSINESS_BUNDLE_MONTHLY,
				self::BUSINESS_BUNDLE_2Y,
				self::BUSINESS_BUNDLE_3Y,
				// Ecommerce.
				self::ECOMMERCE_BUNDLE,
				self::ECOMMERCE_BUNDLE_MONTHLY,
				self::ECOMMERCE_BUNDLE_2Y,
				self::ECOMMERCE_BUNDLE_3Y,
			),
		),
		// BLOG_DOMAIN_ONLY - Users on Blogger plan can only purchase .blog domains.
		self::BLOG_DOMAIN_ONLY                  => array(
			self::WPCOM_BLOGGER_PLANS,
		),
		self::CALENDLY                          => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_PREMIUM_PLANS,
			self::WP_P2_PLUS_MONTHLY,
		),
		self::CDN                               => array(
			self::JETPACK_ALL_SITES,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::CLASSIC_SEARCH                    => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::JETPACK_SEARCH_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::WPCOM_SEARCH,
			self::WPCOM_SEARCH_MONTHLY,
			self::WP_P2_PLUS_MONTHLY,
		),
		self::CLOUD_CRITICAL_CSS                => array(
			self::JETPACK_BOOST_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::CORNERSTONE_TEN_PAGES             => array(
			self::JETPACK_BOOST_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::CLOUDFLARE_ANALYTICS              => array(
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::CLOUDFLARE_CDN                    => array(
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::CONCIERGE                         => array(
			self::WPCOM_BUSINESS_PLANS,
			self::WPCOM_ECOMMERCE_PLANS,
		),
		self::CONCIERGE_BUSINESS                => array(
			self::WPCOM_BUSINESS_PLANS,
		),
		self::COPY_SITE                         => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			// Copy a site requires an Atomic site, so this mirrors the plans that can be
			// Atomic: Personal, Premium, and Business or higher plans (not all paid plans).
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// CORE_AUDIO - core/audio requires a paid plan for uploading audio files.
		self::CORE_AUDIO                        => array(
			self::WP_P2_PLUS_MONTHLY,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
		),
		// CORE_COVER - core/cover requires a paid plan for uploading video files.
		self::CORE_COVER                        => array(
			self::WP_P2_PLUS_MONTHLY,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_PREMIUM_PLANS,
		),
		// CORE_VIDEO - core/video requires a paid plan.
		self::CORE_VIDEO                        => array(
			self::WP_P2_PLUS_MONTHLY,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_PREMIUM_PLANS,
		),
		self::CREDIT_VOUCHERS                   => array(
			self::BUNDLE_PRO,
			self::BUNDLE_SUPER,
			self::BUNDLE_ENTERPRISE,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
		),
		self::CUSTOM_DESIGN                     => array(
			self::WPCOM_CUSTOM_DESIGN,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
		),
		self::CUSTOM_DOMAIN                     => array(
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::WOO_HOSTED_PLANS,
		),
		// Newsletter emails show the owner's mailing address and copyright name.
		self::CUSTOM_NEWSLETTER_EMAIL_FOOTER    => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_SOCIAL_PLANS,
			self::JETPACK_SOCIAL_ADVANCED_PLANS,
			self::JETPACK_SOCIAL_V1_PLANS,
			self::JETPACK_CREATOR_PLANS,
			self::JETPACK_GROWTH_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		self::DOMAIN_MAPPING                    => array(
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::WOO_HOSTED_PLANS,
		),
		self::DONATIONS                         => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_ALL_SITES,
			),
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			),
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		// ECOMMERCE_MANAGED_PLUGINS - Can install the plugin bundle that comes with eCommerce plans.
		self::ECOMMERCE_MANAGED_PLUGINS         => array(
			self::WPCOM_ECOMMERCE_PLANS,
			self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			self::WPCOM_WOOEXPRESS_PLANS,
		),
		// ECOMMERCE_MANAGED_PLUGINS_SMALL - Can install the plugin bundle that comes with eCommerce Small plans.
		self::ECOMMERCE_MANAGED_PLUGINS_SMALL   => array(
			self::WPCOM_WOOEXPRESS_SMALL_PLANS,
		),
		// ECOMMERCE_MANAGED_PLUGINS_MEDIUM - Can install the plugin bundle that comes with eCommerce Medium plans.
		self::ECOMMERCE_MANAGED_PLUGINS_MEDIUM  => array(
			self::WPCOM_ECOMMERCE_PLANS,
			self::WPCOM_WOOEXPRESS_MEDIUM_PLANS,
		),
		// ECOMMERCE_MANAGED_PLUGINS_TRIAL - Can install the plugin bundle that comes with eCommerce Trial plans.
		self::ECOMMERCE_MANAGED_PLUGINS_TRIAL   => array(
			self::WPCOM_ECOMMERCE_TRIAL_PLANS,
		),
		self::EDGE_RULES                        => array(
			self::WPCOM_PAID_BUSINESS_AND_COMMERCE_PLANS,
		),
		// EDIT_PLUGINS - Provides the edit_plugins capability on atomic sites, does nothing on simple sites.
		self::EDIT_PLUGINS                      => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// EDIT_THEMES - Provides the edit_themes capability on atomic sites, does nothing on simple sites.
		self::EDIT_THEMES                       => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// EMAIL_PROFESSIONAL - Access to Titan email hosting, often referred to as WordPress.com "Professional Email".
		self::EMAIL_PROFESSIONAL                => array(
			self::WPCOM_TITAN_MAIL_PRODUCTS,
		),
		// EMAIL_SUBSCRIPTION - Represents having at least one product providing email.
		self::EMAIL_SUBSCRIPTION                => array(
			self::WPCOM_EMAIL_PRODUCTS,
		),
		self::EMAIL_FORWARDS_EXTENDED_LIMIT     => array(
			self::BUNDLE_ENTERPRISE,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		// FIELD_FILE - Premium block/feature (jetpack/field-file) for uploading files with cloud backend.
		// See: https://github.com/Automattic/jetpack/pull/43177 / https://github.a8c.com/Automattic/wpcom/pull/179247
		self::FIELD_FILE                        => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_PLANS,
				self::WPCOM_PREMIUM_PLANS,
			),
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::FORM_CONDITIONAL_LOGIC            => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::FORM_INTEGRATIONS                 => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			),
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::FORM_WEBHOOKS                     => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::FREE_BLOG                         => array(
			self::WPCOM_ALL_SITES,
		),
		self::FULL_ACTIVITY_LOG                 => array(
			self::JETPACK_BACKUP_DAILY_PLANS,
			self::JETPACK_BACKUP_REALTIME_PLANS,
			self::JETPACK_BACKUP_T0_PLANS,
			self::JETPACK_BACKUP_T1_PLANS,
			self::JETPACK_BACKUP_T2_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::GITHUB_DEPLOYMENTS                => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		self::GLOBAL_STYLES                     => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_BLOGGER_PLANS,
		),
		self::GOOGLE_ANALYTICS                  => array(
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::WPCOM_STARTER_AND_HIGHER_PLANS,
		),
		self::GOOGLE_MY_BUSINESS                => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_SECURITY_REALTIME_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_SECURITY_T1_PLANS,
			self::JETPACK_SECURITY_T2_PLANS,
		),
		// The owner can leave WordPress.com and Jetpack branding out of newsletters.
		self::HIDE_NEWSLETTER_BRANDING          => array(
			self::WPCOM_BUSINESS_PLANS,
			self::WPCOM_ECOMMERCE_PLANS,
			self::JETPACK_GROWTH_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_CREATOR_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
			),
		),
		self::IMAGE_CDN_LIAR                    => array(
			self::JETPACK_BOOST_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::IMAGE_CDN_QUALITY                 => array(
			self::JETPACK_BOOST_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::IMAGE_SIZE_ANALYSIS               => array(
			self::JETPACK_BOOST_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::INSTALL_PLUGINS                   => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::INSTALL_PURCHASED_PLUGINS         => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_STARTER_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::INSTALL_THEMES                    => array(
			self::WPCOM_PRO_PLANS,
			self::JETPACK_ALL_SITES,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::INSTALL_WOO_ONBOARDING_PLUGINS    => array(
			self::WPCOM_ECOMMERCE_TRIAL_PLANS,
		),
		self::INSTANT_SEARCH                    => array(
			self::WPCOM_SEARCH,
			self::WPCOM_SEARCH_MONTHLY,
			self::WP_P2_PLUS_MONTHLY,
			self::JETPACK_SEARCH_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::JETPACK_DASHBOARD                 => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),

		// Allows sites to designate a contact person to look after their site after they pass away.
		self::LEGACY_CONTACT                    => array(
			self::WPCOM_HUNDRED_YEAR_BUNDLE,
		),
		self::LIST_INSTALLED_PLUGINS            => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_STARTER_PLANS,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// LIVE_SUPPORT - Monthly plans do not get live support. p7DVsv-a9N-p2.
		self::LIVE_SUPPORT                      => array(
			// Premium (Excluding Monthly).
			self::BUNDLE_PRO,
			self::VALUE_BUNDLE,
			self::VALUE_BUNDLE_2Y,
			self::VALUE_BUNDLE_3Y,
			// Pro.
			self::PRO_PLAN,
			self::PRO_PLAN_2Y,
			// Business (Excluding Monthly).
			self::BUSINESS_BUNDLE,
			self::BUSINESS_BUNDLE_2Y,
			self::BUSINESS_BUNDLE_3Y,
			// Student (yearly).
			self::STUDENT_BUNDLE,
			// Ecommerce (Excluding Monthly).
			self::ECOMMERCE_BUNDLE,
			self::ECOMMERCE_BUNDLE_2Y,
			self::ECOMMERCE_BUNDLE_3Y,
			// Woo Express (Small and Medium plans), excluding monthly.
			self::WPCOM_WOOEXPRESS_MEDIUM_BUNDLE_YEARLY,
			self::WPCOM_WOOEXPRESS_SMALL_BUNDLE_YEARLY,
		),

		// Enables a setting to lock the site content to prevent changes (incl. disabling comments site-wide).
		self::LOCKED_MODE                       => array(
			self::WPCOM_HUNDRED_YEAR_BUNDLE,
		),
		self::LOGS                              => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::MAILPOET_BUSINESS                 => array(
			self::WPCOM_BUSINESS_PLANS,
			self::WPCOM_ECOMMERCE_PLANS,
			self::WPCOM_WOOEXPRESS_PLANS,
			self::WOO_HOSTED_PLANS,
		),
		// MANAGE_PLUGINS - Atomic only feature. Can upload, install, and activate any 3rd party plugin.
		self::MANAGE_PLUGINS                    => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::MONITORING                        => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),

		// MONITOR_1_MINUTE_CHECK_INTERVAL - Jetpack Monitor checks site uptime once per minute
		self::MONITOR_1_MINUTE_CHECK_INTERVAL   => array(
			self::JETPACK_MONITOR_MONTHLY,
			self::JETPACK_MONITOR_YEARLY,
			self::A4A_JETPACK_MONITOR_MONTHLY,
			self::A4A_JETPACK_MONITOR_YEARLY,
		),
		// MONITOR_MULTIPLE_EMAIL_RECIPIENTS - Jetpack Monitor can email more than one recipient when a site goes down
		self::MONITOR_MULTIPLE_EMAIL_RECIPIENTS => array(
			self::JETPACK_MONITOR_MONTHLY,
			self::JETPACK_MONITOR_YEARLY,
			self::A4A_JETPACK_MONITOR_MONTHLY,
			self::A4A_JETPACK_MONITOR_YEARLY,
		),
		// MONITOR_SMS_NOTIFICATIONS - Jetpack Monitor can send notifications via SMS when a site goes down
		self::MONITOR_SMS_NOTIFICATIONS         => array(
			self::JETPACK_MONITOR_MONTHLY,
			self::JETPACK_MONITOR_YEARLY,
			self::A4A_JETPACK_MONITOR_MONTHLY,
			self::A4A_JETPACK_MONITOR_YEARLY,
		),
		self::MULTISTEP_FORM                    => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_PLANS,
				self::WPCOM_PREMIUM_PLANS,
			),
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::NO_ADVERTS_NO_ADVERTS_PHP         => array(
			self::NO_ADS,
			// Deliberately leaves out the Starter plan.
			self::WPCOM_BLOGGER_PLANS,
			self::WPCOM_PERSONAL_PLANS,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
		),
		// NO_NEWSLETTER_EMAIL_PROMO - Newsletter emails leave out the "Start your own newsletter" line.
		self::NO_NEWSLETTER_EMAIL_PROMO         => array(
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		// NO_WPCOM_BRANDING - Enable the ability to hide the WP.com branding in the site footer.
		self::NO_WPCOM_BRANDING                 => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::OPENTABLE                         => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_PREMIUM_PLANS,
		),
		self::PAYMENTS                          => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_PLANS,
			),
			self::WPCOM_STARTER_PLANS,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
		),
		self::PAYMENT_BUTTONS                   => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_ALL_SITES,
			),
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			),
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::PAYPAL_PAYMENT_BUTTONS            => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_ALL_SITES,
			),
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			),
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::PAYWALL_RULES                     => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),
		self::PERFORMANCE                       => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::PERFORMANCE_HISTORY               => array(
			self::JETPACK_BOOST_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
		),
		self::PODCASTING                        => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::POLLDADDY                         => array(
			self::JETPACK_BUSINESS_PLANS,
		),
		// POSTS_TO_PODCAST_TIER_{1,2,3} — generates a podcast-style episode
		// from recent posts. Monthly quotas: TIER_1 = 5, TIER_2 = 10,
		// TIER_3 = 20. Sites accumulate tiers via the _AND_HIGHER cascades;
		// the lib's quota helper takes the highest tier present.
		self::POSTS_TO_PODCAST_TIER_1           => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
		),
		self::POSTS_TO_PODCAST_TIER_2           => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
		),
		self::POSTS_TO_PODCAST_TIER_3           => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),
		// PREMIUM_CONTENT_CONTAINER - premium-content requires a paid wpcom plan.
		self::PREMIUM_CONTENT_CONTAINER         => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WP_P2_PLUS_MONTHLY,
		),
		self::PERSONAL_THEMES                   => array(
			self::WPCOM_UNLIMITED_THEMES,
			self::BUNDLE_ENTERPRISE,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
		),
		self::PREMIUM_THEMES                    => array(
			self::WPCOM_UNLIMITED_THEMES,
			self::BUNDLE_ENTERPRISE,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
		),
		self::PARTNER_THEMES                    => array(
			// We do not want all paid plans to have the feature, just Personal, Premium, and Business or higher plans.
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		self::COMMUNITY_THEMES                  => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::WOOCOMMERCE_THEMES                => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::SENSEI_THEMES                     => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		self::PRIORITY_SUPPORT                  => array(
			self::JETPACK_BACKUP_T1_PLANS,
			self::JETPACK_BACKUP_T2_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
		),
		self::PRIVATE_WHOIS                     => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
		),
		self::REAL_TIME_BACKUPS                 => array(
			self::JETPACK_BACKUP_REALTIME_PLANS,
			self::JETPACK_BACKUP_T0_PLANS,
			self::JETPACK_BACKUP_T1_PLANS,
			self::JETPACK_BACKUP_T2_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_SECURITY_REALTIME_PLANS,
			self::JETPACK_SECURITY_T0_PLANS,
			self::JETPACK_SECURITY_T1_PLANS,
			self::JETPACK_SECURITY_T2_PLANS,
			self::JETPACK_STARTER_PLANS,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		self::REAL_TIME_COLLABORATION           => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
		),

		self::RECURRING_PAYMENTS                => array(
			self::WPCOM_ALL_SITES,
			self::WPCOM_STARTER_PLANS,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),

		/*
		 * Reduced email priority when sending emails via SMTP via the Atomic platform.
		 */
		self::REDUCED_ATOMIC_EMAIL_PRIORITY     => array(
			self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			self::WPCOM_MIGRATION_TRIAL_PLANS,
			self::WPCOM_HOSTING_TRIAL_PLANS,
		),

		self::REPUBLICIZE                       => array(
			self::WPCOM_ALL_SITES,
			self::JETPACK_ALL_SITES,
		),
		self::SCAN                              => array(
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::JETPACK_SCAN_PLANS,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		/*
		 * SCAN_MANAGED - Scan results are managed internally by Atomic guild HEs and not shown in user UI.
		 * See D57207-code.
		 */
		self::SCAN_MANAGED                      => array(
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		// This governs UI access to Jetpack Scan.
		// All WoW sites should perform scans, however we don't want to expose the UI to sites on lower wpcom plans.
		// It's not completely clear how this differs from SCAN_MANAGED.
		self::SCAN_SELF_SERVE                   => array(
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::JETPACK_SCAN_PLANS,
			self::JETPACK_GOLDEN_TOKEN,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PRO_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		/*
		 * SCHEDULED_UPDATES - Allows users to schedule plugin and (eventually) theme updates for their sites.
		 *
		 * @see pcmemI-2O3-p2
		 */
		self::SCHEDULED_UPDATES                 => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		/*
		 * SECURITY_SETTINGS - Initially added to determine whether to show /settings/security.
		 * More info: https://github.com/Automattic/wp-calypso/issues/51820
		 *
		 * Active for:
		 * - Simple and Atomic sites with Business or up plan.
		 * - Jetpack sites with any plan.
		 */
		self::SECURITY_SETTINGS                 => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::SEO_ADMIN_UI                      => array(
			// For now, this is controlled via a blog sticker in Store_Product_List.
			array(
				'before' => '2004-12-12',
				self::WPCOM_ALL_SITES,
			),
		),
		self::SEO_PREVIEW_TOOLS                 => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::BUNDLE_ENTERPRISE,
			self::JETPACK_ALL_SITES,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::SEND_A_MESSAGE                    => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),

		/*
		 * SET_PRIMARY_CUSTOM_DOMAIN - Set custom domain as primary.
		 * It allows to set a custom domain of the site as primary.
		 *
		 * Active for:
		 * - Simple and Atomic sites with any standard WordPress.com plan
		 */
		self::SET_PRIMARY_CUSTOM_DOMAIN         => array(
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::WOO_HOSTED_PLANS,
			self::YOAST_PREMIUM,
		),
		// Hosting Configuration.
		self::SFTP                              => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		self::SSH                               => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::SIMPLE_PAYMENTS                   => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::JETPACK_CREATOR_PLANS,
			self::JETPACK_GROWTH_PLANS,
		),
		self::SITE_PREVIEW_LINKS                => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),

		/*
		 * SOCIAL_SHARES_1000 - This feature is linked to the ability to share upto 1000 social media shares on the Jetpack Social Plugin.
		 *
		 */
		self::SOCIAL_SHARES_1000                => array(
			self::JETPACK_ALL_SITES,
			self::BUNDLE_ENTERPRISE,
		),

		self::SOCIAL_ENHANCED_PUBLISHING        => array(
			self::JETPACK_SOCIAL_ADVANCED_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::BUNDLE_ENTERPRISE,
			self::JETPACK_SOCIAL_V1_PLANS,
			self::JETPACK_SOCIAL_PLANS,
			self::JETPACK_GROWTH_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),
		self::SOCIAL_ADMIN_UI_V2                => array(
			// For now, this is controlled via a blog sticker in Store_Product_List.
			array(
				'before' => '2004-12-12',
				self::WPCOM_ALL_SITES,
			),
		),
		self::SOCIAL_IMAGE_FOCAL_POINT          => array(
			// For now, this is controlled via a blog sticker in Store_Product_List.
			array(
				'before' => '2004-12-12',
				self::WPCOM_ALL_SITES,
			),
		),
		self::SOCIAL_IMAGE_GENERATOR            => array(
			self::JETPACK_SOCIAL_ADVANCED_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::BUNDLE_ENTERPRISE,
			self::JETPACK_SOCIAL_V1_PLANS,
			self::JETPACK_SOCIAL_PLANS,
			self::JETPACK_GROWTH_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),
		self::SOCIAL_MESSAGE_TEMPLATES          => array(
			// Gated on the paid social plans, matching SOCIAL_ENHANCED_PUBLISHING.
			self::JETPACK_SOCIAL_ADVANCED_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::BUNDLE_ENTERPRISE,
			self::JETPACK_SOCIAL_V1_PLANS,
			self::JETPACK_SOCIAL_PLANS,
			self::JETPACK_GROWTH_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),
		self::SOCIAL_IMAGE_AUTO_CONVERT         => array(
			self::WPCOM_ALL_SITES,
		),
		self::SPACE                             => array(
			self::WPCOM_ALL_SITES,
		),

		/*
		 * Products that have upgraded storage space on WordPress.com, beyond
		 * the bare minimum advertised for free sites. This list includes all
		 * WordPress.com plans and space upgrade products.
		 */
		self::SPACE_UPGRADED_STORAGE            => array(
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::BUNDLE_SUPER,
			self::BUNDLE_ENTERPRISE,
			self::WP_P2_PLUS_MONTHLY,
			self::SPACE_1GB,
			self::SPACE_3GB,
			self::SPACE_10GB,
			self::SPACE_25GB,
			self::SPACE_50GB,
			self::SPACE_100GB,
			self::SPACE_200GB,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_HOSTING_TRIAL_PLANS,
			),
		),
		self::STAGING_SITES                     => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		// Beta list for the AI tab in Jetpack Stats; VIP sites read it from /sites/%d. Only the stickers decide, no plan does.
		self::STATS_AI_TAB                      => array(
			array(
				'required_sticker'    => self::STICKER_STATS_AI_TAB_BETA,
				'sticker_not_present' => self::STICKER_STATS_AI_TAB_DISABLED,
				self::JETPACK_ALL_SITES,
				self::WPCOM_ALL_SITES,
			),
		),
		// Gives near full access to all stats features. All features except new commercial level modules like UTM and device stats.
		self::STATS_FREE                        => array(
			self::JETPACK_STATS_PLANS,
			self::JETPACK_GROWTH_PLANS,
			// Provides legacy access for free and personal sites created before 2024-01-09.
			// Can be removed once we are ready to paywall all free and/or old personal sites.
			array(
				'before' => '2024-01-09',
				self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
				self::WPCOM_ALL_SITES,
			),
		),
		// Provides limited stats for free and personal sites created before 2024-12-06.
		// Features: Posts/Locations/Emails/File downloads
		// Can be removed once we are ready to paywall all free sites.
		self::STATS_BASIC_TEMP                  => array(
			array(
				'before' => '2024-12-12',
				self::WPCOM_ALL_SITES,
			),
		),
		// Provides personal sites and higher access to all stats features except commercial level modules.
		// Features: Posts/Locations/Emails/File downloads/Referrers/Clicks
		self::STATS_PAID                        => self::STATS_PAID_PLANS,
		// Provides premium sites and higher access to all stats features.
		// Features: STATS_PAID + UTM & Devices modules
		self::STATS_COMMERCIAL                  => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_STATS_MONTHLY,
			self::JETPACK_STATS_BI_YEARLY,
			self::JETPACK_STATS_YEARLY,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_GROWTH_PLANS,
			// A4A Jetpack Stats plans
			self::A4A_JETPACK_STATS_MONTHLY,
			self::A4A_JETPACK_STATS_YEARLY,
		),
		// Sites without it get a limited Stats date window. The free Stats product doesn't grant it.
		self::STATS_FULL_HISTORY                => array(
			self::STATS_PAID_PLANS,
			array(
				// `before` includes the given time, so end a second early: midnight on the cutoff day counts as new.
				'before' => self::STATS_FREE_LIMITS_CUTOFF_DATE . ' -1 second',
				self::JETPACK_ALL_SITES,
				self::WPCOM_ALL_SITES,
			),
		),
		// UTM, devices and regions/cities for self-hosted sites registered from the cutoff on, whatever
		// their plan. Other sites keep reaching those modules through stats-paid / stats-commercial.
		self::STATS_ADVANCED_MODULES            => array(
			array(
				'after' => self::STATS_FREE_LIMITS_CUTOFF_DATE,
				self::JETPACK_ALL_SITES,
			),
		),
		self::STUDIO_SYNC                       => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_PERSONAL_AND_PREMIUM_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		self::SUBSCRIBE_FORM_RULES              => array(
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),

		// Importing subscribers to the site without limits.
		self::SUBSCRIBER_UNLIMITED_IMPORTS      => array(
			self::WP_P2_PLUS_MONTHLY,
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_SOCIAL_PLANS,
			self::JETPACK_SOCIAL_ADVANCED_PLANS,
			self::JETPACK_SOCIAL_V1_PLANS,
			self::JETPACK_CREATOR_PLANS,
			self::JETPACK_GROWTH_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
			),
			// A4A Jetpack Stats plans
			self::A4A_JETPACK_STATS_MONTHLY,
			self::A4A_JETPACK_STATS_YEARLY,
		),

		self::SUBSCRIPTION_GIFTING              => array(
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),

		// SUPPORT - Everybody needs somebody.
		self::SUPPORT                           => array(
			self::WPCOM_ALL_SITES,
			self::JETPACK_PERSONAL_AND_HIGHER,
			self::JETPACK_GOLDEN_TOKEN,
		),
		self::TITAN_MAIL_1YEAR_TRIAL            => array(
			array(
				self::WPCOM_BUSINESS_PLANS,
				self::WPCOM_ECOMMERCE_PLANS,
			),
			self::EXCLUDE_PLANS => array(
				self::BUSINESS_BUNDLE_MONTHLY,
				self::ECOMMERCE_BUNDLE_MONTHLY,
				self::A4A_WPCOM_BUSINESS_BUNDLE_MONTHLY,
				self::WPCOM_MIGRATION_TRIAL_PLANS,
				self::WPCOM_HOSTING_TRIAL_PLANS,
			),
		),
		self::UPGRADED_UPLOAD_FILETYPES         => array(
			self::SPACE_1GB,
			self::SPACE_3GB,
			self::SPACE_10GB,
			self::SPACE_25GB,
			self::SPACE_50GB,
			self::SPACE_100GB,
			self::SPACE_200GB,
			self::WPCOM_BLOGGER_AND_HIGHER_PLANS,
			self::WP_P2_PLUS_MONTHLY,
		),
		self::UPLOAD_AUDIO_FILES                => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		self::UPLOAD_PLUGINS                    => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),
		self::UPLOAD_SPACE_1GB                  => array(
			self::SPACE_1GB,
		),
		self::UPLOAD_SPACE_3GB                  => array(
			self::SPACE_3GB,
		),
		self::UPLOAD_SPACE_10GB                 => array(
			self::SPACE_10GB,
		),
		self::UPLOAD_SPACE_25GB                 => array(
			self::SPACE_25GB,
		),
		self::UPLOAD_SPACE_50GB                 => array(
			self::SPACE_50GB,
		),
		self::UPLOAD_SPACE_100GB                => array(
			self::SPACE_100GB,
		),
		self::UPLOAD_SPACE_200GB                => array(
			self::SPACE_200GB,
			array(
				'before' => LEGACY_200GB_CUTOFF_DATE,
				self::WPCOM_BUSINESS_PLANS,
				self::WPCOM_ECOMMERCE_PLANS,
			),
			array(
				'required_sticker' => 'legacy-200gb-storage',
				self::WPCOM_BUSINESS_PLANS,
				self::WPCOM_ECOMMERCE_PLANS,
			),
		),
		self::UPLOAD_SPACE_UNLIMITED            => array(
			array(
				'before' => '2019-08-01',
				self::WPCOM_BUSINESS_PLANS,
				self::WPCOM_ECOMMERCE_PLANS,
			),
		),
		self::UPLOAD_THEMES                     => array(
			self::WPCOM_PRO_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
			self::WPCOM_PERSONAL_AND_HIGHER_PLANS,
			self::WPCOM_FLEX_CACHE_SITE_FREE_PLANS,
		),

		/*
		 * UPLOAD_VIDEO_FILES - This feature is linked to the ability to upload video files to the website.
		 *
		 * Active for:
		 * - Simple and Atomic sites with Premium or up plan.
		 * - Jetpack sites with any plan.
		 */
		self::UPLOAD_VIDEO_FILES                => array(
			self::WP_P2_PLUS_MONTHLY,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),

		self::VAULTPRESS_AUTOMATED_RESTORES     => array(
			self::JETPACK_PREMIUM_PLANS,
			self::JETPACK_BUSINESS_PLANS,
		),
		self::VAULTPRESS_BACKUP_ARCHIVE         => array(
			self::JETPACK_PREMIUM_PLANS,
			self::JETPACK_BUSINESS_PLANS,
		),
		self::VAULTPRESS_BACKUPS                => array(
			self::JETPACK_PERSONAL_AND_HIGHER,
		),
		self::VAULTPRESS_SECURITY_SCANNING      => array(
			self::JETPACK_BUSINESS_PLANS,
		),
		self::VAULTPRESS_STORAGE_SPACE          => array(
			self::JETPACK_PREMIUM_PLANS,
			self::JETPACK_BUSINESS_PLANS,
		),

		/*
		 * VIDEO_HOSTING - Host video effortlessly and deliver it at high speeds to your viewers.
		 * https://jetpack.com/features/design/video-hosting/
		 *
		 * Active for:
		 * - Simple and Atomic sites with Premium or up plan.
		 * - Jetpack sites with Premium or up plan.
		 */
		self::VIDEO_HOSTING                     => array(
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PREMIUM_PLANS,
			),
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		self::VIDEOPRESS                        => array(
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_COMPLETE_PLANS,
			self::JETPACK_PRO_PLANS,
			self::JETPACK_PERSONAL_PLANS,
			self::JETPACK_PREMIUM_PLANS,
			self::JETPACK_VIDEOPRESS_PLANS,
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PREMIUM_PLANS,
			),
			// Provisioned VideoPress channels keep VideoPress on current Premium plans.
			array(
				'required_sticker' => 'videopress-channel',
				self::WPCOM_PREMIUM_PLANS,
			),
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::WPCOM_VIDEOPRESS,
			self::WPCOM_VIDEOPRESS_PRO,
			self::WP_P2_PLUS_MONTHLY,
			array(
				'before' => '2021-10-07',
				self::JETPACK_SECURITY_DAILY_PLANS,
				self::JETPACK_SECURITY_REALTIME_PLANS,
				self::JETPACK_SECURITY_T0_PLANS,
				self::JETPACK_SECURITY_T1_PLANS,
				self::JETPACK_SECURITY_T2_PLANS,
			),
		),

		/*
		 * Note: VIDEOPRESS_1TB_STORAGE and VIDEOPRESS_UNLIMITED_STORAGE are
		 * currently only checked on standalone Jetpack sites.
		 * For example, adding VIDEOPRESS_UNLIMITED_STORAGE to a WP.com plan
		 * will not provide it with unlimited VideoPress storage.
		 *
		 * All WoA VIDEOPRESS sites currently get 2TB storage on their cache
		 * site for VideoPress.
		 */
		self::VIDEOPRESS_1TB_STORAGE            => array(
			array(
				self::JETPACK_COMPLETE_PLANS,
				self::JETPACK_PRO_PLANS,
				self::JETPACK_VIDEOPRESS_PLANS,
				self::JETPACK_PREMIUM_PLANS,
				self::JETPACK_BUSINESS_PLANS,
			),
		),
		// VIDEOPRESS_VIDEO - videopress/video requires a paid plan.
		self::VIDEOPRESS_VIDEO                  => array(
			self::WP_P2_PLUS_MONTHLY,
			array(
				'before_feature_gating_2026' => true,
				self::WPCOM_PREMIUM_PLANS,
			),
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
			self::JETPACK_BUSINESS_PLANS,
			self::JETPACK_PREMIUM_PLANS,
			self::EXCLUDE_PLANS => array(
				self::WPCOM_ECOMMERCE_TRIAL_PLANS,
			),
		),
		self::VIDEOPRESS_UNLIMITED_STORAGE      => array(
			array(
				'before' => '2021-10-07',
				self::JETPACK_COMPLETE_PLANS,
				self::JETPACK_SECURITY_DAILY_PLANS,
				self::JETPACK_SECURITY_REALTIME_PLANS,
				self::JETPACK_SECURITY_T0_PLANS,
				self::JETPACK_SECURITY_T1_PLANS,
				self::JETPACK_SECURITY_T2_PLANS,
				self::JETPACK_PREMIUM_PLANS,
				self::JETPACK_BUSINESS_PLANS,
			),
		),
		self::WHATSAPP_BUTTON                   => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_ALL_SITES,
		),
		// Woo bundle pricing experiment: the sticker is required on every plan, Commerce included.
		self::WOO_BUNDLE_EXTENSIONS             => array(
			array(
				'required_sticker' => self::STICKER_WOO_BUNDLE_EXPERIMENT,
				self::WPCOM_PAID_BUSINESS_AND_COMMERCE_PLANS,
			),
		),

		/*
		 * WOOP - WooCommerce on all Plans is available to install.
		 *
		 * Active for:
		 * - Simple and Atomic sites with Business or up plan.
		 * - Not Jetpack sites
		 */
		self::WOOP                              => array(
			self::WPCOM_PRO_PLANS,
			self::WPCOM_BUSINESS_AND_HIGHER_PLANS,
		),
		self::WORDADS                           => array(
			self::JETPACK_STARTER_PLANS,
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_PREMIUM_AND_HIGHER,
			self::JETPACK_CREATOR_PLANS,
			self::JETPACK_GROWTH_PLANS,
		),

		/*
		 * WORDADS_JETPACK - `wordads-jetpack` is maintained as a legacy alias of `wordads` which was used to gate
		 * the feature in old versions of Jetpack.
		 * @see https://github.com/Automattic/jetpack/blob/c4f8fe120e1286e85f49e20e0f7fe22e44641449/projects/plugins/jetpack/class.jetpack-plan.php#L330.
		 */
		self::WORDADS_JETPACK                   => array(
			self::WPCOM_PREMIUM_AND_HIGHER_PLANS,
			self::JETPACK_PREMIUM_AND_HIGHER,
		),
	);
	/**
	 * Some A8C owned sites have additional features enabled. e.g. Jetpack SEO.
	 * This is an array of blog IDs where these features are enabled.
	 */
	public const A8C_SITES_WITH_ADDITIONAL_SEO_FEATURES = array(
		1, // https://wordpress.com/
		69197545, // br.support.wordpress.com
		69197545, // br.support.wordpress.com
		12084301, // he.support.wordpress.com
		12358344, // pt.support.wordpress.com
		20614491, // de.support.wordpress.com
		110643074, // es.support.wordpress.com
		9619154, // en.support.wordpress.com
		9620355, // fr.support.wordpress.com
		22718864, // ru.support.wordpress.com
		26068228, // ja.support.wordpress.com
		151395884, // ko.support.wordpress.com
		151398260, // sv.support.wordpress.com
		151398564, // ar.support.wordpress.com
		150300509, // it.support.wordpress.com
		150381433, // nl.support.wordpress.com
		150645278, // id.support.wordpress.com
		150881074, // tr.support.wordpress.com
		151397720, // zh-cn.support.wordpress.com
		151397956, // zh-tw.support.wordpress.com
		3584907, // en.blog.wordpress.com
		7944537, // ja.blog.wordpress.com
		11241806, // es.blog.wordpress.com
		8181651, // pt.blog.wordpress.com
		8994420, // fr.blog.wordpress.com
		66243751, // br.blog.wordpress.com
		196931530, // enwpgo.wordpress.com
		173323553, // eswpgo.wordpress.com
		173331416, // dewpgo.wordpress.com
		162814143, // frwpgo.wordpress.com
		173328699, // itwpgo.wordpress.com
		163161552, // brwpgo.wordpress.com
		53424024, // discover.wordpress.com
		489937, // dailypost.wordpress.com
		33534099,  // developer.wordpress.com
		233643880, // eswpcomdeveloper.wordpress.com
		244311505, // jawpcomdeveloper.wordpress.com
		244447807, // frwpcomdeveloper.wordpress.com
		244448116, // dewpcomdeveloper.wordpress.com
		244448279, // ptbrwpcomdeveloper.wordpress.com
		244517526, // idwpcomdeveloper.wordpress.com
		244516213, // itwpcomdeveloper.wordpress.com
		244518337, // nlwpcomdeveloper.wordpress.com
		22994, // theme.wordpress.com
		16390, // learn.wordpress.com
		54117, // automattic.wordpress.com
	);

	/**
	 * Checks whether the given feature is declared in our map.
	 *
	 * @param string $feature The feature to check.
	 *
	 * @return bool Whether the given feature exists.
	 */
	public static function feature_exists( $feature ) {
		return ! empty( self::FEATURES_MAP[ $feature ] );
	}

	/**
	 * Given a primitive type $needle, and an array $haystack, recursively
	 * search $haystack for an instance of $needle. If arrays are encountered,
	 * they will also be searched. Only strict comparisons are used.
	 *
	 * @param mixed $needle   What to look for.
	 * @param array $haystack Array of items to check, may contain other arrays.
	 *
	 * @return bool Is the needle in the haystack somewhere?
	 */
	public static function in_array_recursive( $needle, $haystack ) {
		foreach ( $haystack as $item ) {
			if ( is_array( $item ) ) {
				if ( self::in_array_recursive( $needle, $item ) ) {
					return true;
				}
			} elseif ( $item === $needle ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Given an array of $purchases and a single feature name, consult the FEATURES_MAP to determine if the feature
	 * is included in one of the $purchases.
	 *
	 * Use the function wpcom_site_has_feature( $feature ) to determine if a site has access to a certain feature.
	 *
	 * @param string    $feature       A singular feature.
	 * @param array     $purchases     A collection of purchases.
	 * @param string    $site_type     Site type to check. Can be 'wpcom' or 'jetpack'. Default empty string.
	 * @param int|null  $blog_id       The blog ID to check. Default null.
	 * @param bool|null $assume_legacy Cohort to assume instead of the site's own; null reads it from the site.
	 *
	 * @return bool Is the feature included in one of the purchases.
	 */
	public static function has_feature( $feature, $purchases, $site_type = '', $blog_id = null, $assume_legacy = null ) {
		if ( ! self::feature_exists( $feature ) ) {
			return false;
		}

		$products_map = self::FEATURES_MAP[ $feature ];

		// Automatically grant features that don't require any purchase.
		if (
			( 'wpcom' === $site_type && in_array( self::WPCOM_ALL_SITES, $products_map, true ) ) ||
			( 'jetpack' === $site_type && in_array( self::JETPACK_ALL_SITES, $products_map, true ) )
		) {
			return true;
		}

		foreach ( $purchases as $purchase ) {
			if ( self::purchase_in_products_map( $purchase, $products_map, $blog_id, $assume_legacy ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Treat free plan as a purchase so the logic for purchase_in_products_map are applied when checking for legacy features.
	 * As the free plan isn't actually a purchase, there is no subscribed_date, so we use the blog_registered_date instead.
	 *
	 * @param array  $purchases Reference to an array of purchases, this function adds a free plan to the end of the array passed in.
	 * @param string $site_type Site type to check. Can be 'wpcom' or 'jetpack'.
	 * @param string $blog_registered_date The date the blog was registered.
	 */
	public static function add_free_plan_purchase( &$purchases, $site_type, $blog_registered_date ) {
		$free_purchase_object                  = new stdClass();
		$free_purchase_object->product_slug    = "{$site_type}-all-sites";
		$free_purchase_object->subscribed_date = $blog_registered_date;

		$purchases[] = $free_purchase_object;
	}

	/**
	 * Resolve the WordPress.com blog ID to check stickers and the gating cutoff against.
	 *
	 * @param int|null $blog_id Blog ID, or null to resolve from the environment.
	 *
	 * @return int
	 */
	private static function resolve_blog_id( $blog_id = null ) {
		if ( null !== $blog_id ) {
			return (int) $blog_id;
		}

		if ( function_exists( '_wpcom_get_current_blog_id' ) ) {
			return (int) _wpcom_get_current_blog_id();
		}

		return (int) get_current_blog_id();
	}

	/**
	 * Whether a site carries a blog sticker, on Simple or in WPCOMSH.
	 *
	 * `$blog_id` is ignored on WoW, WPCOMSH reads Atomic Persistent Data, there is no way to read
	 * another site's from there. A caller that needs a specific site's stickers has to establish
	 * that it is the current site first, e.g `is_legacy_gating_site()`.
	 *
	 * @param string   $sticker Sticker slug.
	 * @param int|null $blog_id Blog ID, or null to resolve from the environment. Ignored on Atomic.
	 *
	 * @return bool
	 */
	private static function site_has_sticker( $sticker, $blog_id = null ) {
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC && function_exists( 'wpcomsh_is_site_sticker_active' ) ) {
			return (bool) wpcomsh_is_site_sticker_active( $sticker );
		}

		if ( function_exists( 'has_blog_sticker' ) ) {
			return (bool) has_blog_sticker( $sticker, self::resolve_blog_id( $blog_id ) );
		}

		return false;
	}

	/**
	 * Whether a site is still on the pre-2026 feature gating.
	 *
	 * 1. A legacy site that switches to new features is never legacy again.
	 * 2. `pre-feature-gating-2026` wins over `gating-business-q1`, because a staging site cloned
	 *    from a legacy production site could have both: the creation hook stickers every new blog,
	 *    and the staging hook then marks it as mirroring a legacy site.
	 * 3. `gating-business-q1` covers the ~2.0M sites below the cutoff that are already on the new
	 *    gating -- the Jan-Jun experiment cohort plus everything `POST /sites/new` stickered
	 *    between June and August 2026. "No sticker" is not the same as "old site".
	 * 4. Otherwise the blog ID decides.
	 *
	 * @param int $blog_id Blog ID. Required: pass the site being asked about, never a guess.
	 *
	 * @return bool
	 */
	public static function is_legacy_gating_site( $blog_id ) {
		$blog_id = (int) $blog_id;

		// On WoW the sticker checks read the current site's persistent data.
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC && $blog_id !== self::resolve_blog_id() ) {
			if ( function_exists( '_doing_it_wrong' ) ) {
				_doing_it_wrong(
					__METHOD__,
					'Atomic sites cannot resolve stickers for a site other than the current one.',
					'' // No version.
				);
			}

			return true;
		}

		if ( self::site_has_sticker( self::STICKER_FEATURE_GATING_2026, $blog_id ) ) {
			return false;
		}

		if ( self::site_has_sticker( self::STICKER_PRE_FEATURE_GATING_2026, $blog_id ) ) {
			return true;
		}

		if ( self::site_has_sticker( self::STICKER_GATING_BUSINESS_Q1, $blog_id ) ) {
			return false;
		}

		return $blog_id < self::FEATURE_GATING_2026_CUTOFF_BLOG_ID;
	}

	/**
	 * Every blog sticker the products map gates on, in a stable order.
	 *
	 * @return string[]
	 */
	private static function get_map_sticker_slugs() {
		static $slugs = null;

		if ( null !== $slugs ) {
			return $slugs;
		}

		$found = array();
		$walk  = static function ( $node ) use ( &$walk, &$found ) {
			foreach ( $node as $key => $value ) {
				if ( 'required_sticker' === $key || 'sticker_not_present' === $key ) {
					foreach ( (array) $value as $slug ) {
						$found[ $slug ] = true;
					}
				} elseif ( is_array( $value ) ) {
					$walk( $value );
				}
			}
		};
		$walk( self::FEATURES_MAP );

		$slugs = array_keys( $found );
		sort( $slugs );

		return $slugs;
	}

	/**
	 * Features whose grant depends on which side of the 2026 flip a site is on.
	 *
	 * These are the only features a plan change can take away from a site still on the pre-2026
	 * gating, so a caller comparing before and after only has to evaluate these. Derived from the map
	 * so a new `before_feature_gating_2026` branch is covered without an edit here.
	 *
	 * @return string[]
	 */
	public static function get_cohort_sensitive_features() {
		static $features = null;

		if ( null !== $features ) {
			return $features;
		}

		$features = array();

		foreach ( self::FEATURES_MAP as $feature => $products_map ) {
			foreach ( $products_map as $branch ) {
				if ( is_array( $branch ) && isset( $branch['before_feature_gating_2026'] ) ) {
					$features[] = $feature;
					continue 2;
				}
			}
		}

		return $features;
	}

	/**
	 * A cache-key fragment covering every per-site input the products map consults.
	 *
	 * Feature resolution for a given product is not the same for every site, so anything caching it
	 * outside a per-site key has to vary on this. The inputs are: before_feature_gating_2026 and
	 * required_sticker / sticker_not_present.
	 *
	 * @param int $blog_id Blog ID to describe.
	 *
	 * @return string
	 */
	public static function get_site_gating_cache_suffix( $blog_id ) {
		$suffix = self::is_legacy_gating_site( $blog_id ) ? '_pre_gating_2026' : '_gating_2026';

		foreach ( self::get_map_sticker_slugs() as $slug ) {
			if ( self::site_has_sticker( $slug, $blog_id ) ) {
				$suffix .= '_' . $slug;
			}
		}

		return $suffix;
	}

	/**
	 * The products definition array ($products_map) may contain 1st-level sub-arrays with 'before' and/or 'after' keys
	 * used to restrict access to a feature based on when the purchase was made. If the $purchase is included in
	 * $products_map, and it was purchased within the defined date range (if a date range is defined), return true.
	 *
	 * Additionally, the 1st level of the array may contain the key 'excluded_plans' which is an array of plans that
	 * should be excluded from the feature. This is useful for when there are very specific exceptions that would
	 * otherwise require a lot of configuration to be added. If a plan is excluded, no further checks will be done.
	 *
	 * @param object    $purchase A single purchase.
	 * @param array     $products_map A feature map definition array.
	 * @param int|null  $blog_id The blog ID to check. Default null.
	 * @param bool|null $assume_legacy Cohort to assume instead of the site's own; null reads it from the site.
	 *
	 * @return bool If the purchase is included in $products_map and meets any purchase date-range rules.
	 */
	public static function purchase_in_products_map( $purchase, $products_map, $blog_id = null, $assume_legacy = null ) {

		// First check if the current purchase is excluded in the product definition.
		if ( isset( $products_map[ self::EXCLUDE_PLANS ] ) ) {
			$excluded_plans = $products_map[ self::EXCLUDE_PLANS ] ?? array();
			if ( ! empty( $excluded_plans ) && self::in_array_recursive( $purchase->product_slug, array( $excluded_plans ) ) ) {
				return false;
			}
			unset( $products_map[ self::EXCLUDE_PLANS ] );
		}

		// Loop through the first level of the $products_map array to identify potential legacy feature date ranges.
		foreach ( $products_map as $product_definition ) {

			if ( ! empty( $product_definition['product_type'] ) ) {
				if ( ! empty( $purchase->product_type ) && in_array( $purchase->product_type, $product_definition['product_type'], true ) ) {
					return true;
				}
				continue;
			}

			$purchase_eligible_by_date    = false;
			$purchase_eligible_by_sticker = false;

			// Check if sticker requirement exists.
			$required_sticker = $product_definition['required_sticker'] ?? null;
			if ( $required_sticker ) {
				$purchase_eligible_by_sticker = self::site_has_sticker( $required_sticker, $blog_id );
				// Remove the sticker key so $product_definition is clean for in_array_recursive search.
				unset( $product_definition['required_sticker'] );
			} else {
				$purchase_eligible_by_sticker = true; // No sticker requirement, so eligible by default.
			}

			// Check if sticker_not_present requirement exists (feature only available when sticker is NOT present).
			$sticker_not_present = $product_definition['sticker_not_present'] ?? null;
			if ( $sticker_not_present ) {
				$has_sticker = self::site_has_sticker( $sticker_not_present, $blog_id );
				// Only eligible if the sticker is NOT present.
				$purchase_eligible_by_sticker = $purchase_eligible_by_sticker && ! $has_sticker;
				// Remove the sticker key so $product_definition is clean for in_array_recursive search.
				unset( $product_definition['sticker_not_present'] );
			}

			// Check if the site has legacy/current features, previously use gating-business-q1 sticker
			if ( isset( $product_definition['before_feature_gating_2026'] ) ) {
				$purchase_eligible_by_sticker = $purchase_eligible_by_sticker
					&& (bool) $product_definition['before_feature_gating_2026'] === (
						null === $assume_legacy
							? self::is_legacy_gating_site( self::resolve_blog_id( $blog_id ) )
							: (bool) $assume_legacy
					);
				// Remove the key so $product_definition is clean for in_array_recursive search.
				unset( $product_definition['before_feature_gating_2026'] );
			}

			// If 'before' & 'after' are empty, this is not a legacy feature.
			if ( empty( $product_definition['before'] ) && empty( $product_definition['after'] ) ) {
				$purchase_eligible_by_date = true;
			} else {
				// If the date key is defined, set its variable to its Unix timestamp, else set invalid or undefined dates to false.
				$before          = isset( $product_definition['before'] ) ? strtotime( $product_definition['before'] ) : false;
				$after           = isset( $product_definition['after'] ) ? strtotime( $product_definition['after'] ) : false;
				$subscribed_date = isset( $purchase->subscribed_date ) ? strtotime( $purchase->subscribed_date ) : false;

				// Remove the date keys so $product_definition is clean for in_array_recursive search.
				unset( $product_definition['before'], $product_definition['after'] );

				// If 'before' or 'after', & the subscribed_date are valid, check if the legacy feature is available.
				if ( ( false !== $before || false !== $after ) && false !== $subscribed_date ) {
					if ( false !== $before && false !== $after ) {
						if (
							$subscribed_date >= $after &&
							$subscribed_date <= $before ) {
							$purchase_eligible_by_date = true;
						}
					} elseif ( false !== $before ) {
						if ( $subscribed_date <= $before ) {
							$purchase_eligible_by_date = true;
						}
					} elseif ( false !== $after ) {
						if ( $subscribed_date >= $after ) {
							$purchase_eligible_by_date = true;
						}
					}
				}
			}

			// If the date range and sticker requirements are cleared, check if the purchase is included in the $product_definition.
			if ( $purchase_eligible_by_date && $purchase_eligible_by_sticker ) {
				if ( self::in_array_recursive( $purchase->product_slug ?? null, array( $product_definition ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Return a list of all possible feature slugs.
	 *
	 * @return array An array of strings like 'premium-themes', one for each possible feature slug.
	 */
	public static function get_feature_slugs() {
		return array_keys( self::FEATURES_MAP );
	}
}
