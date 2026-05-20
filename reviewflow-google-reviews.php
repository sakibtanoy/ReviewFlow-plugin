<?php
/**
 * Plugin Name:       ReviewFlow - Premium Google Reviews Marquee
 * Plugin URI:        https://example.com/reviewflow-google-reviews
 * Description:       Fetches and caches Google Reviews via your secure private Node.js backend server and displays them in a gorgeous dual-row marquee.
 * Version:           1.0.4
 * Author:            Sakib Shahriar Tanoy
 * License:           GPL-2.0+
 * Text Domain:       reviewflow-google-reviews
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define Constants
define( 'REVIEWFLOW_VERSION', '1.0.4' );
define( 'REVIEWFLOW_DB_VERSION', '1.0.4' );
define( 'REVIEWFLOW_PATH', plugin_dir_path( __FILE__ ) );
define( 'REVIEWFLOW_URL', plugin_dir_url( __FILE__ ) );

// Include necessary files
require_once REVIEWFLOW_PATH . 'includes/class-reviewflow-db.php';
require_once REVIEWFLOW_PATH . 'includes/class-reviewflow-api.php';
require_once REVIEWFLOW_PATH . 'includes/class-reviewflow-admin.php';
require_once REVIEWFLOW_PATH . 'includes/class-reviewflow-frontend.php';

/**
 * Register Custom Weekly WP-Cron Schedule
 */
add_filter( 'cron_schedules', 'reviewflow_add_weekly_cron_schedule' );
function reviewflow_add_weekly_cron_schedule( $schedules ) {
    $schedules['weekly_interval'] = array(
        'interval' => 7 * 24 * 60 * 60, // 7 days in seconds
        'display'  => __( 'Once Weekly', 'reviewflow-google-reviews' )
    );
    return $schedules;
}

/**
 * Plugin Activation
 */
function reviewflow_activate() {
    // 1. Create/Update database tables
    ReviewFlow_DB::create_tables();

    // 2. Schedule weekly sync cron job
    if ( ! wp_next_scheduled( 'reviewflow_weekly_sync_event' ) ) {
        wp_schedule_event( time(), 'weekly_interval', 'reviewflow_weekly_sync_event' );
    }

    // 3. Pre-fill your default developer license key (if applicable)
    add_option( 'reviewflow_license_key', '' );
}
register_activation_hook( __FILE__, 'reviewflow_activate' );

/**
 * Plugin Deactivation
 */
function reviewflow_deactivate() {
    // Clear scheduled cron job
    $timestamp = wp_next_scheduled( 'reviewflow_weekly_sync_event' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'reviewflow_weekly_sync_event' );
    }
}
register_deactivation_hook( __FILE__, 'reviewflow_deactivate' );

/**
 * Hook the Weekly Sync Action
 */
add_action( 'reviewflow_weekly_sync_event', 'reviewflow_run_weekly_sync' );
function reviewflow_run_weekly_sync() {
    $api = new ReviewFlow_API();
    $api->sync_reviews();
}

/**
 * Initialize Plugin Components
 */
function reviewflow_init() {
    // Check if database version needs upgrade
    $db_version = get_option( 'reviewflow_db_version', '0' );
    if ( version_compare( $db_version, REVIEWFLOW_DB_VERSION, '<' ) ) {
        ReviewFlow_DB::create_tables();
    }

    // Instantiate core classes
    new ReviewFlow_Admin();
    new ReviewFlow_Frontend();
}
add_action( 'plugins_loaded', 'reviewflow_init' );
