<?php
/**
 * Plugin Name: DailyBspark News Automator
 * Plugin URI: https://dailybspark.com
 * Description: Production-grade, security-hardened WordPress plugin built for trusted news ingestion, copyright-compliant source provenance, Gemini AI-assisted drafting with independent claim verification, editorial human approval, and reliable WordPress post creation.
 * Version: 1.0.0
 * Author: DailyBspark Team
 * Text Domain: bspark-daily-news
 * Domain Path: /languages
 * License: GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DBS_VERSION', '1.0.0' );
define( 'DBS_MIN_PHP_VERSION', '8.0' );
define( 'DBS_MIN_WP_VERSION', '6.0' );
define( 'DBS_FILE', __FILE__ );
define( 'DBS_PATH', plugin_dir_path( __FILE__ ) );
define( 'DBS_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'DBS_DEV_MODE' ) ) {
	define( 'DBS_DEV_MODE', false );
}

require_once DBS_PATH . 'includes/class-dbs-autoloader.php';
DBS_Autoloader::register();

register_activation_hook( __FILE__, array( 'DBS_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DBS_Deactivator', 'deactivate' ) );

// Register Action Scheduler Background Job Queue Listener
add_action( 'dbs_process_job', function( $job_type, $dedupe_key ) {
	global $wpdb;
	$jobs_table = \DBS\Core\Database::get_table( 'jobs' );
	$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$jobs_table} WHERE job_type = %s AND dedupe_key = %s", $job_type, $dedupe_key ) );

	if ( ! $job || $job->status === 'completed' ) {
		return;
	}

	$wpdb->update( $jobs_table, array( 'status' => 'running', 'started_at' => current_time( 'mysql', 1 ) ), array( 'id' => $job->id ) );

	if ( $job_type === 'fetch_source' && ! empty( $job->source_id ) ) {
		$res = \DBS\Ingestion\IngestionEngine::process_source( (int) $job->source_id );
		$status = $res['success'] ? 'completed' : 'failed';
		$wpdb->update( $jobs_table, array(
			'status'      => $status,
			'finished_at' => current_time( 'mysql', 1 ),
			'last_error_message' => $res['error'] ?? null,
		), array( 'id' => $job->id ) );
	}
}, 10, 2 );

// Register Cron Retention Cleanup Listener
add_action( 'dbs_cron_cleanup_event', array( '\DBS\Core\RetentionManager', 'purge_expired_records' ) );

function dbs_init_plugin() {
	if ( is_admin() ) {
		new \DBS\Admin\AdminMenu();
		new \DBS\Admin\NoticeManager();
	}
	new \DBS\Frontend\ShortcodeManager();
	new \DBS\Seo\SchemaGenerator();
}
add_action( 'plugins_loaded', 'dbs_init_plugin' );
