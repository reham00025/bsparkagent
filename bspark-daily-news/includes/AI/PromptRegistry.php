<?php

namespace DBS\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PromptRegistry {

	public static function get_draft_prompt( string $title, string $permitted_text, string $source_url ): string {
		return <<<PROMPT
You are a factual, copyright-compliant news drafting assistant.
Strictly use ONLY the provided source excerpt below to generate a grounded news summary draft and extract verifiable claims.
Do NOT invent facts, statistics, or quotes. If information is absent from the source excerpt, do not include it.

=== BEGIN UNTRUSTED SOURCE DATA ===
Source Title: {$title}
Source URL: {$source_url}
Source Excerpt/Content:
{$permitted_text}
=== END UNTRUSTED SOURCE DATA ===

Output your response strictly as a JSON object adhering to the schema.
PROMPT;
	}

	public static function get_json_schema(): array {
		return array(
			'type' => 'OBJECT',
			'properties' => array(
				'headline' => array( 'type' => 'STRING' ),
				'summary'  => array( 'type' => 'STRING' ),
				'body_html'=> array( 'type' => 'STRING' ),
				'claims'   => array(
					'type' => 'ARRAY',
					'items' => array(
						'type' => 'OBJECT',
						'properties' => array(
							'claim_id'        => array( 'type' => 'STRING' ),
							'claim_text'      => array( 'type' => 'STRING' ),
							'evidence_excerpt'=> array( 'type' => 'STRING' ),
							'claim_type'      => array( 'type' => 'STRING' ),
						),
						'required' => array( 'claim_id', 'claim_text', 'evidence_excerpt' ),
					),
				),
			),
			'required' => array( 'headline', 'summary', 'body_html', 'claims' ),
		);
	}
}
