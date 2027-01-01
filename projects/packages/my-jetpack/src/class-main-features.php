<?php
/**
 * Static catalog of the main Jetpack features.
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Plugins_Installer;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;

/**
 * Describes the main Jetpack features: their copy, links and how a site owner gets each one.
 *
 * The descriptive fields may later come from a WordPress.com endpoint; what a feature is
 * delivered by stays local, since only the site knows what is installed on it.
 */
class Main_Features {

	/**
	 * A plugin is not on the site at all.
	 */
	const PLUGIN_NOT_INSTALLED = 'not-installed';

	/**
	 * A plugin is installed and switched off.
	 */
	const PLUGIN_INACTIVE = 'inactive';

	/**
	 * A plugin is installed and running.
	 */
	const PLUGIN_ACTIVE = 'active';

	/**
	 * The current user may install plugins here.
	 */
	const INSTALLS_ALLOWED = 'allowed';

	/**
	 * Nobody may install plugins here: file changes are turned off for the whole site.
	 */
	const INSTALLS_DISABLED = 'disabled';

	/**
	 * Others may install plugins here, but not the current user.
	 */
	const INSTALLS_NOT_PERMITTED = 'not_permitted';

	/**
	 * First My Jetpack release with offline Features enabled by default.
	 *
	 * @since 6.14.0
	 * @since 6.15.0 Raised to the first default-on release.
	 */
	const MINIMUM_OFFLINE_FEATURES_VERSION = '6.15.0';

	/**
	 * The Jetpack module behind the SEO card. Must match `Initializer::DASHBOARD_MODULE` in the SEO package.
	 */
	const SEO_MODULE = 'seo-dashboard';

	/**
	 * The modules the SEO card switches together. Must match `Initializer::SEO_MODULES` in the SEO package.
	 */
	const SEO_CARD_MODULES = array( 'seo-tools', 'sitemaps', 'canonical-urls', 'verification-tools' );

	/**
	 * The bundles the Features tab offers as filter pills. Must match `GROUPS` in use-feature-filter.ts.
	 */
	private const FILTER_GROUPS = array( 'security', 'growth' );

	/**
	 * The catalog fields `jetpack_my_jetpack_feature_definitions` may change, and the type each must keep.
	 */
	private const HOST_FIELDS = array(
		'description'               => 'string',
		'long_description'          => 'string',
		'included_long_description' => 'string',
		'free_highlights'           => 'list',
		'paid_highlights'           => 'list',
		'included_highlights'       => 'list',
		'paid_feature'              => 'string',
	);

	/**
	 * Whether module metadata proves it can run without either connection.
	 *
	 * @since 6.10.0
	 * @param string $slug Module slug.
	 * @return bool
	 */
	public static function module_works_locally( $slug ) {
		// Standalone module callbacks can ignore connection filters; missing metadata cannot prove local operation.
		$details = ( new \Automattic\Jetpack\Modules() )->get( $slug );
		return $details && ! $details['requires_connection'] && ! $details['requires_user_connection'];
	}

