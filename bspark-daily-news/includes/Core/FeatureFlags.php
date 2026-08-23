<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FeatureFlags {

	public static function is_enabled( string $feature ): bool {
		$defaults = array(
			'ai_enrichment'       => true,
			'evidence_validation' => true,
			'auto_takedown'       => true,
			'sitemap_expansion'  => false,
			'social_distribution' => false,
			'elementor_widgets'   => false,
		);

		$flags = get_option( 'dbs_feature_flags', $defaults );
		return ! empty( $flags[ $feature ] );
	}
}
