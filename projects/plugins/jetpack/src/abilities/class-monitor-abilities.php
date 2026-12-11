<?php
/**
 * Jetpack Monitor Abilities Registration.
 *
 * @deprecated $$next-version$$
 * The class now lives within the Downtime monitoring module directory.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

// A stale autoloader classmap can still send Monitor_Abilities here right after an upgrade.
require_once JETPACK__PLUGIN_DIR . 'modules/monitor/abilities/class-monitor-abilities.php';

_deprecated_file( 'src/abilities/class-monitor-abilities.php', 'jetpack-$$next-version$$', 'modules/monitor/abilities/class-monitor-abilities.php' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
