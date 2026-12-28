<?php
/**
 * Loads a freshly installed WordPress, on SQLite, with the plugin active.
 *
 * @package AnnualTargets
 */

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$root    = dirname( __DIR__, 2 );
$version = getenv( 'WP_VERSION' ) ? getenv( 'WP_VERSION' ) : 'latest';

define( 'ABSPATH', $root . '/.cache/wordpress-' . $version . '/' );
define( 'DB_NAME', 'tests' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'DB_DIR', $root . '/.cache/db-' . $version . '/' );
define( 'DB_FILE', 'tests.sqlite' );
define( 'WP_DEBUG', true );
define( 'WP_INSTALLING', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISABLE_WP_CRON', true );
foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $name ) {
	define( $name . '_KEY', 'tests' );
	define( $name . '_SALT', 'tests' );
}

// The project directory's only top-level PHP file is the plugin, so this loads it as a must-use plugin.
define( 'WPMU_PLUGIN_DIR', $root );

$_SERVER['HTTP_HOST']       = 'example.org';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

array_map( 'unlink', glob( DB_DIR . '*' ) );

$GLOBALS['table_prefix'] = 'wp_';
global $table_prefix;

require ABSPATH . 'wp-settings.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

// Installing would otherwise try to email the new administrator.
add_filter( 'pre_wp_mail', '__return_true' );
wp_install( 'Tests', 'admin', 'admin@example.org', true, '', 'password' );
wp_installing( false );

require __DIR__ . '/TestCase.php';
