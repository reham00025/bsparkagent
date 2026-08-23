<?php

namespace DBS\Editorial;

use DBS\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class ReviewQueueTable extends \WP_List_Table {

	public function __construct() {
		parent::__construct( array(
			'singular' => 'dbs_article',
			'plural'   => 'dbs_articles',
			'ajax'     => false,
		) );
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'title'      => __( 'Title', 'bspark-daily-news' ),
			'source'     => __( 'Source', 'bspark-daily-news' ),
			'pipeline'   => __( 'Pipeline Status', 'bspark-daily-news' ),
			'editorial'  => __( 'Editorial Status', 'bspark-daily-news' ),
			'created_at' => __( 'Fetched Date', 'bspark-daily-news' ),
			'actions'    => __( 'Actions', 'bspark-daily-news' ),
		);
	}

	public function prepare_items() {
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = array(
			'title'      => array( 'title_raw', false ),
			'created_at' => array( 'created_at', true ),
		);

		$this->_column_headers = array( $columns, $hidden, $sortable );

		$per_page = 20;
		$current_page = $this->get_pagenum();
		$offset = ( $current_page - 1 ) * $per_page;

		$articles_table = Database::get_table( 'articles' );
		$sources_table  = Database::get_table( 'sources' );

		$status = $_GET['status'] ?? 'needs_review';
		$where  = "WHERE a.editorial_status = %s";
		$args   = array( $status );

		$total_items = (int) Database::get_var( "SELECT COUNT(id) FROM {$articles_table} a {$where}", $args );

		$items = Database::get_results(
			"SELECT a.*, s.name as source_name FROM {$articles_table} a LEFT JOIN {$sources_table} s ON a.source_id = s.id {$where} ORDER BY a.created_at DESC LIMIT %d OFFSET %d",
			array_merge( $args, array( $per_page, $offset ) )
		);

		$this->items = $items;

		$this->set_pagination_args( array(
			'total_items' => $total_items,
			'per_page'    => $per_page,
			'total_pages' => ceil( $total_items / $per_page ),
		) );
	}

	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'title':
				return esc_html( $item->title_raw );
			case 'source':
				return esc_html( $item->source_name ?? 'Unknown' );
			case 'pipeline':
				return '<span class="dbs-badge badge-' . esc_attr( $item->pipeline_status ) . '">' . esc_html( $item->pipeline_status ) . '</span>';
			case 'editorial':
				return '<span class="dbs-badge badge-' . esc_attr( $item->editorial_status ) . '">' . esc_html( $item->editorial_status ) . '</span>';
			case 'created_at':
				return esc_html( $item->created_at );
			case 'actions':
				return '<button class="button button-primary dbs-inspect-btn" data-id="' . esc_attr( $item->id ) . '">' . __( 'Inspect & Review', 'bspark-daily-news' ) . '</button>';
			default:
				return '';
		}
	}

	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="article_ids[]" value="%d" />', $item->id );
	}
}
