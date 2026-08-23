<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CapabilityManager {

	public const CAP_MANAGE_NEWS     = 'manage_dbs_news';
	public const CAP_PUBLISH_NEWS    = 'publish_dbs_news';
	public const CAP_ADMIN_SETTINGS = 'administer_dbs_settings';

	public static function register_capabilities() {
		$admin_role = get_role( 'administrator' );
		if ( $admin_role ) {
			$admin_role->add_cap( self::CAP_MANAGE_NEWS );
			$admin_role->add_cap( self::CAP_PUBLISH_NEWS );
			$admin_role->add_cap( self::CAP_ADMIN_SETTINGS );
		}

		$editor_role = get_role( 'editor' );
		if ( $editor_role ) {
			$editor_role->add_cap( self::CAP_MANAGE_NEWS );
			$editor_role->add_cap( self::CAP_PUBLISH_NEWS );
		}
	}

	public static function current_user_can( string $capability ): bool {
		return current_user_can( $capability );
	}
}
