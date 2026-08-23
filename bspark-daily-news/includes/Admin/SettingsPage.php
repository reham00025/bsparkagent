<?php

namespace DBS\Admin;

use DBS\Core\Config;
use DBS\Core\Security;
use DBS\Ingestion\SourceManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {

	public static function render() {
		Security::check_capability( \DBS\Core\CapabilityManager::CAP_ADMIN_SETTINGS );

		if ( isset( $_POST['dbs_save_settings'] ) && check_admin_referer( 'dbs_save_settings_nonce' ) ) {
			Config::set( 'gemini_api_key', sanitize_text_field( $_POST['gemini_api_key'] ?? '' ) );
			Config::set( 'gemini_model', sanitize_text_field( $_POST['gemini_model'] ?? 'gemini-1.5-flash' ) );
			Config::set( 'daily_token_limit', (int) ( $_POST['daily_token_limit'] ?? 100000 ) );
			echo '<div class="updated"><p>' . esc_html__( 'Settings saved.', 'bspark-daily-news' ) . '</p></div>';
		}

		if ( isset( $_POST['dbs_add_source'] ) && check_admin_referer( 'dbs_add_source_nonce' ) ) {
			SourceManager::add_source( array(
				'name'               => sanitize_text_field( $_POST['source_name'] ),
				'endpoint'           => esc_url_raw( $_POST['source_endpoint'] ),
				'license_policy'     => sanitize_text_field( $_POST['license_policy'] ),
				'max_excerpt_chars'  => (int) $_POST['max_excerpt_chars'],
			) );
			echo '<div class="updated"><p>' . esc_html__( 'Source added successfully.', 'bspark-daily-news' ) . '</p></div>';
		}

		$api_key = Config::get( 'gemini_api_key', '' );
		$model   = Config::get( 'gemini_model', 'gemini-1.5-flash' );
		$budget  = Config::get( 'daily_token_limit', 100000 );
		$sources = SourceManager::get_active_sources();
		?>
		<div class="wrap dbs-admin-wrap">
			<h1><?php esc_html_e( 'DailyBspark News Settings & Sources', 'bspark-daily-news' ); ?></h1>

			<div class="dbs-settings-section">
				<h2><?php esc_html_e( 'Gemini AI Configuration & Cost Controller', 'bspark-daily-news' ); ?></h2>
				<form method="post">
					<?php wp_nonce_field( 'dbs_save_settings_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th><label for="gemini_api_key"><?php esc_html_e( 'Gemini API Key', 'bspark-daily-news' ); ?></label></th>
							<td><input type="password" name="gemini_api_key" id="gemini_api_key" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th><label for="gemini_model"><?php esc_html_e( 'Gemini Model', 'bspark-daily-news' ); ?></label></th>
							<td>
								<select name="gemini_model" id="gemini_model">
									<option value="gemini-1.5-flash" <?php selected( $model, 'gemini-1.5-flash' ); ?>>Gemini 1.5 Flash</option>
									<option value="gemini-1.5-pro" <?php selected( $model, 'gemini-1.5-pro' ); ?>>Gemini 1.5 Pro</option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="daily_token_limit"><?php esc_html_e( 'Daily Token Limit', 'bspark-daily-news' ); ?></label></th>
							<td><input type="number" name="daily_token_limit" id="daily_token_limit" value="<?php echo esc_attr( $budget ); ?>" class="regular-text" /></td>
						</tr>
					</table>
					<p class="submit"><input type="submit" name="dbs_save_settings" class="button button-primary" value="<?php esc_attr_e( 'Save AI Settings', 'bspark-daily-news' ); ?>" /></p>
				</form>
			</div>

			<div class="dbs-settings-section">
				<h2><?php esc_html_e( 'Configured RSS/Atom News Sources', 'bspark-daily-news' ); ?></h2>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Source Name', 'bspark-daily-news' ); ?></th>
							<th><?php esc_html_e( 'Endpoint URL', 'bspark-daily-news' ); ?></th>
							<th><?php esc_html_e( 'Licensing Policy', 'bspark-daily-news' ); ?></th>
							<th><?php esc_html_e( 'Max Excerpt Chars', 'bspark-daily-news' ); ?></th>
							<th><?php esc_html_e( 'Status', 'bspark-daily-news' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $sources ) ) : ?>
							<tr><td colspan="5"><?php esc_html_e( 'No sources configured yet.', 'bspark-daily-news' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $sources as $src ) : ?>
								<tr>
									<td><?php echo esc_html( $src->name ); ?></td>
									<td><code><?php echo esc_html( $src->endpoint ); ?></code></td>
									<td><span class="dbs-badge"><?php echo esc_html( $src->license_policy ); ?></span></td>
									<td><?php echo esc_html( $src->max_excerpt_chars ); ?></td>
									<td><?php echo esc_html( $src->status ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<h3><?php esc_html_e( 'Add New Source', 'bspark-daily-news' ); ?></h3>
				<form method="post">
					<?php wp_nonce_field( 'dbs_add_source_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th><label for="source_name"><?php esc_html_e( 'Source Name', 'bspark-daily-news' ); ?></label></th>
							<td><input type="text" name="source_name" id="source_name" required class="regular-text" /></td>
						</tr>
						<tr>
							<th><label for="source_endpoint"><?php esc_html_e( 'Endpoint URL (HTTPS)', 'bspark-daily-news' ); ?></label></th>
							<td><input type="url" name="source_endpoint" id="source_endpoint" required class="regular-text" /></td>
						</tr>
						<tr>
							<th><label for="license_policy"><?php esc_html_e( 'Licensing Policy', 'bspark-daily-news' ); ?></label></th>
							<td>
								<select name="license_policy" id="license_policy">
									<option value="excerpt_allowed">Excerpt Allowed</option>
									<option value="metadata_only">Metadata Only</option>
									<option value="full_text_allowed">Full Text Allowed</option>
									<option value="do_not_republish">Do Not Republish</option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="max_excerpt_chars"><?php esc_html_e( 'Max Excerpt Chars', 'bspark-daily-news' ); ?></label></th>
							<td><input type="number" name="max_excerpt_chars" id="max_excerpt_chars" value="500" class="regular-text" /></td>
						</tr>
					</table>
					<p class="submit"><input type="submit" name="dbs_add_source" class="button button-primary" value="<?php esc_attr_e( 'Add Source', 'bspark-daily-news' ); ?>" /></p>
				</form>
			</div>
		</div>
		<?php
	}
}
