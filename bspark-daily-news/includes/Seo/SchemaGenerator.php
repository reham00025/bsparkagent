<?php

namespace DBS\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SchemaGenerator {

	public function __construct() {
		add_action( 'wp_head', array( $this, 'output_schema' ) );
	}

	public function output_schema() {
		if ( ! is_single() ) {
			return;
		}

		$post_id = get_the_ID();
		$article_id = get_post_meta( $post_id, '_dbs_article_id', true );
		if ( ! $article_id ) {
			return; // Not a DBS article
		}

		// Conflict check: check if third-party SEO plugins are managing schema
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			// Allow third-party SEO plugins to output schema or append clean meta
			return;
		}

		$canonical_url = get_post_meta( $post_id, '_dbs_canonical_url', true );
		$post = get_post( $post_id );

		$schema = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'NewsArticle',
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post_id ),
			),
			'headline'         => $post->post_title,
			'description'      => $post->post_excerpt,
			'datePublished'    => get_the_date( 'c', $post_id ),
			'dateModified'     => get_the_modified_date( 'c', $post_id ),
			'isBasedOn'        => $canonical_url ? $canonical_url : null,
			'author'           => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
			),
			'publisher'        => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => home_url(),
			),
		);

		echo '<script type="application/ld+json">' . wp_json_encode( array_filter( $schema ) ) . '</script>' . "\n";
	}
}
