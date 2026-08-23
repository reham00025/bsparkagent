<?php

namespace DBS\AI;

use DBS\Core\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CostController {

	public const OPTION_DAILY_TOKENS = 'dbs_daily_tokens_used';
	public const OPTION_DAILY_DATE   = 'dbs_daily_tokens_date';
	public const OPTION_KILL_SWITCH  = 'dbs_ai_kill_switch';

	public static function can_make_request(): bool {
		if ( get_option( self::OPTION_KILL_SWITCH, false ) ) {
			return false;
		}

		$limit = (int) Config::get( 'daily_token_limit', 100000 );
		$today = date( 'Y-m-d' );
		$last_date = get_option( self::OPTION_DAILY_DATE, '' );

		if ( $last_date !== $today ) {
			update_option( self::OPTION_DAILY_DATE, $today );
			update_option( self::OPTION_DAILY_TOKENS, 0 );
			return true;
		}

		$current = (int) get_option( self::OPTION_DAILY_TOKENS, 0 );
		return $current < $limit;
	}

	public static function record_token_usage( int $tokens ) {
		$today = date( 'Y-m-d' );
		$last_date = get_option( self::OPTION_DAILY_DATE, '' );

		if ( $last_date !== $today ) {
			update_option( self::OPTION_DAILY_DATE, $today );
			update_option( self::OPTION_DAILY_TOKENS, $tokens );
		} else {
			$current = (int) get_option( self::OPTION_DAILY_TOKENS, 0 );
			update_option( self::OPTION_DAILY_TOKENS, $current + $tokens );
		}
	}

	public static function enable_kill_switch() {
		update_option( self::OPTION_KILL_SWITCH, true );
	}

	public static function disable_kill_switch() {
		update_option( self::OPTION_KILL_SWITCH, false );
	}
}
