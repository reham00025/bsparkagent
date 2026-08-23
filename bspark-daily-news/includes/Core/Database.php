<?php

namespace DBS\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

class Database {

	public static function get_table( string $name ): string {
		global $wpdb;
		$prefix = isset( $wpdb->prefix ) ? $wpdb->prefix : 'wp_';
		return $prefix . 'dbs_' . $name;
	}

	public static function insert( string $table, array $data, array $format = array() ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return false;
		}
		$full_table = self::get_table( $table );
		$result = $wpdb->insert( $full_table, $data, $format );
		$insert_id = isset( $wpdb->insert_id ) ? $wpdb->insert_id : 1;
		return $result ? $insert_id : false;
	}

	public static function update( string $table, array $data, array $where, array $format = array(), array $where_format = array() ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return false;
		}
		$full_table = self::get_table( $table );
		return $wpdb->update( $full_table, $data, $where, $format, $where_format );
	}

	public static function get_row( string $query, array $args = array(), string $output = OBJECT ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return null;
		}
		if ( ! empty( $args ) ) {
			$query = $wpdb->prepare( $query, ...$args );
		}
		return $wpdb->get_row( $query, $output );
	}

	public static function get_results( string $query, array $args = array(), string $output = OBJECT ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return array();
		}
		if ( ! empty( $args ) ) {
			$query = $wpdb->prepare( $query, ...$args );
		}
		return $wpdb->get_results( $query, $output );
	}

	public static function get_var( string $query, array $args = array() ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return null;
		}
		if ( ! empty( $args ) ) {
			$query = $wpdb->prepare( $query, ...$args );
		}
		return $wpdb->get_var( $query );
	}

	public static function delete( string $table, array $where, array $where_format = array() ) {
		global $wpdb;
		if ( ! $wpdb ) {
			return false;
		}
		$full_table = self::get_table( $table );
		return $wpdb->delete( $full_table, $where, $where_format );
	}
}
