<?php

namespace DBS\Admin;

use DBS\Core\CapabilityManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminMenu {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menus() {
		add_menu_page(
			__( 'DailyBspark News', 'bspark-daily-news' ),
			__( 'DailyBspark News', 'bspark-daily-news' ),
			CapabilityManager::CAP_MANAGE_NEWS,
			'dbs-news',
			array( EditorialPage::class, 'render' ),
			'dashicons-newspaper',
			30
		);

		add_submenu_page(
			'dbs-news',
			__( 'Review Queue', 'bspark-daily-news' ),
			__( 'Review Queue', 'bspark-daily-news' ),
			CapabilityManager::CAP_MANAGE_NEWS,
			'dbs-news',
			array( EditorialPage::class, 'render' )
		);

		add_submenu_page(
			'dbs-news',
			__( 'Sources & Settings', 'bspark-daily-news' ),
			__( 'Sources & Settings', 'bspark-daily-news' ),
			CapabilityManager::CAP_ADMIN_SETTINGS,
			'dbs-settings',
			array( SettingsPage::class, 'render' )
		);

		add_submenu_page(
			'dbs-news',
			__( 'Migration Ledger', 'bspark-daily-news' ),
			__( 'Migration Ledger', 'bspark-daily-news' ),
			CapabilityManager::CAP_ADMIN_SETTINGS,
			'dbs-migration',
			array( MigrationStatusPage::class, 'render' )
		);
	}

	public function enqueue_assets( $hook ) {
		if ( ! str_contains( $hook, 'dbs-' ) ) {
			return;
		}

		wp_enqueue_style( 'dbs-admin-css', DBS_URL . 'assets/css/admin.css', array(), DBS_VERSION );
		wp_enqueue_script( 'dbs-admin-js', DBS_URL . 'assets/js/admin-review.js', array( 'jquery' ), DBS_VERSION, true );
		wp_localize_script( 'dbs-admin-js', 'dbsAdmin', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'dbs_admin_nonce' ),
		) );
	}
}
