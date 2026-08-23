<?php

namespace DBS\Ingestion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FeedPolicyEnforcer {

	public static function enforce_policy( object $source, string $raw_excerpt, string $raw_content ): array {
		$policy = $source->license_policy ?? 'excerpt_allowed';

		if ( $policy === 'do_not_republish' ) {
			return array(
				'allowed'           => false,
				'storage_mode'      => 'none',
				'permitted_excerpt' => null,
				'permitted_content' => null,
				'reason'            => 'Source policy is set to do_not_republish',
			);
		}

		if ( $policy === 'metadata_only' ) {
			return array(
				'allowed'           => true,
				'storage_mode'      => 'metadata_only',
				'permitted_excerpt' => null,
				'permitted_content' => null,
			);
		}

		if ( $policy === 'full_text_allowed' || $policy === 'licensed_api' ) {
			$excerpt = self::truncate_text(
				! empty( $raw_excerpt ) ? $raw_excerpt : $raw_content,
				(int) ( $source->max_excerpt_chars ?? 500 ),
				(int) ( $source->max_excerpt_words ?? 100 )
			);

			return array(
				'allowed'           => true,
				'storage_mode'      => $source->store_full_text ? 'full_text' : 'excerpt_only',
				'permitted_excerpt' => $source->store_excerpt ? $excerpt : null,
				'permitted_content' => $source->store_full_text ? $raw_content : null,
			);
		}

		// Default: excerpt_allowed
		$excerpt = self::truncate_text(
			! empty( $raw_excerpt ) ? $raw_excerpt : $raw_content,
			(int) ( $source->max_excerpt_chars ?? 500 ),
			(int) ( $source->max_excerpt_words ?? 100 )
		);

		return array(
			'allowed'           => true,
			'storage_mode'      => 'excerpt_only',
			'permitted_excerpt' => $source->store_excerpt ? $excerpt : null,
			'permitted_content' => null,
		);
	}

	public static function truncate_text( string $text, int $max_chars, int $max_words ): string {
		$clean_text = trim( strip_tags( $text ) );

		if ( empty( $clean_text ) ) {
			return '';
		}

		// Truncate by character limit
		if ( mb_strlen( $clean_text ) > $max_chars ) {
			$clean_text = mb_substr( $clean_text, 0, $max_chars );
		}

		// Truncate by word limit
		$words = preg_split( '/\s+/u', $clean_text );
		if ( count( $words ) > $max_words ) {
			$clean_text = implode( ' ', array_slice( $words, 0, $max_words ) );
		}

		return trim( $clean_text );
	}
}
