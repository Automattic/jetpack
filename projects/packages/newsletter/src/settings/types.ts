/**
 * Type definitions for newsletter settings
 */

import type { SubscribeFormRules } from './sections/placement-rules';

/**
 * Where replies to newsletter emails go. `custom` needs an address WordPress.com has confirmed.
 */
export type ReplyToOption = 'comment' | 'author' | 'no-reply' | 'custom';

/**
 * State of the custom reply-to address, from `/wpcom/v2/newsletter/reply-to`.
 */
export interface ReplyToStatus {
	reply_to: ReplyToOption;
	/** The address WordPress.com confirmed, or an empty string. */
	email: string;
	/** The address the site stores, which can differ from `email` if WordPress.com's write-back failed. */
	site_email?: string;
	pending: null | {
		email: string;
		expires_at: string;
		resend_available_at: string | null;
	};
	nudge: null | 'domain' | 'mailbox';
	/** The registered domain a `mailbox` nudge refers to. */
	nudge_domain?: string | null;
}

/**
 * Type definitions for newsletter settings data from the API
 */
export interface NewsletterSettings {
	jetpack_paywall_rules?: PaywallState;
	subscriptions: boolean;
	comments?: boolean;
	enable_verbum_commenting?: boolean;
	stb_enabled: boolean;
	stc_enabled: boolean;
	jetpack_verbum_subscription_modal?: boolean;
	sm_enabled: boolean;
	jetpack_subscribe_overlay_enabled: boolean;
	/** Missing when the Jetpack plugin is too old to know the rules. */
	jetpack_subscribe_overlay_rules?: SubscribeFormRules;
	jetpack_subscribe_modal_rules?: SubscribeFormRules;
	jetpack_subscribe_floating_button_enabled: boolean;
	/** Missing when the Jetpack plugin is too old to know the rules. */
	jetpack_subscribe_floating_button_rules?: SubscribeFormRules;
	jetpack_subscriptions_subscribe_post_end_enabled: boolean;
	jetpack_subscriptions_login_navigation_enabled: boolean;
	jetpack_subscriptions_subscribe_navigation_enabled: boolean;
	wpcom_featured_image_in_email: boolean;
	wpcom_subscription_emails_use_excerpt: string;
	wpcom_subscription_emails_only_track_if_allowed: boolean;
	jetpack_gravatar_in_email: boolean;
	jetpack_author_in_email: boolean;
	jetpack_post_date_in_email: boolean;
	jetpack_subscriptions_reply_to: ReplyToOption;
	jetpack_subscriptions_from_name: string;
	jetpack_subscriptions_mailing_address?: string;
	jetpack_subscriptions_copyright?: string;
	jetpack_subscriptions_hide_branding?: boolean;
	wpcom_newsletter_send_default: boolean;
	wpcom_newsletter_categories_enabled: boolean;
	wpcom_newsletter_categories: string[];
	subscription_options?: {
		invitation: string;
		welcome: string;
		comment_follow: string;
		subscribe_modal_heading: string;
	};
	newsletter_has_active_plan: boolean;
	/** WordPress.com Simple only — mirrors the `wpcom_hide_action_bar` blog option. */
	wpcom_hide_action_bar?: boolean;
	/** Missing when the settings endpoint is too old to know it, which means on. */
	show_share_invite?: boolean;
	[ key: string ]: unknown;
}

/**
 * Newsletter-specific data added to JetpackScriptData via the jetpack_admin_js_script_data filter.
 * Common data like admin_url, rest_nonce, title, is_wpcom_platform, and
 * user.current_user.display_name are provided by Script_Data defaults.
 */
export interface NewsletterScriptData {
	paywallRules?: Omit< PaywallOptions, 'hasActivePlan' >;
	isBlockTheme: boolean;
	themeStylesheet: string;
	email: string;
	gravatar: string;
	dateExample: string;
	subscriberManagementUrl: string;
	subscriberManagementEnabled: boolean;
	overviewEnabled: boolean;
	customReplyToEnabled?: boolean;
	/** The site's stored confirmed reply-to address, used until the status loads. */
	replyToEmail?: string;
	/** The `newsletter-form-rules` feature flag, which shows the "Edit rules" links. */
	formRulesEnabled?: boolean;
	/** Whether the plan lets the site put its own address and copyright name in the email footer. */
	customEmailFooterSupported?: boolean;
	/** Whether the plan lets the site remove WordPress.com and Jetpack branding. */
	hideBrandingSupported?: boolean;
	/** Whether to show the "Show who shared a post" toggle: WordPress.com sites with the feature flag on. */
	shareInviteEnabled?: boolean;
	isSubscriptionSiteEditSupported: boolean;
	setupPaymentPlansUrl: string;
	/** Null when this site has no email design screen to link to. */
	emailDesignUrl?: string | null;
	isSitePublic: boolean;
	/** Whether the plan lets the site edit the form rules; missing when the Jetpack plugin is too old. */
	subscribeFormRulesSupported?: boolean;
	tracksUserData?:
		| {
				userid: number;
				username: string;
		  }
		| false;
}

/**
 * Type definition for WordPress category
 */
export interface WordPressCategory {
	id: string;
	name: string;
}

export type PaywallOptions = {
	hasActivePlan: boolean;
	canEdit: boolean;
	tiers: { id: number; name: string }[];
};
export type PaywallFilter = { mode: 'include' | 'exclude'; terms: number[] } | null;
export type PaywallRule = {
	id: string;
	name: string;
	post_type: 'post';
	categories: PaywallFilter;
	tags: PaywallFilter;
	access: 'subscribers' | 'paid_subscribers';
	tier_id: number;
};
export type PaywallState = {
	revision: string;
	rules: PaywallRule[];
	conflicts: [ number, number ][];
};
