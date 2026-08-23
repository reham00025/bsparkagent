<?php

namespace DBS\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RiskClassifier {

	public static function classify_claim( string $claim_text ): array {
		$text_lower = mb_strtolower( $claim_text, 'UTF-8' );

		$medical_keywords   = array( 'cure', 'vaccine', 'treatment', 'fda', 'mortality', 'cancer', 'outbreak', 'virus' );
		$legal_keywords     = array( 'indictment', 'lawsuit', 'guilty', 'verdict', 'illegal', 'prosecutor', 'court', 'arrest' );
		$financial_keywords = array( 'earnings', 'bankruptcy', 'sec', 'stock', 'shares', 'fraud', 'crypto', 'invest' );

		$flags = array();
		$risk_level = 'low';

		foreach ( $medical_keywords as $kw ) {
			if ( str_contains( $text_lower, $kw ) ) {
				$flags[] = 'medical_health';
				$risk_level = 'high';
				break;
			}
		}

		foreach ( $legal_keywords as $kw ) {
			if ( str_contains( $text_lower, $kw ) ) {
				$flags[] = 'legal_crime';
				if ( $risk_level !== 'high' ) {
					$risk_level = 'medium';
				}
				break;
			}
		}

		foreach ( $financial_keywords as $kw ) {
			if ( str_contains( $text_lower, $kw ) ) {
				$flags[] = 'financial_market';
				if ( $risk_level !== 'high' ) {
					$risk_level = 'medium';
				}
				break;
			}
		}

		return array(
			'risk_level'      => $risk_level,
			'flags'           => $flags,
			'requires_editor' => $risk_level !== 'low' || ! empty( $flags ),
		);
	}
}
