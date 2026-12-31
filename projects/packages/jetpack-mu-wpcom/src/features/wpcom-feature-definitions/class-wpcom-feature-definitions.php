<?php
/**
 * Describes My Jetpack's features on WordPress.com sites the way WordPress.com sells them.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

/**
 * Answers the `jetpack_my_jetpack_feature_definitions` filter of My Jetpack with WordPress.com's copy and plan features.
 */
class WPCOM_Feature_Definitions {

	/**
	 * Set WordPress.com's values on the features the catalog lists.
	 *
	 * Steps aside while My Jetpack still makes these edits itself, so sites keep its translated copy.
	 *
	 * @since 6.12.0
	 *
	 * @param array<string, array<string, mixed>> $definitions My Jetpack's feature definitions, keyed by feature slug.
	 * @return array<string, array<string, mixed>>
	 */
	public static function filter_feature_definitions( $definitions ) {
		// My Jetpack sets this untranslated slug only in the same `$is_wpcom_platform` branches as its copy edits.
		if ( ! is_array( $definitions ) || 'recurring-payments' === ( $definitions['newsletter']['paid_feature'] ?? null ) ) {
			return $definitions;
		}

		foreach ( self::get_wpcom_fields() as $slug => $fields ) {
			if ( is_array( $definitions[ $slug ] ?? null ) ) {
				$definitions[ $slug ] = array_replace( $definitions[ $slug ], $fields );
			}
		}

		return $definitions;
	}

