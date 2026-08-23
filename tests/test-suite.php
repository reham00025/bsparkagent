<?php

define( 'ABSPATH', __DIR__ . '/../' );
define( 'DBS_VERSION', '1.0.0' );
define( 'DBS_PATH', __DIR__ . '/../bspark-daily-news/' );

require_once DBS_PATH . 'includes/class-dbs-autoloader.php';
DBS_Autoloader::register();

// Mock WordPress global functions and objects for testing environment
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) { return trim( strip_tags( $str ) ); }
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) { return trim( strip_tags( $str ) ); }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $key ) ); }
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $str ) { return $str; }
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type, $gmt = 0 ) { return date( 'Y-m-d H:i:s' ); }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $opt, $default = false ) { return $default; }
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $opt, $val ) { return true; }
}
if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $arr ) { return $arr['ID'] ?? 1; }
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $k, $v ) { return true; }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) { return json_encode( $data ); }
}

class MockWpdb {
	public string $prefix = 'wp_';
	public function prepare( $query, ...$args ) {
		if ( ! empty( $args ) ) {
			if ( is_array( $args[0] ) ) {
				$args = $args[0];
			}
			return vsprintf( str_replace( '%d', '%d', str_replace( '%s', "'%s'", $query ) ), $args );
		}
		return $query;
	}
	public function get_row( $query, $output = 'OBJECT' ) {
		if ( str_contains( $query, '999999' ) ) {
			return null;
		}
		if ( str_contains( $query, '888888' ) ) {
			return (object) array(
				'id'               => 888888,
				'source_id'        => 1,
				'editorial_status' => 'approved',
				'approval_version' => 1,
				'approved_by'      => 42,
				'wp_post_id'       => 101,
			);
		}
		return null;
	}
	public function insert( $table, $data, $format ) { return 1; }
	public function update( $table, $data, $where, $format, $where_format ) { return 1; }
}

$GLOBALS['wpdb'] = new MockWpdb();

class DBS_Test_Suite {

	private int $passed = 0;
	private int $failed = 0;

	public function run() {
		echo "===============================================\n";
		echo "   DailyBspark News Automator Test Suite\n";
		echo "===============================================\n\n";

		$this->test_ssrf_validator();
		$this->test_feed_policy_enforcer();
		$this->test_evidence_matcher();
		$this->test_risk_classifier();
		$this->test_normalizer_and_deduplicator();
		$this->test_approval_guard();
		$this->test_rss_parser();
		$this->test_takedown_manager();

		echo "\n-----------------------------------------------\n";
		echo "RESULTS: Passed: {$this->passed} | Failed: {$this->failed}\n";
		echo "-----------------------------------------------\n";

		if ( $this->failed > 0 ) {
			exit( 1 );
		}
	}

	private function assert( bool $condition, string $test_name ) {
		if ( $condition ) {
			echo "[PASS] {$test_name}\n";
			$this->passed++;
		} else {
			echo "[FAIL] {$test_name}\n";
			$this->failed++;
		}
	}

	private function test_ssrf_validator() {
		echo "--- Testing RedirectValidator (SSRF Guard) ---\n";

		// Disallowed private/loopback IPs
		$this->assert( ! \DBS\Core\RedirectValidator::is_safe_ip( '127.0.0.1' ), 'Rejects IPv4 loopback 127.0.0.1' );
		$this->assert( ! \DBS\Core\RedirectValidator::is_safe_ip( '10.0.0.1' ), 'Rejects RFC1918 10.0.0.1' );
		$this->assert( ! \DBS\Core\RedirectValidator::is_safe_ip( '192.168.1.1' ), 'Rejects RFC1918 192.168.1.1' );
		$this->assert( ! \DBS\Core\RedirectValidator::is_safe_ip( '169.254.169.254' ), 'Rejects Cloud Metadata 169.254.169.254' );
		$this->assert( ! \DBS\Core\RedirectValidator::is_safe_ip( '::1' ), 'Rejects IPv6 loopback ::1' );
		$this->assert( ! \DBS\Core\RedirectValidator::is_safe_ip( '::ffff:127.0.0.1' ), 'Rejects IPv4-mapped IPv6' );

		// Allowed public IP
		$this->assert( \DBS\Core\RedirectValidator::is_safe_ip( '8.8.8.8' ), 'Allows public IP 8.8.8.8' );

		// Test URL validation
		$v1 = \DBS\Core\RedirectValidator::validate_url( 'http://user:pass@example.com' );
		$this->assert( ! $v1['valid'] && str_contains( $v1['reason'], 'user credentials' ), 'Rejects embedded user credentials' );

		$v2 = \DBS\Core\RedirectValidator::validate_url( 'http://example.com' );
		$this->assert( ! $v2['valid'] && str_contains( $v2['reason'], 'HTTPS' ), 'Rejects HTTP when DBS_DEV_MODE is false' );
	}

