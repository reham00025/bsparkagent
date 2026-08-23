<?php

namespace DBS\Frontend;

use DBS\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShortcodeManager {

	public function __construct() {
		add_shortcode( 'dbs_news', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets() {
		wp_enqueue_style( 'dbs-frontend-cards', DBS_URL . 'assets/css/frontend-cards.css', array(), DBS_VERSION );
		wp_enqueue_script( 'dbs-frontend-cards', DBS_URL . 'assets/js/frontend-cards.js', array(), DBS_VERSION, true );
	}

	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'layout'   => 'grid',
			'columns'  => '3',
			'category' => '',
			'limit'    => '6',
		), $atts, 'dbs_news' );

		$limit = (int) $atts['limit'];
		$paged = get_query_var( 'paged' ) ? (int) get_query_var( 'paged' ) : ( get_query_var( 'page' ) ? (int) get_query_var( 'page' ) : 1 );
		$offset = ( $paged - 1 ) * $limit;

		$articles_table = Database::get_table( 'articles' );
		$sources_table  = Database::get_table( 'sources' );

		// Query approved articles with created WP posts that are not taken down
		$where = "WHERE a.editorial_status = 'approved' AND a.wp_post_id IS NOT NULL";
		$total_items = (int) Database::get_var( "SELECT COUNT(a.id) FROM {$articles_table} a {$where}" );

		$articles = Database::get_results(
			"SELECT a.*, s.name as source_name FROM {$articles_table} a LEFT JOIN {$sources_table} s ON a.source_id = s.id {$where} ORDER BY a.approved_at DESC LIMIT %d OFFSET %d",
			array( $limit, $offset )
		);

		if ( empty( $articles ) ) {
			return '<div class="dbs-news-container"><p>' . esc_html__( 'No published news articles available.', 'bspark-daily-news' ) . '</p></div>';
		}

		$cols = (int) $atts['columns'];
		$output = '<div class="dbs-news-container dbs-layout-' . esc_attr( $atts['layout'] ) . ' dbs-cols-' . esc_attr( $cols ) . '">';
		$output .= '<div class="dbs-news-grid">';

		foreach ( $articles as $art ) {
			$wp_post = get_post( $art->wp_post_id );
			if ( ! $wp_post || $wp_post->post_status === 'trash' ) {
				continue;
			}
			$output .= CardRenderer::render_card( $art, $wp_post );
		}

		$output .= '</div>';

		// Numeric Pagination
		$total_pages = ceil( $total_items / $limit );
		if ( $total_pages > 1 ) {
			$output .= '<nav class="dbs-pagination" aria-label="News Pagination">';
			for ( $i = 1; $i <= $total_pages; $i++ ) {
				$active_class = ( $i === $paged ) ? ' active' : '';
				$output .= '<a href="' . esc_url( add_query_arg( 'paged', $i ) ) . '" class="dbs-page-num' . $active_class . '">' . $i . '</a> ';
			}
			$output .= '</nav>';
		}

		$output .= '</div>';

		return $output;
	}
}
