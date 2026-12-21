<?php
namespace SEOContentEngine\InternalLinks;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Content\Inventory;
use SEOContentEngine\SEO\Metadata;
defined( 'ABSPATH' ) || exit;
final class Engine {
	public static function normalize( string $url ): string {
		return untrailingslashit( preg_replace( '/#.*$/', '', $url ) ); }
	public static function valid( string $url, string $language, int $current_id = 0 ): bool {
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return false; }
		$id = url_to_postid( $url );
		$p  = get_post( $id );
		if ( ! $id || $id === $current_id || ! $p || 'publish' !== $p->post_status || $p->post_password || Settings::language( $id ) !== $language || get_post_meta( $id, '_sce_excluded', true ) || in_array( $id, wp_parse_id_list( Settings::get()['excluded_ids'] ), true ) ) {
			return false; }
		$d = Metadata::read( $id );
		if ( str_contains( $d['robots'], 'noindex' ) || self::normalize( $d['canonical'] ) !== self::normalize( get_permalink( $id ) ) || self::normalize( $url ) !== self::normalize( get_permalink( $id ) ) ) {
			return false; }
		// No redirects followed; WP validates destination and DNS against private address ranges.
		$r = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => 300000,
			)
		);
		if ( ! is_wp_error( $r ) && preg_match( '/<meta[^>]+(?:name|http-equiv)=[\"\'](?:robots|googlebot)[\"\'][^>]*noindex|<meta[^>]+noindex[^>]+(?:name|http-equiv)=[\"\'](?:robots|googlebot)[\"\']/i', wp_remote_retrieve_body( $r ) ) ) {
			return false; }
		return ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) && ! str_contains( strtolower( (string) wp_remote_retrieve_header( $r, 'x-robots-tag' ) ), 'noindex' ) && (bool) apply_filters( 'sce_link_eligible', true, $id, $url );
	}
	public static function suggest( string $topic, string $language, string $target = '' ): array {
		$rows     = Inventory::candidates( $topic, $language, 16 );
		$profile  = Settings::profile();
		$priority = preg_split( '/\s+/', implode( "\n", array( $profile['commercial_pages'] ?? '', $profile['service_pages'] ?? '', $profile['case_pages'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		foreach ( preg_split( '/\s+/', $profile['contact_pages'] ?? '', -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $url ) {
			$rows[] = array(
				'url'   => $url,
				'title' => get_the_title( url_to_postid( $url ) ),
				'score' => 1,
			); }
		if ( $target ) {
			array_unshift( $priority, $target ); }
		foreach ( array_reverse( $priority ) as $url ) {
			$id = url_to_postid( $url );
			if ( $id ) {
				array_unshift(
					$rows,
					array(
						'post_id' => $id,
						'url'     => $url,
						'title'   => get_the_title( $id ),
						'score'   => 1,
					)
				); }
		}
		$links = array();
		foreach ( $rows as $r ) {
			if ( count( $links ) >= 5 ) {
				break; }
			if ( $r['score'] <= 0 || isset( $links[ $r['url'] ] ) ) {
				continue; }
			if ( self::valid( $r['url'], $language ) ) {
				$links[ $r['url'] ] = array(
					'url'   => $r['url'],
					'title' => $r['title'],
				); }
		}
		return array_values( $links );
	}
}