	private function test_feed_policy_enforcer() {
		echo "\n--- Testing FeedPolicyEnforcer ---\n";

		$source = (object) array(
			'license_policy'    => 'excerpt_allowed',
			'max_excerpt_chars' => 50,
			'max_excerpt_words' => 10,
			'store_excerpt'     => 1,
			'store_full_text'   => 0,
		);

		$res = \DBS\Ingestion\FeedPolicyEnforcer::enforce_policy(
			$source,
			'This is a long test excerpt that should be truncated by the character or word limit configured in the source policy.',
			'Full body content'
		);

		$this->assert( $res['allowed'], 'Excerpt policy allowed' );
		$this->assert( mb_strlen( $res['permitted_excerpt'] ) <= 50, 'Truncates excerpt strictly within max_excerpt_chars' );
		$this->assert( $res['permitted_content'] === null, 'Does not store full text when full_text_allowed is false' );

		// Metadata only policy
		$meta_source = (object) array( 'license_policy' => 'metadata_only' );
		$res_meta = \DBS\Ingestion\FeedPolicyEnforcer::enforce_policy( $meta_source, 'Text', 'Content' );
		$this->assert( $res_meta['permitted_excerpt'] === null && $res_meta['permitted_content'] === null, 'metadata_only policy stores zero text' );

		// Do not republish
		$dnr_source = (object) array( 'license_policy' => 'do_not_republish' );
		$res_dnr = \DBS\Ingestion\FeedPolicyEnforcer::enforce_policy( $dnr_source, 'Text', 'Content' );
		$this->assert( ! $res_dnr['allowed'], 'do_not_republish policy blocks processing' );
	}

	private function test_evidence_matcher() {
		echo "\n--- Testing EvidenceMatcher ---\n";

		$source_text = 'The company announced Q3 revenue of $50 million in San Francisco on Monday.';

		// 1. Exact match
		$m1 = \DBS\AI\EvidenceMatcher::verify_claim( 'Q3 revenue of $50 million', $source_text );
		$this->assert( $m1['match_status'] === 'exact_match' && $m1['match_score'] === 100, 'Verifies exact substring match' );

		// 2. Normalized match
		$m2 = \DBS\AI\EvidenceMatcher::verify_claim( 'q3   revenue of $50  million', $source_text );
		$this->assert( $m2['match_status'] === 'normalized_match', 'Verifies normalized whitespace/case match' );

		// 3. Not found / Hallucination
		$m3 = \DBS\AI\EvidenceMatcher::verify_claim( 'Q3 revenue of $500 billion', $source_text );
		$this->assert( $m3['match_status'] === 'not_found' && $m3['requires_editor'], 'Flags unverified / hallucinated evidence' );
	}

	private function test_risk_classifier() {
		echo "\n--- Testing RiskClassifier ---\n";

		$r1 = \DBS\AI\RiskClassifier::classify_claim( 'FDA approved a new vaccine for cancer treatment' );
		$this->assert( $r1['risk_level'] === 'high' && in_array( 'medical_health', $r1['flags'], true ), 'Flags medical claims as high risk' );

		$r2 = \DBS\AI\RiskClassifier::classify_claim( 'Company stock fell after court indictment' );
		$this->assert( $r2['requires_editor'], 'Flags legal indictment claims for editor review' );
	}

	private function test_normalizer_and_deduplicator() {
		echo "\n--- Testing Normalizer & Deduplicator ---\n";

		$url = 'HTTPS://EXAMPLE.COM/path/to/article/?utm_source=rss&utm_medium=feed&ref=123';
		$clean = \DBS\Ingestion\Normalizer::canonicalize_url( $url );
		$this->assert( $clean === 'https://example.com/path/to/article', 'Canonicalizes URL and strips tracking parameters' );

		$title = '  Breaking:   New AI Model Released!!!  ';
		$norm_title = \DBS\Ingestion\Normalizer::normalize_title( $title );
		$this->assert( $norm_title === 'breaking new ai model released', 'Normalizes title string cleanly' );
	}

	private function test_approval_guard() {
		echo "\n--- Testing ApprovalGuard ---\n";

		$exception_thrown = false;
		try {
			\DBS\Publishing\ApprovalGuard::assert_approved( 999999, 1 );
		} catch ( \RuntimeException $e ) {
			$exception_thrown = true;
		}
		$this->assert( $exception_thrown, 'ApprovalGuard throws exception on unapproved or non-existent article' );

		$approved_article = \DBS\Publishing\ApprovalGuard::assert_approved( 888888, 1 );
		$this->assert( $approved_article->id === 888888, 'ApprovalGuard passes valid approved article with matching version' );
	}

	private function test_rss_parser() {
		echo "\n--- Testing RssParser ---\n";

		$rss_xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Test Feed</title><item><title>Sample Headline</title><link>https://example.com/news/1</link><description>Short summary excerpt</description></item></channel></rss>';
		$parsed = \DBS\Ingestion\RssParser::parse( $rss_xml );

		$this->assert( $parsed['success'] && count( $parsed['items'] ) === 1, 'Parses RSS 2.0 items correctly' );
		$this->assert( $parsed['items'][0]['title'] === 'Sample Headline', 'Extracts item title accurately' );
	}

	private function test_takedown_manager() {
		echo "\n--- Testing TakedownManager ---\n";

		$td = \DBS\Editorial\TakedownManager::execute_takedown( 888888, 'Copyright infringement', 1, true );
		$this->assert( $td['success'] && $td['article_id'] === 888888, 'Executes takedown workflow successfully' );
	}
}

$suite = new DBS_Test_Suite();
$suite->run();
