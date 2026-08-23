<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JobQueue {

	public static function schedule_job( string $job_type, string $dedupe_key, array $payload = array(), int $delay_seconds = 0, int $priority = 50 ) {
		$idempotency_key = Idempotency::generate_hash( $job_type, $dedupe_key );
		$available_at = date( 'Y-m-d H:i:s', time() + $delay_seconds );

		global $wpdb;
		$jobs_table = Database::get_table( 'jobs' );

		// Check if job already exists
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status FROM {$jobs_table} WHERE job_type = %s AND dedupe_key = %s",
				$job_type,
				$dedupe_key
			)
		);

		if ( $existing ) {
			return $existing->id;
		}

		$action_id = null;
		if ( function_exists( 'as_schedule_single_action' ) ) {
			$action_id = as_schedule_single_action(
				time() + $delay_seconds,
				'dbs_process_job',
				array( 'job_type' => $job_type, 'dedupe_key' => $dedupe_key ),
				'dbs_news'
			);
		}

		return Database::insert(
			'jobs',
			array(
				'job_type'        => $job_type,
				'dedupe_key'      => $dedupe_key,
				'idempotency_key' => $idempotency_key,
				'action_id'       => $action_id,
				'action_group'    => 'dbs_news',
				'priority'        => $priority,
				'payload_json'    => wp_json_encode( $payload ),
				'status'          => 'pending',
				'available_at'    => $available_at,
				'created_at'      => current_time( 'mysql', 1 ),
				'updated_at'      => current_time( 'mysql', 1 ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}
}
