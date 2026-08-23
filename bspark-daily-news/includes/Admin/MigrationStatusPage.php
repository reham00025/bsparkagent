<?php

namespace DBS\Admin;

use DBS\Core\MigrationManager;
use DBS\Core\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MigrationStatusPage {

	public static function render() {
		Security::check_capability( \DBS\Core\CapabilityManager::CAP_ADMIN_SETTINGS );

		$installed_version = MigrationManager::get_installed_version();
		$target_version    = MigrationManager::CURRENT_VERSION;

		global $wpdb;
		$tables = array(
			'sources', 'source_documents', 'articles', 'enrichments',
			'claims', 'jobs', 'events', 'logs'
		);
		?>
		<div class="wrap dbs-admin-wrap">
			<h1><?php esc_html_e( 'DailyBspark News Schema & Migration Status', 'bspark-daily-news' ); ?></h1>
			<p><?php printf( esc_html__( 'Installed Schema Version: %s (Target: %s)', 'bspark-daily-news' ), '<strong>' . esc_html( $installed_version ) . '</strong>', '<strong>' . esc_html( $target_version ) . '</strong>' ); ?></p>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Table Name', 'bspark-daily-news' ); ?></th>
						<th><?php esc_html_e( 'Status', 'bspark-daily-news' ); ?></th>
						<th><?php esc_html_e( 'Row Count', 'bspark-daily-news' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $tables as $tbl ) :
						$full_name = $wpdb->prefix . 'dbs_' . $tbl;
						$exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $full_name ) ) === $full_name;
						$count = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$full_name}" ) : 0;
					?>
						<tr>
							<td><code><?php echo esc_html( $full_name ); ?></code></td>
							<td><?php echo $exists ? '<span style="color:green;">✔ Installed</span>' : '<span style="color:red;">✖ Missing</span>'; ?></td>
							<td><?php echo esc_html( $count ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
