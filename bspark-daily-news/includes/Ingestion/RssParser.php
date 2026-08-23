<?php

namespace DBS\Ingestion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RssParser {

	public static function parse( string $xml_content ): array {
		if ( empty( trim( $xml_content ) ) ) {
			return array(
				'success' => false,
				'error'   => 'Empty XML payload',
				'items'   => array(),
			);
		}

		$prev_entity_loader = false;
		if ( function_exists( 'libxml_disable_entity_loader' ) && PHP_VERSION_ID < 80000 ) {
			$prev_entity_loader = @libxml_disable_entity_loader( true );
		}

		$prev_use_errors = libxml_use_internal_errors( true );
		libxml_clear_errors();

		$xml = simplexml_load_string( $xml_content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );

		if ( function_exists( 'libxml_disable_entity_loader' ) && PHP_VERSION_ID < 80000 ) {
			@libxml_disable_entity_loader( $prev_entity_loader );
		}

		if ( ! $xml ) {
			$errors = libxml_get_errors();
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_use_errors );

			return array(
				'success' => false,
				'error'   => 'XML Parsing Error: ' . ( ! empty( $errors ) ? $errors[0]->message : 'Unknown XML error' ),
				'items'   => array(),
			);
		}

		libxml_use_internal_errors( $prev_use_errors );

		$items = array();

		// Check RSS 2.0 / 1.0
		if ( isset( $xml->channel->item ) ) {
			foreach ( $xml->channel->item as $item ) {
				$ns_dc      = $item->children( 'http://purl.org/dc/elements/1.1/' );
				$ns_content = $item->children( 'http://purl.org/rss/1.0/modules/content/' );

				$guid      = (string) ( $item->guid ?? $item->link ?? '' );
				$link      = (string) ( $item->link ?? '' );
				$title     = (string) ( $item->title ?? '' );
				$description = (string) ( $item->description ?? '' );
				$content   = (string) ( $ns_content->encoded ?? $description );
				$author    = (string) ( $item->author ?? $ns_dc->creator ?? '' );
				$pub_date  = (string) ( $item->pubDate ?? $ns_dc->date ?? '' );

				$items[] = array(
					'guid'         => trim( $guid ),
					'canonical_url'=> trim( $link ),
					'title'        => trim( $title ),
					'excerpt'      => trim( $description ),
					'content'      => trim( $content ),
					'author'       => trim( $author ),
					'published_at' => ! empty( $pub_date ) ? date( 'Y-m-d H:i:s', strtotime( $pub_date ) ) : null,
				);
			}
		} elseif ( isset( $xml->entry ) ) {
			// Atom feed
			foreach ( $xml->entry as $entry ) {
				$guid = (string) ( $entry->id ?? '' );
				$link = '';
				if ( isset( $entry->link ) ) {
					foreach ( $entry->link as $l ) {
						$rel = (string) $l['rel'];
						if ( $rel === 'alternate' || empty( $rel ) ) {
							$link = (string) $l['href'];
							break;
						}
					}
				}

				$title   = (string) ( $entry->title ?? '' );
				$summary = (string) ( $entry->summary ?? '' );
				$content = (string) ( $entry->content ?? $summary );
				$author  = (string) ( $entry->author->name ?? '' );
				$pub_date= (string) ( $entry->published ?? $entry->updated ?? '' );

				$items[] = array(
					'guid'          => trim( $guid ),
					'canonical_url' => trim( $link ),
					'title'         => trim( $title ),
					'excerpt'       => trim( $summary ),
					'content'       => trim( $content ),
					'author'        => trim( $author ),
					'published_at'  => ! empty( $pub_date ) ? date( 'Y-m-d H:i:s', strtotime( $pub_date ) ) : null,
				);
			}
		}

		return array(
			'success' => true,
			'items'   => $items,
		);
	}
}
