<?php

namespace DBS\AI;

use DBS\Core\Config;
use DBS\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GeminiClient {

	public const API_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';
	public const DEFAULT_MODEL = 'gemini-1.5-flash';

	public static function generate_structured_draft( string $source_title, string $permitted_text, string $source_url ): array {
		if ( ! CostController::can_make_request() ) {
			return array(
				'success'      => false,
				'error'        => 'Daily AI budget limit exceeded or kill-switch active',
				'failure_code' => 'budget_exceeded',
			);
		}

		$api_key = Config::get( 'gemini_api_key' );
		if ( empty( $api_key ) ) {
			return array(
				'success'      => false,
				'error'        => 'Gemini API key is missing',
				'failure_code' => 'missing_api_key',
			);
		}

		$model = Config::get( 'gemini_model', self::DEFAULT_MODEL );
		$endpoint = self::API_ENDPOINT . $model . ':generateContent?key=' . $api_key;

		$prompt = PromptRegistry::get_draft_prompt( $source_title, $permitted_text, $source_url );
		$response_schema = PromptRegistry::get_json_schema();

		$payload = array(
			'contents' => array(
				array(
					'parts' => array(
						array( 'text' => $prompt ),
					),
				),
			),
			'generationConfig' => array(
				'responseMimeType' => 'application/json',
				'responseSchema'   => $response_schema,
				'temperature'      => 0.2,
			),
		);

		$start_time = microtime( true );
		$args = array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 30,
		);

		$response = wp_remote_post( $endpoint, $args );
		$latency_ms = (int) ( ( microtime( true ) - $start_time ) * 1000 );

		if ( is_wp_error( $response ) ) {
			Logger::log( 'ERROR', 'GeminiClient', 'API Request failed: ' . $response->get_error_message() );
			return array(
				'success'      => false,
				'error'        => $response->get_error_message(),
				'failure_code' => 'http_error',
				'latency_ms'   => $latency_ms,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code !== 200 ) {
			Logger::log( 'ERROR', 'GeminiClient', "API returned HTTP {$code}: {$body}" );
			return array(
				'success'      => false,
				'error'        => "HTTP {$code}",
				'failure_code' => $code === 429 ? 'rate_limit' : 'api_error',
				'latency_ms'   => $latency_ms,
			);
		}

		$data = json_decode( $body, true );
		$text_output = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

		if ( empty( $text_output ) ) {
			return array(
				'success'      => false,
				'error'        => 'Empty response from Gemini API',
				'failure_code' => 'empty_response',
				'latency_ms'   => $latency_ms,
			);
		}

		$usage = $data['usageMetadata'] ?? array();
		CostController::record_token_usage( (int) ( $usage['totalTokenCount'] ?? 0 ) );

		$sanitized = OutputSanitizer::sanitize( $text_output );
		if ( ! $sanitized['valid'] ) {
			return array(
				'success'      => false,
				'error'        => 'Output JSON schema validation failed: ' . $sanitized['error'],
				'failure_code' => 'schema_invalid',
				'latency_ms'   => $latency_ms,
			);
		}

		return array(
			'success'          => true,
			'data'             => $sanitized['output'],
			'model'            => $model,
			'token_usage'      => $usage,
			'latency_ms'       => $latency_ms,
			'raw_output_json'  => $text_output,
		);
	}
}
