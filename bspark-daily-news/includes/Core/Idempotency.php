<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Idempotency {

	public static function generate_hash( string ...$inputs ): string {
		return hash( 'sha256', implode( '|', $inputs ) );
	}
}
