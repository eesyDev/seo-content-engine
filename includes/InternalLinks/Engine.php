<?php
namespace SEOContentEngine\InternalLinks;

use SEOContentEngine\Core\{Settings, Language};
use SEOContentEngine\Content\{Inventory, Overlap};
use SEOContentEngine\SEO\Metadata;
use SEOContentEngine\Security\Lock;
defined( 'ABSPATH' ) || exit;
final class Engine {
	public static function normalize( string $url ): string {
		$parts = wp_parse_url( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
		if ( ! is_array( $parts ) ) {
			return ''; }
		return ( isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) . '://' : '' ) . strtolower( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . untrailingslashit( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}
	public static function health( int $id ): string {
		$health = get_transient( 'sce_link_health_' . $id );
		return is_array( $health ) && ( $health['signature'] ?? '' ) === self::signature( $id ) ? $health['state'] : 'local_only';
	}
	private static function signature( int $id ): string {
		$post = get_post( $id );
		return hash( 'sha256', get_permalink( $id ) . ( $post->post_modified_gmt ?? '' ) . wp_json_encode( Metadata::read( $id ) ) . ( get_option( 'blog_public' ) ? '' : 'closed' ) );
	}
	public static function valid( string $url, string $language, int $current_id = 0 ): bool {
		$language = Language::resolve( $language );
		if ( is_wp_error( $language ) ) {
			throw new \InvalidArgumentException( esc_html( $language->get_error_message() ) ); }
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return false; }
		$id   = url_to_postid( $url );
		$post = get_post( $id );
		if ( ! $id || $id === $current_id || ! $post || 'publish' !== $post->post_status || $post->post_password || Settings::language( $id ) !== $language || get_post_meta( $id, '_sce_excluded', true ) || in_array( $id, wp_parse_id_list( Settings::get()['excluded_ids'] ), true ) ) {
			return false; }
		$seo = Metadata::read( $id );
		if ( str_contains( $seo['robots'], 'noindex' ) || self::normalize( $seo['canonical'] ) !== self::normalize( get_permalink( $id ) ) || self::normalize( $url ) !== self::normalize( get_permalink( $id ) ) ) {
			return false; }
		return ! in_array( self::health( $id ), array( 'noindex', 'redirect', 'missing' ), true ) && (bool) apply_filters( 'sce_link_eligible', true, $id, $url );
	}
	public static function suggest( string $topic, string $language, string $target = '', int $current_id = 0 ): array {
		$language = Language::resolve( $language );
		if ( is_wp_error( $language ) ) {
			throw new \InvalidArgumentException( esc_html( $language->get_error_message() ) ); }
		$rows       = Inventory::candidates( $topic, $language, 24 );
		$profile    = Settings::profile();
		$configured = array();
		foreach ( array(
			'commercial_pages' => .12,
			'service_pages'    => .10,
			'case_pages'       => .08,
			'contact_pages'    => .02,
		) as $field => $boost ) {
			foreach ( preg_split( '/\s+/', $profile[ $field ] ?? '', -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $url ) {
				$configured[ self::normalize( $url ) ] = array(
					'url'   => $url,
					'boost' => $boost,
				); }
		}
		if ( $target ) {
			$configured[ self::normalize( $target ) ] = array(
				'url'   => $target,
				'boost' => .15,
			); }
		foreach ( $configured as $item ) {
			$id = url_to_postid( $item['url'] );
			if ( $id ) {
				$seo    = Metadata::read( $id );
				$title  = get_the_title( $id );
				$rows[] = array(
					'url'   => get_permalink( $id ),
					'title' => $title,
					'score' => Overlap::score(
						$topic,
						array(
							'title'    => $title,
							'h1'       => $title,
							'keywords' => $seo['keywords'],
							'url'      => get_permalink( $id ),
						)
					),
				); }
		}
		$unique = array();
		foreach ( $rows as $row ) {
			// Relevance is mandatory. Business priority can break ties, never manufacture relevance.
			if ( $row['score'] < .15 ) {
				continue; }
			$key            = self::normalize( $row['url'] );
			$row['rank']    = $row['score'] + ( $configured[ $key ]['boost'] ?? 0 );
			$unique[ $key ] = $row;
		}
		usort( $unique, static fn( $a, $b ) => $b['rank'] <=> $a['rank'] );
		$links      = array();
		$commercial = 0;
		foreach ( $unique as $row ) {
			$key = self::normalize( $row['url'] );
			if ( count( $links ) >= 5 ) {
				break; }
			if ( isset( $configured[ $key ] ) && $commercial >= 2 ) {
				continue; }
			if ( self::valid( $row['url'], $language, $current_id ) ) {
				$id      = url_to_postid( $row['url'] );
				$links[] = array(
					'url'          => get_permalink( $id ),
					'title'        => $row['title'],
					'verification' => self::health( $id ),
				);
				if ( isset( $configured[ $key ] ) ) {
					++$commercial; }
				if ( 'local_only' === self::health( $id ) ) {
					self::queue_check( $id ); }
			}
		}
		return $links;
	}
	private static function queue_check( int $id ): void {
		$pending = get_option( 'sce_link_pending', array() );
		if ( count( $pending ) < 200 ) {
			$pending[ $id ] = $id;
			update_option( 'sce_link_pending', $pending, false ); }
	}
	/** Exactly one bounded request in a separate worker; never called by valid/suggest/generation. */
	public static function verify_next(): void {
		$lock = new Lock();
		if ( ! $lock->acquire() ) {
			return; }
		try {
			$pending = get_option( 'sce_link_pending', array() );
			if ( ! $pending ) {
				return; }
			$id = (int) array_shift( $pending );
			update_option( 'sce_link_pending', $pending, false );
			$post = get_post( $id );
			if ( ! $post || 'publish' !== $post->post_status || $post->post_password ) {
				return; }
			$url      = get_permalink( $id );
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 2,
					'redirection'         => 0,
					'limit_response_size' => 300000,
				)
			);
			$code     = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
			$state    = 200 === $code ? 'verified' : ( in_array( $code, array( 404, 410 ), true ) ? 'missing' : ( $code >= 300 && $code < 400 ? 'redirect' : 'unreachable' ) );
			// A staging site closed to search engines prints noindex on every page; that says nothing about this page.
			if ( 200 === $code && get_option( 'blog_public' ) ) {
				$body = wp_remote_retrieve_body( $response );
				if ( str_contains( strtolower( (string) wp_remote_retrieve_header( $response, 'x-robots-tag' ) ), 'noindex' ) || preg_match( '/<meta[^>]+(?:name|http-equiv)=["\x27](?:robots|googlebot)["\x27][^>]*noindex|<meta[^>]+noindex[^>]+(?:name|http-equiv)=["\x27](?:robots|googlebot)["\x27]/i', $body ) ) {
					$state = 'noindex'; }
			}
			set_transient(
				'sce_link_health_' . $id,
				array(
					'state'     => $state,
					'signature' => self::signature( $id ),
				),
				12 * HOUR_IN_SECONDS
			);
		} finally {
			$lock->release(); }
	}
}
