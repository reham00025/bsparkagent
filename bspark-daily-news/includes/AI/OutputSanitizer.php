<?php

namespace DBS\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OutputSanitizer {

	public static function sanitize( string $json_str ): array {
		$decoded = json_decode( trim( $json_str ), true );

		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
			return array(
				'valid' => false,
				'error' => 'Invalid JSON string: ' . json_last_error_msg(),
			);
		}

		if ( empty( $decoded['headline'] ) || empty( $decoded['summary'] ) || empty( $decoded['body_html'] ) ) {
			return array(
				'valid' => false,
				'error' => 'Missing required top-level JSON fields (headline, summary, body_html)',
			);
		}

		$sanitized_headline = sanitize_text_field( $decoded['headline'] );
		$sanitized_summary  = sanitize_textarea_field( $decoded['summary'] );
		$sanitized_body     = wp_kses_post( $decoded['body_html'] );

		$claims = array();
		if ( isset( $decoded['claims'] ) && is_array( $decoded['claims'] ) ) {
			foreach ( $decoded['claims'] as $idx => $claim ) {
				if ( is_array( $claim ) && ! empty( $claim['claim_text'] ) ) {
					$claims[] = array(
						'claim_id'        => sanitize_key( $claim['claim_id'] ?? ( 'claim_' . ( $idx + 1 ) ) ),
						'claim_text'      => sanitize_textarea_field( $claim['claim_text'] ),
						'evidence_excerpt'=> sanitize_textarea_field( $claim['evidence_excerpt'] ?? '' ),
						'claim_type'      => sanitize_text_field( $claim['claim_type'] ?? 'fact' ),
					);
				}
			}
		}

		return array(
			'valid'  => true,
			'output' => array(
				'headline'  => $sanitized_headline,
				'summary'   => $sanitized_summary,
				'body_html' => $sanitized_body,
				'claims'    => $claims,
			),
		);
	}
}
