<?php

namespace DBS\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EvidenceMatcher {

	public static function verify_claim( string $evidence_excerpt, string $source_text ): array {
		if ( empty( trim( $evidence_excerpt ) ) || empty( trim( $source_text ) ) ) {
			return array(
				'match_status'        => 'not_found',
				'verification_status' => 'unverified',
				'match_score'         => 0,
				'start_offset'        => -1,
				'end_offset'          => -1,
				'requires_editor'     => true,
			);
		}

		$raw_evidence = trim( $evidence_excerpt );

		// 1. Exact match test
		$pos = mb_strpos( $source_text, $raw_evidence );
		if ( $pos !== false ) {
			return array(
				'match_status'        => 'exact_match',
				'verification_status' => 'verified_from_source',
				'match_score'         => 100,
				'start_offset'        => $pos,
				'end_offset'          => $pos + mb_strlen( $raw_evidence ),
				'requires_editor'     => false,
			);
		}

		// 2. Normalized match test (strip extra spaces and lower case)
		$norm_evidence = self::normalize_string( $raw_evidence );
		$norm_source   = self::normalize_string( $source_text );

		$norm_pos = mb_strpos( $norm_source, $norm_evidence );
		if ( $norm_pos !== false ) {
			return array(
				'match_status'        => 'normalized_match',
				'verification_status' => 'verified_from_source',
				'match_score'         => 90,
				'start_offset'        => $norm_pos,
				'end_offset'          => $norm_pos + mb_strlen( $norm_evidence ),
				'requires_editor'     => false,
			);
		}

		// 3. Partial substring/similar match test
		similar_text( $norm_evidence, $norm_source, $similarity );
		if ( $similarity > 70.0 ) {
			return array(
				'match_status'        => 'partial_match',
				'verification_status' => 'inferred',
				'match_score'         => (int) $similarity,
				'start_offset'        => -1,
				'end_offset'          => -1,
				'requires_editor'     => true,
			);
		}

		// 4. Not found (Hallucinated evidence or missing quote)
		return array(
			'match_status'        => 'not_found',
			'verification_status' => 'unverified',
			'match_score'         => 0,
			'start_offset'        => -1,
			'end_offset'          => -1,
			'requires_editor'     => true,
		);
	}

	public static function normalize_string( string $str ): string {
		$str = mb_strtolower( strip_tags( $str ), 'UTF-8' );
		return preg_replace( '/\s+/u', ' ', trim( $str ) );
	}
}
