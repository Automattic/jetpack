<?php
/**
 * Jetpack Protect abilities: scan results and threats.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect\Abilities;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Protect\Dashboard;
use Automattic\Jetpack\Protect\Sections\Scan;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers Jetpack Protect abilities with the WordPress Abilities API.
 *
 * They read and act through the Scan section of the Protect page, so agents and the page always agree.
 *
 * @since 0.8.0
 */
class Protect_Abilities extends Registrar {

	/**
	 * Threats returned per page by default.
	 *
	 * @var int
	 */
	const PER_PAGE_DEFAULT = 20;

	/**
	 * The most threats returned per page.
	 *
	 * @var int
	 */
	const PER_PAGE_MAX = 100;

	/**
	 * Each severity label and the lowest score it covers, as the Protect page's `severity-badge.tsx` shows them.
	 *
	 * @var array<string, int>
	 */
	const SEVERITIES = array(
		'critical' => 5,
		'high'     => 3,
		'low'      => 0,
	);

	/**
	 * Threat statuses the abilities accept and return.
	 *
	 * @var string[]
	 */
	const STATUSES = array( 'active', 'ignored', 'fixed' );

	/**
	 * Threat types the abilities accept and return.
	 *
	 * @var string[]
	 */
	const TYPES = array( 'core', 'plugin', 'theme', 'file', 'database' );

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Returns the category slug this registrar owns.
	 *
	 * @return string
	 */
	public static function get_category_slug(): string {
		return 'jetpack-protect';
	}

	/**
	 * Returns the category definition passed to wp_register_ability_category().
	 *
	 * @return array
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack Protect" is a product name and should not be translated.
			'label'       => 'Jetpack Protect',
			'description' => 'Abilities for checking the site\'s security scan results, acting on the threats it found, and checking and changing its firewall settings.',
		);
	}

	/**
	 * Returns the ability specs this registrar owns as a [ slug => spec ] map.
	 *
	 * @return array<string, array>
	 */
	public static function get_abilities(): array {
		$meta = array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);

		$no_input = array(
			'type'                 => 'object',
			'default'              => array(),
			'additionalProperties' => false,
		);