	/**
	 * The fields WordPress.com describes differently from self-hosted Jetpack, keyed by feature slug.
	 *
	 * @return array<string, array<string, string|string[]>>
	 */
	private static function get_wpcom_fields() {
		$results_copy = __( 'Your WordPress version, plugins and themes are checked daily against a database of known vulnerabilities, with results in your dashboard. Login attacks are blocked automatically, and WordPress.com provides a firewall for your site.', 'jetpack-mu-wpcom' );

		return array(
			// WordPress.com does not sell the Jetpack bundles that Jetpack's history line names.
			'activity-log'      => array(
				'paid_highlights' => array(
					__( 'Filter events by activity type and date range', 'jetpack-mu-wpcom' ),
				),
			),
			// Only Business and Commerce include self-serve backups, so the copy names them. Nothing is listed as included
			// while sites can run a My Jetpack that counts Backup as included on Personal and Premium (JETPACK-4176).
			'backup'            => array(
				'description'         => __( 'Real-time backups and one-click restores, with the Business and Commerce plans.', 'jetpack-mu-wpcom' ),
				'long_description'    => __( 'Business and Commerce plans back up every change as it happens, plus a full daily backup. Restore to any point in one click, or download a backup.', 'jetpack-mu-wpcom' ),
				'included_highlights' => array(),
				'paid_highlights'     => array(
					__( 'Real-time backups of every change, plus a full daily backup', 'jetpack-mu-wpcom' ),
					__( 'Restore to any point in one click, or download a backup', 'jetpack-mu-wpcom' ),
				),
			),
			// Every paid plan includes AI, but only Business and up include priority support.
			'jetpack-ai'        => array(
				'included_highlights' => array(
					__( 'Generate, rewrite and translate in the editor', 'jetpack-mu-wpcom' ),
					__( 'Generate a logo for your site', 'jetpack-mu-wpcom' ),
				),
			),
			// WordPress.com plans sell the multi-step forms, conditional logic and integrations that self-hosted Jetpack gives away.
			'jetpack-forms'     => array(
				'description'               => __( 'Build contact forms and get every response by email and in your dashboard.', 'jetpack-mu-wpcom' ),
				'long_description'          => __( 'Get every response by email and in your dashboard, with no limit on responses. Upgrade your plan to add file uploads, multi-step forms, conditional logic and integrations.', 'jetpack-mu-wpcom' ),
				// File uploads also make Forms paid on Pro and older Personal and Premium sites, which lack conditional logic and webhooks.
				'included_long_description' => __( 'Get every response by email and in your dashboard, with no limit on responses. Your plan includes file uploads, multi-step forms and integrations.', 'jetpack-mu-wpcom' ),
				'included_highlights'       => array(
					__( 'Unlimited responses, by email and in your dashboard', 'jetpack-mu-wpcom' ),
					__( 'Secure file uploads that keep harmful files off your server', 'jetpack-mu-wpcom' ),
					__( 'Multi-step forms with a progress bar', 'jetpack-mu-wpcom' ),
					__( 'Send responses to Google Sheets, Salesforce and other apps', 'jetpack-mu-wpcom' ),
				),
				'free_highlights'           => array(
					__( 'Unlimited responses, by email and in your dashboard', 'jetpack-mu-wpcom' ),
				),
				'paid_highlights'           => array(
					__( 'Secure file uploads that keep harmful files off your server', 'jetpack-mu-wpcom' ),
					__( 'Multi-step forms with a progress bar', 'jetpack-mu-wpcom' ),
					__( 'Fields that show or hide based on earlier answers', 'jetpack-mu-wpcom' ),
					__( 'Send responses to Google Sheets, Salesforce and other apps, or to a webhook', 'jetpack-mu-wpcom' ),
				),
			),
			// The WordPress.com site feature behind the Monetize page's ads check.
			'monetize'          => array(
				'paid_feature' => 'wordads',
			),
			// Every WordPress.com plan can run a paid newsletter, and the plan sets the fee, so no line names one.
			'newsletter'        => array(
				'paid_feature'        => 'recurring-payments',
				'free_highlights'     => array(
					__( 'No limit on subscribers or email sends', 'jetpack-mu-wpcom' ),
					__( 'Import up to 100 subscribers', 'jetpack-mu-wpcom' ),
					__( 'Subscribe forms and pop-ups to collect subscribers on your site', 'jetpack-mu-wpcom' ),
					__( 'New subscribers from the WordPress.com Reader', 'jetpack-mu-wpcom' ),
				),
				'paid_highlights'     => array(
					__( 'Import as many subscribers as you like', 'jetpack-mu-wpcom' ),
				),
				// Trial plans count as paying but keep the 100-subscriber import cap, so no import line.
				'included_highlights' => array(
					__( 'No limit on subscribers or email sends', 'jetpack-mu-wpcom' ),
					__( 'Subscribe forms and pop-ups to collect subscribers on your site', 'jetpack-mu-wpcom' ),
					__( 'New subscribers from the WordPress.com Reader', 'jetpack-mu-wpcom' ),
				),
			),
			// The WordPress.com site feature Podcast_Gate::has_product_access() checks.
			'podcast'           => array(
				'paid_feature' => 'podcasting',
			),
			// Jetpack's firewall doesn't run on WordPress.com, which has its own, so no line offers its rules or IP blocking.
			'protect-dashboard' => array(
				// Plans without the daily scan, such as Starter, see the free results, so they get the results copy.
				'long_description'          => apply_filters( 'jetpack_protect_dashboard_scan_upgrade_only', false ) ? __( 'WordPress.com scans your site every day, blocks login attacks automatically, and provides a firewall.', 'jetpack-mu-wpcom' ) : $results_copy,
				'included_long_description' => $results_copy,
				'free_highlights'           => array(
					__( 'Daily checks for known vulnerabilities', 'jetpack-mu-wpcom' ),
					__( 'Automatic blocking of login attacks', 'jetpack-mu-wpcom' ),
				),
				'paid_highlights'           => array(
					__( 'On-demand scans, detailed results, and scan history', 'jetpack-mu-wpcom' ),
					__( 'One-click fixes for most threats', 'jetpack-mu-wpcom' ),
					__( 'Instant email alerts when a threat is found', 'jetpack-mu-wpcom' ),
				),
				'included_highlights'       => array(
					__( 'Daily checks for known vulnerabilities', 'jetpack-mu-wpcom' ),
					__( 'Automatic blocking of login attacks', 'jetpack-mu-wpcom' ),
					__( 'Daily malware scanning with one-click fixes for most threats', 'jetpack-mu-wpcom' ),
					__( 'Instant email alerts when a threat is found', 'jetpack-mu-wpcom' ),
				),
			),
			// Plans include Classic Search, while the catalog's lines describe Instant Search, so list none.
			'search'            => array(
				'included_highlights' => array(),
			),
			// Custom messages, templates and share images start at Business, so list only what every plan shares.
			'social'            => array(
				'included_highlights' => array(
					__( 'Unlimited shares', 'jetpack-mu-wpcom' ),
					__( 'Automatic sharing when you publish', 'jetpack-mu-wpcom' ),
					__( 'Facebook, Instagram, Threads, Bluesky, LinkedIn and more', 'jetpack-mu-wpcom' ),
				),
			),
			// UTM, device, and region and city stats start at Premium, so list only what every plan shares.
			'stats'             => array(
				'included_highlights' => array(
					__( 'Views, visitors and top posts', 'jetpack-mu-wpcom' ),
					__( 'Referrers and visitor countries', 'jetpack-mu-wpcom' ),
				),
			),
			// Personal and Premium have no free VideoPress, so no line offers one. Videos share the plan's storage, which is far
			// below a terabyte, so no line names a size.
			'videopress'        => array(
				'long_description'          => __( 'Keep the focus on your videos with ad-free playback that fits your brand. VideoPress comes with the Business and Commerce plans.', 'jetpack-mu-wpcom' ),
				// Older Premium purchases include VideoPress too, so a site that has it reads no plan names.
				'included_long_description' => __( 'Keep the focus on your videos with ad-free playback that fits your brand. Drag and drop videos into the WordPress editor to get started.', 'jetpack-mu-wpcom' ),
				'included_highlights'       => array(
					__( 'Host unlimited videos', 'jetpack-mu-wpcom' ),
					__( 'Ad-free playback up to 4K', 'jetpack-mu-wpcom' ),
					__( 'Match the player to your brand', 'jetpack-mu-wpcom' ),
				),
				'free_highlights'           => array(),
				'paid_highlights'           => array(
					__( 'Host unlimited videos', 'jetpack-mu-wpcom' ),
					__( 'Ad-free playback up to 4K', 'jetpack-mu-wpcom' ),
					__( 'Match the player to your brand', 'jetpack-mu-wpcom' ),
				),
			),
		);
	}
}
