<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DBS_Deactivator {

	public static function deactivate() {
		$timestamp = wp_next_scheduled( 'dbs_cron_cleanup_event' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'dbs_cron_cleanup_event' );
		}

		flush_rewrite_rules();
	}
}