		return array(
			'jetpack-protect/get-scan-status'    => array(
				'label'               => __( 'Get scan status', 'jetpack-protect-pkg' ),
				'description'         => 'Check whether the site is safe: the latest Jetpack Protect security scan result, with how many active threats (malware or vulnerabilities) it found by severity, when the site was last checked, and whether a scan is running and how far along it is. With a Jetpack Scan plan, Scan checks the site\'s files and database for malware and known vulnerabilities. Without one, Protect checks plugins, themes and WordPress core for known vulnerabilities once a day. Reads the result from WordPress.com each time and changes nothing.',
				'input_schema'        => $no_input,
				'output_schema'       => self::status_schema(),
				'execute_callback'    => array( __CLASS__, 'get_scan_status' ),
				'permission_callback' => array( Dashboard::class, 'can_manage_scan' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),
			'jetpack-protect/get-threats'        => array(
				'label'               => __( 'Get threats', 'jetpack-protect-pkg' ),
				'description'         => 'List the security threats Jetpack Protect found on the site, such as malware, vulnerable plugins or themes, a vulnerable WordPress version or suspicious database content, with what each one affects and the version that fixes it, when known. Active threats come from the latest scan. Ignored and fixed threats need a Jetpack Scan plan; without one, Protect finds only vulnerabilities in plugins, themes and WordPress core, and they have no severity. Changes nothing.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'status'   => array(
							'type'        => 'string',
							'enum'        => self::STATUSES,
							'default'     => 'active',
							'description' => 'active: found by the latest scan and not ignored. ignored: hidden by a site owner. fixed: fixed by Scan or removed from the site.',
						),
						'severity' => array(
							'type'        => 'string',
							'enum'        => array_keys( self::SEVERITIES ),
							'description' => 'Only threats of this severity. Threats without one, such as those from the free check, are left out.',
						),
						'type'     => array(
							'type'        => 'string',
							'enum'        => self::TYPES,
							'description' => 'Only threats in WordPress core, a plugin, a theme, another file, or the database.',
						),
						'id'       => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Only the threat with this id, among threats with the chosen status. An unknown id returns no threats.',
						),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => self::PER_PAGE_DEFAULT,
							'minimum' => 1,
							'maximum' => self::PER_PAGE_MAX,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total'   => array(
							'type'        => 'integer',
							'description' => 'How many threats match, on every page.',
						),
						'threats' => array(
							'type'  => 'array',
							'items' => self::threat_schema(),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_threats' ),
				'permission_callback' => array( Dashboard::class, 'can_manage_scan' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),
			'jetpack-protect/start-scan'         => array(
				'label'               => __( 'Start a scan', 'jetpack-protect-pkg' ),
				'description'         => 'Run, or start, a new Jetpack Protect security scan of the site. With a Jetpack Scan plan, this queues a scan on WordPress.com that checks files and the database for malware and known vulnerabilities. It runs in the background, can take a minute to show as running, and its results replace the scan status once it finishes. Without Scan, nothing is queued: Protect checks for vulnerabilities once a day, and this fetches the latest result. Returns the scan status.',
				'input_schema'        => $no_input,
				'output_schema'       => self::status_schema(
					array(
						'queued'          => array(
							'type'        => 'boolean',
							'description' => 'True when a new scan was queued.',
						),
						'already_running' => array(
							'type'        => 'boolean',
							'description' => 'True when no scan was queued because one is running or was requested less than a minute ago.',
						),
					)
				),
				'execute_callback'    => array( __CLASS__, 'start_scan' ),
				'permission_callback' => array( Dashboard::class, 'can_manage_scan' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				) + $meta,
			),
			'jetpack-protect/set-threat-ignored' => array(
				'label'               => __( 'Ignore or unignore a threat', 'jetpack-protect-pkg' ),
				'description'         => 'Ignore a threat Jetpack Scan found, or unignore (restore) an ignored one. An ignored threat stays on the site, but Protect stops reporting it as active until it is unignored. Asking again for the state a threat is already in changes nothing. Needs a Jetpack Scan plan, and the current user must be connected to WordPress.com, because the change is sent to WordPress.com as them.',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'      => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'The threat\'s id. Threats from the free check, without Scan, can\'t be ignored.',
						),
						'ignored' => array(
							'type'        => 'boolean',
							'description' => 'True to ignore the threat, false to unignore it.',
						),
					),
					'required'             => array( 'id', 'ignored' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => array( 'integer', 'string' ) ),
						'title'   => array( 'type' => array( 'string', 'null' ) ),
						'ignored' => array(
							'type'        => 'boolean',
							'description' => 'Whether the threat is ignored now.',
						),
						'changed' => array(
							'type'        => 'boolean',
							'description' => 'False when the threat was already in that state.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'set_threat_ignored' ),
				'permission_callback' => array( Dashboard::class, 'can_manage_scan' ),
				'meta'                => array(
					// Destructive, so site owners can let agents scan without letting them hide threats.
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				) + $meta,
			),
		);
	}

	/**
	 * Execute: the latest scan result.
	 *
	 * @return array|WP_Error
	 */
	public static function get_scan_status() {
		$state = self::get_fresh_state();
		if ( ! empty( $state['error'] ) ) {
			return self::data_unavailable();
		}

		return self::format_status( $state );
	}

	/**
	 * Execute: the threats matching the filters, a page at a time.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|WP_Error
	 */
	public static function get_threats( $input = null ) {
		$input    = (array) $input;
		$status   = in_array( $input['status'] ?? null, self::STATUSES, true ) ? $input['status'] : 'active';
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$per_page = min( self::PER_PAGE_MAX, max( 1, (int) ( $input['per_page'] ?? self::PER_PAGE_DEFAULT ) ) );

		$threats = self::get_threats_with_status( $status );
		if ( $threats instanceof WP_Error ) {
			return $threats;
		}

		$matches = array();
		foreach ( $threats as $threat ) {
			$threat = self::format_threat( $threat, $status );
			if (
				( ! isset( $input['id'] ) || (string) $input['id'] === (string) $threat['id'] )
				&& ( ! isset( $input['severity'] ) || $input['severity'] === $threat['severity'] )
				&& ( ! isset( $input['type'] ) || $input['type'] === $threat['type'] )
			) {
				$matches[] = $threat;
			}
		}

		return array(
			'total'   => count( $matches ),
			'threats' => array_slice( $matches, (int) min( count( $matches ), ( $page - 1 ) * $per_page ), $per_page ),
		);
	}

	/**
	 * Execute: queue a scan with a Scan plan, or fetch the latest free check result without one.
	 *
	 * @return array|WP_Error
	 */
	public static function start_scan() {
		$state    = self::get_fresh_state();
		$has_plan = (bool) $state['hasPlan'];
		// Without Scan nothing is queued, and a first check that hasn't run yet also reads as scanning.
		if ( $has_plan && empty( $state['error'] ) && ! empty( $state['scanning'] ) ) {
			return array(
				'queued'          => false,
				'already_running' => true,
			) + self::format_status( $state );
		}

		$started = did_action( 'jetpack_protect_dashboard_scan_started' );
		$report  = Scan::start_scan();
		if ( is_wp_error( $report ) ) {
			return self::prefix_error( $report );
		}

		$queued = did_action( 'jetpack_protect_dashboard_scan_started' ) > $started;
		// With a plan, start_scan() queues nothing only while a request from the last minute holds its lock.
		$already_running = $has_plan && ! $queued;
		if ( ! empty( $report['error'] ) ) {
			if ( ! $queued ) {
				return self::data_unavailable();
			}
			$report = $state;
		}
		if ( $queued || $already_running ) {
			// WordPress.com can take a minute to report a scan it was just asked for.
			$report['scanning'] = true;
		}

		return array(
			'queued'          => $queued,
			'already_running' => $already_running,
		) + self::format_status( array( 'hasPlan' => $has_plan ) + $report );
	}

	/**
	 * Execute: ignore or unignore a threat, unless it is already in that state.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|WP_Error
	 */
	public static function set_threat_ignored( $input = null ) {
		$id      = (string) ( $input['id'] ?? '' );
		$ignored = rest_sanitize_boolean( $input['ignored'] ?? false );

		$allowed = $ignored ? Scan::can_ignore_threats() : Scan::can_act_on_threats();
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? self::prefix_error( $allowed ) : new WP_Error( 'jetpack_protect_forbidden', __( 'Only administrators can ignore or unignore threats.', 'jetpack-protect-pkg' ), array( 'status' => 403 ) );
		}

		if ( ! ( new Connection_Manager() )->is_user_connected() ) {
			return new WP_Error(
				'jetpack_protect_user_not_connected',
				__( 'Ignoring or unignoring a threat is sent to WordPress.com as the current user, who isn’t connected to it. They can connect their account from the Jetpack dashboard, then retry.', 'jetpack-protect-pkg' ),
				array( 'status' => 403 )
			);
		}

		$found = self::find_threat( $id );
		// The report and history are cached for minutes, so confirm "not found" or "no change" with fresh ones.
		if ( ! is_wp_error( $found ) && ( null === $found || ( 'ignored' === $found['status'] ) === $ignored ) ) {
			$found = self::find_threat( $id, true );
		}
		if ( $found instanceof WP_Error ) {
			return $found;
		}
		if ( null === $found ) {
			return new WP_Error(
				'jetpack_protect_threat_not_found',
				__( 'The site has no threat with this id. List the site’s active and ignored threats to find it.', 'jetpack-protect-pkg' ),
				array( 'status' => 404 )
			);
		}
		if ( 'fixed' === $found['status'] ) {
			return new WP_Error(
				'jetpack_protect_threat_fixed',
				__( 'This threat is fixed, so it can’t be ignored or unignored.', 'jetpack-protect-pkg' ),
				array( 'status' => 400 )
			);
		}

		$changed = ( 'ignored' === $found['status'] ) !== $ignored;
		if ( $changed ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_param( 'id', (int) $found['threat']['id'] );
			$result = $ignored ? Scan::ignore_threat( $request ) : Scan::unignore_threat( $request );
			if ( is_wp_error( $result ) ) {
				return self::prefix_error( $result );
			}
		}

		return array(
			'id'      => $found['threat']['id'],
			'title'   => $found['threat']['title'] ?? null,
			'ignored' => $ignored,
			'changed' => $changed,
		);
	}

	/**
	 * The threats with one status, as the Protect page shapes them.
	 *
	 * @param string $status One of STATUSES.
	 * @param bool   $fresh  Fetch the report from WordPress.com instead of the cache.
	 * @return array|WP_Error
	 */
	private static function get_threats_with_status( $status, $fresh = false ) {
		if ( 'active' === $status ) {
			$state = $fresh ? self::get_fresh_state() : ( new Scan() )->get_state();
			return empty( $state['error'] ) ? (array) $state['threats'] : self::data_unavailable();
		}

		if ( ! Dashboard::has_scan_plan() ) {
			return new WP_Error(
				'jetpack_protect_scan_plan_required',
				__( 'Only Jetpack Scan keeps a record of ignored and fixed threats. Without it, list the active threats.', 'jetpack-protect-pkg' ),
				array( 'status' => 403 )
			);
		}

		$history = Scan::get_history_threats();
		if ( is_wp_error( $history ) ) {
			return self::data_unavailable();
		}

		return array_filter(
			$history,
			function ( $threat ) use ( $status ) {
				return $status === ( $threat['status'] ?? null );
			}
		);
	}

	/**
	 * A threat from the latest scan or from Scan's history, and its status.
	 *
	 * @param string $id    The threat id.
	 * @param bool   $fresh Fetch the report and history from WordPress.com instead of the caches.
	 * @return array{threat: array, status: string}|WP_Error|null Null when the site has no such threat.
	 */
	private static function find_threat( $id, $fresh = false ) {
		if ( $fresh ) {
			delete_transient( Scan::HISTORY_CACHE );
		}
		foreach ( self::STATUSES as $status ) {
			$threats = self::get_threats_with_status( $status, $fresh );
			if ( $threats instanceof WP_Error ) {
				return $threats;
			}
			foreach ( $threats as $threat ) {
				if ( (string) ( $threat['id'] ?? '' ) === $id ) {
					return compact( 'threat', 'status' );
				}
			}
		}

		return null;
	}

	/**
	 * The Scan section's report fetched again from WordPress.com, as the Protect page reads it while a scan runs.
	 *
	 * @return array The report, with `hasPlan`.
	 */
	private static function get_fresh_state() {
		return array( 'hasPlan' => Dashboard::has_scan_plan() ) + Scan::get_scan();
	}

	/**
	 * Shape the Scan section's state for agents.
	 *
	 * @param array $state The Scan section's state or report, with `hasPlan`.
	 * @return array
	 */
	private static function format_status( array $state ) {
		$checks_enabled = false !== ( $state['checksEnabled'] ?? true );
		$scanning       = ! empty( $state['scanning'] );
		$last_checked   = empty( $state['lastChecked'] ) ? false : strtotime( $state['lastChecked'] . ' UTC' );

		if ( ! $checks_enabled ) {
			$scan_state = 'disabled';
		} else {
			$scan_state = $scanning ? 'scanning' : 'idle';
		}

		$counts = null;
		if ( $checks_enabled && $last_checked && isset( $state['threats'] ) ) {
			$counts = array(
				'total'    => 0,
				'critical' => 0,
				'high'     => 0,
				'low'      => 0,
				'fixable'  => 0,
			);
			foreach ( (array) $state['threats'] as $threat ) {
				$severity = self::get_severity_label( $threat['severity'] ?? null );
				++$counts['total'];
				if ( $severity ) {
					++$counts[ $severity ];
				}
				if ( ! empty( $threat['fixable'] ) ) {
					++$counts['fixable'];
				}
			}
		}

		return array(
			'has_scan_plan' => ! empty( $state['hasPlan'] ),
			'state'         => $scan_state,
			'last_scan'     => $last_checked || ! empty( $state['lastScanFailed'] ) ? array(
				'checked_at' => $last_checked ? gmdate( DATE_ATOM, $last_checked ) : null,
				'error'      => ! empty( $state['lastScanFailed'] ),
			) : null,
			'current_scan'  => $scanning ? array( 'progress' => $state['progress'] ?? null ) : null,
			'threat_counts' => $counts,
			'coverage'      => isset( $state['pluginsInstalled'] ) ? array(
				'plugins_checked'   => (int) $state['pluginsChecked'],
				'plugins_installed' => (int) $state['pluginsInstalled'],
				'themes_checked'    => (int) $state['themesChecked'],
				'themes_installed'  => (int) $state['themesInstalled'],
			) : null,
			'protect_url'   => admin_url( 'admin.php?page=' . Dashboard::MENU_SLUG ),
		);
	}

	/**
	 * Shape one threat, as the Protect page formats it, for agents.
	 *
	 * @param array  $threat A threat from Dashboard_Threats::format().
	 * @param string $status One of STATUSES.
	 * @return array
	 */
	private static function format_threat( array $threat, $status ) {
		$extension = $threat['extension'] ?? null;

		return array(
			'id'              => $threat['id'] ?? null,
			'title'           => $threat['title'] ?? null,
			'description'     => $threat['description'] ?? null,
			'signature'       => $threat['signature'] ?? null,
			'status'          => $status,
			'severity'        => self::get_severity_label( $threat['severity'] ?? null ),
			'type'            => self::get_threat_type( $threat ),
			'first_detected'  => $threat['firstDetected'] ?? null,
			'fixed_on'        => $threat['fixedOn'] ?? null,
			'fixed_in'        => $threat['fixedIn'] ?? null,
			// History keeps the fixer of a threat that is already fixed.
			'fixable'         => 'fixed' !== $status && ! empty( $threat['fixable'] ),
			'extension'       => $extension ? array(
				'slug'    => $extension['slug'] ?? null,
				'name'    => $extension['name'] ?? null,
				'version' => $extension['version'] ?? null,
				'state'   => $extension['state'] ?? null,
			) : null,
			'filename'        => $threat['filename'] ?? null,
			'table'           => $threat['database']['table'] ?? null,
			'vulnerabilities' => array_map(
				function ( $vulnerability ) {
					return array(
						'title' => $vulnerability['title'] ?? null,
						'url'   => $vulnerability['source'] ?? null,
					);
				},
				(array) ( $threat['vulnerabilities'] ?? array() )
			),
		);
	}

	/**
	 * What a threat is in.
	 *
	 * @param array $threat A threat from Dashboard_Threats::format().
	 * @return string|null One of TYPES, or null when Scan doesn't say.
	 */
	private static function get_threat_type( array $threat ) {
		if ( 'Vulnerable.WP.Core' === ( $threat['signature'] ?? null ) ) {
			return 'core';
		}
		$extension_types = array(
			'core'    => 'core',
			'plugins' => 'plugin',
			'themes'  => 'theme',
		);
		$type            = $extension_types[ $threat['extension']['type'] ?? '' ] ?? null;
		if ( $type ) {
			return $type;
		}
		if ( ! empty( $threat['filename'] ) ) {
			return 'file';
		}
		return empty( $threat['database'] ) ? null : 'database';
	}

	/**
	 * A severity score's label.
	 *
	 * @param mixed $severity The score, 0 to 10, or null when the threat has none.
	 * @return string|null One of the SEVERITIES keys, or null.
	 */
	private static function get_severity_label( $severity ) {
		if ( ! is_numeric( $severity ) ) {
			return null;
		}
		foreach ( self::SEVERITIES as $label => $minimum ) {
			if ( $severity >= $minimum ) {
				return $label;
			}
		}
		return 'low';
	}

	/**
	 * The error for a scan result WordPress.com didn't return.
	 *
	 * @return WP_Error
	 */
	private static function data_unavailable() {
		return new WP_Error(
			'jetpack_protect_scan_data_unavailable',
			__( 'WordPress.com didn’t return the site’s scan results. Try again in a few minutes.', 'jetpack-protect-pkg' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * A Scan section error, with its code in the abilities' `jetpack_protect_` vocabulary.
	 *
	 * @param WP_Error $error The error.
	 * @return WP_Error
	 */
	private static function prefix_error( WP_Error $error ) {
		return new WP_Error( 'jetpack_protect_' . $error->get_error_code(), $error->get_error_message(), $error->get_error_data() );
	}

	/**
	 * The output schema of the scan status, plus any extra properties.
	 *
	 * @param array $extra Extra properties, listed first.
	 * @return array
	 */
	private static function status_schema( array $extra = array() ) {
		$nullable_object = array( 'object', 'null' );

		return array(
			'type'       => 'object',
			'properties' => $extra + array(
				'has_scan_plan' => array(
					'type'        => 'boolean',
					'description' => 'True with a Jetpack Scan plan; false when only the free daily vulnerability check runs.',
				),
				'state'         => array(
					'type'        => 'string',
					'enum'        => array( 'idle', 'scanning', 'disabled' ),
					'description' => 'idle: no scan is running. scanning: a scan is running or setting up. disabled: the site owner turned the free daily check off.',
				),
				'last_scan'     => array(
					'type'        => $nullable_object,
					'description' => 'The most recent check. Null before the first one.',
					'properties'  => array(
						'checked_at' => array( 'type' => array( 'string', 'null' ) ),
						'error'      => array(
							'type'        => 'boolean',
							'description' => 'True when it ended in an error.',
						),
					),
				),
				'current_scan'  => array(
					'type'       => $nullable_object,
					'properties' => array(
						'progress' => array(
							'type'        => array( 'integer', 'null' ),
							'description' => 'Percent done.',
						),
					),
				),
				'threat_counts' => array(
					'type'        => $nullable_object,
					'description' => 'Active threats. Null before the first check finishes, or while the check is disabled. Threats from the free check have no severity, so critical, high and low can add up to less than total.',
					'properties'  => array(
						'total'    => array( 'type' => 'integer' ),
						'critical' => array( 'type' => 'integer' ),
						'high'     => array( 'type' => 'integer' ),
						'low'      => array( 'type' => 'integer' ),
						'fixable'  => array(
							'type'        => 'integer',
							'description' => 'How many Jetpack Scan can fix automatically.',
						),
					),
				),
				'coverage'      => array(
					'type'        => $nullable_object,
					'description' => 'How many installed plugins and themes the last check covered at their current version.',
					'properties'  => array(
						'plugins_checked'   => array( 'type' => 'integer' ),
						'plugins_installed' => array( 'type' => 'integer' ),
						'themes_checked'    => array( 'type' => 'integer' ),
						'themes_installed'  => array( 'type' => 'integer' ),
					),
				),
				'protect_url'   => array(
					'type'        => 'string',
					'description' => 'The Protect page in wp-admin, where the site owner sees and fixes threats.',
				),
			),
		);
	}

	/**
	 * The output schema of one threat.
	 *
	 * @return array
	 */
	private static function threat_schema() {
		$nullable_string = array( 'string', 'null' );

		return array(
			'type'       => 'object',
			'properties' => array(
				'id'              => array( 'type' => array( 'integer', 'string' ) ),
				'title'           => array( 'type' => $nullable_string ),
				'description'     => array( 'type' => $nullable_string ),
				'signature'       => array(
					'type'        => $nullable_string,
					'description' => 'The detection signature, such as `Vulnerable.WP.Extension`.',
				),
				'status'          => array(
					'type' => 'string',
					'enum' => self::STATUSES,
				),
				'severity'        => array(
					'type' => $nullable_string,
					'enum' => array_merge( array_keys( self::SEVERITIES ), array( null ) ),
				),
				'type'            => array(
					'type' => $nullable_string,
					'enum' => array_merge( self::TYPES, array( null ) ),
				),
				'first_detected'  => array( 'type' => $nullable_string ),
				'fixed_on'        => array( 'type' => $nullable_string ),
				'fixed_in'        => array(
					'type'        => $nullable_string,
					'description' => 'The plugin, theme or WordPress version that fixes a vulnerability.',
				),
				'fixable'         => array(
					'type'        => 'boolean',
					'description' => 'True when Jetpack Scan can fix it automatically.',
				),
				'extension'       => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'The plugin, theme or WordPress core the threat is in.',
					'properties'  => array(
						'slug'    => array( 'type' => $nullable_string ),
						'name'    => array( 'type' => $nullable_string ),
						'version' => array( 'type' => $nullable_string ),
						'state'   => array(
							'type'        => $nullable_string,
							'description' => 'active, inactive, or parent for the active theme\'s parent. Null when unknown, such as when it is no longer installed.',
						),
					),
				),
				'filename'        => array( 'type' => $nullable_string ),
				'table'           => array(
					'type'        => $nullable_string,
					'description' => 'The database table, for a threat in the database.',
				),
				'vulnerabilities' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'title' => array( 'type' => $nullable_string ),
							'url'   => array( 'type' => $nullable_string ),
						),
					),
				),
			),
		);
	}
}
