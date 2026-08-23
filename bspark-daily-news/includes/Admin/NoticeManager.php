<?php

namespace DBS\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NoticeManager {

	public function __construct() {
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
	}

	public function render_notices() {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			echo '<div class="notice notice-warning is-dismissible">';
			echo '<p><strong>' . esc_html__( 'DailyBspark News Automator Alert:', 'bspark-daily-news' ) . '</strong> ' .
				esc_html__( 'Action Scheduler plugin or library was not detected. The plugin will operate in degraded single-batch execution mode.', 'bspark-daily-news' ) . '</p>';
			echo '</div>';
		}
	}
}
