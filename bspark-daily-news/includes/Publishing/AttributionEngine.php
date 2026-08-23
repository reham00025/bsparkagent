<?php

namespace DBS\Publishing;

use DBS\Ingestion\SourceManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AttributionEngine {

	public static function generate_attribution_html( int $source_id, string $canonical_url, string $author_raw = '' ): string {
		$source = SourceManager::get_source( $source_id );
		if ( ! $source ) {
			return '';
		}

		$site_name = esc_html( $source->name );
		$clean_url = esc_url( $canonical_url );

		$template = $source->attribution_template;
		if ( empty( $template ) ) {
			$template = 'Originally published on {site_name}. Read full original report at <a href="{canonical_url}" target="_blank" rel="noopener noreferrer">{canonical_url}</a>.';
		}

		$html = str_replace(
			array( '{site_name}', '{canonical_url}', '{author}' ),
			array( $site_name, $clean_url, esc_html( $author_raw ) ),
			$template
		);

		return '<div class="dbs-source-attribution"><p><em>' . $html . '</em></p></div>';
	}
}
