<?php
/**
 * Plugin Name:       Annual Targets
 * Description:       Set a yearly goal for posts or words published, and track it on a page with blocks.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Aaron Jorbin
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       annual-targets
 *
 * @package AnnualTargets
 */

namespace AnnualTargets;

defined( 'ABSPATH' ) || exit;

const VERSION     = '0.1.0';
const PLUGIN_FILE = __FILE__;

require __DIR__ . '/includes/targets.php';
require __DIR__ . '/includes/blocks.php';
require __DIR__ . '/includes/admin.php';
require __DIR__ . '/includes/dashboard.php';

add_action( 'init', __NAMESPACE__ . '\register_target_post_type' );
add_action( 'init', __NAMESPACE__ . '\register_blocks' );
add_action( 'rest_api_init', __NAMESPACE__ . '\register_rest_routes' );

add_filter( 'comments_open', __NAMESPACE__ . '\close_target_discussion', 10, 2 );
add_filter( 'pings_open', __NAMESPACE__ . '\close_target_discussion', 10, 2 );

add_action( 'add_meta_boxes_' . POST_TYPE, __NAMESPACE__ . '\add_target_meta_boxes' );
add_action( 'save_post_' . POST_TYPE, __NAMESPACE__ . '\save_target_settings' );
add_action( 'save_post_post', __NAMESPACE__ . '\forget_word_count' );
add_action( 'clean_post_cache', __NAMESPACE__ . '\forget_totals_for_post', 10, 2 );
add_action( 'set_object_terms', __NAMESPACE__ . '\forget_totals' );
add_action( 'deleted_term_relationships', __NAMESPACE__ . '\forget_totals' );
add_action( 'clean_term_cache', __NAMESPACE__ . '\forget_totals' );
add_action( 'wp_dashboard_setup', __NAMESPACE__ . '\add_dashboard_widget' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\enqueue_admin_script' );
add_action( 'admin_post_annual_targets_create_page', __NAMESPACE__ . '\handle_create_landing_page' );
add_filter( 'manage_' . POST_TYPE . '_posts_columns', __NAMESPACE__ . '\target_columns' );
add_action( 'manage_' . POST_TYPE . '_posts_custom_column', __NAMESPACE__ . '\render_target_column', 10, 2 );
