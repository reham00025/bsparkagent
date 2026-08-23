<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Config {

	public static function get( string $key, $default = null ) {
		$const_name = 'DBS_' . strtoupper( $key );
		if ( defined( $const_name ) ) {
			return constant( $const_name );
		}

		$options = get_option( 'dbs_settings', array() );
		if ( is_array( $options ) && array_key_exists( $key, $options ) ) {
			return $options[ $key ];
		}

		return $default;
	}

	public static function set( string $key, $value ) {
		$options = get_option( 'dbs_settings', array() );
		if ( ! is_array( $options ) ) {
			$options = array();
		}
		$options[ $key ] = $value;
		update_option( 'dbs_settings', $options );
	}
}
