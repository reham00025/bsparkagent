<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBS_Activator {

	public static function activate() {
		require_once DBS_PATH . 'includes/Core/MigrationManager.php';
		\DBS\Core\MigrationManager::migrate();

		require_once DBS_PATH . 'includes/Core/CapabilityManager.php';
		\DBS\Core\CapabilityManager::register_capabilities();

		if ( ! wp_next_scheduled( 'dbs_cron_cleanup_event' ) ) {
			wp_schedule_event( time(), 'daily', 'dbs_cron_cleanup_event' );
		}

		flush_rewrite_rules();
	}
}
