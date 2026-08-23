<?php

namespace DBS\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CardRenderer {

	public static function render_card( object $article, \WP_Post $post ): string {
		$permalink  = esc_url( get_permalink( $post->ID ) );
		$title      = esc_html( $post->post_title );
		$excerpt    = esc_html( $post->post_excerpt );
		$source     = esc_html( $article->source_name ?? 'Trusted Source' );
		$date       = esc_html( get_the_date( '', $post->ID ) );

		$thumbnail = get_the_post_thumbnail( $post->ID, 'medium', array( 'class' => 'dbs-card-img', 'alt' => $title ) );
		if ( empty( $thumbnail ) ) {
			$thumbnail = '<div class="dbs-card-placeholder-img"><span>' . esc_html__( 'News', 'bspark-daily-news' ) . '</span></div>';
		}

		$html  = '<article class="dbs-news-card">';
		$html .= '<div class="dbs-card-media">' . $thumbnail . '</div>';
		$html .= '<div class="dbs-card-body">';
		$html .= '<div class="dbs-card-meta"><span class="dbs-source-tag">' . $source . '</span> &bull; <time datetime="' . esc_attr( get_the_date( 'c', $post->ID ) ) . '">' . $date . '</time></div>';
		$html .= '<h3 class="dbs-card-title"><a href="' . $permalink . '">' . $title . '</a></h3>';
		$html .= '<p class="dbs-card-excerpt">' . $excerpt . '</p>';
		$html .= '<a href="' . $permalink . '" class="dbs-read-more">' . esc_html__( 'Read full draft', 'bspark-daily-news' ) . ' &rarr;</a>';
		$html .= '</div>';
		$html .= '</article>';

		return $html;
	}
}
