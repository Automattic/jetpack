<?php
/**
 * Bootstrap.
 *
 * @package automattic/jetpack-flow
 */

/**
 * Include the composer autoloader.
 */
require_once __DIR__ . '/../../vendor/autoload.php';

if ( empty( $_SERVER['SCRIPT_FILENAME'] ) ) {
	$_SERVER['SCRIPT_FILENAME'] = __FILE__;
}

define( 'AUTH_KEY', 'flow-tests' );

// The run queue relies on real queries and conditional updates.
\Automattic\Jetpack\Test_Environment::init( 'flow', 'sqlite' );

// WorDBless creates the default roles only without SQLite.
require_once ABSPATH . 'wp-admin/includes/schema.php';
populate_roles();

// Creates its tables. WorDBless has fired `plugins_loaded` and `init`, so it starts at once.
require_once __DIR__ . '/../../vendor/woocommerce/action-scheduler/action-scheduler.php';
// The SQLite translation cannot read the query that logs these.
remove_all_actions( 'action_scheduler_bulk_cancel_actions' );

// WorDBless starts its replacements for the database after the first test, which would keep the second one's data in memory.
$jetpack_flow_hooks = array_map( static fn( $hook ) => clone $hook, $GLOBALS['wp_filter'] );
foreach ( array( 'Options', 'Posts', 'PostMeta', 'Users', 'UserMeta' ) as $jetpack_flow_class ) {
	call_user_func( array( "WorDBless\\$jetpack_flow_class", 'init' ) );
}
$GLOBALS['wp_filter'] = $jetpack_flow_hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