	/**
	 * The static feature catalog.
	 *
	 * Keyed by feature slug. `delivery` says what switches the feature: Protect ships inside
	 * Jetpack too, but its switch is its own plugin, so it sets `jetpack` false and names
	 * only that. `needs_account` repeats the feature module's "Requires User Connection" header.
	 * `offline_long_description` replaces `long_description` in offline Features, and `included_long_description` does for sites that pay.
	 *
	 * @since 6.22.0 Applies the `jetpack_my_jetpack_feature_definitions` filter.
	 *
	 * @return array<string, array<string, mixed>> Feature definitions keyed by feature slug.
	 */
	public static function get_feature_definitions() {
		// Built once per locale: the REST route asks for it on every `rest_api_init` to
		// bound its plugin argument, and rebuilding a hundred translated strings for that
		// is a cost every request to the site pays, not just this page.
		static $definitions = array();

		$locale = get_user_locale();

		if ( isset( $definitions[ $locale ] ) ) {
			return self::apply_host_changes( $definitions[ $locale ] );
		}

		$definitions[ $locale ] = array(
			'activity-log'      => array(
				'docs_url'            => 'https://jetpack.com/support/activity-log/',
				'name'                => __( 'Activity Log', 'jetpack-my-jetpack' ),
				'description'         => __( 'See what changed on your site, when it happened, and who did it.', 'jetpack-my-jetpack' ),
				'long_description'    => __( 'When something breaks, see exactly what changed and who changed it, from published posts to plugin updates and logins. Every connected site gets its 20 most recent events for free.', 'jetpack-my-jetpack' ),
				'icon'                => 'list',
				// The page a feature opens; `off_pages` lists its others. Each shows the turned-off card while the feature is off.
				'admin_page'          => 'jetpack-activity-log',
				'module'              => 'activity-log',
				'needs_account'       => true,
				'free_highlights'     => array(
					__( 'Your 20 most recent events', 'jetpack-my-jetpack' ),
					__( 'Who changed what, from posts to plugin updates and logins', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'     => array(
					self::get_activity_log_history_line(),
					__( 'Filter events by activity type and date range', 'jetpack-my-jetpack' ),
				),
				// Free and paid lines that state a tier's limit don't read as one list, so sites that pay get their own.
				'included_highlights' => array(
					__( 'Who changed what, from posts to plugin updates and logins', 'jetpack-my-jetpack' ),
					__( 'Filter events by activity type and date range', 'jetpack-my-jetpack' ),
				),
				'delivery'            => array(
					'jetpack' => true,
					'plugin'  => '',
					'free'    => true,
				),
				'plans'               => array( 'backup', 'security', 'pro', 'complete' ),
				// The WordPress.com site feature the Activity Log package gates its paid history on.
				'paid_feature'        => 'full-activity-log',
			),
			'anti-spam'         => array(
				'docs_url'            => 'https://akismet.com/support/',
				'name'                => __( 'Akismet Anti-spam', 'jetpack-my-jetpack' ),
				'description'         => __( 'Stop comment and form spam without making visitors solve CAPTCHAs.', 'jetpack-my-jetpack' ),
				'long_description'    => __( 'Akismet filters spam out of your comments and form submissions in the background, so you stop moderating junk and visitors never have to prove they are human. When it gets one wrong, mark it and Akismet learns from your correction.', 'jetpack-my-jetpack' ),
				'icon'                => 'comment',
				'product'             => 'anti-spam',
				'interstitial'        => '/add-akismet',
				'free_highlights'     => array(
					__( 'Comment and form spam filtering', 'jetpack-my-jetpack' ),
					__( 'No CAPTCHAs for your visitors', 'jetpack-my-jetpack' ),
					__( 'For personal, non-commercial sites', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'     => array(
					__( 'Use it on business and commercial sites', 'jetpack-my-jetpack' ),
					__( 'Advanced stats and diagnostics for your spam activity', 'jetpack-my-jetpack' ),
					__( 'Email support', 'jetpack-my-jetpack' ),
				),
				'included_highlights' => array(
					__( 'Comment and form spam filtering', 'jetpack-my-jetpack' ),
					__( 'No CAPTCHAs for your visitors', 'jetpack-my-jetpack' ),
					__( 'Use it on business and commercial sites', 'jetpack-my-jetpack' ),
					__( 'Advanced stats and diagnostics for your spam activity', 'jetpack-my-jetpack' ),
					__( 'Email support', 'jetpack-my-jetpack' ),
				),
				'delivery'            => array(
					'jetpack'     => false,
					'plugin'      => 'akismet',
					'plugin_name' => __( 'Akismet Anti-spam', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/akismet/',
					'free'        => true,
				),
				'plans'               => array( 'security', 'pro', 'complete' ),
				'paid_product'        => __( 'Jetpack Akismet Anti-spam', 'jetpack-my-jetpack' ),
			),
			'backup'            => array(
				'docs_url'         => 'https://jetpack.com/support/backup/',
				'name'             => __( 'VaultPress Backup', 'jetpack-my-jetpack' ),
				'description'      => __( 'Get your site back online in one click if anything goes wrong.', 'jetpack-my-jetpack' ),
				'long_description' => self::get_backup_long_description(),
				'icon'             => 'backup',
				'product'          => 'backup',
				// The plan decides it, whichever plugin delivers it, so its card has no switch.
				'plan_driven'      => true,
				'needs_account'    => true,
				'interstitial'     => '/add-backup',
				'setup_note'       => __( 'Backups start once you add a paid plan.', 'jetpack-my-jetpack' ),
				'paid_highlights'  => array(
					self::get_backup_realtime_line(),
					__( 'One-click restores, even from the Jetpack mobile app', 'jetpack-my-jetpack' ),
					__( 'Move your site to any host without a developer', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack'     => true,
					'plugin'      => 'jetpack-backup',
					'plugin_name' => __( 'Jetpack VaultPress Backup', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-backup/',
					'free'        => false,
				),
				'plans'            => array( 'security', 'pro', 'complete' ),
				'paid_product'     => __( 'Jetpack VaultPress Backup', 'jetpack-my-jetpack' ),
			),
			'blaze'             => array(
				'docs_url'         => 'https://jetpack.com/support/blaze/',
				'name'             => __( 'Blaze Ads', 'jetpack-my-jetpack' ),
				'description'      => __( 'Put your best posts in front of new readers on WordPress.com and Tumblr.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Turn a post or page into an ad shown across Tumblr and WordPress.com, aimed at the locations, languages and interests you choose.', 'jetpack-my-jetpack' ),
				'icon'             => 'megaphone',
				'admin_page'       => 'advertising',
				'module'           => 'blaze',
				// No plan sells Blaze, so it says how campaigns are paid for instead.
				'pricing_notes'    => array(
					__( 'No subscription required', 'jetpack-my-jetpack' ),
					__( 'Set a budget for each campaign', 'jetpack-my-jetpack' ),
					__( 'Pay only for the ad views you get', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack'     => true,
					'plugin'      => 'blaze-ads',
					'plugin_name' => __( 'Blaze Ads', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/blaze-ads/',
					'free'        => false,
				),
			),
			'boost'             => array(
				'docs_url'         => 'https://jetpack.com/support/jetpack-boost/',
				'name'             => __( 'Boost', 'jetpack-my-jetpack' ),
				'description'      => __( 'Make your site load faster in a few clicks, no developer required.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Your pages reach visitors sooner: Boost caches them, defers non-essential JavaScript and serves resized images from a worldwide network. Mobile and desktop performance scores show you the impact of each change.', 'jetpack-my-jetpack' ),
				'icon'             => 'trending-up',
				'product'          => 'boost',
				'essential'        => true,
				'interstitial'     => '/add-boost',
				'free_highlights'  => array(
					__( 'Page caching and deferred JavaScript', 'jetpack-my-jetpack' ),
					__( 'Resized images from a worldwide image CDN', 'jetpack-my-jetpack' ),
					__( 'Mobile and desktop performance scores', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'  => array(
					__( 'Critical CSS that updates automatically as your site changes', 'jetpack-my-jetpack' ),
					__( 'Performance history for mobile and desktop, including Core Web Vitals', 'jetpack-my-jetpack' ),
					__( 'Control over the quality and size of images from the image CDN', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack'     => false,
					'plugin'      => 'jetpack-boost',
					'plugin_name' => __( 'Jetpack Boost', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-boost/',
					'free'        => true,
				),
				'plans'            => array( 'pro', 'complete' ),
				'paid_product'     => __( 'Jetpack Boost', 'jetpack-my-jetpack' ),
			),
			'crm'               => array(
				'docs_url'         => 'https://kb.jetpackcrm.com/article-categories/getting-started/',
				'name'             => __( 'Jetpack CRM', 'jetpack-my-jetpack' ),
				'description'      => __( 'Keep every lead and customer in one place, right inside WordPress.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Track leads, send quotes and invoices, and see each customer’s full history from your dashboard. Because it runs on your own site, your customer data stays yours.', 'jetpack-my-jetpack' ),
				'icon'             => 'people',
				'product'          => 'crm',
				'interstitial'     => '/add-crm',
				'free_highlights'  => array(
					__( 'Leads, contacts and each customer’s history', 'jetpack-my-jetpack' ),
					__( 'Quotes and invoices', 'jetpack-my-jetpack' ),
					__( 'Customer data that stays on your site', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'  => array(
					__( 'A sales dashboard, sales funnels and automations to follow up on leads', 'jetpack-my-jetpack' ),
					__( 'Take payments through Stripe and PayPal', 'jetpack-my-jetpack' ),
					__( 'Sync contacts from Gravity Forms, Contact Form 7 and Mailchimp', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack'     => false,
					'plugin'      => 'zero-bs-crm',
					'plugin_name' => __( 'Jetpack CRM', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/zero-bs-crm/',
					'free'        => true,
				),
				'plans'            => array( 'pro', 'complete' ),
				'paid_product'     => __( 'Jetpack CRM Entrepreneur', 'jetpack-my-jetpack' ),
			),
			'jetpack-ai'        => array(
				'docs_url'            => 'https://jetpack.com/support/create-better-content-with-jetpack-ai/',
				'name'                => __( 'Jetpack AI', 'jetpack-my-jetpack' ),
				'description'         => self::get_ai_description(),
				'long_description'    => self::get_ai_long_description(),
				'icon'                => 'star',
				'product'             => 'jetpack-ai',
				'off_pages'           => array( 'jetpack-ai' ),
				'needs_account'       => true,
				'interstitial'        => '/add-jetpack-ai',
				'free_highlights'     => array(
					/* translators: %d is the number of free requests, such as 20. */
					sprintf( _n( '%d request to try it out', '%d requests to try it out', Products\Jetpack_Ai::FREE_REQUESTS, 'jetpack-my-jetpack' ), Products\Jetpack_Ai::FREE_REQUESTS ),
					__( 'Generate, rewrite and translate in the editor', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'     => array(
					/* translators: %d is the number of free requests, such as 20. */
					sprintf( _n( 'Keep creating after your %d free request runs out', 'Keep creating after your %d free requests run out', Products\Jetpack_Ai::FREE_REQUESTS, 'jetpack-my-jetpack' ), Products\Jetpack_Ai::FREE_REQUESTS ),
					__( 'Generate a logo for your site', 'jetpack-my-jetpack' ),
					__( 'Priority support', 'jetpack-my-jetpack' ),
				),
				'included_highlights' => array(
					__( 'Generate, rewrite and translate in the editor', 'jetpack-my-jetpack' ),
					__( 'Generate a logo for your site', 'jetpack-my-jetpack' ),
					__( 'Priority support', 'jetpack-my-jetpack' ),
				),
				'delivery'            => array(
					'jetpack' => true,
					'plugin'  => '',
					'free'    => true,
				),
				'plans'               => array( 'pro', 'complete' ),
				'paid_product'        => __( 'Jetpack AI', 'jetpack-my-jetpack' ),
			),
			'jetpack-forms'     => array(
				'docs_url'                  => 'https://jetpack.com/support/jetpack-blocks/contact-form/',
				'name'                      => __( 'Forms', 'jetpack-my-jetpack' ),
				'description'               => __( 'From quick contact forms to multistep surveys, everything you need is included.', 'jetpack-my-jetpack' ),
				'long_description'          => __( 'Break long forms into steps with a progress bar, and get every response by email and in your dashboard, with no limit on responses. Upgrade to add secure file uploads that keep harmful files off your server.', 'jetpack-my-jetpack' ),
				'included_long_description' => __( 'Break long forms into steps with a progress bar, and get every response by email and in your dashboard, with no limit on responses. Visitors can upload files securely, and harmful files stay off your server.', 'jetpack-my-jetpack' ),
				'offline_long_description'  => __( 'Break long forms into steps with a progress bar, and get every response by email and in your dashboard, with no limit on responses. File uploads, AI, Google Sheets and push notifications need a WordPress.com connection.', 'jetpack-my-jetpack' ),
				'icon'                      => 'list-bullets',
				'product'                   => 'jetpack-forms',
				'off_pages'                 => array( 'jetpack-forms-responses-wp-admin', 'jetpack-forms-admin' ),
				'essential'                 => true,
				'free_highlights'           => array(
					__( 'Unlimited responses, by email and in your dashboard', 'jetpack-my-jetpack' ),
					__( 'Multi-step forms with a progress bar', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'           => array(
					__( 'Secure file uploads that keep harmful files off your server', 'jetpack-my-jetpack' ),
					__( 'Visitors’ files stay private, visible only to you and your editors', 'jetpack-my-jetpack' ),
					__( 'Up to 10 files per field, 20 MB each', 'jetpack-my-jetpack' ),
				),
				'delivery'                  => array(
					'jetpack' => true,
					'plugin'  => '',
					'free'    => true,
				),
				'plans'                     => array( 'pro', 'complete' ),
				// The WordPress.com site feature that gates the file upload field.
				'paid_feature'              => 'field-file',
			),
			'monetize'          => array(
				'docs_url'         => 'https://jetpack.com/support/features-earn/',
				'name'             => __( 'Monetize', 'jetpack-my-jetpack' ),
				'description'      => __( 'Earn from your site with paid subscriptions, donations, and ads.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Sell paid subscriptions, take donations and one-time payments through Stripe, and manage your plans and paying subscribers in one place. Turn on ads to earn from your traffic too.', 'jetpack-my-jetpack' ),
				'icon'             => 'currency-dollar',
				'admin_page'       => 'jetpack-monetize',
				'module'           => 'monetize',
				'free_highlights'  => array(
					__( 'Payment plans for paid content and newsletters', 'jetpack-my-jetpack' ),
					__( 'Donations and one-time payments', 'jetpack-my-jetpack' ),
					__( 'A list of your paying subscribers', 'jetpack-my-jetpack' ),
				),
				// No fee lines: the fee depends on the plan, and only the Monetize page can ask WordPress.com for the site's.
				'paid_highlights'  => array(
					__( 'Lower fees on payments', 'jetpack-my-jetpack' ),
					__( 'Earn from ads shown on your site', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					// The module is on offer only while the Monetize dashboard's flag is on, and never on Simple, where jetpack-mu-wpcom loads the page.
					'jetpack' => ! ( new Host() )->is_wpcom_simple() && in_array( 'monetize', (array) ( new \Automattic\Jetpack\Modules() )->get_available(), true ),
					'plugin'  => '',
					'free'    => true,
				),
				'plans'            => array( 'pro', 'complete' ),
				'also_included_in' => array( 'creator', 'growth' ),
			),
			'newsletter'        => array(
				'docs_url'            => 'https://jetpack.com/support/newsletter/',
				'name'                => __( 'Newsletter', 'jetpack-my-jetpack' ),
				'description'         => __( 'Build your subscriber list and email your newsletter automatically.', 'jetpack-my-jetpack' ),
				'long_description'    => __( 'Every post you publish goes out by email, with no cap on subscribers or sends. New readers find you through the WordPress.com Reader, and when you’re ready, you can charge for your newsletter.', 'jetpack-my-jetpack' ),
				'icon'                => 'envelope',
				'product'             => 'newsletter',
				'module'              => 'subscriptions',
				'off_pages'           => array( 'jetpack-newsletter' ),
				'needs_account'       => true,
				'free_highlights'     => array(
					__( 'No limit on subscribers or email sends', 'jetpack-my-jetpack' ),
					__( 'Import up to 100 subscribers', 'jetpack-my-jetpack' ),
					__( 'Subscribe forms and pop-ups to collect subscribers on your site', 'jetpack-my-jetpack' ),
					__( 'New subscribers from the WordPress.com Reader', 'jetpack-my-jetpack' ),
					/* translators: %d is the percentage fee, such as 10. */
					sprintf( __( 'Paid newsletter with a %d%% fee on subscriptions', 'jetpack-my-jetpack' ), 10 ),
				),
				'paid_highlights'     => array(
					__( 'Import as many subscribers as you like', 'jetpack-my-jetpack' ),
					/* translators: %d is the percentage fee, such as 10. */
					sprintf( __( 'Paid newsletter with a %d%% fee on subscriptions', 'jetpack-my-jetpack' ), 2 ),
				),
				'included_highlights' => array(
					__( 'No limit on subscribers or email sends', 'jetpack-my-jetpack' ),
					__( 'Import as many subscribers as you like', 'jetpack-my-jetpack' ),
					__( 'Subscribe forms and pop-ups to collect subscribers on your site', 'jetpack-my-jetpack' ),
					__( 'New subscribers from the WordPress.com Reader', 'jetpack-my-jetpack' ),
					/* translators: %d is the percentage fee, such as 10. */
					sprintf( __( 'Paid newsletter with a %d%% fee on subscriptions', 'jetpack-my-jetpack' ), 2 ),
				),
				'delivery'            => array(
					'jetpack' => true,
					'plugin'  => '',
					'free'    => true,
				),
				'plans'               => array( 'growth', 'pro', 'complete' ),
			),
			'podcast'           => array(
				'docs_url'         => 'https://jetpack.com/support/jetpack-podcast/',
				'name'             => __( 'Podcast', 'jetpack-my-jetpack' ),
				'description'      => __( 'Start a podcast on your own site and reach listeners on every major app.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Your show lives on your own site, so the feed, the audio and your listeners stay yours, with no separate podcast service to sign up for. Submit it to Apple Podcasts, Spotify, Pocket Casts and more, and your newsletter subscribers get new episodes too.', 'jetpack-my-jetpack' ),
				'icon'             => 'audio',
				'admin_page'       => 'jetpack-podcast',
				'module'           => 'podcast',
				'free_highlights'  => array(
					__( 'Unlimited episodes, each one a post on your site', 'jetpack-my-jetpack' ),
					__( 'A podcast feed on your own domain', 'jetpack-my-jetpack' ),
					__( 'Submit to Apple Podcasts, Spotify and more', 'jetpack-my-jetpack' ),
					__( 'New episodes go out to your newsletter subscribers and the WordPress.com Reader', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'  => array(
					__( 'Listener stats by episode, app and country', 'jetpack-my-jetpack' ),
					__( 'An episodes dashboard for your whole back catalog', 'jetpack-my-jetpack' ),
					__( 'An episode player with chapters, transcripts and soundbites', 'jetpack-my-jetpack' ),
					__( 'Video episodes and Podcasting 2.0 support', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack' => true,
					'plugin'  => '',
					'free'    => true,
				),
				'plans'            => array( 'growth', 'pro', 'complete' ),
			),
			'protect-dashboard' => array(
				'docs_url'         => 'https://jetpack.com/support/jetpack-protect/',
				'name'             => __( 'Protect', 'jetpack-my-jetpack' ),
				'description'      => __( 'Get warned about vulnerable plugins and stop login attacks on your site.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Your WordPress version, plugins and themes are checked daily against a database of known vulnerabilities, with results in your dashboard. Login attacks are blocked automatically, and you can block specific IP addresses yourself.', 'jetpack-my-jetpack' ),
				'icon'             => 'shield',
				'product'          => 'protect',
				// Not `protect`: that module is Login protection, which has its own row.
				'module'           => Products\Protect::DASHBOARD_MODULE_NAME,
				'off_pages'        => array( 'jetpack-protect' ),
				'essential'        => true,
				'interstitial'     => '/add-protect',
				'free_highlights'  => array(
					__( 'Daily checks for known vulnerabilities', 'jetpack-my-jetpack' ),
					__( 'Automatic blocking of login attacks', 'jetpack-my-jetpack' ),
					__( 'Block IP addresses yourself', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'  => array(
					__( 'Daily malware scanning with one-click fixes for most threats', 'jetpack-my-jetpack' ),
					__( 'Automatic firewall rules that block harmful requests', 'jetpack-my-jetpack' ),
					__( 'Instant email alerts when a threat is found', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					// Never on WordPress.com Simple, where jetpack-mu-wpcom shows its own Protect page.
					'jetpack'     => ! ( new Host() )->is_wpcom_simple() && Products\Protect::is_dashboard_module_available(),
					'plugin'      => 'jetpack-protect',
					'plugin_name' => __( 'Jetpack Protect', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-protect/',
					'free'        => true,
				),
				'plans'            => array( 'security', 'pro', 'complete' ),
				'paid_product'     => __( 'Jetpack Scan', 'jetpack-my-jetpack' ),
			),
			'search'            => array(
				'docs_url'            => 'https://jetpack.com/support/search/',
				'name'                => __( 'Search', 'jetpack-my-jetpack' ),
				'description'         => __( 'Help your visitors find the right post or product as they type.', 'jetpack-my-jetpack' ),
				'long_description'    => __( 'Visitors see relevant results as they type and can filter by category, tag, date or author, so they find what they need instead of leaving. Match search to your theme without writing code.', 'jetpack-my-jetpack' ),
				'icon'                => 'search',
				'product'             => 'search',
				'off_pages'           => array( 'jetpack-search' ),
				'interstitial'        => '/add-search',
				'setup_note'          => __( 'To start using it, choose a plan next, including a free one.', 'jetpack-my-jetpack' ),
				'free_highlights'     => array(
					__( 'Up to 500 search requests per month', 'jetpack-my-jetpack' ),
					__( 'Results as visitors type', 'jetpack-my-jetpack' ),
					__( 'Filters for category, tag, date and author', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'     => array(
					__( 'Room for more records and monthly searches as your site grows', 'jetpack-my-jetpack' ),
					__( 'AI Answers', 'jetpack-my-jetpack' ),
					__( 'No Jetpack branding, plus priority support', 'jetpack-my-jetpack' ),
				),
				'included_highlights' => array(
					__( 'Results as visitors type', 'jetpack-my-jetpack' ),
					__( 'Filters for category, tag, date and author', 'jetpack-my-jetpack' ),
					__( 'AI Answers', 'jetpack-my-jetpack' ),
					__( 'No Jetpack branding, plus priority support', 'jetpack-my-jetpack' ),
				),
				'delivery'            => array(
					'jetpack'     => true,
					'plugin'      => 'jetpack-search',
					'plugin_name' => __( 'Jetpack Search', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-search/',
					'free'        => true,
				),
				'plans'               => array( 'pro', 'complete' ),
				'paid_product'        => __( 'Jetpack Search', 'jetpack-my-jetpack' ),
			),
			'seo'               => array(
				'docs_url'         => 'https://jetpack.com/support/seo-tools/',
				'name'             => __( 'SEO', 'jetpack-my-jetpack' ),
				'description'      => __( 'Control how your site appears in search results, social shares, and AI tools.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Manage your sitemap, search engine verification, titles and descriptions, social previews, structured data, and AI crawler access from one page.', 'jetpack-my-jetpack' ),
				// What the Search engines rows this card replaces were found by.
				'search_terms'     => _x( 'Sitemaps, SEO Tools, Site Verification, Canonical URLs, search engine optimization, meta description, title tag, open graph, social preview, webmaster, Google, Bing, Pinterest, search console, duplicate content', 'Comma-separated search keywords for the SEO feature', 'jetpack-my-jetpack' ),
				'icon'             => 'seo',
				'admin_page'       => 'jetpack-seo',
				// Switches the SEO page and the Search engines modules together; each module keeps its own state.
				'module'           => self::SEO_MODULE,
				'free_highlights'  => array(
					__( 'Sitemap, site verification, and canonical URLs', 'jetpack-my-jetpack' ),
					__( 'Custom titles, meta descriptions, and social previews', 'jetpack-my-jetpack' ),
					__( 'Structured data, llms.txt, and AI crawler controls', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack' => true,
					'plugin'  => '',
					'free'    => true,
				),
				'plans'            => array(),
			),
			'social'            => array(
				'docs_url'         => 'https://jetpack.com/support/jetpack-social/',
				'name'             => __( 'Social', 'jetpack-my-jetpack' ),
				'description'      => __( 'Share your posts to your social networks automatically when you publish.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Reach your followers on Facebook, Instagram, Threads, Bluesky, LinkedIn, Mastodon, Nextdoor and Tumblr without leaving WordPress. Posts share automatically when you publish, and you can re-share or schedule them later.', 'jetpack-my-jetpack' ),
				'icon'             => 'share',
				'product'          => 'social',
				'off_pages'        => array( 'jetpack-social' ),
				'needs_account'    => true,
				'interstitial'     => '/add-social',
				'free_highlights'  => array(
					__( 'Unlimited shares', 'jetpack-my-jetpack' ),
					__( 'Automatic sharing when you publish', 'jetpack-my-jetpack' ),
					__( 'Facebook, Instagram, Threads, Bluesky, LinkedIn and more', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'  => array(
					__( 'Tailor the message and media for each network', 'jetpack-my-jetpack' ),
					__( 'Save reusable message templates for each account', 'jetpack-my-jetpack' ),
					__( 'Branded share images from Social Image Generator', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack'     => true,
					'plugin'      => 'jetpack-social',
					'plugin_name' => __( 'Jetpack Social', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-social/',
					'free'        => true,
				),
				'plans'            => array( 'growth', 'pro', 'complete' ),
				'paid_product'     => __( 'Jetpack Social', 'jetpack-my-jetpack' ),
			),
			'stats'             => array(
				'docs_url'         => 'https://jetpack.com/support/jetpack-stats/',
				'name'             => __( 'Stats', 'jetpack-my-jetpack' ),
				'description'      => __( 'See how many people visit your site and which posts they read.', 'jetpack-my-jetpack' ),
				'long_description' => __( 'Track views, visitors, top posts, referrers and visitor countries right from your WordPress dashboard. Learn what works without seeing who your individual visitors are.', 'jetpack-my-jetpack' ),
				'icon'             => 'chart-bar',
				'product'          => 'stats',
				'off_pages'        => array( 'stats' ),
				'essential'        => true,
				'interstitial'     => '/add-stats',
				'free_highlights'  => array(
					__( 'Views, visitors and top posts', 'jetpack-my-jetpack' ),
					__( 'Referrers and visitor countries', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'  => array(
					__( 'UTM tracking to see which campaigns bring you traffic', 'jetpack-my-jetpack' ),
					__( 'Device stats to see how visitors browse your site', 'jetpack-my-jetpack' ),
					__( 'Region and city locations, beyond country level', 'jetpack-my-jetpack' ),
				),
				'delivery'         => array(
					'jetpack'     => true,
					'plugin'      => 'jetpack-stats',
					'plugin_name' => __( 'Jetpack Stats', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-stats/',
					'free'        => true,
				),
				'plans'            => array( 'growth', 'pro', 'complete' ),
				'paid_product'     => __( 'Jetpack Stats', 'jetpack-my-jetpack' ),
			),
			'videopress'        => array(
				'docs_url'            => 'https://jetpack.com/support/jetpack-videopress/',
				'name'                => __( 'VideoPress', 'jetpack-my-jetpack' ),
				'description'         => __( 'Share ad-free, high-quality video that keeps visitors on your site.', 'jetpack-my-jetpack' ),
				'long_description'    => __( 'Keep the focus on your videos with ad-free playback that fits your brand. Drag and drop videos into the WordPress editor to get started.', 'jetpack-my-jetpack' ),
				'icon'                => 'video',
				'product'             => 'videopress',
				'off_pages'           => array( 'jetpack-videopress' ),
				'interstitial'        => '/add-videopress',
				'free_highlights'     => array(
					__( 'Host 5 videos', 'jetpack-my-jetpack' ),
					__( 'Ad-free playback up to 4K', 'jetpack-my-jetpack' ),
					__( 'Match the player to your brand', 'jetpack-my-jetpack' ),
				),
				'paid_highlights'     => array(
					__( 'Host unlimited videos', 'jetpack-my-jetpack' ),
					__( 'Up to 1TB of video storage', 'jetpack-my-jetpack' ),
				),
				'included_highlights' => array(
					__( 'Host unlimited videos', 'jetpack-my-jetpack' ),
					__( 'Up to 1TB of video storage', 'jetpack-my-jetpack' ),
					__( 'Ad-free playback up to 4K', 'jetpack-my-jetpack' ),
					__( 'Match the player to your brand', 'jetpack-my-jetpack' ),
				),
				'delivery'            => array(
					'jetpack'     => true,
					'plugin'      => 'jetpack-videopress',
					'plugin_name' => __( 'Jetpack VideoPress', 'jetpack-my-jetpack' ),
					'plugin_url'  => 'https://wordpress.org/plugins/jetpack-videopress/',
					'free'        => true,
				),
				'plans'               => array( 'pro', 'complete' ),
				'paid_product'        => __( 'Jetpack VideoPress', 'jetpack-my-jetpack' ),
			),
		);

		return self::apply_host_changes( $definitions[ $locale ] );
	}

	/**
	 * The catalog with a host's changes, applied on every read so the cache never holds them.
	 *
	 * @param array<string, array<string, mixed>> $definitions The catalog, as built.
	 * @return array<string, array<string, mixed>> The catalog's slugs, with any valid host values.
	 */
	private static function apply_host_changes( array $definitions ) {
		static $applying = false;

		if ( $applying || ! has_filter( 'jetpack_my_jetpack_feature_definitions' ) ) {
			return $definitions;
		}

		$applying = true;
		try {
			/**
			 * Filters the My Jetpack › Features catalog, so a host can describe a feature the way it sells it.
			 *
			 * Only `description`, `long_description`, `included_long_description`, `paid_feature` ('' for none) and the string lists `free_highlights`,
			 * `paid_highlights` and `included_highlights` are read back, each while it keeps its type. To hide a feature, use `jetpack_my_jetpack_feature_visibility`.
			 * A host that rewrites a feature's tiers or upgrade pitch sets its `included_*` fields too, or sites that pay get the catalog's; an empty list shows them none.
			 * Runs on every read of the catalog, so a callback should do no lookups. A read of My Jetpack's features or products from inside it gets the catalog as built.
			 *
			 * @since 6.22.0
			 * @since 6.23.7 Also reads `included_highlights` and `included_long_description`.
			 *
			 * @param array<string, array<string, mixed>> $definitions Feature definitions keyed by feature slug, as Main_Features::get_feature_definitions() describes them.
			 */
			$filtered = apply_filters( 'jetpack_my_jetpack_feature_definitions', $definitions );
		} finally {
			$applying = false;
		}

		if ( ! is_array( $filtered ) ) {
			return $definitions;
		}

		foreach ( array_keys( $definitions ) as $slug ) {
			if ( ! is_array( $filtered[ $slug ] ?? null ) ) {
				continue;
			}

			foreach ( self::HOST_FIELDS as $field => $type ) {
				$value = $filtered[ $slug ][ $field ] ?? null;

				if ( 'string' === $type && is_string( $value ) ) {
					$definitions[ $slug ][ $field ] = $value;
				} elseif ( 'list' === $type && is_array( $value ) && array_filter( $value, 'is_string' ) === $value ) {
					$definitions[ $slug ][ $field ] = array_values( $value );
				}
			}
		}

		return $definitions;
	}

	/**
	 * The paid bundles that include a feature, named for display.
	 *
	 * Named by the bundle products themselves, so the Features tab and the rest of My Jetpack
	 * call a plan the same thing.
	 *
	 * @param array $definition One feature's catalog entry.
	 * @param bool  $local      Skip ownership lookups.
	 * @return array List of slug/name/owned triples, without ownership in local mode.
	 */
	private static function get_plan_badges( $definition, $local = false ) {
		$badges = array();

		foreach ( $definition['plans'] ?? array() as $slug ) {
			$bundle_class = Products::get_product_class( $slug );

			if ( $bundle_class && ( $local ? 'pro' !== $slug : ( $bundle_class::has_paid_plan_for_product() || ! empty( $bundle_class::get_pricing_for_ui()['available'] ) ) ) ) {
				$badge = array(
					'slug' => $slug,
					'name' => $bundle_class::get_title(),
				);
				if ( ! $local ) {
					$badge['owned'] = $bundle_class::has_paid_plan_for_product();
				}
				$badges[] = $badge;
			}
		}

		return $badges;
	}

	/**
	 * Lets a host send a feature's Upgrade button to its own plans instead of Jetpack's.
	 *
	 * @param array  $upgrade          The Jetpack route, from get_upgrade().
	 * @param string $slug             The feature slug.
	 * @param bool   $site_has_feature Whether the site already has the feature.
	 * @param string $back_route       The My Jetpack route the link is on, empty for the Overview.
	 * @return array{path: string, name: string, url?: string}
	 */
	private static function filter_upgrade( array $upgrade, $slug, $site_has_feature, $back_route = '#/features' ) {
		/**
		 * Filters where a feature's upgrade link goes, so a host can send it to its own plans.
		 *
		 * Set `url` to an absolute address to replace the My Jetpack route, which also drops the
		 * Jetpack plans the feature's details would otherwise link to, or to '' when the host sells
		 * nothing here: no upgrade and no Jetpack plans. Both are ignored when `$site_has_feature`.
		 *
		 * @since 6.14.0
		 * @since 6.16.0 No longer reads `manage_url`; a feature's manage link is always My Jetpack's own.
		 * @since 6.19.0 Also asked for the purchase links of the feature's product, with the Overview as `back_url`.
		 * @since 6.20.0 An empty `url` offers nothing to buy.
		 * @since 6.21.0 Passes `source`, which names My Jetpack as the origin of the link.
		 *
		 * @param array  $upgrade          `path` (a My Jetpack route) and `name` (the product sold), both empty when nothing is,
		 *                                 `back_url`, the admin page the link is on, for a host flow to return to,
		 *                                 and `source`, where the link comes from, for a host to attribute a purchase.
		 * @param string $slug             The My Jetpack feature slug.
		 * @param bool   $site_has_feature Whether the site already has the feature.
		 */
		$filtered = apply_filters(
			'jetpack_feature_upgrade',
			$upgrade + array(
				'back_url' => admin_url( 'admin.php?page=my-jetpack' . $back_route ),
				'source'   => 'my-jetpack',
			),
			$slug,
			$site_has_feature
		);

		if ( ! is_array( $filtered ) ) {
			return $upgrade;
		}

		$result = array(
			'path' => (string) ( $filtered['path'] ?? '' ),
			'name' => (string) ( $filtered['name'] ?? '' ),
		);

		// A site that already pays has nothing to buy, wherever a host would send it.
		if ( $site_has_feature || ! isset( $filtered['url'] ) ) {
			return $result;
		}

		if ( '' === $filtered['url'] ) {
			return array(
				'path' => '',
				'name' => '',
				'url'  => '',
			);
		}

		// An address that doesn't survive sanitizing keeps Jetpack's route rather than selling nothing.
		$url = esc_url_raw( (string) $filtered['url'] );
		if ( '' !== $url ) {
			$result['url'] = $url;
		}

		return $result;
	}

	/**
	 * Where a feature's "Learn more" link goes: a Jetpack redirect, with its own source on WordPress.com.
	 *
	 * Add both sources to the redirects manager before adding a feature: an unknown source opens the Jetpack connection page.
	 *
	 * @param string $slug The My Jetpack feature slug.
	 * @return string
	 */
	private static function get_info_url( $slug ) {
		$prefix = ( new Host() )->is_wpcom_platform() ? 'my-jetpack-learn-more-wpcom-' : 'my-jetpack-learn-more-';

		return Redirect::get_url( $prefix . $slug );
	}

	/**
	 * Let a host send a feature's documentation link to its own support site.
	 *
	 * @param string $docs_url The catalog's documentation URL.
	 * @param string $slug     The My Jetpack feature slug.
	 * @return string The host's address when it is a web address, else the catalog's.
	 */
	private static function filter_docs_url( $docs_url, $slug ) {
		/**
		 * Filters where a feature's documentation link goes, so a host can send it to its own support site.
		 *
		 * @since 6.21.0
		 *
		 * @param string $docs_url The documentation URL of the feature, Jetpack's by default.
		 * @param string $slug     The My Jetpack feature slug.
		 */
		$filtered = apply_filters( 'jetpack_my_jetpack_feature_docs_url', $docs_url, $slug );

		// An address that doesn't survive sanitizing keeps the catalog's link.
		$url = is_string( $filtered ) ? esc_url_raw( $filtered, array( 'http', 'https' ) ) : '';

		return '' !== $url ? $url : $docs_url;
	}

	/**
	 * Where a host sells the feature a product delivers, for the purchase links outside the Features tab.
	 *
	 * @since 6.19.0
	 * @since 6.20.0 Returns '' when the host sells nothing here.
	 *
	 * @param string $product_slug A My Jetpack product slug, matched to the catalog's `product` key.
	 * @return ?string Null when the host names no address, the site has the feature, or no feature is the product's;
	 *                 '' when the host sells nothing here.
	 */
	public static function get_host_purchase_url( $product_slug ) {
		// No host listening settles the answer, and spares the ownership lookups below.
		if ( ! has_filter( 'jetpack_feature_upgrade' ) ) {
			return null;
		}

		$slug = self::get_product_feature_slug( $product_slug );
		if ( null === $slug ) {
			return null;
		}

		$definition    = self::get_feature_definitions()[ $slug ];
		$product_class = Products::get_product_class( $product_slug );
		$included      = self::is_included_in_plan( $definition, $product_class );
		$upgrade       = self::filter_upgrade( self::get_upgrade( $definition, $product_class, $included ), $slug, $included, '' );

		return $upgrade['url'] ?? null;
	}

	/**
	 * Whether a host could be selling the feature a product delivers, told without asking it or looking up ownership.
	 *
	 * @since 6.19.0
	 *
	 * @param string $product_slug A My Jetpack product slug.
	 * @return bool True when a host listens and the product has a feature; get_host_purchase_url() has the answer.
	 */
	public static function may_host_sell_product( $product_slug ) {
		return has_filter( 'jetpack_feature_upgrade' ) && null !== self::get_product_feature_slug( $product_slug );
	}

	/**
	 * The catalog feature a product delivers, which is the slug a host is asked about.
	 *
	 * @param string $product_slug A My Jetpack product slug.
	 * @return ?string The feature slug, null for a product with no feature, such as a bundle.
	 */
	private static function get_product_feature_slug( $product_slug ) {
		foreach ( self::get_feature_definitions() as $slug => $definition ) {
			if ( ( $definition['product'] ?? '' ) === $product_slug ) {
				return $slug;
			}
		}

		return null;
	}

	/**
	 * Where the modal's Upgrade button goes: the feature's own product page, else the cheapest bundle that includes it.
	 *
	 * @param array       $definition    A single entry from the feature catalog.
	 * @param string|null $product_class The product behind the feature, when it has one.
	 * @param bool        $included      Whether the site already pays for the feature.
	 * @return array{path: string, name: string} The My Jetpack route and the product it sells, both empty when nothing does.
	 */
	private static function get_upgrade( $definition, $product_class, $included ) {
		$none = array(
			'path' => '',
			'name' => '',
		);

		// Nothing to sell a site that already pays for the feature.
		if ( $included ) {
			return $none;
		}

		if ( ! empty( $definition['interstitial'] ) ) {
			return array(
				'path' => $definition['interstitial'],
				'name' => $definition['paid_product'] ?? '',
			);
		}

		// Plans list the cheapest bundle first, so this sells the least a site needs to buy.
		foreach ( $definition['plans'] ?? array() as $plan ) {
			$bundle_class = Products::get_product_class( $plan );

			if ( $bundle_class && ! empty( $bundle_class::get_pricing_for_ui()['available'] ) ) {
				return array(
					'path' => '/add-' . $plan,
					'name' => $bundle_class::get_title(),
				);
			}
		}

		return $none;
	}

	/**
	 * Whether the site already pays for a feature, directly or through a bundle.
	 *
	 * @param array       $definition    A single entry from the feature catalog.
	 * @param string|null $product_class The product behind the feature, when it has one.
	 * @return bool
	 */
	private static function is_included_in_plan( $definition, $product_class ) {
		// An expired purchase still matches by slug; a plan-driven card offers to renew it instead.
		$expiry_counts = ! empty( $definition['plan_driven'] );

		if ( $product_class && self::pays_for_product( $product_class ) && ! ( $expiry_counts && $product_class::is_paid_plan_expired() ) ) {
			return true;
		}

		// `also_included_in` names plans that include the feature but that the card doesn't sell.
		foreach ( array_merge( $definition['plans'] ?? array(), $definition['also_included_in'] ?? array() ) as $plan ) {
			$bundle_class = Products::get_product_class( $plan );

			if ( $bundle_class && $bundle_class::has_paid_plan_for_product() && ! ( $expiry_counts && $bundle_class::is_paid_plan_expired() ) ) {
				return true;
			}
		}

		// Covers plans no bundle class lists: WordPress.com plans and the legacy Jetpack Personal, Premium and Professional.
		return ! empty( $definition['paid_feature'] ) && Product::does_site_have_feature( $definition['paid_feature'] );
	}

	/**
	 * Whether the site pays for a feature now: an unexpired purchase, or a site feature, that covers it.
	 *
	 * Unlike is_included_in_plan(), an expired purchase doesn't count, so a lapsed site still sees what it would buy.
	 *
	 * @param array       $definition    One feature's catalog entry.
	 * @param string|null $product_class The product behind the feature, if any.
	 * @return bool
	 */
	private static function pays_now( $definition, $product_class ) {
		if ( $product_class ) {
			$slugs         = array_merge( $product_class::get_paid_plan_product_slugs(), $product_class::get_paid_bundles_that_include_product() );
			$free_slug     = $product_class::get_wpcom_free_product_slug();
			$free_purchase = $free_slug && self::holds_purchase( array( $free_slug ) );
			if ( ( ! $free_purchase && $product_class::has_paid_plan_from_site_feature() ) || self::holds_purchase( $slugs, $free_slug, true ) ) {
				return true;
			}
		}

		foreach ( self::get_bundle_classes( $definition ) as $bundle_class ) {
			if ( $bundle_class::has_paid_plan_from_site_feature() || self::holds_purchase( $bundle_class::get_paid_plan_product_slugs(), null, true ) ) {
				return true;
			}
		}

		return ! empty( $definition['paid_feature'] ) && Product::does_site_have_feature( $definition['paid_feature'] );
	}

	/**
	 * The bundles that include a feature, cheapest first: those `also_included_in` names, then those it sells.
	 *
	 * @param array $definition One feature's catalog entry.
	 * @return string[] Product classes.
	 */
	private static function get_bundle_classes( $definition ) {
		$plans = array_merge( $definition['also_included_in'] ?? array(), $definition['plans'] ?? array() );

		return array_values( array_filter( array_map( array( Products::class, 'get_product_class' ), $plans ) ) );
	}

	/**
	 * The bundle or product a paying site bought that includes a feature, named for display.
	 *
	 * Unexpired purchases only: site features also come with WordPress.com plans, which would name a product the site never bought.
	 *
	 * @param array       $definition    One feature's catalog entry.
	 * @param string|null $product_class The product behind the feature, if any.
	 * @return string The most complete bundle bought, else the product bought on its own, else ''.
	 */
	private static function get_included_with( $definition, $product_class ) {
		foreach ( array_reverse( self::get_bundle_classes( $definition ) ) as $bundle_class ) {
			if ( self::holds_purchase( $bundle_class::get_paid_plan_product_slugs(), null, true ) ) {
				return $bundle_class::get_title();
			}
		}

		// `paid_product` names what the site buys: Protect's purchase is Jetpack Scan.
		return $product_class && self::holds_purchase( $product_class::get_paid_plan_product_slugs(), $product_class::get_wpcom_free_product_slug(), true )
			? ( $definition['paid_product'] ?? $product_class::get_title() )
			: '';
	}

	/**
	 * Whether the site holds a purchase whose slug contains one of the given product slugs.
	 *
	 * @param string[]    $slugs       Product slugs, matched as substrings of the purchase's slug.
	 * @param string|null $free_slug   A free plan's slug to skip: `jetpack_search_free` contains the paid slug `jetpack_search`.
	 * @param bool        $active_only Skip expired purchases.
	 * @return bool
	 */
	private static function holds_purchase( array $slugs, $free_slug = null, $active_only = false ) {
		$purchases = Wpcom_Products::get_site_current_purchases();

		foreach ( is_array( $purchases ) ? $purchases : array() as $purchase ) {
			if ( ( $active_only && Products::STATUS_EXPIRED === ( $purchase->expiry_status ?? '' ) ) || ( $free_slug && false !== strpos( $purchase->product_slug, $free_slug ) ) ) {
				continue;
			}
			foreach ( $slugs as $slug ) {
				if ( false !== strpos( $purchase->product_slug, $slug ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the site pays for a product, not counting the product's own free plan.
	 *
	 * @param string $product_class The product behind the feature.
	 * @return bool
	 */
	private static function pays_for_product( $product_class ) {
		if ( ! $product_class::has_paid_plan_for_product() ) {
			return false;
		}

		// A free plan such as `jetpack_search_free` gets the same site feature, so only a purchase besides it counts.
		$free_slug = $product_class::get_wpcom_free_product_slug();
		if ( ! $free_slug || ! self::holds_purchase( array( $free_slug ) ) ) {
			return true;
		}

		return self::holds_purchase(
			array_merge( $product_class::get_paid_bundles_that_include_product(), $product_class::get_paid_plan_product_slugs() ),
			$free_slug
		);
	}

	/**
	 * The plugins the Features tab may install or switch: every standalone plugin in the map,
	 * and Jetpack itself.
	 *
	 * @return string[] WordPress.org plugin slugs.
	 */
	public static function get_switchable_plugins() {
		$plugins = array_filter( array_column( array_column( self::get_feature_definitions(), 'delivery' ), 'plugin' ) );

		return array_values( array_unique( array_merge( array( Product::JETPACK_PLUGIN_SLUG ), $plugins ) ) );
	}

	/**
	 * Whether a plugin is missing, installed and off, or running.
	 *
	 * @param string      $slug          WordPress.org plugin slug.
	 * @param string|null $product_class The product behind the plugin, when it has one.
	 * @return string One of the PLUGIN_* constants.
	 */
	public static function get_plugin_status( $slug, $product_class = null ) {
		$file = self::get_plugin_file( $slug, $product_class );

		if ( ! $file ) {
			return self::PLUGIN_NOT_INSTALLED;
		}

		// A network-activated plugin is running here, whatever this site's own list says.
		return 'inactive' === Plugins_Installer::get_plugin_status( $file )
			? self::PLUGIN_INACTIVE
			: self::PLUGIN_ACTIVE;
	}

	/**
	 * Whether a plugin is forced on or off where this site's own switch can't change it.
	 *
	 * Mirrors `Jetpack_Modules_Overrides`: an `option_active_plugins` filter that adds or
	 * drops the plugin whatever the stored list says, or a network activation.
	 *
	 * @since 6.6.0
	 *
	 * @param string      $slug          WordPress.org plugin slug.
	 * @param string|null $product_class The product behind the plugin, when it has one.
	 * @return string 'active' or 'inactive' when forced, or an empty string when the owner decides.
	 */
	public static function get_plugin_override( $slug, $product_class = null ) {
		$file = self::get_plugin_file( $slug, $product_class );

		if ( ! $file ) {
			return '';
		}

		if ( 'network-active' === Plugins_Installer::get_plugin_status( $file ) ) {
			return self::PLUGIN_ACTIVE;
		}

		if ( ! has_filter( 'option_active_plugins' ) ) {
			return '';
		}

		/** This filter is documented in wp-includes/option.php */
		if ( in_array( $file, (array) apply_filters( 'option_active_plugins', array(), 'active_plugins' ), true ) ) {
			return self::PLUGIN_ACTIVE;
		}

		/** This filter is documented in wp-includes/option.php */
		if ( ! in_array( $file, (array) apply_filters( 'option_active_plugins', array( $file ), 'active_plugins' ), true ) ) {
			return self::PLUGIN_INACTIVE;
		}

		return '';
	}

	/**
	 * The installed file for a plugin, by the names its product declares where there is one.
	 *
	 * @param string      $slug          WordPress.org plugin slug.
	 * @param string|null $product_class The product behind the plugin, when it has one.
	 * @return string|false The plugin file, or false when it is not installed.
	 */
	public static function get_plugin_file( $slug, $product_class = null ) {
		if ( Product::JETPACK_PLUGIN_SLUG === $slug ) {
			return Product::get_installed_plugin_filename( Product::JETPACK_PLUGIN_SLUG ) ?? false;
		} elseif ( $product_class && $product_class::$has_standalone_plugin ) {
			return $product_class::get_installed_plugin_filename() ?? false;
		}

		return Plugins_Installer::get_plugin_id_by_slug( $slug );
	}

	/**
	 * The plugin this copy of My Jetpack is running from.
	 *
	 * My Jetpack ships inside Jetpack, Boost, Protect, Social, Search and VideoPress, and
	 * whichever one wins the autoloader renders this page — so that is the plugin a switch
	 * here must never turn off.
	 *
	 * @return string The plugin's folder name, or an empty string when it is not under one.
	 */
	public static function get_hosting_plugin_slug() {
		return self::plugin_slug_from_path( WP_PLUGIN_DIR, __DIR__ );
	}

	/**
	 * Whether a plugin slug names the plugin this copy of My Jetpack runs from.
	 *
	 * Compared by folder rather than by slug: a checkout in `jetpack-protect-dev` serves
	 * the page just as well, and never equals the `jetpack-protect` a request carries.
	 *
	 * @param string $slug WordPress.org plugin slug.
	 * @return bool True when the plugin is the one this page is being served from.
	 */
	public static function is_hosting_plugin( $slug ) {
		$host = self::get_hosting_plugin_slug();

		if ( '' === $host ) {
			return false;
		}

		$file = self::get_plugin_file( $slug, self::get_product_class_for_plugin( $slug ) );

		return $file ? dirname( (string) $file ) === $host : $host === $slug;
	}

	/**
	 * The plugin folder a path sits in.
	 *
	 * @param string $plugins_dir The plugin directory, as WP_PLUGIN_DIR gives it.
	 * @param string $path        The path to place.
	 * @return string The plugin's folder name, or an empty string when the path is outside.
	 */
	public static function plugin_slug_from_path( $plugins_dir, $path ) {
		$plugins_dir = wp_normalize_path( trailingslashit( $plugins_dir ) );
		$path        = wp_normalize_path( $path );

		if ( ! str_starts_with( $path, $plugins_dir ) ) {
			return '';
		}

		$segments = explode( '/', substr( $path, strlen( $plugins_dir ) ) );

		return $segments[0];
	}

	/**
	 * Whether no other active plugin can take over this My Jetpack page.
	 *
	 * @since 6.14.0 Added the $excluded_folders parameter.
	 * @param string   $slug             The plugin's folder name.
	 * @param string[] $excluded_folders Other plugin folders being deactivated in the same request.
	 * @return bool True when no other active plugin carries a suitable My Jetpack copy.
	 */
	public static function is_only_my_jetpack_provider( $slug, $excluded_folders = array() ) {
		$offline = Initializer::is_offline_features_enabled();
		$active  = array_merge(
			(array) get_option( 'active_plugins', array() ),
			array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
		);

		foreach ( $active as $file ) {
			$folder = dirname( (string) $file );

			if ( '.' === $folder || $folder === $slug || in_array( $folder, $excluded_folders, true ) ) {
				continue;
			}

			$package = WP_PLUGIN_DIR . '/' . $folder . '/jetpack_vendor/automattic/jetpack-my-jetpack';
			if ( ! is_dir( $package ) ) {
				continue;
			}

			if ( ! $offline ) {
				return false;
			}

			// Older copies cannot keep Features open offline. Read the bundled version without loading its classes.
			$initializer = $package . '/src/class-initializer.php';
			if ( is_file( $initializer ) && is_readable( $initializer )
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled PHP metadata, not a remote URL.
				&& preg_match( '/\bconst\s+PACKAGE_VERSION\s*=\s*[\'\"](\d+\.\d+\.\d+(?:[.\-+][\w.\-]+)?)[\'\"]\s*;/', file_get_contents( $initializer ), $version )
				&& version_compare( $version[1], self::MINIMUM_OFFLINE_FEATURES_VERSION, '>=' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The product class behind a plugin in the map, for surfaces holding only its slug.
	 *
	 * @param string $slug WordPress.org plugin slug.
	 * @return string|null The product class, or null when no product ships that plugin.
	 */
	public static function get_product_class_for_plugin( $slug ) {
		foreach ( self::get_feature_definitions() as $definition ) {
			if ( ( $definition['delivery']['plugin'] ?? '' ) !== $slug || ! isset( $definition['product'] ) ) {
				continue;
			}

			$product_class = Products::get_product_class( $definition['product'] );

			if ( $product_class && $product_class::$has_standalone_plugin ) {
				return $product_class;
			}
		}

		return null;
	}

	/**
	 * Headings for the modules the feature list does not cover.
	 *
	 * Grouped by the job a site owner is doing, not by Jetpack's module tags, which describe
	 * mechanism (the Image CDN is tagged Appearance). Anything unlisted falls into Other.
	 *
	 * @return array Groups, each with a label and its module slugs. The UI sorts both by name.
	 */
	public static function get_module_groups() {
		return array(
			array(
				'label'   => __( 'Protect', 'jetpack-my-jetpack' ),
				// The filter pills these modules also show under, like a feature's `groups`.
				'groups'  => array( 'security' ),
				'modules' => array( 'account-protection', 'monitor', 'protect', 'sso', 'waf' ),
			),
			array(
				'label'   => __( 'Performance', 'jetpack-my-jetpack' ),
				'modules' => array( 'photon', 'photon-cdn' ),
			),
			array(
				'label'   => __( 'Search engines', 'jetpack-my-jetpack' ),
				'modules' => self::SEO_CARD_MODULES,
			),
			array(
				'label'   => __( 'Engagement', 'jetpack-my-jetpack' ),
				'modules' => array(
					'comments',
					'likes',
					'comment-likes',
					'gravatar-hovercards',
					'related-posts',
					'sharedaddy',
					'shortlinks',
				),
			),
			array(
				'label'   => __( 'Writing', 'jetpack-my-jetpack' ),
				'modules' => array(
					'blocks',
					'markdown',
					'latex',
					'shortcodes',
					'copy-post',
					'custom-content-types',
					'post-by-email',
					'post-list',
					'carousel',
					'tiled-gallery',
				),
			),
			array(
				'label'   => __( 'Design', 'jetpack-my-jetpack' ),
				'modules' => array( 'google-fonts', 'widgets', 'widget-visibility' ),
			),
			array(
				'label'   => __( 'Earn', 'jetpack-my-jetpack' ),
				'modules' => array( 'wordads' ),
			),
			array(
				'label'    => __( 'Analytics', 'jetpack-my-jetpack' ),
				'modules'  => array( 'woocommerce-analytics' ),
				// Settings-only entries listed under this heading when the site has them; see get_settings_entries().
				'settings' => array( Google_Analytics_Settings::SLUG ),
			),
		);
	}

	/**
	 * Slugs the host has hidden, plus the module behind each hidden feature or product, and the
	 * SEO card's modules wherever that card shows.
	 *
	 * @since 6.11.0
	 * @return string[] Hidden module and feature slugs.
	 */
	public static function get_hidden_modules() {
		$hidden = Feature_Visibility::get_hidden();
		foreach ( self::get_feature_definitions() as $slug => $definition ) {
			$names = array_filter( array( $slug, $definition['product'] ?? '', $definition['module'] ?? '' ) );
			if ( array_intersect( $names, $hidden ) ) {
				$product_class = isset( $definition['product'] ) ? Products::get_product_class( $definition['product'] ) : null;
				$hidden[]      = $definition['module'] ?? ( $product_class ? $product_class::get_module_name() : '' );
			}
		}
		// Where the SEO card shows it is their switch, and each keeps its own in SEO › Settings.
		if ( self::is_seo_offered() && ! in_array( self::SEO_MODULE, $hidden, true ) ) {
			$hidden = array_merge( $hidden, self::SEO_CARD_MODULES );
		}
		return array_values( array_unique( array_filter( $hidden ) ) );
	}

	/**
	 * Everything the Features tab renders from: the Jetpack plugin's status, each feature, the
	 * headings for Jetpack's other modules, and whether the current user may install plugins.
	 *
	 * @param bool $local Use the local feature contract documented in get_features().
	 * @return array{jetpack: string, features: array, module_groups: array, plugin_installs: string, hidden_modules: string[], settings_entries: array} The state.
	 */
	public static function get_state( $local = false ) {
		return array(
			'jetpack'          => self::get_plugin_status( Product::JETPACK_PLUGIN_SLUG ),
			'features'         => self::get_features( $local ),
			'module_groups'    => self::get_module_groups(),
			'plugin_installs'  => self::get_install_access(),
			'hidden_modules'   => self::get_hidden_modules(),
			'settings_entries' => self::get_settings_entries(),
		);
	}

	/**
	 * Settings that have no module but open in the settings panel, for the current user on this site.
	 *
	 * @since 6.18.0
	 * @since 6.21.0 Also lists a setting the plan lacks wherever the host sells one that includes it, with `upgrade`.
	 *
	 * @return array[] Entries with `slug`, `name`, `description` and `status` (`active`, `inactive` or `needs-setup`) keys,
	 *                 and `upgrade` (`path`, `name` and the host's `url`) on one the plan lacks.
	 */
	public static function get_settings_entries() {
		if ( Google_Analytics_Settings::is_available() ) {
			return array( Google_Analytics_Settings::get_entry() );
		}

		$upgrade = self::get_google_analytics_upgrade();

		return null === $upgrade ? array() : array( Google_Analytics_Settings::get_upgrade_entry( $upgrade ) );
	}

	/**
	 * Whether Features lists Google Analytics with an Upgrade for the current user, which replaces Jetpack › Settings' upsell.
	 *
	 * @since 6.22.0
	 *
	 * @return bool
	 */
	public static function offers_google_analytics_upgrade() {
		return null !== self::get_google_analytics_upgrade();
	}

	/**
	 * The upgrade the Google Analytics row offers on a plan without it.
	 *
	 * @return array|null The host's upgrade, or null where Features offers none.
	 */
	private static function get_google_analytics_upgrade() {
		if ( ! Google_Analytics_Settings::is_upgradable() ) {
			return null;
		}

		// No Jetpack plan includes it, so the row shows only where the host sells one that does: an empty `url` sells nothing.
		$upgrade = self::filter_upgrade(
			array(
				'path' => '',
				'name' => '',
			),
			Google_Analytics_Settings::SLUG,
			false
		);

		return empty( $upgrade['url'] ) ? null : $upgrade;
	}

	/**
	 * Whether the current user may install plugins here, and if not, why not.
	 *
	 * @since 6.7.0
	 *
	 * @return string One of the INSTALLS_* constants.
	 */
	public static function get_install_access() {
		if ( current_user_can( 'install_plugins' ) ) {
			return self::INSTALLS_ALLOWED;
		}

		// Core's own map_meta_cap() check for install_plugins: DISALLOW_FILE_MODS or the file_mod_allowed filter.
		if ( ! wp_is_file_mod_allowed( 'capability_update_core' ) ) {
			return self::INSTALLS_DISABLED;
		}

		return self::INSTALLS_NOT_PERMITTED;
	}

	/**
	 * The feature catalog merged with each feature's live state, sorted by name.
	 *
	 * @param bool $local Keep only local management URLs, set upgrade to null, use any offline
	 *                    long description, and omit included, setup_note, and plan owned fields
	 *                    without resolving ownership.
	 * @return array List of features, each with slug, name, description, icon, manage_url,
	 *               the plugin it ships as and the product/module join keys.
	 */
	public static function get_features( $local = false ) {
		$features = array();
		$hidden   = Feature_Visibility::get_hidden();

		foreach ( self::get_feature_definitions() as $slug => $definition ) {
			// A host can name the feature by its own slug or by its product's or module's.
			$names = array_filter( array( $slug, $definition['product'] ?? '', $definition['module'] ?? '' ) );
			if ( array_intersect( $names, $hidden ) ) {
				continue;
			}

			// Drop the SEO card where SEO isn't offered (no seo-dashboard module, or VIP); every other card carries on.
			if ( 'seo' === $slug && ! self::is_seo_offered() ) {
				continue;
			}

			$delivery = $definition['delivery'] ?? array();
			$plugin   = $delivery['plugin'] ?? '';
			// Any feature neither Jetpack nor a plugin delivers on this site has no card, such as one whose module is behind a flag.
			if ( empty( $delivery['jetpack'] ) && '' === $plugin ) {
				continue;
			}

			$product_class = isset( $definition['product'] ) ? Products::get_product_class( $definition['product'] ) : null;
			$included      = ! $local && self::is_included_in_plan( $definition, $product_class );
			$upgrade       = $local ? null : self::filter_upgrade( self::get_upgrade( $definition, $product_class, $included ), $slug, $included );

			if ( 'jetpack-ai' === $slug && self::has_ai_hub() ) {
				$definition['admin_page']   = 'jetpack-ai';
				$definition['search_terms'] = _x( 'MCP, Model Context Protocol, AI agents, MCP and Connectors, MCP access, MCP server, ChatGPT, Claude Code, Cursor, OpenAI', 'Comma-separated search keywords for Jetpack AI', 'jetpack-my-jetpack' );
				if ( ! ( new Status() )->is_offline_mode() ) {
					if ( self::get_ai_description() === $definition['description'] ) {
						$definition['description'] .= ' ' . __( 'Connect AI agents to your site via MCP.', 'jetpack-my-jetpack' );
					}
					if ( self::get_ai_long_description() === $definition['long_description'] ) {
						$definition['long_description'] .= ' ' . __( 'Open Jetpack AI and go to Settings to manage what AI agents can read and write via MCP.', 'jetpack-my-jetpack' );
					}
				}
			}

			// Blaze registers no page on a site it can't run on, such as one that hasn't launched.
			$blaze_blocker = 'blaze' === $slug && ! $local ? self::get_site_blaze_blocker() : null;
			if ( $blaze_blocker ) {
				unset( $definition['admin_page'] );
				if ( 'site_not_eligible' === $blaze_blocker && ( new Status() )->is_coming_soon() ) {
					$definition['setup_note'] = __( 'Launch your site to use Blaze Ads.', 'jetpack-my-jetpack' );
				}
			}

			$feature = array(
				'slug'             => $slug,
				'name'             => $definition['name'],
				'description'      => $definition['description'],
				'long_description' => $local && isset( $definition['offline_long_description'] ) ? $definition['offline_long_description'] : ( $definition['long_description'] ?? '' ),
				'search_terms'     => $definition['search_terms'] ?? '',
				'icon'             => $definition['icon'],
				'manage_url'       => self::get_feature_manage_url( $definition, $product_class, $local ),
				'essential'        => ! empty( $definition['essential'] ),
				// An older Jetpack plugin still lets the module decide, so the card keeps its switch there.
				'plan_driven'      => ! empty( $definition['plan_driven'] ) && ( ! $product_class || ! method_exists( $product_class, 'is_plan_driven' ) || $product_class::is_plan_driven() ),
				'in_jetpack'       => $delivery['jetpack'] ?? false,
				'plugin'           => $plugin,
				'plugin_name'      => $plugin ? ( $delivery['plugin_name'] ?? $definition['name'] ) : '',
				'plugin_url'       => $plugin ? ( $delivery['plugin_url'] ?? '' ) : '',
				'plugin_status'    => $plugin ? self::get_plugin_status( $plugin, $product_class ) : self::PLUGIN_NOT_INSTALLED,
				'plugin_override'  => $plugin ? self::get_plugin_override( $plugin, $product_class ) : '',
				'free_highlights'  => $definition['free_highlights'] ?? array(),
				'paid_highlights'  => $definition['paid_highlights'] ?? array(),
				'pricing_notes'    => $definition['pricing_notes'] ?? array(),
				'upgrade'          => $upgrade,
				'included'         => $included,
				// Backup's and Search's notes tell the site what to buy next, which a site that pays already has.
				'setup_note'       => $included ? '' : ( $definition['setup_note'] ?? '' ),
				'screenshot'       => self::get_screenshot_url( $slug ),
				'plans'            => self::get_plan_badges( $definition, $local ),
				// The filter pills' categories, kept when those bundles go off sale and drop out of `plans`.
				'groups'           => array_values( array_intersect( array_merge( $definition['plans'] ?? array(), $definition['also_included_in'] ?? array() ), self::FILTER_GROUPS ) ),
				'info_url'         => self::get_info_url( $slug ),
				'docs_url'         => self::filter_docs_url( $definition['docs_url'], $slug ),
				// Join keys: the UI reads live state from the module and plugin it names,
				// so the catalog never ships a status of its own.
				'product'          => $definition['product'] ?? '',
				'module'           => $definition['module'] ?? '',
				// Read even without Jetpack, whose module list would otherwise say so.
				'needs_account'    => ! empty( $definition['needs_account'] ),
			);
			// Only the catalog's own line follows pricing: a host may have replaced or removed it.
			if ( 'activity-log' === $slug && ! $local && self::get_activity_log_history_line() === ( $feature['paid_highlights'][0] ?? null ) ) {
				if ( true === ( Products\Pro::get_pricing_for_ui()['catalog_available'] ?? false ) ) {
					$feature['paid_highlights'][0] = __( '30 days of history with VaultPress Backup or Jetpack Pro, a full year with Jetpack Complete', 'jetpack-my-jetpack' );
				} elseif ( false === ( Products\Security::get_pricing_for_ui()['available'] ?? null ) ) {
					$feature['paid_highlights'][0] = __( '30 days of history with VaultPress Backup, a full year with Jetpack Complete', 'jetpack-my-jetpack' );
				}
			}
			if ( $included && self::pays_now( $definition, $product_class ) ) {
				$feature['included_highlights'] = $definition['included_highlights'] ?? array_merge( $feature['free_highlights'], $feature['paid_highlights'] );
				$feature['included_with']       = self::get_included_with( $definition, $product_class );
				// Swap only the catalog's real-time copy: a host may have replaced it.
				if ( 'backup' === $slug && ! $local && self::backs_up_daily() ) {
					if ( self::get_backup_realtime_line() === ( $feature['included_highlights'][0] ?? null ) ) {
						$feature['included_highlights'][0] = __( 'Daily backups of your files, database and WooCommerce orders', 'jetpack-my-jetpack' );
					}
					if ( self::get_backup_long_description() === $feature['long_description'] ) {
						$feature['long_description'] = __( 'Your site is saved off-site every day, so your content and WooCommerce orders stay safe even if your host goes down. Restore your site in one click, even when it is offline.', 'jetpack-my-jetpack' );
					}
				}
				if ( ! $local && isset( $definition['included_long_description'] ) ) {
					$feature['long_description'] = $definition['included_long_description'];
				}
			}
			if ( $local ) {
				unset( $feature['included'], $feature['setup_note'] );
			}
			$features[] = $feature;
		}

		usort(
			$features,
			function ( $a, $b ) {
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);

		return $features;
	}

	/**
	 * Whether Features can open the AI Hub, including where its feature switches are hidden.
	 *
	 * @return bool
	 */
	private static function has_ai_hub() {
		if ( ! current_user_can( 'manage_options' ) || ! method_exists( '\\Jetpack', 'is_connection_ready' ) || ! \Jetpack::is_connection_ready() ) {
			return false;
		}

		if ( ( new Host() )->is_wpcom_simple() ) {
			// Simple loads the page through its optional mu-plugin integration.
			return class_exists( 'Jetpack_AI_Page', false );
		}

		$connection = new Connection_Manager();
		return Products\Jetpack_Ai::is_plugin_active()
			&& defined( 'JETPACK__PLUGIN_DIR' )
			&& file_exists( JETPACK__PLUGIN_DIR . '_inc/lib/admin-pages/class-jetpack-ai-page.php' )
			&& $connection->is_connected()
			&& $connection->has_connected_owner();
	}

	/**
	 * Why Blaze can't run on this site, whoever the user is.
	 *
	 * @return string|null Blaze's reason, or null when the site can run it or only the user can't.
	 */
	private static function get_site_blaze_blocker() {
		$blaze = 'Automattic\Jetpack\Blaze';
		// @phan-suppress-next-line PhanUndeclaredClassReference -- optional Blaze package, which is what this checks.
		if ( ! method_exists( $blaze, 'should_initialize' ) ) {
			return null;
		}

		$reason = $blaze::should_initialize()['reason'];
		return in_array( $reason, array( 'initialization_disabled', 'sync_disabled', 'site_not_eligible' ), true ) ? $reason : null;
	}

	/**
	 * Default AI card copy before a host replaces it.
	 *
	 * @return string
	 */
	private static function get_ai_description() {
		return __( 'Turn your ideas into ready-to-publish content without leaving the editor.', 'jetpack-my-jetpack' );
	}

	/**
	 * Default AI dialog copy before a host replaces it.
	 *
	 * @return string
	 */
	private static function get_ai_long_description() {
		return __( 'Generate posts, tables, forms and images from a prompt, then change the tone, translate, or fix unclear sentences to make your writing easier to read. Before you publish, improve your title and create a featured image in one click.', 'jetpack-my-jetpack' );
	}

	/**
	 * The Activity Log history line the catalog lists, which get_features() swaps for the bundles on sale.
	 *
	 * @return string
	 */
	private static function get_activity_log_history_line() {
		return __( '30 days of history with VaultPress Backup or Jetpack Security, a full year with Jetpack Complete', 'jetpack-my-jetpack' );
	}

	/**
	 * Backup's catalog line for real-time backups, which get_features() swaps for daily sites.
	 *
	 * @return string
	 */
	private static function get_backup_realtime_line() {
		return __( 'Real-time backups of your files, database and WooCommerce orders', 'jetpack-my-jetpack' );
	}

	/**
	 * Backup's catalog description, which get_features() swaps for daily sites.
	 *
	 * @return string
	 */
	private static function get_backup_long_description() {
		return __( 'Every change you make is saved off-site as it happens, so your content and WooCommerce orders stay safe even if your host goes down. Restore your site in one click, even when it is offline.', 'jetpack-my-jetpack' );
	}

	/**
	 * Whether the site's backups run daily: a failed features lookup counts as real-time, the catalog's default.
	 *
	 * @return bool
	 */
	private static function backs_up_daily() {
		return Product::does_site_have_feature( 'backups-daily' ) && ! Product::does_site_have_feature( 'real-time-backups' );
	}

	/**
	 * Whether the Jetpack plugin offers the SEO card's module, and this host the SEO page it switches.
	 *
	 * @return bool
	 */
	private static function is_seo_offered() {
		if ( ! in_array( self::SEO_MODULE, (array) ( new \Automattic\Jetpack\Modules() )->get_available(), true ) ) {
			return false;
		}

		$seo_initializer = 'Automattic\Jetpack\SEO\Initializer';
		// @phan-suppress-next-line PhanUndeclaredClassReference -- optional SEO package, guarded by method_exists.
		return ! method_exists( $seo_initializer, 'is_available' ) || $seo_initializer::is_available();
	}

	/**
	 * The feature's artwork, bundled with this package so the details window needs no third-party request.
	 *
	 * @param string $slug The feature's catalog slug, which names its image.
	 * @return string URL of the image.
	 */
	private static function get_screenshot_url( $slug ) {
		return Initializer::get_assets_url() . 'components/my-jetpack-tab-panel/features/images/' . $slug . '.webp';
	}

	/**
	 * Where an active feature lives.
	 *
	 * @param array       $definition    A single entry from the feature catalog.
	 * @param string|null $product_class The product behind the feature, when it has one.
	 * @param bool        $local         Keep local destinations without resolving ownership.
	 * @return string Admin URL, or an empty string when the feature has nowhere to go.
	 */
	private static function get_feature_manage_url( array $definition, $product_class = null, $local = false ) {
		if ( isset( $definition['admin_page'] ) ) {
			return admin_url( 'admin.php?page=' . $definition['admin_page'] );
		}

		if ( $product_class ) {
			// Protect's normal destination depends on ownership, which is unknown offline.
			if ( $local && 'protect' === ( $definition['product'] ?? '' ) ) {
				return Products\Protect::has_protect_page() ? admin_url( 'admin.php?page=jetpack-protect' ) : '';
			}

			// The AI product may still link to the Hub when the host prevents page registration.
			if ( 'jetpack-ai' === ( $definition['product'] ?? '' ) ) {
				return $local ? '' : admin_url( 'admin.php?page=my-jetpack#/jetpack-ai' );
			}

			$url = (string) $product_class::get_manage_url();
			if ( ! $local ) {
				return $url;
			}

			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			return 0 === strpos( $url, admin_url() ) && 'my-jetpack' !== ( $query['page'] ?? '' ) ? $url : '';
		}

		return '';
	}
}
