/**
 * Type definitions for newsletter settings
 */

/**
 * Type definitions for newsletter settings data from the API
 */
export interface NewsletterSettings {
	subscriptions: boolean;
	comments?: boolean;
	enable_verbum_commenting?: boolean;
	stb_enabled: boolean;
	stc_enabled: boolean;
	jetpack_verbum_subscription_modal?: boolean;
	sm_enabled: boolean;
	jetpack_subscribe_overlay_enabled: boolean;
	jetpack_subscribe_floating_button_enabled: boolean;
	jetpack_subscriptions_subscribe_post_end_enabled: boolean;
	jetpack_subscriptions_login_navigation_enabled: boolean;
	jetpack_subscriptions_subscribe_navigation_enabled: boolean;
	wpcom_featured_image_in_email: boolean;
	wpcom_subscription_emails_use_excerpt: string;
	jetpack_gravatar_in_email: boolean;
	jetpack_author_in_email: boolean;
	jetpack_post_date_in_email: boolean;
	jetpack_subscriptions_reply_to: 'comment' | 'author' | 'no-reply';
	jetpack_subscriptions_from_name: string;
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
	[ key: string ]: unknown;
}

/**
 * Newsletter-specific data added to JetpackScriptData via the jetpack_admin_js_script_data filter.
 * Common data like admin_url, rest_nonce, title, is_wpcom_platform, and
 * user.current_user.display_name are provided by Script_Data defaults.
 */
export interface NewsletterScriptData {
	isBlockTheme: boolean;
	themeStylesheet: string;
	email: string;
	gravatar: string;
	dateExample: string;
	subscriberManagementUrl: string;
	subscriberManagementEnabled: boolean;
	overviewEnabled: boolean;
	isSubscriptionSiteEditSupported: boolean;
	setupPaymentPlansUrl: string;
	/** Null when this site has no email design screen to link to. */
	emailDesignUrl?: string | null;
	isSitePublic: boolean;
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
